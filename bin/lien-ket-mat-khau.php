<?php
declare(strict_types=1);

// Tạo liên kết đặt mật khẩu dùng một lần. Cách dùng: php bin/lien-ket-mat-khau.php [số giờ, mặc định 24]
PHP_SAPI === 'cli' || exit;
require __DIR__ . '/../app/KhoiDong.php';

$gio = max(1, min(168, (int) ($argv[1] ?? 24)));
echo ThuKy\DangNhap::taoLienKet($gio) . "\nDùng được một lần, trong $gio giờ.\n";
