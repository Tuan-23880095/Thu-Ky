<?php
declare(strict_types=1);

namespace ThuKy;

final class Api
{
    public static function chay(string $cach, string $duong): never
    {
        try {
            if (str_starts_with($duong, 'tram/') && $cach === 'POST') {
                // Trạm trên máy nhà dùng khoá riêng, không dùng phiên đăng nhập.
                CoVan::kiemKhoa((string) ($_SERVER['HTTP_X_THU_KY_KHOA'] ?? ''));
                self::tra(match ($duong) {
                    'tram/lay' => CoVan::lay(self::than()),
                    'tram/tra' => CoVan::tra(self::than()),
                    'tram/tep' => TepThu::xuat((int) (self::than()['id'] ?? 0)),
                    'tram/tep-xong' => TepThu::daLuu(self::than()),
                    default => throw new LoiYeuCau('Không có địa chỉ này.', 404),
                });
            }
            if ($duong === 'google/su-kien' && $cach === 'POST') {
                NhacGoogle::kiemKhoa((string) ($_SERVER['HTTP_X_THU_KY_KHOA'] ?? ''));
                self::tra(DienSan::tuGoogle(self::than(3000000)));
            }
            if ($duong === 'thu/nap' && $cach === 'POST') {
                NhacGoogle::kiemKhoa((string) ($_SERVER['HTTP_X_THU_KY_KHOA'] ?? ''), Thu::TEN);
                self::tra(Thu::nap(self::than(12000000)));
            }
            if ($duong === 'thu/tep' && $cach === 'POST') {
                NhacGoogle::kiemKhoa((string) ($_SERVER['HTTP_X_THU_KY_KHOA'] ?? ''), Thu::TEN);
                self::tra(TepThu::nhan((int) ($_GET['id'] ?? 0), self::tho(TepThu::TOI_DA)));
            }
            if ($cach !== 'GET') {
                self::kiemNguon();
            }
            self::tra(self::dinhTuyen($cach, $duong));
        } catch (LoiYeuCau $e) {
            self::tra(['loi' => $e->getMessage()] + $e->kem, $e->ma);
        } catch (\Throwable $e) {
            // Chỉ ghi loại lỗi và vị trí: thông báo gốc có thể chứa nội dung nhật ký.
            error_log('Thu Ky: ' . $e::class . ' ' . basename($e->getFile()) . ':' . $e->getLine() . ' ma ' . $e->getCode());
            self::tra(['loi' => 'Máy chủ gặp lỗi. Nội dung chưa được lưu, hãy thử lại.'], 500);
        }
    }

