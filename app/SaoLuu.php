<?php
declare(strict_types=1);

namespace ThuKy;

/** Xuất toàn bộ dữ liệu, sao lưu mỗi đêm và khôi phục. */
final class SaoLuu
{
    private const KIEU = 'thu-ky-sao-luu';
    /** Thứ tự nạp lại. Không có mật khẩu, phiên đăng nhập hay liên kết đặt mật khẩu. Thư trường lấy lại được từ hộp thư nên không nằm ở đây. */
    private const BANG = ['loai', 'ghi_chep', 'muc', 'nhan', 'muc_nhan', 'muc_lich_su', 'cai_dat', 'tong_ket', 'co_van_hoi', 'de_xuat', 'nguon_muc', 'nhat_ky', 'danh_gia', 'danh_gia_tieu_chi', 'danh_gia_viec', 'thuoc', 'tep_thu'];
    /** Bảng thêm sau bản đầu tiên: bản sao lưu cũ không có thì giữ nguyên dữ liệu đang có. */
    private const BANG_THEM = ['cai_dat', 'tong_ket', 'co_van_hoi', 'de_xuat', 'nguon_muc', 'nhat_ky', 'danh_gia', 'danh_gia_tieu_chi', 'danh_gia_viec', 'thuoc', 'tep_thu'];

