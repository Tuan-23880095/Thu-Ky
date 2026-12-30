/**
 * Thu Ký: gửi thư sang trang Thu Ký, mỗi ngày một lần và khi bấm nút lấy thư 1 năm trong Cài đặt.
 * Chạy hàm caiDat MỘT lần. Tập lệnh chỉ có quyền đọc thư: không gửi, sửa hay xoá được thư nào.
 * Tệp đính kèm chỉ được lấy khi bật trong Cài đặt và trạm trên máy nhà đang chạy; trạm lưu xong thì máy chủ xoá bản tạm.
 * Tập lệnh này chứa khoá riêng: không chia sẻ cho người khác.
 */
var DIA_CHI = '{{DIA_CHI}}';
var KHOA = '{{KHOA}}';
var MOI_LUOT = 25; // thư mỗi lần gửi
var THOI_GIAN = 270000; // Google dừng tập lệnh sau 6 phút, nên tự nghỉ ở phút 4,5 rồi lần sau làm tiếp.

function caiDat() {
  goBo();
  ScriptApp.newTrigger('nhip').timeBased().everyMinutes(10).create();
  nhip();
  console.log('Xong. Thư 7 ngày gần đây đã sang Thu Ký.');
}

/** Mỗi 10 phút hỏi Thu Ký có việc không. Thu Ký giữ giờ hẹn và chỗ đang làm dở, nên đổi giờ không phải sửa tập lệnh. */
function nhip() {
  var khoaChay = LockService.getScriptLock();
  if (!khoaChay.tryLock(1000)) return;
  try {
    var het = Date.now() + THOI_GIAN;
    var viec;
    while (Date.now() < het && (viec = gui({ hoi: true, tep: true, hop_thu: Gmail.Users.getProfile('me').emailAddress }).viec)) {
      if (!lam(viec, het)) return;
    }
  } finally {
    khoaChay.releaseLock();
  }
}

/** Trả về true khi đã làm xong việc được giao. Việc kiểu lạ (tập lệnh cũ hơn trang) thì thôi. */
function lam(viec, het) {
  if (viec.kieu === 'danh_muc') return layDanhMuc(viec, het);
  if (viec.kieu === 'tep') return layTep(viec, het);
  return (viec.kieu === 'ngay' || viec.kieu === 'nam') && layThu(viec, het);
}

function timMa(loc) {
  var ma = []; var trang;
  do {
    var ds = Gmail.Users.Messages.list('me', { q: loc, maxResults: 500, pageToken: trang });
    (ds.messages || []).forEach(function (m) { ma.push(m.id); });
    trang = ds.nextPageToken;
  } while (trang);
  return ma;
}

function layThu(viec, het) {
  var ma = timMa('after:' + viec.tu + ' before:' + viec.den + ' -in:chats -in:drafts');
  // Gmail trả thư mới trước. Lấy hằng ngày thì đi từ thư cũ; lấy cả năm thì đi lùi dần về quá khứ.
  if (viec.kieu === 'ngay') ma.reverse();
  var i = 0;
  do {
    var goi = []; var dai = 0;
    while (i < ma.length && goi.length < MOI_LUOT && dai < 2000000) {
      var t = docThu(ma[i++]);
      goi.push(t); dai += t.html.length + t.chu.length;
    }
    var xong = i >= ma.length;
    if (!gui({ kieu: viec.kieu, den: viec.den, thu: goi, xong: xong }).tiep) return true;
    if (!xong && Date.now() > het) return false;
  } while (!xong);
  return true;
}

/** Tên, cỡ và người gửi của từng tệp, từ thư cũ tới thư mới. Chưa lấy nội dung tệp. */
function layDanhMuc(viec, het) {
  var ma = timMa('has:attachment after:' + viec.tu + ' before:' + viec.den + ' -in:chats -in:drafts -from:me -category:promotions -category:social').reverse();
  var i = 0;
  do {
    var tep = []; var n = 0;
    while (i < ma.length && n++ < MOI_LUOT && tep.length < 500) {
      var m = Gmail.Users.Messages.get('me', ma[i++], { format: 'full' });
      timTep(m.payload).forEach(function (p) {
        tep.push({ ma: m.id, luong: m.threadId, luc: Number(m.internalDate), nguoi_gui: layDau(m.payload, 'from'), tieu_de: layDau(m.payload, 'subject'), phan: p.partId, ten: p.filename, co: p.body.size || 0 });
      });
    }
    var xong = i >= ma.length;
    gui({ kieu: 'danh_muc', den: viec.den, tep: tep.slice(0, 1000), xong: xong });
    if (!xong && Date.now() > het) return false;
  } while (!xong);
  return true;
}

