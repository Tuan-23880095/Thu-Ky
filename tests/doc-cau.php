<?php
declare(strict_types=1);

// Phép thử bộ đọc câu. Chạy: php tests/doc-cau.php
require __DIR__ . '/../app/DocCau.php';

use ThuKy\DocCau;

$homNay = new DateTimeImmutable('2026-12-26 09:00:00'); // thứ Bảy
$X = true; // cần xem lại

// Mười câu trong bản thiết kế, rồi các câu bổ sung.
// câu => [loại, bắt đầu, kết thúc, hạn, tiêu đề, cần xem lại, ngày nhật ký]
$cau = [
    'hạn 30/12 nộp ma trận đề' => ['thoi_han', null, null, '2026-12-30 00:00', 'Nộp ma trận đề'],
    'nộp báo cáo trước thứ Sáu tuần sau' => ['thoi_han', null, null, '2027-01-01 00:00', 'Nộp báo cáo'],
    'họp khoa 14h30 ngày mai' => ['hop', '2026-12-27 14:30', null, null, 'Họp khoa'],
    'họp lúc 2 giờ chiều mai' => ['hop', '2026-12-27 14:00', null, null, 'Họp'],
    'từ 04/01 đến 02/05 soạn bài HK2' => ['du_an', '2027-01-04 00:00', '2027-05-02 00:00', null, 'Soạn bài HK2'],
    'cuối tháng 1 nộp đề tài' => ['thoi_han', null, null, '2027-01-31 00:00', 'Nộp đề tài'],
    'thứ 2 này gặp sinh viên' => ['su_kien', '2026-12-28 00:00', null, null, 'Gặp sinh viên'],
    '8h-10h sáng nay dạy Toán 11' => ['su_kien', '2026-12-26 08:00', '2026-12-26 10:00', null, 'Dạy Toán 11'],
    'hôm qua chấm bài xong' => ['da_lam', null, null, null, 'Chấm bài xong', false, '2026-12-25'],
    'đọc 3/4 giáo trình' => ['da_lam', null, null, null, 'Đọc 3/4 giáo trình', $X],

    'chấm xong 25 bài thực tập' => ['da_lam', null, null, null, 'Chấm xong 25 bài thực tập'],
    'hop khoa 14h30 ngay mai' => ['hop', '2026-12-27 14:30', null, null, 'Hop khoa'],
    'nop bao cao truoc thu sau tuan sau' => ['thoi_han', null, null, '2027-01-01 00:00', 'Nop bao cao'],
    'họp khoa chủ nhật lúc 8:15' => ['hop', '2026-12-27 08:15', null, null, 'Họp khoa'],
    'gặp chị Mai 9h ngày 5/1' => ['su_kien', '2027-01-05 09:00', null, null, 'Gặp chị Mai'],
    'thứ Tư 30/12 họp tổ 13h30' => ['hop', '2026-12-30 13:30', null, null, 'Họp tổ'],
    'thứ Ba 30/12 họp tổ 13h30' => ['hop', '2026-12-30 13:30', null, null, 'Họp tổ', $X],
    'họp 3h mai' => ['hop', '2026-12-27 03:00', null, null, 'Họp', $X],
    'từ 20/12 đến 05/01 chấm thi' => ['du_an', '2026-12-20 00:00', '2027-01-05 00:00', null, 'Chấm thi', $X],
    'từ 4 đến 10/1 tập huấn cán bộ coi thi' => ['su_kien', '2027-01-04 00:00', '2027-01-10 00:00', null, 'Tập huấn cán bộ coi thi'],
    'từ tháng 1 đến tháng 5 viết giáo trình' => ['du_an', '2027-01-01 00:00', '2027-05-31 00:00', null, 'Viết giáo trình'],
    'ý tưởng: làm trò chơi ôn tập' => ['y_tuong', null, null, null, 'Làm trò chơi ôn tập'],
    'chốt dùng MySQL' => ['quyet_dinh', null, null, null, 'Chốt dùng MySQL'],
    'hôm qua họp khoa 14h' => ['hop', '2026-12-25 14:00', null, null, 'Họp khoa'],
    'deadline 17h 28/12 gửi đề cương' => ['thoi_han', null, null, '2026-12-28 17:00', 'Gửi đề cương'],
    'nghiên cứu hạn chế của mô hình' => ['da_lam', null, null, null, 'Nghiên cứu hạn chế của mô hình'],
    'đọc xong chương thứ 2' => ['da_lam', null, null, null, 'Đọc xong chương thứ 2'],
    'đã nộp báo cáo 30/11' => ['da_lam', null, null, null, 'Đã nộp báo cáo', false, '2026-11-30'],
    'soạn đề trong 2 giờ' => ['da_lam', null, null, null, 'Soạn đề trong 2 giờ'],
    'cần gọi phòng đào tạo' => ['da_lam', null, null, null, 'Cần gọi phòng đào tạo', $X],
    '31/2 họp' => ['da_lam', null, null, null, '31/2 họp', $X],
    'cúng rằm tháng chạp âm lịch ngày 15' => ['da_lam', null, null, null, 'Cúng rằm tháng chạp âm lịch ngày 15', $X],
    'hẹn bác sĩ 3 ngày nữa lúc 9h rưỡi' => ['su_kien', '2026-12-29 09:30', null, null, 'Hẹn bác sĩ'],
    'họp 9h-11h thứ năm' => ['hop', '2026-12-31 09:00', '2026-12-31 11:00', null, 'Họp'],
    'dạy 7-9h tối mai' => ['su_kien', '2026-12-27 19:00', '2026-12-27 21:00', null, 'Dạy'],
    '10h kém 15 họp nhóm' => ['hop', '2026-12-26 09:45', null, null, 'Họp nhóm'],
    'nộp hồ sơ 15/03/2027' => ['thoi_han', null, null, '2027-03-15 00:00', 'Nộp hồ sơ'],
    'thứ 5 vừa rồi chấm thi' => ['da_lam', null, null, null, 'Chấm thi', false, '2026-12-24'],
    'mai' => ['su_kien', '2026-12-27 00:00', null, null, 'Mai'],
    '30/12' => ['su_kien', '2026-12-30 00:00', null, null, '30/12'],
];

