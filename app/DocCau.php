<?php
declare(strict_types=1);

namespace ThuKy;

use DateTimeImmutable;

/**
 * Đọc một dòng tiếng Việt thành loại, ngày giờ, nhãn và tiêu đề.
 * Chỉ dùng luật viết sẵn, không gọi ra ngoài. Đoán không chắc thì đặt can_xem_lai, không bao giờ từ chối.
 */
final class DocCau
{
    private const THU = ['hai' => 1, 'ba' => 2, 'tư' => 3, 'bốn' => 3, 'năm' => 4, 'sáu' => 5, 'bảy' => 6,
        '2' => 1, '3' => 2, '4' => 3, '5' => 4, '6' => 5, '7' => 6];

    private DateTimeImmutable $homNay;
    /** Câu đã chuyển chữ thường; mỗi đoạn đã dùng được thay bằng ký tự \x01 cùng độ dài ký tự. */
    private string $cau = '';
    private string $goc = '';
    private bool $khongDau = false;
    /** @var string[] */
    private array $lyDo = [];
    /** Câu kể việc đã xong: ngày thiếu năm hoặc thiếu tuần được hiểu là ngày đã qua. */
    private bool $daXong = false;

    /**
     * @param string $vanBan câu người dùng gõ; chỉ dòng đầu được phân tích
     * @param DateTimeImmutable $homNay hôm nay thật
     * @param ?string $ngayXem ngày nhật ký đang mở (Y-m-d), dùng khi câu không nói ngày
     */
    public function doc(string $vanBan, DateTimeImmutable $homNay, ?string $ngayXem = null): array
    {
        $this->homNay = $homNay->setTime(0, 0);
        $this->lyDo = [];
        $vanBan = trim(self::chuanUnicode($vanBan));
        $dong = trim(strtok($vanBan, "\n") ?: '');
        $dong = trim(preg_replace('/\s+/u', ' ', $dong));
        $this->goc = $dong;
        $this->cau = mb_strtolower($dong);
        $this->khongDau = $this->cau === self::boDau($this->cau);
        $ngayMacDinh = $ngayXem !== null ? new DateTimeImmutable($ngayXem) : $this->homNay;

        $nhan = [];
        foreach ($this->rutTatCa('(?<![^\s])#([\p{L}\p{N}_-]+)') as $m) {
            $nhan[] = $m[1];
        }
        $duAn = null;
        foreach ($this->rutTatCa('(?<![^\s])@([\p{L}\p{N}_-]+)') as $m) {
            $duAn ??= $m[1];
        }
        $quanTrong = $this->rutTatCa('(?<![^\s])!+(?=\s|$|\p{L}|\p{N})') !== [];

        // Loại nhận ra từ chữ, trước khi rút ngày giờ ra khỏi câu.
        $yTuong = $this->co('^\W*ý tưởng(?!\p{L})');
        $quyetDinh = $this->co('^\W*(?:quyết định|chốt)(?!\p{L})');
        $hop = $this->co('(?<!\p{L})(?:họp|hội nghị|giao ban|meeting)(?!\p{L})');
        $suKien = $hop || $this->co('(?<!\p{L})(?:gặp|hẹn|dạy|gác thi|coi thi|hội thảo|tập huấn|bảo vệ|phỏng vấn|khám|đám cưới|sinh nhật|bay|dự)(?!\p{L})');
        $tuHan = $this->co('(?<!\p{L})(?:deadline|(?:hết |đến |thời )?hạn(?! chế)|chậm nhất|muộn nhất)(?!\p{L})')
            && !$this->co('(?<!\p{L})(?:gia|vô|hữu|giới|quyền) hạn(?!\p{L})');
        $daXong = $this->co('(?<!\p{L})(?:đã|vừa|xong|hoàn thành|hoàn tất)(?!\p{L})')
            && !$this->co('(?<!\p{L})(?:phải|cần|chưa|sẽ|nhớ|để|trước)(?!\p{L})');
        $this->daXong = $daXong && !$tuHan;
        $canLam = $this->co('(?<!\p{L})(?:nộp|gửi|trả|đóng|thanh toán|hoàn thành|hoàn tất|xong|đăng ký|gia hạn)(?!\p{L})');

        // Giờ trước ngày: "14h30" không được để lẫn với ngày.
        [$gioDau, $gioCuoi] = $this->rutGio();
        $ngay = $this->rutNgay($suKien || $tuHan);

        $khoangNgay = null;
        if (count($ngay) >= 2) {
            [$a, $b] = $ngay;
            $giua = mb_substr($this->cau, $a['den'], max(0, $b['tu'] - $a['den']));
            if (preg_match($this->mau('^[\x01\s,]*(?:đến|tới|-|–|—|->)[\x01\s,]*(?:ngày\s*)?[\x01\s,]*$'), $giua)) {
                $cuoi = $b['den_ngay'] ?? $b['ngay'];
                $dau = $a['ngay'];
                if ($cuoi < $dau && !$b['co_nam']) {
                    // "từ 20/12 đến 05/01": ngày cuối thuộc năm sau; hoặc cả hai đã qua.
                    $dau = $a['co_nam'] || $this->daXong ? $dau : $this->ngayGanTruoc($dau, $cuoi);
                    if ($cuoi < $dau) {
                        $cuoi = $cuoi->modify('+1 year');
                    }
                }
                if ($cuoi < $dau) {
                    [$dau, $cuoi] = [$cuoi, $dau];
                    $this->nghi('Ngày kết thúc đứng trước ngày bắt đầu');
                }
                $khoangNgay = [$dau, $cuoi];
                $this->xoa($a['den'], $b['tu']);
            }
        }
        if ($khoangNgay === null && count($ngay) === 1 && isset($ngay[0]['den_ngay']) && $ngay[0]['la_khoang'] && !$tuHan) {
            $khoangNgay = [$ngay[0]['ngay'], $ngay[0]['den_ngay']];
        }
        if (count($ngay) > ($khoangNgay && count($ngay) > 1 ? 2 : 1)) {
            $this->nghi('Câu có nhiều ngày');
        }

        $truocNgay = false;
        $tuNgay = false;
        if ($ngay !== []) {
            $phiaTruoc = mb_substr($this->cau, 0, $ngay[0]['tu']);
            $truocNgay = (bool) preg_match($this->mau('(?<!\p{L})(?:trước|chậm nhất|muộn nhất)[\x01\s]*(?:là|vào)?[\x01\s]*(?:lúc)?[\x01\s]*$'), $phiaTruoc);
            $tuNgay = (bool) preg_match($this->mau('(?<!\p{L})từ[\x01\s]*$'), $phiaTruoc);
        } elseif ($gioDau !== null) {
            $truocNgay = $this->co('(?<!\p{L})trước[\s]*\x01');
        }
        $ngay0 = $ngay[0]['ngay'] ?? null;
        $quaKhu = $ngay0 !== null && $ngay0 < $this->homNay;

        // Chọn loại.
        $kq = ['bat_dau' => null, 'ket_thuc' => null, 'han' => null, 'ca_ngay' => $gioDau === null];
        $ngayNhatKy = $ngayMacDinh;
        if ($yTuong || $quyetDinh) {
            $loai = $yTuong ? 'y_tuong' : 'quyet_dinh';
            if ($ngay0 !== null) {
                $this->nghi('Câu có ngày nhưng được ghi thành ghi chú');
            }
        } elseif ($khoangNgay !== null && !$truocNgay) {
            $loai = $hop ? 'hop' : ($this->co('(?<!\p{L})(?:hội thảo|tập huấn)(?!\p{L})') ? 'su_kien' : 'du_an');
            $kq['ca_ngay'] = $loai === 'du_an' || $gioDau === null;
            $kq['bat_dau'] = self::ghep($khoangNgay[0], $kq['ca_ngay'] ? null : $gioDau);
            $kq['ket_thuc'] = self::ghep($khoangNgay[1], $kq['ca_ngay'] ? null : ($gioCuoi ?? $gioDau));
        } elseif ($tuHan || $truocNgay || ($canLam && $ngay0 !== null && !$quaKhu && !$this->daXong && !$suKien)) {
            $loai = 'thoi_han';
            // "trong tuần sau", "cuối tháng": hạn là ngày cuối của khoảng.
            $moc = $ngay === [] ? null : ($ngay[0]['den_ngay'] ?? $ngay0);
            if ($moc === null) {
                $moc = $ngayMacDinh;
                if ($gioDau === null) {
                    $this->nghi('Có hạn nhưng chưa rõ ngày');
                }
            }
            $kq['han'] = self::ghep($moc, $gioDau);
        } elseif ($this->daXong && !$hop) {
            $loai = 'da_lam';
        } elseif ($quaKhu && !$suKien && $gioDau === null) {
            $loai = 'da_lam';
        } elseif ($ngay0 !== null || $gioDau !== null) {
            $loai = $hop ? 'hop' : 'su_kien';
            $kq['bat_dau'] = self::ghep($ngay0 ?? $ngayMacDinh, $gioDau);
            if ($gioCuoi !== null) {
                $cuoi = self::ghep($ngay0 ?? $ngayMacDinh, $gioCuoi);
                $kq['ket_thuc'] = $cuoi > $kq['bat_dau'] ? $cuoi
                    : (new DateTimeImmutable($cuoi))->modify('+1 day')->format('Y-m-d H:i:s');
            }
            if ($tuNgay) {
                $this->nghi('Có ngày bắt đầu nhưng chưa có ngày kết thúc');
            }
        } else {
            $loai = 'da_lam';
            if ($this->co('^\W*(?:cần|phải|nhớ|sẽ|định|mua|gọi|chuẩn bị|liên hệ|hẹn|họp|gặp)(?!\p{L})')) {
                $this->nghi('Có vẻ là việc chưa làm nhưng chưa có ngày');
            }
        }
        if (in_array($loai, ['da_lam', 'y_tuong', 'quyet_dinh'], true)) {
            if ($loai === 'da_lam' && $ngay0 !== null) {
                if ($quaKhu) {
                    $ngayNhatKy = $ngay0;
                } elseif ($ngay0 > $this->homNay) {
                    $this->nghi('Việc đã làm nhưng ngày ở tương lai');
                }
            }
            $kq['bat_dau'] = $gioDau !== null ? self::ghep($ngayNhatKy, $gioDau) : null;
            $kq['ket_thuc'] = $gioCuoi !== null && $gioCuoi > $gioDau ? self::ghep($ngayNhatKy, $gioCuoi) : null;
        }

        return $kq + [
            'loai' => $loai,
            'ngay' => $ngayNhatKy->format('Y-m-d'),
            'tieu_de' => $this->tieuDe(),
            'quan_trong' => $quanTrong,
            'nhan' => array_values(array_unique($nhan)),
            'du_an' => $duAn,
            'can_xem_lai' => $this->lyDo !== [],
            'ly_do' => implode('. ', array_unique($this->lyDo)),
        ];
    }

