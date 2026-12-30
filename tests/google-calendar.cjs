'use strict';
// Chạy app/google-calendar.gs với các dịch vụ Google giả. Chạy: node tests/google-calendar.cjs
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const ngay = (s) => new Date(s + 'T00:00:00+07:00');
let traLoi = null; let ma = 200; let dauGui = null;
const tatCaLich = {}; const thuocTinh = {}; let hen = []; let soTao = 0;
function taoSuKien(lich, ten, dau, cuoi, caNgay) {
  soTao++;
  const the = {}; const nhac = ['mặc định'];
  const e = { ten, dau, cuoi, caNgay, nhac, setTag: (k, v) => { the[k] = v; return e; }, getTag: (k) => (k in the ? the[k] : null),
    removeAllReminders: () => { nhac.length = 0; return e; },
    addPopupReminder: (p) => { assert(p >= 5 && p <= 40320); nhac.push(p); assert(nhac.length <= 5); return e; },
    getStartTime: () => dau, deleteEvent: () => { const i = lich.ds.indexOf(e); assert(i >= 0); lich.ds.splice(i, 1); } };
  lich.ds.push(e);
  return e;
}
function taoLich(ten) {
  const id = 'lich' + (Object.keys(tatCaLich).length + 1);
  const l = { ten, ds: [], getId: () => id, getEvents: (a, b) => l.ds.filter((e) => e.dau < b && e.cuoi > a),
    createEvent: (t, a, b) => { assert(a < b); return taoSuKien(l, t, a, b, false); },
    createAllDayEvent: (t, a, b) => { assert(a < b); return taoSuKien(l, t, a, b, true); }, deleteCalendar: () => { delete tatCaLich[id]; } };
  tatCaLich[id] = l;
  return l;
}
const guiDi = []; const thuDi = []; let hongThu = false;
const lichRieng = { getId: () => 'day@x', getName: () => 'giang day', getEvents: () => suKienRieng };
let suKienRieng = [];
const fmt = (d, tz, dang) => { const s = new Date(d.getTime() + 7 * 36e5).toISOString(); return dang === 'yyyy-MM-dd' ? s.slice(0, 10) : s.slice(0, 16).replace('T', ' '); };
const moiTruong = {
  console: { log() {} }, Date, JSON, Array, Object, Number, String, Error,
  UrlFetchApp: { fetch: (u, o) => { if (o.method === 'post') { assert(u.endsWith('/api/google/su-kien')); guiDi.push(JSON.parse(o.payload)); return { getResponseCode: () => ma }; } dauGui = o.headers; return { getResponseCode: () => ma, getContentText: () => JSON.stringify(traLoi) }; } },
  PropertiesService: { getScriptProperties: () => ({ getProperty: (k) => (k in thuocTinh ? thuocTinh[k] : null), setProperty: (k, v) => { thuocTinh[k] = v; }, setProperties: (o) => Object.assign(thuocTinh, o), deleteProperty: (k) => { delete thuocTinh[k]; }, deleteAllProperties: () => { for (const k in thuocTinh) delete thuocTinh[k]; } }) },
  LockService: { getScriptLock: () => ({ tryLock: () => true, releaseLock() {} }) },
  ScriptApp: { getProjectTriggers: () => hen.slice(), deleteTrigger: (t) => { hen = hen.filter((x) => x !== t); }, newTrigger: (f) => ({ timeBased: () => ({ everyMinutes: (n) => { assert([1, 5, 10, 15, 30].includes(n)); return { create: () => hen.push({ getHandlerFunction: () => f }) }; } }) }) },
  CalendarApp: { getCalendarById: (id) => tatCaLich[id] || null, createCalendar: taoLich, getAllCalendars: () => [...Object.values(tatCaLich), lichRieng], GuestStatus: { NO: 'NO' } },
  MailApp: { sendEmail: (toi, td) => { if (hongThu) throw new Error('hết lượt'); thuDi.push([toi, td]); } },
  Session: { getScriptTimeZone: () => 'Asia/Ho_Chi_Minh', getEffectiveUser: () => ({ getEmail: () => 'toi@x' }) }, Utilities: { parseDate: (s) => ngay(s), formatDate: fmt, base64Encode: String, computeDigest: (a, s) => s, DigestAlgorithm: {}, Charset: {} },
};
vm.createContext(moiTruong);
vm.runInContext(fs.readFileSync(path.join(__dirname, '../app/google-calendar.gs'), 'utf8').replace('{{KHOA}}', 'khoa-thu').replace('{{DIA_CHI}}', 'https://x/api/google/muc'), moiTruong);

const sk = (m, bam, them = {}) => ({ ma: m, bam, tieu_de: m, mo_ta: '', ca_ngay: false, bat_dau: '2027-01-05T09:00:00+07:00', ket_thuc: '2027-01-05T10:00:00+07:00', nhac: [30], ...them });
const goiVe = (ds, bam) => { traLoi = { kieu: 'thu-ky-lich', tu: '2026-11-26', den: '2028-01-30', bam, su_kien: ds }; };

