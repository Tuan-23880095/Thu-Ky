<?php
declare(strict_types=1);

namespace ThuKy;

final class DangNhap
{
    public const COOKIE = 'thu_ky_phien';
    public const DAI_TOI_THIEU = 10;
    private const SO_NGAY_PHIEN = 30;
    private const SAI_TOI_DA = 5;
    private const PHUT_KHOA = 15;

    public static function vao(string $matKhau): void
    {
        $nd = CSDL::mot('SELECT *, khoa_den > NOW() AS dang_khoa FROM nguoi_dung WHERE id = 1');
        if ($nd === null || $nd['mat_khau_bam'] === '') {
            throw new LoiYeuCau('Chưa đặt mật khẩu. Mở liên kết đặt mật khẩu dùng một lần trước.', 403);
        }
        if ($nd['dang_khoa']) {
            throw new LoiYeuCau('Nhập sai quá nhiều lần. Thử lại sau ' . self::PHUT_KHOA . ' phút.', 429);
        }
        if (!password_verify($matKhau, $nd['mat_khau_bam'])) {
            // Cộng ngay trong một câu lệnh để nhiều yêu cầu cùng lúc không lách được giới hạn.
            // Gán khoa_den trước vì MySQL tính các cột theo thứ tự viết.
            CSDL::chay('UPDATE nguoi_dung SET
                khoa_den = IF(so_lan_sai + 1 >= ' . self::SAI_TOI_DA . ', NOW() + INTERVAL ' . self::PHUT_KHOA . ' MINUTE, khoa_den),
                so_lan_sai = IF(so_lan_sai + 1 >= ' . self::SAI_TOI_DA . ', 0, so_lan_sai + 1) WHERE id = 1');
            throw new LoiYeuCau('Mật khẩu chưa đúng.', 401);
        }
        CSDL::chay('UPDATE nguoi_dung SET so_lan_sai = 0, khoa_den = NULL WHERE id = 1');
        if (password_needs_rehash($nd['mat_khau_bam'], PASSWORD_DEFAULT)) {
            CSDL::chay('UPDATE nguoi_dung SET mat_khau_bam = ? WHERE id = 1', [password_hash($matKhau, PASSWORD_DEFAULT)]);
        }
        self::moPhien();
    }

    private static function moPhien(): void
    {
        CSDL::chay('DELETE FROM phien WHERE hoat_dong_cuoi < NOW() - INTERVAL ' . self::SO_NGAY_PHIEN . ' DAY');
        $ma = bin2hex(random_bytes(32));
        CSDL::chay('INSERT INTO phien (ma_bam, tao_luc, hoat_dong_cuoi) VALUES (?, NOW(), NOW())', [hash('sha256', $ma)]);
        self::datCookie($ma, time() + self::SO_NGAY_PHIEN * 86400);
    }

    public static function hopLe(): bool
    {
        $ma = $_COOKIE[self::COOKIE] ?? '';
        if (!is_string($ma) || !preg_match('/^[0-9a-f]{64}$/', $ma)) {
            return false;
        }
        $bam = hash('sha256', $ma);
        $p = CSDL::mot('SELECT hoat_dong_cuoi < NOW() - INTERVAL 1 DAY AS cu FROM phien
            WHERE ma_bam = ? AND hoat_dong_cuoi > NOW() - INTERVAL ' . self::SO_NGAY_PHIEN . ' DAY', [$bam]);
        if ($p === null) {
            return false;
        }
        if ($p['cu']) {
            CSDL::chay('UPDATE phien SET hoat_dong_cuoi = NOW() WHERE ma_bam = ?', [$bam]);
            self::datCookie($ma, time() + self::SO_NGAY_PHIEN * 86400);
        }
        return true;
    }

    public static function ra(): void
    {
        $ma = $_COOKIE[self::COOKIE] ?? '';
        if (is_string($ma) && $ma !== '') {
            CSDL::chay('DELETE FROM phien WHERE ma_bam = ?', [hash('sha256', $ma)]);
        }
        self::datCookie('', 1);
    }

    /** Tạo liên kết đặt mật khẩu dùng một lần. Các liên kết cũ hết hiệu lực. */
    public static function taoLienKet(int $soGio): string
    {
        $ma = bin2hex(random_bytes(32));
        CSDL::giaoDich(function () use ($ma, $soGio): void {
            CSDL::chay('DELETE FROM lien_ket_mat_khau');
            CSDL::chay('INSERT INTO lien_ket_mat_khau (ma_bam, het_han) VALUES (?, NOW() + INTERVAL ? HOUR)', [hash('sha256', $ma), $soGio]);
        });
        // Mã nằm sau dấu # nên không bị ghi vào nhật ký truy cập của máy chủ.
        return rtrim((string) CauHinh::lay('nguon'), '/') . CauHinh::goc() . '#/dat-mat-khau/' . $ma;
    }

    public static function datBangLienKet(string $ma, string $moi): void
    {
        self::kiemMatKhau($moi);
        CSDL::giaoDich(function () use ($ma, $moi): void {
            $xoa = CSDL::chay('DELETE FROM lien_ket_mat_khau WHERE ma_bam = ? AND het_han > NOW()', [hash('sha256', $ma)]);
            if ($xoa->rowCount() !== 1) {
                throw new LoiYeuCau('Liên kết đã dùng hoặc đã hết hạn. Tạo liên kết mới trên hosting.', 410);
            }
            self::ghiMatKhau($moi);
        });
        self::moPhien();
    }

    public static function doi(string $cu, string $moi): void
    {
        $nd = CSDL::mot('SELECT mat_khau_bam FROM nguoi_dung WHERE id = 1');
        if ($nd === null || !password_verify($cu, $nd['mat_khau_bam'])) {
            throw new LoiYeuCau('Mật khẩu hiện tại chưa đúng.', 403);
        }
        self::kiemMatKhau($moi);
        CSDL::giaoDich(fn () => self::ghiMatKhau($moi));
        self::moPhien();
    }

    private static function kiemMatKhau(string $moi): void
    {
        if (mb_strlen($moi) < self::DAI_TOI_THIEU) {
            throw new LoiYeuCau('Mật khẩu cần ít nhất ' . self::DAI_TOI_THIEU . ' ký tự.', 422);
        }
        if (strlen($moi) > 72) {
            throw new LoiYeuCau('Mật khẩu dài quá 72 byte.', 422);
        }
    }

    /** Đổi mật khẩu thì mọi phiên đang mở đều bị thoát. */
    private static function ghiMatKhau(string $moi): void
    {
        CSDL::chay('UPDATE nguoi_dung SET mat_khau_bam = ?, so_lan_sai = 0, khoa_den = NULL WHERE id = 1', [password_hash($moi, PASSWORD_DEFAULT)]);
        CSDL::chay('DELETE FROM phien');
    }

    private static function datCookie(string $giaTri, int $het): void
    {
        setcookie(self::COOKIE, $giaTri, [
            'expires' => $het,
            'path' => CauHinh::goc(),
            'secure' => str_starts_with((string) CauHinh::lay('nguon'), 'https://'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
