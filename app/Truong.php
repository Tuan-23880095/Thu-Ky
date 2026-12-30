<?php
declare(strict_types=1);

namespace ThuKy;

/**
 * Nhãn "Trường": việc nào thuộc công việc ở trường đại học, việc nào là cá nhân (dạy kèm, việc nhà).
 * Nhãn tính bằng luật mỗi lần đọc, không gọi AI, nên việc cũ và mới đều có ngay. Người dùng chọn tay thì chỗ đó thắng luật.
 * Bỏ sót việc của trường thì thiệt cho hồ sơ đánh giá: có dấu hiệu hai phía hoặc không có dấu hiệu nào thì trả "chua_ro" để người dùng xem.
 */
final class Truong
{
    public const TEN = ['truong' => 'Trường', 'ca_nhan' => 'Cá nhân', 'chua_ro' => 'Chưa rõ'];

    private const DAU_TRUONG = '/ (?:đại học khoa học tự nhiên|đh khtn|trường (?:đh|đại học)|hcmus|bộ môn|(?:văn phòng|trưởng|họp|ban chủ nhiệm) khoa|khoa địa chất|công đoàn|cố vấn học tập|gi[aả]ng vi[eê]n'
        . '|sinh viên|sv|cao học|nghiên cứu sinh|kh[oó][aá] luận|luận văn|luận án|học phần|thực tập|giáo trình|[a-z]{3}\d{5}(?: \d\w+)?|học bổng|tuyển sinh|tvts\d?'
        . '|coi thi|canh thi|gác thi|gac thi|chấm thi|viên chức|pl 2a|đgxl|đgvc|đánh giá xếp loại|vc nlđ|người lao động'
        . '|đề tài|nghiệm thu|hội nghị|hội thảo|seminar|oral|abstract|bài báo|tạp chí|khcn|nckh|liêm chính|[ct]20\d\d \d+(?: \d+)?'
        . '|địa chất|khoáng vật|khoáng sản|thạch học|cổ sinh|địa h[oó][aá]|cơ học đất|văn nghệ) /u';
    private const DAU_CA_NHAN = '/ (?:dạy kèm|gia sư|học sinh|kntt|ctst|cánh diều|kết nối tri thức|chân trời sáng tạo|luyện thi|chuyên toán|đgnl|đánh giá năng lực|tsa|hsa|thpt|thcs'
        . '|(?:lớp|toán|vật l[íý]|h[oó][aá]|khtn|tiếng anh|ngữ văn) (?:[1-9]|1[0-2])|xổ số|xsmn|giá vàng|mua vàng|cà phê|giảm cân|khám bệnh|sinh nhật|đám cưới|đám giỗ) /u';

    private static ?array $tay = null;
    private static ?array $tuKhoa = null;

    /** @return array{thuoc:string, tay:bool} */
    public static function xet(string $khoa, string $tieuDe, ?string $duAn, array $nhan = [], bool $tuThuTruong = false): array
    {
        if (self::$tay === null) {
            self::$tay = self::coBang() ? array_column(CSDL::tatCa('SELECT khoa, thuoc FROM thuoc'), 'thuoc', 'khoa') : [];
        }
        return isset(self::$tay[$khoa]) ? ['thuoc' => self::$tay[$khoa], 'tay' => true] : ['thuoc' => self::doan($tieuDe, $duAn, $nhan, $tuThuTruong), 'tay' => false];
    }

