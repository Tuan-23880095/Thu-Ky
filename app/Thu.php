<?php
declare(strict_types=1);

namespace ThuKy;

/**
 * Thư trường. Tập lệnh trong chính tài khoản thư hỏi việc mỗi 10 phút; trang này quyết định khi nào lấy và nhớ chỗ đang làm dở.
 * Nội dung lưu dạng Markdown. Hạn và lịch đọc được trong thư thành mục trên lịch.
 */
final class Thu
{
    public const TEN = 'thu';
    private const MAC_DINH = ['gio' => '23:59', 'hop_thu' => '',
        'ngay_xong' => null, 'ngay_dang' => null, // lần lấy hằng ngày: đã đủ tới lúc nào, và đang dở ở thư nào
        'nam' => null]; // lấy 1 năm: tu, den (lùi dần), xong

    public static function trangThai(): array
    {
        $k = CSDL::mot('SELECT tao_luc, lan_cuoi FROM khoa_ngoai WHERE ten = ?', [self::TEN]);
        $c = self::caiDat();
        $luc = fn (?int $s): ?string => $s === null ? null : date('Y-m-d H:i:s', $s);
        return ['da_tao' => $k !== null, 'lan_cuoi' => $k['lan_cuoi'] ?? null, 'gio' => $c['gio'], 'ngay_xong' => $luc($c['ngay_xong']),
            'nam' => $c['nam'] === null ? null : ['tu' => $luc($c['nam']['tu']), 'den' => $luc($c['nam']['den']), 'xong' => $luc($c['nam']['xong'])],
            'so_thu' => (int) CSDL::mot('SELECT COUNT(*) AS n FROM thu')['n']];
    }

    private static function caiDat(): array
    {
        $d = CSDL::mot('SELECT gia_tri FROM cai_dat WHERE khoa = "thu"');
        return array_replace(self::MAC_DINH, $d === null ? [] : (json_decode($d['gia_tri'], true) ?: []));
    }