    private static function dinhTuyen(string $cach, string $duong): mixed
    {
        $p = explode('/', $duong);
        $lenh = $cach . ' ' . $p[0];
        $so = count($p);
        $d = $cach === 'GET' ? $_GET : self::than();

        // Tập lệnh trong tài khoản Google dùng khoá riêng, không dùng phiên đăng nhập.
        if ($duong === 'google/muc' && $cach === 'GET') {
            return NhacGoogle::muc((string) ($_SERVER['HTTP_X_THU_KY_KHOA'] ?? ''));
        }
        // Các địa chỉ không cần đăng nhập.
        if ($so === 1) {
            switch ($lenh) {
                case 'GET toi':
                    return ['da_dang_nhap' => DangNhap::hopLe()];
                case 'POST dang-nhap':
                    DangNhap::vao(self::chuoi($d, 'mat_khau'));
                    return ['ok' => true];
                case 'POST dat-mat-khau':
                    DangNhap::datBangLienKet(self::chuoi($d, 'ma'), self::chuoi($d, 'mat_khau'));
                    return ['ok' => true];
            }
        }
        if (!DangNhap::hopLe()) {
            throw new LoiYeuCau('Cần đăng nhập.', 401);
        }

        if ($p[0] === 'muc' && $so >= 2 && ctype_digit($p[1])) {
            $id = (int) $p[1];
            $pb = isset($d['phien_ban']) ? (int) $d['phien_ban'] : null;
            switch ($cach . ' ' . ($p[2] ?? '')) {
                case 'GET ':
                    return KhoMuc::mot($id);
                case 'PATCH ':
                    return KhoMuc::sua($id, $d, $pb ?? throw new LoiYeuCau('Thiếu phien_ban.', 422));
                case 'DELETE ':
                    KhoMuc::xoa($id, $pb);
                    return ['ok' => true];
                case 'POST hoan-tac':
                    return KhoMuc::hoanTac($id);
                case 'POST hop-viec':
                    DienSan::noiHopViec($id, self::chuoi($d, 'viec'));
                    return ['ok' => true];
                case 'POST khoi-phuc':
                    return KhoMuc::khoiPhuc($id);
            }
        }
        switch ($cach . ' ' . $duong) {
            case 'GET co-van':
                return CoVan::danhSach();
            case 'POST co-van/xem-truoc':
                return CoVan::xemTruoc($d);
            case 'POST co-van/gui':
                return CoVan::gui($d);
            case 'GET co-van/tram':
                return CoVan::tram();
            case 'POST co-van/tao-tram':
                return CoVan::taoTram();
            case 'POST co-van/ngat-tram':
                return CoVan::ngatTram();
            case 'GET google':
                return NhacGoogle::trangThai();
            case 'POST google/tao':
                return NhacGoogle::tao();
            case 'POST google/ngat':
                return NhacGoogle::ngat();
            case 'POST google/lich':
                DienSan::chonLichGoogle($d);
                return NhacGoogle::trangThai();
            case 'GET dien-hop-viec':
                return DienSan::trangThaiHopViec();
            case 'POST dien-hop-viec':
                return DienSan::tuHopViec();
            case 'POST dien-hop-viec/go':
                return DienSan::goHopViec();
            case 'POST google/thu-nhac':
                ThuNhac::dat($d);
                return NhacGoogle::trangThai();
            case 'GET thu':
                return Thu::trangThai();
            case 'GET thu/dinh-kem':
                return TepThu::trangThai();
            case 'POST thu/dinh-kem':
                return TepThu::dat($d);
            case 'POST thu/dinh-kem-lai':
                return TepThu::thuLai();
            case 'POST thu/tao':
                return Thu::tao();
            case 'POST thu/ngat':
                return Thu::ngat();
            case 'POST thu/gio':
                return Thu::datGio($d);
            case 'POST thu/nam':
                return Thu::namQua(($d['lay'] ?? null) === true);
            case 'GET thu/md':
                header('Content-Type: text/markdown; charset=utf-8');
                header('Content-Disposition: attachment; filename="thu-truong-' . date('Ymd') . '.md"');
                header('Cache-Control: no-store');
                Thu::inMd();
                exit;
            case 'POST thu/xoa':
                return Thu::xoaHet();
            case 'GET gemini':
                return Gemini::trangThai();
            case 'POST gemini/khoa':
                return Gemini::luuKhoa($d);
            case 'POST gemini/xoa-khoa':
                return Gemini::xoaKhoa();
            case 'POST gemini/bat':
                return Gemini::bat(($d['bat'] ?? null) === true);
            case 'POST gemini/chay':
                Gemini::chay(1);
                return Gemini::trangThai();
            case 'POST gemini/thu':
                return Gemini::motThu(self::chuoi($d, 'ma'));
            case 'POST thuoc':
                return Truong::dat($d);
            case 'GET nhan-truong':
                return Truong::caiDat();
            case 'POST nhan-truong':
                return Truong::datCaiDat($d);
            case 'POST google/nhac':
                return NhacGoogle::datCachNhac($d);
        }
        if ($so === 3 && $lenh === 'POST co-van' && ctype_digit($p[1]) && in_array($p[2], ['huy', 'xoa'], true)) {
            return $p[2] === 'huy' ? CoVan::huy((int) $p[1]) : CoVan::xoa((int) $p[1]);
        }
        if ($so === 2 && $lenh === 'POST de-xuat' && ctype_digit($p[1])) {
            return CoVan::xuLyDeXuat((int) $p[1], ($d['dong_y'] ?? null) === true);
        }
        if ($so === 2 && $lenh === 'GET ngay') {
            return KhoMuc::ngay(KhoMuc::kiemNgay($p[1]));
        }
        if ($so === 2 && $lenh === 'GET du-an' && ctype_digit($p[1])) {
            return KhoMuc::motDuAn((int) $p[1]);
        }
        if ($so === 3 && $lenh === 'GET tong-ket') {
            return TongKet::lay($p[1], $p[2]);
        }
        if ($so === 3 && $lenh === 'PUT tong-ket') {
            return TongKet::luu($p[1], $p[2], self::chuoi($d, 'noi_dung'), (int) ($d['phien_ban'] ?? 0));
        }
        if ($duong === 'bao-cao' && $cach === 'GET') {
            return BaoCao::lap($d);
        }
        if ($duong === 'bao-cao/xlsx' && $cach === 'GET') {
            self::excel(BaoCao::xlsx($d), 'bao-cao-' . $d['tu'] . '-den-' . $d['den']);
        }
        if ($p[0] === 'danh-gia') {
            $id = ctype_digit($p[1] ?? '') ? (int) $p[1] : 0;
            switch ($cach . ' ' . ($so === 1 ? '' : ($id > 0 ? 'ky' : $p[1])) . (isset($p[2]) ? '/' . ($id > 0 ? $p[2] : 'so') : '')) {
                case 'GET ':
                    return DanhGia::danhSach();
                case 'POST ':
                    return DanhGia::tao($d);
                case 'GET ky':
                    return DanhGia::lay($id);
                case 'PUT ky':
                    return DanhGia::sua($id, $d);
                case 'DELETE ky':
                    return DanhGia::xoa($id);
                case 'PUT ky/tieu-chi':
                    return DanhGia::datTieuChi($id, self::chuoi($d, 'bang'));
                case 'POST ky/viec':
                    return DanhGia::xep($id, $d);
                case 'PATCH tieu-chi/so':
                    return DanhGia::suaTieuChi((int) $p[2], $d);
                case 'GET ky/xlsx':
                    self::excel(DanhGia::xlsx($id), 'ho-so-danh-gia-' . $id);
            }
        }
        if ($so === 2 && $lenh === 'GET so') {
            return NhatKy::lay($p[1]);
        }
        if ($so === 2 && $lenh === 'PUT so') {
            return NhatKy::luu($p[1], self::chuoi($d, 'noi_dung'), (int) ($d['phien_ban'] ?? 0));
        }
        if ($so === 3 && $lenh === 'POST so') {
            return match ($p[2]) {
                'nho' => NhatKy::nho($p[1], $d),
                'nhap' => NhatKy::chonNhap($p[1], ($d['dung'] ?? null) === true, (int) ($d['phien_ban'] ?? 0)),
                default => throw new LoiYeuCau('Không có địa chỉ này.', 404),
            };
        }
        if ($so === 2 && $lenh === 'PATCH loai') {
            KhoMuc::suaLoai($p[1], $d);
            return KhoMuc::cacLoai();
        }
        if ($so === 1) {
            switch ($lenh) {
                case 'POST dang-xuat':
                    DangNhap::ra();
                    return ['ok' => true];
                case 'POST doi-mat-khau':
                    DangNhap::doi(self::chuoi($d, 'cu'), self::chuoi($d, 'moi'));
                    return ['ok' => true];
                case 'POST doan':
                    $cau = self::chuoi($d, 'cau');
                    return trim($cau) === '' ? null : KhoMuc::doan(mb_substr($cau, 0, 10000), self::ngayHoacRong($d));
                case 'POST phan-tich':
                    return PhanTich::doc(self::chuoi($d, 'cau'), self::ngayHoacRong($d));
                case 'GET noi-luu':
                    // Hỏi trước khi hiện kết quả: đoạn có gửi sang Google không, mục lưu xong có sang Google Calendar không.
                    return ['gemini' => Gemini::coKhoa(), 'google' => (NhacGoogle::trangThai()['lan_cuoi'] ?? null) !== null];
                case 'POST ghi':
                    return KhoMuc::ghi(self::chuoi($d, 'cau'), self::ngayHoacRong($d), is_array($d['sua'] ?? null) ? $d['sua'] : [],
                        isset($d['khoa']) ? self::chuoi($d, 'khoa') : null);
                case 'GET lich':
                    return KhoMuc::lich(KhoMuc::kiemNgay($d['tu'] ?? null), KhoMuc::kiemNgay($d['den'] ?? null));
                case 'GET hop-viec':
                    return HopViec::trongKhoang(KhoMuc::kiemNgay($d['tu'] ?? null), KhoMuc::kiemNgay($d['den'] ?? null));
                case 'GET tim':
                    return KhoMuc::tim(array_filter($d, 'is_string'));
                case 'GET du-an':
                    return KhoMuc::duAn();
                case 'GET thung-rac':
                    return KhoMuc::thungRac();
                case 'GET loai':
                    return KhoMuc::cacLoai();
                case 'POST loai':
                    KhoMuc::themLoai($d);
                    return KhoMuc::cacLoai();
                case 'GET xuat':
                    self::xuat(($d['dang'] ?? '') === 'html');
            }
        }
        throw new LoiYeuCau('Không có địa chỉ này.', 404);
    }

