<?php
declare(strict_types=1);

namespace ThuKy;

/**
 * Thống kê công việc từ ngày đến ngày, để đưa vào báo cáo KPI. Đếm bằng luật, không gọi AI.
 * Báo cáo có thể đưa người khác xem: mục riêng tư (và mục trong dự án riêng tư) không bao giờ có mặt, chỉ dùng tiêu đề chứ không dùng nội dung.
 * Việc của Hộp việc đọc thẳng từ Hộp việc, nên bản đã điền sẵn vào lịch không bị đếm lần hai.
 */
final class BaoCao
{
    public const NGUON = ['tu_ghi' => 'Tự ghi trong Thu Ký', 'hv_toi' => 'Hộp việc, giao cho tôi', 'hv_khac' => 'Hộp việc, giao cho trợ lý AI', 'google' => 'Google Calendar', 'thu' => 'Thư trường'];
    private const MAC_DINH = ['tu_ghi', 'hv_toi'];
    private const TOI = 'tuan'; // tên của chủ nhật ký trong Hộp việc

    public static function lap(array $d): array
    {
        $tu = KhoMuc::kiemNgay($d['tu'] ?? null);
        $den = KhoMuc::kiemNgay($d['den'] ?? null);
        if ($tu > $den) {
            throw new LoiYeuCau('Ngày bắt đầu phải trước ngày kết thúc.', 422);
        }
        if ((new \DateTimeImmutable($tu))->diff(new \DateTimeImmutable($den))->days > 800) {
            throw new LoiYeuCau('Chọn khoảng không quá hai năm.', 422);
        }
        $chon = is_string($d['nguon'] ?? null) ? array_values(array_intersect(array_keys(self::NGUON), explode(',', $d['nguon']))) : self::MAC_DINH;
        $homNay = date('Y-m-d');
        $trong = fn (?string $n): bool => $n !== null && $n >= $tu && $n <= $den;

        $hv = HopViec::deBaoCao();
        $chiTruong = ($d['truong'] ?? '') === '1';
        $rieng = $trung = $chuaRo = 0;
        $theoNguon = array_fill_keys(array_keys(self::NGUON), 0);
        $ds = $daCo = [];
        foreach (array_merge(self::tuHopViec($hv), self::tuThuKy($hv)) as $x) {
            $x['trong_ky'] = match ($x['kieu']) {
                // Việc: xong trong kỳ, hoặc có hạn trong kỳ. Lịch: đã tới ngày. Ghi chép: ghi cho ngày trong kỳ.
                'viec' => $trong($x['xong']) || $trong($x['han']),
                'gap' => $x['ngay'] <= $den && $x['den_ngay'] >= $tu && $x['ngay'] <= $homNay,
                default => $trong($x['ngay']) && $x['ngay'] <= $homNay,
            };
            if (!$x['trong_ky']) {
                continue;
            }
            if ($x['rieng_tu']) {
                $rieng++;
                continue;
            }
            if ($chiTruong && $x['thuoc'] !== 'truong') {
                $chuaRo += (int) ($x['thuoc'] === 'chua_ro' && in_array($x['nguon'], $chon, true));
                continue;
            }
            $theoNguon[$x['nguon']]++;
            if (!in_array($x['nguon'], $chon, true)) {
                continue;
            }
            // Cùng một việc vừa tích xong vừa tự ghi, hoặc cùng một cuộc họp đến từ hai lịch. Cùng tên nhưng khác giờ (hai ca coi thi) là hai việc.
            $khoa = ($x['kieu'] === 'gap' ? 'gap' : 'viec') . '|' . ($x['xong'] ?? $x['ngay'] ?? $x['han']) . '|' . $x['gio'] . '|' . preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($x['tieu_de']));
            if (isset($daCo[$khoa])) {
                $trung++;
                continue;
            }
            $daCo[$khoa] = true;
            unset($x['trong_ky'], $x['rieng_tu']);
            $x['hoan_thanh'] = $x['kieu'] === 'da_lam' || ($x['kieu'] === 'viec' && $trong($x['xong']));
            $x['ket_qua'] = self::ketQua($x, $trong($x['han']), $homNay);
            $ds[] = $x;
        }
        usort($ds, fn (array $a, array $b): int => [self::moc($a), $a['tieu_de']] <=> [self::moc($b), $b['tieu_de']]);