    // ---- Giờ ----

    /** @return array{0:?string,1:?string} giờ bắt đầu và kết thúc dạng H:i */
    private function rutGio(): array
    {
        $buoi = '(?:\s*(sáng|trưa|chiều|tối|đêm|khuya)(?!\p{L}))?';
        $phut = '(?:\s*([0-5]\d)(?![\d\/])(?:\s*(?:phút|p)(?!\p{L}))?|\s*(rưỡi)(?!\p{L})|\s*kém\s*(\d{1,2})(?:\s*phút)?(?!\d))?';
        $gio = '(?:([01]?\d|2[0-4])\s*(?:h|g|giờ)(?!\p{L})' . $phut . '|([01]?\d|2[0-3]):([0-5]\d))' . $buoi;
        $truoc = '(?:(?<!\p{L})(?:lúc|vào lúc|từ)\s*)?';

        // 8h-10h, 8h30 đến 10h, và 8-10h.
        $m = $this->rutMot($truoc . '(?<![\d\/])' . $gio . '\s*(?:-|–|—|đến|tới)\s*(?:lúc\s*)?' . $gio);
        if ($m !== null) {
            $b = $this->gioPhut(array_slice($m, 8, 7));
            $a = $this->gioPhut(array_slice($m, 1, 7), $m[14] ?? '');
            return [$a, $b];
        }
        $m = $this->rutMot($truoc . '(?<![\d\/])([01]?\d|2[0-4])\s*(?:-|–|—)\s*' . $gio);
        if ($m !== null) {
            $b = $this->gioPhut(array_slice($m, 2, 7));
            $a = $this->gioPhut([$m[1], '', '', '', '', '', ''], $m[8] ?? '');
            return [$a, $b];
        }
        // "trong 2 giờ", "mất 3h": khoảng thời gian, không phải thời điểm.
        $m = $this->rutMot('(?<!trong )(?<!mất )(?<!khoảng )(?<!hết )(?<!suốt )(?<!thêm )(?:(?<!\p{L})(?:vào lúc|lúc)\s*)?(?<![\d\/])(?<!trong )(?<!mất )(?<!khoảng )(?<!hết )(?<!suốt )(?<!thêm )' . $gio . '(?!\s*(?:đồng hồ|tín chỉ|công))');
        if ($m !== null) {
            return [$this->gioPhut(array_slice($m, 1, 7)), null];
        }
        return [null, null];
    }

