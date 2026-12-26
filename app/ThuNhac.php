<?php
declare(strict_types=1);

namespace ThuKy;

/** Soạn thư nhắc việc. Tập lệnh trong tài khoản Google tới lấy và tự gửi cho chính tài khoản đó. */
final class ThuNhac
{
    private const MAC_DINH = ['sang' => true, 'gio_sang' => '06:30', 'han' => true, 'gio_han' => '18:00'];
    private const TRE_TOI_DA = 6 * 3600; // quá lâu so với giờ hẹn thì thôi, khỏi nhắc lúc không còn ích gì
    private const THU = ['Chủ nhật', 'thứ Hai', 'thứ Ba', 'thứ Tư', 'thứ Năm', 'thứ Sáu', 'thứ Bảy'];

    public static function caiDat(): array
    {
        $d = CSDL::mot('SELECT gia_tri FROM cai_dat WHERE khoa = "thu_nhac"');
        return array_replace(self::MAC_DINH, $d === null ? [] : (json_decode($d['gia_tri'], true) ?: []));
    }

    public static function dat(array $d): void
    {
        $moi = [];
        foreach (['sang', 'han'] as $k) {
            $gio = $d["gio_$k"] ?? '';
            if (!is_bool($d[$k] ?? null) || !is_string($gio) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $gio)) {
                throw new LoiYeuCau('Giờ gửi thư nhắc không hợp lệ.', 422);
            }
            $moi += [$k => $d[$k], "gio_$k" => $gio];
        }
        CSDL::chay('REPLACE INTO cai_dat (khoa, gia_tri) VALUES ("thu_nhac", ?)', [json_encode($moi, JSON_THROW_ON_ERROR)]);
    }

    /** Thư đã tới giờ gửi. Mỗi thư có mã riêng theo ngày; tập lệnh nhớ mã đã gửi nên không gửi hai lần. */
    public static function denGio(string $trang, ?int $luc = null): array
    {
        $luc ??= time();
        $c = self::caiDat();
        $toi = fn (string $gio): bool => ($s = $luc - strtotime($gio, $luc)) >= 0 && $s < self::TRE_TOI_DA;
        $nay = date('Y-m-d', $luc);
        return array_values(array_filter([
            $c['sang'] && $toi($c['gio_sang']) ? self::sang($nay, $trang) : null,
            $c['han'] && $toi($c['gio_han']) ? self::hanMai($nay, date('Y-m-d', strtotime('+1 day', $luc)), $trang) : null,
        ]));
    }

    private static function sang(string $nay, string $trang): ?array
    {
        $viec = $han = $qua = $sap = [];
        $ba = date('Y-m-d', strtotime("$nay +3 days"));
        foreach (KhoMuc::lich($nay, date('Y-m-d', strtotime("$nay +1 day"))) as $m) {
            if ($m['dang'] === 'moc' && $m['loai'] !== 'ke_hoach' && $m['trang_thai'] === 'mo') {
                $viec[] = self::dong($m, $m['ca_ngay'] || substr($m['bat_dau'], 0, 10) !== $nay ? 'Cả ngày' : substr($m['bat_dau'], 11, 5));
            }
        }
        foreach (KhoMuc::hanToi() as $m) {
            $n = substr($m['han'], 0, 10);
            $gio = $m['ca_ngay'] ? '' : substr($m['han'], 11, 5);
            if ($n === $nay) {
                $han[] = self::dong($m, $gio);
            } elseif ($n < $nay) {
                $qua[] = self::dong($m, 'từ ' . date('d/m', strtotime($n)));
            } elseif ($n <= $ba) {
                $sap[] = self::dong($m, trim(date('d/m', strtotime($n)) . ' ' . $gio));
            }
        }
        $dem = array_filter(['việc' => count($viec), 'hạn hôm nay' => count($han), 'quá hạn' => count($qua)]);
        $tom = implode(', ', array_map(fn (string $k, int $n): string => "$n $k", array_keys($dem), $dem));
        return self::thu("sang:$nay", 'Thu Ký, ' . self::ngay($nay) . ($tom === '' ? '' : ": $tom"),
            ['Hôm nay' => $viec, 'Hạn hôm nay' => $han, 'Quá hạn' => $qua, 'Hạn trong 3 ngày tới' => $sap], $trang . '#/ngay/' . $nay);
    }

    private static function hanMai(string $nay, string $mai, string $trang): ?array
    {
        $ds = [];
        foreach (KhoMuc::hanToi() as $m) {
            if (str_starts_with($m['han'], $mai)) {
                $ds[] = self::dong($m, $m['ca_ngay'] ? '' : substr($m['han'], 11, 5));
            }
        }
        return self::thu("han:$nay", 'Thu Ký: ' . count($ds) . ' hạn ngày mai, ' . self::ngay($mai), ['Hạn ngày mai' => $ds], $trang . '#/ngay/' . $mai);
    }

    /** Không có gì để nhắc thì không gửi. */
    private static function thu(string $ma, string $tieuDe, array $phan, string $duong): ?array
    {
        $phan = array_filter($phan);
        if ($phan === []) {
            return null;
        }
        $chu = '';
        foreach ($phan as $ten => $ds) {
            $chu .= "$ten\n" . implode("\n", array_slice($ds, 0, 30)) . (count($ds) > 30 ? "\n- và " . (count($ds) - 30) . ' mục nữa' : '') . "\n\n";
        }
        return ['ma' => $ma, 'tieu_de' => $tieuDe, 'noi_dung' => $chu . "Mở trang: $duong\n\nThư tự động từ Thu Ký. Đổi giờ hoặc tắt trong Cài đặt."];
    }

    private static function dong(array $m, string $luc): string
    {
        // Giống lịch Google: mục riêng tư được nhắc nhưng không lộ nội dung.
        return '- ' . ($luc === '' ? '' : "$luc, ") . ($m['quan_trong'] ? '(quan trọng) ' : '') . ($m['rieng_tu'] ? 'Việc riêng' : $m['tieu_de']);
    }

    private static function ngay(string $n): string
    {
        return self::THU[(int) date('w', strtotime($n))] . ' ' . date('d/m', strtotime($n));
    }
}
