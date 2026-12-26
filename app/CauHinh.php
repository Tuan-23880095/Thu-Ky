<?php
declare(strict_types=1);

namespace ThuKy;

/** Cấu hình nằm ngoài thư mục web: <thư mục tên miền>/private/thu-ky/config.php */
final class CauHinh
{
    private static ?array $duLieu = null;

    public static function duongDan(): string
    {
        $rieng = getenv('THU_KY_CAU_HINH');
        return $rieng !== false && $rieng !== '' ? $rieng : dirname(__DIR__, 3) . '/private/thu-ky/config.php';
    }

    public static function lay(string $khoa, mixed $macDinh = null): mixed
    {
        if (self::$duLieu === null) {
            $tep = self::duongDan();
            if (!is_file($tep)) {
                throw new \RuntimeException('Chưa có tệp cấu hình Thu Ký');
            }
            self::$duLieu = require $tep;
        }
        return self::$duLieu[$khoa] ?? $macDinh;
    }

    /** Địa chỉ gốc, luôn bắt đầu và kết thúc bằng dấu gạch chéo. */
    public static function goc(): string
    {
        return '/' . ltrim(rtrim((string) self::lay('goc', '/thu-ky/'), '/') . '/', '/');
    }
}
