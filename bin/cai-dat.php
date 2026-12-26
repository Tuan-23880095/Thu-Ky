<?php
declare(strict_types=1);

// Tạo hoặc nâng cấp các bảng. Chạy lại bao nhiêu lần cũng được, không mất dữ liệu.
PHP_SAPI === 'cli' || exit;
require __DIR__ . '/../app/KhoiDong.php';

echo 'Đã chạy: ' . implode(', ', ThuKy\CSDL::caiDat()) . "\n";
