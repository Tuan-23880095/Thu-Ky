<?php
declare(strict_types=1);

namespace ThuKy;

spl_autoload_register(function (string $lop): void {
    if (str_starts_with($lop, 'ThuKy\\')) {
        $tep = __DIR__ . '/' . substr($lop, 6) . '.php';
        if (is_file($tep)) {
            require $tep;
        }
    }
});

date_default_timezone_set('Asia/Ho_Chi_Minh');
mb_internal_encoding('UTF-8');