    /** @param array $m giờ, phút, rưỡi, kém, giờ (dạng 14:30), phút, buổi */
    private function gioPhut(array $m, string $buoiChung = ''): string
    {
        $m = array_pad($m, 7, '');
        $dangHaiCham = ($m[4] ?? '') !== '';
        $h = (int) ($dangHaiCham ? $m[4] : $m[0]);
        $p = (int) ($dangHaiCham ? $m[5] : $m[1]);
        if (!$dangHaiCham && $m[2] !== '') {
            $p = 30;
        }
        $kem = !$dangHaiCham && $m[3] !== '' ? (int) $m[3] : 0;
        $buoi = self::boDau($m[6] !== '' ? $m[6] : $buoiChung);
        if (in_array($buoi, ['chieu', 'toi'], true) && $h < 12) {
            $h += 12;
        } elseif ($buoi === 'trua' && $h < 5) {
            $h += 12;
        } elseif (in_array($buoi, ['dem', 'khuya'], true) && $h >= 8 && $h < 12) {
            $h += 12;
        } elseif ($buoi === '' && !$dangHaiCham && $h >= 1 && $h <= 6) {
            $this->nghi('Chưa rõ ' . $h . ' giờ là sáng hay chiều');
        }
        $tong = min(23 * 60 + 59, max(0, $h * 60 + $p - $kem));
        return sprintf('%02d:%02d', intdiv($tong, 60), $tong % 60);
    }

