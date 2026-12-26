'use strict';
// Chạy app/thu-truong.gs với Gmail giả và máy chủ giả. Chạy: node tests/thu-truong.cjs
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const b64 = (s, bang = 'utf8') => [...Buffer.from(s, bang)]; // Apps Script trả thân thư dạng mảng byte
const phan = (mimeType, s, them = {}) => ({ mimeType, filename: '', headers: [], body: { data: b64(s) }, ...them });
const hop = [];
const them = (id, luc, payload, labelIds = []) => hop.unshift({ id, threadId: 'l' + id, internalDate: String(luc), snippet: 'trích', labelIds, payload: { headers: [{ name: 'Subject', value: id }, { name: 'From', value: 'A <a@x>' }], ...payload } });
let hen = []; const gui = []; let viec = []; let ma = 200; let gio = 0; let tiep = true; const hoi = [];
const mt = {
  console: { log() {} }, JSON, Number, String, Math, Error, Date: { now: () => gio },
  LockService: { getScriptLock: () => ({ tryLock: () => true, releaseLock() {} }) },
  ScriptApp: { getProjectTriggers: () => hen.slice(), deleteTrigger: (t) => { hen = hen.filter((x) => x !== t); }, newTrigger: (f) => ({ timeBased: () => ({ everyMinutes: (n) => ({ create: () => hen.push([f, n]) }) }) }) },
  Utilities: { newBlob: (b) => ({ getDataAsString: (bang) => new TextDecoder(bang).decode(Uint8Array.from(b)) }), base64DecodeWebSafe: (s) => [...Buffer.from(s, 'base64url')] },
  UrlFetchApp: { fetch: (u, o) => {
    assert.strictEqual(u, 'https://x/api/thu/nap'); assert.strictEqual(o.headers['X-Thu-Ky-Khoa'], 'k');
    const d = JSON.parse(o.payload);
    if (!d.hoi) { gui.push(d); gio += 100000; } else hoi.push(d);
    return { getResponseCode: () => ma, getContentText: () => JSON.stringify(d.hoi ? { viec: viec.shift() || null } : { tiep }) };
  } },
  Gmail: { Users: { getProfile: () => ({ emailAddress: 'thu@x' }), Messages: {
    list: (_, o) => { // hai trang
      const [, a, b] = /^after:(\d+) before:(\d+) -in:chats -in:drafts$/.exec(o.q);
      const ds = hop.filter((m) => m.internalDate / 1000 >= a && m.internalDate / 1000 < b);
      const i = Number(o.pageToken || 0);
      return { messages: ds.length ? ds.slice(i, i + 20).map((m) => ({ id: m.id })) : undefined, nextPageToken: i + 20 < ds.length ? String(i + 20) : undefined };
    },
    get: (_, id) => hop.find((m) => m.id === id) } } },
};
vm.createContext(mt);
vm.runInContext(fs.readFileSync(path.join(__dirname, '../app/thu-truong.gs'), 'utf8').replace('{{KHOA}}', 'k').replace('{{DIA_CHI}}', 'https://x/api/thu/nap'), mt);

them('html', 1000e3, { mimeType: 'multipart/mixed', parts: [{ mimeType: 'multipart/alternative', parts: [phan('text/plain', 'chữ'), phan('text/html', '<b>chào</b>')] },
  { mimeType: 'text/plain', filename: 'bí mật.txt', body: { data: b64('không được gửi') } }, { mimeType: 'application/pdf', filename: 'a.pdf', body: { attachmentId: 'z' } }] }, ['SENT']);
them('cu', 1001e3, phan('text/plain', '\xe9t\xe9', { body: { data: b64('\xe9t\xe9', 'latin1') }, headers: [{ name: 'Content-Type', value: 'text/plain; charset="windows-1252"' }] }), ['CATEGORY_PROMOTIONS']);
them('rong', 1002e3, { mimeType: 'application/pdf', filename: 'b.pdf', body: { attachmentId: 'y' } });
viec = [{ kieu: 'ngay', tu: 1, den: 2000 }];
mt.caiDat();
assert.deepStrictEqual(hen, [['nhip', 10]]);
assert.strictEqual(hoi[0].hop_thu, 'thu@x');
assert.strictEqual(gui.length, 1);
assert.deepStrictEqual(gui[0].thu.map((t) => [t.ma, t.html, t.chu, t.da_gui, t.quang_cao, t.dinh_kem]),
  [['html', '<b>chào</b>', '', true, false, ['bí mật.txt', 'a.pdf']], ['cu', '', 'été', false, true, []], ['rong', '', 'trích', false, false, ['b.pdf']]], 'từ thư cũ, không kèm tệp');
assert(!JSON.stringify(gui).includes('không được gửi'));
assert.strictEqual(gui[0].xong, true);

// Lấy cả năm: đi lùi, tự nghỉ khi gần hết giờ, không bỏ sót.
for (let i = 0; i < 120; i++) them('n' + i, (3000 + i) * 1e3, phan('text/plain', 'x'));
gui.length = 0; gio = 0;
viec = [{ kieu: 'nam', tu: 2500, den: 9000 }, { kieu: 'nam', tu: 1, den: 2 }];
mt.nhip();
assert.deepStrictEqual(gui.map((g) => [g.thu.length, g.thu[0].ma, g.xong]), [[25, 'n119', false], [25, 'n94', false], [25, 'n69', false]], 'nghỉ sau khoảng 4,5 phút');
assert.strictEqual(viec.length, 1, 'hết giờ thì không hỏi thêm việc');
gui.length = 0; viec = [{ kieu: 'nam', tu: 2500, den: 3046 }];
mt.nhip();
assert.deepStrictEqual([gui.map((g) => g.thu.length), gui[1].xong], [[25, 21], true]);
gui.length = 0; tiep = false; viec = [{ kieu: 'nam', tu: 2500, den: 9000 }];
mt.nhip();
assert.strictEqual(gui.length, 1, 'bấm Dừng thì thôi');
tiep = true; gui.length = 0; viec = [{ kieu: 'ngay', tu: 1, den: 2 }];
mt.nhip();
assert.deepStrictEqual([gui.length, gui[0].thu, gui[0].xong], [1, [], true], 'không có thư vẫn báo xong');
ma = 401; assert.throws(() => mt.nhip(), /401/);
mt.goBo(); assert.strictEqual(hen.length, 0);
console.log('Đạt phép thử tập lệnh thư trường');
