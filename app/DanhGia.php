<?php
declare(strict_types=1);

namespace ThuKy;

/**
 * Hồ sơ đánh giá, xếp loại hằng năm. Mẫu mỗi năm mỗi khác nên bộ tiêu chí nằm trong CSDL và dán được từ Excel, không gắn vào bố cục tệp nào.
 * Đây là hồ sơ nộp chính thức: từ khoá chỉ tạo gợi ý, việc nào vào hồ sơ là do người dùng xếp; tiêu chí không có việc thì để trống.
 */
final class DanhGia
{
    private const TOI_DA = 300;

    public static function danhSach(): array
    {
        return array_map(fn (array $k): array => ['id' => (int) $k['id'], 'so' => (int) $k['so']] + $k,
            CSDL::tatCa('SELECT d.id, d.ten, d.tu_ngay AS tu, d.den_ngay AS den, (SELECT COUNT(*) FROM danh_gia_tieu_chi t WHERE t.danh_gia_id = d.id) AS so FROM danh_gia d ORDER BY d.den_ngay DESC, d.id DESC'));
    }

    public static function tao(array $d): array
    {
        [$ten, $tu, $den] = self::kiemKy($d);
        $goc = isset($d['theo']) ? self::ky((int) $d['theo']) : null;
        return self::lay(CSDL::giaoDich(function () use ($ten, $tu, $den, $goc): int {
            CSDL::chay('INSERT INTO danh_gia (ten, tu_ngay, den_ngay, tao_luc) VALUES (?,?,?,NOW())', [$ten, $tu, $den]);
            $id = (int) CSDL::ketNoi()->lastInsertId();
            if ($goc !== null) {
                // Chép tiêu chí và từ khoá; nội dung, số liệu của năm cũ không theo sang.
                CSDL::chay('INSERT INTO danh_gia_tieu_chi (danh_gia_id, thu_tu, ma, ten, huong_dan, muc_diem, tu_khoa, theo_lich, noi_dung)
                    SELECT ?, thu_tu, ma, ten, huong_dan, muc_diem, tu_khoa, theo_lich, "" FROM danh_gia_tieu_chi WHERE danh_gia_id = ? ORDER BY thu_tu, id', [$id, $goc['id']]);
            }
            return $id;
        }));
    }

    public static function sua(int $id, array $d): array
    {
        self::ky($id);
        CSDL::chay('UPDATE danh_gia SET ten = ?, tu_ngay = ?, den_ngay = ? WHERE id = ?', [...self::kiemKy($d), $id]);
        return self::lay($id);
    }

    public static function xoa(int $id): array
    {
        self::ky($id);
        CSDL::chay('DELETE FROM danh_gia WHERE id = ?', [$id]);
        return self::danhSach();
    }

    /** Ngày đầu của kỳ sớm nhất chưa kết thúc, để lịch Google được chép đủ từ đó. */
    public static function kyDangMo(): ?string
    {
        return CSDL::mot('SELECT MIN(tu_ngay) AS tu FROM danh_gia WHERE den_ngay >= CURDATE() AND tu_ngay >= CURDATE() - INTERVAL 800 DAY')['tu'];
    }

    public static function lay(int $id): array
    {
        $ky = self::ky($id);
        $tieuChi = self::tieuChi($id);
        $tuKhoa = [];
        foreach ($tieuChi as $t) {
            foreach (explode(',', $t['tu_khoa']) as $k) {
                if (($k = self::chuan($k)) !== '') {
                    $tuKhoa[] = [$k, $t['id']];
                }
            }
        }
        usort($tuKhoa, fn (array $a, array $b): int => mb_strlen($b[0]) <=> mb_strlen($a[0])); // Từ khoá dài, cụ thể hơn được xét trước.
        $theoLich = array_column(array_filter($tieuChi, fn (array $t): bool => $t['theo_lich']), 'id', 'id');
        $goiY = function (string ...$chu) use ($tuKhoa): ?int {
            $chu = ' ' . self::chuan(implode(' ', $chu)) . ' ';
            foreach ($tuKhoa as [$k, $tc]) {
                if (str_contains($chu, " $k ")) {
                    return $tc;
                }
            }
            return null;
        };
        $xep = array_column(CSDL::tatCa('SELECT khoa, tieu_chi_id FROM danh_gia_viec WHERE danh_gia_id = ?', [$id]), 'tieu_chi_id', 'khoa');

        $bc = BaoCao::lap(['tu' => $ky['tu'], 'den' => $ky['den'], 'nguon' => implode(',', array_keys(BaoCao::NGUON))]);
        $viec = [];
        foreach ($bc['chi_tiet'] as $x) {
            // Việc chưa xong, ý tưởng và quyết định không phải kết quả để kê khai.
            if (!$x['hoan_thanh'] && $x['kieu'] !== 'gap') {
                continue;
            }
            $v = ['khoa' => $x['khoa'], 'tieu_de' => $x['tieu_de'], 'ngay' => $x['xong'] ?? $x['ngay'], 'nguon' => $x['nguon'], 'du_an' => $x['du_an'], 'thuoc' => $x['thuoc'],
                'chua_chac' => $x['uoc'] || $x['can_xem_lai'] || ($x['kieu'] === 'gap' && $x['trang_thai'] !== 'xong'), 'tieu_chi_id' => null, 'bo' => false, 'goi_y' => null, 'tu_lich' => false];
            if (array_key_exists($x['khoa'], $xep)) {
                $v['tieu_chi_id'] = $xep[$x['khoa']] === null ? null : (int) $xep[$x['khoa']];
                $v['bo'] = $v['tieu_chi_id'] === null;
            } elseif ($x['thuoc'] !== 'ca_nhan') {
                $v['goi_y'] = $goiY($x['tieu_de'], $x['du_an'] ?? '', ...$x['nhan']);
                // Tiêu chí đếm theo lịch: buổi có trên lịch thì tự vào, xoá trên lịch thì tự ra.
                if ($x['kieu'] === 'gap' && isset($theoLich[$v['goi_y']])) {
                    [$v['tieu_chi_id'], $v['goi_y'], $v['tu_lich']] = [$v['goi_y'], null, true];
                }
            }
            $viec[] = $v;
        }
        $dem = array_count_values(array_filter(array_column($viec, 'tieu_chi_id')));
        $tieuChi = array_map(fn (array $t): array => $t + ['so_viec' => $dem[$t['id']] ?? 0], $tieuChi);
        $tep = array_map(function (array $t) use ($xep, $goiY): array {
            $co = array_key_exists($t['khoa'], $xep);
            $tc = $co && $xep[$t['khoa']] !== null ? (int) $xep[$t['khoa']] : null;
            return $t + ['tieu_chi_id' => $tc, 'bo' => $co && $tc === null, 'goi_y' => $co ? null : $goiY($t['ten'], $t['tieu_de'])];
        }, TepThu::trongKy($ky['tu'], $ky['den']));
        return ['ky' => $ky, 'tieu_chi' => $tieuChi, 'viec' => $viec, 'tep' => $tep, 'luu_y' => array_intersect_key($bc['luu_y'], array_flip(['dau_ghi', 'dau_hop_viec', 'doc_hop_viec', 'chua_het_ky', 'rieng_tu']))];
    }

    /** Thay cả bộ tiêu chí bằng bảng dán từ Excel (cột: STT, nội dung, mức điểm, từ khoá). Tiêu chí trùng tên giữ nguyên nội dung và việc đã xếp. */
    public static function datTieuChi(int $id, string $bang): array
    {
        self::ky($id);
        $moi = self::docBang($bang);
        if ($moi === []) {
            throw new LoiYeuCau('Bảng dán vào chưa có tiêu chí nào.', 422);
        }
        if (count($moi) > self::TOI_DA) {
            throw new LoiYeuCau('Bảng có quá nhiều dòng (tối đa ' . self::TOI_DA . ').', 422);
        }
        $giu = CSDL::giaoDich(function () use ($id, $moi): array {
            CSDL::mot('SELECT id FROM danh_gia WHERE id = ? FOR UPDATE', [$id]);
            $cu = [];
            foreach (self::tieuChi($id) as $t) {
                $cu[self::chuan($t['ten'])][] = $t;
            }
            foreach ($moi as $i => $m) {
                $k = self::chuan($m['ten']);
                $t = isset($cu[$k]) ? array_shift($cu[$k]) : null; // Hai tiêu chí trùng tên thì ghép theo thứ tự.
                if ($t !== null) {
                    CSDL::chay('UPDATE danh_gia_tieu_chi SET thu_tu = ?, ma = ?, ten = ?, huong_dan = ?, muc_diem = ?, tu_khoa = ?, phien_ban = phien_ban + 1 WHERE id = ?',
                        [$i, $m['ma'], $m['ten'], $m['huong_dan'] ?: $t['huong_dan'], $m['muc_diem'], $m['tu_khoa'] ?? $t['tu_khoa'], $t['id']]);
                } else {
                    CSDL::chay('INSERT INTO danh_gia_tieu_chi (danh_gia_id, thu_tu, ma, ten, huong_dan, muc_diem, tu_khoa, noi_dung) VALUES (?,?,?,?,?,?,?,"")',
                        [$id, $i, $m['ma'], $m['ten'], $m['huong_dan'], $m['muc_diem'], $m['tu_khoa'] ?? '']);
                }
            }
            // Tiêu chí không còn trong mẫu mới: xoá nếu trống, giữ ở cuối nếu đã có nội dung.
            $giu = [];
            foreach (array_merge(...array_values(array_filter($cu))) as $t) {
                if ($t['noi_dung'] === '' && $t['du_lieu'] === '' && CSDL::mot('SELECT 1 FROM danh_gia_viec WHERE tieu_chi_id = ? LIMIT 1', [$t['id']]) === null) {
                    CSDL::chay('DELETE FROM danh_gia_tieu_chi WHERE id = ?', [$t['id']]);
                } else {
                    CSDL::chay('UPDATE danh_gia_tieu_chi SET thu_tu = ? WHERE id = ?', [count($moi) + count($giu), $t['id']]);
                    $giu[] = $t['ten'];
                }
            }
            return $giu;
        });
        return self::lay($id) + ['giu_lai' => $giu];
    }

    public static function suaTieuChi(int $tc, array $d): array
    {
        $gh = ['du_lieu' => 200, 'noi_dung' => 8000, 'tu_khoa' => 1000];
        $dat = [];
        foreach ($gh as $c => $dai) {
            if (isset($d[$c])) {
                $dat[$c] = is_string($d[$c]) ? trim($d[$c]) : throw new LoiYeuCau("Sai $c.", 422);
                if (mb_strlen($dat[$c]) > $dai) {
                    throw new LoiYeuCau("Nội dung quá dài (tối đa $dai ký tự).", 422);
                }
            }
        }
        if (is_bool($d['theo_lich'] ?? null)) {
            $dat['theo_lich'] = (int) $d['theo_lich'];
        }
        if ($dat === []) {
            throw new LoiYeuCau('Không có gì để lưu.', 422);
        }
        $t = CSDL::mot('SELECT id FROM danh_gia_tieu_chi WHERE id = ?', [$tc]) ?? throw new LoiYeuCau('Không có tiêu chí này.', 404);
        if (CSDL::chay('UPDATE danh_gia_tieu_chi SET ' . implode(', ', array_map(fn (string $c): string => "$c = ?", array_keys($dat))) . ', phien_ban = phien_ban + 1 WHERE id = ? AND phien_ban = ?',
            [...array_values($dat), $t['id'], (int) ($d['phien_ban'] ?? 0)])->rowCount() !== 1) {
            throw new LoiYeuCau('Tiêu chí này vừa đổi ở nơi khác. Tải lại trang rồi sửa lại.', 409);
        }
        return self::goi(CSDL::mot('SELECT * FROM danh_gia_tieu_chi WHERE id = ?', [$tc]));
    }

    /** Xếp việc: vao = id tiêu chí, "bo" (không đưa vào hồ sơ) hoặc "" (trả về chỗ chưa xếp). */
    public static function xep(int $id, array $d): array
    {
        self::ky($id);
        $khoa = array_values(array_filter(is_array($d['khoa'] ?? null) ? $d['khoa'] : [], fn (mixed $k): bool => is_string($k) && preg_match('/^(muc|viec|tep):[\w-]{1,70}$/D', $k) === 1));
        if ($khoa === [] || count($khoa) > 1000) {
            throw new LoiYeuCau('Chưa chọn việc nào.', 422);
        }
        $vao = $d['vao'] ?? null;
        if (is_int($vao)) {
            CSDL::mot('SELECT 1 FROM danh_gia_tieu_chi WHERE id = ? AND danh_gia_id = ?', [$vao, $id]) ?? throw new LoiYeuCau('Không có tiêu chí này.', 404);
        } elseif ($vao !== 'bo' && $vao !== '') {
            throw new LoiYeuCau('Chọn tiêu chí.', 422);
        }
        CSDL::giaoDich(function () use ($id, $khoa, $vao): void {
            foreach ($khoa as $k) {
                if ($vao === '') {
                    CSDL::chay('DELETE FROM danh_gia_viec WHERE danh_gia_id = ? AND khoa = ?', [$id, $k]);
                } else {
                    CSDL::chay('INSERT INTO danh_gia_viec (danh_gia_id, khoa, tieu_chi_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE tieu_chi_id = VALUES(tieu_chi_id)', [$id, $k, $vao === 'bo' ? null : $vao]);
                }
            }
        });
        return self::lay($id);
    }

    public static function xlsx(int $id): string
    {
        $d = self::lay($id);
        $vn = fn (string $n): string => date('d/m/Y', strtotime($n));
        $dam = fn (array $c): array => array_map(fn (string $x): array => ['dam' => $x], $c);
        $theo = [];
        foreach ($d['viec'] as $v) {
            if ($v['tieu_chi_id'] !== null) {
                $theo[$v['tieu_chi_id']][] = $v;
            }
        }
        $dong = [[['dam' => $d['ky']['ten']]], ['Từ ' . $vn($d['ky']['tu']) . ' đến ' . $vn($d['ky']['den'])], [], $dam(['STT', 'Nội dung', 'Mức điểm', 'Dữ liệu', 'Diễn giải, minh chứng', 'Việc đã xếp'])];
        $chi = [$dam(['STT', 'Tiêu chí', 'Ngày', 'Việc', 'Nguồn', 'Cần kiểm lại'])];
        foreach ($d['tieu_chi'] as $t) {
            $viec = $theo[$t['id']] ?? [];
            $so = fn (string $s): string => str_replace('{số}', (string) count($viec), $s);
            $dong[] = [$t['ma'], $t['muc_lon'] ? ['dam' => $t['ten']] : ['xuong' => $t['ten']], ['xuong' => $t['muc_diem']], ['xuong' => $so($t['du_lieu'])], ['xuong' => $so($t['noi_dung'])], $viec === [] ? null : count($viec)];
            foreach ($viec as $v) {
                $chi[] = [$t['ma'], ['xuong' => $t['ten']], ['ngay' => $v['ngay']], ['xuong' => $v['tieu_de']], BaoCao::NGUON[$v['nguon']], $v['chua_chac'] ? 'Có' : ''];
            }
        }
        $ma = array_column($d['tieu_chi'], null, 'id');
        $minh = [$dam(['STT', 'Tiêu chí', 'Ngày thư', 'Tên tệp', 'Loại', 'Thư', 'Người gửi', 'Nơi lưu trên máy'])];
        foreach ($d['tep'] as $t) {
            if ($t['tieu_chi_id'] !== null) {
                $minh[] = [$ma[$t['tieu_chi_id']]['ma'], ['xuong' => $ma[$t['tieu_chi_id']]['ten']], ['ngay' => $t['ngay']], ['xuong' => $t['ten']], $t['loai'], ['xuong' => $t['tieu_de']], $t['nguoi'], ['xuong' => $t['noi']]];
            }
        }
        return Xlsx::tao(['Theo tiêu chí' => [[7, 55, 18, 18, 80, 12], $dong], 'Việc đã xếp' => [[7, 45, 12, 70, 26, 14], $chi], 'Minh chứng' => [[7, 45, 12, 50, 20, 50, 26, 60], $minh]]);
    }

    // ---- Bên trong ----

    private static function ky(int $id): array
    {
        $k = CSDL::mot('SELECT id, ten, tu_ngay AS tu, den_ngay AS den FROM danh_gia WHERE id = ?', [$id]) ?? throw new LoiYeuCau('Không có kỳ đánh giá này.', 404);
        return ['id' => (int) $k['id']] + $k;
    }

    /** @return array{string, string, string} */
    private static function kiemKy(array $d): array
    {
        $ten = is_string($d['ten'] ?? null) ? trim($d['ten']) : '';
        if ($ten === '' || mb_strlen($ten) > 200) {
            throw new LoiYeuCau('Đặt tên cho kỳ đánh giá (tối đa 200 ký tự).', 422);
        }
        $tu = KhoMuc::kiemNgay($d['tu'] ?? null);
        $den = KhoMuc::kiemNgay($d['den'] ?? null);
        if ($tu > $den || (new \DateTimeImmutable($tu))->diff(new \DateTimeImmutable($den))->days > 800) {
            throw new LoiYeuCau('Ngày bắt đầu phải trước ngày kết thúc, và kỳ không quá hai năm.', 422);
        }
        return [$ten, $tu, $den];
    }

    private static function tieuChi(int $id): array
    {
        return array_map(self::goi(...), CSDL::tatCa('SELECT * FROM danh_gia_tieu_chi WHERE danh_gia_id = ? ORDER BY thu_tu, id', [$id]));
    }

    private static function goi(array $t): array
    {
        return ['id' => (int) $t['id'], 'ma' => $t['ma'], 'ten' => $t['ten'], 'huong_dan' => $t['huong_dan'], 'muc_diem' => $t['muc_diem'], 'tu_khoa' => $t['tu_khoa'],
            'du_lieu' => $t['du_lieu'], 'noi_dung' => $t['noi_dung'], 'phien_ban' => (int) $t['phien_ban'], 'theo_lich' => (bool) ($t['theo_lich'] ?? false),
            'muc_lon' => preg_match('/^(?:[IVX]+|[A-Z])\.?$/D', $t['ma']) === 1]; // I, II, A, B: tên nhóm, không xếp việc vào
    }

    private static function chuan(string $s): string
    {
        return trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(DocCau::chuanUnicode($s))));
    }

    /** Ô nhiều dòng của Excel nằm trong dấu nháy kép, nên đọc như CSV ngăn bằng tab. */
    private static function docBang(string $bang): array
    {
        $f = fopen('php://temp', 'w+');
        fwrite($f, str_replace(["\r\n", "\r"], "\n", $bang));
        rewind($f);
        $kq = [];
        while (($o = fgetcsv($f, null, "\t", '"', '')) !== false) {
            $o = array_map(fn (?string $x): string => trim((string) $x), $o);
            if (count($o) === 1) {
                $o = ['', $o[0]];
            }
            if (($o[1] ?? '') === '') {
                continue;
            }
            if (mb_strtolower($o[0]) === 'stt') {
                continue; // Dòng đầu bảng.
            }
            [$ten, $sau] = explode("\n", $o[1], 2) + ['', ''];
            $kq[] = ['ma' => mb_substr($o[0], 0, 20), 'ten' => mb_substr(trim($ten), 0, 500), 'huong_dan' => mb_substr(trim($sau), 0, 5000), 'muc_diem' => mb_substr($o[2] ?? '', 0, 200),
                'tu_khoa' => isset($o[3]) ? mb_substr(str_replace("\n", ', ', $o[3]), 0, 1000) : null];
        }
        fclose($f);
        return $kq;
    }
}
