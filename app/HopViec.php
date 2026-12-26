<?php
declare(strict_types=1);

namespace ThuKy;

use PDO;

/** Đọc (và chỉ đọc) việc có hạn trong Hộp việc để hiện mờ trên lịch. Không chép gì sang Thu Ký. */
final class HopViec
{
    private static function mo(): ?PDO
    {
        $tep = CauHinh::lay('hop_viec', dirname(__DIR__, 3) . '/hopviec-data/hopviec.sqlite');
        if (!is_string($tep) || !is_file($tep)) {
            return null;
        }
        return new PDO('sqlite:' . $tep, null, null, [
            PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 2,
        ]);
    }

    /** Mọi dự án, việc và kế hoạch OPPM, theo id. null khi không đọc được. */
    public static function tatCa(): ?array
    {
        try {
            $db = self::mo();
            if ($db === null) {
                return null;
            }
            $db->beginTransaction(); // Ba lần đọc phải thấy cùng một thời điểm.
            $kq = ['du_an' => array_column($db->query('SELECT id, name, due, status, created_at FROM projects')->fetchAll(), null, 'id'),
                'viec' => array_column($db->query('SELECT id, project_id, title, who, due, status FROM tasks')->fetchAll(), null, 'id'), 'oppm' => []];
            if ($db->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'oppm'")->fetchColumn()) {
                foreach ($db->query('SELECT project_id, plan FROM oppm')->fetchAll() as $o) {
                    $kq['oppm'][$o['project_id']] = json_decode($o['plan'], true) ?: [];
                }
            }
            $db->commit();
            return $kq;
        } catch (\PDOException $e) {
            error_log('Thu Ky: khong doc duoc Hop viec, ma ' . $e->getCode());
            return null;
        }
    }

    public static function motViec(string $id): ?array
    {
        return self::tatCa()['viec'][$id] ?? null;
    }

    /** @return array{co:bool, muc:list<array>} co = false khi chưa đọc được Hộp việc */
    public static function trongKhoang(string $tu, string $den): array
    {
        try {
            $db = self::mo();
            if ($db === null) {
                return ['co' => false, 'muc' => []];
            }
            $l = $db->prepare("SELECT 'viec' AS kieu, t.id, t.title AS tieu_de, t.due AS han, t.who AS nguoi, COALESCE(p.name, '') AS du_an
                FROM tasks t LEFT JOIN projects p ON p.id = t.project_id
                WHERE t.status NOT IN ('xong', 'done') AND t.due >= :tu AND t.due < :den AND length(t.due) = 10
                UNION ALL
                SELECT 'du_an', id, name, due, '', '' FROM projects WHERE status = 'mo' AND due >= :tu AND due < :den AND length(due) = 10
                ORDER BY han LIMIT 1000");
            $l->execute(['tu' => $tu, 'den' => $den]);
            // Mục đã điền vào Thu Ký thì không hiện thêm bản chỉ đọc.
            $da = array_flip(array_column(CSDL::tatCa('SELECT ma FROM nguon_muc WHERE nguon IN ("hop_viec", "hop_viec_da")'), 'ma'));
            return ['co' => true, 'muc' => array_values(array_filter($l->fetchAll(),
                fn (array $v): bool => !isset($da[($v['kieu'] === 'du_an' ? 'da:' : 'viec:') . $v['id']])))];
        } catch (\PDOException $e) {
            // Hộp việc đang bận hoặc đổi cấu trúc: lịch riêng vẫn phải chạy.
            error_log('Thu Ky: khong doc duoc Hop viec, ma ' . $e->getCode());
            return ['co' => false, 'muc' => []];
        }
    }
}
