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

    /** Mọi việc kèm ngày xong thật (lúc được duyệt), để làm báo cáo. null khi không đọc được. */
    public static function deBaoCao(): ?array
    {
        try {
            $db = self::mo();
            if ($db === null) {
                return null;
            }
            $db->beginTransaction();
            $coLog = $db->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'log'")->fetchColumn();
            $duyet = $coLog ? $db->query("SELECT task_id, MAX(ts) FROM log WHERE action = 'approve' GROUP BY task_id")->fetchAll(PDO::FETCH_KEY_PAIR) : [];
            $viec = $db->query('SELECT * FROM tasks')->fetchAll();
            $duAn = $db->query('SELECT id, name FROM projects')->fetchAll(PDO::FETCH_KEY_PAIR);
            $db->commit();
        } catch (\PDOException $e) {
            error_log('Thu Ky: khong doc duoc Hop viec, ma ' . $e->getCode());
            return null;
        }
        // Giờ trong Hộp việc có thể mang múi giờ khác, đổi về giờ của trang.
        $ngay = fn (?string $s): ?string => ($t = strtotime((string) $s)) === false || (string) $s === '' ? null : date('Y-m-d', $t);
        $kq = ['du_an' => $duAn, 'viec' => [], 'oppm_co_viec' => [], 'dau' => null];
        foreach ($viec as $t) {
            $xong = in_array($t['status'], ['xong', 'done'], true);
            $lucDuyet = $ngay($duyet[$t['id']] ?? null);
            $han = preg_match('/^\d{4}-\d{2}-\d{2}$/', $t['due']) ? $t['due'] : null;
            $tao = $ngay($t['created_at'] ?? null);
            $kq['dau'] = $tao === null ? $kq['dau'] : min($kq['dau'] ?? $tao, $tao);
            $kq['viec'][$t['id']] = ['title' => $t['title'], 'who' => $t['who'], 'project_id' => $t['project_id'], 'grp' => trim((string) ($t['grp'] ?? '')), 'han' => $han,
                'xong' => $xong ? $lucDuyet ?? $ngay($t['updated_at'] ?? null) ?? $han : null, 'uoc' => $xong && $lucDuyet === null];
        }
        foreach (self::tatCa()['oppm'] ?? [] as $pid => $o) {
            foreach (is_array($o['rows'] ?? null) ? $o['rows'] : [] as $r) {
                if (array_filter($r['taskIds'] ?? [], fn ($t): bool => isset($kq['viec'][$t])) !== []) {
                    $kq['oppm_co_viec']["$pid:{$r['id']}"] = true;
                }
            }
        }
        return $kq;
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
