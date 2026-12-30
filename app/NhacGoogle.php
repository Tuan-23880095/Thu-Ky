<?php
declare(strict_types=1);

namespace ThuKy;

use DateTimeImmutable;

/**
 * Đưa các mục có ngày giờ và thư nhắc việc sang tài khoản Google, một chiều.
 * Một tập lệnh Apps Script chạy trong tài khoản Google của người dùng tự đến lấy danh sách này.
 * Trang không giữ mật khẩu hay quyền nào của tài khoản Google.
 */
final class NhacGoogle
{
    private const TEN = 'google';
    private const MAC_DINH = ['phut_truoc' => 30, 'ngay_truoc' => [1, 3], 'gio_nhac' => '08:00'];
    private const PHUT_TOI_DA = 40320; // Google chỉ nhận lời nhắc trước tối đa 4 tuần.

    public static function trangThai(): array
    {
        $k = CSDL::mot('SELECT tao_luc, lan_cuoi FROM khoa_ngoai WHERE ten = ?', [self::TEN]);
        return ['da_tao' => $k !== null, 'tao_luc' => $k['tao_luc'] ?? null, 'lan_cuoi' => $k['lan_cuoi'] ?? null, 'nhac' => self::cachNhac(), 'thu_nhac' => ThuNhac::caiDat(), 'lich' => DienSan::lichGoogle()];
    }

    /** Tạo khoá mới (khoá cũ mất hiệu lực) và trả về tập lệnh đã điền sẵn khoá. Khoá chỉ hiện một lần. */
    public static function tao(): array
    {
        $khoa = self::khoaMoi(self::TEN);
        $diaChi = rtrim((string) CauHinh::lay('nguon'), '/') . CauHinh::goc() . 'api/google/muc';
        $tl = strtr((string) file_get_contents(__DIR__ . '/google-calendar.gs'), ['{{DIA_CHI}}' => $diaChi, '{{KHOA}}' => $khoa]);
        return self::trangThai() + ['tap_lenh' => $tl];
    }

    /** Khoá cho một chương trình bên ngoài; máy chủ chỉ giữ bản băm. */
    public static function khoaMoi(string $ten): string
    {
        $khoa = bin2hex(random_bytes(32));
        CSDL::chay('REPLACE INTO khoa_ngoai (ten, ma_bam, tao_luc) VALUES (?, ?, NOW())', [$ten, hash('sha256', $khoa)]);
        return $khoa;
    }

    public static function ngat(): array
    {
        CSDL::chay('DELETE FROM khoa_ngoai WHERE ten = ?', [self::TEN]);
        return self::trangThai();
    }

    public static function cachNhac(): array
    {
        $d = CSDL::mot('SELECT gia_tri FROM cai_dat WHERE khoa = "nhac_google"');
        return array_replace(self::MAC_DINH, $d === null ? [] : (json_decode($d['gia_tri'], true) ?: []));
    }

