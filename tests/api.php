<?php
declare(strict_types=1);

// Thử API, sao lưu và khôi phục trên một CSDL RIÊNG ĐỂ THỬ (mọi bảng trong đó bị xoá).
// Chạy: THU_KY_THU_CSDL=ten THU_KY_THU_NGUOI=... THU_KY_THU_MAT_KHAU=... [THU_KY_THU_CONG=3306] php tests/api.php
$csdl = getenv('THU_KY_THU_CSDL') ?: '';
if (!preg_match('~(^|_)thu$~', $csdl)) {
    exit("Đặt THU_KY_THU_CSDL là một CSDL để thử, tên phải kết thúc bằng \"_thu\".\n");
}
$tam = sys_get_temp_dir() . '/thu-ky-thu-' . getmypid();
mkdir($tam, 0700);
$cong = random_int(20000, 40000);
$nguon = "http://127.0.0.1:$cong";
file_put_contents("$tam/config.php", '<?php return ' . var_export([
    'nguon' => $nguon, 'goc' => '/thu-ky/',
    'csdl' => ['may' => getenv('THU_KY_THU_MAY') ?: '127.0.0.1', 'cong' => (int) (getenv('THU_KY_THU_CONG') ?: 3306), 'ten' => $csdl,
        'nguoi_dung' => getenv('THU_KY_THU_NGUOI') ?: 'root', 'mat_khau' => getenv('THU_KY_THU_MAT_KHAU') ?: ''],
    'thu_muc_sao_luu' => "$tam/sao-luu", 'so_ban_sao_luu' => 2, 'hop_viec' => "$tam/hopviec.sqlite",
    'gemini_dia_chi' => 'http://127.0.0.1:' . ($cong + 1),
], true) . ';');
putenv("THU_KY_CAU_HINH=$tam/config.php");
require __DIR__ . '/../app/KhoiDong.php';

use ThuKy\CSDL;
use ThuKy\DangNhap;
use ThuKy\SaoLuu;

CSDL::ketNoi()->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (CSDL::ketNoi()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $b) {
    CSDL::ketNoi()->exec("DROP TABLE `$b`");
}
CSDL::ketNoi()->exec('SET FOREIGN_KEY_CHECKS = 1');
CSDL::caiDat();

$maychu = proc_open([PHP_BINARY, '-S', "127.0.0.1:$cong", dirname(__DIR__) . '/index.php'], [1 => ['file', "$tam/log", 'w'], 2 => ['file', "$tam/log", 'a']], $ong, dirname(__DIR__));
// Gemini giả: ghi lại từng yêu cầu, trả lời theo tiêu đề thư. Không có gì ra khỏi máy này.
file_put_contents("$tam/gemini.php", <<<'E'
<?php
date_default_timezone_set('Asia/Ho_Chi_Minh');
$k = $_SERVER['HTTP_X_GOOG_API_KEY'] ?? '';
$b = json_decode(file_get_contents('php://input'), true);
file_put_contents(__DIR__ . '/gemini.txt', json_encode(['duong' => $_SERVER['REQUEST_URI'], 'khoa' => $k, 'than' => $b], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
header('Content-Type: application/json');
if (!str_starts_with($k, 'khoa-dung')) { http_response_code(400); exit(json_encode(['error' => ['message' => "loi $k", 'details' => [['reason' => 'API_KEY_INVALID']]]])); }
if (is_file(__DIR__ . '/het-tien.txt')) { http_response_code(429); exit('{}'); }
if ($b === null) { exit('{"name":"x"}'); }
$chu = $b['contents'][0]['parts'][0]['text'];
$ngay = fn (int $n): string => date('Y-m-d', strtotime("$n days"));
$vn = fn (int $n): string => date('d/m/Y', strtotime("+$n days"));
$m = fn (array $x): array => $x + ['gio' => null, 'den_ngay' => null, 'den_gio' => null];
if (str_contains($chu, 'GHI CHÚ:')) {
    // Google thật từ chối mẫu có mảng dài.
    if (preg_match('/"maxItems":\d\d/', json_encode($b))) { http_response_code(400); exit('{"error":{"code":400}}'); }
    $x = fn (array $a): array => $a + ['ngay' => null, 'gio' => null, 'den_ngay' => null, 'den_gio' => null, 'du_an' => null, 'quan_trong' => false, 'chua_chac' => ''];
    $tl = str_contains($chu, 'trả lời hỏng') ? 'hỏng' : ['muc' => [
        $x(['cau' => 'Làm dự án Bể nước từ mai đến cuối tháng sau', 'tieu_de' => 'Bể nước', 'loai' => 'du_an', 'ngay' => $ngay(1), 'den_ngay' => $ngay(40)]),
        $x(['cau' => 'họp nhóm bể nước 8h', 'tieu_de' => 'Họp nhóm', 'loai' => 'hop', 'ngay' => $ngay(2), 'gio' => '08:00', 'den_gio' => '09:30', 'du_an' => 'bể nước']),
        $x(['cau' => 'gửi báo cáo gấp', 'tieu_de' => 'Gửi báo cáo', 'loai' => 'thoi_han', 'quan_trong' => true]),
        $x(['cau' => 'Đã chấm bài', 'tieu_de' => 'Chấm bài', 'loai' => 'da_lam']),
        $x(['cau' => 'Câu bịa', 'tieu_de' => 'Bịa', 'loai' => 'hop', 'ngay' => $ngay(3)]),
        $x(['cau' => 'x', 'tieu_de' => 'Loại lạ', 'loai' => 'khong_co'])]];
    exit(json_encode(['candidates' => [['content' => ['parts' => [['text' => is_string($tl) ? $tl : json_encode($tl)]]]]], 'usageMetadata' => ['promptTokenCount' => 9, 'candidatesTokenCount' => 9]]));
}
$tl = ['tom_tat' => 'Tóm tắt thử <b>', 'can_lam' => '', 'nhom' => 'tin', 'muc' => []];
if (str_contains($chu, 'Tiêu đề: Hỏng')) { $tl = 'không phải json'; }
if (str_contains($chu, 'Tiêu đề: Đăng ký đề tài')) {
    $tl = ['tom_tat' => 'Khoa cần danh sách đề tài.', 'can_lam' => 'Gửi danh sách.', 'nhom' => 'han', 'muc' => [
        $m(['cau' => 'Danh sách xin gửi về khoa muộn là ' . $vn(12) . ' lúc 16h', 'loai' => 'thoi_han', 'tieu_de' => 'Gửi danh sách đề tài', 'ngay' => $ngay(12), 'gio' => '16:00']),
        $m(['cau' => 'Câu này không có trong thư', 'loai' => 'hop', 'tieu_de' => 'Bịa', 'ngay' => $ngay(13)]),
        $m(['cau' => 'Danh sách xin gửi về khoa', 'loai' => 'hop', 'tieu_de' => 'Ngày sai', 'ngay' => '2027-02-31']),
        $m(['cau' => 'Danh sách xin gửi về khoa', 'loai' => 'hop', 'tieu_de' => 'Quá khứ', 'ngay' => $ngay(-3)]),
        $m(['cau' => 'Danh sách xin gửi về khoa', 'loai' => 'hop', 'tieu_de' => 'Không nêu ngày', 'ngay' => $ngay(20)])]];
}
if (str_contains($chu, 'Tiêu đề: Mời họp bộ môn')) {
    $tl = ['muc' => [$m(['cau' => 'Họp ngày ' . $vn(6), 'loai' => 'hop', 'tieu_de' => 'Họp bộ môn', 'ngay' => $ngay(6), 'gio' => '09:00', 'den_gio' => '10:30'])], 'nhom' => 'lich'] + $tl;
}
echo json_encode(['candidates' => [['content' => ['parts' => [['text' => is_string($tl) ? $tl : json_encode($tl)]]]]], 'usageMetadata' => ['promptTokenCount' => 1000, 'candidatesTokenCount' => 100]]);
E);
$gemini = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . ($cong + 1), "$tam/gemini.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $ong2);
register_shutdown_function(function () use ($maychu, $gemini, $tam): void {
    proc_terminate($maychu);
    proc_terminate($gemini);
    array_map('unlink', array_merge(glob("$tam/sao-luu/*") ?: [], glob("$tam/*.*") ?: [], glob("$tam/log") ?: []));
    @rmdir("$tam/sao-luu");
    @rmdir($tam);
});
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $cong); $i++) {
    usleep(100000);
}

$cookie = '';
function goi(string $cach, string $duong, ?array $than = null, array $dau = []): array
{
    global $nguon, $cookie;
    $c = curl_init("$nguon/thu-ky/$duong");
    $dauMac = $cach === 'GET' ? [] : ['Origin' => $nguon, 'Content-Type' => 'application/json'];
    $ds = [];
    foreach (array_filter($dau + $dauMac, fn ($v) => $v !== null) as $k => $v) {
        $ds[] = "$k: $v";
    }
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_CUSTOMREQUEST => $cach, CURLOPT_HTTPHEADER => $ds, CURLOPT_PROXY => '', CURLOPT_COOKIE => $cookie]);
    if ($cach !== 'GET') {
        curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($than ?? new stdClass()));
    }
    $tl = (string) curl_exec($c);
    $dai = curl_getinfo($c, CURLINFO_HEADER_SIZE);
    $phanDau = substr($tl, 0, $dai);
    if (preg_match('/^Set-Cookie: (thu_ky_phien=[^;]*)/mi', $phanDau, $m)) {
        $cookie = $m[1];
    }
    $tho = substr($tl, $dai);
    return ['ma' => curl_getinfo($c, CURLINFO_RESPONSE_CODE), 'd' => json_decode($tho, true), 'tho' => $tho, 'dau' => $phanDau];
}
$so = $sai = 0;
function la(string $ten, mixed $can, mixed $co): void
{
    global $so, $sai;
    $so++;
    if ($can !== $co) {
        $sai++;
        echo "SAI  $ten\n     cần: " . json_encode($can, JSON_UNESCAPED_UNICODE) . "\n     có:  " . json_encode($co, JSON_UNESCAPED_UNICODE) . "\n";
    }
}
$cat = fn (?string $s): ?string => $s === null ? null : substr($s, 0, 16);
$homNay = date('Y-m-d');
$ngay = fn (string $s): string => date('Y-m-d', strtotime("$homNay $s"));

// Đăng nhập
la('trang chủ', 200, goi('GET', '')['ma']);
la('CSP có mặt', true, str_contains(goi('GET', '')['dau'], "default-src 'none'"));
foreach (['app/Api.php', 'sql/001-ghi-va-lich.sql', '.git/config', 'config.mau.php', 'assets/../app/Api.php', 'bin/sao-luu.php'] as $t) {
    la("không mở được $t", 404, goi('GET', $t)['ma']);
}
foreach (['GET ngay/' . $homNay, 'GET lich?tu=2026-01-01&den=2026-02-01', 'GET tim', 'GET xuat?dang=json', 'GET muc/1', 'POST ghi', 'POST doan', 'GET loai', 'PATCH muc/1', 'DELETE muc/1'] as $t) {
    [$c, $d] = explode(' ', $t);
    la("chưa đăng nhập: $t", 401, goi($c, "api/$d")['ma']);
}
la('chưa có mật khẩu thì không vào được', 403, goi('POST', 'api/dang-nhap', ['mat_khau' => ''])['ma']);
preg_match('~/dat-mat-khau/([0-9a-f]{64})$~', DangNhap::taoLienKet(1), $m);
la('mật khẩu ngắn', 422, goi('POST', 'api/dat-mat-khau', ['ma' => $m[1], 'mat_khau' => 'ngan'])['ma']);
la('đặt mật khẩu', 200, goi('POST', 'api/dat-mat-khau', ['ma' => $m[1], 'mat_khau' => 'mật khẩu để thử'])['ma']);
la('vào luôn sau khi đặt', true, goi('GET', 'api/toi')['d']['da_dang_nhap']);
la('liên kết chỉ dùng một lần', 410, goi('POST', 'api/dat-mat-khau', ['ma' => $m[1], 'mat_khau' => 'mật khẩu khác nữa'])['ma']);
$giu = $cookie;
$cookie = '';
la('sai mật khẩu', 401, goi('POST', 'api/dang-nhap', ['mat_khau' => 'x'])['ma']);
la('đúng mật khẩu', 200, goi('POST', 'api/dang-nhap', ['mat_khau' => 'mật khẩu để thử'])['ma']);
la('cookie HttpOnly', 1, preg_match('/thu_ky_phien=.*path=\/thu-ky\/;.*HttpOnly; SameSite=Lax/i', goi('POST', 'api/dang-nhap', ['mat_khau' => 'mật khẩu để thử'])['dau']));
la('nguồn lạ', 403, goi('POST', 'api/ghi', ['cau' => 'x'], ['Origin' => 'https://la.example'])['ma']);
la('thiếu nguồn', 403, goi('POST', 'api/ghi', ['cau' => 'x'], ['Origin' => null])['ma']);
la('không phải JSON', 415, goi('POST', 'api/ghi', ['cau' => 'x'], ['Content-Type' => 'text/plain'])['ma']);

