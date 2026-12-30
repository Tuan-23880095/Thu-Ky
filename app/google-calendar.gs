/**
 * Thu Ký: đưa việc có ngày giờ sang Google Calendar và đặt lời nhắc.
 * Chạy hàm caiDat MỘT lần. Sau đó tập lệnh tự chạy mỗi 10 phút.
 * Chỉ ghi vào lịch riêng tên "Thu Ký" do chính nó tạo ra. Với các lịch khác, nó gửi tên lịch để chọn trong Cài đặt,
 * và chỉ đọc sự kiện của lịch đã chọn; không bao giờ sửa lịch khác.
 * Nó cũng gửi thư nhắc việc từ tài khoản này cho chính tài khoản này, không gửi cho ai khác và không đọc hộp thư.
 * Tập lệnh này chứa khoá riêng: không chia sẻ cho người khác.
 */
var DIA_CHI = '{{DIA_CHI}}';
var KHOA = '{{KHOA}}';

function caiDat() {
  var kho = PropertiesService.getScriptProperties();
  kho.deleteProperty('bam');
  kho.deleteProperty('bam_chep');
  dongBo();
  ScriptApp.getProjectTriggers().forEach(function (t) {
    if (t.getHandlerFunction() === 'dongBo') ScriptApp.deleteTrigger(t);
  });
  ScriptApp.newTrigger('dongBo').timeBased().everyMinutes(10).create();
  console.log('Xong. Mở Google Calendar sẽ thấy lịch "Thu Ký".');
}

function dongBo() {
  var khoaChay = LockService.getScriptLock();
  if (!khoaChay.tryLock(1000)) return;
  try {
    var tl = UrlFetchApp.fetch(DIA_CHI, { headers: { 'X-Thu-Ky-Khoa': KHOA }, muteHttpExceptions: true, followRedirects: false });
    if (tl.getResponseCode() !== 200) throw new Error('Thu Ký trả lời mã ' + tl.getResponseCode() + '. Nếu là 401, tạo lại tập lệnh trong phần Cài đặt.');
    var d = JSON.parse(tl.getContentText());
    if (d.kieu !== 'thu-ky-lich' || !Array.isArray(d.su_kien)) throw new Error('Dữ liệu từ Thu Ký không đúng dạng');

    var kho = PropertiesService.getScriptProperties();
    guiThuNhac(kho, d.thu_nhac || []);
    var lich = layLich(kho);
    chepVao(kho, lich, d.lich_chep || [], d.chep_tu);
    // Không có gì đổi thì thôi; mỗi 6 giờ vẫn đối chiếu lại một lần.
    if (kho.getProperty('bam') === d.bam && Date.now() - Number(kho.getProperty('luc') || 0) < 6 * 3600 * 1000) return;

    var muiGio = Session.getScriptTimeZone();
    var ngay = function (s) { return Utilities.parseDate(s, muiGio, 'yyyy-MM-dd'); };
    var dangCo = {};
    lich.getEvents(ngay(d.tu), ngay(d.den)).forEach(function (e) {
      var ma = e.getTag('thu_ky');
      if (!ma) return; // Sự kiện người dùng tự thêm vào lịch này thì để yên.
      if (dangCo[ma]) { e.deleteEvent(); return; }
      dangCo[ma] = e;
    });
    d.su_kien.forEach(function (s) {
      var cu = dangCo[s.ma];
      delete dangCo[s.ma];
      if (cu && cu.getTag('bam') === s.bam) return;
      var moi = s.ca_ngay
        ? lich.createAllDayEvent(s.tieu_de, ngay(s.bat_dau), ngay(s.ket_thuc), { description: s.mo_ta })
        : lich.createEvent(s.tieu_de, new Date(s.bat_dau), new Date(s.ket_thuc), { description: s.mo_ta });
      moi.setTag('thu_ky', s.ma);
      moi.removeAllReminders();
      s.nhac.forEach(function (phut) { moi.addPopupReminder(phut); });
      moi.setTag('bam', s.bam);
      if (cu) cu.deleteEvent();
    });
    // Còn lại là mục đã xoá hoặc đã huỷ trong Thu Ký. Sự kiện kết thúc trước khoảng lấy về không bị đụng tới.
    Object.keys(dangCo).forEach(function (ma) { dangCo[ma].deleteEvent(); });
    kho.setProperties({ bam: d.bam, luc: String(Date.now()) });
  } finally {
    khoaChay.releaseLock();
  }
}

/** Thu Ký đưa lại cùng một thư trong vài giờ; nhớ mã các thư đã gửi để không gửi hai lần. */
function guiThuNhac(kho, ds) {
  var daGui = JSON.parse(kho.getProperty('thu_da_gui') || '[]');
  ds.forEach(function (t) {
    if (daGui.indexOf(t.ma) >= 0) return;
    try {
      MailApp.sendEmail(Session.getEffectiveUser().getEmail(), t.tieu_de, t.noi_dung, { name: 'Thu Ký' });
      daGui.push(t.ma);
      kho.setProperty('thu_da_gui', JSON.stringify(daGui.slice(-20)));
    } catch (e) { console.log('Chưa gửi được thư nhắc: ' + e.message); } // Lịch vẫn phải chạy tiếp; lần sau gửi lại.
  });
}