    // ---- Ngày ----

    /** @return list<array{tu:int,den:int,ngay:DateTimeImmutable,co_nam:bool}> theo thứ tự trong câu */
    private function rutNgay(bool $choPhepNgayThang): array
    {
        $kq = [];
        $them = function (array $vt, DateTimeImmutable $ngay, bool $coNam = false, ?DateTimeImmutable $den = null, bool $laKhoang = false) use (&$kq): void {
            $kq[] = ['tu' => $vt[0], 'den' => $vt[1], 'ngay' => $ngay, 'co_nam' => $coNam, 'den_ngay' => $den, 'la_khoang' => $laKhoang];
        };
        $h = $this->homNay;
        $dau = '(?<!\p{L})';
        $cuoi = '(?!\p{L}|\p{N})';

        if ($this->co($dau . '(?:âm lịch|âl|tết)' . $cuoi) && $this->co($dau . '(?:ngày|mùng|mồng|rằm|\d{1,2}\/\d{1,2})')) {
            $this->nghi('Có thể là ngày âm lịch, chưa đổi sang dương lịch');
            $this->rutTatCa($dau . '(?:mùng|mồng)\s*\d{1,2}' . $cuoi, false);
            return [];
        }

        // Từ 4 đến 10/1: ngày đầu thiếu tháng.
        $this->moiDoan($dau . '(?:từ\s*)?(?:ngày\s*)?(?<![\d\/])(\d{1,2})\s*(?:-|–|đến|tới)\s*(?:ngày\s*)?(\d{1,2})\/(\d{1,2})(?:\/(\d{4}))?(?![\d\/])',
            function (array $m, array $vt) use ($them): bool {
                $b = $this->ngayThang((int) $m[2], (int) $m[3], ($m[4] ?? '') !== '' ? (int) $m[4] : null);
                if ($b === null || (int) $m[1] >= (int) $m[2] || (int) $m[1] < 1) {
                    return false;
                }
                $a = $b->setDate((int) $b->format('Y'), (int) $b->format('n'), (int) $m[1]);
                $them($vt, $a, true, $b, true);
                return true;
            });

        // 30/12/2026, 30-12-2026
        $this->moiDoan('(?:' . $dau . 'ngày\s*)?(?<![\d\/.-])(\d{1,2})([\/.-])(\d{1,2})\2(\d{4}|\d{2})(?![\d\/])',
            function (array $m, array $vt) use ($them): bool {
                $nam = (int) $m[4];
                $n = $this->ngayThang((int) $m[1], (int) $m[3], $nam < 100 ? 2000 + $nam : $nam);
                if ($n === null) {
                    $this->nghi('Ngày ' . $m[1] . '/' . $m[3] . ' không có thật');
                    return false;
                }
                $them($vt, $n, true);
                return true;
            });

        // 30/12
        $this->moiDoan('((?:' . $dau . '(?:ngày|hôm|hạn|trước|từ|đến|tới|vào|deadline|nhất|là|sáng|trưa|chiều|tối|\p{L}+ nhật|thứ \p{L}+|thứ \d),?\s*(?:ngày\s*)?)?)(?<![\d\/])(\d{1,2})\/(\d{1,2})(?![\d\/])',
            function (array $m, array $vt) use ($them, $choPhepNgayThang, &$kq): bool {
                $n = $this->ngayThang((int) $m[2], (int) $m[3], null);
                $soDai = mb_strlen($m[2] . '/' . $m[3]);
                $tu = $vt[1] - $soDai;
                $conLaiTruoc = mb_substr($this->cau, 0, $tu);
                $ro = trim($m[1]) !== '' || preg_match('/^[\s\x01]*$/', $conLaiTruoc)
                    || preg_match('/\x01[\s,]*(?:-|–)?[\s]*$/', $conLaiTruoc) || (int) $m[2] > 12
                    || mb_substr($this->cau, $vt[1], 2) === " \x01" || preg_match('/^\s*(?:-|–)\s*\d{1,2}\/\d/', mb_substr($this->cau, $vt[1]));
                if ($n === null) {
                    if ($ro && (int) $m[3] <= 12) {
                        $this->nghi('Ngày ' . $m[2] . '/' . $m[3] . ' không có thật');
                    }
                    return false;
                }
                if (!$ro) {
                    $this->nghi($m[2] . '/' . $m[3] . ' có thể là ngày hoặc phân số');
                    if (!$choPhepNgayThang) {
                        return false;
                    }
                }
                // Giữ lại từ đứng trước ("trước", "từ", "hạn") để bước chọn loại còn thấy.
                $them([$tu, $vt[1]], $n);
                return true;
            }, fn (array $m, array $vt): array => [$vt[1] - mb_strlen($m[2] . '/' . $m[3]), $vt[1]]);

        // ngày 5 tháng 1 (năm 2027), 5 tháng 1
        $this->moiDoan('(?:' . $dau . '(?:ngày|mùng|mồng)\s*)?(?<![\d\/])(\d{1,2})\s*tháng\s*(\d{1,2})(?:\s*(?:năm\s*|\/)(\d{4}))?(?!\d)',
            function (array $m, array $vt) use ($them): bool {
                $nam = ($m[3] ?? '') !== '' ? (int) $m[3] : null;
                $n = $this->ngayThang((int) $m[1], (int) $m[2], $nam);
                if ($n === null) {
                    return false;
                }
                $them($vt, $n, $nam !== null);
                return true;
            });

        // đầu, giữa, cuối tháng / năm
        $this->moiDoan($dau . '(đầu|giữa|cuối)\s*tháng(?:\s*(\d{1,2})(?:\/(\d{4}))?(?![\d\/])|\s*(này|sau|tới))?' . $cuoi,
            function (array $m, array $vt) use ($them, $h): bool {
                $thang = $h->modify('first day of this month');
                if (($m[2] ?? '') !== '') {
                    if ((int) $m[2] < 1 || (int) $m[2] > 12) {
                        return false;
                    }
                    $nam = ($m[3] ?? '') !== '' ? (int) $m[3] : null;
                    $thang = $this->ngayThang(1, (int) $m[2], $nam ?? (int) $h->format('Y'));
                    if ($nam === null && !$this->daXong && $thang->modify('last day of this month') < $h) {
                        $thang = $thang->modify('+1 year');
                    }
                } elseif (in_array(self::boDau($m[4] ?? ''), ['sau', 'toi'], true)) {
                    $thang = $thang->modify('+1 month');
                }
                $phan = self::boDau($m[1]);
                if ($phan === 'cuoi') {
                    $them($vt, $thang->modify('last day of this month'), true);
                } else {
                    $this->nghi('Ngày trong tháng chỉ là ước chừng');
                    $them($vt, $phan === 'dau' ? $thang : $thang->modify('+14 days'), true);
                }
                return true;
            });
        $this->moiDoan($dau . 'cuối năm(?:\s*nay)?' . $cuoi, function (array $m, array $vt) use ($them, $h): bool {
            $them($vt, $h->setDate((int) $h->format('Y'), 12, 31), true);
            return true;
        });

        // từ tháng 1 đến tháng 5
        $this->moiDoan($dau . '(?:từ\s*)?tháng\s*(\d{1,2})\s*(?:-|–|đến|tới)\s*(?:hết\s*)?tháng\s*(\d{1,2})(?:\s*(?:năm\s*|\/)(\d{4}))?(?!\d)',
            function (array $m, array $vt) use ($them, $h): bool {
                [$a, $b] = [(int) $m[1], (int) $m[2]];
                if ($a < 1 || $a > 12 || $b < 1 || $b > 12) {
                    return false;
                }
                $coNam = ($m[3] ?? '') !== '';
                $nam = $coNam ? (int) $m[3] : (int) $h->format('Y');
                $dauKhoang = $h->setDate($b < $a && $coNam ? $nam - 1 : $nam, $a, 1);
                $cuoiKhoang = $h->setDate($b < $a && !$coNam ? $nam + 1 : $nam, $b, 1)->modify('last day of this month');
                if (!$coNam && !$this->daXong && $cuoiKhoang < $h) {
                    $dauKhoang = $dauKhoang->modify('+1 year');
                    $cuoiKhoang = $h->setDate((int) $cuoiKhoang->format('Y') + 1, $b, 1)->modify('last day of this month');
                }
                $them($vt, $dauKhoang, true, $cuoiKhoang, true);
                return true;
            });

        // thứ Sáu tuần sau, thứ 2 này, chủ nhật
        $this->moiDoan($dau . '(?<!lần )(?<!chương )(?<!người )(?<!bài )(?<!buổi )(?<!vòng )(?<!cuốn )(?<!phần )(?<!tập )(?<!đề )(?<!bản )(?<!con )(?<!cái )(?<!năm )(?<!ngày )'
            . '(?:thứ\s*(hai|ba|tư|bốn|năm|sáu|bảy|[2-7])|(chủ nhật|chúa nhật|cn))' . $cuoi . '(?:\s*(tuần này|tuần sau nữa|tuần sau|tuần tới|tuần trước|tuần rồi|này|tới|sau|vừa rồi|rồi|trước)' . $cuoi . ')?',
            function (array $m, array $vt) use ($them, $h): bool {
                $thu = 7;
                if (($m[1] ?? '') !== '') {
                    foreach (self::THU as $ten => $so) {
                        if (self::boDau((string) $ten) === self::boDau($m[1])) {
                            $thu = $so;
                            break;
                        }
                    }
                }
                $thuHai = $h->modify('-' . ((int) $h->format('N') - 1) . ' days');
                $trongTuan = $thuHai->modify('+' . ($thu - 1) . ' days');
                $duoi = self::boDau($m[3] ?? '');
                $toi = $trongTuan < $h ? $trongTuan->modify('+7 days') : $trongTuan;
                $qua = $trongTuan >= $h ? $trongTuan->modify('-7 days') : $trongTuan;
                $n = match ($duoi) {
                    'tuan nay' => $trongTuan,
                    'tuan sau', 'tuan toi' => $trongTuan->modify('+7 days'),
                    'tuan sau nua' => $trongTuan->modify('+14 days'),
                    'tuan truoc', 'tuan roi' => $trongTuan->modify('-7 days'),
                    'vua roi', 'roi', 'truoc' => $qua,
                    default => $this->daXong ? ($trongTuan == $h ? $h : $qua) : $toi,
                };
                $them($vt, $n, true);
                return true;
            });

        // cuối tuần, tuần sau, tháng sau
        $this->moiDoan($dau . '(?:(đầu|giữa|cuối)\s*)?tuần(?:\s*(này|sau|tới|trước|rồi))?' . $cuoi,
            function (array $m, array $vt) use ($them, $h): bool {
                $phan = self::boDau($m[1] ?? '');
                $duoi = self::boDau($m[2] ?? '');
                if ($phan === '' && $duoi === '') {
                    return false;
                }
                $thuHai = $h->modify('-' . ((int) $h->format('N') - 1) . ' days');
                $thuHai = match ($duoi) {
                    'sau', 'toi' => $thuHai->modify('+7 days'),
                    'truoc', 'roi' => $thuHai->modify('-7 days'),
                    default => $thuHai,
                };
                $this->nghi('Chưa rõ ngày nào trong tuần');
                $ngay = match ($phan) {
                    'giua' => $thuHai->modify('+2 days'),
                    'cuoi' => $thuHai->modify('+5 days'),
                    default => $thuHai,
                };
                $them($vt, $ngay, true, $phan === 'cuoi' || $phan === '' ? $thuHai->modify('+6 days') : null);
                return true;
            });
        $this->moiDoan($dau . 'tháng\s*(sau|tới)' . $cuoi, function (array $m, array $vt) use ($them, $h): bool {
            $this->nghi('Chưa rõ ngày nào trong tháng');
            $dauThang = $h->modify('first day of next month');
            $them($vt, $dauThang, true, $dauThang->modify('last day of this month'));
            return true;
        });

        // 3 ngày nữa, 2 tuần nữa, 3 ngày trước
        $this->moiDoan($dau . '(?<!\d)(\d{1,3})\s*(ngày|tuần|tháng)\s*(nữa|tới|trước)' . $cuoi,
            function (array $m, array $vt) use ($them, $h): bool {
                $donVi = ['ngay' => 'days', 'tuan' => 'weeks', 'thang' => 'months'][self::boDau($m[2])];
                $chieu = self::boDau($m[3]) === 'truoc' ? '-' : '+';
                $them($vt, $h->modify($chieu . $m[1] . ' ' . $donVi), true);
                return true;
            });

        // hôm nay, ngày mai, chiều mai, sáng nay
        $tuongDoi = ['hôm nay' => 0, 'ngày mai' => 1, 'ngày mốt' => 2, 'ngày kia' => 2, 'hôm qua' => -1, 'hôm kia' => -2];
        $this->moiDoan($dau . '(hôm nay|ngày mai|ngày mốt|ngày kia|hôm qua|hôm kia)' . $cuoi,
            function (array $m, array $vt) use ($them, $h, $tuongDoi): bool {
                foreach ($tuongDoi as $ten => $so) {
                    if (self::boDau($ten) === self::boDau($m[1])) {
                        $them($vt, $h->modify(($so >= 0 ? '+' : '') . $so . ' days'), true);
                    }
                }
                return true;
            });
        $this->moiDoan($dau . '(?:(?:sáng|trưa|chiều|tối|đêm)\s*|(?<=\x01)\s*)(nay|mai|mốt|qua|kia)' . $cuoi,
            function (array $m, array $vt) use ($them, $h): bool {
                $so = ['nay' => 0, 'mai' => 1, 'mot' => 2, 'qua' => -1, 'kia' => -2][self::boDau($m[1])];
                $them($vt, $h->modify(($so >= 0 ? '+' : '') . $so . ' days'), true);
                return true;
            }, fn (array $m, array $vt): array => [$vt[1] - mb_strlen($m[1]), $vt[1]]);
        // "mai" đứng một mình; "Mai" viết hoa giữa câu là tên người.
        $this->moiDoan($dau . '(mai|mốt)' . $cuoi, function (array $m, array $vt) use ($them, $h): bool {
            $chuDau = mb_substr($this->goc, $vt[0], 1);
            if ($vt[0] > 0 && $chuDau !== mb_strtolower($chuDau)) {
                return false;
            }
            $them($vt, $h->modify(self::boDau($m[1]) === 'mai' ? '+1 day' : '+2 days'), true);
            return true;
        });

        // ngày 15
        $this->moiDoan($dau . 'ngày\s*(\d{1,2})(?![\d\/]|\s*(?:tháng|công|phép|nghỉ))', function (array $m, array $vt) use ($them, $h): bool {
            $d = (int) $m[1];
            if ($d < 1 || $d > 31) {
                return false;
            }
            $thang = $h->modify('first day of this month');
            if ($d < (int) $h->format('j') && !$this->daXong) {
                $thang = $thang->modify('+1 month');
            }
            $n = $this->ngayThang($d, (int) $thang->format('n'), (int) $thang->format('Y'));
            if ($n === null) {
                $this->nghi('Tháng tới không có ngày ' . $d);
                return false;
            }
            $them($vt, $n, true);
            return true;
        });

        usort($kq, fn (array $a, array $b): int => $a['tu'] <=> $b['tu']);
        // "thứ Tư 30/12": hai cách nói cùng một ngày. Lệch nhau thì tin ngày có số và nhờ xem lại.
        if (count($kq) >= 2 && $kq[1]['tu'] - $kq[0]['den'] <= 7
            && preg_match($this->mau('^[\s,(]*(?:ngày)?[\s]*$'), mb_substr($this->cau, $kq[0]['den'], $kq[1]['tu'] - $kq[0]['den']))) {
            $khop = $kq[0]['ngay'] == $kq[1]['ngay'] || $kq[0]['ngay']->format('N') === $kq[1]['ngay']->format('N');
            if (!$khop) {
                $this->nghi('Thứ và ngày không khớp nhau');
            }
            $giu = $kq[1];
            $giu['tu'] = $kq[0]['tu'];
            array_splice($kq, 0, 2, [$giu]);
        }
        return $kq;
    }

