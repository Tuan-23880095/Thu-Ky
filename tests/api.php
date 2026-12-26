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
register_shutdown_function(function () use ($maychu, $tam): void {
    proc_terminate($maychu);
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
la('bản xuất không có mật khẩu và phiên', [8, false], [count($x['d']['bang']), str_contains($x['tho'], 'mat_khau_bam')]);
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
