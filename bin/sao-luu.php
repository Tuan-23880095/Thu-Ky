<?php
declare(strict_types=1);

// Chạy mỗi đêm: xuất toàn bộ dữ liệu ra tệp nén, rồi dọn thùng rác quá 30 ngày.
PHP_SAPI === 'cli' || exit;
require __DIR__ . '/../app/KhoiDong.php';

$tep = ThuKy\SaoLuu::taoBan();
echo date('Y-m-d H:i:s') . ' đã lưu ' . basename($tep) . ' (' . filesize($tep) . " byte)\n";
$so = ThuKy\KhoMuc::donThungRac();
echo date('Y-m-d H:i:s') . " đã xoá hẳn $so ghi chép trong thùng rác\n";