    public static function datCachNhac(array $d): array
    {
        $phut = filter_var($d['phut_truoc'] ?? null, FILTER_VALIDATE_INT);
        if ($phut === false || $phut < 5 || $phut > 1440) {
            throw new LoiYeuCau('Số phút nhắc trước phải từ 5 đến 1440.', 422);
        }
        $ngay = is_array($d['ngay_truoc'] ?? null) ? $d['ngay_truoc'] : [];
        $ngay = array_values(array_unique(array_map('intval', $ngay)));
        sort($ngay);
        if ($ngay === [] || count($ngay) > 4 || $ngay[0] < 1 || end($ngay) > 27) {
            throw new LoiYeuCau('Chọn từ một đến bốn mốc nhắc, mỗi mốc trước 1 đến 27 ngày.', 422);
        }
        $gio = $d['gio_nhac'] ?? '';
        if (!is_string($gio) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $gio)) {
            throw new LoiYeuCau('Giờ nhắc không hợp lệ.', 422);
        }
        CSDL::chay('REPLACE INTO cai_dat (khoa, gia_tri) VALUES ("nhac_google", ?)',
            [json_encode(['phut_truoc' => $phut, 'ngay_truoc' => $ngay, 'gio_nhac' => $gio], JSON_THROW_ON_ERROR)]);
        return self::trangThai();
    }

    public static function kiemKhoa(string $khoa, string $ten = self::TEN): void
    {
        $co = CSDL::mot('SELECT ma_bam FROM khoa_ngoai WHERE ten = ?', [$ten]);
        if ($co === null || !hash_equals($co['ma_bam'], hash('sha256', $khoa))) {
            throw new LoiYeuCau('Khoá không đúng hoặc đã bị thu hồi.', 401);
        }
        CSDL::chay('UPDATE khoa_ngoai SET lan_cuoi = NOW() WHERE ten = ?', [$ten]);
    }

    /** Dành cho tập lệnh: kiểm khoá rồi trả danh sách sự kiện. */
    public static function muc(string $khoa): array
    {
        self::kiemKhoa($khoa);
        $tu = date('Y-m-d', strtotime('-30 days'));
        $den = date('Y-m-d', strtotime('+400 days'));
        $nhac = self::cachNhac();
        $trang = rtrim((string) CauHinh::lay('nguon'), '/') . CauHinh::goc();
        $ds = [];
        foreach (KhoMuc::lich($tu, $den) as $m) {
            // Sự kiện chép từ Google không gửi ngược lại; thanh kế hoạch nhiều tuần chỉ xem trong Thu Ký, mốc của nó vẫn được nhắc.
            if ($m['trang_thai'] !== 'huy' && $m['nguon'] !== 'google' && $m['loai'] !== 'ke_hoach') {
                $ds[] = self::suKien($m, $nhac, $trang);
            }
        }
        return ['kieu' => 'thu-ky-lich', 'tu' => $tu, 'den' => $den, 'bam' => md5(json_encode($ds, JSON_THROW_ON_ERROR)), 'su_kien' => $ds, 'lich_chep' => DienSan::lichGoogle()['chon'], 'chep_tu' => DanhGia::kyDangMo(), 'thu_nhac' => ThuNhac::denGio($trang)];
    }

    private static function suKien(array $m, array $nhac, string $trang): array
    {
        $laHan = $m['dang'] === 'han';
        $ketThuc = $m['dang'] === 'khoang' && strtotime($m['ket_thuc']) - strtotime($m['bat_dau']) >= 7 * 86400;
        if ($ketThuc) {
            // Dự án dài phủ kín lịch Google, nên chỉ đưa sang ngày kết thúc và nhắc như một thời hạn.
            $m['bat_dau'] = $m['ket_thuc'];
        }
        $dau = $laHan ? $m['han'] : $m['bat_dau'];
        $cuoi = $laHan ? $m['han'] : ($m['ket_thuc'] ?? $m['bat_dau']);
        $caNgay = $m['ca_ngay'];
        if ($caNgay) {
            // Google hiểu ngày cuối của sự kiện cả ngày là không tính.
            $cuoi = (new DateTimeImmutable($cuoi))->modify('+1 day')->format('Y-m-d');
            $dau = substr($dau, 0, 10);
        } else {
            if ($cuoi === $dau) {
                $cuoi = (new DateTimeImmutable($dau))->modify($laHan ? '+15 minutes' : '+1 hour')->format('Y-m-d H:i:s');
            }
            $dau = str_replace(' ', 'T', $dau) . '+07:00';
            $cuoi = str_replace(' ', 'T', $cuoi) . '+07:00';
        }
        // Mục riêng tư: vẫn nhắc đúng giờ nhưng không đưa nội dung ra ngoài.
        $ten = $m['rieng_tu'] ? 'Việc riêng' : $m['tieu_de'];
        $s = [
            'ma' => 'muc-' . $m['id'],
            'tieu_de' => ($m['trang_thai'] === 'xong' ? '✓ ' : '') . ($laHan ? 'Hạn: ' : ($ketThuc ? 'Kết thúc: ' : '')) . $ten,
            'mo_ta' => ($m['rieng_tu'] ? '' : $m['loai_ten'] . ($m['du_an_ten'] !== null && !$m['du_an_rieng_tu'] ? ', dự án ' . $m['du_an_ten'] : '') . "\n")
                . 'Tạo từ Thu Ký. Sửa ở ' . $trang . '#/ngay/' . substr((string) ($m['han'] ?? $m['bat_dau']), 0, 10) . ' ; sửa ở đây sẽ bị ghi đè.',
            'ca_ngay' => $caNgay, 'bat_dau' => $dau, 'ket_thuc' => $cuoi,
            'nhac' => $m['trang_thai'] === 'xong' ? [] : self::loiNhac(($ketThuc ? ['dang' => 'han'] : []) + $m, $nhac),
        ];
        return $s + ['bam' => md5(json_encode($s, JSON_THROW_ON_ERROR))];
    }

    /** @return int[] số phút trước lúc bắt đầu; sự kiện cả ngày tính từ 0 giờ ngày đó */
    private static function loiNhac(array $m, array $nhac): array
    {
        $phut = [];
        if (!$m['ca_ngay']) {
            $phut[] = $nhac['phut_truoc'];
        }
        [$h, $p] = array_map('intval', explode(':', $nhac['gio_nhac']));
        $dau = new DateTimeImmutable((string) ($m['han'] ?? $m['bat_dau']));
        // Hạn nhắc ở mọi mốc ngày; việc cả ngày khác và ngày bắt đầu dự án chỉ nhắc ở mốc gần nhất.
        $moc = $m['dang'] === 'han' ? $nhac['ngay_truoc'] : ($m['ca_ngay'] ? [min($nhac['ngay_truoc'])] : []);
        foreach ($moc as $n) {
            $luc = $dau->modify("-$n days")->setTime($h, $p);
            $phut[] = intdiv($dau->getTimestamp() - $luc->getTimestamp(), 60);
        }
        $phut = array_values(array_unique(array_filter($phut, fn (int $x): bool => $x >= 5 && $x <= self::PHUT_TOI_DA)));
        sort($phut);
        return array_slice($phut, 0, 5);
    }
}