    /** Dựng ngày; thiếu năm thì chọn năm hợp lý nhất so với hôm nay. */
    private function ngayThang(int $d, int $m, ?int $y): ?DateTimeImmutable
    {
        if ($m < 1 || $m > 12 || $d < 1) {
            return null;
        }
        $nam = $y ?? (int) $this->homNay->format('Y');
        if ($y === null && $d === 29 && $m === 2) {
            while (!checkdate(2, 29, $nam)) {
                $nam++;
            }
        }
        if (!checkdate($m, $d, $nam)) {
            return null;
        }
        $n = $this->homNay->setDate($nam, $m, $d);
        if ($y !== null) {
            return $n;
        }
        $cach = (int) $this->homNay->diff($n)->format('%r%a');
        if ($this->daXong) {
            return $cach > 0 ? $n->modify('-1 year') : $n;
        }
        if ($cach < -60) {
            return $n->modify('+1 year');
        }
        if ($cach < 0) {
            $this->nghi('Ngày ' . $n->format('d/m') . ' vừa qua, chưa chắc đúng năm');
        }
        return $n;
    }

    /** Khi khoảng vắt qua năm: đưa ngày đầu về trước ngày cuối nếu nó vừa bị đẩy sang năm sau. */
    private function ngayGanTruoc(DateTimeImmutable $dau, DateTimeImmutable $cuoi): DateTimeImmutable
    {
        $luiNam = $dau->modify('-1 year');
        return $luiNam <= $cuoi && $cuoi >= $this->homNay ? $luiNam : $dau;
    }