// Ghi
$hop = goi('POST', 'api/ghi', ['cau' => 'họp khoa 14h30 ngày mai #kđcl', 'khoa' => '11111111-1111-1111-1111-111111111111'])['d'];
la('ghi họp', ['hop', 'Họp khoa', $ngay('+1 day') . ' 14:30', ['kđcl'], 1], [$hop['loai'], $hop['tieu_de'], $cat($hop['bat_dau']), $hop['nhan'], $hop['phien_ban']]);
la('gửi lại cùng khoá không tạo bản hai', $hop['id'], goi('POST', 'api/ghi', ['cau' => 'họp khoa 14h30 ngày mai #kđcl', 'khoa' => '11111111-1111-1111-1111-111111111111'])['d']['id']);
la('giữ nguyên câu gốc', 'họp khoa 14h30 ngày mai #kđcl', $hop['noi_dung']);
$da = goi('POST', 'api/ghi', ['cau' => 'từ ' . date('d/m/Y', strtotime($ngay('-5 days'))) . ' đến ' . date('d/m/Y', strtotime($ngay('+60 days'))) . ' soạn bài HK2'])['d'];
la('dự án', ['du_an', 'khoang', $ngay('-5 days')], [$da['loai'], $da['dang'], substr((string) $da['bat_dau'], 0, 10)]);
$xong = goi('POST', 'api/ghi', ['cau' => 'soạn xong chương 1 @soan-bai'])['d'];
la('gắn dự án bằng @', [$da['id'], 'Soạn bài HK2', false], [$xong['du_an_id'], $xong['du_an_ten'], $xong['can_xem_lai']]);
la('@ không khớp thì cần xem lại', true, goi('POST', 'api/ghi', ['cau' => 'soạn xong chương 2 @khong-co'])['d']['can_xem_lai']);
$han = goi('POST', 'api/ghi', ['cau' => 'gửi minh chứng', 'sua' => ['loai' => 'thoi_han', 'han' => $ngay('+2 days'), 'ca_ngay' => true]])['d'];
la('sửa ngay lúc ghi', ['thoi_han', $ngay('+2 days') . ' 00:00', false, null], [$han['loai'], $cat($han['han']), $han['can_xem_lai'], $han['bat_dau']]);
la('ghi rỗng', 422, goi('POST', 'api/ghi', ['cau' => "  \n "])['ma']);
la('ngày sai', 422, goi('POST', 'api/ghi', ['cau' => 'x', 'ngay' => '2026-02-30'])['ma']);
la('trường lạ', 422, goi('POST', 'api/ghi', ['cau' => 'x y', 'sua' => ['ghi_chep_id' => 1]])['ma']);
la('lỗi giữa chừng không để lại câu', 0, (int) CSDL::mot('SELECT COUNT(*) n FROM ghi_chep WHERE noi_dung = "x y"')['n']);
la('chữ HTML giữ nguyên là chữ', '<b>đậm</b> đã làm', goi('POST', 'api/ghi', ['cau' => '<b>đậm</b> đã làm'])['d']['noi_dung']);
la('đoán không lưu', 'thoi_han', goi('POST', 'api/doan', ['cau' => 'hạn 30/12 nộp ma trận đề'])['d']['loai']);

// Màn hình ngày, lịch, tìm
$n = goi('GET', "api/ngay/$homNay")['d'];
$id = fn (array $ds): array => array_column($ds, 'id');
la('trong ngày có dự án và việc đã làm', [true, true, false], [in_array($da['id'], $id($n['trong_ngay']), true), in_array($xong['id'], $id($n['trong_ngay']), true), in_array($hop['id'], $id($n['trong_ngay']), true)]);
la('ghi cho ngày khác', true, in_array($hop['id'], $id($n['ghi_cho_ngay_khac']), true));
la('hạn tới', [$han['id']], $id($n['han_toi']));
la('hôm sau có họp', true, in_array($hop['id'], $id(goi('GET', 'api/ngay/' . $ngay('+1 day'))['d']['trong_ngay']), true));
$l = $id(goi('GET', "api/lich?tu=$homNay&den=" . $ngay('+7 days'))['d']);
sort($l);
la('lịch 7 ngày', [$hop['id'], $da['id'], $han['id']], $l);
la('lịch không lấy ngày cuối', [$da['id']], $id(goi('GET', "api/lich?tu=$homNay&den=" . $ngay('+1 day'))['d']));
$tim = fn (string $q): array => $id(goi('GET', 'api/tim?' . $q)['d']['muc']);
la('tìm không dấu', [$hop['id']], $tim('chu=hop+khoa'));
la('tìm theo nhãn', [$hop['id']], $tim('chu=' . urlencode('#kđcl')));
la('tìm dấu % là chữ', [], $tim('chu=' . urlencode('%')));
la('tìm theo loại', [$han['id']], $tim('loai=thoi_han'));
la('tìm theo khoảng ngày', [$han['id']], $tim('loai=thoi_han&tu=' . $ngay('+2 days') . '&den=' . $ngay('+2 days')));
la('dự án đang chạy khớp khoảng ngày', [$da['id']], $tim('loai=du_an&tu=' . $ngay('+30 days')));

// Sửa, hoàn tác, xung đột
$s = goi('PATCH', "api/muc/{$hop['id']}", ['bat_dau' => $ngay('+3 days') . ' 09:00', 'nhan' => ['#moi', 'KĐCL'], 'phien_ban' => 1]);
la('dời lịch', [200, $ngay('+3 days') . ' 09:00', ['kđcl', 'moi'], 2], [$s['ma'], $cat($s['d']['bat_dau']), $s['d']['nhan'], $s['d']['phien_ban']]);
$s = goi('PATCH', "api/muc/{$hop['id']}", ['tieu_de' => 'ghi đè', 'phien_ban' => 1]);
la('máy thứ hai không ghi đè', [409, 'Họp khoa'], [$s['ma'], $s['d']['muc']['tieu_de']]);
la('thiếu phiên bản', 422, goi('PATCH', "api/muc/{$hop['id']}", ['tieu_de' => 'x'])['ma']);
$s = goi('POST', "api/muc/{$hop['id']}/hoan-tac")['d'];
la('hoàn tác', [$ngay('+1 day') . ' 14:30', ['kđcl']], [$cat($s['bat_dau']), $s['nhan']]);
la('hết thứ để hoàn tác', 409, goi('POST', "api/muc/{$hop['id']}/hoan-tac")['ma']);
$s = goi('PATCH', "api/muc/{$hop['id']}", ['loai' => 'thoi_han', 'phien_ban' => $s['phien_ban']])['d'];
la('đổi họp thành hạn giữ ngày giờ', [$ngay('+1 day') . ' 14:30', null], [$cat($s['han']), $s['bat_dau']]);
la('kết thúc trước bắt đầu', 422, goi('PATCH', "api/muc/{$da['id']}", ['ket_thuc' => '2020-01-01', 'phien_ban' => $da['phien_ban']])['ma']);
$s = goi('PATCH', "api/muc/{$han['id']}", ['trang_thai' => 'xong', 'phien_ban' => $han['phien_ban']])['d'];
la('đánh dấu xong', ['xong', true], [$s['trang_thai'], $s['xong_luc'] !== null]);
la('hạn đã xong rời danh sách hạn', false, in_array($han['id'], $id(goi('GET', "api/ngay/$homNay")['d']['han_toi']), true));

// Dự án
$dsDa = array_column(goi('GET', 'api/du-an')['d'], null, 'id');
la('đếm mục của dự án', [1, 0, $homNay], [$dsDa[$da['id']]['so_muc'], $dsDa[$da['id']]['con_mo'], $dsDa[$da['id']]['lan_cuoi']]);
la('mục trong dự án', [$xong['id']], $id(goi('GET', "api/du-an/{$da['id']}")['d']['muc']));
la('mục thường không phải dự án', 404, goi('GET', "api/du-an/{$xong['id']}")['ma']);

// Tổng kết
$t = goi('GET', "api/tong-ket/ngay/$homNay")['d'];
la('nháp tổng kết ngày', [true, true, false], [str_contains($t['nhap'], '- Soạn xong chương 1'), str_contains($t['nhap'], '- Gửi minh chứng'), str_contains($t['nhap'], 'Họp khoa')]);
la('lưu tổng kết', 1, (int) goi('PUT', "api/tong-ket/ngay/$homNay", ['noi_dung' => 'Ngày tốt <b>', 'phien_ban' => 0])['d']['phien_ban']);
la('máy thứ hai không ghi đè tổng kết', [409, 409], [goi('PUT', "api/tong-ket/ngay/$homNay", ['noi_dung' => 'x', 'phien_ban' => 0])['ma'], goi('PUT', "api/tong-ket/ngay/$homNay", ['noi_dung' => 'x', 'phien_ban' => 7])['ma']]);
la('lưu lần hai', 2, (int) goi('PUT', "api/tong-ket/ngay/$homNay", ['noi_dung' => 'Ngày tốt <b>', 'phien_ban' => 1])['d']['phien_ban']);
$t = goi('GET', 'api/tong-ket/tuan/2026-12-27')['d'];
la('tuần tính từ thứ Hai', ['2026-12-21', '2026-12-27'], [$t['tu_ngay'], $t['den_ngay']]);
la('kỳ lạ', 422, goi('GET', "api/tong-ket/nam/$homNay")['ma']);
la('ngày lạ', 422, goi('GET', 'api/tong-ket/ngay/abc')['ma']);
la('dự án mới bắt đầu chưa tính là im lặng', [], goi('GET', "api/tong-ket/tuan/$homNay")['d']['so_lieu']['du_an_im_lang']);
la('không nhắc ghi bù ngày trước khi bắt đầu dùng', [], goi('GET', "api/tong-ket/tuan/$homNay")['d']['so_lieu']['ngay_trong']);
$dauCu = CSDL::mot('SELECT id, luc FROM ghi_chep ORDER BY id LIMIT 1');
CSDL::chay('UPDATE ghi_chep SET luc = luc - INTERVAL 60 DAY WHERE id = ?', [$dauCu['id']]);
la('nhắc ghi bù ngày làm việc bỏ trống', 5, count(goi('GET', 'api/tong-ket/tuan/' . $ngay('-14 days'))['d']['so_lieu']['ngay_trong']));
CSDL::chay('UPDATE ghi_chep SET luc = ? WHERE id = ?', [$dauCu['luc'], $dauCu['id']]);
CSDL::chay('UPDATE muc SET bat_dau = NOW() - INTERVAL 40 DAY WHERE id = ?', [$da['id']]);
CSDL::chay('UPDATE ghi_chep SET ngay = CURDATE() - INTERVAL 20 DAY WHERE id = ?', [$xong['ghi_chep_id']]);
la('dự án im lặng', [$da['id']], $id(goi('GET', "api/tong-ket/tuan/$homNay")['d']['so_lieu']['du_an_im_lang']));

// Lớp chỉ đọc từ Hộp việc
la('chưa có Hộp việc thì lịch vẫn chạy', ['co' => false, 'muc' => []], goi('GET', "api/hop-viec?tu=$homNay&den=" . $ngay('+30 days'))['d']);
$hv = new PDO("sqlite:$tam/hopviec.sqlite");
$hv->exec('PRAGMA journal_mode = WAL; CREATE TABLE projects (id TEXT, name TEXT, due TEXT, status TEXT); CREATE TABLE tasks (id TEXT, project_id TEXT, title TEXT, who TEXT, due TEXT, status TEXT);');
$hv->exec("INSERT INTO projects VALUES ('p1', 'Đề tài', '{$ngay('+5 days')}', 'mo'), ('p2', 'Cũ', '{$ngay('+5 days')}', 'xong')");
$hv->exec("INSERT INTO tasks VALUES ('1', 'p1', 'Soạn đề', 'claude', '{$ngay('+3 days')}', 'moi'), ('2', '', 'Đã xong', 'tuan', '{$ngay('+3 days')}', 'xong'), ('3', '', 'Không hạn', 'tuan', '', 'moi'), ('4', '', 'Ngoài khoảng', 'tuan', '{$ngay('+30 days')}', 'chan')");
$truoc = $hv->query('SELECT group_concat(id || status || due) FROM tasks')->fetchColumn();
$soMuc = (int) CSDL::mot('SELECT COUNT(*) n FROM muc')['n'];
$r = goi('GET', "api/hop-viec?tu=$homNay&den=" . $ngay('+30 days'))['d'];
la('việc có hạn từ Hộp việc', [['viec', 'Soạn đề', $ngay('+3 days'), 'Đề tài'], ['du_an', 'Đề tài', $ngay('+5 days'), '']],
    array_map(fn (array $v): array => [$v['kieu'], $v['tieu_de'], $v['han'], $v['du_an']], $r['muc']));
la('không sinh bản sao, không sửa Hộp việc', [$soMuc, $truoc], [(int) CSDL::mot('SELECT COUNT(*) n FROM muc')['n'], $hv->query('SELECT group_concat(id || status || due) FROM tasks')->fetchColumn()]);
$hv = null;

// Xoá và khôi phục
la('xoá phiên bản cũ', 409, goi('DELETE', "api/muc/{$han['id']}", ['phien_ban' => 1])['ma']);
la('xoá', 200, goi('DELETE', "api/muc/{$han['id']}", ['phien_ban' => $s['phien_ban']])['ma']);
la('đã xoá thì không thấy', 404, goi('GET', "api/muc/{$han['id']}")['ma']);
la('thùng rác', [$han['id']], $id(goi('GET', 'api/thung-rac')['d']));
la('lấy lại từ thùng rác', 200, goi('POST', "api/muc/{$han['id']}/khoi-phuc")['ma']);

// Loại
$loai = goi('POST', 'api/loai', ['ten' => 'Đi công tác', 'dang' => 'khoang', 'mau' => '#123456'])['d'];
la('thêm loại', 'di_cong_tac', end($loai)['ma']);
la('ẩn loại', true, array_column(goi('PATCH', 'api/loai/di_cong_tac', ['an' => true])['d'], 'an', 'ma')['di_cong_tac']);
la('màu sai', 422, goi('POST', 'api/loai', ['ten' => 'x', 'dang' => 'moc', 'mau' => 'red;'])['ma']);

// Xuất, sao lưu, khôi phục
$x = goi('GET', 'api/xuat?dang=html');
la('xuất HTML thoát thẻ', [true, false], [str_contains($x['tho'], '&lt;b&gt;đậm'), str_contains($x['tho'], '<b>đậm')]);
$x = goi('GET', 'api/xuat?dang=json');
la('bản xuất không có mật khẩu và phiên', [17, false], [count($x['d']['bang']), str_contains($x['tho'], 'mat_khau_bam')]);
la('xuất tải về', true, str_contains($x['dau'], 'attachment; filename="thu-ky-'));
$chup = fn (): array => array_map(function (array $b): array { sort($b); return $b; }, SaoLuu::duLieu()['bang']);
$truoc = $chup();
$tep = SaoLuu::taoBan();
la('quyền tệp sao lưu', '0600', substr(sprintf('%o', fileperms($tep)), -4));
goi('DELETE', "api/muc/{$da['id']}");
goi('POST', 'api/ghi', ['cau' => 'câu ghi sau khi sao lưu']);
la('dữ liệu đã khác', false, $truoc == $chup());
SaoLuu::khoiPhuc($tep);
la('khôi phục đúng từng dòng', true, $truoc == $chup());
la('ghi tiếp sau khôi phục', 200, goi('POST', 'api/ghi', ['cau' => 'ghi tiếp'])['ma']);
file_put_contents("$tam/hong.json", '{"kieu":"thu-ky-sao-luu","bang":{"loai":[]}}');
$truoc = $chup();
try {
    SaoLuu::khoiPhuc("$tam/hong.json");
    la('bản hỏng bị từ chối', true, false);
} catch (RuntimeException) {
    la('bản hỏng không làm mất dữ liệu', true, $truoc == $chup());
}
foreach (['20200101-000000', '20200102-000000', '20200103-000000'] as $c) {
    copy($tep, "$tam/sao-luu/thu-ky-$c.json.gz");
}
sleep(1);
SaoLuu::taoBan();
la('chỉ giữ số bản đã định', 2, count(glob("$tam/sao-luu/*.gz")));
CSDL::caiDat();
la('cài lại không mất dữ liệu', true, $truoc == $chup());