    private static function excel(string $tep, string $ten): never
    {
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $ten . '.xlsx"');
        header('Cache-Control: no-store');
        echo $tep;
        exit;
    }

    private static function xuat(bool $html): never
    {
        $noiDung = $html ? SaoLuu::html() : SaoLuu::json();
        header('Content-Type: ' . ($html ? 'text/html' : 'application/json') . '; charset=utf-8');
        header('Content-Disposition: attachment; filename="thu-ky-' . date('Ymd-Hi') . ($html ? '.html"' : '.json"'));
        header('Cache-Control: no-store');
        echo $noiDung;
        exit;
    }

    /** Chặn trang khác gửi yêu cầu thay đổi dữ liệu bằng phiên của người dùng. */
    private static function kiemNguon(): void
    {
        $nguon = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($nguon !== rtrim((string) CauHinh::lay('nguon'), '/')) {
            throw new LoiYeuCau('Yêu cầu không đến từ trang Thu Ký.', 403);
        }
        if (!str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
            throw new LoiYeuCau('Yêu cầu phải ở dạng JSON.', 415);
        }
    }

    private static function tho(int $toiDa): string
    {
        $tho = (string) file_get_contents('php://input', false, null, 0, $toiDa + 1);
        if (strlen($tho) > $toiDa) {
            throw new LoiYeuCau('Yêu cầu quá lớn.', 413);
        }
        return $tho;
    }

    private static function than(int $toiDa = 200000): array
    {
        $tho = self::tho($toiDa);
        $d = $tho === '' ? [] : json_decode($tho, true);
        if (!is_array($d)) {
            throw new LoiYeuCau('Yêu cầu không đúng dạng JSON.', 400);
        }
        return $d;
    }

    private static function chuoi(array $d, string $khoa): string
    {
        if (!is_string($d[$khoa] ?? null)) {
            throw new LoiYeuCau("Thiếu $khoa.", 422);
        }
        return $d[$khoa];
    }

    private static function ngayHoacRong(array $d): ?string
    {
        return isset($d['ngay']) ? KhoMuc::kiemNgay($d['ngay']) : null;
    }

    private static function tra(mixed $d, int $ma = 200): never
    {
        http_response_code($ma);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }
}