$sai = 0;
$so = 0;
$may = new DocCau();
$soSanh = function (string $ten, mixed $dung, mixed $co) use (&$sai, &$so): void {
    $so++;
    if ($dung !== $co) {
        $sai++;
        echo "SAI  $ten\n     cần: " . json_encode($dung, JSON_UNESCAPED_UNICODE) . "\n     có:  " . json_encode($co, JSON_UNESCAPED_UNICODE) . "\n";
    }
};
foreach ($cau as $c => $d) {
    $k = $may->doc((string) $c, $homNay);
    $cat = fn (?string $s): ?string => $s === null ? null : substr($s, 0, 16);
    $soSanh((string) $c, [$d[0], $d[1], $d[2], $d[3], $d[4], $d[5] ?? false, $d[6] ?? '2026-12-26'],
        [$k['loai'], $cat($k['bat_dau']), $cat($k['ket_thuc']), $cat($k['han']), $k['tieu_de'], $k['can_xem_lai'], $k['ngay']]);
}

$k = $may->doc('! nộp minh chứng 5/1 #kđcl #khoa-lý @soan-bai', $homNay);
$soSanh('nhãn, dự án, quan trọng', ['Nộp minh chứng', ['kđcl', 'khoa-lý'], 'soan-bai', true],
    [$k['tieu_de'], $k['nhan'], $k['du_an'], $k['quan_trong']]);
$k = $may->doc('viết thư cho a@b.vn, vui quá!', $homNay);
$soSanh('thư điện tử không phải dự án', [null, false, 'Viết thư cho a@b.vn, vui quá!'], [$k['du_an'], $k['quan_trong'], $k['tieu_de']]);
$k = $may->doc("họp tổ 8h\nnội dung: bàn kế hoạch 30/12", $homNay, '2026-12-20');
$soSanh('ghi bù, chỉ đọc dòng đầu', ['2026-12-20 08:00:00', 'Họp tổ', '2026-12-20'], [$k['bat_dau'], $k['tieu_de'], $k['ngay']]);
$k = $may->doc('đã chấm bài 30/12', new DateTimeImmutable('2027-01-03'));
$soSanh('việc đã làm lùi về năm trước', '2026-12-30', $k['ngay']);
$k = $may->doc("họp khoa ngày mai", $homNay);
$soSanh('dấu tổ hợp (gõ trên máy Mac)', 'hop', $may->doc(Normalizer::normalize('họp khoa ngày mai', Normalizer::FORM_D), $homNay)['loai']);
foreach (['', '   ', '!!!', '#', '@', '/', "\n", str_repeat('họp 30/12 ', 200)] as $la) {
    $may->doc($la, $homNay);
    $so++;
}

echo $sai === 0 ? "Đạt $so phép thử bộ đọc câu\n" : "$sai / $so phép thử sai\n";
exit($sai === 0 ? 0 : 1);