// Nhắc qua Google Calendar
$layGoogle = fn (string $k): array => goi('GET', 'api/google/muc', null, ['X-Thu-Ky-Khoa' => $k]);
la('chưa tạo khoá thì không lấy được', 401, $layGoogle('')['ma']);
$g = goi('POST', 'api/google/tao')['d'];
preg_match("/KHOA = '([0-9a-f]{64})'/", $g['tap_lenh'], $m);
$khoaG = $m[1];
la('tập lệnh đã điền địa chỉ', true, str_contains($g['tap_lenh'], "DIA_CHI = '$nguon/thu-ky/api/google/muc'"));
la('khoá không nằm trong bản sao lưu', false, str_contains(SaoLuu::json(), hash('sha256', $khoaG)));
$moiGhi = fn (string $c, array $s = []): array => goi('POST', 'api/ghi', ['cau' => $c, 'sua' => $s])['d'];
$g1 = $moiGhi('họp A 14h30 ngày mai');
$g2 = $moiGhi('nộp B', ['loai' => 'thoi_han', 'han' => $ngay('+10 days'), 'ca_ngay' => true]);
$g3 = $moiGhi('khám bệnh kín 9h ngày mai', ['rieng_tu' => true]);
$g5 = $moiGhi('dự án kín', ['loai' => 'du_an', 'bat_dau' => $ngay('+1 day'), 'ket_thuc' => $ngay('+9 days'), 'rieng_tu' => true]);
$g6 = $moiGhi('họp D 9h ngày mai', ['du_an_id' => $g5['id']]);
$g7 = $moiGhi('dự án dài', ['loai' => 'du_an', 'bat_dau' => $ngay('-3 days'), 'ket_thuc' => $ngay('+20 days')]);
$g4 = $moiGhi('nộp C', ['loai' => 'thoi_han', 'han' => $ngay('+10 days') . ' 17:00', 'ca_ngay' => false]);
$cookieGiu = $cookie;
$cookie = '';
$l = $layGoogle($khoaG);
$cookie = $cookieGiu;
$sk = array_column($l['d']['su_kien'], null, 'ma');
la('họp có giờ', [$ngay('+1 day') . 'T14:30:00+07:00', $ngay('+1 day') . 'T15:30:00+07:00', [30], 'Họp A'],
    [$sk["muc-{$g1['id']}"]['bat_dau'], $sk["muc-{$g1['id']}"]['ket_thuc'], $sk["muc-{$g1['id']}"]['nhac'], $sk["muc-{$g1['id']}"]['tieu_de']]);
la('hạn cả ngày nhắc 8 giờ sáng trước 1 và 3 ngày', [$ngay('+10 days'), $ngay('+11 days'), [960, 3840], 'Hạn: Nộp B'],
    [$sk["muc-{$g2['id']}"]['bat_dau'], $sk["muc-{$g2['id']}"]['ket_thuc'], $sk["muc-{$g2['id']}"]['nhac'], $sk["muc-{$g2['id']}"]['tieu_de']]);
la('hạn có giờ', [30, 1980, 4860], $sk["muc-{$g4['id']}"]['nhac']);
la('mục riêng tư không lộ nội dung', [false, 'Việc riêng'], [str_contains($l['tho'], 'bệnh'), $sk["muc-{$g3['id']}"]['tieu_de']]);
la('tên dự án riêng tư không lộ qua mục con', [false, true], [str_contains($l['tho'], 'kín'), isset($sk["muc-{$g6['id']}"])]);
la('dự án dài chỉ sang ngày kết thúc', [$ngay('+20 days'), $ngay('+21 days'), [960, 3840], 'Kết thúc: Dự án dài'],
    array_map(fn (string $k): mixed => $sk["muc-{$g7['id']}"][$k], ['bat_dau', 'ket_thuc', 'nhac', 'tieu_de']));
la('việc đã làm không sang lịch', false, str_contains($l['tho'], 'Ghi tiếp'));
la('khoá không mở được phần khác', 401, (function () use ($khoaG): int {
    global $cookie;
    [$giu, $cookie] = [$cookie, ''];
    $r = goi('GET', 'api/xuat?dang=json', null, ['X-Thu-Ky-Khoa' => $khoaG])['ma'];
    $cookie = $giu;
    return $r;
})());
goi('PATCH', "api/muc/{$g1['id']}", ['trang_thai' => 'xong', 'phien_ban' => $g1['phien_ban']]);
goi('DELETE', "api/muc/{$g2['id']}");
la('lưu cách nhắc', [45, [2, 7]], (fn (array $n): array => [$n['phut_truoc'], $n['ngay_truoc']])(goi('POST', 'api/google/nhac', ['phut_truoc' => 45, 'ngay_truoc' => [7, 2], 'gio_nhac' => '07:30'])['d']['nhac']));
la('cách nhắc sai', 422, goi('POST', 'api/google/nhac', ['phut_truoc' => 1, 'ngay_truoc' => [1], 'gio_nhac' => '07:30'])['ma']);
$l2 = $layGoogle($khoaG)['d'];
$sk = array_column($l2['su_kien'], null, 'ma');
la('xong thì hết nhắc, xoá thì rời lịch', ['✓ Họp A', [], false], [$sk["muc-{$g1['id']}"]['tieu_de'], $sk["muc-{$g1['id']}"]['nhac'], isset($sk["muc-{$g2['id']}"])]);
la('có đổi thì mã băm đổi', false, $l2['bam'] === $l['d']['bam']);
la('không đổi thì mã băm giữ nguyên', $l2['bam'], $layGoogle($khoaG)['d']['bam']);
la('bản sao lưu cũ thiếu cài đặt vẫn dùng được', 45, (function () use ($tam): int {
    $d = SaoLuu::duLieu();
    unset($d['bang']['cai_dat']);
    file_put_contents("$tam/cu.json", json_encode($d));
    SaoLuu::khoiPhuc("$tam/cu.json");
    return ThuKy\NhacGoogle::cachNhac()['phut_truoc'];
})());
goi('POST', 'api/google/ngat');
la('ngắt thì khoá hết dùng được', 401, $layGoogle($khoaG)['ma']);

// Cố vấn
$rieng = $moiGhi('khám kín', ['rieng_tu' => true]);
$doan = $moiGhi('đọc 3/4 giáo trình');
$conKin = $moiGhi('xong phần mở đầu', ['du_an_id' => $g5['id']]);
$hoi = fn (array $x = []): array => $x + ['co_van' => 'claude', 'vai' => 'co_van', 'cau_hoi' => 'Nên làm gì trước?', 'tu' => $homNay, 'den' => $homNay];
$xem = goi('POST', 'api/co-van/xem-truoc', $hoi())['d'];
la('Claude không nhận mục riêng tư', [false, true, true], [str_contains($xem['van_ban'], 'kín'), str_contains($xem['van_ban'], 'Nên làm gì trước?'), in_array($rieng['id'], $id($xem['rieng_tu']), true)]);
la('tự tích mục riêng tư cho dịch vụ ngoài cũng vô ích', [false, false], array_map(
    fn (string $cv): bool => str_contains(goi('POST', 'api/co-van/xem-truoc', $hoi(['co_van' => $cv, 'vai' => 'giam_sat', 'them_rieng_tu' => [$rieng['id'], $g5['id']]]))['d']['van_ban'], 'kín'), ['claude', 'antigravity']));
la('Ba Sáu: mặc định không, tích mới gửi', [false, true], [str_contains(goi('POST', 'api/co-van/xem-truoc', $hoi(['co_van' => 'ba_sau']))['d']['van_ban'], 'kín'),
    str_contains(goi('POST', 'api/co-van/xem-truoc', $hoi(['co_van' => 'ba_sau', 'them_rieng_tu' => [$rieng['id']]]))['d']['van_ban'], 'Khám kín')]);
la('bỏ từng mục', [true, false], array_map(fn (array $bo): bool => str_contains(goi('POST', 'api/co-van/xem-truoc', $hoi(['bo' => $bo]))['d']['van_ban'], "[{$conKin['id']}]"), [[], [$conKin['id']]]));
la('cố vấn lạ', 422, goi('POST', 'api/co-van/xem-truoc', $hoi(['co_van' => 'khac']))['ma']);
la('chưa xem thì không gửi được', 409, goi('POST', 'api/co-van/gui', $hoi())['ma']);
$sauXem = $moiGhi('ghi thêm sau khi xem');
la('dữ liệu đổi sau khi xem thì phải xem lại', 409, goi('POST', 'api/co-van/gui', $hoi(['bam' => $xem['bam']]))['ma']);
la('đổi người nhận thì phải xem lại', 409, goi('POST', 'api/co-van/gui', $hoi(['co_van' => 'antigravity', 'bam' => goi('POST', 'api/co-van/xem-truoc', $hoi())['d']['bam']]))['ma']);
$guiHoi = function (array $x) use ($hoi): array {
    $g = goi('POST', 'api/co-van/xem-truoc', $hoi($x))['d'];
    $d = goi('POST', 'api/co-van/gui', $hoi($x) + ['bam' => $g['bam']])['d'];
    return $d['hoi'][0] + ['da_xem' => $g['van_ban'], 'tram' => $d['tram']];
};
$h1 = $guiHoi(['vai' => 'xep_loai', 'cau_hoi' => '']);
la('gửi đúng nguyên văn đã xem', ['cho', true, false], [$h1['trang_thai'], $h1['da_xem'] === $h1['du_lieu_gui'], $h1['tram']['dang_noi']]);

$tram = fn (string $k, string $duong, array $than): array => goi('POST', "api/tram/$duong", $than, ['X-Thu-Ky-Khoa' => $k, 'Origin' => null]);
la('chưa có trạm', 401, $tram('', 'lay', [])['ma']);
preg_match("/KHOA = '([0-9a-f]{64})'/", goi('POST', 'api/co-van/tao-tram')['d']['tep'], $m);
$khoaT = $m[1];
$cookieGiu = $cookie;
$cookie = '';
la('khoá Google không dùng được cho trạm', 401, $tram($khoaG, 'lay', [])['ma']);
la('trạm chỉ nhận việc của cố vấn có sẵn', null, $tram($khoaT, 'lay', ['co_san' => ['ba_sau', 'rm -rf']])['d']['viec']);
$v = $tram($khoaT, 'lay', ['co_san' => ['claude', 'ba_sau']])['d']['viec'];
la('trạm nhận đúng việc', [$h1['id'], 'claude', $h1['du_lieu_gui']], [$v['id'], $v['co_van'], $v['noi_dung']]);
la('một việc chỉ giao một lần', null, $tram($khoaT, 'lay', ['co_san' => ['claude']])['d']['viec']);
la('khoá trạm không mở được nhật ký', 401, goi('GET', 'api/co-van', null, ['X-Thu-Ky-Khoa' => $khoaT])['ma']);
$khoiDx = fn (array $dx): string => "Nên xếp lại.\n```json\n" . json_encode(['de_xuat' => $dx]) . "\n```";
la('nộp trả lời', true, $tram($khoaT, 'tra', ['id' => $v['id'], 'ma' => $v['ma'], 'tieu_hao' => ['vao' => 10, 'ra' => 5, 'giay' => 3], 'tra_loi' => $khoiDx([
    ['muc' => $doan['id'], 'thay_doi' => ['loai' => 'thoi_han', 'han' => $ngay('+3 days'), 'rieng_tu' => false], 'ly_do' => 'có hạn'],
    ['muc' => $doan['id'], 'thay_doi' => ['loai' => 'hop']],
    ['muc' => $rieng['id'], 'thay_doi' => ['tieu_de' => 'mục không được gửi']],
    ['muc' => 999999, 'thay_doi' => ['loai' => 'hop']], 'rác',
])])['d']['nhan']);
la('nộp lần hai bị bỏ qua', false, $tram($khoaT, 'tra', ['id' => $v['id'], 'ma' => $v['ma'], 'tra_loi' => 'x'])['d']['nhan']);
$cookie = $cookieGiu;
$c = goi('GET', 'api/co-van')['d'];
$dx = $c['hoi'][0]['de_xuat'];
la('chỉ giữ đề xuất hợp lệ', ['xong', 'Nên xếp lại.', 1, ['loai' => 'thoi_han', 'han' => $ngay('+3 days')], true],
    [$c['hoi'][0]['trang_thai'], $c['hoi'][0]['tra_loi'], count($dx), $dx[0]['thay_doi'], $c['tram']['dang_noi']]);
la('chưa đồng ý thì nhật ký giữ nguyên', 'da_lam', goi('GET', "api/muc/{$doan['id']}")['d']['loai']);
goi('POST', "api/de-xuat/{$dx[0]['id']}", ['dong_y' => true]);
$m = goi('GET', "api/muc/{$doan['id']}")['d'];
la('đồng ý thì đổi', ['thoi_han', $ngay('+3 days') . ' 00:00:00', false], [$m['loai'], $m['han'], $m['can_xem_lai']]);
la('đồng ý hai lần', 409, goi('POST', "api/de-xuat/{$dx[0]['id']}", ['dong_y' => true])['ma']);
la('hoàn tác được', 'da_lam', goi('POST', "api/muc/{$doan['id']}/hoan-tac")['d']['loai']);

$h2 = $guiHoi([]);
$v = $tram($khoaT, 'lay', ['co_san' => ['claude']])['d']['viec'];
goi('PATCH', "api/muc/{$conKin['id']}", ['tieu_de' => 'sửa tay', 'phien_ban' => $conKin['phien_ban']]);
$tram($khoaT, 'tra', ['id' => $v['id'], 'ma' => $v['ma'], 'tra_loi' => $khoiDx([['muc' => $conKin['id'], 'thay_doi' => ['tieu_de' => 'cũ']]])]);
$x = goi('GET', 'api/co-van')['d']['hoi'][0]['de_xuat'][0];
la('mục đã sửa tay thì đề xuất cũ không ghi đè', [409, 'Sửa tay'], [goi('POST', "api/de-xuat/{$x['id']}", ['dong_y' => true])['ma'], ucfirst(goi('GET', "api/muc/{$conKin['id']}")['d']['tieu_de'])]);
la('bỏ đề xuất', 'bo', goi('POST', "api/de-xuat/{$x['id']}", ['dong_y' => false])['d']['hoi'][0]['de_xuat'][0]['trang_thai']);