goiVe([sk('a', '1'), sk('b', '1', { ca_ngay: true, bat_dau: '2027-01-08', ket_thuc: '2027-01-09', nhac: [960, 3840] })], 'v1');
moiTruong.caiDat(); moiTruong.caiDat();
const lich = Object.values(tatCaLich)[0];
assert.strictEqual(Object.keys(tatCaLich).length, 1, 'chỉ tạo một lịch');
assert.strictEqual(hen.length, 1, 'chạy cài đặt hai lần vẫn một lịch hẹn');
assert.strictEqual(lich.ds.length, 2);
assert.strictEqual(dauGui['X-Thu-Ky-Khoa'], 'khoa-thu');
assert.deepStrictEqual([...lich.ds.find((e) => e.ten === 'b').nhac], [960, 3840]);
assert.strictEqual(+lich.ds.find((e) => e.ten === 'a').dau, Date.UTC(2027, 0, 5, 2));

taoSuKien(lich, 'người dùng tự thêm', ngay('2027-01-06'), ngay('2027-01-07'), true);
const cu = taoSuKien(lich, 'dự án cũ', ngay('2026-01-01'), ngay('2026-11-20'), true).setTag('thu_ky', 'cu');
let truoc = soTao;
goiVe([sk('a', '1'), sk('c', '1')], 'v2');
moiTruong.dongBo();
assert.deepStrictEqual(lich.ds.map((e) => e.ten).sort(), ['a', 'c', 'dự án cũ', 'người dùng tự thêm'].sort(), 'xoá b, thêm c, giữ phần còn lại');
assert.strictEqual(soTao - truoc, 1, 'mục không đổi thì không tạo lại');
assert(lich.ds.includes(cu));

goiVe([sk('a', '2', { bat_dau: '2027-01-06T09:00:00+07:00', ket_thuc: '2027-01-06T10:00:00+07:00' }), sk('c', '1')], 'v3');
moiTruong.dongBo();
assert.strictEqual(lich.ds.filter((e) => e.ten === 'a').length, 1, 'dời giờ không để lại bản cũ');
truoc = soTao; moiTruong.dongBo();
assert.strictEqual(soTao, truoc);

const con = lich.ds.length;
ma = 500; assert.throws(() => moiTruong.dongBo()); ma = 200;
traLoi = { loi: 'x' }; assert.throws(() => moiTruong.dongBo());
assert.strictEqual(lich.ds.length, con, 'máy chủ lỗi thì lịch còn nguyên');
// Chép sự kiện từ các lịch khác
assert.deepStrictEqual(guiDi.splice(0, 1) && guiDi, [{ lich: [{ id: 'day@x', ten: 'giang day' }] }], 'chưa chọn thì chỉ gửi tên lịch, mỗi lần cài đặt một lần, không kể lịch Thu Ký');
const skR = (ma, a, b, them = {}) => ({ getId: () => ma, getTitle: () => ma, getLocation: () => '', getMyStatus: () => 'YES', isRecurringEvent: () => false, isAllDayEvent: () => false, getStartTime: () => new Date(a), getEndTime: () => new Date(b), ...them });
suKienRieng = [skR('mot', '2027-01-05T00:30:00Z', '2027-01-05T02:30:00Z'), skR('lap', '2027-01-06T00:30:00Z', '2027-01-06T02:30:00Z', { isRecurringEvent: () => true }), skR('tuChoi', 0, 1, { getMyStatus: () => 'NO' }),
  skR('caNgay', 0, 1, { isAllDayEvent: () => true, getAllDayStartDate: () => ngay('2027-01-08'), getAllDayEndDate: () => ngay('2027-01-10') })];
goiVe([sk('a', '2')], 'v4'); traLoi.lich_chep = ['day@x'];
moiTruong.dongBo(); moiTruong.dongBo();
assert.strictEqual(guiDi.length, 2, 'không đổi thì không gửi lại');
assert.deepStrictEqual(guiDi[1].su_kien.map((s) => [s.ma, s.ca_ngay, s.bat_dau, s.ket_thuc]), [['mot', false, '2027-01-05 07:30', '2027-01-05 09:30'], ['lap@2027-01-06 07:30', false, '2027-01-06 07:30', '2027-01-06 09:30'], ['caNgay', true, '2027-01-08', '2027-01-09']]);
traLoi.chep_tu = '2020-11-01'; moiTruong.dongBo(); assert.strictEqual(guiDi.pop().tu, '2020-11-01', 'chép từ đầu kỳ đánh giá');
traLoi.chep_tu = '2999-01-01'; moiTruong.dongBo(); assert(guiDi.pop().tu < '2999', 'kỳ chưa tới thì vẫn từ 30 ngày trước'); delete traLoi.chep_tu;
traLoi.lich_chep = []; moiTruong.dongBo(); moiTruong.dongBo();
assert.deepStrictEqual([guiDi.length, guiDi[2].su_kien, 'su_kien' in guiDi[3]], [4, [], false], 'bỏ chọn thì gửi danh sách rỗng một lần');
// Thư nhắc
traLoi.thu_nhac = [{ ma: 'sang:1', tieu_de: 'Sáng', noi_dung: 'x' }];
hongThu = true; moiTruong.dongBo(); hongThu = false;
moiTruong.dongBo(); moiTruong.dongBo(); moiTruong.caiDat();
assert.deepStrictEqual(thuDi, [['toi@x', 'Sáng']], 'gửi cho chính mình đúng một lần, hỏng thì gửi lại');
moiTruong.goBo();
assert.strictEqual(Object.keys(tatCaLich).length + hen.length, 0);
console.log('Đạt phép thử tập lệnh Google Calendar');
