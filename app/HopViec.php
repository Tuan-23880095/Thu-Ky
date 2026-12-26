<?php
declare(strict_types=1);

namespace ThuKy;

use PDO;

/** Đọc (và chỉ đọc) việc có hạn trong Hộp việc để hiện mờ trên lịch. Không chép gì sang Thu Ký. */
final class HopViec
{
    /** @return array{co:bool, muc:list<array>} co = false khi chưa đọc được Hộp việc */
    public static function trongKhoang(string $tu, string $den): array
    {
        $tep = CauHinh::lay('hop_viec', dirname(__DIR__, 3) . '/hopviec-data/hopviec.sqlite');
        if (!is_string($tep) || !is_file($tep)) {
            return ['co' => false, 'muc' => []];
        }
        try {
            $db = new PDO('sqlite:' . $tep, null, null, [
                PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY,
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 2,
            ]);
            $l = $db->prepare("SELECT 'viec' AS kieu, t.id, t.title AS tieu_de, t.due AS han, t.who AS nguoi, COALESCE(p.name, '') AS du_an
                FROM tasks t LEFT JOIN projects p ON p.id = t.project_id
                WHERE t.status NOT IN ('xong', 'done') AND t.due >= :tu AND t.due < :den AND length(t.due) = 10
                UNION ALL
                SELECT 'du_an', id, name, due, '', '' FROM projects WHERE status = 'mo' AND due >= :tu AND due < :den AND length(due) = 10
                ORDER BY han LIMIT 1000");
            $l->execute(['tu' => $tu, 'den' => $den]);
            return ['co' => true, 'muc' => $l->fetchAll()];
        } catch (\PDOException $e) {
            // Hộp việc đang bận hoặc đổi cấu trúc: lịch riêng vẫn phải chạy.
            error_log('Thu Ky: khong doc duoc Hop viec, ma ' . $e->getCode());
            return ['co' => false, 'muc' => []];
        }
    }
}
