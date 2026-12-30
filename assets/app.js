'use strict';
(() => {
  const GOC = document.body.dataset.goc;
  const LOGO = document.body.dataset.logo;
  const app = document.getElementById('app');
  const bao = document.getElementById('bao');
  const DANG = { moc: 'Mốc giờ hoặc ngày', han: 'Hạn', khoang: 'Khoảng ngày', ghi_chu: 'Chỉ trong nhật ký' };
  const THU = ['Chủ nhật', 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy'];
  let loai = [];
  let doiManHinh = 0; // tăng mỗi lần chuyển màn hình, để bỏ kết quả tải về muộn
  let lamMoi = null; // hàm tải lại màn hình đang mở

  // ---- Tiện ích ----

  /** Dựng phần tử. Chữ luôn vào dưới dạng văn bản, không bao giờ là HTML. */
  function h(ten, tt = {}, ...con) {
    const [the, ...lop] = ten.split('.');
    const el = document.createElement(the || 'div');
    if (lop.length) el.className = lop.join(' ');
    for (const [k, v] of Object.entries(tt)) {
      if (v === undefined || v === null || v === false) continue;
      if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
      else if (k === 'mau') el.style.backgroundColor = v;
      else if (k in el && k !== 'list' && k !== 'form') el[k] = v;
      else el.setAttribute(k, v === true ? '' : v);
    }
    el.append(...con.flat().filter((c) => c !== null && c !== undefined && c !== false));
    return el;
  }

  class Loi extends Error {
    constructor(thongBao, ma, kem) { super(thongBao); this.ma = ma; this.kem = kem; }
  }

  async function goi(cach, duong, than) {
    let tl;
    try {
      tl = await fetch(GOC + 'api/' + duong, {
        method: cach,
        headers: cach === 'GET' ? {} : { 'Content-Type': 'application/json' },
        body: cach === 'GET' ? undefined : JSON.stringify(than || {}),
      });
    } catch {
      throw new Loi('Không có kết nối mạng.', 0);
    }
    const d = await tl.json().catch(() => null);
    if (!tl.ok) {
      if (tl.status === 401 && duong !== 'dang-nhap') { manDangNhap(); }
      throw new Loi((d && d.loi) || 'Máy chủ không trả lời đúng. Hãy thử lại.', tl.status, d);
    }
    return d;
  }

  let henBao;
  function thongBao(chu, nut) {
    clearTimeout(henBao);
    bao.replaceChildren(h('div', {}, h('span', {}, chu),
      nut ? h('button', { onclick: () => { bao.replaceChildren(); nut.lam(); } }, nut.ten) : h('button', { onclick: () => bao.replaceChildren(), ariaLabel: 'Đóng thông báo' }, 'Đóng')));
    henBao = setTimeout(() => bao.replaceChildren(), nut ? 9000 : 5000);
  }
  const baoLoi = (e) => { if (e.ma !== 401) thongBao(e instanceof Loi ? e.message : 'Trang gặp lỗi: ' + e.message); };

  const hai = (n) => String(n).padStart(2, '0');
  const chuoiNgay = (d) => `${d.getFullYear()}-${hai(d.getMonth() + 1)}-${hai(d.getDate())}`;
  const doc = (s) => { const [y, m, d] = s.slice(0, 10).split('-').map(Number); return new Date(y, m - 1, d); };
  const congNgay = (s, n) => { const d = doc(s); d.setDate(d.getDate() + n); return chuoiNgay(d); };
  const cachNgay = (a, b) => Math.round((doc(b) - doc(a)) / 864e5);
  /** Hôm nay theo giờ Việt Nam, kể cả khi máy đang ở múi giờ khác. */
  const homNay = () => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Ho_Chi_Minh', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
  const gio = (s) => s.slice(11, 16);
  function ngayNgan(s) {
    const cach = cachNgay(homNay(), s);
    if (cach === 0) return 'hôm nay';
    if (cach === 1) return 'ngày mai';
    if (cach === -1) return 'hôm qua';
    const d = doc(s);
    const nam = d.getFullYear() === doc(homNay()).getFullYear() ? '' : '/' + d.getFullYear();
    return `${THU[d.getDay()].toLowerCase()} ${hai(d.getDate())}/${hai(d.getMonth() + 1)}${nam}`;
  }
  function ngayDai(s) { const d = doc(s); return `${THU[d.getDay()]}, ${d.getDate()} tháng ${d.getMonth() + 1}, ${d.getFullYear()}`; }
  const loaiCua = (ma) => loai.find((l) => l.ma === ma) || { ma, ten: ma, dang: 'ghi_chu', mau: '#4A5B66' };

  function moTaLuc(m, dang) {
    if (dang === 'han' && m.han) return 'hạn ' + ngayNgan(m.han) + (m.ca_ngay ? '' : ' ' + gio(m.han));
    if (dang === 'khoang' && m.bat_dau) return ngayNgan(m.bat_dau) + (m.ket_thuc ? ' đến ' + ngayNgan(m.ket_thuc) : '');
    if (dang === 'moc' && m.bat_dau) {
      let s = ngayNgan(m.bat_dau) + (m.ca_ngay ? '' : ' ' + gio(m.bat_dau));
      if (m.ket_thuc) {
        const cung = m.ket_thuc.slice(0, 10) === m.bat_dau.slice(0, 10);
        s += ' đến ' + (cung ? gio(m.ket_thuc) : ngayNgan(m.ket_thuc) + (m.ca_ngay ? '' : ' ' + gio(m.ket_thuc)));
      }
      return s;
    }
    return 'nhật ký ' + ngayNgan(m.ngay) + (m.bat_dau && !m.ca_ngay ? ' ' + gio(m.bat_dau) : '');
  }

  function chonLoai(ma, khiDoi) {
    return h('select', { ariaLabel: 'Loại', onchange: (e) => khiDoi(e.target.value) },
      loai.filter((l) => !l.an || l.ma === ma).map((l) => h('option', { value: l.ma, selected: l.ma === ma }, l.ten)));
  }

  /** Các ô ngày giờ đúng với dạng của loại. doc() trả về phần cần gửi lên máy chủ. */
  function oNgay(m, dang) {
    const n = (s) => (s ? s.slice(0, 10) : '');
    const g = (s) => (s && !m.ca_ngay ? gio(s) : '');
    const mac = n(m.bat_dau) || n(m.han) || m.ngay;
    const o = (ten, kieu, gt) => { const i = h('input', { type: kieu, value: gt }); return [h('label.o', {}, ten, i), i]; };
    const el = h('div.o-ngay.hang');
    const ghep = (ngay, gioChu) => (ngay ? ngay + (gioChu ? ' ' + gioChu : '') : null);
    if (dang === 'han') {
      const [a, ngay] = o('Ngày hạn', 'date', n(m.han) || n(m.ket_thuc) || mac);
      const [b, gi] = o('Giờ (không bắt buộc)', 'time', g(m.han));
      el.append(a, b);
      return { el, doc: () => ({ han: ghep(ngay.value, gi.value), ca_ngay: !gi.value }) };
    }
    if (dang === 'khoang') {
      const [a, tu] = o('Từ ngày', 'date', mac);
      const [b, den] = o('Đến ngày', 'date', n(m.ket_thuc) || mac);
      el.append(a, b);
      return { el, doc: () => ({ bat_dau: tu.value || null, ket_thuc: den.value || null, ca_ngay: true }) };
    }
    if (dang === 'moc') {
      const [a, tu] = o('Ngày', 'date', mac);
      const [b, gTu] = o('Từ giờ', 'time', g(m.bat_dau));
      const [c, gDen] = o('Đến giờ', 'time', g(m.ket_thuc));
      const [d, den] = o('Đến ngày (nếu nhiều ngày)', 'date', n(m.ket_thuc) && n(m.ket_thuc) !== mac ? n(m.ket_thuc) : '');
      el.append(a, b, c, d);
      return { el, doc: () => ({
        bat_dau: ghep(tu.value, gTu.value),
        ket_thuc: den.value || (gTu.value && gDen.value) ? ghep(den.value || tu.value, gTu.value ? gDen.value || gTu.value : '') : null,
        ca_ngay: !gTu.value,
      }) };
    }
    const [a, ngay] = o('Ngày nhật ký', 'date', m.ngay);
    const [b, gi] = o('Giờ (không bắt buộc)', 'time', g(m.bat_dau));
    el.append(a, b);
    return { el, doc: () => ({ ngay: ngay.value || m.ngay, bat_dau: gi.value ? ghep(ngay.value || m.ngay, gi.value) : null, ca_ngay: !gi.value }) };
  }

  // ---- Mục ----

  async function suaMuc(m, sua, chu) {
    try {
      const moi = await goi('PATCH', 'muc/' + m.id, { ...sua, phien_ban: m.phien_ban });
      if (chu) thongBao(chu, { ten: 'Hoàn tác', lam: () => goi('POST', `muc/${m.id}/hoan-tac`).then(taiLai, baoLoi) });
      taiLai();
      return moi;
    } catch (e) {
      baoLoi(e);
      if (e.ma === 409) taiLai();
      return null;
    }
  }
  async function xoaMuc(m) {
    try {
      await goi('DELETE', 'muc/' + m.id, { phien_ban: m.phien_ban });
      thongBao('Đã chuyển vào thùng rác', { ten: 'Khôi phục', lam: () => goi('POST', `muc/${m.id}/khoi-phuc`).then(taiLai, baoLoi) });
      taiLai();
      return true;
    } catch (e) { baoLoi(e); if (e.ma === 409) taiLai(); return false; }
  }
  const taiLai = () => { if (lamMoi) lamMoi(); };

  const NGUON = { hop_viec: 'Hộp việc', hop_viec_da: 'Hộp việc', google: 'Google Calendar', thu: 'thư trường' };
  const NHOM_THU = { han: 'Có thời hạn', lich: 'Có lịch', can_lam: 'Cần trả lời', tin: 'Thông tin', da_gui: 'Đã gửi', quang_cao: 'Quảng cáo' };

  const THUOC = { truong: 'Trường', ca_nhan: 'Cá nhân', chua_ro: 'Chưa rõ' };

  function dongMuc(m, { luc = '', ngoai = false, xemLai = false, doi = false } = {}) {
    const quaHan = m.dang === 'han' && m.trang_thai === 'mo' ? cachNgay(homNay(), m.han) : null;
    const tichDuoc = m.dang !== 'ghi_chu';
    const nhieuDong = m.noi_dung.includes('\n') ? m.noi_dung.slice(m.noi_dung.indexOf('\n') + 1).trim() : '';
    return h('li', { className: m.trang_thai !== 'mo' ? 'xong' : '' },
      xemLai ? null : h('span.luc', {}, luc),
      h('div.than', {},
        h('button.ten', { type: 'button', onclick: () => moMuc(m) }, (m.quan_trong ? '❗ ' : '') + m.tieu_de),
        h('div.phu', {},
          h('span', {}, h('span.cham', { mau: loaiCua(m.loai).mau }), m.loai_ten),
          ngoai && h('span', { className: quaHan !== null && quaHan < 0 ? 'gap' : quaHan !== null && quaHan <= 3 ? 'sap' : '' },
            quaHan !== null && quaHan < 0 ? `quá hạn ${-quaHan} ngày` : moTaLuc(m, m.dang)),
          NGUON[m.nguon] && h('span', {}, 'từ ' + NGUON[m.nguon]),
          m.du_an_ten && h('a', { href: '#/du-an/' + m.du_an_id }, m.du_an_ten),
          m.thuoc === 'truong' && h('span.truong', {}, 'Trường'),
          m.nhan.map((n) => h('span', {}, '#' + n)),
          m.rieng_tu && h('span', {}, 'Riêng tư'),
          m.trang_thai === 'huy' && h('span', {}, 'Đã huỷ')),
        doi && quaHan !== null && quaHan <= 0 && h('button.chu', { type: 'button', onclick: () => {
          const mai = congNgay(homNay(), 1);
          suaMuc(m, { han: mai + (m.ca_ngay ? '' : ' ' + gio(m.han)) }, 'Đã dời sang ngày mai');
        } }, 'Dời sang ngày mai'),
        nhieuDong && h('p.nd', {}, nhieuDong),
        xemLai && h('p.nd', {}, m.ly_do ? m.ly_do + '. ' : '', 'Đang hiểu là: ' + moTaLuc(m, m.dang) + '.'),
        xemLai && h('div.hang', {},
          h('button', { type: 'button', onclick: () => suaMuc(m, { can_xem_lai: false }, 'Đã giữ như vậy') }, 'Đúng rồi'),
          h('button', { type: 'button', onclick: () => moMuc(m) }, 'Sửa'))),
      tichDuoc && !xemLai ? h('input', { type: 'checkbox', checked: m.trang_thai === 'xong', ariaLabel: 'Đã xong: ' + m.tieu_de,
        onchange: (e) => suaMuc(m, { trang_thai: e.target.checked ? 'xong' : 'mo' }, e.target.checked ? 'Đã xong' : 'Đã mở lại') }) : null);
  }

  function dongThu(t, ngay) {
    const dong = h('li', { 'data-thu': t.ma },
      h('span.luc', {}, gio(t.luc)),
      h('details.than', {}, h('summary', {}, h('span', {}, t.tieu_de || '(không tiêu đề)', h('span.phu', {}, h('span', {}, NHOM_THU[t.nhom]), h('span', {}, (t.nhom === 'da_gui' ? 'đến ' : 'từ ') + t.nguoi)),
        t.tom_tat && h('span.tom-tat', {}, t.tom_tat))),
        t.dinh_kem && h('p.mo', {}, 'Tệp đính kèm, xem trong Gmail: ' + t.dinh_kem),
        h('pre.gui', { tabIndex: 0 }, t.noi_dung || '(không có chữ)'),
        h('div.hang', {}, h('a', { href: t.duong_dan, target: '_blank', rel: 'noopener' }, 'Mở trong Gmail'),
          h('button', { type: 'button', onclick: async (e) => {
            e.target.disabled = true;
            try { const m = await goi('POST', 'ghi', { cau: (t.tieu_de || 'Thư từ ' + t.nguoi) + `\nThư từ ${t.nguoi}`, ngay }); taiLai(); moMuc(m); } catch (e2) { baoLoi(e2); e.target.disabled = false; }
          } }, 'Ghi thành mục'),
          t.gemini && h('button', { type: 'button', onclick: async (e) => {
            e.target.disabled = true; e.target.textContent = 'Gemini đang đọc…';
            try { Object.assign(t, await goi('POST', 'gemini/thu', { ma: t.ma })); const moi = dongThu(t, ngay); moi.querySelector('details').open = true; dong.replaceWith(moi); thongBao('Gemini đã đọc xong thư'); } catch (e2) { baoLoi(e2); e.target.disabled = false; e.target.textContent = 'Nhờ Gemini đọc'; }
          } }, t.tom_tat ? 'Nhờ Gemini đọc lại' : 'Nhờ Gemini đọc'))));
    return dong;
  }

  async function moMuc(m) {
    let duAn = [];
    try {
      [m, duAn] = await Promise.all([goi('GET', 'muc/' + m.id), goi('GET', 'du-an')]);
    } catch (e) { baoLoi(e); if (e.ma === 404) taiLai(); return; }
    let ma = m.loai;
    let ngay = oNgay(m, m.dang);
    let daDoiNgay = false;
    const khungNgay = h('div', { oninput: () => { daDoiNgay = true; } }, ngay.el);
    const tieuDe = h('input', { type: 'text', value: m.tieu_de, maxLength: 300, required: true });
    const chonDuAn = h('select', {}, h('option', { value: '' }, 'Không thuộc dự án'),
      duAn.filter((d) => d.id !== m.id).map((d) => h('option', { value: d.id, selected: d.id === m.du_an_id }, d.tieu_de)));
    const oDuAn = h('label.o', { className: 'o' + (m.dang === 'khoang' ? ' an' : '') }, 'Dự án', chonDuAn);
    const nhan = h('input', { type: 'text', value: m.nhan.map((n) => '#' + n).join(' '), placeholder: '#nhãn' });
    const thuocCu = m.thuoc_tay ? m.thuoc : '';
    const thuoc = h('select', {}, h('option', { value: '' }, 'Để Thu Ký tự nhận' + (m.thuoc_tay ? '' : `: ${THUOC[m.thuoc]}`)), ['truong', 'ca_nhan'].map((v) => h('option', { value: v, selected: v === thuocCu }, THUOC[v])));
    const quanTrong = h('input', { type: 'checkbox', checked: m.quan_trong });
    const riengTu = h('input', { type: 'checkbox', checked: m.rieng_tu });
    const trangThai = h('select', {}, [['mo', 'Chưa xong'], ['xong', 'Đã xong'], ['huy', 'Đã huỷ']].map(([v, t]) => h('option', { value: v, selected: v === m.trang_thai }, t)));
    const loi = h('p.loi.an', { role: 'alert' });
    const dong = () => hop.close();
    const luu = async (e) => {
      e.preventDefault();
      const sua = {
        loai: ma, tieu_de: tieuDe.value, nhan: nhan.value.split(/[\s,]+/).filter(Boolean), quan_trong: quanTrong.checked,
        rieng_tu: riengTu.checked, trang_thai: trangThai.value, du_an_id: chonDuAn.value ? Number(chonDuAn.value) : null, phien_ban: m.phien_ban,
        ...(daDoiNgay || ma !== m.loai ? ngay.doc() : {}),
      };
      try {
        await goi('PATCH', 'muc/' + m.id, sua);
        if (thuoc.value !== thuocCu) await goi('POST', 'thuoc', { khoa: [m.khoa], thuoc: thuoc.value });
        dong();
        thongBao('Đã lưu', { ten: 'Hoàn tác', lam: () => goi('POST', `muc/${m.id}/hoan-tac`).then(taiLai, baoLoi) });
        taiLai();
      } catch (e2) { loi.textContent = e2.message; loi.classList.remove('an'); if (e2.ma === 409) taiLai(); }
    };
    const hop = h('dialog', { onclose: () => hop.remove(), 'aria-label': 'Sửa mục' }, h('form', { onsubmit: luu },
      h('label.o', {}, 'Tiêu đề', tieuDe),
      h('label.o', {}, 'Loại', chonLoai(ma, (moi) => {
        ma = moi;
        const dang = loaiCua(ma).dang;
        ngay = oNgay(m, dang);
        khungNgay.replaceChildren(ngay.el);
        oDuAn.classList.toggle('an', dang === 'khoang');
      })),
      khungNgay, oDuAn,
      h('label.o', {}, 'Nhãn', nhan),
      h('label.o', {}, 'Việc của trường hay cá nhân', thuoc),
      h('label.o', {}, 'Trạng thái', trangThai),
      h('div.hang', {}, h('label.tich', {}, quanTrong, 'Quan trọng'), h('label.tich', {}, riengTu, 'Riêng tư')),
      h('div', {}, h('p.mo', {}, `Câu gốc, ghi lúc ${gio(m.luc)} ${ngayNgan(m.luc)}`), h('p.goc', {}, m.noi_dung)),
      loi,
      h('div.cuoi', {},
        h('button.nguy', { type: 'button', onclick: async () => { if (await xoaMuc(m)) dong(); } }, 'Xoá'),
        h('div.hang', {}, h('button', { type: 'button', onclick: dong }, 'Đóng'), h('button.chinh', { type: 'submit' }, 'Lưu')))));
    document.body.append(hop);
    hop.showModal();
  }

  // ---- Khung chung ----

  const TRANG = [['ngay', 'Hôm nay'], ['lich', 'Lịch'], ['du-an', 'Dự án'], ['co-van', 'Cố vấn'], ['tim', 'Tìm'], ['cai-dat', 'Cài đặt']];
  function khung(dang, ...noiDung) {
    let chinh = document.getElementById('chinh');
    if (!chinh) {
      chinh = h('main', { id: 'chinh' });
      app.replaceChildren(h('header.dau', {}, h('img.logo', { src: LOGO, alt: 'Logo hoa sen đọng sương' }), h('strong', {}, 'Thu Ký'),
        h('a.ve', { href: '/' }, '‹ Hộp việc'),
        h('nav.chinh', { 'aria-label': 'Màn hình' }, TRANG.map(([d, t]) => h('a', { href: '#/' + d, 'data-d': d }, t)))), chinh);
    }
    for (const a of app.querySelectorAll('nav.chinh a')) {
      if (a.dataset.d === dang) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
    }
    chinh.replaceChildren(...noiDung);
    document.title = TRANG.find(([d]) => d === dang)[1] + ' · Thu Ký';
  }

  // ---- Đăng nhập ----

  function manDangNhap(maLienKet) {
    lamMoi = null; doiManHinh++;
    for (const d of document.querySelectorAll('dialog')) d.close();
    const mk = h('input', { type: 'password', autocomplete: maLienKet ? 'new-password' : 'current-password', required: true, minLength: maLienKet ? 10 : 1 });
    const lai = maLienKet ? h('input', { type: 'password', autocomplete: 'new-password', required: true }) : null;
    const loi = h('p.loi', { role: 'alert' });
    const nut = h('button.chinh', { type: 'submit' }, maLienKet ? 'Đặt mật khẩu' : 'Đăng nhập');
    app.replaceChildren(h('form.vao', { onsubmit: async (e) => {
      e.preventDefault();
      if (lai && lai.value !== mk.value) { loi.textContent = 'Hai lần nhập chưa giống nhau.'; return; }
      nut.disabled = true;
      try {
        await (maLienKet ? goi('POST', 'dat-mat-khau', { ma: maLienKet, mat_khau: mk.value }) : goi('POST', 'dang-nhap', { mat_khau: mk.value }));
        if (maLienKet) history.replaceState(null, '', GOC);
        await batDau();
      } catch (e2) { loi.textContent = e2.message; mk.select(); } finally { nut.disabled = false; }
    } },
    h('img.logo', { src: LOGO, alt: 'Logo hoa sen đọng sương' }), h('h1', {}, 'Thu Ký'),
    h('input', { type: 'text', autocomplete: 'username', value: 'thu-ky', className: 'an', readOnly: true, tabIndex: -1, 'aria-hidden': 'true' }),
    h('label.o', {}, maLienKet ? 'Mật khẩu mới, ít nhất 10 ký tự' : 'Mật khẩu', mk),
    lai && h('label.o', {}, 'Nhập lại mật khẩu', lai), loi, nut, h('a.ve', { href: '/' }, '‹ Hộp việc')));
    document.title = 'Đăng nhập · Thu Ký';
    mk.focus();
  }

  // ---- Sổ nhật ký ----

  const VIET = { ba_sau: 'Ba Sáu', antigravity: 'Anti' };

  /** Hai nút nhờ viết. layThem trả về các mục riêng tư đã tích, chỉ Ba Sáu nhận. */
  function nutNhoViet(ngay, xong, layThem = () => []) {
    const nut = (ai, chu) => h('button', { type: 'button', 'data-ai': ai, onclick: async (e) => {
      const b = e.currentTarget;
      b.disabled = true;
      try {
        const d = await goi('POST', `so/${ngay}/nho`, { co_van: ai, them_rieng_tu: ai === 'ba_sau' ? layThem() : [] });
        thongBao(d.tram.dang_noi ? VIET[ai] + ' đang nhận việc' : 'Đã xếp hàng, chờ máy nhà bật');
        xong(d);
      } catch (e2) { baoLoi(e2); } finally { b.disabled = false; }
    } }, chu);
    return h('div.nho-viet', {},
      h('div', {}, nut('ba_sau', 'Ba Sáu viết (máy nhà)'), h('p.mo', {}, 'Chạy trên máy nhà, không gửi tới công ty AI nào.')),
      h('div', {}, nut('antigravity', 'Anti viết'), h('p.mo', {}, 'Dữ liệu của ngày, cả tiêu đề và tóm tắt thư nhận, sẽ gửi tới Google. Mục riêng tư không gửi.')));
  }

  function manSo(ngay) {
    const luot = ++doiManHinh;
    let phienBan = 0; let daLuu = ''; let hen; let henTai; let dangLuu = false; let hong = false; let daVe = '';
    const them = new Set();
    const den = (n) => { location.hash = '#/so/' + n; };
    const o = h('textarea', { ariaLabel: 'Trang nhật ký', disabled: true, placeholder: 'Trang này còn trống. Tự viết, hoặc nhờ viết bằng nút bên dưới.' });
    const tt = h('p.mo', { role: 'status' });
    const viec = h('div.viec-so', { role: 'status' });
    const nhap = h('div'); const nguon = h('div'); const mucLuc = h('nav', { 'aria-label': 'Các trang đã viết' });
    const cao = () => { o.style.height = 'auto'; o.style.height = o.scrollHeight + 'px'; };
    const luu = async () => {
      clearTimeout(hen);
      if (dangLuu || hong || o.disabled || o.value.trim() === daLuu) return;
      dangLuu = true; tt.textContent = 'Đang lưu…';
      const gui = o.value.trim();
      try {
        const d = await goi('PUT', 'so/' + ngay, { noi_dung: gui, phien_ban: phienBan });
        phienBan = Number(d.phien_ban); daLuu = gui; tt.textContent = 'Bạn sửa, đã lưu lúc ' + gio(d.cap_nhat);
      } catch (e) {
        hong = e.ma === 409; tt.textContent = 'Chưa lưu được. ' + e.message;
        if (!hong) hen = setTimeout(() => { if (luot === doiManHinh) luu(); }, 8000);
      } finally { dangLuu = false; }
      if (!hong && o.value.trim() !== daLuu && o.value.trim() !== gui) luu();
    };
    o.addEventListener('input', () => { cao(); tt.textContent = 'Chưa lưu'; clearTimeout(hen); hen = setTimeout(luu, 1200); });
    o.addEventListener('blur', luu);

    const chonNhap = (dung) => async (e) => {
      e.target.disabled = true;
      await luu();
      try { ve(await goi('POST', `so/${ngay}/nhap`, { dung, phien_ban: phienBan }), dung); } catch (e2) { baoLoi(e2); e.target.disabled = false; }
    };
    const ve = (d, epChu = false) => {
      if (luot !== doiManHinh) return;
      // Đang gõ dở thì không đụng vào chữ trên trang. Bài mới của cố vấn lúc đó đã nằm riêng ở máy chủ.
      const goDo = !o.disabled && (dangLuu || o.value.trim() !== daLuu);
      if (!goDo || epChu) {
        phienBan = d.phien_ban;
        if (o.disabled || epChu || daLuu !== d.noi_dung) o.value = d.noi_dung;
        daLuu = d.noi_dung; o.disabled = false; cao();
        tt.textContent = !d.cap_nhat || !d.noi_dung ? '' : `${d.da_sua ? (VIET[d.nguoi_viet] ? VIET[d.nguoi_viet] + ' viết, bạn đã sửa' : 'Bạn viết') : VIET[d.nguoi_viet] + ' viết'}, ${gio(d.cap_nhat)} ${ngayNgan(d.cap_nhat)}`;
      }
      const cho = Object.entries(d.viec).filter(([, v]) => v && ['cho', 'dang'].includes(v.trang_thai));
      viec.replaceChildren(...Object.entries(d.viec).flatMap(([ai, v]) => {
        if (!v || v.trang_thai === 'xong' || v.trang_thai === 'huy') return [];
        if (v.trang_thai === 'loi') return [h('p.loi', {}, `${VIET[ai]} chưa viết được: ${v.loi} Bấm lại nút để thử lần nữa.`)];
        return [h('p', {}, v.trang_thai === 'dang' ? `${VIET[ai]} đang viết, thường mất vài phút… ` : `Đang chờ máy nhà nhận việc cho ${VIET[ai]}. `,
          h('button.chu', { type: 'button', onclick: async () => { try { await goi('POST', `co-van/${v.id}/huy`); tai(); } catch (e) { baoLoi(e); } } }, 'Huỷ'))];
      }), ...(d.tram.dang_noi ? [] : [h('p.mo', {}, ...chuTram(d.tram))]));
      const moi = JSON.stringify([d.nhap, d.rieng_tu, d.se_gui, d.muc_luc]);
      if (moi !== daVe) {
        daVe = moi;
        nhap.replaceChildren(...(d.nhap ? [h('section.the', {}, h('h2', {}, `Bản mới của ${VIET[d.nhap.cua]}, ${gio(d.nhap.luc)} ${ngayNgan(d.nhap.luc)}`),
          h('p.mo', {}, 'Trang đang có được giữ nguyên. Chọn bản muốn dùng.'), h('p.bai', {}, d.nhap.noi_dung),
          h('div.hang', {}, h('button.chinh', { type: 'button', onclick: chonNhap(true) }, 'Dùng bản mới'), h('button', { type: 'button', onclick: chonNhap(false) }, 'Giữ bài đang có')))] : []));
        const moNguon = nguon.querySelector('details')?.open;
        nguon.replaceChildren(!d.co_gi_viet ? h('p.mo', {}, 'Ngày này chưa có ghi chép, lịch hay thư nào để nhờ viết.') : h('details', { open: moNguon ?? false }, h('summary', {}, 'Dữ liệu sẽ dùng để viết'),
          d.rieng_tu.length > 0 && h('div', {}, h('p.mo', {}, 'Mục riêng tư, chỉ Ba Sáu nhận nếu tích:'), d.rieng_tu.map((m) => h('label.tich', {},
            h('input', { type: 'checkbox', checked: them.has(m.id), onchange: (e) => { if (e.target.checked) them.add(m.id); else them.delete(m.id); } }), m.tieu_de))),
          Object.entries(d.se_gui).map(([ai, v]) => h('details', {}, h('summary', {}, 'Nguyên văn gửi ' + VIET[ai]), h('pre.gui', { tabIndex: 0 }, v)))));
        mucLuc.replaceChildren(h('h2', {}, 'Mục lục'), d.muc_luc.length ? h('ul', {}, d.muc_luc.map((t) => h('li', {}, h('a', { href: '#/so/' + t.ngay, 'aria-current': t.ngay === ngay ? 'page' : null }, h('strong', {}, ngayNgan(t.ngay)), h('span', {}, t.dau))))) : h('p.mo', {}, 'Chưa có trang nào.'));
      }
      clearTimeout(henTai);
      if (cho.length) henTai = setTimeout(tai, 5000);
    };
    const tai = async () => {
      if (luot !== doiManHinh) return;
      if (document.hidden) { henTai = setTimeout(tai, 5000); return; }
      try { ve(await goi('GET', 'so/' + ngay)); } catch (e) { baoLoi(e); if (e.ma !== 401) henTai = setTimeout(tai, 30000); }
    };
    huyManHinh = () => { luu(); clearTimeout(henTai); };
    khung('ngay',
      h('div.dau-ngay', {}, h('h1', {}, 'Sổ nhật ký'),
        h('button.tron', { ariaLabel: 'Trang trước', title: 'Trang trước', onclick: () => den(congNgay(ngay, -1)) }, '‹'),
        h('input', { type: 'date', value: ngay, ariaLabel: 'Chọn ngày', onchange: (e) => e.target.value && den(e.target.value) }),
        h('button.tron', { ariaLabel: 'Trang sau', title: 'Trang sau', onclick: () => den(congNgay(ngay, 1)) }, '›')),
      h('div.so', {},
        h('div', {}, h('article.trang-so', {}, h('h2', {}, ngayDai(ngay)), o), tt, viec, nhap,
          nutNhoViet(ngay, (d) => ve(d), () => [...them]), nguon,
          h('div.hang', {}, h('a', { href: ngay === homNay() ? '#/ngay' : '#/ngay/' + ngay }, 'Ghi chép của ngày này'), h('button', { type: 'button', onclick: () => print() }, 'In trang này'))),
        mucLuc));
    document.title = 'Sổ nhật ký · Thu Ký';
    lamMoi = tai;
    tai();
  }

  // ---- Hôm nay ----

  function manNgay(ngay) {
    const luot = ++doiManHinh;
    const laHomNay = ngay === homNay();
    const ds = h('div.hai-cot', {}, h('p.dang-tai', {}, 'Đang tải…'));
    const den = (n) => { location.hash = n === homNay() ? '#/ngay' : '#/ngay/' + n; };
    khung('ngay',
      h('div.dau-ngay', {},
        h('h1', {}, laHomNay ? 'Hôm nay, ' + ngayDai(ngay).toLowerCase().replace(/, \d{4}$/, '') : ngayDai(ngay)),
        h('button.tron', { ariaLabel: 'Ngày trước', title: 'Ngày trước', onclick: () => den(congNgay(ngay, -1)) }, '‹'),
        h('input', { type: 'date', value: ngay, ariaLabel: 'Chọn ngày', onchange: (e) => e.target.value && den(e.target.value) }),
        h('button.tron', { ariaLabel: 'Ngày sau', title: 'Ngày sau', onclick: () => den(congNgay(ngay, 1)) }, '›')),
      oGhi(ngay, laHomNay), ds, oTongKet('ngay', ngay, luot),
      h('section.tong-ket', {}, h('h2', {}, 'Sổ nhật ký'), nutNhoViet(ngay, () => { location.hash = '#/so/' + ngay; }),
        h('div', {}, h('a', { href: '#/so/' + ngay }, 'Mở trang sổ ngày này'))));
    lamMoi = async () => {
      try {
        const d = await goi('GET', 'ngay/' + ngay);
        if (luot !== doiManHinh) return;
        const khoi = (ten, muc, ve, trong) => (muc.length || trong) && h('section', {}, h('h2', {}, ten), muc.length ? h('ul.ds', {}, muc.map(ve)) : h('p.trong', {}, trong));
        const lucTrongNgay = (m) => {
          if (m.dang === 'khoang') return 'Dự án';
          if (m.dang === 'ghi_chu') return m.bat_dau ? gio(m.bat_dau) : m.luc.slice(0, 10) === ngay ? gio(m.luc) : '';
          const t = m.dang === 'han' ? m.han : m.bat_dau;
          return m.dang === 'han' && m.ca_ngay ? 'Hạn' : m.ca_ngay || t.slice(0, 10) !== ngay ? 'Cả ngày' : gio(t);
        };
        // Dự án và kế hoạch kéo dài nhiều ngày xếp riêng, để việc của đúng ngày này không bị chìm.
        const dai = d.trong_ngay.filter((m) => m.dang === 'khoang' || m.loai === 'ke_hoach');
        const trong = d.trong_ngay.filter((m) => !dai.includes(m));
        const moDai = ds.querySelector('details.dai')?.open;
        const moThu = new Set([...ds.querySelectorAll('[data-thu] details[open]')].map((x) => x.parentNode.dataset.thu));
        const moDsThu = ds.querySelector('details.thu')?.open;
        ds.replaceChildren(
          h('div', {},
            khoi('Trong ngày', trong, (m) => dongMuc(m, { luc: lucTrongNgay(m), ngoai: m.dang === 'khoang' }),
              laHomNay ? 'Chưa có gì. Gõ một dòng ở ô trên, ví dụ: họp khoa 14h30 ngày mai.' : 'Ngày này chưa có ghi chép.'),
            khoi('Đã ghi cho ngày khác', d.ghi_cho_ngay_khac, (m) => dongMuc(m, { luc: gio(m.luc), ngoai: true })),
            dai.length > 0 && h('details.dai', { open: moDai ?? dai.length <= 3 }, h('summary', {}, `Đang chạy (${dai.length})`), h('ul.ds', {}, dai.map((m) => dongMuc(m, { luc: m.dang === 'khoang' ? 'Dự án' : 'Tuần', ngoai: true })))),
            d.thu.length > 0 && h('details.dai.thu', { open: moDsThu ?? false }, h('summary', {}, `Thư trường (${d.thu.length})`), h('ul.ds', {}, d.thu.map((t) => dongThu(t, ngay))))),
          h('div', {},
            d.can_xem_lai.length ? h('section.khay', {}, h('h2', {}, `Cần xem lại (${d.can_xem_lai.length})`), h('ul.ds', {}, d.can_xem_lai.map((m) => dongMuc(m, { xemLai: true })))) : null,
            khoi('Hạn sắp tới', d.han_toi, (m) => dongMuc(m, { luc: m.han.slice(8, 10) + '/' + m.han.slice(5, 7), ngoai: true, doi: true }), 'Không có hạn nào trong 14 ngày tới.')));
        for (const x of ds.querySelectorAll('[data-thu]')) if (moThu.has(x.dataset.thu)) x.querySelector('details').open = true;
      } catch (e) {
        baoLoi(e);
        if (luot === doiManHinh && ds.querySelector('.dang-tai')) ds.replaceChildren(h('p', {}, 'Chưa tải được. ', h('button', { onclick: () => lamMoi() }, 'Thử lại')));
      }
    };
    lamMoi();
  }

  // ---- Tổng kết ----

  /** Ô tổng kết tự lưu khi gõ. ky là 'ngay' hoặc 'tuan'. */
  function oTongKet(ky, ngay, luot, veThem) {
    const o = h('textarea', { rows: 5, ariaLabel: 'Tổng kết', placeholder: ky === 'ngay' ? 'Hôm nay làm được gì, còn vướng gì?' : 'Tuần này đi được tới đâu?' });
    const tt = h('span.mo', { role: 'status' });
    const nutNhap = h('button', { type: 'button' }, 'Soạn nháp từ ghi chép');
    let phienBan = 0; let daLuu = ''; let hen; let dang = false; let hong = false;
    const luu = async () => {
      clearTimeout(hen);
      if (dang || hong || o.value.trim() === daLuu) return;
      dang = true; tt.textContent = 'Đang lưu…';
      const gui = o.value.trim();
      try {
        const d = await goi('PUT', `tong-ket/${ky}/${ngay}`, { noi_dung: gui, phien_ban: phienBan });
        phienBan = Number(d.phien_ban); daLuu = gui; tt.textContent = 'Đã lưu lúc ' + gio(d.cap_nhat);
      } catch (e) {
        hong = e.ma === 409; tt.textContent = 'Chưa lưu được. ' + e.message;
        if (!hong) hen = setTimeout(() => { if (luot === doiManHinh) luu(); }, 8000);
      } finally { dang = false; }
      if (!hong && o.value.trim() !== daLuu && o.value.trim() !== gui) luu();
    };
    o.addEventListener('input', () => { tt.textContent = 'Chưa lưu'; clearTimeout(hen); hen = setTimeout(luu, 1200); });
    o.addEventListener('blur', luu);
    nutNhap.addEventListener('click', async () => {
      try {
        const d = await goi('GET', `tong-ket/${ky}/${ngay}`);
        if (!d.nhap) { thongBao('Chưa có ghi chép nào để soạn.'); return; }
        o.value = (o.value.trim() ? o.value.trim() + '\n\n' : '') + d.nhap;
        o.dispatchEvent(new Event('input'));
      } catch (e) { baoLoi(e); }
    });
    const hop = h('section.tong-ket', {}, h('h2', {}, ky === 'ngay' ? 'Tổng kết ngày' : 'Tổng kết tuần'), o,
      h('div.hang', {}, nutNhap, ky === 'ngay' && h('a', { href: '#/tuan/' + ngay }, 'Xem cả tuần'), h('a', { href: '#/bao-cao' }, 'Báo cáo theo khoảng ngày'), h('a', { href: '#/danh-gia' }, 'Hồ sơ đánh giá'), tt));
    o.disabled = true;
    goi('GET', `tong-ket/${ky}/${ngay}`).then((d) => {
      if (luot !== doiManHinh) return;
      o.value = daLuu = d.noi_dung; phienBan = d.phien_ban; o.disabled = false;
      if (d.cap_nhat) tt.textContent = `Lưu lúc ${gio(d.cap_nhat)} ${ngayNgan(d.cap_nhat)}`;
      if (veThem) veThem(d);
    }, baoLoi);
    return hop;
  }

  function manTuan(ngay) {
    const luot = ++doiManHinh;
    const sl = h('div.so-lieu', {}, h('p.dang-tai', {}, 'Đang tải…'));
    const den = (n) => { location.hash = '#/tuan/' + n; };
    const tieuDe = h('h1', {}, 'Tuần');
    const ve = (d) => {
      const s = d.so_lieu;
      const ngan = (x) => x.slice(8, 10) + '/' + x.slice(5, 7);
      tieuDe.textContent = `Tuần ${ngan(d.tu_ngay)} đến ${ngan(d.den_ngay)}`;
      const khoi = (ten, ds) => ds.length > 0 && h('section', {}, h('h2', {}, `${ten} (${ds.length})`), h('ul.gon', {}, ds.map((m) => h('li', {}, h('button.chu', { onclick: () => moMuc(m) }, m.tieu_de)))));
      const deY = [
        ...s.du_an_im_lang.map((x) => h('li', {}, h('a', { href: '#/du-an/' + x.id }, x.tieu_de), x.lan_cuoi ? `: chưa ghi gì từ ${ngayNgan(x.lan_cuoi)}` : ': chưa có ghi chép nào')),
        ...s.ngay_trong.map((x) => h('li', {}, h('a', { href: '#/ngay/' + x }, 'Ghi bù ' + ngayNgan(x)), ': chưa có ghi chép')),
      ];
      const ds = [khoi('Đã làm', s.da_lam), khoi('Chưa xong', s.chua_xong), khoi('Sự kiện', s.su_kien), khoi('Quyết định', s.quyet_dinh), khoi('Ý tưởng', s.y_tuong),
        deY.length > 0 && h('section', {}, h('h2', {}, 'Cần để ý'), h('ul.gon', {}, deY))].filter(Boolean);
      sl.replaceChildren(...(ds.length ? ds : [h('p.trong', {}, 'Tuần này chưa có ghi chép.')]));
    };
    khung('ngay', h('div.dau-ngay', {}, tieuDe,
      h('button.tron', { ariaLabel: 'Tuần trước', title: 'Tuần trước', onclick: () => den(congNgay(ngay, -7)) }, '‹'),
      h('button', { onclick: () => den(homNay()) }, 'Tuần này'),
      h('button.tron', { ariaLabel: 'Tuần sau', title: 'Tuần sau', onclick: () => den(congNgay(ngay, 7)) }, '›')),
    oTongKet('tuan', ngay, luot, ve), sl);
    lamMoi = () => goi('GET', 'tong-ket/tuan/' + ngay).then((d) => { if (luot === doiManHinh) ve(d); }, baoLoi);
  }

  // ---- Báo cáo ----

  const NGUON_BC = [['tu_ghi', 'Tự ghi trong Thu Ký'], ['hv_toi', 'Hộp việc, giao cho tôi'], ['hv_khac', 'Hộp việc, giao cho trợ lý AI'], ['google', 'Google Calendar'], ['thu', 'Thư trường']];
  const KET_QUA = { dung_han: 'Đúng hạn', tre: 'Trễ hạn', qua_han: 'Quá hạn, chưa xong', chua_toi: 'Chưa tới hạn' };
  let nhoBaoCao = null; // giữ khoảng ngày và nguồn đã chọn khi sang màn hình khác

  function manBaoCao() {
    const luot = ++doiManHinh;
    const nay = homNay();
    const cuoiThang = (n) => congNgay(chuoiNgay(new Date(+n.slice(0, 4), +n.slice(5, 7), 1)), -1);
    const dauThang = nay.slice(0, 8) + '01';
    const thangTruoc = congNgay(dauThang, -1);
    const dauQuy = nay.slice(0, 5) + String(Math.floor((nay.slice(5, 7) - 1) / 3) * 3 + 1).padStart(2, '0') + '-01';
    const dauTuan = congNgay(nay, -((new Date(nay + 'T00:00').getDay() + 6) % 7));
    const SAN = [['Tuần này', dauTuan, congNgay(dauTuan, 6)], ['Tháng này', dauThang, cuoiThang(nay)], ['Tháng trước', thangTruoc.slice(0, 8) + '01', thangTruoc],
      ['Quý này', dauQuy, cuoiThang(congNgay(dauQuy, 70))], ['Năm nay', nay.slice(0, 5) + '01-01', nay.slice(0, 5) + '12-31']];
    nhoBaoCao ||= { tu: dauThang, den: cuoiThang(nay), nguon: ['tu_ghi', 'hv_toi'], truong: false };
    const y = nhoBaoCao;
    const vn = (n) => (n ? n.slice(8, 10) + '/' + n.slice(5, 7) + '/' + n.slice(0, 4) : '');
    const tu = h('input', { type: 'date', value: y.tu, required: true });
    const den = h('input', { type: 'date', value: y.den, required: true });
    const nutSan = SAN.map(([ten, a, b]) => h('button', { type: 'button', onclick: () => { tu.value = a; den.value = b; doi(); } }, ten));
    const oNguon = NGUON_BC.map(([ma, ten]) => ({ ma, ten, so: h('span.mo'), o: h('input', { type: 'checkbox', value: ma, checked: y.nguon.includes(ma), onchange: () => doi() }) }));
    const chiTruong = h('input', { type: 'checkbox', checked: y.truong, onchange: () => doi() });
    const kq = h('div.bao-cao', {}, h('p.dang-tai', {}, 'Đang tải…'));
    let lan = 0;
    const doi = () => {
      Object.assign(y, { tu: tu.value, den: den.value, nguon: oNguon.filter((x) => x.o.checked).map((x) => x.ma), truong: chiTruong.checked });
      SAN.forEach(([, a, b], i) => nutSan[i].setAttribute('aria-pressed', String(a === y.tu && b === y.den)));
      tai();
    };
    const bang = (ten, cot, dong) => h('div.cuon', {}, h('table', {}, h('caption', {}, ten), h('thead', {}, h('tr', {}, cot.map((c) => h('th', { scope: 'col' }, c)))),
      h('tbody', {}, dong.map((d) => h('tr', {}, d.map((c, i) => (i ? h('td', {}, c) : h('th', { scope: 'row' }, c))))))));
    const so = (n, chu, phu) => h('div', {}, h('strong', {}, n), h('span', {}, chu), phu && h('span.mo', {}, phu));
    const ve = (d) => {
      const s = d.so; const l = d.luu_y;
      const COT = ['Hoàn thành', 'Đến hạn', 'Đúng hạn', 'Họp, sự kiện'];
      const hang = (ds) => ds.map((x) => [x.ten, x.hoan_thanh, x.den_han, x.dung_han, x.gap]);
      for (const x of oNguon) x.so.textContent = ` (${l.theo_nguon[x.ma]})`;
      const luuY = [
        l.dau_ghi && `Thu Ký có ghi chép từ ${vn(l.dau_ghi)}. Trước ngày đó số liệu tự ghi còn thiếu${l.dau_hop_viec && d.nguon.some((n) => n.startsWith('hv_')) ? `; việc trong Hộp việc có từ ${vn(l.dau_hop_viec)}` : ''}.`,
        l.chua_het_ky && `Kỳ báo cáo chưa kết thúc, số liệu tính tới ${gio(d.lap_luc)} ngày ${vn(d.lap_luc)}.`,
        l.uoc > 0 && `${l.uoc} việc không có ngày duyệt xong, lấy ngày cập nhật cuối làm ngày xong.`,
        !l.doc_hop_viec && 'Chưa đọc được Hộp việc, báo cáo thiếu các việc ở đó.'].filter(Boolean);
      const rieng = [
        l.rieng_tu > 0 && `${l.rieng_tu} mục riêng tư trong kỳ không được tính và không có trong báo cáo.`,
        l.chua_ro > 0 && `${l.chua_ro} mục chưa rõ là việc trường hay cá nhân nên không được tính. Mở mục đó và chọn Trường nếu cần.`,
        l.trung > 0 && `${l.trung} mục trùng tên, trùng ngày chỉ đếm một lần.`,
        l.can_xem_lai > 0 && `${l.can_xem_lai} mục còn trong khay Cần xem lại, có thể sai loại hoặc sai ngày.`,
        l.ngay_trong > 0 && `${l.ngay_trong} ngày làm việc trong kỳ chưa có ghi chép.`].filter(Boolean);
      kq.replaceChildren(...[
        h('h2.ten-bc', {}, `Báo cáo công việc từ ${vn(d.tu)} đến ${vn(d.den)}`),
        d.chi_tiet.length === 0 && h('p.trong', {}, 'Không có mục nào trong khoảng này với các nguồn đã chọn.'),
        h('div.con-so', {},
          so(s.hoan_thanh, 'việc đã hoàn thành'),
          so(s.ty_le === null ? '–' : s.ty_le + '%', 'đúng hạn', s.den_han ? `${s.dung_han} đúng, ${s.tre} trễ, ${s.qua_han} quá hạn chưa xong${s.chua_toi ? `, ${s.chua_toi} chưa tới hạn (không tính)` : ''}` : 'Không có việc nào đến hạn'),
          so(s.gap, 'họp và sự kiện', s.gap ? `${s.gap_xong} đã đánh dấu xong` : '')),
        luuY.length > 0 && h('ul.luu-y', {}, luuY.map((c) => h('li', {}, c))),
        rieng.length > 0 && h('details.khong-in', {}, h('summary', {}, 'Ghi chú cho riêng bạn, không in ra'), h('ul', {}, rieng.map((c) => h('li', {}, c)))),
        d.theo_loai.length > 0 && bang('Theo loại', ['Loại', ...COT], hang(d.theo_loai)),
        d.theo_du_an.length > 0 && bang('Theo dự án', ['Dự án', ...COT], hang(d.theo_du_an)),
        d.theo_nhan.length > 0 && bang('Theo nhãn và nhóm', ['Nhãn, nhóm', ...COT], hang(d.theo_nhan)),
        d.theo_ky.length > 1 && bang(d.theo_ky[0].thang ? 'Theo tháng' : 'Theo tuần', [d.theo_ky[0].thang ? 'Tháng' : 'Tuần', 'Hoàn thành', 'Họp, sự kiện'],
          d.theo_ky.map((x) => [x.thang ? x.tu.slice(5, 7) + '/' + x.tu.slice(0, 4) : `${vn(x.tu).slice(0, 5)} đến ${vn(x.den).slice(0, 5)}`, x.hoan_thanh, x.gap])),
        d.chi_tiet.length > 0 && h('details.chi-tiet', { open: true }, h('summary', {}, `Danh sách (${d.chi_tiet.length})`),
          bang('', ['Nội dung', 'Ngày', 'Loại', 'Dự án', 'Hạn', 'Kết quả'], d.chi_tiet.map((x) => [
            x.id ? h('button.chu', { type: 'button', onclick: () => moMuc(x) }, x.tieu_de) : x.tieu_de, vn(x.ngay || x.xong || x.han), x.loai_ten, x.du_an || '', vn(x.han),
            x.ket_qua ? KET_QUA[x.ket_qua] : x.hoan_thanh || x.trang_thai === 'xong' ? 'Hoàn thành' : ''])))].filter(Boolean));
    };
    const tai = async () => {
      if (!tu.value || !den.value) return;
      const n = ++lan;
      const duoi = `?tu=${y.tu}&den=${y.den}&nguon=${y.nguon.join(',')}${y.truong ? '&truong=1' : ''}`;
      nutExcel.href = GOC + 'api/bao-cao/xlsx' + duoi;
      try {
        const d = await goi('GET', 'bao-cao' + duoi);
        if (n === lan && luot === doiManHinh) ve(d);
      } catch (e) { if (n === lan && luot === doiManHinh) { baoLoi(e); kq.replaceChildren(h('p.trong', {}, e.message)); } }
    };
    const nutExcel = h('a.nut', { download: '' }, 'Tải Excel');
    tu.addEventListener('change', doi); den.addEventListener('change', doi);
    khung('ngay', h('h1.khong-in', {}, 'Báo cáo theo khoảng ngày'),
      h('div.chon-bc', {}, h('div.hang', {}, nutSan), h('div.hang', {}, h('label.o', {}, 'Từ ngày', tu), h('label.o', {}, 'Đến ngày', den)),
        h('fieldset', {}, h('legend', {}, 'Tính việc từ'), oNguon.map((x) => h('label.tich', {}, x.o, h('span', {}, x.ten, x.so)))),
        h('label.tich', {}, chiTruong, 'Chỉ việc của trường'),
        h('div.hang', {}, nutExcel, h('button', { type: 'button', onclick: () => print() }, 'In hoặc lưu PDF'))), kq);
    document.title = 'Báo cáo · Thu Ký';
    lamMoi = tai;
    doi();
  }

  // ---- Hồ sơ đánh giá hằng năm ----

  function manDanhGia(id) {
    const luot = ++doiManHinh;
    const vn = (n) => (n ? n.slice(8, 10) + '/' + n.slice(5, 7) + '/' + n.slice(0, 4) : '');
    const cho = h('div.danh-gia', {}, h('p.dang-tai', {}, 'Đang tải…'));
    const oKy = (k = {}) => {
      const ten = h('input', { value: k.ten || '', maxLength: 200, required: true, placeholder: 'Đánh giá viên chức năm 2027' });
      const tu = h('input', { type: 'date', value: k.tu || '', required: true });
      const den = h('input', { type: 'date', value: k.den || '', required: true });
      return { el: [h('label.o', {}, 'Tên kỳ', ten), h('div.hang', {}, h('label.o', {}, 'Từ ngày', tu), h('label.o', {}, 'Đến ngày', den))], doc: () => ({ ten: ten.value, tu: tu.value, den: den.value }) };
    };
    document.title = 'Hồ sơ đánh giá · Thu Ký';

    if (!id) {
      khung('ngay', h('h1', {}, 'Hồ sơ đánh giá hằng năm'), h('p.mo', {}, 'Mỗi kỳ có bộ tiêu chí riêng, sửa được khi mẫu đổi. Việc trong Thu Ký và Hộp việc được xếp vào từng tiêu chí để soạn phần kê khai.'), cho);
      lamMoi = async () => {
        try {
          const ds = await goi('GET', 'danh-gia');
          if (luot !== doiManHinh) return;
          const o = oKy();
          const theo = h('select', {}, h('option', { value: '' }, 'Bắt đầu trống, dán tiêu chí từ Excel'), ds.map((k) => h('option', { value: k.id }, 'Chép tiêu chí của: ' + k.ten)));
          if (ds.length) theo.value = ds[0].id;
          const form = h('form', { onsubmit: async (e) => {
            e.preventDefault();
            try { location.hash = '#/danh-gia/' + (await goi('POST', 'danh-gia', { ...o.doc(), ...(theo.value ? { theo: +theo.value } : {}) })).ky.id; } catch (l) { baoLoi(l); }
          } }, h('h2', {}, 'Tạo kỳ mới'), ...o.el, ds.length > 0 && h('label.o', {}, 'Bộ tiêu chí', theo), h('div', {}, h('button.chinh', { type: 'submit' }, 'Tạo kỳ')));
          cho.replaceChildren(ds.length ? h('ul.du-an', {}, ds.map((k) => h('li', {}, h('a.ten', { href: '#/danh-gia/' + k.id }, k.ten), h('p.mo', {}, `${vn(k.tu)} đến ${vn(k.den)}, ${k.so} dòng tiêu chí.`))))
            : h('p.trong', {}, 'Chưa có kỳ đánh giá nào.'), form);
        } catch (e) { baoLoi(e); }
      };
      lamMoi();
      return;
    }

    const nhap = new Map(); // chữ đang gõ chưa lưu, để vẽ lại trang không làm mất
    const mo = new Set(); const chon = new Set(); let loc = { chu: '', nguon: '', thuoc: 'truong' };
    let d;
    const tenTc = (t) => (t.ma ? t.ma + ' ' : '') + (t.ten.length > 90 ? t.ten.slice(0, 88) + '…' : t.ten);
    const chonTc = (tt = {}) => h('select', tt, h('option', { value: '' }, 'Chọn tiêu chí…'), h('option', { value: 'bo' }, 'Không đưa vào hồ sơ'),
      d.tieu_chi.map((t) => h('option', { value: t.id, disabled: t.muc_lon }, tenTc(t))));
    const xep = async (khoa, vao, bao) => {
      try { d = await goi('POST', `danh-gia/${id}/viec`, { khoa, vao }); khoa.forEach((k) => chon.delete(k)); if (luot === doiManHinh) ve(); if (bao) thongBao(bao); } catch (e) { baoLoi(e); }
    };
    const datThuoc = async (khoa, thuoc) => {
      try {
        await goi('POST', 'thuoc', { khoa, thuoc }); d = await goi('GET', 'danh-gia/' + id);
        khoa.forEach((k) => chon.delete(k)); if (luot === doiManHinh) ve();
        thongBao(`Đã chuyển ${khoa.length} việc sang ${THUOC[thuoc]}.`);
      } catch (e) { baoLoi(e); }
    };
    const dongViec = (v, ...nut) => h('div', {}, h('div', {}, v.tieu_de), h('div.mo', {}, [vn(v.ngay), (NGUON_BC.find(([m]) => m === v.nguon) || [])[1], v.du_an, v.chua_chac && 'kiểm lại ngày hoặc kết quả'].filter(Boolean).join(' · ')), nut);

    const veChuaXep = () => {
      const chua = d.viec.filter((v) => !v.tieu_chi_id && !v.bo);
      const hop = h('section');
      const GIAI = { truong: 'Việc của trường, có thể đưa vào hồ sơ.', chua_ro: 'Thu Ký chưa chắc. Việc nào của trường thì bấm Là việc trường để không bị sót.', ca_nhan: 'Dạy kèm và việc riêng, không đưa vào hồ sơ. Nhận nhầm thì bấm Là việc trường.' };
      const the = h('div.hang.the-thuoc', { role: 'group', ariaLabel: 'Nhóm việc' });
      const veDs = () => {
        const tim = loc.chu.trim().toLowerCase();
        the.replaceChildren(...['truong', 'chua_ro', 'ca_nhan'].map((t) => h('button', { type: 'button', ariaPressed: String(loc.thuoc === t),
          onclick: () => { loc.thuoc = t; chon.clear(); veDs(); } }, `${THUOC[t]} (${chua.filter((v) => v.thuoc === t).length})`)));
        const khac = ['truong', 'ca_nhan'].filter((t) => t !== loc.thuoc);
        const ds = chua.filter((v) => v.thuoc === loc.thuoc && (!loc.nguon || v.nguon === loc.nguon) && (!tim || (v.tieu_de + ' ' + (v.du_an || '')).toLowerCase().includes(tim)));
        const goiY = ds.filter((v) => v.goi_y);
        const dem = h('span'); const vao = chonTc({ ariaLabel: 'Xếp việc đã chọn vào' });
        const capNhat = () => { dem.textContent = `Đã chọn ${ds.filter((v) => chon.has(v.khoa)).length} việc`; };
        const tich = h('input', { type: 'checkbox', checked: ds.length > 0 && ds.every((v) => chon.has(v.khoa)), onchange: () => { ds.forEach((v) => (tich.checked ? chon.add(v.khoa) : chon.delete(v.khoa))); veDs(); } });
        capNhat();
        than.replaceChildren(...[
          h('p.mo', {}, GIAI[loc.thuoc]),
          ds.length > 0 && h('div.hang.thanh-xep', {}, h('label.tich', {}, tich, dem), vao, h('button.chinh', { type: 'button', onclick: () => {
            const k = ds.filter((v) => chon.has(v.khoa)).map((v) => v.khoa);
            if (!k.length || !vao.value) { thongBao('Tích chọn việc và chọn tiêu chí trước.'); return; }
            xep(k, vao.value === 'bo' ? 'bo' : +vao.value, `Đã xếp ${k.length} việc.`);
          } }, 'Xếp'), khac.map((t) => h('button', { type: 'button', onclick: () => {
            const k = ds.filter((v) => chon.has(v.khoa)).map((v) => v.khoa);
            if (k.length) datThuoc(k, t); else thongBao('Tích chọn việc trước.');
          } }, 'Chuyển sang ' + THUOC[t]))),
          goiY.length > 0 && h('p.mo', {}, `${goiY.length} việc có gợi ý theo từ khoá. Gợi ý chưa vào hồ sơ cho tới khi bạn bấm nhận.`),
          h('ul.ds-viec', {}, [...goiY, ...ds.filter((v) => !v.goi_y)].slice(0, 200).map((v) => h('li', {}, h('input', { type: 'checkbox', checked: chon.has(v.khoa), ariaLabel: 'Chọn ' + v.tieu_de, onchange: (e) => { if (e.target.checked) chon.add(v.khoa); else chon.delete(v.khoa); capNhat(); } }),
            dongViec(v, v.goi_y && h('button.chu', { type: 'button', onclick: () => xep([v.khoa], v.goi_y) }, 'Nhận: ' + tenTc(d.tieu_chi.find((t) => t.id === v.goi_y))),
              h('div.hang', {}, khac.map((t) => h('button.chu', { type: 'button', onclick: () => datThuoc([v.khoa], t) }, t === 'truong' ? 'Là việc trường' : 'Là việc cá nhân'))))))),
          ds.length > 200 && h('p.mo', {}, `Đang hiện 200 trong ${ds.length} việc. Xếp bớt hoặc lọc để thấy phần còn lại.`),
          ds.length === 0 && h('p.trong', {}, loc.chu || loc.nguon ? 'Không có việc nào khớp bộ lọc.' : 'Không còn việc nào trong nhóm này.')].filter(Boolean));
      };
      const than = h('div');
      const o = h('input', { type: 'search', value: loc.chu, placeholder: 'Lọc theo tên việc, dự án', ariaLabel: 'Lọc việc', oninput: () => { loc.chu = o.value; veDs(); } });
      const ng = h('select', { ariaLabel: 'Nguồn', onchange: () => { loc.nguon = ng.value; veDs(); } }, h('option', { value: '' }, 'Mọi nguồn'), NGUON_BC.map(([m, t]) => h('option', { value: m }, `${t} (${chua.filter((v) => v.nguon === m).length})`)));
      ng.value = loc.nguon;
      veDs();
      hop.append(h('h2', {}, `Việc chưa xếp (${chua.length})`), the, h('div.hang.loc', {}, o, ng), than);
      return hop;
    };

    const dongTep = (x, ...nut) => h('div', {}, h('div', {}, x.ten), h('div.mo', {}, [vn(x.ngay), x.loai, x.nguoi, x.tieu_de].filter(Boolean).join(' · ')), h('div.mo', {}, x.noi || (x.trang_thai === 'loi' ? 'Chưa tải được về máy nhà' : 'Đang chờ máy nhà tải')), nut);
    let tatCaTep = false;
    const veTep = () => {
      const chua = d.tep.filter((x) => !x.tieu_chi_id && !x.bo);
      if (!d.tep.length) return null;
      const chinh = chua.filter((x) => x.loai || x.goi_y); const ds = tatCaTep ? chua : chinh;
      return h('section', {}, h('h2', {}, `Tệp thư trường có thể làm minh chứng (${chinh.length})`),
        h('p.mo', {}, 'Thư mời, quyết định, biên bản và giấy tờ tương tự trong kỳ. Đây chỉ là gợi ý theo tên tệp, bạn chọn tiêu chí thì tệp mới vào hồ sơ.'),
        h('ul.ds-viec', {}, ds.slice(0, 100).map((x) => h('li', {}, dongTep(x, h('div.hang', {}, x.goi_y && h('button.chu', { type: 'button', onclick: () => xep([x.khoa], x.goi_y) }, 'Nhận: ' + tenTc(d.tieu_chi.find((t) => t.id === x.goi_y))),
          chonTc({ ariaLabel: 'Xếp ' + x.ten, onchange: (e) => e.target.value && xep([x.khoa], e.target.value === 'bo' ? 'bo' : +e.target.value) })))))),
        chua.length > chinh.length && h('button', { type: 'button', onclick: () => { tatCaTep = !tatCaTep; ve(); } }, tatCaTep ? 'Chỉ hiện giấy tờ' : `Hiện cả ${chua.length - chinh.length} tệp khác`));
    };

    const veTieuChi = (t) => {
      if (t.muc_lon) return h('h2.nhom', {}, tenTc(t), t.muc_diem && h('span.mo', {}, ' ' + t.muc_diem));
      const viec = d.viec.filter((v) => v.tieu_chi_id === t.id);
      const n = nhap.get(t.id) || {};
      const o = {
        du_lieu: h('input', { value: n.du_lieu ?? t.du_lieu, maxLength: 200, placeholder: 'Số giờ, số buổi, tỷ lệ… theo số liệu chính thức' }),
        noi_dung: h('textarea', { value: n.noi_dung ?? t.noi_dung, rows: 5, maxLength: 8000 }),
        tu_khoa: h('input', { value: n.tu_khoa ?? t.tu_khoa, maxLength: 1000, placeholder: 'coi thi, gác thi' }) };
      const theoLich = h('input', { type: 'checkbox', checked: n.theo_lich ?? t.theo_lich });
      const tep = d.tep.filter((x) => x.tieu_chi_id === t.id);
      const nho = () => nhap.set(t.id, { ...Object.fromEntries(Object.entries(o).map(([k, x]) => [k, x.value])), theo_lich: theoLich.checked });
      Object.values(o).forEach((x) => x.addEventListener('input', nho)); theoLich.addEventListener('change', nho);
      const el = h('details.tieu-chi', { open: mo.has(t.id), ontoggle: () => { if (el.open) mo.add(t.id); else mo.delete(t.id); } },
        h('summary', {}, h('span', {}, t.ma && h('b', {}, t.ma + ' '), t.ten), h('span.mo', {}, [t.muc_diem, viec.length ? viec.length + (t.theo_lich ? ' buổi, việc' : ' việc') : '', tep.length ? tep.length + ' minh chứng' : '', t.noi_dung ? 'đã soạn' : 'trống', nhap.has(t.id) ? 'chưa lưu' : ''].filter(Boolean).join(' · '))),
        t.huong_dan && h('p.mo.huong-dan', {}, t.huong_dan),
        viec.length > 0 && h('ul.ds-viec', {}, viec.map((v) => h('li', {}, dongViec(v, v.tu_lich && h('div.mo', {}, 'Tự vào theo lịch'), h('button.chu', { type: 'button', onclick: () => xep([v.khoa], v.tu_lich ? 'bo' : '') }, 'Bỏ ra'))))),
        tep.length > 0 && h('div', {}, h('b', {}, 'Minh chứng'), h('ul.ds-viec', {}, tep.map((x) => h('li', {}, dongTep(x, h('button.chu', { type: 'button', onclick: () => xep([x.khoa], '') }, 'Bỏ ra')))))),
        h('label.o', {}, 'Dữ liệu', o.du_lieu), h('label.o', {}, 'Diễn giải, minh chứng', o.noi_dung), h('label.o', {}, 'Từ khoá để gợi ý việc, cách nhau bằng dấu phẩy', o.tu_khoa),
        h('label.tich', {}, theoLich, 'Đếm thẳng theo lịch: buổi khớp từ khoá tự vào, xoá trên lịch thì tự ra'),
        /\{số\}/.test(t.noi_dung + t.du_lieu) ? h('p.mo', {}, `{số} hiện là ${t.so_viec}, được thay khi tải Excel.`) : theoLich.checked && h('p.mo', {}, 'Viết {số} vào chỗ cần số buổi, tệp Excel sẽ tự thay bằng số đang đếm.'),
        h('div.hang', {}, h('button.chinh', { type: 'button', onclick: async () => {
          try {
            const moi = await goi('PATCH', 'danh-gia/tieu-chi/' + t.id, { ...Object.fromEntries(Object.entries(o).map(([k, x]) => [k, x.value])), theo_lich: theoLich.checked, phien_ban: t.phien_ban });
            nhap.delete(t.id);
            if (moi.tu_khoa !== t.tu_khoa || moi.theo_lich !== t.theo_lich) d = await goi('GET', 'danh-gia/' + id); else Object.assign(t, moi);
            if (luot === doiManHinh) ve();
            thongBao('Đã lưu.');
          } catch (e) { baoLoi(e); }
        } }, 'Lưu'), viec.length > 0 && h('button', { type: 'button', onclick: () => {
          const them = viec.map((v) => `- ${v.tieu_de} (${vn(v.ngay)})`).filter((x) => !o.noi_dung.value.includes(x));
          o.noi_dung.value = [o.noi_dung.value.trimEnd(), ...them].filter(Boolean).join('\n'); nho();
        } }, 'Chèn danh sách việc')));
      return el;
    };

    const veSuaBo = () => {
      const bao = (x) => (/["\n\t]/.test(x) ? '"' + x.replace(/"/g, '""') + '"' : x);
      const o = h('textarea', { rows: 10, wrap: 'off', spellcheck: false, value: d.tieu_chi.map((t) => [t.ma, t.huong_dan ? t.ten + '\n' + t.huong_dan : t.ten, t.muc_diem, t.tu_khoa].map(bao).join('\t')).join('\n') });
      return h('details', { open: d.tieu_chi.length === 0 }, h('summary', {}, 'Bộ tiêu chí của kỳ này'),
        h('p.mo', {}, 'Mẫu đổi thì mở tệp Excel mới, bôi đen các cột STT, Nội dung, Mức điểm rồi dán đè vào đây. Cột thứ tư là từ khoá, có thể bỏ. Tiêu chí trùng tên giữ nguyên nội dung và việc đã xếp.'), h('label.o', {}, 'Bảng tiêu chí', o),
        h('div', {}, h('button.chinh', { type: 'button', onclick: async () => {
          try {
            d = await goi('PUT', `danh-gia/${id}/tieu-chi`, { bang: o.value });
            if (luot === doiManHinh) ve();
            thongBao(d.giu_lai.length ? `Đã lưu. ${d.giu_lai.length} tiêu chí không còn trong bảng nhưng đã có nội dung, được giữ ở cuối.` : 'Đã lưu bộ tiêu chí.');
          } catch (e) { baoLoi(e); }
        } }, 'Lưu bộ tiêu chí')));
    };

    const ve = () => {
      const k = d.ky; const l = d.luu_y; const o = oKy(k);
      const bo = [...d.viec, ...d.tep.map((x) => ({ ...x, tieu_de: x.ten, nguon: 'thu' }))].filter((v) => v.bo);
      const luuY = [l.dau_ghi && `Thu Ký có ghi chép từ ${vn(l.dau_ghi)}${l.dau_hop_viec ? `, Hộp việc từ ${vn(l.dau_hop_viec)}` : ''}. Việc trước đó phải tự kê.`, l.chua_het_ky && 'Kỳ này chưa kết thúc.', !l.doc_hop_viec && 'Chưa đọc được Hộp việc.',
        l.rieng_tu > 0 && `${l.rieng_tu} mục riêng tư không hiện ở đây.`].filter(Boolean);
      cho.replaceChildren(...[
        h('p', {}, h('a', { href: '#/danh-gia' }, '‹ Mọi kỳ')), h('h1', {}, k.ten), h('p.mo', {}, `${vn(k.tu)} đến ${vn(k.den)}`),
        luuY.length > 0 && h('ul.luu-y', {}, luuY.map((c) => h('li', {}, c))),
        h('div.hang', {}, h('a.nut', { href: GOC + `api/danh-gia/${id}/xlsx`, download: '' }, 'Tải Excel')),
        veSuaBo(), d.tieu_chi.length > 0 && veChuaXep(), d.tieu_chi.length > 0 && veTep(),
        d.tieu_chi.length > 0 && h('section', {}, h('h2', {}, 'Nội dung theo tiêu chí'), d.tieu_chi.map(veTieuChi)),
        bo.length > 0 && h('details', {}, h('summary', {}, `Không đưa vào hồ sơ (${bo.length})`), h('ul.ds-viec', {}, bo.map((v) => h('li', {}, dongViec(v, h('button.chu', { type: 'button', onclick: () => xep([v.khoa], '') }, 'Trả lại')))))),
        h('details', {}, h('summary', {}, 'Sửa tên, ngày hoặc xoá kỳ'), ...o.el, h('div.hang', {}, h('button.chinh', { type: 'button', onclick: async () => { try { d = await goi('PUT', 'danh-gia/' + id, o.doc()); ve(); thongBao('Đã lưu.'); } catch (e) { baoLoi(e); } } }, 'Lưu'),
          h('button.nguy', { type: 'button', onclick: async (e) => {
            if (!e.target.dataset.chac) { e.target.dataset.chac = '1'; e.target.textContent = 'Bấm lần nữa để xoá cả nội dung đã soạn'; return; }
            try { await goi('DELETE', 'danh-gia/' + id); location.hash = '#/danh-gia'; } catch (l2) { baoLoi(l2); }
          } }, 'Xoá kỳ')))].filter(Boolean));
    };
    khung('ngay', cho);
    lamMoi = async () => {
      try { const x = await goi('GET', 'danh-gia/' + id); if (luot === doiManHinh) { d = x; ve(); } } catch (e) { if (e.ma === 404) location.hash = '#/danh-gia'; baoLoi(e); }
    };
    lamMoi();
  }

  // ---- Dự án ----

  function manDuAn(id) {
    const luot = ++doiManHinh;
    const cho = h('div', {}, h('p.dang-tai', {}, 'Đang tải…'));
    const thoiGian = (d) => {
      const [a, b, n] = [d.bat_dau, d.ket_thuc, homNay()];
      const con = cachNgay(n, b);
      const phan = Math.max(0, Math.min(100, Math.round((cachNgay(a, n) / Math.max(1, cachNgay(a, b))) * 100)));
      const chu = d.trang_thai !== 'mo' ? (d.trang_thai === 'xong' ? 'Đã xong' : 'Đã huỷ') : cachNgay(n, a) > 0 ? `Bắt đầu sau ${cachNgay(n, a)} ngày` : con < 0 ? `Quá hạn ${-con} ngày` : con === 0 ? 'Kết thúc hôm nay' : `Còn ${con} ngày`;
      const o = h('div.thanh', { role: 'img', 'aria-label': `Đã qua ${phan}% thời gian` }, h('i'));
      o.firstChild.style.width = phan + '%';
      return [h('p.mo', {}, `${ngayNgan(a)} đến ${ngayNgan(b)}. `, h('span', { className: d.trang_thai === 'mo' && con < 0 ? 'gap' : '' }, chu + '.')), d.trang_thai === 'mo' ? o : null];
    };
    if (id) {
      khung('du-an', cho);
      lamMoi = async () => {
        try {
          const { du_an: d, muc } = await goi('GET', 'du-an/' + id);
          if (luot !== doiManHinh) return;
          const viec = muc.filter((m) => m.dang !== 'ghi_chu' && m.trang_thai === 'mo').reverse();
          const qua = muc.filter((m) => !viec.includes(m));
          const goiTen = DUONG(d.tieu_de);
          cho.replaceChildren(h('p', {}, h('a', { href: '#/du-an' }, '‹ Mọi dự án')),
            h('div.dau-ngay', {}, h('h1', {}, d.tieu_de), h('button', { onclick: () => moMuc(d) }, 'Sửa dự án')), ...thoiGian(d).filter(Boolean),
            h('p.mo', {}, 'Gắn việc vào dự án này: gõ ', h('code', {}, '@' + goiTen), ' ở ô ghi, hoặc mở một mục rồi chọn dự án.'),
            h('section', {}, h('h2', {}, 'Còn phải làm'), viec.length ? h('ul.ds', {}, viec.map((m) => dongMuc(m, { ngoai: true }))) : h('p.trong', {}, 'Không còn việc nào đang mở.')),
            h('section', {}, h('h2', {}, 'Đã ghi'), qua.length ? h('ul.ds', {}, qua.map((m) => dongMuc(m, { ngoai: true }))) : h('p.trong', {}, 'Chưa có ghi chép nào gắn vào dự án này.')));
        } catch (e) { if (e.ma === 404) location.hash = '#/du-an'; baoLoi(e); }
      };
    } else {
      khung('du-an', h('h1', {}, 'Dự án'), cho);
      lamMoi = async () => {
        try {
          const ds = await goi('GET', 'du-an');
          if (luot !== doiManHinh) return;
          cho.replaceChildren(ds.length ? h('ul.du-an', {}, ds.map((d) => h('li', { className: d.trang_thai === 'mo' ? '' : 'xong' },
            h('a.ten', { href: '#/du-an/' + d.id }, d.tieu_de), ...thoiGian(d).filter(Boolean),
            h('p.mo', {}, d.so_muc ? `${d.so_muc} mục, ${d.con_mo} còn mở. ` + (d.lan_cuoi ? `Ghi gần nhất ${ngayNgan(d.lan_cuoi)}.` : 'Chưa tự ghi gì.') : 'Chưa có mục nào gắn vào.'))))
            : h('p.trong', {}, 'Chưa có dự án. Ở màn hình Hôm nay, gõ ví dụ: từ 04/01 đến 02/05 soạn bài HK2.'));
        } catch (e) { baoLoi(e); }
      };
    }
    lamMoi();
  }
  /** Tên dự án viết liền để gõ sau dấu @. */
  const DUONG = (s) => s.toLowerCase().replace(/[^\p{L}\p{N}]+/gu, '-').replace(/^-|-$/g, '');

  const KHOA_NHAP = 'thu-ky-nhap';
  const nhoNhap = { doc: () => { try { return localStorage.getItem(KHOA_NHAP) || ''; } catch { return ''; } }, ghi: (s) => { try { if (s) localStorage.setItem(KHOA_NHAP, s); else localStorage.removeItem(KHOA_NHAP); } catch { /* chế độ ẩn danh */ } } };

  function oGhi(ngay, laHomNay) {
    let doan = null; let sua = {}; let moNgay = null; let luotDoan = 0; let hen; let dangGui = false; let khoa = null;
    const o = h('textarea', { rows: 1, value: nhoNhap.doc(), ariaLabel: 'Ghi một dòng', enterKeyHint: 'send',
      placeholder: laHomNay ? 'Vừa làm gì, sắp có việc gì?' : 'Ghi bù cho ngày này' });
    const dong = h('div.doan', { 'aria-live': 'polite' });
    const luuY = h('p.luu-y.an');
    const khungNgay = h('div');
    const nut = h('button.chinh', { type: 'submit' }, 'Ghi');
    const gian = () => { o.style.height = 'auto'; o.style.height = o.scrollHeight + 'px'; };

    const ve = () => {
      if (!doan) { dong.replaceChildren(); khungNgay.replaceChildren(); luuY.classList.add('an'); return; }
      const ma = sua.loai || doan.loai;
      const m = { ...doan, ...sua };
      const dang = loaiCua(ma).dang;
      if (sua.loai) { m.han = m.han || m.bat_dau || m.ngay + ' 00:00:00'; m.bat_dau = m.bat_dau || m.han; if (dang === 'khoang') m.ket_thuc = m.ket_thuc || m.bat_dau; }
      dong.replaceChildren(
        chonLoai(ma, (moi) => { sua = { loai: moi }; moNgay = null; khungNgay.replaceChildren(); ve(); }),
        h('button', { type: 'button', ariaExpanded: String(!!moNgay), onclick: () => {
          if (moNgay) { moNgay = null; khungNgay.replaceChildren(); ve(); return; }
          moNgay = oNgay(m, dang);
          khungNgay.replaceChildren(moNgay.el);
          moNgay.el.addEventListener('input', () => { sua = { ...sua, loai: ma, ...moNgay.doc() }; ve(); });
          ve();
        } }, moTaLuc(m, dang)),
        m.du_an_id ? h('span', {}, 'Dự án: ' + m.du_an) : '',
        m.quan_trong ? h('span', {}, 'Quan trọng') : '',
        ...m.nhan.map((n) => h('span', {}, '#' + n)));
      const canXem = doan.can_xem_lai && Object.keys(sua).length === 0;
      luuY.textContent = canXem ? doan.ly_do + '. Vẫn ghi được, mục sẽ vào khay Cần xem lại.' : '';
      luuY.classList.toggle('an', !canXem);
    };
    const doanLai = async () => {
      const luot = ++luotDoan;
      if (!o.value.trim()) { doan = null; sua = {}; moNgay = null; ve(); return; }
      try {
        const kq = await goi('POST', 'doan', { cau: o.value, ngay });
        if (luot === luotDoan) { doan = kq; ve(); }
      } catch { /* xem trước không được thì vẫn ghi bình thường */ }
    };
    o.addEventListener('input', () => {
      gian(); nhoNhap.ghi(o.value); khoa = null;
      clearTimeout(hen); hen = setTimeout(doanLai, 180);
    });
    const gui = async () => {
      const cau = o.value.trim();
      if (!cau || dangGui) return;
      dangGui = true; nut.disabled = true; clearTimeout(hen);
      // Giữ nguyên khoá khi gửi lại sau lỗi mạng, để máy chủ không ghi hai lần.
      khoa = khoa || maNgauNhien();
      const gocGui = o.value;
      try {
        const m = await goi('POST', 'ghi', { cau, ngay, sua, khoa });
        luotDoan++;
        if (o.value === gocGui) { o.value = ''; nhoNhap.ghi(''); gian(); }
        khoa = null; doan = null; sua = {}; moNgay = null; ve();
        if (o.value) doanLai();
        thongBao(`Đã ghi: ${m.loai_ten}, ${moTaLuc(m, m.dang)}`, { ten: 'Sửa', lam: () => moMuc(m) });
        taiLai();
      } catch (e) {
        if (e.ma !== 401) thongBao(e.message + ' Câu vừa gõ vẫn còn trong ô.');
      } finally { dangGui = false; nut.disabled = false; o.focus(); }
    };
    o.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && e.keyCode !== 229) { e.preventDefault(); gui(); }
    });
    const el = h('form.ghi', { onsubmit: (e) => { e.preventDefault(); gui(); } }, o, khungNgay, luuY, h('div.duoi', {}, dong, nut));
    requestAnimationFrame(() => { gian(); if (o.value) doanLai(); o.focus({ preventScroll: true }); });
    // Lưu xong thì ô chỉ còn lại phần chưa thành mục nào, để không mất chữ.
    const xoaDoan = (goc, conLai) => {
      if (o.value !== goc) return;
      clearTimeout(hen); luotDoan++;
      o.value = conLai; nhoNhap.ghi(conLai); gian(); khoa = null; doan = null; sua = {}; moNgay = null; ve();
      if (conLai) doanLai();
    };
    return h('div', {}, el, oPhanTich(o, ngay, xoaDoan));
  }

  // ---- Phân tích một đoạn thành nhiều mục rồi lưu ----

  /** Hai nút dưới ô ghi. Phân tích chỉ đề xuất; bấm lưu mới ghi vào nhật ký, lịch, dự án và Hộp việc nếu có tích. */
  function oPhanTich(o, ngay, xoaDoan) {
    let ds = []; let sot = []; let goc = ''; let noi = null; let duAn = []; let dangChay = false;
    const nutTich = h('button', { type: 'button' }, 'Phân tích, phân loại việc');
    const nutLuu = h('button', { type: 'button', disabled: true }, 'Lưu vào nơi cần thiết');
    const ghiChu = h('p.mo');
    const bang = h('div.phan-tich', { 'aria-live': 'polite' });
    const veNoi = () => {
      ghiChu.textContent = !noi ? '' : noi.gemini
        ? 'Khi bấm Phân tích, đoạn trong ô và tên các dự án không riêng tư được gửi sang Google để Gemini đọc.'
        : 'Chưa có khoá Gemini nên trang sẽ phân tích bằng luật có sẵn. ';
      if (noi && !noi.gemini) ghiChu.append(h('a', { href: '#/cai-dat' }, 'Thêm khoá trong Cài đặt'));
    };
    const hoiNoi = () => goi('GET', 'noi-luu').then((n) => { noi = n; veNoi(); }, () => {});
    hoiNoi();
    const capNhatNut = () => {
      const con = ds.filter((x) => !x.xong).length;
      nutTich.disabled = dangChay; nutLuu.disabled = dangChay || !con;
      nutLuu.className = con ? 'chinh' : '';
      nutLuu.textContent = con ? `Lưu ${con} mục vào nơi cần thiết` : 'Lưu vào nơi cần thiết';
    };

    const veMuc = (x) => {
      const m = x.m;
      const dang = loaiCua(m.loai).dang;
      if (x.xong) {
        return h('li.da-luu', {}, h('div.ten', {}, '✓ ' + x.xong.tieu_de), h('ul', {}, x.noi.map((n) => h('li', { className: n.loi ? 'gap' : '' }, n.chu))),
          h('div.hang', {}, h('button', { type: 'button', onclick: () => moMuc(x.xong) }, 'Mở'),
            x.hvLoi && h('button', { type: 'button', onclick: async (e) => { e.target.disabled = true; await guiHopViec(x); baoKetQua(); ve(); } }, 'Gửi lại sang Hộp việc'),
            x.hvLoi && h('a', { href: '/', target: '_blank', rel: 'noopener' }, 'Mở Hộp việc để đăng nhập')));
      }
      const tieuDe = h('input', { type: 'text', value: m.tieu_de, maxLength: 300, ariaLabel: 'Tên việc', oninput: (e) => { m.tieu_de = e.target.value; } });
      const nutNgay = h('button', { type: 'button', ariaExpanded: String(!!x.moNgay), onclick: () => { x.moNgay = !x.moNgay; ve(); } }, moTaLuc(m, dang));
      const oN = x.moNgay ? oNgay(m, dang) : null;
      if (oN) oN.el.addEventListener('input', () => { Object.assign(m, oN.doc(), { ly_do: '' }); li.querySelector('.luu-y')?.remove(); nutNgay.textContent = moTaLuc(m, dang); });
      const moi = ds.map((y, i) => [y, i]).filter(([y]) => y !== x && loaiCua(y.m.loai).dang === 'khoang' && !y.xong);
      const chonDuAn = dang !== 'khoang' && (duAn.length || moi.length) ? h('select', { ariaLabel: 'Dự án', onchange: (e) => {
        const v = e.target.value; m.du_an_id = v && v[0] !== 'm' ? Number(v) : null; x.cha = v[0] === 'm' ? ds[Number(v.slice(1))] : null;
      } }, h('option', { value: '' }, 'Không thuộc dự án'),
      moi.map(([y, i]) => h('option', { value: 'm' + i, selected: x.cha === y }, 'Mới: ' + y.m.tieu_de)),
      duAn.map((d) => h('option', { value: d.id, selected: d.id === m.du_an_id }, d.tieu_de))) : null;
      const li = h('li', {}, tieuDe,
        h('div.hang', {}, chonLoai(m.loai, (loaiMoi) => {
          const d2 = loaiCua(loaiMoi).dang;
          m.loai = loaiMoi;
          // Đổi loại thì ngày đang có đi theo.
          const moc = m.bat_dau || m.han || m.ngay + ' 00:00:00';
          if (d2 === 'han') { m.han = m.han || moc; m.bat_dau = m.ket_thuc = null; } else {
            m.han = null; m.bat_dau = d2 === 'ghi_chu' && m.ca_ngay ? null : moc;
            if (d2 === 'khoang') { m.ket_thuc = m.ket_thuc || moc; m.ca_ngay = true; m.du_an_id = null; x.cha = null; } else if (d2 === 'ghi_chu') m.ket_thuc = null;
          }
          for (const y of ds) if (y.cha === x && d2 !== 'khoang') y.cha = null;
          ve();
        }), nutNgay, chonDuAn, h('button.nguy', { type: 'button', ariaLabel: 'Bỏ mục ' + m.tieu_de, onclick: () => { for (const y of ds) if (y.cha === x) y.cha = null; ds = ds.filter((y) => y !== x); ve(); } }, 'Bỏ')),
        oN && oN.el,
        dang !== 'ghi_chu' && h('label.tich', {}, h('input', { type: 'checkbox', checked: x.hv, onchange: (e) => { x.hv = e.target.checked; } }), 'Gửi thêm sang Hộp việc (cả đội AI đọc được)'),
        m.ly_do && h('p.luu-y', {}, m.ly_do + '.'), x.loi && h('p.loi', { role: 'alert' }, x.loi));
      return li;
    };
    let dau = []; // dòng cho biết kết quả đến từ đâu và phần chưa thành mục
    const ve = () => { bang.replaceChildren(...dau, ...(ds.length ? [h('ul.ds', {}, ds.map(veMuc))] : [])); capNhatNut(); };

    nutTich.addEventListener('click', async () => {
      const chu = o.value.trim();
      if (!chu) { thongBao('Gõ hoặc dán nội dung vào ô trước đã'); o.focus(); return; }
      if (ds.some((x) => !x.xong) && !window.confirm('Các mục chưa lưu bên dưới sẽ được thay bằng kết quả mới. Tiếp tục?')) return;
      dangChay = true; nutTich.textContent = 'Đang phân tích…'; capNhatNut();
      const gocMoi = o.value;
      try {
        const [k, da] = await Promise.all([goi('POST', 'phan-tich', { cau: chu, ngay }), goi('GET', 'du-an')]);
        goc = gocMoi; sot = k.sot; duAn = da.filter((d) => d.trang_thai === 'mo' || k.muc.some((m) => m.du_an_id === d.id));
        ds = k.muc.map((m) => ({ m, khoa: maNgauNhien(), viec: 't' + maNgauNhien().replaceAll('-', '').slice(0, 12), hv: false }));
        k.muc.forEach((m, i) => { ds[i].cha = m.du_an_moi === null ? null : ds[m.du_an_moi]; });
        dau = [h('p', {}, k.nguon === 'gemini' ? `Gemini tách được ${ds.length} mục. Chưa lưu gì, hãy sửa rồi bấm Lưu.` : `${k.ly_do} Đã dùng luật có sẵn, được ${ds.length} mục. Chưa lưu gì, hãy sửa rồi bấm Lưu.`),
          ...(k.sot.length ? [h('p.luu-y', {}, 'Chưa thành mục nào: ' + k.sot.join(' / '))] : [])];
        ve();
      } catch (e) { baoLoi(e); } finally { dangChay = false; nutTich.textContent = 'Phân tích, phân loại việc'; capNhatNut(); hoiNoi(); }
    });

    const guiHopViec = async (x) => {
      const m = x.xong;
      x.noi = x.noi.filter((n) => !n.hv); x.hvLoi = false;
      try {
        // Trang Hộp việc cùng địa chỉ, dùng phiên đăng nhập Hộp việc sẵn có trên trình duyệt này.
        const hv = async (duong, than) => {
          const tl = await fetch(duong, than && { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(than) });
          if (tl.status === 401) throw new Error('chưa đăng nhập Hộp việc trên trình duyệt này');
          if (tl.status === 404 && !than) return null;
          if (!tl.ok) throw new Error('Hộp việc báo lỗi ' + tl.status);
          return tl.json();
        };
        // Lần trước có thể đã gửi tới nơi mà mất trả lời: hỏi trước để không tạo hai việc.
        if (!(await hv('/api.php?action=task&id=' + x.viec))) {
          await hv('/api.php?action=tasks', { id: x.viec, title: m.tieu_de, who: 'tuan', priority: m.quan_trong ? 3 : 2, due: (m.han || m.ket_thuc || m.bat_dau || '').slice(0, 10), desc: 'Ghi từ Thu Ký.' });
        }
        await goi('POST', `muc/${m.id}/hop-viec`, { viec: x.viec });
        x.noi.push({ hv: true, chu: 'Hộp việc: đã thêm, giao cho Tuấn' });
      } catch (e) {
        x.hvLoi = true;
        x.noi.push({ hv: true, loi: true, chu: 'Hộp việc: chưa gửi được, ' + e.message });
      }
    };

    nutLuu.addEventListener('click', async () => {
      dangChay = true; capNhatNut(); nutLuu.textContent = 'Đang lưu…';
      // Dự án mới lưu trước để các mục khác gắn vào được.
      const thuTu = ds.filter((x) => !x.xong).sort((a, b) => (loaiCua(b.m.loai).dang === 'khoang') - (loaiCua(a.m.loai).dang === 'khoang'));
      for (const x of thuTu) {
        const m = x.m;
        x.loi = '';
        try {
          if (x.cha && !x.cha.xong) throw new Error('Dự án "' + x.cha.m.tieu_de + '" chưa lưu được nên mục này đang chờ.');
          const k = await goi('POST', 'ghi', { cau: m.cau, ngay, khoa: x.khoa, sua: {
            loai: m.loai, tieu_de: m.tieu_de, ngay: m.ngay, bat_dau: m.bat_dau, ket_thuc: m.ket_thuc, han: m.han, ca_ngay: m.ca_ngay,
            quan_trong: m.quan_trong, nhan: m.nhan, du_an_id: x.cha ? x.cha.xong.id : m.du_an_id, can_xem_lai: false } });
          x.xong = k; x.moNgay = false;
          x.noi = [{ chu: 'Nhật ký ' + ngayNgan(k.ngay) + ', loại ' + k.loai_ten }];
          if (k.dang !== 'ghi_chu') {
            x.noi.push({ chu: 'Lịch: ' + moTaLuc(k, k.dang) });
            if (k.loai !== 'ke_hoach') x.noi.push({ chu: noi?.google ? 'Google Calendar: tự sang trong khoảng 10 phút' : 'Google Calendar: chưa nối' });
          }
          if (k.du_an_ten) x.noi.push({ chu: 'Dự án: ' + k.du_an_ten });
          if (x.hv && k.dang !== 'ghi_chu') await guiHopViec(x);
        } catch (e) { x.loi = 'Chưa lưu được. ' + e.message; if (e.ma === 401) break; }
      }
      dangChay = false;
      baoKetQua();
      ve();
      if (ds.every((x) => x.xong)) xoaDoan(goc, sot.join('\n'));
      taiLai();
    });
    const baoKetQua = () => {
      const loi = ds.filter((x) => !x.xong).length;
      const hvLoi = ds.filter((x) => x.hvLoi).length;
      dau = [h('p', { role: 'status' }, `Đã lưu ${ds.length - loi} mục.` + (loi ? ` ${loi} mục chưa lưu được, xem lý do bên dưới rồi bấm Lưu lại.` : '') + (hvLoi ? ` ${hvLoi} mục chưa sang được Hộp việc.` : '')), ...(sot.length ? [h('p.luu-y', {}, 'Chưa thành mục nào, vẫn để trong ô: ' + sot.join(' / '))] : [])];
    };
    return h('div', {}, h('div.hang.hai-nut', {}, nutTich, nutLuu), ghiChu, bang);
  }
  function maNgauNhien() {
    const b = crypto.getRandomValues(new Uint8Array(16));
    const s = Array.from(b, (x) => x.toString(16).padStart(2, '0')).join('');
    return [s.slice(0, 8), s.slice(8, 12), s.slice(12, 16), s.slice(16, 20), s.slice(20)].join('-');
  }

  // ---- Lịch ----

  let lichNho = { view: null, date: null, tat: new Set() };
  function manLich() {
    const luot = ++doiManHinh;
    const cho = h('div');
    let lich;
    const loc = h('div.loc', {}, loai.filter((l) => l.dang !== 'ghi_chu' && (!l.an || l.so_muc)).map((l) => h('label', {},
      h('input', { type: 'checkbox', checked: !lichNho.tat.has(l.ma), onchange: (e) => {
        if (e.target.checked) lichNho.tat.delete(l.ma); else lichNho.tat.add(l.ma);
        lich.refetchEvents();
      } }), h('span.cham', { mau: l.mau }), l.ten)),
    h('label', {}, h('input', { type: 'checkbox', checked: !lichNho.tat.has(':hop-viec'), onchange: (e) => {
      if (e.target.checked) lichNho.tat.delete(':hop-viec'); else lichNho.tat.add(':hop-viec');
      lich.refetchEvents();
    } }), h('span.cham.vien'), 'Hộp việc'),
    h('label', {}, h('input', { type: 'checkbox', checked: lichNho.thanhDai, onchange: (e) => { lichNho.thanhDai = e.target.checked; lich.refetchEvents(); } }), 'Thanh dài hơn một tuần'));
    khung('lich', loc, cho);
    const suKien = (m) => {
      const laHan = m.dang === 'han';
      const caNgay = m.ca_ngay || m.dang === 'khoang';
      const dau = laHan ? m.han : m.bat_dau;
      const cuoi = laHan ? m.han : m.ket_thuc || m.bat_dau;
      const lop = [];
      if (m.trang_thai !== 'mo') lop.push('xong');
      if (laHan && m.trang_thai === 'mo' && cachNgay(homNay(), m.han) < 0) lop.push('qua-han');
      return {
        id: String(m.id), allDay: caNgay, title: (laHan ? '⚑ ' : '') + (m.quan_trong ? '❗ ' : '') + m.tieu_de,
        start: caNgay ? dau.slice(0, 10) : dau,
        // Lịch hiểu ngày cuối là không tính, nên cộng thêm một ngày. Mốc không có giờ kết thúc được vẽ cao một giờ.
        end: caNgay ? congNgay(cuoi, 1) : m.ket_thuc && !laHan ? m.ket_thuc : congGio(dau),
        backgroundColor: laHan && m.trang_thai === 'mo' && cachNgay(homNay(), m.han) <= 3 && cachNgay(homNay(), m.han) >= 0 ? '#8A6410' : loaiCua(m.loai).mau,
        classNames: lop, durationEditable: !laHan, extendedProps: { m },
      };
    };
    // Dự án, kế hoạch dài hơn một tuần phủ kín lịch tháng và che mất việc trong ngày, nên mặc định chỉ hiện ngày đầu và ngày cuối.
    const laDai = (m) => (m.dang === 'khoang' || m.loai === 'ke_hoach') && m.ca_ngay && m.ket_thuc && cachNgay(m.bat_dau, m.ket_thuc) >= 7;
    const haiDau = (m, tu, den) => [['bat_dau', 'Bắt đầu: '], ['ket_thuc', 'Kết thúc: ']].filter(([k]) => doc(m[k]) >= tu && doc(m[k]) < den)
      .map(([k, chu]) => ({ ...suKien(m), id: `${m.id}-${k}`, title: chu + m.tieu_de, start: m[k].slice(0, 10), end: congNgay(m[k], 1), editable: false, startEditable: false, durationEditable: false }));
    const doiNgay = async ({ event, revert }) => {
      const m = event.extendedProps.m;
      const s = (d) => `${chuoiNgay(d)} ${hai(d.getHours())}:${hai(d.getMinutes())}`;
      const truNgay = (d) => { const x = new Date(d); x.setDate(x.getDate() - 1); return chuoiNgay(x); };
      const sua = { ca_ngay: event.allDay };
      if (m.dang === 'han') sua.han = event.allDay ? chuoiNgay(event.start) : s(event.start);
      else if (m.dang === 'khoang') {
        if (!event.allDay) { revert(); thongBao('Dự án tính theo ngày, không đặt vào giờ được.'); return; }
        sua.bat_dau = chuoiNgay(event.start); sua.ket_thuc = truNgay(event.end);
      } else {
        sua.bat_dau = event.allDay ? chuoiNgay(event.start) : s(event.start);
        if (event.allDay) { const c = truNgay(event.end); sua.ket_thuc = c > sua.bat_dau ? c : null; }
        else sua.ket_thuc = m.ket_thuc || event.end - event.start !== 36e5 ? s(event.end) : null;
      }
      if (!(await suaMuc(m, sua, 'Đã đổi sang ' + ngayNgan(chuoiNgay(event.start))))) revert();
    };
    const rong = matchMedia('(min-width:52rem)').matches;
    lich = EventCalendar.create(cho, {
      view: lichNho.view || (rong ? 'dayGridMonth' : 'listMonth'), date: lichNho.date || homNay(),
      locale: 'vi', firstDay: 1, height: rong ? '46rem' : 'auto', nowIndicator: true, dayMaxEvents: true, lazyFetching: false,
      headerToolbar: { start: 'title', center: '', end: 'prev,today,next dayGridMonth,timeGridWeek,listMonth' },
      buttonText: { today: 'Hôm nay', dayGridMonth: 'Tháng', timeGridWeek: 'Tuần', listMonth: 'Danh sách', prev: 'Trước', next: 'Sau', close: 'Đóng' },
      noEventsContent: 'Không có mục nào trong khoảng này.', moreLinkContent: (a) => `thêm ${a.num}`,
      allDayContent: 'Cả ngày', scrollTime: '07:00:00', editable: true,
      eventTimeFormat: { hour: '2-digit', minute: '2-digit', hour12: false }, slotLabelFormat: { hour: '2-digit', minute: '2-digit', hour12: false },
      eventSources: [{ events: async ({ start, end }) => {
        try {
          const ds = await goi('GET', `lich?tu=${chuoiNgay(start)}&den=${chuoiNgay(end)}`);
          return ds.filter((m) => !lichNho.tat.has(m.loai)).flatMap((m) => (laDai(m) && !lichNho.thanhDai ? haiDau(m, start, end) : [suKien(m)]));
        } catch (e) { baoLoi(e); return []; }
      } }, { events: async ({ start, end }) => {
        // Lớp chỉ đọc từ Hộp việc. Không đọc được thì lịch riêng vẫn chạy.
        if (lichNho.tat.has(':hop-viec')) return [];
        const d = await goi('GET', `hop-viec?tu=${chuoiNgay(start)}&den=${chuoiNgay(end)}`).catch(() => ({ muc: [] }));
        return d.muc.map((v) => ({ id: `hv-${v.kieu}-${v.id}`, allDay: true, start: v.han, end: congNgay(v.han, 1), editable: false, startEditable: false, durationEditable: false,
          title: (v.kieu === 'du_an' ? 'Hộp việc, dự án: ' : 'Hộp việc: ') + v.tieu_de, classNames: ['hop-viec'], extendedProps: { hv: v } }));
      } }],
      // Mốc không có giờ kết thúc chỉ hiện giờ bắt đầu, không hiện giờ kết thúc được thêm để vẽ.
      eventContent: ({ event }) => {
        const m = event.extendedProps.m;
        if (!m) return { domNodes: [h('div.ec-event-title', {}, event.title)] };
        const t = event.allDay ? '' : `${hai(event.start.getHours())}:${hai(event.start.getMinutes())}` + (m.ket_thuc ? `–${hai(event.end.getHours())}:${hai(event.end.getMinutes())}` : '');
        return { domNodes: [t && h('div.ec-event-time', {}, t), h('div.ec-event-title', {}, event.title)].filter(Boolean) };
      },
      eventClick: ({ event }) => (event.extendedProps.m ? moMuc(event.extendedProps.m) : moHopViec(event.extendedProps.hv)),
      dateClick: ({ date }) => { location.hash = '#/ngay/' + chuoiNgay(date); },
      eventDrop: doiNgay, eventResize: doiNgay,
      datesSet: ({ view }) => { lichNho.view = view.type; if (lich) lichNho.date = lich.getOption('date'); },
    });
    lamMoi = () => { if (luot === doiManHinh) lich.refetchEvents(); };
    huyManHinh = () => { lichNho.date = lich.getOption('date'); EventCalendar.destroy(lich); };
  }
  function moHopViec(v) {
    const hop = h('dialog', { onclose: () => hop.remove(), 'aria-label': 'Việc từ Hộp việc' }, h('h2', {}, v.tieu_de),
      h('p', {}, `${v.kieu === 'du_an' ? 'Dự án' : 'Việc'} trong Hộp việc, hạn ${ngayNgan(v.han)}.`, v.nguoi ? ` Giao cho: ${v.nguoi}.` : '', v.du_an ? ` Dự án: ${v.du_an}.` : ''),
      h('p.mo', {}, 'Chỉ xem ở đây. Muốn sửa thì mở Hộp việc.'),
      h('div.hang', {}, h('button', { onclick: () => hop.close() }, 'Đóng'), h('a', { href: '/', target: '_blank', rel: 'noopener' }, 'Mở Hộp việc')));
    document.body.append(hop);
    hop.showModal();
  }
  function congGio(s) { const d = doc(s); d.setHours(Number(s.slice(11, 13)) + 1, Number(s.slice(14, 16))); return `${chuoiNgay(d)} ${hai(d.getHours())}:${hai(d.getMinutes())}:00`; }
  let huyManHinh = null;

  // ---- Tìm ----

  let timNho = { chu: '', loai: '', tu: '', den: '' };
  function manTim() {
    const luot = ++doiManHinh;
    let so = 0; let hen;
    const kq = h('div', { 'aria-live': 'polite' });
    const chu = h('input', { type: 'search', value: timNho.chu, placeholder: 'chữ hoặc #nhãn' });
    const chon = h('select', {}, h('option', { value: '' }, 'Mọi loại'), loai.map((l) => h('option', { value: l.ma, selected: l.ma === timNho.loai }, l.ten)));
    const tu = h('input', { type: 'date', value: timNho.tu });
    const den = h('input', { type: 'date', value: timNho.den });
    lamMoi = async () => {
      timNho = { chu: chu.value, loai: chon.value, tu: tu.value, den: den.value };
      const lan = ++so;
      try {
        const d = await goi('GET', 'tim?' + new URLSearchParams(timNho));
        if (lan !== so || luot !== doiManHinh) return;
        kq.replaceChildren(d.muc.length
          ? h('ul.ds', {}, d.muc.map((m) => dongMuc(m, { ngoai: true })))
          : h('p.trong', {}, 'Không có mục nào khớp.'),
        d.con_nua ? h('p.mo', {}, 'Chỉ hiện 200 mục gần nhất. Thu hẹp khoảng ngày để thấy phần còn lại.') : '');
      } catch (e) { baoLoi(e); }
    };
    const el = h('form.tim', { onsubmit: (e) => { e.preventDefault(); lamMoi(); }, oninput: () => { clearTimeout(hen); hen = setTimeout(() => luot === doiManHinh && lamMoi(), 250); } },
      h('label.o', {}, 'Tìm', chu), h('label.o', {}, 'Loại', chon), h('label.o', {}, 'Từ ngày', tu), h('label.o', {}, 'Đến ngày', den),
      h('button', { type: 'button', onclick: () => { chu.value = chon.value = tu.value = den.value = ''; lamMoi(); } }, 'Xoá lọc'));
    khung('tim', h('h1', {}, 'Tìm'), el, kq);
    lamMoi();
  }

  // ---- Cài đặt ----

  function veNhanTruong(khungVe, d) {
    const o = (gt) => h('textarea', { rows: 3, value: gt, maxLength: 2000 });
    const truong = o(d.truong); const caNhan = o(d.ca_nhan);
    khungVe.replaceChildren(h('h2', {}, 'Nhãn Trường'),
      h('p', {}, 'Thu Ký tự gắn nhãn Trường theo tiêu đề và dự án, không gửi gì cho AI. Việc nào bạn chọn tay thì giữ theo bạn. Gõ #trường ở trang Tìm để xem các mục có nhãn này.'),
      h('label.o', {}, 'Từ khoá của trường, cách nhau bằng dấu phẩy', truong), h('label.o', {}, 'Từ khoá cá nhân', caNhan),
      h('div', {}, h('button.chinh', { type: 'button', onclick: async () => {
        try { veNhanTruong(khungVe, await goi('POST', 'nhan-truong', { truong: truong.value, ca_nhan: caNhan.value })); thongBao('Đã lưu.'); } catch (e) { baoLoi(e); }
      } }, 'Lưu')));
  }

  function manCaiDat() {
    const luot = ++doiManHinh;
    const khungLoai = h('div.the');
    const rac = h('div');
    const khungGoogle = h('div.the');
    const khungHopViec = h('div.the');
    const khungTruong = h('div.the', { id: 'nhan-truong' });
    const khungThu = h('div.the');
    const khungGemini = h('div.the', { id: 'gemini' });
    const khungTram = h('div.the', { id: 'tram' });
    const capNhatLoai = async (cach, duong, d) => { try { loai = await goi(cach, duong, d); veLoai(); return true; } catch (e) { baoLoi(e); veLoai(); return false; } };
    const veLoai = () => {
      const ten = h('input', { type: 'text', placeholder: 'Tên loại mới', maxLength: 60, required: true, ariaLabel: 'Tên loại mới' });
      const mau = h('input', { type: 'color', value: '#0F6B55', ariaLabel: 'Màu' });
      const dang = h('select', {}, Object.entries(DANG).map(([v, t]) => h('option', { value: v }, t)));
      khungLoai.replaceChildren(h('h2', {}, 'Loại việc'),
        ...loai.map((l) => h('div.dong-loai', {},
          h('input', { type: 'color', value: l.mau, ariaLabel: 'Màu của ' + l.ten, onchange: (e) => capNhatLoai('PATCH', 'loai/' + l.ma, { mau: e.target.value }) }),
          h('input', { type: 'text', value: l.ten, maxLength: 60, ariaLabel: 'Tên loại', onchange: (e) => capNhatLoai('PATCH', 'loai/' + l.ma, { ten: e.target.value }) }),
          h('span', {}, l.so_muc + ' mục'),
          h('button', { onclick: () => capNhatLoai('PATCH', 'loai/' + l.ma, { an: !l.an }) }, l.an ? 'Hiện' : 'Ẩn'))),
        h('form', { className: 'hang', onsubmit: async (e) => { e.preventDefault(); if (await capNhatLoai('POST', 'loai', { ten: ten.value, mau: mau.value, dang: dang.value })) thongBao('Đã thêm loại'); } },
          mau, h('label.o', {}, 'Loại mới', ten), h('label.o', {}, 'Hiện trên lịch', dang), h('button', { type: 'submit' }, 'Thêm')));
    };
    const cu = h('input', { type: 'password', autocomplete: 'current-password', required: true });
    const moi = h('input', { type: 'password', autocomplete: 'new-password', required: true, minLength: 10 });
    const loiMk = h('p.loi', { role: 'alert' });
    khung('cai-dat', h('h1', {}, 'Cài đặt'), khungLoai,
      h('div.the', {}, h('h2', {}, 'Tải dữ liệu về'), h('p', {}, 'JSON chứa đầy đủ và khôi phục lại được. HTML để đọc và in. Thư trường tải riêng ở mục Thư trường.'),
        h('div.hang', {}, h('a', { href: GOC + 'api/xuat?dang=json', download: '' }, 'Tải JSON'), h('a', { href: GOC + 'api/xuat?dang=html', download: '' }, 'Tải HTML'))),
      khungTruong, khungHopViec, khungGoogle, khungThu, khungGemini, khungTram,
      h('div.the', {}, h('h2', {}, 'Thùng rác'), h('p', {}, 'Mục đã xoá được giữ 30 ngày.'), rac),
      h('form.the', { onsubmit: async (e) => {
        e.preventDefault(); loiMk.textContent = '';
        try { await goi('POST', 'doi-mat-khau', { cu: cu.value, moi: moi.value }); cu.value = moi.value = ''; thongBao('Đã đổi mật khẩu. Các máy khác đã bị đăng xuất.'); } catch (e2) { loiMk.textContent = e2.message; }
      } }, h('h2', {}, 'Đổi mật khẩu'), h('label.o', {}, 'Mật khẩu hiện tại', cu), h('label.o', {}, 'Mật khẩu mới, ít nhất 10 ký tự', moi), loiMk, h('div', {}, h('button', { type: 'submit' }, 'Đổi mật khẩu'))),
      h('div.the', {}, h('div', {}, h('button', { onclick: async () => { try { await goi('POST', 'dang-xuat'); manDangNhap(); } catch (e) { baoLoi(e); } } }, 'Đăng xuất'))));
    lamMoi = async () => {
      try {
        const [ds, l] = await Promise.all([goi('GET', 'thung-rac'), goi('GET', 'loai')]);
        if (luot !== doiManHinh) return;
        loai = l; veLoai();
        if (!khungGoogle.querySelector('textarea')) goi('GET', 'google').then((d) => veGoogle(khungGoogle, d), baoLoi);
        if (!khungTruong.querySelector('textarea')) goi('GET', 'nhan-truong').then((d) => veNhanTruong(khungTruong, d), baoLoi);
        goi('GET', 'dien-hop-viec').then((d) => veHopViec(khungHopViec, d), baoLoi);
        if (!khungThu.querySelector('ol')) goi('GET', 'thu').then((d) => veThu(khungThu, d, () => luot === doiManHinh), baoLoi);
        if (!khungGemini.querySelector('input')?.value) goi('GET', 'gemini').then((d) => veGemini(khungGemini, d, () => luot === doiManHinh), baoLoi);
        if (!khungTram.querySelector('ol')) goi('GET', 'co-van/tram').then((d) => veTram(khungTram, d), baoLoi);
        rac.replaceChildren(ds.length ? h('ul.ds', {}, ds.map((m) => h('li', {}, h('span.luc', {}, m.xoa_luc.slice(8, 10) + '/' + m.xoa_luc.slice(5, 7)), h('span.than', {}, m.tieu_de),
          h('button', { onclick: () => goi('POST', `muc/${m.id}/khoi-phuc`).then(() => { thongBao('Đã khôi phục'); taiLai(); }, baoLoi) }, 'Khôi phục')))) : h('p.trong', {}, 'Thùng rác trống.'));
      } catch (e) { baoLoi(e); }
    };
    lamMoi();
  }

  // ---- Điền từ Hộp việc ----

  function veHopViec(khung, d) {
    const lam = (duong, chu) => async (e) => {
      e.target.disabled = true;
      try { const k = await goi('POST', duong); veHopViec(khung, k); thongBao(chu(k)); } catch (e2) { baoLoi(e2); e.target.disabled = false; }
    };
    khung.replaceChildren(h('h2', {}, 'Điền lịch từ Hộp việc và OPPM'),
      h('p', {}, d.lan_cuoi ? `${d.so_muc} mục, điền lần cuối ${gio(d.lan_cuoi)} ${ngayNgan(d.lan_cuoi)}. Mỗi đêm trang tự cập nhật.` : 'Việc còn mở, dự án có hạn và các dòng OPPM được chép thành mục sửa được trên lịch.'),
      h('p.mo', {}, 'Phần đã sửa hoặc xoá ở đây được giữ nguyên khi điền lại. Hộp việc và OPPM không bị thay đổi.'),
      h('div.hang', {}, h('button', { className: d.lan_cuoi ? '' : 'chinh', onclick: lam('dien-hop-viec', (k) => `Đã thêm ${k.them}, cập nhật ${k.sua}, bỏ ${k.bo} mục`) }, d.lan_cuoi ? 'Cập nhật ngay' : 'Điền vào lịch'),
        d.lan_cuoi && h('button.nguy', { onclick: lam('dien-hop-viec/go', (k) => `Đã gỡ ${k.bo} mục chưa sửa`) }, 'Gỡ các mục chưa sửa')));
  }

  // ---- Google Calendar ----

  function veLichGoogle(l) {
    if (!l.ds.length) return h('p.mo', {}, 'Muốn chép sự kiện từ lịch Google vào đây: bấm Tạo lại tập lệnh, rồi dán đè lên tập lệnh cũ trong script.google.com.');
    const o = l.ds.map((x) => h('label.tich', {}, h('input', { type: 'checkbox', value: x.id, checked: l.chon.includes(x.id) }), x.ten));
    return h('form', { onsubmit: async (e) => {
      e.preventDefault();
      try { await goi('POST', 'google/lich', { chon: o.map((x) => x.firstChild).filter((i) => i.checked).map((i) => i.value) }); thongBao('Đã lưu. Google sẽ gửi sự kiện trong khoảng 10 phút.'); } catch (e2) { baoLoi(e2); }
    } }, h('h3', {}, 'Chép từ Google vào Thu Ký'),
    h('p.mo', {}, 'Chỉ sự kiện của lịch được tích mới được chép, từ 30 ngày trước tới 180 ngày sau. Sửa ở đây không đổi lịch gốc.' + (l.lan_cuoi ? ` Nhận lần cuối ${gio(l.lan_cuoi)} ${ngayNgan(l.lan_cuoi)}.` : '')),
    o, h('button', { type: 'submit' }, 'Lưu lịch đã chọn'));
  }

  function veThuNhac(t) {
    const dong = (k, chu) => {
      const bat = h('input', { type: 'checkbox', checked: t[k] });
      const luc = h('input', { type: 'time', value: t['gio_' + k], required: true, ariaLabel: 'Giờ gửi: ' + chu });
      return { el: h('div.hang', {}, h('label.tich', {}, bat, chu), luc), doc: () => ({ [k]: bat.checked, ['gio_' + k]: luc.value }) };
    };
    const [a, b] = [dong('sang', 'Tóm tắt việc trong ngày'), dong('han', 'Hạn của ngày mai, gửi hôm trước')];
    return h('form', { onsubmit: async (e) => {
      e.preventDefault();
      try { await goi('POST', 'google/thu-nhac', { ...a.doc(), ...b.doc() }); thongBao('Đã lưu thư nhắc'); } catch (e2) { baoLoi(e2); }
    } }, h('h3', {}, 'Thư nhắc vào Gmail'),
    h('p.mo', {}, 'Gửi vào chính tài khoản đang nối, chỉ khi có việc. Nối từ trước thì cần tạo lại và dán lại tập lệnh một lần.'), a.el, b.el, h('button', { type: 'submit' }, 'Lưu thư nhắc'));
  }

  function veGoogle(khung, d) {
    const lam = (duong, than, chu) => async () => {
      try { veGoogle(khung, await goi('POST', duong, than ? than() : {})); if (chu) thongBao(chu); } catch (e) { baoLoi(e); }
    };
    const phut = h('input', { type: 'number', min: 5, max: 1440, value: d.nhac.phut_truoc });
    const ngay = h('input', { type: 'text', inputMode: 'numeric', value: d.nhac.ngay_truoc.join(', ') });
    const gioNhac = h('input', { type: 'time', value: d.nhac.gio_nhac });
    const tinhTrang = d.tap_lenh ? 'Đã tạo tập lệnh. Làm bốn bước dưới đây, mất khoảng hai phút.'
      : !d.da_tao ? 'Chưa nối. Việc có ngày giờ và thời hạn sẽ được đưa sang một lịch riêng tên Thu Ký trong Google Calendar, kèm lời nhắc.'
        : d.lan_cuoi ? `Đang nối. Google lấy dữ liệu lần cuối lúc ${gio(d.lan_cuoi)} ${ngayNgan(d.lan_cuoi)}.`
          : 'Đã tạo tập lệnh nhưng Google chưa lấy dữ liệu lần nào.';
    khung.replaceChildren(h('h2', {}, 'Nhắc việc qua Google Calendar và Gmail'), h('p', {}, tinhTrang));
    if (d.tap_lenh) {
      const o = h('textarea', { rows: 6, readOnly: true, value: d.tap_lenh, ariaLabel: 'Tập lệnh', className: 'ma' });
      khung.append(h('ol', {},
        h('li', {}, 'Bấm Sao chép.'),
        h('li', {}, 'Lần đầu: mở ', h('a', { href: 'https://script.google.com/create', target: '_blank', rel: 'noopener' }, 'dự án mới'), ' bằng đúng tài khoản Google muốn nhận lời nhắc. Đã nối trước đó: mở lại đúng dự án cũ ở ', h('a', { href: 'https://script.google.com/home', target: '_blank', rel: 'noopener' }, 'script.google.com'), '. Xoá hết chữ có sẵn, dán vào rồi lưu.'),
        h('li', {}, 'Chọn hàm caiDat ở thanh trên cùng, bấm Chạy.'),
        h('li', {}, 'Google hỏi quyền thì chọn tài khoản. Nếu thấy cảnh báo ứng dụng chưa xác minh, chọn Nâng cao rồi đi tiếp: đây là tập lệnh của chính tài khoản này.')),
      o,
      h('p.mo', {}, 'Tập lệnh chứa khoá riêng và chỉ hiện một lần. Đừng gửi cho người khác.'),
      h('div.hang', {}, h('button.chinh', { onclick: async () => {
        try { await navigator.clipboard.writeText(d.tap_lenh); thongBao('Đã sao chép tập lệnh'); } catch { o.focus(); o.select(); thongBao('Đã bôi đen, bấm Ctrl+C để sao chép'); }
      } }, 'Sao chép'), h('button', { onclick: lam('google/nhac', () => d.nhac) }, 'Đã làm xong')));
      return;
    }
    khung.append(...[
      h('form', { className: 'hang', onsubmit: (e) => { e.preventDefault(); lam('google/nhac', () => ({
        phut_truoc: Number(phut.value), ngay_truoc: ngay.value.split(/[^0-9]+/).filter(Boolean).map(Number), gio_nhac: gioNhac.value }), 'Đã lưu cách nhắc')(); } },
      h('label.o', {}, 'Việc có giờ: nhắc trước (phút)', phut), h('label.o', {}, 'Thời hạn: nhắc trước (ngày)', ngay), h('label.o', {}, 'Nhắc hạn vào lúc', gioNhac), h('button', { type: 'submit' }, 'Lưu cách nhắc')),
      d.da_tao && veThuNhac(d.thu_nhac),
      d.da_tao && veLichGoogle(d.lich),
      h('p.mo', {}, 'Mục riêng tư chỉ hiện là "Việc riêng". Sửa trên Google Calendar không đổi được nhật ký.'),
      h('div.hang', {}, h('button', { className: d.da_tao ? '' : 'chinh', onclick: lam('google/tao') }, d.da_tao ? 'Tạo lại tập lệnh' : 'Tạo tập lệnh nối'),
        d.da_tao && h('button.nguy', { onclick: lam('google/ngat', null, 'Đã ngắt. Lịch Thu Ký trên Google vẫn còn, xoá trong Google Calendar nếu muốn.') }, 'Ngắt'))].filter(Boolean));
  }

  // ---- Thư trường ----

  let henThu;
  function veThu(khung, d, conMo) {
    clearTimeout(henThu);
    const lam = (duong, than, chu) => async () => {
      try { veThu(khung, await goi('POST', duong, than), conMo); if (chu) thongBao(chu); } catch (e) { baoLoi(e); }
    };
    const luc = (s) => `${gio(s)} ${ngayNgan(s)}`;
    khung.replaceChildren(h('h2', {}, 'Thư trường'));
    if (d.tap_lenh) {
      const oChep = (ten, gt, dong) => {
        const o = h('textarea.ma', { rows: dong, readOnly: true, value: gt, ariaLabel: ten });
        return h('div', {}, o, h('button', { type: 'button', onclick: async () => {
          try { await navigator.clipboard.writeText(gt); thongBao('Đã sao chép ' + ten); } catch { o.focus(); o.select(); thongBao('Đã bôi đen, bấm Ctrl+C để sao chép'); }
        } }, 'Sao chép ' + ten));
      };
      khung.append(h('ol', {},
        h('li', {}, 'Mở ', h('a', { href: 'https://script.google.com/create', target: '_blank', rel: 'noopener' }, 'dự án mới'), ' bằng đúng tài khoản thư trường. Xem hình tài khoản ở góc phải trên. Đã nối trước đó thì mở lại dự án cũ.'),
        h('li', {}, 'Bấm bánh răng (Cài đặt dự án) ở cột trái, tích ô hiện tệp appsscript.json, rồi quay lại phần Trình chỉnh sửa.'),
        h('li', {}, 'Mở tệp appsscript.json, xoá hết chữ có sẵn, dán phần này:', oChep('tệp kê khai', d.ke_khai, 4)),
        h('li', {}, 'Mở tệp Mã.gs (Code.gs), xoá hết chữ có sẵn, dán phần này rồi lưu cả hai tệp:', oChep('tập lệnh', d.tap_lenh, 6)),
        h('li', {}, 'Chọn hàm caiDat ở thanh trên cùng, bấm Chạy, rồi cho phép. Quyền xin chỉ là đọc thư.')),
      h('p.mo', {}, 'Tập lệnh chứa khoá riêng và chỉ hiện một lần. Nếu Google báo quản trị viên đã chặn thì trường không cho phép cách này.'),
      h('div', {}, h('button', { onclick: () => goi('GET', 'thu').then((x) => veThu(khung, x, conMo), baoLoi) }, 'Đã làm xong')));
      return;
    }
    const oGio = h('input', { type: 'time', value: d.gio, required: true });
    const nam = d.nam;
    const dangLay = nam && !nam.xong;
    const khungTep = h('div.dinh-kem');
    if (d.da_tao) goi('GET', 'thu/dinh-kem').then((x) => veDinhKem(khungTep, x), baoLoi);
    khung.append(...[
      h('p', {}, !d.da_tao ? 'Chưa nối. Mỗi ngày một lần, thư nhận và gửi trong ngày được chép vào nhật ký. Thư có hẹn hoặc thời hạn thì thành mục trên lịch.'
        : !d.lan_cuoi ? 'Đã tạo tập lệnh nhưng hộp thư chưa nối lần nào.'
          : `Đang nối, có ${d.so_thu.toLocaleString('vi-VN')} thư.` + (d.ngay_xong ? ` Lấy đủ tới ${luc(d.ngay_xong)}.` : ' Đang lấy thư 7 ngày gần đây.')),
      d.da_tao && h('form', { className: 'hang', onsubmit: (e) => { e.preventDefault(); lam('thu/gio', { gio: oGio.value }, 'Đã lưu giờ lấy thư')(); } },
        h('label.o', {}, 'Lấy thư mỗi ngày lúc', oGio), h('button', { type: 'submit' }, 'Lưu giờ')),
      d.da_tao && h('h3', {}, 'Thư 1 năm qua'),
      d.da_tao && h('p', { role: 'status' }, dangLay ? `Đang lấy lùi dần, đã tới ${ngayNgan(nam.den)}. Có thể đóng trang này, việc vẫn chạy tiếp.`
        : nam ? `Đã lấy xong lúc ${luc(nam.xong)}.` : 'Lấy mọi thư 12 tháng gần nhất, lưu dạng Markdown, không tải tệp đính kèm. Chạy theo đợt mỗi 10 phút, hộp thư nhiều có thể mất vài giờ.'),
      d.da_tao && h('div.hang', {}, dangLay ? h('button', { onclick: lam('thu/nam', { lay: false }, 'Đã dừng. Thư đã lấy vẫn còn.') }, 'Dừng')
        : h('button', { className: nam ? '' : 'chinh', onclick: lam('thu/nam', { lay: true }, 'Đã nhận. Đợt đầu bắt đầu trong khoảng 10 phút.') }, nam ? 'Lấy lại thư 1 năm' : 'Lấy thư 1 năm qua'),
      d.so_thu > 0 && h('a', { href: GOC + 'api/thu/md', download: '' }, 'Tải tất cả thành tệp .md')),
      d.da_tao && khungTep,
      h('p.mo', {}, 'Phân loại bằng luật viết sẵn trên máy chủ này. Thư chỉ gửi sang Gemini khi bật ở phần bên dưới. Mục đọc từ thư nằm trong khay Cần xem lại.'),
      h('div.hang', {}, h('button', { className: d.da_tao ? '' : 'chinh', onclick: lam('thu/tao') }, d.da_tao ? 'Tạo lại tập lệnh' : 'Tạo tập lệnh nối'),
        d.da_tao && h('button.nguy', { onclick: lam('thu/ngat', {}, 'Đã ngắt. Thư đã lấy vẫn còn.') }, 'Ngắt'),
        d.so_thu > 0 && h('button.nguy', { onclick: () => { if (window.confirm('Xoá mọi thư đã lấy khỏi Thu Ký? Thư trong Gmail không đổi. Mục đã sửa trên lịch được giữ.')) lam('thu/xoa', {}, 'Đã xoá thư khỏi Thu Ký')(); } }, 'Xoá thư đã lấy'))].filter(Boolean));
    if (dangLay) henThu = setTimeout(() => { if (conMo()) goi('GET', 'thu').then((x) => conMo() && veThu(khung, x, conMo), baoLoi); }, 30000);
  }

  function veDinhKem(khung, d) {
    const lam = (duong, than, chu) => async () => { try { veDinhKem(khung, await goi('POST', duong, than())); thongBao(chu); } catch (e) { baoLoi(e); } };
    const bat = h('input', { type: 'checkbox', checked: d.bat });
    const tm = h('input', { type: 'text', value: d.thu_muc, required: true, maxLength: 200 });
    const tu = h('input', { type: 'date', value: d.tu, required: true });
    const canLam = d.bat && [
      !d.tap_lenh && 'Bấm Tạo lại tập lệnh ở dưới rồi dán lại vào tài khoản trường. Tập lệnh cũ chưa biết lấy tệp.',
      !d.tram && ['Tải lại tệp trạm ở mục ', h('a', { href: '#tram', onclick: (e) => { e.preventDefault(); document.getElementById('tram').scrollIntoView(); } }, 'Trạm cố vấn'), ' rồi cài trên máy nhà.'],
      d.tram && !d.tram_dang_noi && 'Trạm trên máy nhà đang tắt. Tệp chờ ở hộp thư, trạm chạy lại thì tải tiếp.',
      d.loi_tram].filter(Boolean);
    khung.replaceChildren(...[h('h3', {}, 'Tệp đính kèm'),
      h('p', { role: 'status' }, !d.bat ? 'Đang tắt.' : `Đã lưu ${d.xong} tệp về máy nhà` + (d.cho ? `, còn ${d.cho} tệp chờ` : '') + (d.loi ? `, ${d.loi} tệp lỗi` : '') + '.'),
      canLam && canLam.length > 0 && h('ul.luu-y', {}, canLam.map((c) => h('li', {}, c))),
      h('form', { onsubmit: (e) => { e.preventDefault(); lam('thu/dinh-kem', () => ({ bat: bat.checked, thu_muc: tm.value, tu: tu.value }), tm.value.trim() === d.thu_muc ? 'Đã lưu.' : 'Đã lưu. Tải lại tệp trạm để dùng thư mục mới.')(); } },
        h('label.tich', {}, bat, 'Tải tệp đính kèm thư nhận về máy nhà'), h('label.o', {}, 'Thư mục trên máy nhà', tm), h('label.o', {}, 'Lấy thư từ ngày', tu), h('div', {}, h('button', { type: 'submit' }, 'Lưu'))),
      h('p.mo', {}, 'Tệp vào thư mục con Thu truong, chia theo ngày thư. Không ghi đè tệp có sẵn, không tự mở tệp nào. Máy chủ chỉ giữ tạm tới khi máy nhà lấy xong, nhiều nhất hai ngày.'),
      d.ds.length > 0 && h('details', {}, h('summary', {}, 'Tệp gần đây'), h('ul.ds-viec', {}, d.ds.map((t) => h('li', {}, h('div', {}, h('div', {}, t.ten), h('div.mo', {}, t.trang_thai === 'xong' ? t.noi : t.loi)))))),
      d.loi > 0 && h('div', {}, h('button', { type: 'button', onclick: lam('thu/dinh-kem-lai', () => ({}), 'Sẽ thử lại các tệp lỗi') }, 'Thử lại tệp lỗi'))].filter(Boolean));
  }

  // ---- Phân tích thư bằng Gemini ----

  function veGemini(khung, d, conMo) {
    const lam = (duong, than, chu) => async (e) => {
      const nut = e?.target;
      if (nut) nut.disabled = true;
      try { veGemini(khung, await goi('POST', duong, than), conMo); if (chu) thongBao(chu); } catch (e2) { baoLoi(e2); if (nut) nut.disabled = false; }
    };
    const oKhoa = h('input', { type: 'password', autocomplete: 'off', required: true, maxLength: 300, spellcheck: false, placeholder: d.co_khoa ? 'Dán khoá mới để thay' : 'Dán khoá vào đây' });
    const loi = h('p.loi', { role: 'alert' }, d.loi || '');
    const nutLuu = h('button', { type: 'submit', className: d.co_khoa ? '' : 'chinh' }, 'Lưu khoá');
    const tienDo = h('p', { role: 'status' }, !d.co_khoa ? 'Chưa có khoá.'
      : !d.bat ? 'Đã có khoá. Phân tích thư đang tắt.'
        : 'Đang bật. ' + (d.con ? `Còn ${d.con} thư chờ đọc.` : 'Không còn thư nào chờ đọc.')
          + (d.thang_nay ? ` Tháng này đã đọc ${d.thang_nay} thư.` : '') + (d.usd ? ` Tổng tiền Gemini tháng này khoảng ${d.usd.toLocaleString('vi-VN', { maximumFractionDigits: 3 })} USD.` : ''));
    khung.replaceChildren(...[h('h2', {}, 'Gemini và phân tích thư'), tienDo,
      h('form.hang', { onsubmit: async (e) => {
        e.preventDefault(); loi.textContent = ''; nutLuu.disabled = true; nutLuu.textContent = 'Đang thử khoá…';
        try { const k = await goi('POST', 'gemini/khoa', { khoa: oKhoa.value }); veGemini(khung, k, conMo); thongBao('Đã lưu khoá Gemini'); } catch (e2) { loi.textContent = e2.message; nutLuu.disabled = false; nutLuu.textContent = 'Lưu khoá'; }
      } }, h('label.o', {}, 'Khoá Gemini API', oKhoa), nutLuu), loi,
      h('p.mo', {}, 'Lấy khoá ở ', h('a', { href: 'https://aistudio.google.com/apikey', target: '_blank', rel: 'noopener' }, 'Google AI Studio'), '. Khoá chỉ nằm trên máy chủ, không hiện lại ở đây và không có trong bản sao lưu. Nút Phân tích ở trang Hôm nay cũng dùng khoá này, kể cả khi phân tích thư đang tắt.'),
      d.co_khoa && h('p', {}, 'Khi bật, tiêu đề, tên người gửi, tên tệp đính kèm và nội dung thư nhận từ 7 ngày trước trở đi được gửi sang Google để tóm tắt, phân loại và tìm thời hạn. Không gửi tệp đính kèm, thư đã gửi, thư quảng cáo hay nhật ký.'),
      d.co_khoa && h('p.mo', {}, 'Nên dùng khoá của dự án đã bật thanh toán: khi đó Google không dùng nội dung để cải tiến sản phẩm. Với khoá miễn phí, Google có dùng và người của Google có thể đọc.'),
      d.co_khoa && h('div.hang', {},
        d.bat ? h('button', { onclick: lam('gemini/bat', { bat: false }, 'Đã tắt. Thư không còn gửi sang Google.') }, 'Tắt') : h('button.chinh', { onclick: lam('gemini/bat', { bat: true }, 'Đã bật phân tích thư') }, 'Bật phân tích thư'),
        d.bat && d.con > 0 && h('button.chinh', { onclick: async (e) => {
          e.target.disabled = true;
          try {
            for (let k = d; k.con > 0 && conMo();) {
              tienDo.textContent = `Gemini đang đọc, còn ${k.con} thư…`;
              const sau = await goi('POST', 'gemini/chay');
              if (sau.con >= k.con || !sau.bat) { veGemini(khung, sau, conMo); if (!sau.loi) thongBao('Chưa đọc thêm được thư nào, hãy thử lại sau ít phút'); return; }
              k = sau;
              if (!k.con) { veGemini(khung, k, conMo); thongBao('Đã đọc xong'); return; }
            }
          } catch (e2) { baoLoi(e2); e.target.disabled = false; }
        } }, 'Đọc ngay'),
        h('button.nguy', { onclick: (e) => { if (window.confirm('Xoá khoá Gemini khỏi máy chủ? Phân tích thư sẽ tắt.')) lam('gemini/xoa-khoa', {}, 'Đã xoá khoá')(e); } }, 'Xoá khoá'))].filter(Boolean));
  }

  // ---- Cố vấn ----

  const CO_VAN = {
    ba_sau: ['Ba Sáu', 'Chạy trên máy nhà, nội dung không gửi tới công ty AI nào.'],
    claude: ['Claude', 'Nội dung gửi tới Anthropic, tính vào hạn mức gói Claude.'],
    antigravity: ['Antigravity', 'Nội dung gửi tới Google, tính vào hạn mức Antigravity.'],
  };
  const VAI = { co_van: 'Trả lời câu hỏi', giam_sat: 'Soát việc trễ và dự án im lặng', xep_loai: 'Xếp lại khay Cần xem lại', tong_ket: 'Viết tổng kết' };
  const TEN_VAI = { ...VAI, nhat_ky: 'Viết nhật ký' };
  const TRUONG = { loai: 'loại', tieu_de: 'tiêu đề', ngay: 'ngày ghi', bat_dau: 'bắt đầu', ket_thuc: 'kết thúc', han: 'hạn', ca_ngay: 'cả ngày', trang_thai: 'trạng thái', quan_trong: 'quan trọng', du_an_id: 'dự án số', can_xem_lai: 'cần xem lại' };
  let nhoHoi = null; // giữ câu đang soạn khi sang màn hình khác

  function chuTram(t) {
    if (!t.da_tao) return ['Chưa cài trạm trên máy nhà. ', h('a', { href: '#/cai-dat' }, 'Cài trong Cài đặt')];
    if (t.dang_noi) return ['Máy nhà đang nối. Có sẵn: ' + (t.co_san.map((c) => CO_VAN[c][0]).join(', ') || 'chưa thấy cố vấn nào') + '.'];
    return [t.lan_cuoi ? `Máy nhà không trả lời từ ${gio(t.lan_cuoi)} ${ngayNgan(t.lan_cuoi)}. Câu hỏi sẽ nằm chờ tới khi máy bật.` : 'Trạm chưa nối lần nào. Câu hỏi sẽ nằm chờ.'];
  }

  function manCoVan() {
    const luot = ++doiManHinh;
    nhoHoi ||= { co_van: 'ba_sau', vai: 'co_van', cau_hoi: '', tu: congNgay(homNay(), -6), den: homNay() };
    const y = nhoHoi;
    let bo = new Set(); let them = new Set(); let lanXem = 0; let hen; let tramCuoi = null;
    const tram = h('p.mo', { role: 'status' });
    const xem = h('div');
    const ds = h('div', {}, h('p.dang-tai', {}, 'Đang tải…'));
    const nguoiNhan = h('p.mo');
    const cauHoi = h('textarea', { rows: 3, maxLength: 4000, value: y.cau_hoi });
    const tu = h('input', { type: 'date', value: y.tu, required: true });
    const den = h('input', { type: 'date', value: y.den, required: true });
    const vai = h('select', {}, Object.entries(VAI).map(([v, t]) => h('option', { value: v, selected: v === y.vai }, t)));
    const oNgay = h('div.hang', {}, h('label.o', {}, 'Nhật ký từ ngày', tu), h('label.o', {}, 'Đến ngày', den));
    const chon = h('div.hang', { role: 'radiogroup', 'aria-label': 'Hỏi ai' }, Object.entries(CO_VAN).map(([v, [t]]) => h('label.chon', {}, h('input', { type: 'radio', name: 'co-van', value: v, checked: v === y.co_van }), t)));

    const doi = () => {
      Object.assign(y, { co_van: chon.querySelector(':checked').value, vai: vai.value, cau_hoi: cauHoi.value, tu: tu.value, den: den.value });
      lanXem += 1; bo = new Set(); them = new Set(); xem.replaceChildren(); // đổi yêu cầu thì phải xem lại
      nguoiNhan.textContent = CO_VAN[y.co_van][1] + (tramCuoi && tramCuoi.dang_noi && !tramCuoi.co_san.includes(y.co_van) ? ' Máy nhà chưa thấy cố vấn này.' : '');
      oNgay.hidden = y.vai === 'xep_loai';
    };
    const yeuCau = () => ({ ...y, bo: [...bo], them_rieng_tu: [...them] });
    const xemTruoc = async () => {
      const lan = ++lanXem;
      try {
        const g = await goi('POST', 'co-van/xem-truoc', yeuCau());
        if (lan === lanXem && luot === doiManHinh) veXem(g);
      } catch (e) { baoLoi(e); }
    };
    const tich = (m, tap, thuan) => h('label.tich', {}, h('input', { type: 'checkbox', checked: m.chon, onchange: (e) => {
      if (e.target.checked === thuan) tap.add(m.id); else tap.delete(m.id);
      xemTruoc();
    } }), m.tieu_de);
    const veXem = (g) => {
      const thuong = g.muc.filter((m) => !g.rieng_tu.some((r) => r.id === m.id)).concat(g.bo).sort((a, b) => a.id - b.id);
      const dai = g.so_ky_tu > g.toi_da;
      const nut = h('button.chinh', { type: 'button', disabled: dai, onclick: async () => {
        nut.disabled = true;
        try {
          const d = await goi('POST', 'co-van/gui', { ...yeuCau(), bam: g.bam });
          cauHoi.value = ''; doi(); veDs(d);
          thongBao(d.tram.dang_noi ? 'Đã gửi, đang chờ trả lời' : 'Đã xếp hàng, chờ máy nhà bật');
        } catch (e) { baoLoi(e); if (e.ma === 409) xemTruoc(); else nut.disabled = false; }
      } }, 'Gửi cho ' + CO_VAN[y.co_van][0]);
      const mo = xem.querySelector('details')?.open;
      xem.replaceChildren(h('section.the', {}, h('h2', {}, 'Phần sẽ gửi'),
        h('p', {}, `${g.muc.length} mục, ${g.so_ky_tu.toLocaleString('vi-VN')} ký tự. ${CO_VAN[y.co_van][1]}`),
        dai && h('p.loi', {}, `Dài quá ${g.toi_da.toLocaleString('vi-VN')} ký tự. Rút ngắn khoảng ngày hoặc bỏ bớt mục.`),
        thuong.length > 0 && h('details', { open: mo }, h('summary', {}, 'Chọn bỏ từng mục'), thuong.map((m) => tich(m, bo, false))),
        g.rieng_tu.length > 0 && (y.co_van === 'ba_sau'
          ? h('div', {}, h('p.mo', {}, 'Mục riêng tư, chỉ gửi nếu tích:'), g.rieng_tu.map((m) => tich(m, them, true)))
          : h('p.mo', {}, `${g.rieng_tu.length} mục riêng tư không được gửi.`)),
        h('pre.gui', { tabIndex: 0, ariaLabel: 'Nguyên văn phần sẽ gửi' }, g.van_ban), h('div.hang', {}, nut)));
    };

    const chepTongKet = async (c) => {
      const duong = `tong-ket/${c.tu_ngay === c.den_ngay ? 'ngay' : 'tuan'}/${c.den_ngay}`;
      try {
        const t = await goi('GET', duong);
        await goi('PUT', duong, { noi_dung: (t.noi_dung ? t.noi_dung + '\n\n' : '') + c.tra_loi, phien_ban: t.phien_ban });
        location.hash = `#/${c.tu_ngay === c.den_ngay ? 'ngay' : 'tuan'}/${c.den_ngay}`;
      } catch (e) { baoLoi(e); }
    };
    const chuDoi = (k, v) => {
      if (k === 'loai') v = (loai.find((l) => l.ma === v) || { ten: v }).ten;
      else if (typeof v === 'boolean') v = v ? 'có' : 'không';
      else if (k === 'trang_thai') v = { mo: 'còn mở', xong: 'đã xong', huy: 'đã huỷ' }[v] || v;
      else if (v === null) v = 'bỏ trống';
      else if (/^\d{4}-\d{2}-\d{2}/.test(v)) v = ngayNgan(v) + (v.length > 10 ? ' ' + gio(v) : '');
      return `${TRUONG[k]}: ${v}`;
    };
    const nutGoi = (chu, duong, than, lop = '') => h('button', { className: lop, type: 'button', onclick: async (e) => {
      e.target.disabled = true;
      try { veDs(await goi('POST', duong, than)); } catch (e2) { baoLoi(e2); e.target.disabled = false; }
    } }, chu);
    const veHoi = (c) => {
      const cho = c.trang_thai === 'cho' || c.trang_thai === 'dang';
      const t = c.tieu_hao;
      const so = (n) => n.toLocaleString('vi-VN');
      const hao = [t.vao !== undefined && `${so(t.vao)} token vào`, t.ra !== undefined && `${so(t.ra)} token ra`, t.giay !== undefined && `${so(t.giay)} giây`].filter(Boolean).join(', ');
      return h('li', { 'data-hoi': c.id },
        h('h3', {}, c.cau_hoi || TEN_VAI[c.vai]),
        h('p.mo', {}, `${CO_VAN[c.co_van][0]}, ${gio(c.tao_luc)} ${ngayNgan(c.tao_luc)}. `, { cho: 'Đang chờ máy nhà nhận.', dang: 'Đang trả lời…', xong: hao ? hao + '.' : '', loi: '', huy: 'Đã huỷ.' }[c.trang_thai]),
        c.trang_thai === 'loi' && h('p.loi', {}, c.loi),
        c.tra_loi && h('p.tra-loi', {}, c.tra_loi),
        c.de_xuat.length > 0 && h('ul.de-xuat', {}, c.de_xuat.map((x) => h('li', {},
          h('div', {}, h('strong', {}, x.tieu_de), h('br'), 'Đổi ' + Object.entries(x.thay_doi).map(([k, v]) => chuDoi(k, v)).join('; '), x.ly_do && h('p.mo', {}, x.ly_do)),
          x.trang_thai === 'cho' && !x.da_xoa
            ? h('div.hang', {}, nutGoi('Đồng ý', 'de-xuat/' + x.id, { dong_y: true }, 'chinh'), nutGoi('Bỏ', 'de-xuat/' + x.id, { dong_y: false }))
            : h('span.mo', {}, x.trang_thai === 'dong_y' ? 'Đã đổi' : x.trang_thai === 'bo' ? 'Đã bỏ' : 'Mục đã xoá')))),
        h('div.hang', {}, c.trang_thai === 'xong' && c.vai === 'tong_ket' && h('button', { type: 'button', onclick: () => chepTongKet(c) }, 'Chép vào tổng kết'),
          c.vai === 'nhat_ky' && h('a', { href: '#/so/' + c.den_ngay }, 'Mở trang sổ'),
          cho ? nutGoi('Huỷ', `co-van/${c.id}/huy`) : nutGoi('Xoá câu này', `co-van/${c.id}/xoa`, {}, 'chu'),
          h('details', {}, h('summary', {}, 'Phần đã gửi'), h('pre.gui', { tabIndex: 0 }, c.du_lieu_gui))));
    };
    let daVe = '';
    const veDs = (d) => {
      if (luot !== doiManHinh) return;
      tramCuoi = d.tram;
      tram.replaceChildren(...chuTram(d.tram));
      const moi = JSON.stringify(d.hoi);
      if (moi !== daVe) { // không vẽ lại khi chưa có gì đổi, để không đóng phần đang đọc
        const mo = new Set([...ds.querySelectorAll('details[open]')].map((x) => x.closest('[data-hoi]').dataset.hoi));
        daVe = moi;
        ds.replaceChildren(d.hoi.length ? h('ul.hoi', {}, d.hoi.map(veHoi)) : h('p.trong', {}, 'Chưa hỏi lần nào.'));
        for (const x of ds.querySelectorAll('[data-hoi]')) if (mo.has(x.dataset.hoi)) x.querySelector('details').open = true;
      }
      clearTimeout(hen);
      hen = setTimeout(tai, d.hoi.some((c) => c.trang_thai === 'cho' || c.trang_thai === 'dang') ? 5000 : 30000);
    };
    const tai = async () => {
      if (luot !== doiManHinh) return;
      if (document.hidden) { hen = setTimeout(tai, 5000); return; }
      try { veDs(await goi('GET', 'co-van')); } catch (e) { baoLoi(e); if (e.ma !== 401) hen = setTimeout(tai, 30000); }
    };
    huyManHinh = () => clearTimeout(hen);
    const o = h('form.hoi', { onsubmit: (e) => { e.preventDefault(); xemTruoc(); } }, h('label.o', {}, 'Việc cần nhờ', vai), h('label.o', {}, 'Câu hỏi', cauHoi), oNgay, chon, nguoiNhan,
      h('div', {}, h('button', { type: 'submit' }, 'Xem phần sẽ gửi')));
    o.addEventListener('input', doi);
    khung('co-van', h('h1', {}, 'Cố vấn'), tram, o, xem, h('h2', {}, 'Đã hỏi'), ds);
    doi();
    lamMoi = tai;
    tai();
  }

  function veTram(khung, d) {
    const lam = (duong, chu) => async () => { try { veTram(khung, await goi('POST', duong)); if (chu) thongBao(chu); } catch (e) { baoLoi(e); } };
    khung.replaceChildren(h('h2', {}, 'Trạm cố vấn trên máy nhà'));
    if (d.tep) {
      const url = URL.createObjectURL(new Blob([d.tep], { type: 'text/x-python' }));
      khung.append(h('ol', {},
        h('li', {}, h('a', { href: url, download: 'thu-ky-tram.py' }, 'Tải thu-ky-tram.py'), ' trên máy nhà, để vào một thư mục cố định.'),
        h('li', {}, 'Mở cửa sổ lệnh ở thư mục đó, gõ ', h('code', {}, 'python thu-ky-tram.py --thu'), ' để xem máy thấy những cố vấn nào.'),
        h('li', {}, 'Gõ ', h('code', {}, 'python thu-ky-tram.py --cai'), ' để trạm chạy ẩn và tự mở mỗi khi đăng nhập Windows.')),
      h('p.mo', {}, 'Tệp chứa khoá riêng và chỉ tải được lần này. Đừng gửi cho người khác.'),
      h('div', {}, h('button', { onclick: () => goi('GET', 'co-van/tram').then((x) => { URL.revokeObjectURL(url); veTram(khung, x); }, baoLoi) }, 'Đã làm xong')));
      return;
    }
    khung.append(h('p', {}, d.da_tao ? chuTram(d) : 'Chưa cài. Trạm nhận câu hỏi từ trang rồi gọi Claude, Antigravity hoặc Ba Sáu trên máy nhà. Không cần mở cổng mạng.'),
      h('div.hang', {}, h('button', { className: d.da_tao ? '' : 'chinh', onclick: lam('co-van/tao-tram') }, d.da_tao ? 'Tạo lại trạm' : 'Tạo trạm'),
        d.da_tao && h('button.nguy', { onclick: lam('co-van/ngat-tram', 'Đã ngắt. Trạm trên máy nhà sẽ tự dừng.') }, 'Ngắt')));
  }

  // ---- Điều hướng ----

  function dieuHuong() {
    const [, trang, thamSo] = location.hash.split('/');
    if (huyManHinh) { huyManHinh(); huyManHinh = null; }
    for (const d of document.querySelectorAll('dialog')) d.close();
    if (trang === 'lich') manLich();
    else if (trang === 'du-an') manDuAn(/^\d+$/.test(thamSo || '') ? thamSo : null);
    else if (trang === 'tuan') manTuan(/^\d{4}-\d{2}-\d{2}$/.test(thamSo || '') ? thamSo : homNay());
    else if (trang === 'so') manSo(/^\d{4}-\d{2}-\d{2}$/.test(thamSo || '') ? thamSo : homNay());
    else if (trang === 'bao-cao') manBaoCao();
    else if (trang === 'danh-gia') manDanhGia(/^\d+$/.test(thamSo || '') ? thamSo : null);
    else if (trang === 'co-van') manCoVan();
    else if (trang === 'tim') manTim();
    else if (trang === 'cai-dat') manCaiDat();
    else manNgay(/^\d{4}-\d{2}-\d{2}$/.test(thamSo || '') ? thamSo : homNay());
    scrollTo(0, 0);
  }

  let daVao = false;
  async function batDau() {
    const lk = location.hash.match(/^#\/dat-mat-khau\/([0-9a-f]{64})$/);
    if (lk) { manDangNhap(lk[1]); return; }
    if (!(await goi('GET', 'toi')).da_dang_nhap) { manDangNhap(); return; }
    loai = await goi('GET', 'loai');
    daVao = true;
    dieuHuong();
  }
  addEventListener('hashchange', () => {
    if (/^#\/dat-mat-khau\//.test(location.hash) || !document.getElementById('chinh')) batDau().catch(loiMo); else dieuHuong();
  });
  // Mở lại trang sau một lúc, hoặc qua ngày mới, thì tải lại cho đúng.
  let lucRoi = 0; let ngayRoi = '';
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) { lucRoi = Date.now(); ngayRoi = homNay(); return; }
    if (!daVao || !lamMoi || document.querySelector('dialog')) return;
    if (ngayRoi && ngayRoi !== homNay() && /^(#\/ngay)?$/.test(location.hash)) dieuHuong();
    else if (Date.now() - lucRoi > 30000) taiLai();
  });
  const loiMo = (e) => app.replaceChildren(h('p.dang-tai', {}, e.message + ' ', h('button', { onclick: () => location.reload() }, 'Thử lại')));
  batDau().catch(loiMo);
})();