    // ---- Tiện ích trên câu ----

    private function tieuDe(): string
    {
        $ra = '';
        $dai = mb_strlen($this->cau);
        for ($i = 0; $i < $dai; $i++) {
            $ra .= mb_substr($this->cau, $i, 1) === "\x01" ? "\x01" : mb_substr($this->goc, $i, 1);
        }
        // Bỏ từ nối đứng sát phần ngày giờ đã rút, và từ báo hạn ở đầu câu.
        $noi = $this->mau('(?<!\p{L})(?:vào lúc|lúc|vào|từ|đến hết|đến|tới|trước|ngày|hôm|deadline|hết hạn|hạn chót|hạn|chậm nhất|muộn nhất|là)[\s,:]*(?=\x01)', 'iu');
        for ($i = 0; $i < 4; $i++) {
            $ra = preg_replace($noi, "\x01", $ra);
        }
        $ra = preg_replace($this->mau('^[\s\x01]*(?:deadline|hạn chót|hạn)(?!\p{L}| chế)[\s:]*', 'iu'), '', $ra);
        $ra = preg_replace($this->mau('^[\s\x01]*(?:ý tưởng|quyết định)\s*:\s*', 'iu'), '', $ra);
        $ra = str_replace("\x01", ' ', $ra);
        $ra = preg_replace('/\(\s*\)/u', ' ', $ra);
        $ra = preg_replace('/\s+/u', ' ', $ra);
        $ra = preg_replace('/\s+([,.;:!?])/u', '$1', $ra);
        $ra = trim($ra, " ,;:-–—");
        if ($ra === '') {
            $ra = $this->goc;
        }
        return mb_substr(mb_strtoupper(mb_substr($ra, 0, 1)) . mb_substr($ra, 1), 0, 300);
    }