$h3 = $guiHoi([]);
$v = $tram($khoaT, 'lay', ['co_san' => ['claude']])['d']['viec'];
$dang = ['dang' => ['id' => $v['id'], 'ma' => $v['ma']]];
la('đang làm', false, $tram($khoaT, 'lay', $dang)['d']['huy']);
goi('POST', "api/co-van/{$h3['id']}/huy");
la('huỷ thì trạm được báo', [true, false], [$tram($khoaT, 'lay', $dang)['d']['huy'], $tram($khoaT, 'tra', ['id' => $v['id'], 'ma' => $v['ma'], 'tra_loi' => 'muộn'])['d']['nhan']]);
$h4 = $guiHoi([]);
$tram($khoaT, 'lay', ['co_san' => ['claude']]);
CSDL::chay('UPDATE co_van_hoi SET nhan_luc = NOW() - INTERVAL 12 MINUTE WHERE id = ?', [$h4['id']]);
la('quá hạn thì báo lỗi', 'loi', goi('GET', 'api/co-van')['d']['hoi'][0]['trang_thai']);
CSDL::chay('UPDATE khoa_ngoai SET lan_cuoi = NOW() - INTERVAL 5 MINUTE');
la('máy tắt thì trang báo đúng', false, goi('GET', 'api/co-van/tram')['d']['dang_noi']);
la('xoá câu hỏi', false, in_array($h4['id'], $id(goi('POST', "api/co-van/{$h4['id']}/xoa")['d']['hoi']), true));
$tepCv = SaoLuu::taoBan('-co-van');
$soHoi = (int) CSDL::mot('SELECT COUNT(*) n FROM co_van_hoi')['n'];
CSDL::chay('DELETE FROM co_van_hoi');
SaoLuu::khoiPhuc($tepCv);
la('khôi phục cả câu hỏi và đề xuất', [$soHoi, 2], [(int) CSDL::mot('SELECT COUNT(*) n FROM co_van_hoi')['n'], (int) CSDL::mot('SELECT COUNT(*) n FROM de_xuat')['n']]);

// Sổ nhật ký: mỗi ngày một trang, cố vấn viết hộ, không đè bài người dùng
$so0 = goi('GET', "api/so/$homNay")['d'];
la('trang trống, có dữ liệu để viết', ['', 0, true], [$so0['noi_dung'], $so0['phien_ban'], $so0['co_gi_viet']]);
la('ngày không có gì thì không nhờ', [422, 422], [goi('POST', 'api/so/2031-03-03/nho', ['co_van' => 'ba_sau'])['ma'], goi('POST', "api/so/$homNay/nho", ['co_van' => 'claude'])['ma']]);
goi('PUT', "api/tong-ket/ngay/$homNay", ['noi_dung' => 'Lời tổng kết để thử', 'phien_ban' => goi('GET', "api/tong-ket/ngay/$homNay")['d']['phien_ban']]);
$nho = fn (string $ai, array $them = []): array => goi('POST', "api/so/$homNay/nho", ['co_van' => $ai, 'them_rieng_tu' => $them]);
$guiSo = fn (): array => CSDL::mot('SELECT * FROM co_van_hoi WHERE vai = "nhat_ky" ORDER BY id DESC LIMIT 1');
$nho('antigravity', [$rieng['id'], $g5['id']]);
la('Anti không nhận mục riêng tư, dự án riêng tư hay tổng kết', [false, false, true], [str_contains(mb_strtolower($guiSo()['du_lieu_gui']), 'kín'), str_contains($guiSo()['du_lieu_gui'], 'Lời tổng kết'), str_contains($guiSo()['du_lieu_gui'], 'phần mở đầu')]);
$nho('ba_sau');
la('Ba Sáu: mục riêng tư phải tích mới gửi', [false, true], [str_contains($guiSo()['du_lieu_gui'], 'Khám kín'), str_contains($guiSo()['du_lieu_gui'], 'Lời tổng kết')]);
$nho('ba_sau', [$rieng['id']]);
la('bấm lại thì thay việc cũ', [true, 1], [str_contains($guiSo()['du_lieu_gui'], 'Khám kín'), (int) CSDL::mot('SELECT COUNT(*) n FROM co_van_hoi WHERE vai = "nhat_ky" AND co_van = "ba_sau" AND trang_thai = "cho"')['n']]);
$viet = function (string $ai, string $bai) use ($tram, $khoaT): bool {
    $v = $tram($khoaT, 'lay', ['co_san' => [$ai]])['d']['viec'];
    return $tram($khoaT, 'tra', ['id' => $v['id'], 'ma' => $v['ma'], 'tra_loi' => $bai])['d']['nhan'];
};
$xemSo = fn (): array => goi('GET', "api/so/$homNay")['d'];
$viet('ba_sau', "```\n# Hôm nay\n\n\n\nTôi viết **bài**.\n```");
$s = $xemSo();
la('bài vào sổ, bỏ dấu Markdown', ["Hôm nay\n\nTôi viết bài.", 'ba_sau', false, null], [$s['noi_dung'], $s['nguoi_viet'], $s['da_sua'], $s['nhap']]);
$nho('ba_sau');
$viet('ba_sau', 'Bài hai.');
la('viết lại bài chưa sửa thì thay', 'Bài hai.', $xemSo()['noi_dung']);
$viet('antigravity', 'Bài của Anti.');
$s = $xemSo();
la('bài cố vấn khác nằm riêng chờ chọn', ['Bài hai.', 'Bài của Anti.', 'antigravity'], [$s['noi_dung'], $s['nhap']['noi_dung'], $s['nhap']['cua']]);
$s = goi('POST', "api/so/$homNay/nhap", ['dung' => true, 'phien_ban' => $s['phien_ban']])['d'];
la('chọn bản mới', ['Bài của Anti.', 'antigravity', null], [$s['noi_dung'], $s['nguoi_viet'], $s['nhap']]);
la('sửa tay, bản cũ bị từ chối', [200, 409], [goi('PUT', "api/so/$homNay", ['noi_dung' => 'Tôi đã sửa.', 'phien_ban' => $s['phien_ban']])['ma'], goi('PUT', "api/so/$homNay", ['noi_dung' => 'cũ', 'phien_ban' => $s['phien_ban']])['ma']]);
$nho('antigravity');
$viet('antigravity', 'Viết lại.');
$s = $xemSo();
la('viết lại không đè bài đã sửa tay', ['Tôi đã sửa.', true, 'Viết lại.'], [$s['noi_dung'], $s['da_sua'], $s['nhap']['noi_dung']]);
$s = goi('POST', "api/so/$homNay/nhap", ['dung' => false, 'phien_ban' => $s['phien_ban']])['d'];
la('giữ bài đang có', ['Tôi đã sửa.', null, [$homNay]], [$s['noi_dung'], $s['nhap'], array_column($s['muc_luc'], 'ngay')]);
$nho('ba_sau');
$viet('ba_sau', "``` \n```");
la('bài rỗng là lỗi, trang giữ nguyên', ['loi', 'Tôi đã sửa.', null], [$xemSo()['viec']['ba_sau']['trang_thai'], $xemSo()['noi_dung'], $xemSo()['nhap']]);
$tepSo = SaoLuu::taoBan('-so');
CSDL::chay('DELETE FROM nhat_ky');
SaoLuu::khoiPhuc($tepSo);
la('sổ nằm trong bản sao lưu và bản xuất', ['Tôi đã sửa.', true], [$xemSo()['noi_dung'], str_contains(SaoLuu::html(), 'Tôi đã sửa.')]);

// Tệp đính kèm thư trường: tập lệnh thư gửi lên, trạm lấy về
preg_match("/KHOA = '([0-9a-f]{64})'/", goi('POST', 'api/thu/tao')['d']['tap_lenh'], $m);
$khoaDk = $m[1];
$napDk = fn (array $d): array => goi('POST', 'api/thu/nap', $d, ['X-Thu-Ky-Khoa' => $khoaDk, 'Origin' => null]);
$guiTep = function (int $id, string $than, string $k) use ($nguon): int {
    $c = stream_context_create(['http' => ['method' => 'POST', 'header' => "Content-Type: application/octet-stream\r\nX-Thu-Ky-Khoa: $k", 'content' => $than, 'ignore_errors' => true]]);
    $r = file_get_contents("$nguon/thu-ky/api/thu/tep?id=$id", false, $c);
    return preg_match('~ 200 ~', $http_response_header[0]) ? (int) json_decode($r, true)['nhan'] : (int) substr($http_response_header[0], 9, 3);
};
$napDk(['kieu' => 'ngay', 'den' => time(), 'thu' => [], 'xong' => true]);
la('trạm chưa chạy bản mới thì chưa xin tệp', null, $napDk(['hoi' => true, 'tep' => true])['d']['viec']);
preg_match("/KHOA = '([0-9a-f]{64})'/", goi('POST', 'api/co-van/tao-tram')['d']['tep'], $m);
$khoaDkT = $m[1];
$tram($khoaDkT, 'lay', ['co_san' => [], 'tep' => ['loi' => '']]);
la('tập lệnh bản cũ không được giao việc lạ', null, $napDk(['hoi' => true])['d']['viec']);
$vdk = $napDk(['hoi' => true, 'tep' => true])['d']['viec'];
la('đọc danh mục từ 01/11/2026', ['danh_muc', strtotime('2026-11-01')], [$vdk['kieu'], $vdk['tu']]);
$tepM = fn (string $ma, string $phan, string $ten, array $x = []): array => $x + ['ma' => $ma, 'luong' => 'l1', 'luc' => strtotime('2026-11-20 09:00') * 1000, 'nguoi_gui' => 'Khoa <k@x.vn>', 'tieu_de' => 'Mời họp', 'phan' => $phan, 'ten' => $ten, 'co' => 5];
$dmTep = [$tepM('m1', '1', '../Thư mời.pdf'), $tepM('m1', '2', 'a.docx'), $tepM('m2', '1', 'hỏng.pdf', ['luc' => strtotime('2026-11-21 09:00') * 1000]), $tepM('m3', '1', 'to.zip', ['co' => 40000000])];
la('ghi danh mục, gửi lại không trùng', [4, 0], [$napDk(['kieu' => 'danh_muc', 'den' => time(), 'xong' => true, 'tep' => $dmTep])['d']['moi'], $napDk(['kieu' => 'danh_muc', 'den' => time(), 'xong' => true, 'tep' => $dmTep])['d']['moi']]);
la('danh mục sai bị từ chối', 422, $napDk(['kieu' => 'danh_muc', 'den' => time(), 'tep' => [$tepM('m 1', '1', 'x')]])['ma']);
$xin = $napDk(['hoi' => true, 'tep' => true])['d']['viec'];
la('xin nội dung, bỏ tệp quá lớn', ['tep', ['m1', 'm1', 'm2']], [$xin['kieu'], array_column($xin['tep'], 'ma')]);
[$t1Dk, $t2Dk, $t3Dk] = array_column($xin['tep'], 'id');
la('nhận tệp nhị phân; khoá sai hoặc tệp không xin thì không', [1, 1, 401, 0], [$guiTep($t1Dk, "PDF\0\xff", $khoaDk), $guiTep($t2Dk, 'docx', $khoaDk), $guiTep($t3Dk, 'x', $khoaDkT), $guiTep(9999, 'x', $khoaDk)]);
for ($i = 0; $i < 3; $i++) {
    $napDk(['kieu' => 'tep_hong', 'id' => $t3Dk, 'loi' => 'Tệp rỗng.']);
}
la('tệp hỏng ba lần thì thôi', null, $napDk(['hoi' => true, 'tep' => true])['d']['viec']);
la('khoá thư không lấy được tệp ra', 401, $tram($khoaDk, 'tep', ['id' => $t1Dk])['ma']);

// Trạm thật (Python) với cố vấn giả
$h5 = $guiHoi(['co_van' => 'ba_sau']);
file_put_contents("$tam/tram.py", goi('POST', 'api/co-van/tao-tram')['d']['tep']);
exec('NO_PROXY=127.0.0.1 no_proxy=127.0.0.1 python3 ' . escapeshellarg(__DIR__ . '/tram.py') . ' ' . escapeshellarg("$tam/tram.py") . ' 2>&1', $ra, $maTram);
la('trạm Python: ' . ($maTram === 0 ? 'đạt' : implode("\n", $ra)), 0, $maTram);
$dk = goi('GET', 'api/thu/dinh-kem')['d'];
la('tệp đã về máy nhà, bản tạm đã xoá', [2, 0, 2, []], [$dk['xong'], $dk['cho'], $dk['loi'], glob("$tam/tep/*")]);
la('đặt thư mục', [200, 422, 422, 422], array_map(fn (string $t): int => goi('POST', 'api/thu/dinh-kem', ['bat' => true, 'tu' => '2026-11-01', 'thu_muc' => $t])['ma'], ['D:\\2026-Lich', 'D:\\a\\..\\b', '\\\\may\\x', "D:\\a\nb"]));
$cacTep = CSDL::tatCa('SELECT * FROM tep_thu');
goi('POST', 'api/thu/ngat');
CSDL::chay('DELETE FROM cai_dat WHERE khoa = "thu"');
la('trả lời của trạm lên trang', ['xong', 'Xin chào'], (fn (array $h): array => [$h['trang_thai'], $h['tra_loi']])(goi('GET', 'api/co-van')['d']['hoi'][0]));
la('khoá trạm cũ mất hiệu lực', 401, $tram($khoaT, 'lay', [])['ma']);