/** Gửi tên các lịch, và sự kiện từ 30 ngày trước (hoặc từ đầu kỳ đánh giá đang mở) tới 180 ngày sau của những lịch đã chọn, sang Thu Ký. */
function chepVao(kho, lichThuKy, chon, chepTu) {
  var muiGio = Session.getScriptTimeZone();
  var chuoi = function (d, dang) { return Utilities.formatDate(d, muiGio, dang); };
  var tatCa = CalendarApp.getAllCalendars().filter(function (l) { return l.getId() !== lichThuKy.getId(); });
  var goi = { lich: tatCa.map(function (l) { return { id: l.getId(), ten: l.getName() }; }) };
  // Bỏ chọn hết thì vẫn gửi một danh sách rỗng, để Thu Ký gỡ phần đã chép.
  if (chon.length || kho.getProperty('da_chep')) {
    var dau = new Date(Date.now() - 30 * 864e5); var cuoi = new Date(Date.now() + 180 * 864e5);
    goi.tu = chuoi(dau, 'yyyy-MM-dd');
    if (chepTu && chepTu < goi.tu) goi.tu = chepTu;
    goi.den = chuoi(cuoi, 'yyyy-MM-dd');
    var ngay = function (s) { return Utilities.parseDate(s, muiGio, 'yyyy-MM-dd'); };
    goi.su_kien = [];
    tatCa.forEach(function (l) {
      if (chon.indexOf(l.getId()) < 0) return;
      l.getEvents(ngay(goi.tu), ngay(goi.den)).forEach(function (e) {
        if (e.getMyStatus() === CalendarApp.GuestStatus.NO) return;
        var caNgay = e.isAllDayEvent();
        var a = caNgay ? e.getAllDayStartDate() : e.getStartTime();
        // Google tính ngày cuối của sự kiện cả ngày là không gồm trong đó.
        var b = caNgay ? new Date(e.getAllDayEndDate().getTime() - 12 * 36e5) : e.getEndTime();
        // Thu Ký dùng giờ Việt Nam, kể cả khi tập lệnh ở múi giờ khác.
        var luc = function (d) { return caNgay ? chuoi(d, 'yyyy-MM-dd') : Utilities.formatDate(d, 'Asia/Ho_Chi_Minh', 'yyyy-MM-dd HH:mm'); };
        goi.su_kien.push({ ma: e.getId() + (e.isRecurringEvent() ? '@' + luc(a) : ''), lich: l.getId(), tieu_de: e.getTitle() || '(không tên)',
          noi: e.getLocation() || '', ca_ngay: caNgay, bat_dau: luc(a), ket_thuc: luc(b) });
      });
    });
  }
  // Khoảng ngày trượt mỗi ngày một lần nên ít nhất mỗi ngày cũng gửi lại một lần.
  var than = JSON.stringify(goi);
  var bam = Utilities.base64Encode(Utilities.computeDigest(Utilities.DigestAlgorithm.SHA_256, than, Utilities.Charset.UTF_8));
  if (kho.getProperty('bam_chep') === bam) return;
  var tl = UrlFetchApp.fetch(DIA_CHI.replace(/muc$/, 'su-kien'), { method: 'post', contentType: 'application/json', payload: than,
    headers: { 'X-Thu-Ky-Khoa': KHOA }, muteHttpExceptions: true, followRedirects: false });
  if (tl.getResponseCode() !== 200) { console.log('Chưa chép được sự kiện sang Thu Ký, mã ' + tl.getResponseCode()); return; }
  kho.setProperty('bam_chep', bam);
  if (chon.length) kho.setProperty('da_chep', '1'); else kho.deleteProperty('da_chep');
}

function layLich(kho) {
  var ma = kho.getProperty('lich');
  var lich = ma ? CalendarApp.getCalendarById(ma) : null;
  if (!lich) {
    lich = CalendarApp.createCalendar('Thu Ký', { timeZone: 'Asia/Ho_Chi_Minh', color: '#0F6B55' });
    kho.setProperty('lich', lich.getId());
    kho.deleteProperty('bam');
  }
  return lich;
}

/** Chạy hàm này nếu muốn gỡ: xoá lịch "Thu Ký" và dừng tự chạy. */
function goBo() {
  ScriptApp.getProjectTriggers().forEach(function (t) { ScriptApp.deleteTrigger(t); });
  var kho = PropertiesService.getScriptProperties();
  var lich = kho.getProperty('lich') && CalendarApp.getCalendarById(kho.getProperty('lich'));
  if (lich) lich.deleteCalendar();
  kho.deleteAllProperties();
}
