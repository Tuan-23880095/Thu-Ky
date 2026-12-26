<?php
declare(strict_types=1);

namespace ThuKy;

use DateTimeImmutable;

/** Tổng kết ngày và tuần. Số liệu và bản nháp do luật viết sẵn làm, không gọi AI. */
final class TongKet
{
    private const NGAY_IM_LANG = 14;

    /** @return array{0:string,1:string} ngày đầu và ngày cuối (tính cả ngày cuối) */
    private static function khoang(string $ky, string $ngay): array
    {
        $d = new DateTimeImmutable(KhoMuc::kiemNgay($ngay));
        if ($ky === 'ngay') {
            return [$ngay, $ngay];
        }
        if ($ky !== 'tuan') {
            throw new LoiYeuCau('Kỳ tổng kết không hợp lệ.', 422);
        }
        $hai = $d->modify('-' . ((int) $d->format('N') - 1) . ' days');
        return [$hai->format('Y-m-d'), $hai->modify('+6 days')->format('Y-m-d')];
    }

    public static function lay(string $ky, string $ngay): array
    {
        [$tu, $den] = self::khoang($ky, $ngay);
        $co = CSDL::mot('SELECT noi_dung, cap_nhat, phien_ban FROM tong_ket WHERE ky = ? AND tu_ngay = ?', [$ky, $tu]);
        $sl = self::soLieu($tu, $den);
        return ['ky' => $ky, 'tu_ngay' => $tu, 'den_ngay' => $den, 'noi_dung' => $co['noi_dung'] ?? '',
            'cap_nhat' => $co['cap_nhat'] ?? null, 'phien_ban' => (int) ($co['phien_ban'] ?? 0),
            'so_lieu' => $sl, 'nhap' => self::nhap($sl)];
    }

    public static function luu(string $ky, string $ngay, string $noiDung, int $phienBan): array
    {
        [$tu, $den] = self::khoang($ky, $ngay);
        $noiDung = trim(DocCau::chuanUnicode($noiDung));
        if (mb_strlen($noiDung) > 10000) {
            throw new LoiYeuCau('Tổng kết dài quá 10.000 ký tự.', 422);
        }
        $duoc = $phienBan === 0
            ? CSDL::chay('INSERT IGNORE INTO tong_ket (ky, tu_ngay, den_ngay, noi_dung, cap_nhat) VALUES (?,?,?,?,NOW())', [$ky, $tu, $den, $noiDung])
            : CSDL::chay('UPDATE tong_ket SET noi_dung = ?, cap_nhat = NOW(), phien_ban = phien_ban + 1 WHERE ky = ? AND tu_ngay = ? AND phien_ban = ?', [$noiDung, $ky, $tu, $phienBan]);
        if ($duoc->rowCount() !== 1) {
            throw new LoiYeuCau('Tổng kết này vừa được sửa ở nơi khác. Chép lại phần vừa viết rồi tải lại trang.', 409);
        }
        return CSDL::mot('SELECT cap_nhat, phien_ban FROM tong_ket WHERE ky = ? AND tu_ngay = ?', [$ky, $tu]);
    }