// Điền sẵn từ Hộp việc và OPPM
$hv = new PDO("sqlite:$tam/hopviec.sqlite");
$hv->exec('DROP TABLE projects; DROP TABLE tasks; CREATE TABLE projects (id TEXT, name TEXT, due TEXT, status TEXT, created_at TEXT); CREATE TABLE tasks (id TEXT, project_id TEXT, title TEXT, who TEXT, due TEXT, status TEXT); CREATE TABLE oppm (project_id TEXT, plan TEXT)');
$hv->exec("INSERT INTO projects VALUES ('p1', 'Đề tài gỗ', '2027-02-28', 'mo', '2026-12-20 08:00:00'), ('p2', 'Xong rồi', '2026-12-01', 'xong', '2026-11-01'), ('p3', 'Không hạn', '', 'mo', '2026-11-01')");
$hv->exec("INSERT INTO tasks VALUES ('t1', 'p1', 'Cắt thử', 'tuan', '2027-01-06', 'moi'), ('t2', 'p1', 'Đã xong từ trước', 'tuan', '2026-12-10', 'xong'), ('t3', '', 'Việc lẻ', 'claude', '2027-01-07', 'chan'), ('t4', '', 'Hạn lạ', 'claude', '2027-01-07 10:00', 'moi')");
$plan = ['start' => '2026-12-28', 'weeks' => 9, 'rows' => [
    ['id' => 'r1', 'title' => 'Bộ mẫu', 'weeks' => [1, 2, 3], 'milestones' => [['week' => 2, 'label' => 'trùng việc']], 'taskIds' => ['t1'], 'done' => false],
    ['id' => 'r2', 'title' => 'Hồ sơ', 'weeks' => [2], 'milestones' => [['week' => 2, 'label' => '05→08/01']], 'taskIds' => [], 'done' => false],
    ['id' => 'r3', 'title' => 'Nộp', 'weeks' => [], 'milestones' => [['week' => 9, 'label' => 'nghiệm thu']], 'taskIds' => ['t2'], 'done' => false],
]];
$luuPlan = function () use ($hv, &$plan): void {
    $hv->exec('DELETE FROM oppm');
    $hv->prepare('INSERT INTO oppm VALUES (?, ?)')->execute(['p1', json_encode($plan)]);
};
$luuPlan();
$muc = function (string $ma): ?array {
    $n = CSDL::mot('SELECT muc_id FROM nguon_muc WHERE ma = ?', [$ma]);
    return $n === null || $n['muc_id'] === null ? null : goi('GET', "api/muc/{$n['muc_id']}")['d'];
};
la('điền lần đầu', [6, 0, 0], array_values(array_slice(goi('POST', 'api/dien-hop-viec')['d'], 0, 3)));
la('điền lại không trùng', [0, 0, 0], array_values(array_slice(goi('POST', 'api/dien-hop-viec')['d'], 0, 3)));
$m = $muc('da:p1');
la('dự án bắt đầu theo OPPM', ['du_an', '2026-12-28', '2027-02-28'], [$m['loai'], substr($m['bat_dau'], 0, 10), substr($m['ket_thuc'], 0, 10)]);
la('việc gắn đúng dự án', ['Đề tài gỗ', '2027-01-06', 'hop_viec'], [$muc('viec:t1')['du_an_ten'], substr($muc('viec:t1')['han'], 0, 10), $muc('viec:t1')['nguon']]);
la('không chép việc đã xong, dự án đóng, hạn sai dạng, mốc trùng việc', [null, null, null, null], [$muc('viec:t2'), $muc('da:p2'), $muc('viec:t4'), $muc('oppm:p1:r1:moc2')]);
$m = $muc('oppm:p1:r1');
la('dòng OPPM kéo qua các tuần', ['ke_hoach', '2026-12-28', '2027-01-17'], [$m['loai'], substr($m['bat_dau'], 0, 10), substr($m['ket_thuc'], 0, 10)]);
la('mốc OPPM lấy ngày trong nhãn', ['Hồ sơ', '2027-01-08 00:00:00', null], [$muc('oppm:p1:r2:moc2')['tieu_de'], $muc('oppm:p1:r2:moc2')['han'], $muc('oppm:p1:r2')]);
la('mốc không có ngày thì cuối tuần đó, dòng xong thì xong', ['Nộp: nghiệm thu', '2027-02-28 00:00:00', 'xong'], [$muc('oppm:p1:r3:moc9')['tieu_de'], $muc('oppm:p1:r3:moc9')['han'], $muc('oppm:p1:r3:moc9')['trang_thai']]);
la('mục đã điền không hiện thêm bản chỉ đọc', [], goi('GET', 'api/hop-viec?tu=2026-12-01&den=2027-06-01')['d']['muc']);
la('phần điền sẵn không tính là đã ghi trong dự án', null, array_column(goi('GET', 'api/du-an')['d'], 'lan_cuoi', 'id')[$muc('da:p1')['id']]);

$t1 = $muc('viec:t1');
goi('PATCH', "api/muc/{$t1['id']}", ['tieu_de' => 'Cắt thử tại xưởng', 'phien_ban' => $t1['phien_ban']]);
goi('DELETE', 'api/muc/' . $muc('viec:t3')['id']);
$hv->exec("UPDATE tasks SET title = 'Cắt thử lần 2', due = '2027-01-09' WHERE id = 't1'; UPDATE tasks SET title = 'Việc lẻ đổi tên' WHERE id = 't3'; UPDATE projects SET name = 'Đề tài gỗ 2027' WHERE id = 'p1'");
$plan['rows'][0]['weeks'] = [2, 3];
array_splice($plan['rows'], 1, 1);
$luuPlan();
$r = goi('POST', 'api/dien-hop-viec')['d'];
$t1 = $muc('viec:t1');
la('giữ tên đã sửa, ngày chưa sửa thì theo nguồn', ['Cắt thử tại xưởng', '2027-01-09 00:00:00'], [$t1['tieu_de'], $t1['han']]);
la('mục chưa sửa thì theo nguồn', ['Đề tài gỗ 2027', '2027-01-04 00:00:00'], [$muc('da:p1')['tieu_de'], $muc('oppm:p1:r1')['bat_dau']]);
la('dòng OPPM bị bỏ thì mục chưa sửa cũng bỏ', [null, true], [$muc('oppm:p1:r2:moc2'), $r['bo'] >= 1]);
CSDL::chay('UPDATE muc SET xoa_luc = NOW() - INTERVAL 40 DAY WHERE id = (SELECT muc_id FROM nguon_muc WHERE ma = "viec:t3")');
ThuKy\KhoMuc::donThungRac();
goi('POST', 'api/dien-hop-viec');
la('mục đã xoá không quay lại, kể cả khi thùng rác đã dọn', null, $muc('viec:t3'));
$hv->exec("UPDATE tasks SET status = 'xong' WHERE id = 't1'; UPDATE projects SET due = '' WHERE id = 'p1'; DELETE FROM oppm");
goi('POST', 'api/dien-hop-viec');
la('việc xong bên kia thì xong bên này', 'xong', $muc('viec:t1')['trang_thai']);
$soMuc = (int) CSDL::mot('SELECT COUNT(*) n FROM muc')['n'];
rename("$tam/hopviec.sqlite", "$tam/an.sqlite");
la('không đọc được Hộp việc thì không mất gì', [503, $soMuc], [goi('POST', 'api/dien-hop-viec')['ma'], (int) CSDL::mot('SELECT COUNT(*) n FROM muc')['n']]);
rename("$tam/an.sqlite", "$tam/hopviec.sqlite");
$hv->exec("INSERT INTO tasks VALUES ('t9', '', 'Mới', 'tuan', '2027-01-20', 'moi')");
goi('POST', 'api/dien-hop-viec');
goi('POST', 'api/dien-hop-viec/go');
la('gỡ thì giữ mục đã sửa', [null, 'Cắt thử tại xưởng', null], [$muc('viec:t9'), $muc('viec:t1')['tieu_de'], goi('GET', 'api/dien-hop-viec')['d']['lan_cuoi']]);
$hv = null;

// Chép từ Google Calendar
preg_match("/KHOA = '([0-9a-f]{64})'/", goi('POST', 'api/google/tao')['d']['tap_lenh'], $m);
$khoaG = $m[1];
$nap = fn (array $d, ?string $k = null): array => goi('POST', 'api/google/su-kien', $d, ['X-Thu-Ky-Khoa' => $k ?? $khoaG, 'Origin' => null]);
$cacLich = [['id' => 'day@x', 'ten' => 'giang day'], ['id' => 'nha@x', 'ten' => 'Gia đình']];
$sk = fn (string $ma, string $lich, array $x = []): array => $x + ['ma' => $ma, 'lich' => $lich, 'tieu_de' => "SK $ma", 'ca_ngay' => false, 'bat_dau' => '2027-01-05 07:30', 'ket_thuc' => '2027-01-05 09:30', 'noi' => 'NVC'];
$goiG = fn (array $ds): array => ['lich' => $cacLich, 'tu' => '2026-12-01', 'den' => '2027-06-01', 'su_kien' => $ds];
la('khoá sai', 401, $nap([], 'sai')['ma']);
$nap(['lich' => $cacLich]);
la('chưa chọn lịch nào', [$cacLich, []], (fn (array $l): array => [$l['ds'], $l['chon']])(goi('GET', 'api/google')['d']['lich']));
goi('POST', 'api/google/lich', ['chon' => ['day@x', 'la@x']]);
la('tập lệnh biết lịch đã chọn', ['day@x'], $layGoogle($khoaG)['d']['lich_chep']);
la('chỉ nhận lịch đã chọn', 2, $nap($goiG([$sk('a', 'day@x'), $sk('b', 'day@x', ['ca_ngay' => true, 'bat_dau' => '2027-01-06', 'ket_thuc' => '2027-01-07']), $sk('c', 'nha@x')]))['d']['them']);
$a = $muc(sha1("day@x\na"));
la('sự kiện chép đúng giờ', ['su_kien', 'SK a', '2027-01-05 07:30:00', '2027-01-05 09:30:00', 'google', true], [$a['loai'], $a['tieu_de'], $a['bat_dau'], $a['ket_thuc'], $a['nguon'], str_contains($a['noi_dung'], 'lịch giang day')]);
la('không gửi ngược sang Google', false, str_contains($layGoogle($khoaG)['tho'], 'SK a'));
goi('PATCH', "api/muc/{$a['id']}", ['loai' => 'hop', 'phien_ban' => $a['phien_ban']]);
$r = $nap($goiG([$sk('a', 'day@x', ['tieu_de' => 'Đổi tên'])]))['d'];
la('sửa ở đây giữ, đổi ở Google theo, huỷ ở Google thì bỏ', ['hop', 'Đổi tên', null, 1], [$muc(sha1("day@x\na"))['loai'], $muc(sha1("day@x\na"))['tieu_de'], $muc(sha1("day@x\nb")), $r['bo']]);
$nap($goiG([$sk('a', 'day@x'), $sk('cu', 'day@x', ['bat_dau' => '2026-12-02 08:00', 'ket_thuc' => '2026-12-02 09:00'])]));
$nap(['tu' => '2026-12-10'] + $goiG([$sk('a', 'day@x')]));
la('sự kiện đã qua khỏi khoảng đọc thì ở lại', 'SK cu', $muc(sha1("day@x\ncu"))['tieu_de']);
la('sự kiện hỏng bị từ chối cả lượt', 422, $nap($goiG([$sk('a', 'day@x', ['bat_dau' => 'x'])]))['ma']);
goi('POST', 'api/google/lich', ['chon' => []]);
$nap($goiG([]));
la('bỏ chọn thì gỡ phần chưa sửa', [null, 'hop'], [$muc(sha1("day@x\ncu")), $muc(sha1("day@x\na"))['loai']]);
goi('POST', 'api/google/ngat');

// Thư nhắc qua Gmail
$nhacLuc = fn (string $gio): array => array_column(ThuKy\ThuNhac::denGio('https://x/', strtotime($gio)), null, 'ma');
CSDL::giaoDich(function () use ($nhacLuc, $homNay, $ngay): void {
    CSDL::chay('DELETE FROM muc');
    la('không có việc thì không gửi', [[], []], [$nhacLuc('06:35'), $nhacLuc('18:05')]);
    $them = fn (array $m): int => ThuKy\KhoMuc::themSan($m + ['bat_dau' => null, 'ket_thuc' => null, 'han' => null, 'ca_ngay' => false, 'trang_thai' => 'mo', 'du_an_id' => null], '');
    $them(['loai' => 'hop', 'tieu_de' => 'Họp nhắc', 'bat_dau' => "$homNay 14:30:00"]);
    $them(['loai' => 'hop', 'tieu_de' => 'Họp xong', 'bat_dau' => "$homNay 08:00:00", 'trang_thai' => 'xong']);
    $them(['loai' => 'thoi_han', 'tieu_de' => 'Nộp mai', 'han' => $ngay('+1 day') . ' 17:00:00']);
    $them(['loai' => 'thoi_han', 'tieu_de' => 'Trễ', 'han' => $ngay('-2 days') . ' 00:00:00', 'ca_ngay' => true]);
    $kin = $them(['loai' => 'thoi_han', 'tieu_de' => 'chuyện kín', 'han' => $ngay('+1 day') . ' 00:00:00', 'ca_ngay' => true]);
    CSDL::chay('UPDATE muc SET rieng_tu = 1 WHERE id = ?', [$kin]);
    $s = $nhacLuc('06:35');
    la('thư sáng', ["sang:$homNay", true, true, true, false, false], [array_key_first($s), str_ends_with($s["sang:$homNay"]['tieu_de'], ': 1 việc, 1 quá hạn'),
        str_contains($s["sang:$homNay"]['noi_dung'], "Hôm nay\n- 14:30, Họp nhắc\n"), str_contains($s["sang:$homNay"]['noi_dung'], 'Việc riêng'), str_contains($s["sang:$homNay"]['noi_dung'], 'kín'), str_contains($s["sang:$homNay"]['noi_dung'], 'Họp xong')]);
    $t = $nhacLuc('18:05');
    la('thư hạn ngày mai', ["han:$homNay", true, false], [array_key_first($t), str_contains($t["han:$homNay"]['noi_dung'], '- 17:00, Nộp mai'), str_contains($t["han:$homNay"]['noi_dung'], 'Trễ')]);
    la('chưa tới giờ hoặc trễ quá thì thôi', [[], []], [$nhacLuc('06:20'), $nhacLuc('13:00')]);
    ThuKy\ThuNhac::dat(['sang' => false, 'gio_sang' => '06:30', 'han' => true, 'gio_han' => '18:00']);
    la('tắt được', [], $nhacLuc('06:35'));
    CSDL::ketNoi()->rollBack();
    CSDL::ketNoi()->beginTransaction();
});
la('lưu cách gửi thư nhắc', [200, 422, '07:15'], [goi('POST', 'api/google/thu-nhac', ['sang' => true, 'gio_sang' => '07:15', 'han' => false, 'gio_han' => '18:00'])['ma'], goi('POST', 'api/google/thu-nhac', ['sang' => true])['ma'], goi('GET', 'api/google')['d']['thu_nhac']['gio_sang']]);

