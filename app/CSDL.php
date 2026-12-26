<?php
declare(strict_types=1);

namespace ThuKy;

use PDO;
use PDOStatement;

final class CSDL
{
    private static ?PDO $pdo = null;

    public static function ketNoi(): PDO
    {
        if (self::$pdo === null) {
            $c = CauHinh::lay('csdl');
            self::$pdo = new PDO(
                sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['may'], $c['cong'] ?? 3306, $c['ten']),
                $c['nguoi_dung'],
                $c['mat_khau'],
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]
            );
            self::$pdo->exec("SET time_zone = '+07:00', sql_mode = 'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");
        }
        return self::$pdo;
    }

    public static function chay(string $sql, array $thamSo = []): PDOStatement
    {
        $lenh = self::ketNoi()->prepare($sql);
        $lenh->execute(array_map(fn ($v) => is_bool($v) ? (int) $v : $v, $thamSo));
        return $lenh;
    }

    public static function mot(string $sql, array $thamSo = []): ?array
    {
        return self::chay($sql, $thamSo)->fetch() ?: null;
    }

    public static function tatCa(string $sql, array $thamSo = []): array
    {
        return self::chay($sql, $thamSo)->fetchAll();
    }

    public static function giaoDich(callable $viec): mixed
    {
        $pdo = self::ketNoi();
        if ($pdo->inTransaction()) {
            return $viec();
        }
        $pdo->beginTransaction();
        try {
            $kq = $viec();
            $pdo->commit();
            return $kq;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Chạy mọi tệp trong sql/ theo thứ tự. Mỗi tệp phải chạy lại được mà không mất dữ liệu. */
    public static function caiDat(): array
    {
        $daChay = [];
        foreach (glob(dirname(__DIR__) . '/sql/*.sql') as $tep) {
            $sql = preg_replace('/^--.*$/m', '', (string) file_get_contents($tep));
            foreach (preg_split('/;\s*(?:\n|$)/', $sql) as $lenh) {
                if (trim($lenh) !== '') {
                    self::ketNoi()->exec($lenh);
                }
            }
            $daChay[] = basename($tep);
        }
        return $daChay;
    }
}
