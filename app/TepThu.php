<?php
declare(strict_types=1);

namespace ThuKy;

/**
 * Tệp đính kèm của thư trường. Tập lệnh thư gửi danh mục tệp, rồi chỉ gửi nội dung khi trạm trên máy nhà đang chạy và nhận được tệp.
 * Trạm lưu xong thì bản tạm trên máy chủ bị xoá ngay; quá hai ngày chưa lấy cũng xoá, lần sau xin lại từ hộp thư.
 */
final class TepThu
{
    public const TOI_DA = 30000000; // Gmail giới hạn 25 MB mỗi thư.
    private const TAM_TOI_DA = 60000000;
    private const MAC_DINH = ['bat' => true, 'tu' => '2026-11-01', 'thu_muc' => 'D:\2026-Lich', 'den' => null, 'tram' => 0, 'loi_tram' => '', 'tap_lenh' => false];

    private static function caiDat(): array
    {
        $d = CSDL::mot('SELECT gia_tri FROM cai_dat WHERE khoa = "tep_thu"');
        return array_replace(self::MAC_DINH, $d === null ? [] : (json_decode($d['gia_tri'], true) ?: []));
    }

    private static function luuCaiDat(array $d): void
    {
        CSDL::chay('REPLACE INTO cai_dat (khoa, gia_tri) VALUES ("tep_thu", ?)', [json_encode($d + self::caiDat(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
    }

    public static function thuMuc(): string
    {
        return self::caiDat()['thu_muc'];
    }

    public static function trangThai(): array
    {
        $c = self::caiDat();
        $so = array_column(CSDL::tatCa('SELECT trang_thai, COUNT(*) AS n FROM tep_thu GROUP BY trang_thai'), 'n', 'trang_thai');
        return ['bat' => $c['bat'], 'tu' => $c['tu'], 'thu_muc' => $c['thu_muc'], 'tap_lenh' => $c['tap_lenh'], 'tram' => $c['tram'] > 0, 'tram_dang_noi' => $c['tram'] > time() - 900, 'loi_tram' => $c['loi_tram'],
            'xong' => (int) ($so['xong'] ?? 0), 'cho' => (int) ($so['cho'] ?? 0) + (int) ($so['san'] ?? 0), 'loi' => (int) ($so['loi'] ?? 0),
            'ds' => CSDL::tatCa('SELECT id, ten, tieu_de, luc, trang_thai, noi, loi FROM tep_thu WHERE trang_thai IN ("xong","loi") ORDER BY doi_luc DESC, id DESC LIMIT 10')];
    }

    public static function dat(array $d): array
    {
        $tm = is_string($d['thu_muc'] ?? null) ? rtrim(trim($d['thu_muc']), '\\/') : '';
        if (!preg_match('~^[A-Za-z]:(\\\\[^<>:"/|?*\\\\\x00-\x1f]+)+$~uD', $tm) || strlen($tm) > 200 || preg_match('~\\\\\.\.?(\\\\|$)~', $tm)) {
            throw new LoiYeuCau('Ghi thư mục đầy đủ, ví dụ D:\2026-Lich.', 422);
        }
        $c = self::caiDat();
        $tu = KhoMuc::kiemNgay($d['tu'] ?? null);
        // Lùi ngày bắt đầu thì đọc lại danh mục từ đó; tệp đã có không bị lấy trùng.
        self::luuCaiDat(['bat' => ($d['bat'] ?? null) === true, 'tu' => $tu, 'thu_muc' => $tm] + ($tu < $c['tu'] ? ['den' => null] : []));
        return self::trangThai();
    }

    public static function thuLai(): array
    {
        CSDL::chay('UPDATE tep_thu SET trang_thai = "cho", so_lan = 0, loi = "", doi_luc = NOW() WHERE trang_thai = "loi"');
        return self::trangThai();
    }

    /** Xoá thư đã lấy: bỏ luôn danh mục tệp, trừ tệp đã xếp làm minh chứng. Tệp trên máy nhà không bị đụng tới. */
    public static function xoaHet(): void
    {
        foreach (CSDL::tatCa('SELECT id FROM tep_thu WHERE CONCAT("tep:", id) NOT IN (SELECT khoa FROM danh_gia_viec)') as $t) {
            self::xoaTam((int) $t['id']);
            CSDL::chay('DELETE FROM tep_thu WHERE id = ?', [$t['id']]);
        }
    }

    // ---- Dành cho tập lệnh thư ----

    /** Việc cho tập lệnh: đọc danh mục tệp, hoặc gửi nội dung vài tệp. */
    public static function viec(): ?array
    {
        $c = self::caiDat();
        if (!$c['tap_lenh']) {
            self::luuCaiDat(['tap_lenh' => true]);
        }
        self::donTam();
        // Trạm bản cũ hoặc đang tắt: chưa xin tệp, để không giữ gì trên máy chủ.
        if (!$c['bat'] || $c['tram'] < time() - 900 || $c['loi_tram'] !== '') {
            return null;
        }
        if ($c['den'] === null || $c['den'] < time() - 3600) {
            return ['kieu' => 'danh_muc', 'tu' => $c['den'] === null ? strtotime($c['tu']) : $c['den'] - 7200, 'den' => time() + 60];
        }
        $con = self::TAM_TOI_DA - (int) CSDL::mot('SELECT COALESCE(SUM(co), 0) AS n FROM tep_thu WHERE trang_thai = "san"')['n'];
        $ds = [];
        foreach (CSDL::tatCa('SELECT id, thu_ma AS ma, phan, co FROM tep_thu WHERE trang_thai = "cho" ORDER BY so_lan, luc, id LIMIT 20') as $t) {
            if (($con -= $t['co']) < 0) {
                break;
            }
            $ds[] = ['id' => (int) $t['id'], 'ma' => $t['ma'], 'phan' => $t['phan']];
        }
        return $ds === [] ? null : ['kieu' => 'tep', 'tep' => $ds];
    }

    public static function danhMuc(array $d): array
    {
        if (!is_int($d['den'] ?? null) || !is_array($d['tep'] ?? null) || count($d['tep']) > 1000) {
            throw new LoiYeuCau('Danh mục tệp không đúng dạng.', 422);
        }
        return CSDL::giaoDich(function () use ($d): array {
            $chu = fn (mixed $s, int $dai): string => mb_substr(trim(preg_replace('/\s+/u', ' ', DocCau::chuanUnicode(mb_scrub(is_string($s) ? $s : '')))), 0, $dai);
            $moi = 0;
            $luc = [];
            foreach ($d['tep'] as $t) {
                if (!is_array($t) || !is_int($t['luc'] ?? null) || !is_int($t['co'] ?? null) || $t['co'] < 0 || $t['luc'] < 0 || $t['luc'] > (time() + 86400) * 1000
                    || !is_string($t['ma'] ?? null) || !is_string($t['luong'] ?? null) || !is_string($t['phan'] ?? null)
                    || !preg_match('/^[\w-]{1,40}$/D', $t['ma']) || !preg_match('/^[\w-]{1,40}$/D', $t['luong']) || !preg_match('/^[\d.]{1,40}$/D', $t['phan'])) {
                    throw new LoiYeuCau('Tệp thiếu thông tin.', 422);
                }
                $luc[] = intdiv($t['luc'], 1000);
                $to = $t['co'] > self::TOI_DA;
                $moi += CSDL::chay('INSERT IGNORE INTO tep_thu (thu_ma, phan, luong, luc, nguoi_gui, tieu_de, ten, co, trang_thai, loi, doi_luc) VALUES (?,?,?,?,?,?,?,?,?,?,NOW())',
                    [$t['ma'], $t['phan'], $t['luong'], date('Y-m-d H:i:s', intdiv($t['luc'], 1000)), $chu($t['nguoi_gui'] ?? '', 300), $chu($t['tieu_de'] ?? '', 500), $chu($t['ten'] ?? '', 300) ?: 'tep',
                        $t['co'], $to ? 'loi' : 'cho', $to ? 'Tệp quá lớn, hãy tải trong Gmail.' : ''])->rowCount();
            }
            // Đang dở thì nhớ tới thư vừa gửi, lần sau đọc tiếp từ đó.
            $den = ($d['xong'] ?? null) === true ? min($d['den'], time()) : ($luc === [] ? null : max($luc) + 7200);
            if ($den !== null) {
                self::luuCaiDat(['den' => $den]);
            }
            return ['tiep' => true, 'moi' => $moi];
        });
    }

    public static function nhan(int $id, string $noiDung): array
    {
        $t = CSDL::mot('SELECT id FROM tep_thu WHERE id = ? AND trang_thai = "cho"', [$id]);
        if ($t === null) {
            return ['nhan' => false];
        }
        $tm = self::noiTam();
        if (!is_dir($tm) && !mkdir($tm, 0700, true) && !is_dir($tm)) {
            throw new \RuntimeException('Không tạo được thư mục tạm');
        }
        $tep = "$tm/$id";
        if (file_put_contents($tep, $noiDung) !== strlen($noiDung) || !chmod($tep, 0600)) {
            @unlink($tep);
            throw new \RuntimeException('Không ghi được tệp tạm');
        }
        CSDL::chay('UPDATE tep_thu SET trang_thai = "san", bam = ?, co = ?, doi_luc = NOW() WHERE id = ?', [hash('sha256', $noiDung), strlen($noiDung), $id]);
        return ['nhan' => true];
    }

    /** Một tệp hỏng không được chặn các tệp sau: thử ba lần rồi ghi lỗi. */
    public static function hong(int $id, string $loi): array
    {
        self::xoaTam($id);
        CSDL::chay('UPDATE tep_thu SET so_lan = so_lan + 1, trang_thai = IF(so_lan >= 3, "loi", "cho"), loi = ?, doi_luc = NOW() WHERE id = ? AND trang_thai IN ("cho","san")', [mb_substr(mb_scrub($loi), 0, 200), $id]);
        return ['nhan' => true];
    }

    // ---- Dành cho trạm ----

    /** Trạm báo có lưu được tệp không, và nhận danh sách tệp đang chờ. */
    public static function choTram(array $d): array
    {
        $loi = is_string($d['loi'] ?? null) ? mb_substr(mb_scrub($d['loi']), 0, 200) : '';
        self::luuCaiDat(['tram' => time(), 'loi_tram' => $loi]);
        if ($loi !== '' || !self::caiDat()['bat']) {
            return [];
        }
        return array_map(fn (array $t): array => ['id' => (int) $t['id'], 'co' => (int) $t['co']] + $t,
            CSDL::tatCa('SELECT id, ten, co, bam, DATE(luc) AS ngay FROM tep_thu WHERE trang_thai = "san" ORDER BY luc, id LIMIT 5'));
    }

    public static function xuat(int $id): never
    {
        $t = CSDL::mot('SELECT id FROM tep_thu WHERE id = ? AND trang_thai = "san"', [$id]);
        $tep = self::noiTam() . "/$id";
        if ($t === null || !is_file($tep)) {
            if ($t !== null) {
                CSDL::chay('UPDATE tep_thu SET trang_thai = "cho" WHERE id = ?', [$id]);
            }
            throw new LoiYeuCau('Tệp không còn trên máy chủ.', 404);
        }
        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . filesize($tep));
        header('Cache-Control: no-store');
        readfile($tep);
        exit;
    }

    public static function daLuu(array $d): array
    {
        $id = (int) ($d['id'] ?? 0);
        if (is_string($d['loi'] ?? null) && $d['loi'] !== '') {
            return self::hong($id, $d['loi']);
        }
        $noi = is_string($d['noi'] ?? null) ? mb_substr(mb_scrub($d['noi']), 0, 500) : '';
        $so = $noi === '' ? 0 : CSDL::chay('UPDATE tep_thu SET trang_thai = "xong", noi = ?, loi = "", doi_luc = NOW() WHERE id = ? AND trang_thai = "san"', [$noi, $id])->rowCount();
        self::xoaTam($id);
        return ['nhan' => $so === 1];
    }

    // ---- Minh chứng ----

    /** Tệp trong kỳ đánh giá, kèm loại giấy tờ đoán theo tên. */
    public static function trongKy(string $tu, string $den): array
    {
        return array_map(fn (array $t): array => ['khoa' => 'tep:' . $t['id'], 'loai' => self::loai($t['ten'] . ' ' . $t['tieu_de']), 'ngay' => substr($t['luc'], 0, 10), 'nguoi' => Thu::ten($t['nguoi_gui'])] + $t,
            CSDL::tatCa('SELECT id, ten, tieu_de, nguoi_gui, luc, trang_thai, noi FROM tep_thu WHERE luc >= ? AND luc < ? + INTERVAL 1 DAY ORDER BY luc, id', [$tu, $den]));
    }

    public static function loai(string $chu): string
    {
        $chu = ' ' . preg_replace('/[^a-z0-9]+/', ' ', DocCau::boDau(mb_strtolower(DocCau::chuanUnicode($chu)))) . ' ';
        foreach (['Quyết định' => ' quyet dinh | qd ', 'Biên bản' => ' bien ban | bb ', 'Thư mời, giấy mời' => ' thu moi | giay moi | moi hop | moi tham du ', 'Chứng nhận' => ' chung nhan | giay khen | bang khen | certificate ',
            'Giấy báo, phân công' => ' giay bao | phan cong | bao coi thi | lich coi thi ', 'Kế hoạch' => ' ke hoach | kh ', 'Thông báo' => ' thong bao | tb '] as $ten => $mau) {
            if (preg_match("/($mau)/", $chu)) {
                return $ten;
            }
        }
        return '';
    }

    // ---- Bên trong ----

    private static function noiTam(): string
    {
        return dirname(CauHinh::duongDan()) . '/tep';
    }

    private static function xoaTam(int $id): void
    {
        $tep = self::noiTam() . "/$id";
        if (is_file($tep)) {
            unlink($tep);
        }
    }

    private static function donTam(): void
    {
        foreach (CSDL::tatCa('SELECT id FROM tep_thu WHERE trang_thai = "san" AND doi_luc < NOW() - INTERVAL 2 DAY') as $t) {
            self::xoaTam((int) $t['id']);
            CSDL::chay('UPDATE tep_thu SET trang_thai = "cho", doi_luc = NOW() WHERE id = ?', [$t['id']]);
        }
    }
}