// Thư trường
la('chưa nối', [false, 0, '23:59'], (fn (array $d): array => [$d['da_tao'], $d['so_thu'], $d['gio']])(goi('GET', 'api/thu')['d']));
$tl = goi('POST', 'api/thu/tao')['d'];
preg_match("/KHOA = '([0-9a-f]{64})'/", $tl['tap_lenh'], $m);
$khoaTh = $m[1];
la('tập lệnh thư chỉ xin quyền đọc', [true, 1], [str_contains($tl['tap_lenh'], "$nguon/thu-ky/api/thu/nap"), preg_match_all('~auth/gmail[.\w]*|mail\.google\.com~', $tl['ke_khai'], $m) && $m[0] === ['auth/gmail.readonly'] ? 1 : 0]);
$nap = fn (array $d, ?string $k = null): array => goi('POST', 'api/thu/nap', $d, ['X-Thu-Ky-Khoa' => $k ?? $khoaTh, 'Origin' => null]);
la('khoá Google không nạp được thư', [401, 401], [$nap(['hoi' => true], $khoaG)['ma'], $nap(['hoi' => true], '')['ma']]);
la('khoá thư không đọc được nhật ký hay lịch', [401, 401], [(function () use ($khoaTh) { global $cookie; $g = $cookie; $cookie = ''; $r = goi('GET', 'api/thu', null, ['X-Thu-Ky-Khoa' => $khoaTh])['ma']; $cookie = $g; return $r; })(), $layGoogle($khoaTh)['ma']]);
$v = $nap(['hoi' => true, 'hop_thu' => 'thu@x.vn'])['d']['viec'];
la('lần đầu lấy 7 ngày', ['ngay', true], [$v['kieu'], abs(time() - 7 * 86400 - 7200 - $v['tu']) < 5]);
$lucT = (time() - 60) * 1000;
$vn = fn (int $them): string => date('d/m/Y', strtotime("+$them days"));
$thuM = fn (string $ma, string $td, string $html, array $x = []): array => $x + ['ma' => $ma, 'luong' => "l$ma", 'luc' => $lucT, 'nguoi_gui' => '"Phòng ĐT" <pdt@x.vn>', 'nguoi_nhan' => 'thu@x.vn', 'tieu_de' => $td, 'html' => $html, 'chu' => '', 'dinh_kem' => [], 'da_gui' => false, 'quang_cao' => false];
$lo = [$thuM('t1', 'Mời họp khoa', '<p>Thời gian: <b>8h30</b> ngày ' . $vn(5) . '</p>', ['dinh_kem' => ['moi.pdf']]), $thuM('t2', 'Nộp minh chứng', 'Hạn chót: ' . $vn(9)), $thuM('t3', 'Em gửi bài', 'hạn nộp ' . $vn(3), ['da_gui' => true]),
    $thuM('t4', 'Giảm giá', 'Hạn cuối ' . $vn(2), ['quang_cao' => true]), $thuM('t5', "Re: Mời họp khoa", 'Họp ngày ' . $vn(5) . ' nhé', ['luong' => 'lt1'])];
la('nạp thư', [true, 5], (fn (array $d): array => [$d['tiep'], $d['moi']])($nap(['kieu' => 'ngay', 'den' => $v['den'], 'thu' => $lo, 'xong' => true])['d']));
la('hôm nay lấy rồi thì thôi', null, $nap(['hoi' => true])['d']['viec']);
la('nạp lại không trùng', 0, $nap(['kieu' => 'ngay', 'den' => $v['den'], 'thu' => $lo, 'xong' => true])['d']['moi']);
$ngayThu = goi('GET', 'api/ngay/' . date('Y-m-d', intdiv($lucT, 1000)))['d'];
$t1 = array_column($ngayThu['thu'], null, 'ma')['t1'];
la('thư trong trang của ngày', [5, 'lich', 'Phòng ĐT', "Thời gian: **8h30** ngày " . $vn(5), 'moi.pdf', true], [count($ngayThu['thu']), $t1['nhom'], $t1['nguoi'], $t1['noi_dung'], $t1['dinh_kem'], str_ends_with($t1['duong_dan'], '?authuser=thu%40x.vn#all/lt1')]);
$tuThu = array_values(array_filter($ngayThu['can_xem_lai'], fn (array $m): bool => $m['nguon'] === 'thu'));
usort($tuThu, fn (array $a, array $b): int => strcmp($a['tieu_de'], $b['tieu_de']));
la('hạn và lịch thành mục chờ xem lại, thư đã gửi và quảng cáo thì không', [['hop', 'Mời họp khoa', $ngay('+5 days') . ' 08:30:00'], ['thoi_han', 'Nộp minh chứng', $ngay('+9 days') . ' 00:00:00']],
    array_map(fn (array $m): array => [$m['loai'], $m['tieu_de'], $m['han'] ?? $m['bat_dau']], $tuThu));
la('mục từ thư sang Google', true, str_contains($layGoogle((function () { preg_match("/KHOA = '([0-9a-f]{64})'/", goi('POST', 'api/google/tao')['d']['tap_lenh'], $m); return $m[1]; })())['tho'], 'Nộp minh chứng'));
goi('POST', 'api/thu/gio', ['gio' => date('H:i', time() - 60)]);
CSDL::chay('UPDATE cai_dat SET gia_tri = JSON_SET(gia_tri, "$.ngay_xong", ?) WHERE khoa = "thu"', [time() - 7200]);
$v = $nap(['hoi' => true])['d']['viec'];
la('qua giờ hẹn thì lấy tiếp từ lần trước, lùi 2 giờ', ['ngay', true], [$v['kieu'], abs(time() - 14400 - $v['tu']) < 5]);
$nap(['kieu' => 'ngay', 'den' => $v['den'], 'thu' => [$thuM('t6', 'x', 'y')], 'xong' => false]);
la('đứt giữa chừng thì làm tiếp từ thư cuối', intdiv($lucT, 1000) - 7200, $nap(['hoi' => true])['d']['viec']['tu']);
$nap(['kieu' => 'ngay', 'den' => $v['den'], 'thu' => [], 'xong' => true]);
la('giờ sai', 422, goi('POST', 'api/thu/gio', ['gio' => '25:00'])['ma']);
la('chưa bấm thì không nhận thư 1 năm', false, $nap(['kieu' => 'nam', 'den' => time(), 'thu' => [$thuM('n0', 'x', 'y')], 'xong' => false])['d']['tiep']);
goi('POST', 'api/thu/nam', ['lay' => true]);
$v = $nap(['hoi' => true])['d']['viec'];
la('bấm nút thì lấy 12 tháng', ['nam', date('Y-m-d', strtotime('-12 months'))], [$v['kieu'], date('Y-m-d', $v['tu'])]);
$cuT = (time() - 100 * 86400) * 1000;
$nap(['kieu' => 'nam', 'den' => $v['den'], 'xong' => false, 'thu' => [$thuM('n1', 'Hội thảo cũ', 'Thời gian: 8h ngày ' . date('d/m/Y', intdiv($cuT, 1000) + 5 * 86400), ['luc' => $cuT]), $thuM('n2', 'Hội thảo xa', 'Thời gian: 8h ngày ' . $vn(40), ['luc' => $cuT])]]);
la('lấy lùi dần', intdiv($cuT, 1000) + 1, $nap(['hoi' => true])['d']['viec']['den']);
la('thư cũ chỉ đưa vào lịch việc từ hôm nay', [0, 1], array_map(fn (string $t): int => (int) CSDL::mot('SELECT COUNT(*) n FROM muc WHERE tieu_de = ?', [$t])['n'], ['Hội thảo cũ', 'Hội thảo xa']));
goi('POST', 'api/thu/nam', ['lay' => false]);
la('bấm Dừng', [null, false], [$nap(['hoi' => true])['d']['viec'], $nap(['kieu' => 'nam', 'den' => 1, 'thu' => [], 'xong' => true])['d']['tiep']]);
goi('POST', 'api/thu/nam', ['lay' => true]);
$nap(['kieu' => 'nam', 'den' => $v['den'], 'thu' => [], 'xong' => true]);
la('xong 1 năm', [true, null], [goi('GET', 'api/thu')['d']['nam']['xong'] !== null, $nap(['hoi' => true])['d']['viec']]);
$md = goi('GET', 'api/thu/md')['tho'];
la('tải tệp Markdown', [true, true, true], [str_starts_with($md, "# Thư trường\n\n## "), str_contains($md, 'Tệp đính kèm (không tải về): moi.pdf'), str_contains($md, 'Hội thảo cũ')]);
la('thư không nằm trong bản sao lưu', false, isset(SaoLuu::duLieu()['bang']['thu']));
la('thư hỏng bị từ chối', 422, $nap(['kieu' => 'ngay', 'den' => 1, 'thu' => [['ma' => '../x']], 'xong' => true])['ma']);

// Phân tích thư bằng Gemini
$daGui = fn (): array => array_map(fn (string $s): array => json_decode($s, true), is_file("$tam/gemini.txt") ? file("$tam/gemini.txt") : []);
$gm = goi('GET', 'api/gemini')['d'];
la('Gemini mặc định tắt, chưa gửi gì đi', [false, false, []], [$gm['co_khoa'], $gm['bat'], $daGui()]);
la('chưa có khoá thì không bật được', 422, goi('POST', 'api/gemini/bat', ['bat' => true])['ma']);
$khoaSai = goi('POST', 'api/gemini/khoa', ['khoa' => 'khoa-sai-1234567890abcdef']);
la('khoá sai không được lưu, không lộ trong lời báo', [422, false, false], [$khoaSai['ma'], str_contains($khoaSai['tho'], 'khoa-sai'), is_file("$tam/gemini.key")]);
la('khoá có xuống dòng bị từ chối', 422, goi('POST', 'api/gemini/khoa', ['khoa' => "khoa-dung-1234567890\r\nX: y"])['ma']);
$khoaGm = 'khoa-dung-1234567890abcdef';
$luu = goi('POST', 'api/gemini/khoa', ['khoa' => " $khoaGm\n"]);
la('lưu khoá, quyền 0600, chưa tự bật', [200, true, false, 0600], [$luu['ma'], $luu['d']['co_khoa'], $luu['d']['bat'], fileperms("$tam/gemini.key") & 0777]);
la('thử khoá không gửi nội dung', [null, null], array_column($daGui(), 'than'));
$gmMoi = [$thuM('g1', 'Đăng ký đề tài', 'Danh sách xin gửi về khoa muộn là <b>' . $vn(12) . '</b> lúc 16h.'), $thuM('g2', 'Hỏng', 'abc'), $thuM('g3', 'Quà tặng', 'x', ['quang_cao' => true]),
    $thuM('g4', 'Bài em gửi', 'y', ['da_gui' => true]), $thuM('g5', 'Mời họp bộ môn', 'Họp ngày ' . $vn(6))];
$nap(['kieu' => 'ngay', 'den' => time(), 'thu' => $gmMoi, 'xong' => true]);
$nap(['hoi' => true]);
la('đang tắt thì không gửi thư', 2, count($daGui()));
la('đang tắt thì không đọc từng thư', 409, goi('POST', 'api/gemini/thu', ['ma' => 'g1'])['ma']);
$con = goi('POST', 'api/gemini/bat', ['bat' => true])['d']['con'];
file_put_contents("$tam/het-tien.txt", '');
$nap(['hoi' => true]);
$gm = goi('GET', 'api/gemini')['d'];
la('hết hạn mức thì báo, thư vẫn chờ', [$con, true], [$gm['con'], str_contains($gm['loi'], 'hạn mức')]);
unlink("$tam/het-tien.txt");
la('tập lệnh thư vẫn nhận trả lời', 200, $nap(['hoi' => true])['ma']);
for ($i = 0; $i < 4; $i++) {
    goi('POST', 'api/gemini/chay');
}
$gm = goi('GET', 'api/gemini')['d'];
la('đọc hết thư chờ, thư hỏng thử ba lần rồi thôi', [0, $con - 1, true, 3], [$gm['con'], $gm['thang_nay'], $gm['usd'] > 0, count(array_filter($daGui(), fn (array $x): bool => str_contains(json_encode($x['than'], JSON_UNESCAPED_UNICODE), 'Tiêu đề: Hỏng'))) - 1]);
$gui = json_encode($daGui(), JSON_UNESCAPED_UNICODE);
la('không gửi thư quảng cáo, thư đã gửi, địa chỉ người gửi, thư cũ', [false, false, false, false], array_map(fn (string $s): bool => str_contains($gui, $s), ['Quà tặng', 'Bài em gửi', 'pdt@x.vn', 'Hội thảo cũ']));
$cacG = array_column(goi('GET', 'api/ngay/' . date('Y-m-d', intdiv($lucT, 1000)))['d']['thu'], null, 'ma');
la('tóm tắt và nhóm từ Gemini', ["Khoa cần danh sách đề tài.\nCần làm: Gửi danh sách.", 'han', '', false], [$cacG['g1']['tom_tat'], $cacG['g1']['nhom'], $cacG['g2']['tom_tat'], $cacG['g3']['gemini']]);
$mucG = CSDL::tatCa('SELECT tieu_de, loai, han, bat_dau, ket_thuc, can_xem_lai FROM muc WHERE tieu_de IN ("Gửi danh sách đề tài","Bịa","Ngày sai","Quá khứ","Không nêu ngày","Mời họp bộ môn","Họp bộ môn") ORDER BY tieu_de');
la('hạn từ Gemini vào khay; câu bịa, câu không nêu ngày, ngày sai, ngày qua bị bỏ; mục cũ được thêm giờ chứ không sinh đôi',
    [['Gửi danh sách đề tài', $ngay('+12 days') . ' 16:00:00', null], ['Họp bộ môn', $ngay('+6 days') . ' 09:00:00', $ngay('+6 days') . ' 10:30:00']],
    array_map(fn (array $m): array => [$m['tieu_de'], $m['han'] ?? $m['bat_dau'], $m['ket_thuc']], $mucG));
la('nhờ đọc một thư cũ', [200, 'Tóm tắt thử <b>'], (fn (array $r): array => [$r['ma'], $r['d']['tom_tat'] ?? null])(goi('POST', 'api/gemini/thu', ['ma' => 'n1'])));
la('không đọc thư quảng cáo', 404, goi('POST', 'api/gemini/thu', ['ma' => 'g3'])['ma']);
la('khoá không nằm trong API, bản xuất, CSDL, nhật ký lỗi', [false, false, false, false], array_map(fn (string $s): bool => str_contains($s, $khoaGm),
    [goi('GET', 'api/gemini')['tho'], goi('GET', 'api/xuat?dang=json')['tho'], json_encode(CSDL::tatCa('SELECT * FROM cai_dat')), (string) file_get_contents("$tam/log")]));
