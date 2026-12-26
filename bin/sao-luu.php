<?php
declare(strict_types=1);

// Chạy mỗi đêm: cập nhật phần điền sẵn từ Hộp việc, xuất toàn bộ dữ liệu ra tệp nén, rồi dọn thùng rác quá 30 ngày.
PHP_SAPI === 'cli' || exit;
require __DIR__ . '/../app/KhoiDong.php';

if (ThuKy\DienSan::trangThaiHopViec()['lan_cuoi'] !== null) {
    try {
        $d = ThuKy\DienSan::tuHopViec();
        echo date('Y-m-d H:i:s') . " điền từ Hộp việc: thêm {$d['them']}, sửa {$d['sua']}, bỏ {$d['bo']}\n";
    } catch (Throwable $e) {
        // Không điền được thì vẫn phải sao lưu.
        echo date('Y-m-d H:i:s') . ' chưa điền được từ Hộp việc: ' . $e::class . "\n";
    }
}
$tep = ThuKy\SaoLuu::taoBan();
echo date('Y-m-d H:i:s') . ' đã lưu ' . basename($tep) . ' (' . filesize($tep) . " byte)\n";
$so = ThuKy\KhoMuc::donThungRac();
echo date('Y-m-d H:i:s') . " đã xoá hẳn $so ghi chép trong thùng rác\n";