function layTep(viec, het) {
  for (var i = 0; i < viec.tep.length; i++) {
    if (Date.now() > het) return false;
    var t = viec.tep[i]; var byte = null; var loi = '';
    try {
      var p = timTep(Gmail.Users.Messages.get('me', t.ma, { format: 'full' }).payload).filter(function (x) { return x.partId === t.phan; })[0];
      if (!p) loi = 'Tệp không còn trong thư.';
      else {
        byte = p.body.attachmentId ? Gmail.Users.Messages.Attachments.get('me', t.ma, p.body.attachmentId).data : p.body.data;
        if (typeof byte === 'string') byte = Utilities.base64DecodeWebSafe(byte);
        if (!byte || !byte.length) loi = 'Tệp rỗng.';
      }
    } catch (e) { loi = 'Không đọc được tệp từ hộp thư.'; }
    if (loi) gui({ kieu: 'tep_hong', id: t.id, loi: loi });
    else goiTrang(DIA_CHI.replace(/nap$/, 'tep') + '?id=' + t.id, 'application/octet-stream', byte);
  }
  return true;
}

/** Tệp đính kèm thật: bỏ ảnh chèn trong nội dung thư (logo, chữ ký). */
function timTep(p) {
  var ds = p.filename && p.body && !(/^image\//i.test(p.mimeType) && layDau(p, 'content-id') && !/^attachment/i.test(layDau(p, 'content-disposition'))) ? [p] : [];
  (p.parts || []).forEach(function (con) { ds = ds.concat(timTep(con)); });
  return ds;
}

function layDau(p, ten) {
  var h = (p.headers || []).filter(function (x) { return x.name.toLowerCase() === ten; })[0];
  return h ? h.value : '';
}

function gui(goi) {
  return goiTrang(DIA_CHI, 'application/json', JSON.stringify(goi));
}

function goiTrang(noi, kieu, than) {
  var tl = UrlFetchApp.fetch(noi, { method: 'post', contentType: kieu, payload: than,
    headers: { 'X-Thu-Ky-Khoa': KHOA }, muteHttpExceptions: true, followRedirects: false });
  if (tl.getResponseCode() !== 200) throw new Error('Thu Ký trả lời mã ' + tl.getResponseCode() + '. Nếu là 401, tạo lại tập lệnh trong phần Cài đặt.');
  return JSON.parse(tl.getContentText());
}

function docThu(ma) {
  var m = Gmail.Users.Messages.get('me', ma, { format: 'full' });
  var dau = {};
  (m.payload.headers || []).forEach(function (h) { dau[h.name.toLowerCase()] = h.value; });
  var nhan = m.labelIds || [];
  var html = layChu(m.payload, 'text/html');
  var tep = [];
  layTenTep(m.payload, tep);
  return { ma: m.id, luong: m.threadId, luc: Number(m.internalDate), nguoi_gui: dau.from || '', nguoi_nhan: dau.to || '', tieu_de: dau.subject || '',
    da_gui: nhan.indexOf('SENT') >= 0, quang_cao: nhan.indexOf('CATEGORY_PROMOTIONS') >= 0 || nhan.indexOf('CATEGORY_SOCIAL') >= 0,
    dinh_kem: tep, html: html.slice(0, 500000), chu: html ? '' : (layChu(m.payload, 'text/plain') || m.snippet || '').slice(0, 200000) };
}

/** Phần chữ đầu tiên đúng kiểu, bỏ qua tệp đính kèm. */
function layChu(p, kieu) {
  if (p.mimeType === kieu && !p.filename && p.body && p.body.data) {
    var byte = typeof p.body.data === 'string' ? Utilities.base64DecodeWebSafe(p.body.data) : p.body.data;
    var chu = Utilities.newBlob(byte).getDataAsString('UTF-8');
    var bang = (p.headers || []).map(function (h) { return h.name.toLowerCase() === 'content-type' && /charset="?([\w-]+)/i.exec(h.value); }).filter(Boolean)[0];
    if (chu.indexOf('\ufffd') >= 0 && bang && !/utf-?8/i.test(bang[1])) {
      try { chu = Utilities.newBlob(byte).getDataAsString(bang[1]); } catch (e) { /* bảng mã lạ: giữ bản UTF-8 */ }
    }
    return chu.trim();
  }
  return (p.parts || []).reduce(function (co, con) { return co || layChu(con, kieu); }, '');
}

function layTenTep(p, tep) {
  if (p.filename) tep.push(p.filename);
  (p.parts || []).forEach(function (con) { layTenTep(con, tep); });
}

/** Chạy hàm này nếu muốn dừng hẳn. */
function goBo() {
  ScriptApp.getProjectTriggers().forEach(function (t) { ScriptApp.deleteTrigger(t); });
}