    private static function luuCaiDat(array $d): void
    {
        CSDL::chay('REPLACE INTO cai_dat (khoa, gia_tri) VALUES ("thu", ?)', [json_encode($d + self::caiDat(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
    }

    /** Tạo khoá mới và trả về tập lệnh cùng tệp kê khai quyền. Khoá chỉ hiện một lần. */
    public static function tao(): array
    {
        $tl = strtr((string) file_get_contents(__DIR__ . '/thu-truong.gs'), ['{{KHOA}}' => NhacGoogle::khoaMoi(self::TEN),
            '{{DIA_CHI}}' => rtrim((string) CauHinh::lay('nguon'), '/') . CauHinh::goc() . 'api/thu/nap']);
        return self::trangThai() + ['tap_lenh' => $tl, 'ke_khai' => (string) file_get_contents(__DIR__ . '/thu-truong.json')];
    }

    public static function ngat(): array
    {
        CSDL::chay('DELETE FROM khoa_ngoai WHERE ten = ?', [self::TEN]);
        return self::trangThai();
    }

    public static function datGio(array $d): array
    {
        $gio = $d['gio'] ?? '';
        if (!is_string($gio) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $gio)) {
            throw new LoiYeuCau('Giờ lấy thư không hợp lệ.', 422);
        }
        self::luuCaiDat(['gio' => $gio]);
        return self::trangThai();
    }

    /** Bấm nút: bắt đầu lấy thư 12 tháng gần nhất, hoặc dừng lại. Thư đã có không bị lấy trùng. */
    public static function namQua(bool $lay): array
    {
        self::luuCaiDat(['nam' => $lay ? ['tu' => strtotime('-12 months'), 'den' => time(), 'xong' => null] : null]);
        return self::trangThai();
    }

    /** Xoá mọi thư đã lấy, và những mục đọc từ thư mà người dùng chưa sửa. */
    public static function xoaHet(): array
    {
        CSDL::giaoDich(function (): void {
            CSDL::chay('DELETE FROM thu');
            TepThu::xoaHet();
            DienSan::tuThu([], go: true);
            self::luuCaiDat(['nam' => null]);
        });
        return self::trangThai();
    }

    // ---- Dành cho tập lệnh ----

    public static function nap(array $d): array
    {
        if (($d['hoi'] ?? null) === true) {
            if (is_string($d['hop_thu'] ?? null) && filter_var($d['hop_thu'], FILTER_VALIDATE_EMAIL)) {
                self::luuCaiDat(['hop_thu' => $d['hop_thu']]);
            }
            $viec = self::viec();
            // Tập lệnh bản cũ không biết lấy tệp thì không giao.
            if (($d['tep'] ?? null) === true && ($viec['kieu'] ?? null) !== 'ngay') {
                $viec = TepThu::viec() ?? $viec;
            }
            if (!in_array($viec['kieu'] ?? null, ['ngay', 'danh_muc', 'tep'], true)) {
                try {
                    Gemini::chay(20); // Google cho tập lệnh chờ tối đa 60 giây.
                } catch (\Throwable $e) {
                    error_log('Thu Ky: Gemini loi ' . $e::class . ' ' . basename($e->getFile()) . ':' . $e->getLine());
                }
            }
            return ['viec' => $viec];
        }
        $kieu = $d['kieu'] ?? null;
        if ($kieu === 'danh_muc') {
            return TepThu::danhMuc($d);
        }
        if ($kieu === 'tep_hong') {
            return TepThu::hong((int) ($d['id'] ?? 0), is_string($d['loi'] ?? null) ? $d['loi'] : 'Không lấy được tệp từ hộp thư.');
        }
        if (!in_array($kieu, ['ngay', 'nam'], true) || !is_int($d['den'] ?? null) || !is_array($d['thu'] ?? null) || count($d['thu']) > 100) {
            throw new LoiYeuCau('Gói thư không đúng dạng.', 422);
        }
        foreach ($d['thu'] as $t) {
            foreach (['ma', 'luong'] as $k) {
                if (!is_string($t[$k] ?? null) || !preg_match('/^[\w-]{1,40}$/', $t[$k])) {
                    throw new LoiYeuCau("Thư thiếu $k.", 422);
                }
            }
            if (!is_int($t['luc'] ?? null) || $t['luc'] < 0 || $t['luc'] > (time() + 86400) * 1000) {
                throw new LoiYeuCau('Thư thiếu giờ nhận.', 422);
            }
        }
        $nam = self::caiDat()['nam'];
        if ($kieu === 'nam' && ($nam === null || $nam['xong'] !== null)) {
            return ['tiep' => false]; // Người dùng đã bấm Dừng.
        }
        return CSDL::giaoDich(function () use ($d, $kieu): array {
            $moi = 0;
            foreach ($d['thu'] as $t) {
                $moi += self::ghi($t, $kieu === 'nam') ? 1 : 0;
            }
            $luc = array_map(fn (array $t): int => intdiv($t['luc'], 1000), $d['thu']);
            $xong = ($d['xong'] ?? null) === true;
            if ($kieu === 'ngay') {
                self::luuCaiDat($xong ? ['ngay_xong' => min($d['den'], time()), 'ngay_dang' => null] : ['ngay_dang' => max($luc ?: [0]) ?: null]);
            } else {
                $n = self::caiDat()['nam'];
                self::luuCaiDat(['nam' => ['tu' => $n['tu'], 'den' => $luc === [] ? $n['den'] : min($n['den'], min($luc) + 1), 'xong' => $xong ? time() : null]]);
            }
            return ['tiep' => true, 'moi' => $moi];
        });
    }

    /** Việc kế tiếp: lấy thư hằng ngày nếu đã tới giờ, rồi tới phần 1 năm còn dở. */
    private static function viec(): ?array
    {
        $c = self::caiDat();
        $hen = strtotime('today ' . $c['gio']);
        $hen = $hen > time() ? strtotime('yesterday ' . $c['gio']) : $hen;
        if ($c['ngay_xong'] === null || $c['ngay_xong'] < $hen) {
            // Lùi 2 giờ phòng thư tới chậm; thư trùng tự bị bỏ qua.
            return ['kieu' => 'ngay', 'tu' => ($c['ngay_dang'] ?? $c['ngay_xong'] ?? time() - 7 * 86400) - 7200, 'den' => time() + 60];
        }
        return $c['nam'] !== null && $c['nam']['xong'] === null ? ['kieu' => 'nam', 'tu' => $c['nam']['tu'], 'den' => $c['nam']['den']] : null;
    }

    private static function ghi(array $t, bool $thuCu): bool
    {
        if (CSDL::mot('SELECT 1 FROM thu WHERE ma = ?', [$t['ma']]) !== null) {
            return false;
        }
        $chu = fn (string $k): string => DocCau::chuanUnicode(mb_scrub(is_string($t[$k] ?? null) ? $t[$k] : ''));
        $dong = fn (string $k, int $dai): string => mb_substr(trim(preg_replace('/\s+/u', ' ', $chu($k))), 0, $dai);
        $luc = date('Y-m-d H:i:s', intdiv($t['luc'], 1000));
        $html = $chu('html');
        $noiDung = $html === '' ? HtmlMd::gon(str_replace("\r", '', $chu('chu'))) : HtmlMd::doi($html);
        [$tieuDe, $nguoi] = [$dong('tieu_de', 500), $dong('nguoi_gui', 300)];
        $tep = array_filter(is_array($t['dinh_kem'] ?? null) ? $t['dinh_kem'] : [], 'is_string');
        $kq = match (true) {
            ($t['da_gui'] ?? null) === true => ['nhom' => 'da_gui', 'muc' => []],
            ($t['quang_cao'] ?? null) === true => ['nhom' => 'quang_cao', 'muc' => []],
            // Thư cũ: chỉ đưa vào lịch những gì từ hôm nay trở đi.
            default => DocThu::doc($tieuDe, $noiDung, $luc, $thuCu ? date('Y-m-d') : null),
        };
        CSDL::chay('INSERT INTO thu (ma, luong, luc, nguoi_gui, nguoi_nhan, tieu_de, noi_dung, dinh_kem, nhom) VALUES (?,?,?,?,?,?,?,?,?)',
            [$t['ma'], $t['luong'], $luc, $nguoi, $dong('nguoi_nhan', 500), $tieuDe, mb_substr($noiDung, 0, 200000), mb_substr(DocCau::chuanUnicode(mb_scrub(implode(', ', $tep))), 0, 1000), $kq['nhom']]);
        self::vaoLich($t['luong'], $nguoi, $luc, $kq['muc'], !$thuCu);
        return true;
    }

    /** Đưa hạn và lịch của một thư vào khay Cần xem lại. Khoá theo chuỗi thư và ngày: thư trả lời nhắc lại cùng một cuộc họp không sinh thêm mục. */
    public static function vaoLich(string $luong, string $nguoi, string $luc, array $ds, bool $capNhat): void
    {
        $co = fn (string $khoa): bool => CSDL::mot('SELECT 1 FROM nguon_muc WHERE nguon = "thu" AND ma = ?', [sha1("$luong:$khoa")]) !== null;
        $muc = [];
        foreach ($ds as $m) {
            // Cùng ngày mà lần đọc trước coi là lịch, lần này coi là hạn (hay ngược lại): vẫn là một mục.
            [$kieu, $ngay] = explode(':', $m['khoa']);
            $kia = ($kieu === 'han' ? 'lich' : 'han') . ":$ngay";
            $ma = sha1("$luong:" . (!$co($m['khoa']) && $co($kia) ? $kia : $m['khoa']));
            $muc[$ma] ??= ['ma' => $ma, 'ghi_chu' => 'Thư từ ' . self::ten($nguoi) . ', ' . date('d/m/Y', strtotime($luc)) . ".\n" . $m['cau']] + $m;
        }
        DienSan::tuThu(array_values($muc), $capNhat);
    }

    // ---- Đọc ----

    public static function ngay(string $ngay): array
    {
        [$hop, $gemini] = [self::caiDat()['hop_thu'], Gemini::dangBat()];
        return array_map(fn (array $t): array => ['gemini' => $gemini && !in_array($t['nhom'], ['da_gui', 'quang_cao'], true),
            'nguoi' => self::ten($t['nhom'] === 'da_gui' ? $t['nguoi_nhan'] : $t['nguoi_gui']),
            'duong_dan' => 'https://mail.google.com/mail/?authuser=' . rawurlencode($hop) . '#all/' . $t['luong']] + $t,
            CSDL::tatCa('SELECT ma, luong, luc, nguoi_gui, nguoi_nhan, tieu_de, LEFT(noi_dung, 20000) AS noi_dung, dinh_kem, nhom, tom_tat FROM thu WHERE luc >= ? AND luc < ? + INTERVAL 1 DAY ORDER BY nhom, luc', [$ngay, $ngay]));
    }

    /** In mọi thư ra một tệp Markdown, theo từng ngày để không giữ cả năm trong bộ nhớ. */
    public static function inMd(): void
    {
        echo "# Thư trường\n";
        foreach (CSDL::tatCa('SELECT DISTINCT DATE(luc) AS n FROM thu ORDER BY n DESC') as ['n' => $ngay]) {
            echo "\n## " . date('d/m/Y', strtotime($ngay)) . "\n";
            foreach (CSDL::tatCa('SELECT * FROM thu WHERE luc >= ? AND luc < ? + INTERVAL 1 DAY ORDER BY luc', [$ngay, $ngay]) as $t) {
                echo "\n### " . substr($t['luc'], 11, 5) . ' ' . ($t['tieu_de'] ?: '(không tiêu đề)') . "\n\n- Từ: {$t['nguoi_gui']}\n- Đến: {$t['nguoi_nhan']}\n"
                    . ($t['dinh_kem'] === '' ? '' : "- Tệp đính kèm (không tải về): {$t['dinh_kem']}\n") . ($t['tom_tat'] === '' ? '' : '- Gemini tóm tắt: ' . str_replace("\n", ' ', $t['tom_tat']) . "\n") . "\n" . $t['noi_dung'] . "\n";
            }
        }
    }

    public static function ten(string $s): string
    {
        return trim(preg_replace('/\s*<[^>]*>/', '', $s), " \"'") ?: trim($s, '<> ');
    }
}
