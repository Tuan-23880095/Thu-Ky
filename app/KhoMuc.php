<?php
declare(strict_types=1);

namespace ThuKy;

use DateTimeImmutable;

/** Đọc và ghi các mục nhật ký. */
final class KhoMuc
{
    private const CHON = 'SELECT m.*, g.ngay, g.luc, g.noi_dung, l.dang, l.ten AS loai_ten, d.tieu_de AS du_an_ten, d.rieng_tu AS du_an_rieng_tu,
            (SELECT MIN(nm.nguon) FROM nguon_muc nm WHERE nm.muc_id = m.id) AS nguon, (SELECT MIN(nm.ma) FROM nguon_muc nm WHERE nm.muc_id = m.id) AS nguon_ma,
            (SELECT GROUP_CONCAT(n.ten ORDER BY n.ten SEPARATOR "\n") FROM muc_nhan mn JOIN nhan n ON n.id = mn.nhan_id WHERE mn.muc_id = m.id) AS nhan
        FROM muc m JOIN ghi_chep g ON g.id = m.ghi_chep_id JOIN loai l ON l.ma = m.loai
        LEFT JOIN muc d ON d.id = m.du_an_id AND d.xoa_luc IS NULL';
    /** Mục có mặt trong khoảng ngày, theo dạng của loại. Tham số: đến, từ, từ, đến, từ, đến. */
    private const TRONG_KHOANG = '((l.dang IN ("moc","khoang") AND m.bat_dau < ? AND COALESCE(m.ket_thuc, m.bat_dau) >= ?)
        OR (l.dang = "han" AND m.han >= ? AND m.han < ?)
        OR (l.dang = "ghi_chu" AND g.ngay >= ? AND g.ngay < ?))';

    // ---- Ghi mới ----

    public static function doan(string $cau, ?string $ngay): array
    {
        return self::kemDuAn((new DocCau())->doc($cau, new DateTimeImmutable(), $ngay));
    }

    private static function kemDuAn(array $d): array
    {
        $d['du_an_id'] = null;
        if ($d['du_an'] !== null) {
            $da = self::timDuAn($d['du_an']);
            if ($da === null) {
                $d['can_xem_lai'] = true;
                $d['ly_do'] = trim($d['ly_do'] . '. Chưa có dự án nào khớp với @' . $d['du_an'], '. ');
            } else {
                $d['du_an_id'] = (int) $da['id'];
                $d['du_an'] = $da['tieu_de'];
            }
        }
        return $d;
    }

    private static function timDuAn(string $goi): ?array
    {
        $gon = fn (string $s): string => preg_replace('/[^a-z0-9]+/', '', mb_strtolower(DocCau::boDau($s)));
        $can = $gon($goi);
        if ($can === '') {
            return null;
        }
        $chua = [];
        foreach (CSDL::tatCa('SELECT m.id, m.tieu_de FROM muc m JOIN loai l ON l.ma = m.loai
            WHERE l.dang = "khoang" AND m.xoa_luc IS NULL ORDER BY m.trang_thai = "mo" DESC, m.id DESC') as $d) {
            $ten = $gon($d['tieu_de']);
            if ($ten === $can) {
                return $d;
            }
            if (str_contains($ten, $can)) {
                $chua[] = $d;
            }
        }
        // Khớp một phần thì chỉ nhận khi có đúng một dự án.
        return count($chua) === 1 ? $chua[0] : null;
    }

    /**
     * @param array $sua phần người dùng đã chỉnh trên dòng xem trước
     * @param ?string $khoaGui mã do trình duyệt tạo; gửi lại cùng mã sẽ không tạo bản thứ hai
     */
    public static function ghi(string $cau, ?string $ngay, array $sua, ?string $khoaGui): array
    {
        $cau = trim(DocCau::chuanUnicode($cau));
        if ($cau === '') {
            throw new LoiYeuCau('Chưa có nội dung để ghi.', 422);
        }
        if (mb_strlen($cau) > 10000) {
            throw new LoiYeuCau('Nội dung dài quá 10.000 ký tự.', 422);
        }
        if ($khoaGui !== null && !preg_match('/^[0-9a-f-]{36}$/', $khoaGui)) {
            $khoaGui = null;
        }
        $daCo = fn (): ?array => $khoaGui === null ? null
            : CSDL::mot('SELECT m.id FROM muc m JOIN ghi_chep g ON g.id = m.ghi_chep_id WHERE g.khoa_gui = ?', [$khoaGui]);
        if ($co = $daCo()) {
            return self::mot((int) $co['id'], true);
        }
        $d = self::doan($cau, $ngay);
        try {
            $id = CSDL::giaoDich(function () use ($cau, $d, $sua, $khoaGui): int {
                CSDL::chay('INSERT INTO ghi_chep (ngay, luc, noi_dung, khoa_gui) VALUES (?, NOW(), ?, ?)', [$d['ngay'], $cau, $khoaGui]);
                $ghiId = (int) CSDL::ketNoi()->lastInsertId();
                CSDL::chay('INSERT INTO muc (ghi_chep_id, loai, tieu_de, bat_dau, ket_thuc, han, ca_ngay, quan_trong, du_an_id, can_xem_lai, ly_do)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?)', [$ghiId, $d['loai'], $d['tieu_de'], $d['bat_dau'], $d['ket_thuc'], $d['han'],
                    $d['ca_ngay'], $d['quan_trong'], $d['du_an_id'], $d['can_xem_lai'], mb_substr($d['ly_do'], 0, 200)]);
                $id = (int) CSDL::ketNoi()->lastInsertId();
                self::ganNhan($id, $d['nhan']);
                if ($sua !== []) {
                    self::sua($id, $sua, null, 'nguoi_dung', false);
                }
                return $id;
            });
        } catch (\PDOException $e) {
            // Hai yêu cầu cùng khoá đến một lúc: yêu cầu sau trả về mục của yêu cầu trước.
            if ($e->getCode() === '23000' && ($co = $daCo())) {
                return self::mot((int) $co['id'], true);
            }
            throw $e;
        }
        return self::mot($id);
    }

    // ---- Đọc ----

    /** Thêm một mục điền sẵn từ nơi khác. Ngày ghi là ngày của chính mục đó. */
    public static function themSan(array $m, string $ghiChu): int
    {
        $ngay = substr((string) ($m['han'] ?? $m['bat_dau']), 0, 10);
        $cuoi = $m['han'] ?? $m['ket_thuc'] ?? $m['bat_dau'];
        CSDL::chay('INSERT INTO ghi_chep (ngay, luc, noi_dung) VALUES (?, NOW(), ?)', [$ngay, $m['tieu_de'] . ($ghiChu === '' ? '' : "\n" . $ghiChu)]);
        CSDL::chay('INSERT INTO muc (ghi_chep_id, loai, tieu_de, bat_dau, ket_thuc, han, ca_ngay, trang_thai, du_an_id, xong_luc) VALUES (LAST_INSERT_ID(),?,?,?,?,?,?,?,?,?)',
            [$m['loai'], $m['tieu_de'], $m['bat_dau'], $m['ket_thuc'], $m['han'], $m['ca_ngay'], $m['trang_thai'], $m['du_an_id'],
                $m['trang_thai'] === 'xong' ? min($cuoi, date('Y-m-d H:i:s')) : null]);
        return (int) CSDL::ketNoi()->lastInsertId();
    }

    public static function mot(int $id, bool $caDaXoa = false): array
    {
        $m = CSDL::mot(self::CHON . ' WHERE m.id = ?' . ($caDaXoa ? '' : ' AND m.xoa_luc IS NULL'), [$id]);
        if ($m === null) {
            throw new LoiYeuCau('Không tìm thấy mục này. Có thể nó đã bị xoá.', 404);
        }
        return self::goi($m);
    }

    public static function ngay(string $ngay): array
    {
        $sau = (new DateTimeImmutable($ngay))->modify('+1 day')->format('Y-m-d');
        $con = ' AND m.xoa_luc IS NULL';
        $goi = fn (array $ds): array => array_map(self::goi(...), $ds);
        return [
            'ngay' => $ngay,
            'hom_nay' => date('Y-m-d'),
            'trong_ngay' => $goi(CSDL::tatCa(self::CHON . ' WHERE ' . self::TRONG_KHOANG . $con . '
                ORDER BY l.dang = "khoang" DESC, l.dang <> "ghi_chu" AND m.ca_ngay = 1 DESC, COALESCE(m.bat_dau, m.han, g.luc), m.id',
                [$sau, $ngay, $ngay, $sau, $ngay, $sau])),
            // Đã ghi trong ngày này nhưng việc diễn ra vào ngày khác.
            'ghi_cho_ngay_khac' => $goi(CSDL::tatCa(self::CHON . ' WHERE g.ngay = ? AND NOT ' . self::TRONG_KHOANG . $con . ' ORDER BY g.luc, m.id',
                [$ngay, $sau, $ngay, $ngay, $sau, $ngay, $sau])),
            'han_toi' => self::hanToi(),
            'can_xem_lai' => $goi(CSDL::tatCa(self::CHON . ' WHERE m.can_xem_lai = 1' . $con . ' ORDER BY m.id DESC LIMIT 100')),
            'thu' => Thu::ngay($ngay),
        ];
    }

    /** Việc và lịch được đánh dấu xong trong ngày, dù hạn là ngày nào. */
    public static function xongTrong(string $ngay): array
    {
        return array_map(self::goi(...), CSDL::tatCa(self::CHON . ' WHERE l.dang <> "ghi_chu" AND m.trang_thai = "xong" AND m.xong_luc >= ? AND m.xong_luc < ? + INTERVAL 1 DAY AND m.xoa_luc IS NULL ORDER BY m.xong_luc, m.id LIMIT 200', [$ngay, $ngay]));
    }

    /** Mọi mục kèm mã nguồn. Với $chiHopViec thì chỉ mục nối với Hộp việc, kể cả mục đã xoá. */
    public static function deBaoCao(bool $chiHopViec = false): array
    {
        return array_map(self::goi(...), CSDL::tatCa(self::CHON
            . ($chiHopViec ? ' WHERE EXISTS (SELECT 1 FROM nguon_muc n WHERE n.muc_id = m.id AND n.nguon IN ("hop_viec", "hop_viec_da"))' : ' WHERE m.xoa_luc IS NULL') . ' ORDER BY m.id'));
    }

    /** Thời hạn còn mở đã trễ hoặc tới trong 14 ngày. */
    public static function hanToi(): array
    {
        return array_map(self::goi(...), CSDL::tatCa(self::CHON . ' WHERE l.dang = "han" AND m.trang_thai = "mo" AND m.han < CURDATE() + INTERVAL 15 DAY AND m.xoa_luc IS NULL ORDER BY m.han, m.id LIMIT 100'));
    }

    public static function lich(string $tu, string $den): array
    {
        return array_map(self::goi(...), CSDL::tatCa(self::CHON . ' WHERE l.dang <> "ghi_chu" AND ' . self::TRONG_KHOANG
            . ' AND m.xoa_luc IS NULL ORDER BY COALESCE(m.bat_dau, m.han), m.id LIMIT 3000', [$den, $tu, $tu, $den, $tu, $den]));
    }

    /** Mục có thể gửi cho cố vấn. Kèm cả mục riêng tư để nơi gọi tự lọc theo từng cố vấn. */
    public static function choCoVan(string $vai, string $tu, string $den): array
    {
        $sau = date('Y-m-d', strtotime($den . ' +1 day'));
        if ($vai === 'xep_loai') {
            [$dk, $ts] = ['m.can_xem_lai = 1', []];
        } else {
            [$dk, $ts] = ['(g.ngay >= ? AND g.ngay < ? OR ' . self::TRONG_KHOANG, [$tu, $sau, $sau, $tu, $tu, $sau, $tu, $sau]];
            if ($vai === 'giam_sat') {
                // Soát tiến độ cần thấy cả hạn đã trễ và hạn trong 14 ngày tới.
                $dk .= ' OR (l.dang = "han" AND m.trang_thai = "mo" AND m.han < ?)';
                $ts[] = date('Y-m-d', strtotime('+15 days'));
            }
            $dk .= ')';
        }
        return array_map(self::goi(...), CSDL::tatCa(self::CHON . " WHERE $dk AND m.xoa_luc IS NULL ORDER BY g.ngay, g.luc, m.id LIMIT 500", $ts));
    }

    public static function tim(array $loc): array
    {
        $dk = ['m.xoa_luc IS NULL'];
        $ts = [];
        $thuoc = null;
        $chu = trim(DocCau::chuanUnicode((string) ($loc['chu'] ?? '')));
        // Mỗi từ phải có mặt; không phân biệt hoa thường và dấu.
        foreach (array_slice(preg_split('/\s+/u', $chu, -1, PREG_SPLIT_NO_EMPTY), 0, 8) as $tu) {
            if (in_array(mb_strtolower($tu), ['#trường', '#truong'], true)) {
                $thuoc = 'truong'; // Nhãn này tính lúc đọc, không nằm trong bảng nhãn.
                continue;
            }
            if (str_starts_with($tu, '#') && mb_strlen($tu) > 1) {
                $dk[] = 'EXISTS (SELECT 1 FROM muc_nhan mn JOIN nhan n ON n.id = mn.nhan_id WHERE mn.muc_id = m.id AND n.ten = ?)';
                $ts[] = mb_strtolower(mb_substr($tu, 1));
                continue;
            }
            $mau = '%' . addcslashes($tu, '%_\\') . '%';
            $dk[] = '(m.tieu_de LIKE ? OR g.noi_dung LIKE ?)';
            array_push($ts, $mau, $mau);
        }
        if (($loc['loai'] ?? '') !== '') {
            $dk[] = 'm.loai = ?';
            $ts[] = (string) $loc['loai'];
        }
        $ngayMuc = 'COALESCE(DATE(m.bat_dau), DATE(m.han), g.ngay)';
        if (($loc['tu'] ?? '') !== '') {
            $dk[] = "COALESCE(DATE(m.ket_thuc), $ngayMuc) >= ?";
            $ts[] = self::kiemNgay($loc['tu']);
        }
        if (($loc['den'] ?? '') !== '') {
            $dk[] = "$ngayMuc <= ?";
            $ts[] = self::kiemNgay($loc['den']);
        }
        $ds = CSDL::tatCa(self::CHON . ' WHERE ' . implode(' AND ', $dk) . " ORDER BY $ngayMuc DESC, m.id DESC" . ($thuoc === null ? ' LIMIT 201' : ''), $ts);
        if ($thuoc !== null) {
            $ds = array_values(array_filter(array_map(self::goi(...), $ds), fn (array $m): bool => $m['thuoc'] === $thuoc));
            return ['muc' => array_slice($ds, 0, 200), 'con_nua' => count($ds) > 200];
        }
        return ['muc' => array_map(self::goi(...), array_slice($ds, 0, 200)), 'con_nua' => count($ds) > 200];
    }

    /** Mọi dự án, kèm số mục đã gắn và ngày ghi gần nhất. */
    public static function duAn(): array
    {
        $dem = [];
        foreach (CSDL::tatCa('SELECT m.du_an_id, COUNT(*) AS so, SUM(l.dang <> "ghi_chu" AND m.trang_thai = "mo") AS con_mo, MAX(IF(EXISTS (SELECT 1 FROM nguon_muc n WHERE n.muc_id = m.id), NULL, g.ngay)) AS cuoi
            FROM muc m JOIN ghi_chep g ON g.id = m.ghi_chep_id JOIN loai l ON l.ma = m.loai
            WHERE m.du_an_id IS NOT NULL AND m.xoa_luc IS NULL GROUP BY m.du_an_id') as $d) {
            $dem[$d['du_an_id']] = $d;
        }
        return array_map(function (array $m) use ($dem): array {
            $d = $dem[$m['id']] ?? null;
            return self::goi($m) + ['so_muc' => (int) ($d['so'] ?? 0), 'con_mo' => (int) ($d['con_mo'] ?? 0), 'lan_cuoi' => $d['cuoi'] ?? null];
        }, CSDL::tatCa(self::CHON . ' WHERE l.dang = "khoang" AND m.xoa_luc IS NULL
            ORDER BY m.trang_thai = "mo" DESC, m.ket_thuc, m.id'));
    }

    public static function motDuAn(int $id): array
    {
        $da = self::mot($id);
        if ($da['dang'] !== 'khoang') {
            throw new LoiYeuCau('Mục này không phải dự án.', 404);
        }
        return ['du_an' => $da, 'muc' => array_map(self::goi(...), CSDL::tatCa(self::CHON . ' WHERE m.du_an_id = ? AND m.xoa_luc IS NULL
            ORDER BY COALESCE(m.han, m.bat_dau, g.luc) DESC, m.id DESC LIMIT 500', [$id]))];
    }

    public static function thungRac(): array
    {
        return array_map(self::goi(...), CSDL::tatCa(self::CHON . ' WHERE m.xoa_luc IS NOT NULL ORDER BY m.xoa_luc DESC LIMIT 200'));
    }

    // ---- Sửa ----

    /** @param ?int $phienBan phiên bản người dùng đang thấy; lệch thì từ chối để hai máy không ghi đè nhau */
    public static function sua(int $id, array $sua, ?int $phienBan, string $nguon = 'nguoi_dung', bool $luuLichSu = true): array
    {
        return CSDL::giaoDich(function () use ($id, $sua, $phienBan, $nguon, $luuLichSu): array {
            CSDL::mot('SELECT id FROM muc WHERE id = ? FOR UPDATE', [$id]);
            $cu = self::mot($id);
            if ($phienBan !== null && $phienBan !== $cu['phien_ban']) {
                throw new LoiYeuCau('Mục này vừa được sửa ở nơi khác. Trang đã tải lại bản mới.', 409, ['muc' => $cu]);
            }
            $moi = self::apDung($cu, $sua);
            self::luu($id, $moi);
            $sau = self::mot($id);
            if ($luuLichSu) {
                CSDL::chay('INSERT INTO muc_lich_su (muc_id, truoc, sau, nguon, luc) VALUES (?,?,?,?,NOW())',
                    [$id, self::json(self::phanLuu($cu)), self::json(self::phanLuu($sau)), $nguon]);
            }
            return $sau;
        });
    }

    private const COT_SUA = ['ngay', 'loai', 'tieu_de', 'bat_dau', 'ket_thuc', 'han', 'ca_ngay', 'trang_thai', 'quan_trong',
        'du_an_id', 'rieng_tu', 'can_xem_lai', 'ly_do', 'xong_luc', 'nhan'];

    private static function phanLuu(array $m): array
    {
        return array_intersect_key($m, array_flip(self::COT_SUA));
    }

    private static function apDung(array $m, array $sua): array
    {
        $la = array_diff(array_keys($sua), self::COT_SUA, ['phien_ban']);
        if ($la !== []) {
            throw new LoiYeuCau('Không sửa được trường: ' . implode(', ', $la), 422);
        }
        foreach (['ca_ngay', 'quan_trong', 'rieng_tu', 'can_xem_lai'] as $c) {
            if (array_key_exists($c, $sua)) {
                $m[$c] = (bool) $sua[$c];
            }
        }
        if (array_key_exists('tieu_de', $sua)) {
            $td = trim(preg_replace('/\s+/u', ' ', DocCau::chuanUnicode((string) $sua['tieu_de'])));
            if ($td === '') {
                throw new LoiYeuCau('Tiêu đề không được để trống.', 422);
            }
            $m['tieu_de'] = mb_substr($td, 0, 300);
        }
        if (array_key_exists('ngay', $sua)) {
            $m['ngay'] = self::kiemNgay($sua['ngay']);
        }
        foreach (['bat_dau', 'ket_thuc', 'han'] as $c) {
            if (array_key_exists($c, $sua)) {
                $m[$c] = self::kiemNgayGio($sua[$c]);
            }
        }
        if (array_key_exists('trang_thai', $sua)) {
            if (!in_array($sua['trang_thai'], ['mo', 'xong', 'huy'], true)) {
                throw new LoiYeuCau('Trạng thái không hợp lệ.', 422);
            }
            $m['xong_luc'] = $sua['trang_thai'] !== 'xong' ? null : ($m['xong_luc'] ?? date('Y-m-d H:i:s'));
            $m['trang_thai'] = $sua['trang_thai'];
        }
        if (array_key_exists('loai', $sua)) {
            $l = CSDL::mot('SELECT ma, dang FROM loai WHERE ma = ?', [(string) $sua['loai']]);
            if ($l === null) {
                throw new LoiYeuCau('Loại này không tồn tại.', 422);
            }
            $m['loai'] = $l['ma'];
            $m['dang'] = $l['dang'];
        }
        if (array_key_exists('du_an_id', $sua)) {
            $da = $sua['du_an_id'] === null || $sua['du_an_id'] === '' ? null : (int) $sua['du_an_id'];
            if ($da !== null && CSDL::mot('SELECT 1 FROM muc m JOIN loai l ON l.ma = m.loai WHERE m.id = ? AND m.xoa_luc IS NULL AND l.dang = "khoang"', [$da]) === null) {
                throw new LoiYeuCau('Dự án này không tồn tại.', 422);
            }
            $m['du_an_id'] = $da;
        }
        if ($m['dang'] === 'khoang') {
            $m['du_an_id'] = null; // Dự án không lồng trong dự án khác.
        }
        if (array_key_exists('nhan', $sua)) {
            $m['nhan'] = array_values(array_unique(array_filter(array_map(
                fn ($n): string => mb_substr(mb_strtolower(ltrim(trim(DocCau::chuanUnicode((string) $n)), '#')), 0, 60),
                (array) $sua['nhan']
            ), fn (string $n): bool => $n !== '')));
        }
        // Người dùng đã tự chỉnh nội dung thì không cần nhắc xem lại nữa.
        if (!array_key_exists('can_xem_lai', $sua) && array_intersect(array_keys($sua), ['loai', 'bat_dau', 'ket_thuc', 'han', 'ngay', 'tieu_de']) !== []) {
            $m['can_xem_lai'] = false;
        }
        if (!$m['can_xem_lai']) {
            $m['ly_do'] = '';
        }
        return self::khopDang($m);
    }

    /** Mỗi dạng chỉ giữ đúng các cột ngày của nó; đổi loại thì ngày cũ được chuyển sang. */
    private static function khopDang(array $m): array
    {
        $moc = $m['bat_dau'] ?? $m['han'] ?? ($m['ngay'] . ' 00:00:00');
        switch ($m['dang']) {
            case 'han':
                $m['han'] ??= $m['ket_thuc'] ?? $moc;
                $m['bat_dau'] = $m['ket_thuc'] = null;
                break;
            case 'khoang':
                $m['bat_dau'] ??= $moc;
                $m['ket_thuc'] ??= $m['bat_dau'];
                $m['han'] = null;
                $m['ca_ngay'] = true;
                break;
            case 'moc':
                $m['bat_dau'] ??= $moc;
                $m['han'] = null;
                break;
            default:
                $m['han'] = null;
                if ($m['bat_dau'] !== null && !$m['ca_ngay']) {
                    $m['ngay'] = substr($m['bat_dau'], 0, 10);
                } else {
                    $m['bat_dau'] = $m['ket_thuc'] = null;
                    $m['ca_ngay'] = true;
                }
        }
        if ($m['ca_ngay']) {
            foreach (['bat_dau', 'ket_thuc', 'han'] as $c) {
                $m[$c] = $m[$c] === null ? null : substr($m[$c], 0, 10) . ' 00:00:00';
            }
        }
        if ($m['ket_thuc'] !== null && $m['ket_thuc'] < $m['bat_dau']) {
            throw new LoiYeuCau('Ngày giờ kết thúc phải sau ngày giờ bắt đầu.', 422);
        }
        return $m;
    }

    private static function luu(int $id, array $m): void
    {
        CSDL::chay('UPDATE ghi_chep g JOIN muc m ON m.ghi_chep_id = g.id SET g.ngay = ? WHERE m.id = ?', [$m['ngay'], $id]);
        CSDL::chay('UPDATE muc SET loai=?, tieu_de=?, bat_dau=?, ket_thuc=?, han=?, ca_ngay=?, trang_thai=?, quan_trong=?, du_an_id=?,
            rieng_tu=?, can_xem_lai=?, ly_do=?, xong_luc=?, phien_ban = phien_ban + 1 WHERE id = ?',
            [$m['loai'], $m['tieu_de'], $m['bat_dau'], $m['ket_thuc'], $m['han'], $m['ca_ngay'], $m['trang_thai'], $m['quan_trong'],
                $m['du_an_id'], $m['rieng_tu'], $m['can_xem_lai'], $m['ly_do'], $m['xong_luc'], $id]);
        self::ganNhan($id, $m['nhan']);
    }

    private static function ganNhan(int $id, array $nhan): void
    {
        CSDL::chay('DELETE FROM muc_nhan WHERE muc_id = ?', [$id]);
        foreach ($nhan as $ten) {
            $ten = mb_substr($ten, 0, 60);
            CSDL::chay('INSERT IGNORE INTO nhan (ten) VALUES (?)', [$ten]);
            CSDL::chay('INSERT IGNORE INTO muc_nhan (muc_id, nhan_id) SELECT ?, id FROM nhan WHERE ten = ?', [$id, $ten]);
        }
    }

    /** Đưa mục về bản trước lần sửa gần nhất. */
    public static function hoanTac(int $id): array
    {
        return CSDL::giaoDich(function () use ($id): array {
            CSDL::mot('SELECT id FROM muc WHERE id = ? FOR UPDATE', [$id]);
            $ls = CSDL::mot('SELECT id, truoc FROM muc_lich_su WHERE muc_id = ? ORDER BY id DESC LIMIT 1', [$id]);
            if ($ls === null) {
                throw new LoiYeuCau('Không còn lần sửa nào để hoàn tác.', 409);
            }
            $truoc = json_decode($ls['truoc'], true, 512, JSON_THROW_ON_ERROR);
            // Loại hoặc dự án cũ có thể đã bị xoá từ đó đến nay.
            $m = $truoc + self::mot($id);
            if ($m['du_an_id'] !== null && CSDL::mot('SELECT 1 FROM muc WHERE id = ?', [$m['du_an_id']]) === null) {
                $m['du_an_id'] = null;
            }
            self::luu($id, $m);
            CSDL::chay('DELETE FROM muc_lich_su WHERE id = ?', [$ls['id']]);
            return self::mot($id);
        });
    }

    public static function xoa(int $id, ?int $phienBan): void
    {
        $lenh = CSDL::chay('UPDATE muc SET xoa_luc = NOW(), phien_ban = phien_ban + 1 WHERE id = ? AND xoa_luc IS NULL' . ($phienBan !== null ? ' AND phien_ban = ?' : ''),
            $phienBan !== null ? [$id, $phienBan] : [$id]);
        if ($lenh->rowCount() === 0) {
            throw new LoiYeuCau('Mục này vừa được sửa ở nơi khác. Trang đã tải lại bản mới.', 409, ['muc' => self::mot($id)]);
        }
    }

    public static function khoiPhuc(int $id): array
    {
        CSDL::chay('UPDATE muc SET xoa_luc = NULL, phien_ban = phien_ban + 1 WHERE id = ?', [$id]);
        return self::mot($id);
    }

    /** Xoá hẳn những mục đã nằm trong thùng rác quá 30 ngày, kèm câu gốc. */
    public static function donThungRac(): int
    {
        return CSDL::chay('DELETE g FROM ghi_chep g JOIN muc m ON m.ghi_chep_id = g.id WHERE m.xoa_luc < NOW() - INTERVAL 30 DAY')->rowCount();
    }

    // ---- Loại ----

    public static function cacLoai(): array
    {
        return array_map(fn (array $l): array => ['thu_tu' => (int) $l['thu_tu'], 'an' => (bool) $l['an'], 'so_muc' => (int) $l['so_muc']] + $l,
            CSDL::tatCa('SELECT l.*, (SELECT COUNT(*) FROM muc m WHERE m.loai = l.ma) AS so_muc FROM loai l ORDER BY l.thu_tu, l.ten'));
    }

    public static function themLoai(array $d): void
    {
        [$ten, $mau] = [self::kiemTenLoai($d['ten'] ?? ''), self::kiemMau($d['mau'] ?? '')];
        if (!in_array($d['dang'] ?? '', ['moc', 'han', 'khoang', 'ghi_chu'], true)) {
            throw new LoiYeuCau('Chọn cách hiện trên lịch cho loại này.', 422);
        }
        $goc = trim(preg_replace('/[^a-z0-9]+/', '_', mb_strtolower(DocCau::boDau($ten))), '_');
        $goc = substr($goc === '' ? 'loai' : $goc, 0, 24);
        for ($ma = $goc, $i = 2; CSDL::mot('SELECT 1 FROM loai WHERE ma = ?', [$ma]) !== null; $i++) {
            $ma = $goc . '_' . $i;
        }
        CSDL::chay('INSERT INTO loai (ma, ten, dang, mau, thu_tu) SELECT ?, ?, ?, ?, COALESCE(MAX(thu_tu), 0) + 10 FROM loai', [$ma, $ten, $d['dang'], $mau]);
    }

    /** Không cho đổi dạng: các mục cũ đã lưu ngày theo dạng đó. */
    public static function suaLoai(string $ma, array $d): void
    {
        $l = CSDL::mot('SELECT * FROM loai WHERE ma = ?', [$ma]) ?? throw new LoiYeuCau('Loại này không tồn tại.', 404);
        CSDL::chay('UPDATE loai SET ten = ?, mau = ?, an = ? WHERE ma = ?', [
            isset($d['ten']) ? self::kiemTenLoai($d['ten']) : $l['ten'],
            isset($d['mau']) ? self::kiemMau($d['mau']) : $l['mau'],
            isset($d['an']) ? (bool) $d['an'] : $l['an'], $ma]);
    }

    private static function kiemTenLoai(mixed $ten): string
    {
        $ten = trim(DocCau::chuanUnicode((string) $ten));
        if ($ten === '' || mb_strlen($ten) > 60) {
            throw new LoiYeuCau('Tên loại cần từ 1 đến 60 ký tự.', 422);
        }
        return $ten;
    }

    private static function kiemMau(mixed $mau): string
    {
        if (!is_string($mau) || !preg_match('/^#[0-9a-fA-F]{6}$/', $mau)) {
            throw new LoiYeuCau('Màu không hợp lệ.', 422);
        }
        return $mau;
    }

    // ---- Kiểm và đóng gói ----

    public static function kiemNgay(mixed $s): string
    {
        $d = is_string($s) ? DateTimeImmutable::createFromFormat('!Y-m-d', $s) : false;
        if ($d === false || $d->format('Y-m-d') !== $s || $s < '1970-01-01') {
            throw new LoiYeuCau('Ngày không hợp lệ.', 422);
        }
        return $s;
    }

    private static function kiemNgayGio(mixed $s): ?string
    {
        if ($s === null || $s === '') {
            return null;
        }
        if (!is_string($s) || !preg_match('/^(\d{4}-\d{2}-\d{2})(?:[ T]([01]\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?)?$/', $s, $m)) {
            throw new LoiYeuCau('Ngày giờ không hợp lệ.', 422);
        }
        return self::kiemNgay($m[1]) . ' ' . ($m[2] ?? '00') . ':' . ($m[3] ?? '00') . ':00';
    }

    public static function goi(array $m): array
    {
        foreach (['id', 'ghi_chep_id', 'phien_ban'] as $c) {
            $m[$c] = (int) $m[$c];
        }
        $m['du_an_id'] = $m['du_an_id'] === null ? null : (int) $m['du_an_id'];
        foreach (['ca_ngay', 'quan_trong', 'rieng_tu', 'can_xem_lai'] as $c) {
            $m[$c] = (bool) $m[$c];
        }
        $m['du_an_rieng_tu'] = (bool) $m['du_an_rieng_tu'];
        $m['nhan'] = $m['nhan'] === null ? [] : explode("\n", $m['nhan']);
        // Bản chép của việc trong Hộp việc dùng chung khoá với việc gốc, để chọn nhãn ở đâu cũng như nhau.
        $m['khoa'] = str_starts_with((string) $m['nguon_ma'], 'viec:') ? $m['nguon_ma'] : 'muc:' . $m['id'];
        ['thuoc' => $m['thuoc'], 'tay' => $m['thuoc_tay']] = Truong::xet($m['khoa'], $m['tieu_de'], $m['du_an_ten'], $m['nhan'], $m['nguon'] === 'thu');
        return $m;
    }

    private static function json(array $d): string
    {
        return json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
