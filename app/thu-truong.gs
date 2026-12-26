/**
 * Thu Ký: gửi thư sang trang Thu Ký, mỗi ngày một lần và khi bấm nút lấy thư 1 năm trong Cài đặt.
 * Chạy hàm caiDat MỘT lần. Tập lệnh chỉ có quyền đọc thư: không gửi, sửa hay xoá được thư nào, và không lấy tệp đính kèm.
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
    while (Date.now() < het && (viec = gui({ hoi: true, hop_thu: Gmail.Users.getProfile('me').emailAddress }).viec)) {
      if (!layThu(viec, het)) return;
    }
  } finally {
    khoaChay.releaseLock();
  }
}

/** Trả về true khi đã làm xong việc được giao. */
function layThu(viec, het) {
  var ma = []; var trang;
  do {
    var ds = Gmail.Users.Messages.list('me', { q: 'after:' + viec.tu + ' before:' + viec.den + ' -in:chats -in:drafts', maxResults: 500, pageToken: trang });
    (ds.messages || []).forEach(function (m) { ma.push(m.id); });
    trang = ds.nextPageToken;
  } while (trang);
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

function gui(goi) {
  var tl = UrlFetchApp.fetch(DIA_CHI, { method: 'post', contentType: 'application/json', payload: JSON.stringify(goi),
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