        $dem = fn (callable $f): int => count(array_filter($ds, $f));
        [$dung, $tre, $qua, $cho] = array_map(fn (string $k): int => $dem(fn (array $x): bool => $x['ket_qua'] === $k), ['dung_han', 'tre', 'qua_han', 'chua_toi']);
        $dauGhi = CSDL::mot('SELECT DATE(MIN(luc)) AS d FROM ghi_chep')['d'];
        $ngayTrong = $dauGhi === null || $den < $dauGhi || !in_array('tu_ghi', $chon, true) ? [] : TongKet::soLieu(max($tu, $dauGhi), $den)['ngay_trong'];
        return [
            'tu' => $tu, 'den' => $den, 'nguon' => $chon, 'truong' => $chiTruong, 'lap_luc' => date('Y-m-d H:i:s'),
            'so' => [
                'hoan_thanh' => $dem(fn (array $x): bool => $x['hoan_thanh']),
                'den_han' => $dung + $tre + $qua + $cho, 'dung_han' => $dung, 'tre' => $tre, 'qua_han' => $qua, 'chua_toi' => $cho,
                'ty_le' => $dung + $tre + $qua === 0 ? null : (int) round(100 * $dung / ($dung + $tre + $qua)),
                'gap' => $dem(fn (array $x): bool => $x['kieu'] === 'gap'), 'gap_xong' => $dem(fn (array $x): bool => $x['kieu'] === 'gap' && $x['trang_thai'] === 'xong'),
                'quyet_dinh' => $dem(fn (array $x): bool => $x['loai'] === 'quyet_dinh'),
            ],
            'theo_loai' => self::gom($ds, fn (array $x): array => [$x['loai_ten']]),
            'theo_du_an' => self::gom($ds, fn (array $x): array => [$x['du_an'] ?? 'Không thuộc dự án']),
            'theo_nhan' => self::gom($ds, fn (array $x): array => $x['thuoc'] === 'chua_ro' ? $x['nhan'] : [Truong::TEN[$x['thuoc']], ...$x['nhan']]),
            'theo_ky' => self::theoKy($ds, $tu, min($den, $homNay)),
            'chi_tiet' => $ds,
            'luu_y' => [
                'dau_ghi' => $dauGhi !== null && $tu < $dauGhi ? $dauGhi : null,
                'dau_hop_viec' => $hv === null ? null : $hv['dau'], 'doc_hop_viec' => $hv !== null,
                'chua_het_ky' => $den > $homNay, 'ngay_trong' => count($ngayTrong),
                'uoc' => $dem(fn (array $x): bool => $x['uoc']), 'can_xem_lai' => $dem(fn (array $x): bool => $x['can_xem_lai']),
                'trung' => $trung, 'rieng_tu' => $rieng, 'chua_ro' => $chuaRo, 'theo_nguon' => $theoNguon,
            ],
        ];
    }

    private static function ketQua(array $x, bool $hanTrongKy, string $homNay): ?string
    {
        if ($x['kieu'] !== 'viec' || !$hanTrongKy) {
            return null; // Hạn ở kỳ khác thì thuộc báo cáo của kỳ đó.
        }
        return match (true) {
            $x['xong'] !== null => $x['xong'] <= $x['han'] ? 'dung_han' : 'tre',
            default => $x['han'] < $homNay ? 'qua_han' : 'chua_toi',
        };
    }

    private static function moc(array $x): string
    {
        return (string) ($x['ngay'] ?? $x['xong'] ?? $x['han']);
    }

    /** @return list<array{ten:string, hoan_thanh:int, den_han:int, dung_han:int, gap:int, tong:int}> */
    private static function gom(array $ds, callable $ten): array
    {
        $kq = [];
        foreach ($ds as $x) {
            foreach ($ten($x) as $t) {
                $kq[$t] ??= ['ten' => (string) $t, 'hoan_thanh' => 0, 'den_han' => 0, 'dung_han' => 0, 'gap' => 0, 'tong' => 0];
                $kq[$t]['hoan_thanh'] += (int) $x['hoan_thanh'];
                $kq[$t]['den_han'] += (int) ($x['ket_qua'] !== null);
                $kq[$t]['dung_han'] += (int) ($x['ket_qua'] === 'dung_han');
                $kq[$t]['gap'] += (int) ($x['kieu'] === 'gap');
                $kq[$t]['tong']++;
            }
        }
        usort($kq, fn (array $a, array $b): int => [$b['tong'], $a['ten']] <=> [$a['tong'], $b['ten']]);
        return $kq;
    }

    /** Theo tuần khi khoảng ngắn, theo tháng khi dài. Kỳ không có gì vẫn hiện số 0. */
    private static function theoKy(array $ds, string $tu, string $den): array
    {
        if ($tu > $den) {
            return [];
        }
        $thang = (strtotime($den) - strtotime($tu)) / 86400 > 92;
        $dau = fn (string $n): string => $thang ? substr($n, 0, 7) . '-01' : date('Y-m-d', strtotime($n . ' -' . ((int) date('N', strtotime($n)) - 1) . ' days'));
        $kq = [];
        for ($n = $dau($tu); $n <= $den; $n = date('Y-m-d', strtotime($n . ($thang ? ' +1 month' : ' +7 days')))) {
            $cuoi = $thang ? date('Y-m-t', strtotime($n)) : date('Y-m-d', strtotime($n . ' +6 days'));
            $kq[$n] = ['tu' => max($n, $tu), 'den' => min($cuoi, $den), 'thang' => $thang, 'hoan_thanh' => 0, 'gap' => 0];
        }
        foreach ($ds as $x) {
            if ($x['hoan_thanh']) {
                $kq[$dau(min($x['xong'] ?? $x['ngay'], $den))]['hoan_thanh']++; // Việc xong trước hạn mà không rõ ngày xong thì mang ngày hạn, có thể sau hôm nay.
            } elseif ($x['kieu'] === 'gap') {
                $kq[$dau(max($x['ngay'], $tu))]['gap']++;
            }
        }
        return array_values($kq);
    }

    // ---- Hai nguồn dữ liệu, đưa về cùng một dạng ----

    private static function tuThuKy(?array $hv): array
    {
        $ds = [];
        foreach (KhoMuc::deBaoCao() as $m) {
            $ma = (string) $m['nguon_ma'];
            if ($m['dang'] === 'khoang' || $m['loai'] === 'ke_hoach' || $m['trang_thai'] === 'huy') {
                continue;
            }
            if (str_starts_with($ma, 'viec:') && $hv !== null) {
                continue; // Đã lấy từ Hộp việc.
            }
            if (str_starts_with($ma, 'oppm:') && isset($hv['oppm_co_viec'][implode(':', array_slice(explode(':', $ma), 1, 2))])) {
                continue; // Mốc OPPM có việc gắn kèm: đếm việc là đủ.
            }
            $nguon = ['hop_viec' => 'hv_toi', 'google' => 'google', 'thu' => 'thu'][$m['nguon']] ?? 'tu_ghi';
            $ngay = fn (?string $s): ?string => $s === null ? null : substr($s, 0, 10);
            $kieu = match (true) {
                $m['dang'] === 'han' => 'viec',
                $m['dang'] === 'moc' => 'gap',
                in_array($m['loai'], ['y_tuong', 'quyet_dinh'], true) => 'ghi',
                default => 'da_lam',
            };
            $ds[] = [
                'kieu' => $kieu, 'gio' => $kieu === 'gap' && !$m['ca_ngay'] ? substr((string) $m['bat_dau'], 11, 5) : '', 'id' => $m['id'], 'khoa' => 'muc:' . $m['id'], 'tieu_de' => $m['tieu_de'], 'loai' => $m['loai'], 'loai_ten' => $m['loai_ten'], 'nguon' => $nguon, 'nguoi' => '',
                'ngay' => $kieu === 'viec' ? null : ($kieu === 'gap' ? $ngay($m['bat_dau']) : $m['ngay']), 'den_ngay' => $kieu === 'gap' ? $ngay($m['ket_thuc'] ?? $m['bat_dau']) : null,
                'han' => $kieu === 'viec' ? $ngay($m['han']) : null, 'xong' => $kieu === 'viec' && $m['trang_thai'] === 'xong' ? $ngay($m['xong_luc'] ?? $m['han']) : null,
                'trang_thai' => $m['trang_thai'], 'du_an' => $m['du_an_ten'], 'nhan' => array_map(fn (string $n): string => '#' . $n, $m['nhan']),
                // OPPM không ghi ngày hoàn thành thật.
                'uoc' => $kieu === 'viec' && $m['trang_thai'] === 'xong' && $m['nguon'] === 'hop_viec', 'can_xem_lai' => $m['can_xem_lai'],
                'rieng_tu' => $m['rieng_tu'] || $m['du_an_rieng_tu'], 'thuoc' => $m['thuoc'],
            ];
        }
        return $ds;
    }

    private static function tuHopViec(?array $hv): array
    {
        if ($hv === null) {
            return [];
        }
        $ban = $duAn = [];
        foreach (KhoMuc::deBaoCao(true) as $m) {
            if (str_starts_with((string) $m['nguon_ma'], 'viec:')) {
                $ban[substr($m['nguon_ma'], 5)] = $m;
            } elseif (str_starts_with((string) $m['nguon_ma'], 'da:')) {
                $duAn[substr($m['nguon_ma'], 3)] = $m;
            }
        }
        $ds = [];
        foreach ($hv['viec'] as $id => $t) {
            $m = $ban[$id] ?? null;
            if ($m !== null && ($m['xoa_luc'] !== null || $m['trang_thai'] === 'huy')) {
                continue;
            }
            $da = $duAn[$t['project_id']] ?? null;
            // Việc có thể được tích xong ở Thu Ký trước khi Hộp việc đổi.
            $xong = $t['xong'] ?? ($m !== null && $m['trang_thai'] === 'xong' ? substr((string) ($m['xong_luc'] ?? $m['han']), 0, 10) : null);
            $tenDa = $m['du_an_ten'] ?? $da['tieu_de'] ?? $hv['du_an'][$t['project_id']] ?? null;
            $ds[] = [
                'kieu' => 'viec', 'gio' => '', 'id' => $m['id'] ?? null, 'khoa' => 'viec:' . $id, 'tieu_de' => $m['tieu_de'] ?? $t['title'], 'loai' => 'viec', 'loai_ten' => 'Việc trong Hộp việc',
                'nguon' => $t['who'] === self::TOI ? 'hv_toi' : 'hv_khac', 'nguoi' => $t['who'], 'ngay' => null, 'den_ngay' => null, 'han' => $t['han'], 'xong' => $xong,
                'trang_thai' => $xong === null ? 'mo' : 'xong', 'du_an' => $tenDa, 'thuoc' => Truong::xet('viec:' . $id, $m['tieu_de'] ?? $t['title'], $tenDa, $m['nhan'] ?? [])['thuoc'],
                'nhan' => array_merge($t['grp'] === '' ? [] : [$t['grp']], array_map(fn (string $n): string => '#' . $n, $m['nhan'] ?? [])),
                'uoc' => $t['uoc'], 'can_xem_lai' => false,
                'rieng_tu' => ($m['rieng_tu'] ?? false) || ($m['du_an_rieng_tu'] ?? false) || ($da['rieng_tu'] ?? false),
            ];
        }
        return $ds;
    }

    // ---- Tệp Excel ----

    public static function xlsx(array $d): string
    {
        $b = self::lap($d);
        $s = $b['so'];
        $ngay = fn (?string $n): ?array => $n === null ? null : ['ngay' => $n];
        $kq = ['dung_han' => 'Đúng hạn', 'tre' => 'Trễ hạn', 'qua_han' => 'Quá hạn, chưa xong', 'chua_toi' => 'Chưa tới hạn'];
        $tong = [['Báo cáo công việc'], ['Từ ngày', $ngay($b['tu'])], ['Đến ngày', $ngay($b['den'])], ['Nguồn', implode('; ', array_map(fn (string $n): string => self::NGUON[$n], $b['nguon'])) . ($b['truong'] ? ' (chỉ việc của trường)' : '')], [],
            [['dam' => 'Chỉ số'], ['dam' => 'Số']],
            ['Việc đã hoàn thành', $s['hoan_thanh']], ['Việc đến hạn trong kỳ', $s['den_han']], ['  Đúng hạn', $s['dung_han']], ['  Trễ hạn', $s['tre']], ['  Quá hạn, chưa xong', $s['qua_han']], ['  Chưa tới hạn', $s['chua_toi']],
            ['Tỷ lệ đúng hạn (%), không tính việc chưa tới hạn', $s['ty_le']], ['Họp và sự kiện', $s['gap']], ['  Đã đánh dấu xong', $s['gap_xong']], ['Quyết định đã ghi', $s['quyet_dinh']], []];
        foreach (self::cauLuuY($b) as $c) {
            $tong[] = [$c];
        }
        $bang = function (string $ten, array $ds): array {
            $dong = [array_map(fn (string $c): array => ['dam' => $c], [$ten, 'Hoàn thành', 'Đến hạn', 'Đúng hạn', 'Họp, sự kiện', 'Tổng số mục'])];
            foreach ($ds as $x) {
                $dong[] = array_values($x);
            }
            return $dong;
        };
        $chi = [array_map(fn (string $c): array => ['dam' => $c], ['Ngày', 'Nội dung', 'Loại', 'Dự án', 'Nhãn, nhóm', 'Hạn', 'Ngày xong', 'Kết quả', 'Nguồn', 'Giao cho'])];
        foreach ($b['chi_tiet'] as $x) {
            $chi[] = [$ngay(self::moc($x)), $x['tieu_de'], $x['loai_ten'], $x['du_an'], implode(', ', $x['nhan']), $ngay($x['han']), $ngay($x['xong']),
                $x['ket_qua'] !== null ? $kq[$x['ket_qua']] : ($x['hoan_thanh'] || $x['trang_thai'] === 'xong' ? 'Hoàn thành' : ''), self::NGUON[$x['nguon']], $x['nguoi']];
        }
        return Xlsx::tao(['Tổng hợp' => [[52, 30], $tong], 'Theo loại' => [[34, 12, 12, 12, 14, 14], $bang('Loại', $b['theo_loai'])], 'Theo dự án' => [[50, 12, 12, 12, 14, 14], $bang('Dự án', $b['theo_du_an'])],
            'Theo nhãn' => [[34, 12, 12, 12, 14, 14], $bang('Nhãn hoặc nhóm', $b['theo_nhan'])], 'Chi tiết' => [[12, 60, 20, 34, 22, 12, 12, 20, 26, 14], $chi]]);
    }

    /** Điều người đọc báo cáo cần biết. Không nhắc tới mục riêng tư: việc đó chỉ hiện cho chủ nhật ký trên trang. */
    private static function cauLuuY(array $b): array
    {
        $l = $b['luu_y'];
        $vn = fn (string $n): string => date('d/m/Y', strtotime($n));
        return array_values(array_filter([
            $l['dau_ghi'] !== null ? 'Thu Ký có ghi chép từ ' . $vn($l['dau_ghi']) . '. Trước ngày đó số liệu tự ghi còn thiếu.' : '',
            $l['chua_het_ky'] ? 'Kỳ báo cáo chưa kết thúc, số liệu tính tới ' . date('H:i d/m/Y', strtotime($b['lap_luc'])) . '.' : '',
            $l['uoc'] > 0 ? $l['uoc'] . ' việc không có ngày duyệt xong, lấy ngày cập nhật cuối làm ngày xong.' : '',
            $l['doc_hop_viec'] ? '' : 'Chưa đọc được Hộp việc, báo cáo thiếu các việc ở đó.',
        ]));
    }
}
