/**
 * Thu Ký: đưa việc có ngày giờ sang Google Calendar và đặt lời nhắc.
 * Chạy hàm caiDat MỘT lần. Sau đó tập lệnh tự chạy mỗi 10 phút.
 * Chỉ đụng vào lịch riêng tên "Thu Ký" do chính nó tạo ra, không đọc hay sửa lịch khác.
 * Tập lệnh này chứa khoá riêng: không chia sẻ cho người khác.
 */
var DIA_CHI = '{{DIA_CHI}}';
var KHOA = '{{KHOA}}';

function caiDat() {
  var kho = PropertiesService.getScriptProperties();
  kho.deleteProperty('bam');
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
    var lich = layLich(kho);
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