    public static function soLieu(string $tu, string $den): array
    {
        $sau = (new DateTimeImmutable($den))->modify('+1 day')->format('Y-m-d');
        $ten = fn (string $dk, array $ts): array => array_map(
            fn (array $m): array => ['id' => (int) $m['id'], 'tieu_de' => $m['tieu_de'], 'loai' => $m['loai']],
            CSDL::tatCa('SELECT m.id, m.tieu_de, m.loai FROM muc m JOIN ghi_chep g ON g.id = m.ghi_chep_id JOIN loai l ON l.ma = m.loai
                WHERE m.xoa_luc IS NULL AND ' . $dk . ' ORDER BY COALESCE(m.xong_luc, m.bat_dau, m.han, g.luc), m.id LIMIT 200', $ts));
        $homNay = date('Y-m-d');
        $coGhi = array_column(CSDL::tatCa('SELECT DISTINCT g.ngay FROM ghi_chep g JOIN muc m ON m.ghi_chep_id = g.id
            WHERE m.xoa_luc IS NULL AND g.ngay BETWEEN ? AND ? AND NOT EXISTS (SELECT 1 FROM nguon_muc n WHERE n.muc_id = m.id)', [$tu, $den]), 'ngay');
        // Chỉ nhắc ghi bù từ ngày bắt đầu dùng, không nhắc cả những ngày trước đó.
        $dauTien = (string) (CSDL::mot('SELECT DATE(MIN(luc)) AS d FROM ghi_chep')['d'] ?? '9999-12-31');
        $trong = [];
        for ($d = new DateTimeImmutable($tu); $d->format('Y-m-d') <= min($den, $homNay); $d = $d->modify('+1 day')) {
            // Thứ Bảy, Chủ nhật không ghi gì là bình thường.
            if ((int) $d->format('N') <= 5 && $d->format('Y-m-d') >= $dauTien && !in_array($d->format('Y-m-d'), $coGhi, true)) {
                $trong[] = $d->format('Y-m-d');
            }
        }
        $moc = min($sau, date('Y-m-d', strtotime('+1 day')));
        return [
            'da_lam' => $ten('((l.dang = "ghi_chu" AND m.loai NOT IN ("y_tuong", "quyet_dinh") AND g.ngay >= ? AND g.ngay < ?)
                OR (l.dang <> "ghi_chu" AND m.trang_thai = "xong" AND m.xong_luc >= ? AND m.xong_luc < ?))', [$tu, $sau, $tu, $sau]),
            'su_kien' => $ten('l.dang = "moc" AND m.loai <> "ke_hoach" AND m.trang_thai = "mo" AND m.bat_dau < ? AND COALESCE(m.ket_thuc, m.bat_dau) >= ?', [$sau, $tu]),
            'quyet_dinh' => $ten('m.loai = "quyet_dinh" AND g.ngay >= ? AND g.ngay < ?', [$tu, $sau]),
            'y_tuong' => $ten('m.loai = "y_tuong" AND g.ngay >= ? AND g.ngay < ?', [$tu, $sau]),
            // Hạn đã đến trong kỳ (hoặc trước đó) mà chưa xong.
            'chua_xong' => $ten('l.dang = "han" AND m.trang_thai = "mo" AND m.han < ?', [$moc]),
            'ngay_trong' => $trong,
            'du_an_im_lang' => $den >= $homNay ? self::duAnImLang() : [],
        ];
    }

    /** Dự án đang trong thời gian chạy nhưng 14 ngày qua không có ghi chép nào gắn vào. */
    public static function duAnImLang(): array
    {
        $kq = [];
        foreach (KhoMuc::duAn() as $d) {
            $moc = max($d['lan_cuoi'], substr((string) $d['bat_dau'], 0, 10));
            if ($d['trang_thai'] === 'mo' && $d['bat_dau'] <= date('Y-m-d H:i:s') && substr((string) $d['ket_thuc'], 0, 10) >= date('Y-m-d')
                && $moc <= date('Y-m-d', strtotime('-' . self::NGAY_IM_LANG . ' days'))) {
                $kq[] = ['id' => $d['id'], 'tieu_de' => $d['tieu_de'], 'lan_cuoi' => $d['lan_cuoi'], 'rieng_tu' => $d['rieng_tu']];
            }
        }
        return $kq;
    }

    private static function nhap(array $sl): string
    {
        $ra = [];
        foreach (['da_lam' => 'Đã làm', 'su_kien' => 'Sự kiện', 'quyet_dinh' => 'Quyết định', 'y_tuong' => 'Ý tưởng', 'chua_xong' => 'Chưa xong'] as $k => $ten) {
            if ($sl[$k] !== []) {
                $ra[] = $ten . ":\n" . implode("\n", array_map(fn (array $m): string => '- ' . $m['tieu_de'], $sl[$k]));
            }
        }
        return implode("\n\n", $ra);
    }
}
