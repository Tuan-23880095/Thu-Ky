<?php
declare(strict_types=1);

// Máy chủ thử của PHP không đọc .htaccess; trên hosting, tệp tĩnh không đi qua đây.
if (PHP_SAPI === 'cli-server' && preg_match('~/(assets/[A-Za-z0-9_./-]+\.(js|css|svg|png|ico|woff2))$~', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '', $m)
    && !str_contains($m[1], '..') && is_file(__DIR__ . '/' . $m[1])) {
    header('Content-Type: ' . ['js' => 'text/javascript', 'css' => 'text/css', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'ico' => 'image/x-icon', 'woff2' => 'font/woff2'][$m[2]]);
    readfile(__DIR__ . '/' . $m[1]);
    exit;
}

require __DIR__ . '/app/KhoiDong.php';

use ThuKy\Api;
use ThuKy\CauHinh;

ini_set('display_errors', '0');
header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; manifest-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");

try {
    $goc = CauHinh::goc();
} catch (\Throwable) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Thu Ký chưa được cấu hình trên máy chủ.');
}

$duong = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($duong === rtrim($goc, '/')) {
    header('Location: ' . $goc, true, 301);
    exit;
}
$con = str_starts_with($duong, $goc) ? substr($duong, strlen($goc)) : null;

if ($con !== null && str_starts_with($con, 'api/')) {
    Api::chay($_SERVER['REQUEST_METHOD'], rawurldecode(substr($con, 4)));
}

$h = fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$tinh = function (string $tep) use ($goc, $h): string {
    return $h($goc . 'assets/' . $tep . '?v=' . substr(hash_file('sha256', __DIR__ . '/assets/' . $tep), 0, 10));
};

if ($con === 'manifest.webmanifest') {
    header('Content-Type: application/manifest+json; charset=utf-8');
    echo json_encode([
        'name' => 'Thu Ký', 'short_name' => 'Thu Ký', 'lang' => 'vi', 'start_url' => $goc, 'scope' => $goc,
        'display' => 'standalone', 'background_color' => '#F6F7F3', 'theme_color' => '#1F4E79',
        'icons' => [
            ['src' => $goc . 'assets/anh/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
            ['src' => $goc . 'assets/anh/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($con !== '') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Không có trang này.');
}

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title>Thu Ký</title>
<meta name="robots" content="noindex">
<meta name="theme-color" content="#1F4E79" media="(prefers-color-scheme: light)">
<meta name="theme-color" content="#10212B" media="(prefers-color-scheme: dark)">
<link rel="manifest" href="<?= $h($goc) ?>manifest.webmanifest">
<link rel="icon" type="image/svg+xml" href="<?= $tinh('anh/favicon.svg') ?>">
<link rel="icon" type="image/x-icon" sizes="16x16 32x32 48x48" href="<?= $tinh('anh/favicon.ico') ?>">
<link rel="apple-touch-icon" sizes="180x180" href="<?= $tinh('anh/apple-touch-icon.png') ?>">
<link rel="stylesheet" href="<?= $tinh('thu-vien/event-calendar.min.css') ?>">
<link rel="stylesheet" href="<?= $tinh('app.css') ?>">
<script src="<?= $tinh('thu-vien/event-calendar.min.js') ?>" defer></script>
<script src="<?= $tinh('app.js') ?>" defer></script>
</head>
<body data-goc="<?= $h($goc) ?>" data-logo="<?= $tinh('anh/logo-sen.svg') ?>">
<div id="app"><p class="dang-tai">Đang tải…</p></div>
<div id="bao" role="status" aria-live="polite"></div>
<noscript>Trang này cần bật JavaScript.</noscript>
</body>
</html>