// Phân tích một đoạn thành nhiều mục
$soMuc = fn (): int => (int) CSDL::mot('SELECT COUNT(*) n FROM muc')['n'];
$truoc = $soMuc();
goi('POST', 'api/gemini/bat', ['bat' => false]);
CSDL::chay('UPDATE muc SET rieng_tu = 1 WHERE id = ?', [goi('POST', 'api/ghi', ['cau' => 'từ 04/01 đến 02/05 kế hoạch kín đáo', 'sua' => ['loai' => 'du_an', 'tieu_de' => 'Kế hoạch kín đáo']])['d']['id']]);
$doanV = "Làm dự án Bể nước từ mai đến cuối tháng sau, họp nhóm bể nước 8h\ngửi báo cáo gấp\nĐã chấm bài\nMua giấy in cho phòng máy";
$pt = goi('POST', 'api/phan-tich', ['cau' => $doanV])['d'];
la('Gemini tách đoạn, kể cả khi phân tích thư đang tắt; chưa lưu gì', ['gemini', 5, $truoc + 1], [$pt['nguon'], count($pt['muc']), $soMuc()]);
la('câu bị sót được nói ra', ['Mua giấy in cho phòng máy'], $pt['sot']);
la('mục họp gắn vào dự án mới trong cùng đoạn', [0, null, $ngay('+2 days') . ' 08:00:00', $ngay('+2 days') . ' 09:30:00'], [$pt['muc'][1]['du_an_moi'], $pt['muc'][1]['du_an_id'], $pt['muc'][1]['bat_dau'], $pt['muc'][1]['ket_thuc']]);
la('hạn không nói ngày và câu bịa đều có lời nhắc', [true, true, true], [str_contains($pt['muc'][2]['ly_do'], 'Chưa rõ ngày'), $pt['muc'][2]['quan_trong'], str_contains($pt['muc'][4]['ly_do'], 'Không thấy nguyên câu')]);
$guiPt = json_encode(array_slice($daGui(), -1), JSON_UNESCAPED_UNICODE);
la('tên dự án riêng tư không gửi đi', [true, false], [str_contains($guiPt, 'chấm bài'), str_contains($guiPt, 'kín đáo')]);
$luuPt = [];
foreach ($pt['muc'] as $m) {
    $r = goi('POST', 'api/ghi', ['cau' => $m['cau'], 'sua' => ['du_an_id' => $m['du_an_moi'] === null ? $m['du_an_id'] : $luuPt[$m['du_an_moi']]['id'], 'can_xem_lai' => false]
        + array_intersect_key($m, array_flip(['loai', 'tieu_de', 'ngay', 'bat_dau', 'ket_thuc', 'han', 'ca_ngay', 'quan_trong', 'nhan']))]);
    $luuPt[] = $r['d'] + ['ma_tra' => $r['ma']];
}
la('lưu đúng như đề xuất', [[200, 'du_an', $ngay('+1 days') . ' 00:00:00'], [200, 'hop', $ngay('+2 days') . ' 08:00:00'], [200, 'thoi_han', $homNay . ' 00:00:00'], [200, 'da_lam', null]],
    array_map(fn (array $m): array => [$m['ma_tra'], $m['loai'], $m['han'] ?? $m['bat_dau']], array_slice($luuPt, 0, 4)));
la('mục họp nằm trong dự án mới', 'Bể nước', $luuPt[1]['du_an_ten']);
$pt = goi('POST', 'api/phan-tich', ['cau' => "trả lời hỏng\nhọp khoa 14h ngày mai"])['d'];
la('Gemini trả lời hỏng thì dùng luật và nói rõ', ['luat', 'Gemini trả lời không đúng dạng.', ['hop', $ngay('+1 days') . ' 14:00:00']], [$pt['nguon'], $pt['ly_do'], [$pt['muc'][1]['loai'], $pt['muc'][1]['bat_dau']]]);
la('đoạn rỗng', 422, goi('POST', 'api/phan-tich', ['cau' => "  \n"])['ma']);
$hv = new PDO("sqlite:$tam/hopviec.sqlite");
$hv->prepare("INSERT INTO tasks (id, project_id, title, who, due, status) VALUES ('tthu1', '', ?, 'tuan', ?, 'moi')")->execute(['Gửi báo cáo', $homNay]);
la('nối mục với việc vừa gửi sang Hộp việc', [200, 404], [goi('POST', "api/muc/{$luuPt[2]['id']}/hop-viec", ['viec' => 'tthu1'])['ma'], goi('POST', "api/muc/{$luuPt[2]['id']}/hop-viec", ['viec' => 'khongco'])['ma']]);
$truoc = $soMuc();
goi('POST', 'api/dien-hop-viec');
la('điền từ Hộp việc không sinh bản thứ hai', 1, (int) CSDL::mot('SELECT COUNT(*) n FROM muc WHERE tieu_de = "Gửi báo cáo"')['n']);
$hv->exec("UPDATE tasks SET status = 'xong' WHERE id = 'tthu1'");
goi('POST', 'api/dien-hop-viec');
la('việc xong bên Hộp việc thì xong bên này', 'xong', goi('GET', "api/muc/{$luuPt[2]['id']}")['d']['trang_thai']);
goi('POST', 'api/dien-hop-viec/go');
la('gỡ mục điền sẵn không xoá mục tự ghi', 200, goi('GET', "api/muc/{$luuPt[2]['id']}")['ma']);
la('xoá khoá thì tắt luôn', [false, false, false], (fn (array $d): array => [$d['co_khoa'], $d['bat'], is_file("$tam/gemini.key")])(goi('POST', 'api/gemini/xoa-khoa')['d']));
$pt = goi('POST', 'api/phan-tich', ['cau' => 'họp khoa 14h ngày mai; nộp bảng điểm trước 05/01'])['d'];
la('chưa có khoá thì dùng luật', ['luat', 'Chưa có khoá Gemini.', ['hop', 'thoi_han']], [$pt['nguon'], $pt['ly_do'], array_column($pt['muc'], 'loai')]);
goi('PATCH', "api/muc/{$tuThu[1]['id']}", ['can_xem_lai' => false, 'phien_ban' => $tuThu[1]['phien_ban']]);
la('xoá thư giữ mục đã xem', [0, 404, 200], [goi('POST', 'api/thu/xoa')['d']['so_thu'], goi('GET', "api/muc/{$tuThu[0]['id']}")['ma'], goi('GET', "api/muc/{$tuThu[1]['id']}")['ma']]);
goi('POST', 'api/thu/ngat');
la('ngắt thì khoá hết hiệu lực', 401, $nap(['hoi' => true])['ma']);
goi('POST', 'api/google/ngat');

// Báo cáo theo khoảng ngày: dùng tháng 3/2025 để không lẫn với các phép thử khác
$bc = fn (string $nguon = 'tu_ghi,hv_toi', string $tu = '2025-03-01', string $den = '2025-03-31'): array => goi('GET', "api/bao-cao?tu=$tu&den=$den&nguon=$nguon")['d'];
la('kỳ trống: không có tỷ lệ thay vì 0%', [0, 0, null, true], [$bc()['so']['hoan_thanh'], $bc()['so']['den_han'], $bc()['so']['ty_le'], $bc()['luu_y']['dau_ghi'] === $homNay]);
$ghiBc = fn (string $cau, array $x): array => goi('POST', 'api/ghi', ['cau' => $cau, 'sua' => $x + ['can_xem_lai' => false, 'rieng_tu' => false]])['d'];
$xongBc = function (array $m, string $luc): void {
    CSDL::chay('UPDATE muc SET trang_thai = "xong", xong_luc = ? WHERE id = ?', [$luc, $m['id']]);
};
$ghiBc('Dạy nhóm A', ['loai' => 'da_lam', 'ngay' => '2025-03-05', 'nhan' => ['kpi']]);
$ghiBc('Ý hay', ['loai' => 'y_tuong', 'ngay' => '2025-03-05']);
$xongBc($ghiBc('Nộp đề', ['loai' => 'thoi_han', 'han' => '2025-03-10']), '2025-03-10 22:00:00');
$xongBc($ghiBc('Nộp điểm', ['loai' => 'thoi_han', 'han' => '2025-03-12']), '2025-04-02 08:00:00');
$ghiBc('Nộp sổ', ['loai' => 'thoi_han', 'han' => '2025-03-20']);
$xongBc($ghiBc('Việc tháng hai', ['loai' => 'thoi_han', 'han' => '2025-02-20']), '2025-03-02 08:00:00');
$ghiBc('Họp tổ', ['loai' => 'hop', 'bat_dau' => '2025-03-07 08:00']);
$ghiBc('Chuyện kín', ['loai' => 'da_lam', 'ngay' => '2025-03-06', 'rieng_tu' => true]);
$daKin = $ghiBc('Dự án kín', ['loai' => 'du_an', 'bat_dau' => '2025-03-01', 'ket_thuc' => '2025-03-30', 'rieng_tu' => true]);
$ghiBc('Con của dự án kín', ['loai' => 'da_lam', 'ngay' => '2025-03-06', 'du_an_id' => $daKin['id']]);
$b = $bc();
la('đếm đúng việc xong, đúng hạn, trễ, quá hạn', ['hoan_thanh' => 3, 'den_han' => 3, 'dung_han' => 1, 'tre' => 1, 'qua_han' => 1, 'chua_toi' => 0, 'ty_le' => 33, 'gap' => 1, 'gap_xong' => 0, 'quyet_dinh' => 0], $b['so']);
la('mục riêng tư và con của dự án riêng tư không vào báo cáo', [false, 2], [str_contains(json_encode($b['chi_tiet'], JSON_UNESCAPED_UNICODE), 'kín'), $b['luu_y']['rieng_tu']]);
la('việc xong ở kỳ sau tính cho kỳ sau', 1, $bc('tu_ghi', '2025-04-01', '2025-04-30')['so']['hoan_thanh']);
la('nhãn thành tiêu chí', [['#kpi', 1]], array_map(fn (array $x): array => [$x['ten'], $x['hoan_thanh']], $b['theo_nhan']));
la('tổng theo tuần khớp với tổng chung', [3, 1], [array_sum(array_column($b['theo_ky'], 'hoan_thanh')), array_sum(array_column($b['theo_ky'], 'gap'))]);