    private function nghi(string $lyDo): void
    {
        $this->lyDo[] = $lyDo;
    }

    /** Câu gõ không dấu thì bỏ dấu cả mẫu, để "hop khoa ngay mai" vẫn đọc được. */
    private function mau(string $mau, string $co = 'u'): string
    {
        return '~' . ($this->khongDau ? self::boDau($mau) : $mau) . '~' . $co;
    }

    private function co(string $mau): bool
    {
        return preg_match($this->mau($mau), $this->cau) === 1;
    }

    private function xoa(int $tu, int $den): void
    {
        if ($den > $tu) {
            $this->cau = mb_substr($this->cau, 0, $tu) . str_repeat("\x01", $den - $tu) . mb_substr($this->cau, $den);
        }
    }

    private function rutMot(string $mau): ?array
    {
        $kq = null;
        $this->moiDoan($mau, function (array $m) use (&$kq): bool {
            $kq = $m;
            return true;
        }, null, 1);
        return $kq;
    }

    /** @return list<array> các lần khớp; đoạn khớp bị xoá khỏi câu trừ khi $xoa = false */
    private function rutTatCa(string $mau, bool $xoa = true): array
    {
        $kq = [];
        $this->moiDoan($mau, function (array $m) use (&$kq, $xoa): bool {
            $kq[] = $m;
            return $xoa;
        });
        return $kq;
    }

