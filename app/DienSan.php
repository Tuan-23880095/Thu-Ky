<?php
declare(strict_types=1);

namespace ThuKy;

use DateTimeImmutable;

/**
 * Điền sẵn mục từ nơi khác (Hộp việc, OPPM, Google Calendar, thư) rồi để người dùng tự sửa.
 * Điền lại nhiều lần không sinh bản trùng. Phần nào người dùng đã sửa thì giữ nguyên; mục đã xoá không quay lại.
 */
final class DienSan
{
    /** Các trường đi cùng nhau: sửa một trường trong nhóm thì cả nhóm thuộc về người dùng. */
    private const NHOM = [['tieu_de'], ['loai', 'bat_dau', 'ket_thuc', 'han', 'ca_ngay'], ['trang_thai'], ['du_an_id']];

    /**
     * @param list<array> $ds mỗi mục: ma, tieu_de, loai, ngày giờ, trang_thai, du_an_id, ghi_chu, tao (có tạo mới không)
     * @param callable(array):bool $trongTam mục cũ không còn trong $ds có thuộc phạm vi vừa đọc không
     */
    private static function dong(string $nguon, array $ds, callable $trongTam): array
    {
        $dem = ['them' => 0, 'sua' => 0, 'bo' => 0];
        $co = array_column(CSDL::tatCa('SELECT n.ma, n.muc_id, n.ban_dau, n.phien_ban, m.phien_ban AS dang, m.xoa_luc
            FROM nguon_muc n LEFT JOIN muc m ON m.id = n.muc_id WHERE n.nguon = ? FOR UPDATE', [$nguon]), null, 'ma');
        foreach ($ds as $x) {
            $moi = self::chuan($x);
            $cu = $co[$x['ma']] ?? null;
            unset($co[$x['ma']]);
            if ($cu === null) {
                if ($x['tao'] ?? true) {
                    $id = KhoMuc::themSan($moi, $x['ghi_chu'] ?? '');
                    CSDL::chay('INSERT INTO nguon_muc (nguon, ma, muc_id, ban_dau, phien_ban, cap_nhat) VALUES (?,?,?,?,1,NOW())', [$nguon, $x['ma'], $id, self::json($moi)]);
                    $dem['them']++;
                }
                continue;
            }
            $goc = json_decode($cu['ban_dau'], true);
            if ($cu['muc_id'] === null || $cu['xoa_luc'] !== null || $goc === $moi) {
                continue;
            }
            $id = (int) $cu['muc_id'];
            $dang = self::chuan(KhoMuc::mot($id));
            $doi = [];
            foreach (self::NHOM as $nhom) {
                $lay = fn (array $m): array => array_intersect_key($m, array_flip($nhom));
                if ($lay($dang) === $lay($goc) && $lay($moi) !== $lay($goc)) {
                    $doi += $lay($moi);
                }
            }
            $pb = (int) $cu['phien_ban'];
            if ($doi !== []) {
                $sau = KhoMuc::sua($id, $doi, null, $nguon);
                // Người dùng chưa đụng vào thì vẫn coi là chưa đụng vào sau lần cập nhật này.
                $pb = (int) $cu['dang'] === $pb ? $sau['phien_ban'] : $pb;
                $dem['sua']++;
            }
            CSDL::chay('UPDATE nguon_muc SET ban_dau = ?, phien_ban = ?, cap_nhat = NOW() WHERE nguon = ? AND ma = ?', [self::json($moi), $pb, $nguon, $x['ma']]);
        }
        foreach ($co as $ma => $cu) {
            if ($trongTam(json_decode($cu['ban_dau'], true)) && self::boNeuChuaSua($nguon, (string) $ma, $cu)) {
                $dem['bo']++;
            }
        }
        return $dem;
    }

    private static function boNeuChuaSua(string $nguon, string $ma, array $cu): bool
    {
        if ($cu['muc_id'] === null || $cu['xoa_luc'] !== null || (int) $cu['dang'] !== (int) $cu['phien_ban']) {
            return false;
        }
        CSDL::chay('DELETE FROM nguon_muc WHERE nguon = ? AND ma = ?', [$nguon, $ma]);
        CSDL::chay('DELETE g FROM ghi_chep g JOIN muc m ON m.ghi_chep_id = g.id WHERE m.id = ?', [$cu['muc_id']]);
        return true;
    }

    private static function chuan(array $m): array
    {
        $caNgay = (bool) $m['ca_ngay'];
        $luc = fn (?string $s): ?string => $s === null || $s === '' ? null : substr($s, 0, 10) . ' ' . ($caNgay ? '00:00:00' : (substr($s, 11, 5) ?: '00:00') . ':00');
        return ['tieu_de' => mb_substr(trim(preg_replace('/\s+/u', ' ', DocCau::chuanUnicode($m['tieu_de']))), 0, 300) ?: '(không tên)', 'loai' => $m['loai'],
            'bat_dau' => $luc($m['bat_dau'] ?? null), 'ket_thuc' => $luc($m['ket_thuc'] ?? null), 'han' => $luc($m['han'] ?? null), 'ca_ngay' => $caNgay,
            'trang_thai' => $m['trang_thai'] ?? 'mo', 'du_an_id' => $m['du_an_id'] ?? null];
    }

    private static function json(array $d): string
    {
        return json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    // ---- Hộp việc và OPPM ----

    public static function tuHopViec(): array
    {
        $hv = HopViec::tatCa();
        if ($hv === null || $hv['du_an'] === []) {
            // Đọc hỏng thì không được hiểu là "mọi việc đã biến mất".
            throw new LoiYeuCau('Chưa đọc được Hộp việc. Lịch giữ nguyên.', 503);
        }
        return CSDL::giaoDich(function () use ($hv): array {
            $dem = self::dong('hop_viec_da', self::cacDuAn($hv), fn (): bool => true);
            $duAn = array_column(CSDL::tatCa('SELECT n.ma, n.muc_id FROM nguon_muc n JOIN muc m ON m.id = n.muc_id JOIN loai l ON l.ma = m.loai
                WHERE n.nguon = "hop_viec_da" AND m.xoa_luc IS NULL AND l.dang = "khoang"'), 'muc_id', 'ma');
            $d2 = self::dong('hop_viec', array_merge(self::cacViec($hv, $duAn), self::cacDongOppm($hv, $duAn)), fn (): bool => true);
            CSDL::chay('REPLACE INTO cai_dat (khoa, gia_tri) VALUES ("dien_hop_viec", ?)', [date('Y-m-d H:i:s')]);
            return ['them' => $dem['them'] + $d2['them'], 'sua' => $dem['sua'] + $d2['sua'], 'bo' => $dem['bo'] + $d2['bo']] + self::trangThaiHopViec();
        });
    }

    /** Người dùng vừa gửi mục này sang Hộp việc: nhớ mối nối để mỗi đêm không điền thêm bản thứ hai, và việc xong bên kia thì xong bên này. */
    public static function noiHopViec(int $mucId, string $viecId): void
    {
        KhoMuc::mot($mucId);
        $viec = HopViec::motViec($viecId) ?? throw new LoiYeuCau('Chưa thấy việc này trong Hộp việc.', 404);
        $ban = ['tieu_de' => $viec['title'], 'loai' => 'thoi_han', 'han' => self::laNgay($viec['due']) ? $viec['due'] : null, 'ca_ngay' => true];
        // phien_ban 0 không bao giờ khớp: mục do người dùng tự ghi thì "Gỡ các mục chưa sửa" không được xoá.
        CSDL::chay('INSERT IGNORE INTO nguon_muc (nguon, ma, muc_id, ban_dau, phien_ban, cap_nhat) VALUES ("hop_viec", ?, ?, ?, 0, NOW())', ["viec:$viecId", $mucId, self::json(self::chuan($ban))]);
    }

    public static function trangThaiHopViec(): array
    {
        return ['lan_cuoi' => CSDL::mot('SELECT gia_tri FROM cai_dat WHERE khoa = "dien_hop_viec"')['gia_tri'] ?? null,
            'so_muc' => (int) CSDL::mot('SELECT COUNT(*) AS n FROM nguon_muc n JOIN muc m ON m.id = n.muc_id WHERE n.nguon IN ("hop_viec", "hop_viec_da") AND m.xoa_luc IS NULL')['n']];
    }

    /** Gỡ các mục đã điền mà chưa sửa, và thôi tự điền mỗi đêm. */
    public static function goHopViec(): array
    {
        return CSDL::giaoDich(function (): array {
            $bo = 0;
            foreach (['hop_viec', 'hop_viec_da'] as $nguon) {
                $bo += self::dong($nguon, [], fn (): bool => true)['bo'];
            }
            CSDL::chay('DELETE FROM cai_dat WHERE khoa = "dien_hop_viec"');
            return ['them' => 0, 'sua' => 0, 'bo' => $bo] + self::trangThaiHopViec();
        });
    }

    private static function cacDuAn(array $hv): array
    {
        $ds = [];
        foreach ($hv['du_an'] as $id => $p) {
            if (!self::laNgay($p['due'])) {
                continue;
            }
            $dau = $hv['oppm'][$id]['start'] ?? substr((string) $p['created_at'], 0, 10);
            $ds[] = ['ma' => "da:$id", 'loai' => 'du_an', 'tieu_de' => $p['name'], 'bat_dau' => self::laNgay($dau) ? min($dau, $p['due']) : $p['due'], 'ket_thuc' => $p['due'],
                'ca_ngay' => true, 'trang_thai' => $p['status'] === 'mo' ? 'mo' : 'xong', 'tao' => $p['status'] === 'mo', 'ghi_chu' => 'Dự án trong Hộp việc.'];
        }
        return $ds;
    }

    private static function cacViec(array $hv, array $duAn): array
    {
        $ds = [];
        foreach ($hv['viec'] as $id => $t) {
            if (!self::laNgay($t['due'])) {
                continue;
            }
            $xong = self::viecXong($t);
            $ds[] = ['ma' => "viec:$id", 'loai' => 'thoi_han', 'tieu_de' => $t['title'], 'han' => $t['due'], 'ca_ngay' => true, 'trang_thai' => $xong ? 'xong' : 'mo',
                'du_an_id' => self::duAn($duAn, $t['project_id']), 'tao' => !$xong,
                'ghi_chu' => 'Từ Hộp việc, giao cho ' . $t['who'] . ($t['status'] === 'chan' ? ', đang bị chặn.' : '.')];
        }
        return $ds;
    }

    /** Dòng OPPM thành một thanh kéo qua các tuần; mốc của dòng thành thời hạn. */
    private static function cacDongOppm(array $hv, array $duAn): array
    {
        $ds = [];
        foreach ($hv['oppm'] as $pid => $o) {
            if (!self::laNgay($o['start'] ?? null) || !isset($hv['du_an'][$pid])) {
                continue;
            }
            $ngay = fn (int $tuan, int $thu): string => (new DateTimeImmutable($o['start']))->modify('+' . (($tuan - 1) * 7 + $thu) . ' days')->format('Y-m-d');
            foreach (is_array($o['rows'] ?? null) ? $o['rows'] : [] as $r) {
                $viec = array_filter(array_map(fn ($t): ?array => $hv['viec'][$t] ?? null, $r['taskIds'] ?? []));
                $xong = !empty($r['done']) || ($viec !== [] && array_filter($viec, fn (array $t): bool => !self::viecXong($t)) === []);
                $chung = ['ca_ngay' => true, 'trang_thai' => $xong ? 'xong' : 'mo', 'du_an_id' => self::duAn($duAn, $pid)];
                $tuan = array_map('intval', $r['weeks'] ?? []);
                $ma = "oppm:$pid:" . $r['id'];
                $soMoc = 0;
                foreach ($r['milestones'] ?? [] as $mo) {
                    $w = (int) $mo['week'];
                    [$dau, $cuoi] = [$ngay($w, 0), $ngay($w, 6)];
                    $nhan = trim((string) ($mo['label'] ?? ''));
                    $rieng = self::ngayTrongNhan($nhan, $dau, $cuoi);
                    // Việc gắn với dòng này đã có hạn trong cùng tuần thì hạn đó đủ rồi.
                    if (array_filter($viec, fn (array $t): bool => !self::viecXong($t) && $t['due'] >= $dau && $t['due'] <= $cuoi) !== []) {
                        continue;
                    }
                    $chiNgay = $nhan === '' || preg_match('~^[\d/→\s-]+$~u', $nhan);
                    $ds[] = ['ma' => "$ma:moc$w", 'loai' => 'thoi_han', 'tieu_de' => $r['title'] . ($chiNgay ? '' : ': ' . $nhan), 'han' => $rieng ?? $cuoi,
                        'ghi_chu' => 'Mốc trong OPPM, tuần ' . $w . ($nhan === '' ? '' : " ($nhan)") . '.'] + $chung;
                    $soMoc++;
                }
                if ($tuan === [] || ($soMoc > 0 && count($tuan) === 1)) {
                    continue; // Dòng gói trong một tuần và đã có mốc: mốc là đủ.
                }
                $ds[] = ['ma' => $ma, 'loai' => 'ke_hoach', 'tieu_de' => $r['title'], 'bat_dau' => $ngay(min($tuan), 0), 'ket_thuc' => $ngay(max($tuan), 6),
                    'ghi_chu' => 'Dòng công việc trong OPPM, tuần ' . implode(', ', $tuan) . '.'] + $chung;
            }
        }
        return $ds;
    }

    /** "05→10/01" hay "bản đầu 21/12" chỉ đúng ngày đó, miễn là ngày ấy nằm trong hoặc sát tuần của mốc. */
    private static function ngayTrongNhan(string $nhan, string $dau, string $cuoi): ?string
    {
        if (!preg_match_all('~(\d{1,2})/(\d{1,2})(?!\d)~', $nhan, $m, PREG_SET_ORDER)) {
            return null;
        }
        [, $d, $t] = end($m);
        foreach ([substr($dau, 0, 4), substr($cuoi, 0, 4)] as $nam) {
            $n = sprintf('%s-%02d-%02d', $nam, $t, $d);
            if (self::laNgay($n) && abs(strtotime($n) - strtotime($cuoi)) <= 13 * 86400) {
                return $n;
            }
        }
        return null;
    }

    private static function viecXong(array $t): bool
    {
        return in_array($t['status'], ['xong', 'done'], true);
    }

    private static function duAn(array $duAn, string $pid): ?int
    {
        return isset($duAn["da:$pid"]) ? (int) $duAn["da:$pid"] : null;
    }

    private static function laNgay(mixed $s): bool
    {
        return is_string($s) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    // ---- Thư ----

    /**
     * Thêm hạn và lịch đọc được từ một lá thư, để trong khay Cần xem lại. Trả về số mục mới.
     * $capNhat: thư mới hơn trong cùng chuỗi được đổi giờ của mục cũ. $go: gỡ mọi mục từ thư mà người dùng chưa sửa.
     */
    public static function tuThu(array $ds, bool $capNhat = false, bool $go = false): int
    {
        $co = array_column(CSDL::tatCa('SELECT ma FROM nguon_muc WHERE nguon = "thu"'), 'ma', 'ma');
        // Thư sau trong cùng chuỗi không nói giờ thì không được xoá giờ đã biết.
        $ds = array_filter($ds, fn (array $m): bool => !isset($co[$m['ma']]) || ($capNhat && !$m['ca_ngay']));
        $them = self::dong('thu', array_values($ds), fn (): bool => $go)['them'];
        foreach ($ds as $m) {
            if (!isset($co[$m['ma']])) {
                CSDL::chay('UPDATE muc SET can_xem_lai = 1, ly_do = ? WHERE id = (SELECT muc_id FROM nguon_muc WHERE nguon = "thu" AND ma = ?)',
                    [mb_substr(trim('Đọc từ thư. ' . $m['ly_do'], '. '), 0, 200), $m['ma']]);
            }
        }
        return $them;
    }

    // ---- Google Calendar ----

    /** @return array{ds:list<array>, chon:list<string>, lan_cuoi:?string} */
    public static function lichGoogle(): array
    {
        $d = CSDL::mot('SELECT gia_tri FROM cai_dat WHERE khoa = "google_lich"');
        return array_replace(['ds' => [], 'chon' => [], 'lan_cuoi' => null], $d === null ? [] : (json_decode($d['gia_tri'], true) ?: []));
    }

    public static function chonLichGoogle(array $d): void
    {
        $l = self::lichGoogle();
        $chon = array_values(array_intersect(array_column($l['ds'], 'id'), is_array($d['chon'] ?? null) ? $d['chon'] : []));
        self::luuLichGoogle(['chon' => $chon] + $l);
    }

    private static function luuLichGoogle(array $l): void
    {
        CSDL::chay('REPLACE INTO cai_dat (khoa, gia_tri) VALUES ("google_lich", ?)', [self::json($l)]);
    }

    /** Tập lệnh trong tài khoản Google gửi danh sách lịch, và sự kiện của các lịch đã chọn. */
    public static function tuGoogle(array $d): array
    {
        $lich = [];
        foreach (array_slice(is_array($d['lich'] ?? null) ? $d['lich'] : [], 0, 100) as $x) {
            if (is_string($x['id'] ?? null) && is_string($x['ten'] ?? null)) {
                $lich[] = ['id' => mb_substr($x['id'], 0, 300), 'ten' => mb_substr($x['ten'], 0, 200)];
            }
        }
        $l = self::lichGoogle();
        if (!is_array($d['su_kien'] ?? null)) {
            self::luuLichGoogle(['ds' => $lich] + $l);
            return ['nhan' => true];
        }
        [$tu, $den] = [KhoMuc::kiemNgay($d['tu'] ?? null), KhoMuc::kiemNgay($d['den'] ?? null)];
        $ten = array_column($lich, 'ten', 'id');
        $ds = [];
        foreach (array_slice($d['su_kien'], 0, 5000) as $s) {
            $caNgay = ($s['ca_ngay'] ?? null) === true;
            $mau = $caNgay ? '/^\d{4}-\d{2}-\d{2}$/' : '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/';
            foreach (['ma', 'lich', 'tieu_de', 'bat_dau', 'ket_thuc'] as $k) {
                if (!is_string($s[$k] ?? null)) {
                    throw new LoiYeuCau("Sự kiện thiếu $k.", 422);
                }
            }
            if (!preg_match($mau, $s['bat_dau']) || !preg_match($mau, $s['ket_thuc']) || $s['ket_thuc'] < $s['bat_dau']) {
                throw new LoiYeuCau('Ngày giờ của sự kiện không hợp lệ.', 422);
            }
            if (!in_array($s['lich'], $l['chon'], true)) {
                continue; // Lịch vừa bị bỏ chọn.
            }
            $ma = sha1($s['lich'] . "\n" . $s['ma']);
            $noi = trim(is_string($s['noi'] ?? null) ? $s['noi'] : '');
            $ds[$ma] = ['ma' => $ma, 'loai' => 'su_kien', 'tieu_de' => $s['tieu_de'], 'bat_dau' => $s['bat_dau'], 'ket_thuc' => $s['ket_thuc'] === $s['bat_dau'] ? null : $s['ket_thuc'],
                'ca_ngay' => $caNgay, 'ghi_chu' => 'Chép từ Google Calendar, lịch ' . ($ten[$s['lich']] ?? '') . '.' . ($noi === '' ? '' : "\nNơi: " . mb_substr($noi, 0, 300))];
        }
        return CSDL::giaoDich(function () use ($ds, $tu, $den, $lich, $l): array {
            // Sự kiện đã qua khỏi khoảng đọc thì ở lại làm nhật ký; lịch bị bỏ chọn hết thì gỡ cả phần cũ.
            $dem = self::dong('google', array_values($ds), fn (array $goc): bool => $l['chon'] === [] || (substr((string) $goc['bat_dau'], 0, 10) >= $tu && substr((string) $goc['bat_dau'], 0, 10) < $den));
            self::luuLichGoogle(['ds' => $lich, 'chon' => $l['chon'], 'lan_cuoi' => date('Y-m-d H:i:s')]);
            return ['nhan' => true] + $dem;
        });
    }
}