$hv->exec("ALTER TABLE tasks ADD COLUMN grp TEXT DEFAULT ''");
$hv->exec("ALTER TABLE tasks ADD COLUMN updated_at TEXT DEFAULT ''");
$hv->exec('CREATE TABLE log (id INTEGER PRIMARY KEY, ts TEXT, actor TEXT, action TEXT, task_id TEXT, detail TEXT)');
$hv->exec("INSERT INTO tasks (id, project_id, title, who, due, status, grp, updated_at) VALUES
    ('b1', '', 'Duyệt đúng hạn', 'tuan', '2025-03-15', 'xong', 'Khảo thí', '2025-03-20T09:00:00+07:00'), ('b2', '', 'AI làm', 'claude', '2025-03-15', 'xong', '', '2025-03-14T09:00:00+07:00'),
    ('b3', '', 'Nộp đề', 'tuan', '', 'xong', '', '2025-03-10T09:00:00+07:00'), ('b4', '', 'Bản đã giấu', 'tuan', '2025-03-15', 'xong', '', '2025-03-14T09:00:00+07:00')");
$hv->exec("INSERT INTO log (ts, action, task_id) VALUES ('2025-03-14T20:00:00+00:00', 'approve', 'b1')");
$giau = $ghiBc('Bản đã giấu', ['loai' => 'thoi_han', 'han' => '2025-03-15', 'rieng_tu' => true]);
goi('POST', "api/muc/{$giau['id']}/hop-viec", ['viec' => 'b4']);
$b = $bc();
$b1 = array_values(array_filter($b['chi_tiet'], fn (array $x): bool => $x['tieu_de'] === 'Duyệt đúng hạn'))[0];
la('ngày xong là lúc duyệt, đổi về giờ Việt Nam', ['2025-03-15', 'dung_han', ['Khảo thí'], false], [$b1['xong'], $b1['ket_qua'], $b1['nhan'], $b1['uoc']]);
la('việc trùng tên trùng ngày đếm một lần; việc của AI để riêng; bản riêng tư vẫn giấu', [4, 1, 1, 3], [$b['so']['hoan_thanh'], $b['luu_y']['trung'], $b['luu_y']['theo_nguon']['hv_khac'], $b['luu_y']['rieng_tu']]);
la('tích thêm việc của AI', 5, $bc('tu_ghi,hv_toi,hv_khac')['so']['hoan_thanh']);
la('khoảng ngày sai', [422, 422, 422], [goi('GET', 'api/bao-cao?tu=2025-03-31&den=2025-03-01')['ma'], goi('GET', 'api/bao-cao?tu=2020-01-01&den=2025-03-01')['ma'], goi('GET', 'api/bao-cao/xlsx?tu=x&den=2025-03-01')['ma']]);
file_put_contents("$tam/bc.xlsx", goi('GET', 'api/bao-cao/xlsx?tu=2025-03-01&den=2025-03-31')['tho']);
$z = new ZipArchive();
la('tệp Excel mở được', true, $z->open("$tam/bc.xlsx"));
$chiTiet = (string) $z->getFromName('xl/worksheets/sheet5.xml');
la('tệp Excel: năm trang, XML đúng, không có mục riêng tư', [5, true, true, false], [substr_count((string) $z->getFromName('xl/workbook.xml'), '<sheet '), simplexml_load_string($chiTiet) !== false, str_contains($chiTiet, 'Duyệt đúng hạn'), str_contains($chiTiet, 'kín') || str_contains($chiTiet, 'giấu')]);
// Hồ sơ đánh giá: vẫn dùng dữ liệu tháng 3/2025
$bang = "STT\tNội dung\tMức điểm\nA\tGiảng dạy\tTối đa 35\n1.1\t\"Dạy trên lớp\nQuy đổi theo phụ lục\"\t0,05/giờ\tdạy nhóm\n5.5\tCông tác coi thi\t+0,5/buổi\tkhảo thí, nộp đề\n7\tHọp đầy đủ\t4/năm\n";
$dg = goi('POST', 'api/danh-gia', ['ten' => 'Kỳ thử', 'tu' => '2025-03-01', 'den' => '2025-03-31'])['d'];
$idDg = $dg['ky']['id'];
$dg = goi('PUT', "api/danh-gia/$idDg/tieu-chi", ['bang' => $bang])['d'];
la('dán bảng Excel thành tiêu chí, ô nhiều dòng tách hướng dẫn', [['A', '1.1', '5.5', '7'], [true, false, false, false], 'Quy đổi theo phụ lục'], [array_column($dg['tieu_chi'], 'ma'), array_column($dg['tieu_chi'], 'muc_lon'), $dg['tieu_chi'][1]['huong_dan']]);
[, $tcDay, $tcThi, $tcHop] = array_column($dg['tieu_chi'], 'id');
$viecDg = array_column($dg['viec'], null, 'tieu_de');
la('từ khoá chỉ gợi ý, chưa xếp vào hồ sơ', [$tcDay, $tcThi, $tcThi, null, null], [$viecDg['Dạy nhóm A']['goi_y'], $viecDg['Nộp đề']['goi_y'], $viecDg['Duyệt đúng hạn']['goi_y'], $viecDg['Họp tổ']['goi_y'], $viecDg['Dạy nhóm A']['tieu_chi_id']]);
la('việc chưa xong, ý tưởng, mục riêng tư không hiện', [false, false, false, false], [isset($viecDg['Nộp sổ']), isset($viecDg['Ý hay']), isset($viecDg['Chuyện kín']), isset($viecDg['Bản đã giấu'])]);
goi('POST', "api/danh-gia/$idDg/viec", ['khoa' => [$viecDg['Duyệt đúng hạn']['khoa']], 'vao' => $tcThi]);
$dg = goi('POST', "api/danh-gia/$idDg/viec", ['khoa' => [$viecDg['Họp tổ']['khoa']], 'vao' => 'bo'])['d'];
$viecDg = array_column($dg['viec'], null, 'tieu_de');
la('xếp vào tiêu chí và không đưa vào hồ sơ', [$tcThi, true, null], [$viecDg['Duyệt đúng hạn']['tieu_chi_id'], $viecDg['Họp tổ']['bo'], $viecDg['Họp tổ']['tieu_chi_id']]);
$tcMoi = goi('PATCH', "api/danh-gia/tieu-chi/$tcHop", ['noi_dung' => '=Họp 4 buổi', 'du_lieu' => '4', 'phien_ban' => $dg['tieu_chi'][3]['phien_ban']])['d'];
la('soạn nội dung, chặn ghi đè bản cũ', ['=Họp 4 buổi', 409], [$tcMoi['noi_dung'], goi('PATCH', "api/danh-gia/tieu-chi/$tcHop", ['noi_dung' => 'cũ', 'phien_ban' => 1])['ma']]);
$dg = goi('PUT', "api/danh-gia/$idDg/tieu-chi", ['bang' => "1\tTiêu chí mới\n2\tcông tác COI THI\t+1/buổi"])['d'];
la('mẫu đổi: tiêu chí trùng tên giữ việc và từ khoá, tiêu chí đã soạn không bị xoá, tiêu chí trống thì bỏ', [['Tiêu chí mới', 'công tác COI THI', 'Họp đầy đủ'], $tcThi, 'khảo thí, nộp đề', ['Họp đầy đủ']], [array_column($dg['tieu_chi'], 'ten'), array_column($dg['viec'], 'tieu_chi_id', 'tieu_de')['Duyệt đúng hạn'], $dg['tieu_chi'][1]['tu_khoa'], $dg['giu_lai']]);
file_put_contents("$tam/dg.xlsx", goi('GET', "api/danh-gia/$idDg/xlsx")['tho']);
$z = new ZipArchive();
$z->open("$tam/dg.xlsx");
$trangDg = (string) $z->getFromName('xl/worksheets/sheet1.xml') . $z->getFromName('xl/worksheets/sheet2.xml');
la('Excel: có việc đã xếp, không có việc bỏ ra hay việc mới gợi ý, chữ không thành công thức', [true, false, false, true, false], [str_contains($trangDg, 'Duyệt đúng hạn'), str_contains($trangDg, 'Họp tổ'), str_contains($trangDg, 'Dạy nhóm A'), str_contains($trangDg, '=Họp 4 buổi'), str_contains($trangDg, '<f>')]);
$sau = goi('POST', 'api/danh-gia', ['ten' => 'Kỳ sau', 'tu' => '2025-04-01', 'den' => '2025-04-30', 'theo' => $idDg])['d'];
la('kỳ sau chép tiêu chí, không chép nội dung', [3, ['', '', '']], [count($sau['tieu_chi']), array_column($sau['tieu_chi'], 'noi_dung')]);
la('đầu vào sai', [422, 422, 404, 422, 404], [goi('POST', 'api/danh-gia', ['ten' => '', 'tu' => '2025-04-01', 'den' => '2025-04-30'])['ma'], goi('PUT', "api/danh-gia/$idDg/tieu-chi", ['bang' => " \n"])['ma'],
    goi('POST', "api/danh-gia/{$sau['ky']['id']}/viec", ['khoa' => ['muc:1'], 'vao' => $tcThi])['ma'], goi('POST', "api/danh-gia/$idDg/viec", ['khoa' => ["x' OR 1"], 'vao' => 'bo'])['ma'], goi('GET', 'api/danh-gia/999')['ma']]);
// Đếm theo lịch
$ghiBc('Khảo thí ca sáng', ['loai' => 'su_kien', 'bat_dau' => '2025-03-18 07:30:00', 'ca_ngay' => false]);
$caHai = $ghiBc('Khảo thí ca sáng', ['loai' => 'su_kien', 'bat_dau' => '2025-03-18 13:30:00', 'ca_ngay' => false]);
$tcLich = $dg['tieu_chi'][1];
goi('PATCH', "api/danh-gia/tieu-chi/$tcThi", ['theo_lich' => true, 'du_lieu' => '{số} việc', 'phien_ban' => $tcLich['phien_ban']]);
$demLich = function () use ($idDg, $tcThi): array {
    $x = goi('GET', "api/danh-gia/$idDg")['d'];
    return [array_column($x['tieu_chi'], 'so_viec', 'id')[$tcThi], count(array_filter($x['viec'], fn (array $v): bool => $v['tu_lich']))];
};
la('hai ca cùng tên khác giờ tự vào tiêu chí; thời hạn thì vẫn chỉ gợi ý', [3, 2], $demLich());
file_put_contents("$tam/dg2.xlsx", goi('GET', "api/danh-gia/$idDg/xlsx")['tho']);
$z = new ZipArchive();
$z->open("$tam/dg2.xlsx");
la('{số} thành số trong Excel', true, str_contains((string) $z->getFromName('xl/worksheets/sheet1.xml'), '3 việc'));
goi('DELETE', "api/muc/{$caHai['id']}");
la('xoá trên lịch thì số giảm', [2, 1], $demLich());
// Minh chứng
$kyMc = goi('POST', 'api/danh-gia', ['ten' => 'Kỳ minh chứng', 'tu' => '2026-11-01', 'den' => '2027-10-31'])['d'];
$idMc = $kyMc['ky']['id'];
la('lịch Google được xin từ đầu kỳ đang mở', '2026-11-01', ThuKy\DanhGia::kyDangMo());
la('xoá thư đã lấy thì bỏ cả danh mục tệp', 0, (int) CSDL::mot('SELECT COUNT(*) AS n FROM tep_thu')['n']);
foreach ($cacTep as $t) {
    CSDL::chay('INSERT INTO tep_thu (' . implode(',', array_keys($t)) . ') VALUES (' . implode(',', array_fill(0, count($t), '?')) . ')', array_values($t));
}
$kyMc = goi('PUT', "api/danh-gia/$idMc/tieu-chi", ['bang' => "1\tHọp khoa\t\tmời họp"])['d'];
$tepMc = array_column($kyMc['tep'], null, 'ten')['../Thư mời.pdf'];
la('thư mời là gợi ý, chưa vào hồ sơ', ['Thư mời, giấy mời', $kyMc['tieu_chi'][0]['id'], null, true], [$tepMc['loai'], $tepMc['goi_y'], $tepMc['tieu_chi_id'], str_contains($tepMc['noi'], 'Thu truong')]);
$kyMc = goi('POST', "api/danh-gia/$idMc/viec", ['khoa' => [$tepMc['khoa']], 'vao' => $kyMc['tieu_chi'][0]['id']])['d'];
file_put_contents("$tam/dg3.xlsx", goi('GET', "api/danh-gia/$idMc/xlsx")['tho']);
$z = new ZipArchive();
$z->open("$tam/dg3.xlsx");
la('minh chứng đã nhận có trong Excel', [true, false], [str_contains($x3 = (string) $z->getFromName('xl/worksheets/sheet3.xml'), 'Thư mời.pdf'), str_contains($x3, 'a.docx')]);
goi('DELETE', "api/danh-gia/$idMc");

// Nhãn Trường
$doan = fn (string $t, ?string $da = null, array $nhan = [], bool $thu = false): string => ThuKy\Truong::doan($t, $da, $nhan, $thu);
la('luật: việc trường', array_fill(0, 7, 'truong'), [$doan('Canh thi ca 2'), $doan('Chấm lại phiếu LEC10001_25KTE1'), $doan('Họp bộ môn'), $doan('Gửi số liệu T2025-103'), $doan('Vẽ hình 3', 'Đề tài mô hình gỗ'), $doan('Cúp điện cơ sở 2', null, [], true), $doan('Mua giấy', null, ['trường'])]);
la('luật: việc cá nhân', array_fill(0, 5, 'ca_nhan'), [$doan('Dạy kèm nhóm 8'), $doan('Soạn 6 đề Hóa 11'), $doan('Soạn đề KHTN 6'), $doan('Buổi 3', 'Luyện thi lớp 10'), $doan('Coi thi hộ', null, ['cá-nhân'])]);
la('luật: hai phía hoặc không có dấu hiệu thì chưa rõ', array_fill(0, 4, 'chua_ro'), [$doan('Dạy kèm cho sinh viên'), $doan('Soạn đề Toán 8', 'Đề tài mô hình gỗ'), $doan('Đi lấy giấy tờ'), $doan('Tư vấn cho học sinh lớp 12', null, [], true)]);
$thuocCua = fn (string $t): string => array_column(goi('GET', "api/danh-gia/$idDg")['d']['viec'], 'thuoc', 'tieu_de')[$t];
$khoaB1 = $viecDg['Duyệt đúng hạn']['khoa'];
$khoaHop = $viecDg['Họp tổ']['khoa'];
la('việc chưa rõ vẫn hiện trong hồ sơ', 'chua_ro', $thuocCua('Họp tổ'));
la('chọn tay cho việc của Hộp việc và của Thu Ký', [200, 'ca_nhan', 'ca_nhan'], [goi('POST', 'api/thuoc', ['khoa' => [$khoaB1, $khoaHop], 'thuoc' => 'ca_nhan'])['ma'], $thuocCua('Duyệt đúng hạn'), $thuocCua('Họp tổ')]);
goi('POST', 'api/nhan-truong', ['truong' => 'họp tổ, Nộp ĐỀ', 'ca_nhan' => '']);
la('từ khoá riêng không đè chỗ đã chọn tay', ['truong', 'ca_nhan'], [$thuocCua('Nộp đề'), $thuocCua('Họp tổ')]);
goi('POST', 'api/thuoc', ['khoa' => [$khoaHop], 'thuoc' => '']);
la('trả về cho luật', 'truong', $thuocCua('Họp tổ'));
$chiTr = goi('GET', 'api/bao-cao?tu=2025-03-01&den=2025-03-31&truong=1')['d'];
la('báo cáo chỉ việc của trường', [true, false, true], [in_array('Nộp đề', array_column($chiTr['chi_tiet'], 'tieu_de'), true), in_array('Duyệt đúng hạn', array_column($chiTr['chi_tiet'], 'tieu_de'), true), $chiTr['luu_y']['chua_ro'] > 0]);
$timTr = goi('GET', 'api/tim?chu=' . rawurlencode('#trường họp'))['d']['muc'];
la('tìm theo #trường', [true, ['truong']], [in_array('Họp tổ', array_column($timTr, 'tieu_de'), true), array_values(array_unique(array_column($timTr, 'thuoc')))]);
la('nhãn: đầu vào sai', [422, 422, 422], [goi('POST', 'api/thuoc', ['khoa' => ["x' OR 1"], 'thuoc' => 'truong'])['ma'], goi('POST', 'api/thuoc', ['khoa' => [$khoaHop], 'thuoc' => 'gi'])['ma'], goi('POST', 'api/nhan-truong', ['truong' => str_repeat('a', 2001)])['ma']]);
$dl = ThuKy\SaoLuu::duLieu()['bang'];
la('bản sao lưu có hồ sơ đánh giá', [2, 6, 2], [count($dl['danh_gia']), count($dl['danh_gia_tieu_chi']), count($dl['danh_gia_viec'])]);
la('xoá kỳ', [1, 404], [count(goi('DELETE', "api/danh-gia/{$sau['ky']['id']}")['d']), goi('GET', "api/danh-gia/{$sau['ky']['id']}")['ma']]);

rename("$tam/hopviec.sqlite", "$tam/an.sqlite");
la('không đọc được Hộp việc thì nói rõ', [false, 3], [$bc()['luu_y']['doc_hop_viec'], $bc()['so']['hoan_thanh']]);
rename("$tam/an.sqlite", "$tam/hopviec.sqlite");

// Khoá khi sai nhiều lần, đổi mật khẩu
la('đổi mật khẩu', 200, goi('POST', 'api/doi-mat-khau', ['cu' => 'mật khẩu để thử', 'moi' => 'mật khẩu thứ hai'])['ma']);
la('máy này vẫn vào', 200, goi('GET', 'api/loai')['ma']);
$cookie = $giu;
la('máy khác bị thoát', 401, goi('GET', 'api/loai')['ma']);
$cookie = '';
for ($i = 0; $i < 5; $i++) {
    goi('POST', 'api/dang-nhap', ['mat_khau' => 'sai']);
}
la('khoá sau 5 lần sai', 429, goi('POST', 'api/dang-nhap', ['mat_khau' => 'mật khẩu thứ hai'])['ma']);
CSDL::chay('UPDATE nguoi_dung SET khoa_den = NOW() - INTERVAL 1 SECOND');
la('hết khoá thì vào được', 200, goi('POST', 'api/dang-nhap', ['mat_khau' => 'mật khẩu thứ hai'])['ma']);
goi('POST', 'api/dang-xuat');
la('đăng xuất', false, goi('GET', 'api/toi')['d']['da_dang_nhap']);
$log = (string) file_get_contents("$tam/log");
la('không có cảnh báo PHP', 0, preg_match_all('/PHP (Warning|Notice|Deprecated|Fatal)|Thu Ky:/', $log));
if (preg_match_all('/.*(PHP (Warning|Notice|Deprecated|Fatal)|Thu Ky:).*/', $log, $m)) {
    echo implode("\n", array_slice($m[0], 0, 5)) . "\n";
}

echo $sai === 0 ? "Đạt $so phép thử API\n" : "$sai / $so phép thử sai\n";
exit($sai === 0 ? 0 : 1);
