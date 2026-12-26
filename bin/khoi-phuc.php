<?php
declare(strict_types=1);

// Thay toàn bộ nhật ký bằng một bản sao lưu.
// Cách dùng: php bin/khoi-phuc.php <tệp .json hoặc .json.gz> --dong-y
PHP_SAPI === 'cli' || exit;
require __DIR__ . '/../app/KhoiDong.php';

$tep = $argv[1] ?? '';
if ($tep === '') {
    exit("Cách dùng: php bin/khoi-phuc.php <tệp sao lưu> --dong-y\n");
}
$d = ThuKy\SaoLuu::doc($tep);
echo 'Bản sao lưu lúc ' . $d['luc'] . ', ' . count($d['bang']['muc'] ?? []) . " mục.\n";
if (!in_array('--dong-y', $argv, true)) {
    exit("Lệnh này thay toàn bộ nhật ký hiện có. Thêm --dong-y để thực hiện.\n");
}
echo 'Đã giữ bản hiện tại tại ' . ThuKy\SaoLuu::taoBan('-truoc-khoi-phuc') . "\n";
foreach (ThuKy\SaoLuu::khoiPhuc($tep) as $bang => $so) {
    echo "  $bang: $so\n";
}
echo "Đã khôi phục.\n";
