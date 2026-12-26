<?php
declare(strict_types=1);

namespace ThuKy;

use DateTimeImmutable;

/**
 * Phân loại một lá thư và rút ra thời hạn, lịch hẹn. Chỉ dùng luật viết sẵn trên máy chủ này, không gửi thư cho dịch vụ nào.
 * Chỉ lấy ngày đi cùng chữ báo hạn hoặc báo lịch, và không sớm hơn ngày nhận thư.
 */
final class DocThu
{
    private const TOI_DA = 2; // số hạn và số lịch lấy từ một thư
    private const HAN = '(?:hạn (?:chót|cuối|nộp|đăng ký|gửi)|thời hạn|hạn\s*:|deadline|chậm nhất|muộn nhất|đến hết|hết hạn|trước\s+(?:ngày|\d|thứ|lúc)|trễ nhất|due date|no later than)';
    private const LICH = '(?:họp|thời gian|lúc|vào ngày|hội thảo|hội nghị|tập huấn|gác thi|coi thi|chấm thi|bảo vệ|seminar|webinar|workshop|meeting|diễn ra|tổ chức|khai mạc|khai giảng|lịch|buổi|kỳ thi|kiểm tra|bắt đầu|từ ngày)';
    private const BO_QUA = '(?:căn cứ|ban hành|ký ngày|sinh ngày|cấp ngày|kèm theo|theo (?:thông báo|công văn|quyết định|tờ trình|kế hoạch) số)';
    private const CAN_LAM = '(?:đề nghị|vui lòng|kính (?:mong|nhờ|mời)|yêu cầu|phản hồi|xác nhận|nhờ (?:thầy|cô|anh|chị|bạn)|please|cần (?:nộp|gửi|bổ sung|hoàn thành))';
    private const THANG = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];

    /** @param ?string $tuNgay bỏ hạn và lịch trước ngày này. @return array{nhom:string, muc:list<array>} */
    public static function doc(string $tieuDe, string $noiDung, string $luc, ?string $tuNgay = null): array
    {
        $ngayNhan = new DateTimeImmutable(substr($luc, 0, 10));
        $than = self::boTrichDan($noiDung);
        $co = ['han' => [], 'lich' => []];
        foreach (array_slice(array_merge([$tieuDe], self::cacCau($than)), 0, 300) as $cau) {
            $m = self::docCau($cau, $ngayNhan, max($tuNgay ?? '', substr($luc, 0, 10)));
            if ($m === null) {
                continue;
            }
            $kieu = $m['han'] !== null ? 'han' : 'lich';
            $ngay = substr($m['han'] ?? $m['bat_dau'], 0, 10);
            // Tiêu đề hay nói ngày, thân thư nói thêm giờ: cùng một ngày thì giữ câu có giờ.
            if (!isset($co[$kieu][$ngay]) || ($co[$kieu][$ngay]['ca_ngay'] && !$m['ca_ngay'])) {
                $co[$kieu][$ngay] = $m;
            }
        }
        $ten = self::tenMuc($tieuDe);
        $muc = [];
        foreach ($co as $kieu => $ds) {
            $du = count($ds) > self::TOI_DA;
            foreach (array_slice($ds, 0, self::TOI_DA, true) as $ngay => $m) {
                if ($du) {
                    $m['ly_do'] = trim('Thư còn ngày khác, hãy mở thư. ' . $m['ly_do']);
                }
                $muc[] = ['khoa' => "$kieu:$ngay", 'loai' => $kieu === 'lich' && preg_match('~(?<!\p{L})(?:họp|meeting)(?!\p{L})~iu', $tieuDe) ? 'hop' : $m['loai'], 'tieu_de' => $ten ?? mb_substr($m['cau'], 0, 200)] + $m;
            }
        }
        $nhom = match (true) {
            $co['han'] !== [] => 'han',
            $co['lich'] !== [] => 'lich',
            preg_match('~(?<!\p{L})' . self::CAN_LAM . '(?!\p{L})~iu', $tieuDe . "\n" . $than) === 1 => 'can_lam',
            default => 'tin',
        };
        return ['nhom' => $nhom, 'muc' => $muc];
    }

    private static function docCau(string $cau, DateTimeImmutable $ngayNhan, string $tuNgay): ?array
    {
        $co = fn (string $mau): bool => preg_match('~(?<!\p{L})' . $mau . '~iu', $cau) === 1;
        $han = $co(self::HAN);
        if ((!$han && !$co(self::LICH)) || $co(self::BO_QUA)) {
            return null;
        }
        $sach = self::ngayTiengAnh($cau);
        // Phải nói rõ ngày: 05/01, 5 tháng 1, thứ Hai, ngày mai. Chỉ có giờ thì không đủ.
        if (!preg_match('~(?<![\d/.-])\d{1,2}[/.-]\d{1,2}(?:[/.-]\d{2,4})?(?![\d/])|\d{1,2}\s*tháng\s*\d|(?<!\p{L})(?:thứ\s*(?:hai|ba|tư|năm|sáu|bảy|[2-7])|chủ nhật|ngày mai|hôm nay|(?:sáng|chiều|tối) (?:nay|mai))(?!\p{L})~iu', $sach)) {
            return null;
        }
        // Bỏ dấu lệnh của ô ghi nhanh, và chữ kể việc đã xong vốn làm bộ đọc câu lùi năm.
        $sach = preg_replace(['~[#@!]~u', '~(?<!\p{L})(?:đã|vừa|xong|hoàn thành|hoàn tất|ý tưởng|quyết định|chốt)(?!\p{L})~iu', '~(\d{1,2})\s*[hg]\s*:?\s*(\d{2})(?!\d)~u', '~(?<!\p{L})đến hết(?!\p{L})~iu'], [' ', ' ', '$1h$2', 'đến'], $sach);
        $d = (new DocCau())->doc(($han ? 'hạn ' : 'dự ') . $sach, $ngayNhan);
        $kq = ['bat_dau' => $d['bat_dau'], 'ket_thuc' => $d['ket_thuc'], 'han' => $d['han'], 'ca_ngay' => $d['ca_ngay'], 'ly_do' => $d['ly_do'], 'cau' => $cau];
        if ($han && $kq['han'] === null) {
            // "đăng ký từ 04/01 đến hết 08/01": hạn là ngày cuối.
            $kq = ['han' => $kq['ket_thuc'] ?? $kq['bat_dau'], 'bat_dau' => null, 'ket_thuc' => null] + $kq;
        }
        $moc = $kq['han'] ?? $kq['bat_dau'];
        // "3/4 sinh viên" trong thư thường là phân số.
        if ($moc === null || str_contains($d['ly_do'], 'phân số') || ($kq['ket_thuc'] ?? $moc) < $tuNgay || $moc > $ngayNhan->modify('+18 months')->format('Y-m-d H:i:s')) {
            return null;
        }
        return ['loai' => $kq['han'] !== null ? 'thoi_han' : ($d['loai'] === 'hop' ? 'hop' : 'su_kien')] + $kq;
    }

    /** @return list<string> */
    private static function cacCau(string $than): array
    {
        $than = preg_replace('~\[([^\]\n]*)\]\([^)\n]*\)~u', '$1', $than);
        $than = preg_replace(['~https?://\S+~iu', '~\S+@\S+\.\S+~u', '~[ \t\x{00a0}]+~u', '~[*_|]+~u'], [' ', ' ', ' ', ' '], $than);
        // "Thời gian:" đứng riêng một dòng thì đi cùng dòng sau.
        $than = preg_replace('~:\s*\n+\s*~u', ': ', $than);
        $cau = [];
        foreach (preg_split('~\n+|(?<=[.;!?])\s+(?=[\p{Lu}\d-])~u', $than) as $c) {
            $c = trim($c, " \t-•+");
            if (mb_strlen($c) >= 6 && mb_strlen($c) <= 600) {
                $cau[] = $c;
            }
        }
        return $cau;
    }

    /** Thư trả lời hay chép lại thư cũ; ngày trong phần chép lại không phải tin mới. */
    private static function boTrichDan(string $s): string
    {
        $s = preg_split('~^(?:On .{5,200}wrote:|(?:Vào|Ngày|Lúc) .{5,200}(?:đã viết|viết):|-{2,}\s*Original Message.*|_{10,})\s*$~imsuU', $s, 2)[0];
        $s = preg_replace('~^>.*$~mu', '', $s);
        return preg_split('~^-- ?$~mu', $s, 2)[0];
    }

    private static function tenMuc(string $s): ?string
    {
        $s = trim(preg_replace('~^(?:\s*(?:re|fwd?|tr|chuyển tiếp|trả lời)\s*:\s*)+~iu', '', $s));
        return $s === '' ? null : mb_substr($s, 0, 300);
    }

    /** "January 5, 2027" và "5 Jan 2027" thành 5/1/2027. */
    private static function ngayTiengAnh(string $s): string
    {
        $t = '(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?';
        $doi = fn (string $d, string $th, string $n): string => (int) $d . '/' . self::THANG[strtolower($th)] . ($n === '' ? '' : "/$n");
        $s = preg_replace_callback("~\\b$t\\s+(\\d{1,2})(?:st|nd|rd|th)?(?:,?\\s+(\\d{4}))?\\b~i", fn (array $m): string => $doi($m[2], $m[1], $m[3] ?? ''), $s);
        return preg_replace_callback("~\\b(\\d{1,2})(?:st|nd|rd|th)?\\s+$t(?:,?\\s+(\\d{4}))?\\b~i", fn (array $m): string => $doi($m[1], $m[2], $m[3] ?? ''), $s);
    }
}