    /**
     * Gọi $xuLy cho từng lần khớp; trả về true thì đoạn đó được đánh dấu là đã dùng.
     * Vị trí tính bằng ký tự, không phải byte.
     */
    private function moiDoan(string $mau, callable $xuLy, ?callable $doanXoa = null, int $toiDa = 20): void
    {
        $tu = 0;
        for ($lan = 0; $lan < $toiDa; $lan++) {
            $byte = strlen(mb_substr($this->cau, 0, $tu));
            if (!preg_match($this->mau($mau), $this->cau, $m, PREG_OFFSET_CAPTURE, $byte) || $m[0][0] === '') {
                return;
            }
            $dau = mb_strlen(substr($this->cau, 0, $m[0][1]));
            $vt = [$dau, $dau + mb_strlen($m[0][0])];
            $chu = array_map(fn (array $x): string => (string) $x[0], $m);
            if ($xuLy($chu, $vt)) {
                [$a, $b] = $doanXoa !== null ? $doanXoa($chu, $vt) : $vt;
                $this->xoa($a, $b);
            }
            $tu = $vt[1];
        }
    }

    private static function ghep(DateTimeImmutable $ngay, ?string $gio): string
    {
        return $ngay->format('Y-m-d') . ' ' . ($gio ?? '00:00') . ':00';
    }

    public static function chuanUnicode(string $s): string
    {
        if (class_exists(\Normalizer::class)) {
            $s = \Normalizer::normalize($s, \Normalizer::FORM_C) ?: $s;
        }
        return $s;
    }

    /** Bỏ dấu tiếng Việt, giữ nguyên số ký tự. */
    public static function boDau(string $s): string
    {
        static $bang = null;
        if ($bang === null) {
            $bang = [];
            foreach (['a' => 'àáảãạăằắẳẵặâầấẩẫậ', 'e' => 'èéẻẽẹêềếểễệ', 'i' => 'ìíỉĩị', 'o' => 'òóỏõọôồốổỗộơờớởỡợ',
                'u' => 'ùúủũụưừứửữự', 'y' => 'ỳýỷỹỵ', 'd' => 'đ'] as $goc => $dau) {
                foreach (mb_str_split($dau) as $c) {
                    $bang[$c] = $goc;
                    $bang[mb_strtoupper($c)] = strtoupper($goc);
                }
            }
        }
        return strtr($s, $bang);
    }
}