    public static function duLieu(): array
    {
        return CSDL::giaoDich(function (): array {
            $kq = ['kieu' => self::KIEU, 'phien_ban' => 1, 'luc' => date('c'), 'bang' => []];
            foreach (self::BANG as $b) {
                // Mã mới có thể lên trước lệnh cài đặt: bảng chưa có thì bỏ qua, đừng làm hỏng bản sao lưu.
                if (!in_array($b, self::BANG_THEM, true) || CSDL::mot('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$b])) {
                    $kq['bang'][$b] = CSDL::tatCa("SELECT * FROM `$b`");
                }
            }
            return $kq;
        });
    }

    public static function json(): string
    {
        return json_encode(self::duLieu(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** Ghi một bản nén rồi xoá các bản cũ quá số lượng giữ lại. */
    public static function taoBan(string $duoi = ''): string
    {
        $thuMuc = (string) CauHinh::lay('thu_muc_sao_luu');
        if (!is_dir($thuMuc) && !mkdir($thuMuc, 0700, true)) {
            throw new \RuntimeException('Không tạo được thư mục sao lưu');
        }
        $tep = $thuMuc . '/thu-ky-' . date('Ymd-His') . $duoi . '.json.gz';
        $tam = $tep . '.tam';
        $nen = gzencode(self::json(), 9);
        if (file_put_contents($tam, $nen) !== strlen($nen) || !chmod($tam, 0600) || !rename($tam, $tep)) {
            throw new \RuntimeException('Không ghi được bản sao lưu');
        }
        self::doc($tep); // Đọc lại ngay để chắc chắn bản vừa ghi dùng được.
        // Chỉ dọn bản tự động hằng đêm; bản chụp trước khi khôi phục được giữ lại.
        $cu = array_filter(glob($thuMuc . '/thu-ky-*.json.gz') ?: [], fn (string $t): bool => (bool) preg_match('/thu-ky-\d{8}-\d{6}\.json\.gz$/', $t));
        rsort($cu);
        foreach (array_slice($cu, max(1, (int) CauHinh::lay('so_ban_sao_luu', 30))) as $t) {
            unlink($t);
        }
        return $tep;
    }

    public static function doc(string $tep): array
    {
        $tho = @file_get_contents($tep);
        if ($tho === false) {
            throw new \RuntimeException('Không đọc được tệp ' . $tep);
        }
        if (str_starts_with($tho, "\x1f\x8b")) {
            $tho = gzdecode($tho);
        }
        $d = json_decode((string) $tho, true);
        if (!is_array($d) || ($d['kieu'] ?? '') !== self::KIEU || !is_array($d['bang'] ?? null)) {
            throw new \RuntimeException('Tệp này không phải bản sao lưu Thu Ký');
        }
        return $d;
    }

    /** Thay toàn bộ nhật ký bằng nội dung bản sao lưu. Lỗi giữa chừng thì dữ liệu cũ còn nguyên. */
    public static function khoiPhuc(string $tep): array
    {
        $d = self::doc($tep);
        $bang = array_values(array_filter(self::BANG, fn (string $b): bool => isset($d['bang'][$b]) || !in_array($b, self::BANG_THEM, true)));
        foreach ($bang as $b) {
            if (!is_array($d['bang'][$b] ?? null)) {
                throw new \RuntimeException("Bản sao lưu thiếu bảng $b");
            }
        }
        return CSDL::giaoDich(function () use ($d, $bang): array {
            foreach (array_reverse($bang) as $b) {
                CSDL::chay("DELETE FROM `$b`");
            }
            $dem = [];
            $duAn = [];
            foreach ($bang as $b) {
                $coCot = array_column(CSDL::tatCa("SHOW COLUMNS FROM `$b`"), 'Field');
                foreach ($d['bang'][$b] as $dong) {
                    if ($b === 'muc' && $dong['du_an_id'] !== null) {
                        // Mục có thể trỏ tới dự án nạp sau nó; gắn lại ở cuối.
                        $duAn[$dong['id']] = $dong['du_an_id'];
                        $dong['du_an_id'] = null;
                    }
                    $dong = array_intersect_key($dong, array_flip($coCot));
                    CSDL::chay("INSERT INTO `$b` (`" . implode('`,`', array_keys($dong)) . '`) VALUES (' . implode(',', array_fill(0, count($dong), '?')) . ')', array_values($dong));
                }
                $dem[$b] = count($d['bang'][$b]);
            }
            foreach ($duAn as $id => $da) {
                CSDL::chay('UPDATE muc SET du_an_id = ? WHERE id = ?', [$da, $id]);
            }
            return $dem;
        });
    }

    /** Một tệp HTML tự đọc được, xếp theo ngày. */
    public static function html(): string
    {
        $h = fn (?string $s): string => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $ngayVn = fn (string $s, bool $caNgay): string => date($caNgay ? 'd/m/Y' : 'd/m/Y H:i', strtotime($s));
        $ra = '<!doctype html><html lang="vi"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Nhật ký Thu Ký</title>'
            . '<style>body{font:16px/1.6 system-ui,sans-serif;max-width:44rem;margin:2rem auto;padding:0 1rem;color:#10212B}h2{color:#1F4E79;margin-top:2rem;font-size:1.15rem}li{margin:.4rem 0}small{color:#4A5B66}</style>'
            . '<h1>Nhật ký Thu Ký</h1><p><small>Xuất lúc ' . date('H:i d/m/Y') . '</small></p>';
        $tongKet = [];
        foreach (CSDL::tatCa('SELECT * FROM tong_ket WHERE noi_dung <> "" ORDER BY tu_ngay DESC') as $t) {
            $tongKet[] = '<h3>' . ($t['ky'] === 'ngay' ? 'Ngày ' : 'Tuần từ ') . date('d/m/Y', strtotime($t['tu_ngay'])) . '</h3><p>' . nl2br($h($t['noi_dung'])) . '</p>';
        }
        $so = array_map(fn (array $t): string => '<h3>' . date('d/m/Y', strtotime($t['ngay'])) . '</h3><p>' . nl2br($h($t['noi_dung'])) . '</p>',
            CSDL::tatCa('SELECT ngay, noi_dung FROM nhat_ky WHERE noi_dung <> "" ORDER BY ngay DESC'));
        $ngay = null;
        foreach (CSDL::tatCa('SELECT g.ngay, g.noi_dung, m.*, l.ten AS loai_ten FROM muc m JOIN ghi_chep g ON g.id = m.ghi_chep_id
            JOIN loai l ON l.ma = m.loai WHERE m.xoa_luc IS NULL ORDER BY g.ngay DESC, g.luc, m.id') as $m) {
            if ($m['ngay'] !== $ngay) {
                $ra .= ($ngay === null ? '' : '</ul>') . '<h2>' . date('d/m/Y', strtotime($m['ngay'])) . '</h2><ul>';
                $ngay = $m['ngay'];
            }
            $caNgay = (bool) $m['ca_ngay'];
            $luc = match (true) {
                $m['han'] !== null => 'hạn ' . $ngayVn($m['han'], $caNgay),
                $m['bat_dau'] !== null => $ngayVn($m['bat_dau'], $caNgay) . ($m['ket_thuc'] !== null ? ' đến ' . $ngayVn($m['ket_thuc'], $caNgay) : ''),
                default => '',
            };
            $ra .= '<li><strong>' . $h($m['tieu_de']) . '</strong> <small>' . $h($m['loai_ten']) . ($luc !== '' ? ', ' . $luc : '')
                . ($m['trang_thai'] === 'xong' ? ', đã xong' : ($m['trang_thai'] === 'huy' ? ', đã huỷ' : '')) . '</small><br>' . nl2br($h($m['noi_dung'])) . '</li>';
        }
        return $ra . ($ngay === null ? '<p>Chưa có ghi chép nào.</p>' : '</ul>') . ($tongKet === [] ? '' : '<h2>Tổng kết</h2>' . implode('', $tongKet)) . ($so === [] ? '' : '<h2>Sổ nhật ký</h2>' . implode('', $so)) . '</html>';
    }
}