    public static function doan(string $tieuDe, ?string $duAn, array $nhan = [], bool $tuThuTruong = false): string
    {
        foreach ($nhan as $n) {
            $n = str_replace(['-', '_', ' ', '#'], '', DocCau::boDau(mb_strtolower($n)));
            if ($n === 'truong' || $n === 'canhan') {
                return $n === 'truong' ? 'truong' : 'ca_nhan';
            }
        }
        $td = self::chuan($tieuDe . ' . ' . implode(' . ', $nhan));
        $da = self::chuan((string) $duAn);
        [$them, $themCaNhan] = self::tuKhoa();
        $co = fn (string $chu, array $ds): bool => array_filter($ds, fn (string $k): bool => str_contains($chu, $k)) !== [];
        if ($co($td, $them) || $co($da, $them)) {
            return 'truong'; // Từ khoá người dùng tự đặt cho trường luôn thắng, để không sót.
        }
        [$tdTruong, $daTruong] = [preg_match(self::DAU_TRUONG, $td) === 1, preg_match(self::DAU_TRUONG, $da) === 1];
        $caNhan = fn (string $chu): bool => preg_match(self::DAU_CA_NHAN, $chu) === 1 || $co($chu, $themCaNhan);
        $daCaNhan = $caNhan($da);
        return match (true) {
            $tdTruong || $daTruong => $daCaNhan || $caNhan($td) ? 'chua_ro' : 'truong',
            $daCaNhan || $caNhan($td) => $tuThuTruong ? 'chua_ro' : 'ca_nhan',
            default => $tuThuTruong ? 'truong' : 'chua_ro',
        };
    }

    /** Chọn tay cho nhiều việc. thuoc rỗng: trả về cho luật tự nhận. */
    public static function dat(array $d): array
    {
        $khoa = array_values(array_unique(array_filter(is_array($d['khoa'] ?? null) ? $d['khoa'] : [], fn (mixed $k): bool => is_string($k) && preg_match('/^(muc|viec):[\w-]{1,70}$/D', $k) === 1)));
        $thuoc = $d['thuoc'] ?? null;
        if ($khoa === [] || count($khoa) > 1000 || !in_array($thuoc, ['truong', 'ca_nhan', ''], true)) {
            throw new LoiYeuCau('Chọn việc và chọn Trường hoặc Cá nhân.', 422);
        }
        CSDL::giaoDich(function () use ($khoa, $thuoc): void {
            foreach ($khoa as $k) {
                if ($thuoc === '') {
                    CSDL::chay('DELETE FROM thuoc WHERE khoa = ?', [$k]);
                } else {
                    CSDL::chay('REPLACE INTO thuoc (khoa, thuoc, luc) VALUES (?,?,NOW())', [$k, $thuoc]);
                }
            }
        });
        self::$tay = null;
        return ['so' => count($khoa)];
    }

    /** @return array{truong:string, ca_nhan:string} */
    public static function caiDat(): array
    {
        $d = CSDL::mot('SELECT gia_tri FROM cai_dat WHERE khoa = "nhan_truong"');
        return ($d === null ? [] : json_decode($d['gia_tri'], true)) + ['truong' => '', 'ca_nhan' => ''];
    }

    public static function datCaiDat(array $d): array
    {
        $moi = [];
        foreach (['truong', 'ca_nhan'] as $c) {
            $moi[$c] = is_string($d[$c] ?? null) ? trim(preg_replace('/\s+/u', ' ', DocCau::chuanUnicode($d[$c]))) : '';
            if (mb_strlen($moi[$c]) > 2000) {
                throw new LoiYeuCau('Danh sách từ khoá dài quá 2.000 ký tự.', 422);
            }
        }
        CSDL::chay('REPLACE INTO cai_dat (khoa, gia_tri) VALUES ("nhan_truong", ?)', [json_encode($moi, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        self::$tuKhoa = null;
        return self::caiDat();
    }

    /** @return array{list<string>, list<string>} */
    private static function tuKhoa(): array
    {
        return self::$tuKhoa ??= array_map(fn (string $s): array => array_values(array_filter(array_map(self::chuan(...), explode(',', $s)), fn (string $k): bool => trim($k) !== '')), array_values(array_intersect_key(self::caiDat(), ['truong' => 1, 'ca_nhan' => 1])));
    }

    /** Mã mới có thể lên trước lệnh cài đặt; khi đó trang vẫn phải chạy. */
    private static function coBang(): bool
    {
        return CSDL::mot('SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = "thuoc"') !== null;
    }

    private static function chuan(string $s): string
    {
        return ' ' . trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower(DocCau::chuanUnicode($s)))) . ' ';
    }
}
