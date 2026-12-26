<?php
declare(strict_types=1);

// Thử phân loại thư và đổi HTML sang Markdown. Thư ở đây đều là thư bịa. Chạy: php tests/doc-thu.php
require __DIR__ . '/../app/KhoiDong.php';

use ThuKy\DocThu;
use ThuKy\HtmlMd;

$sai = 0;
$so = 0;
function la(string $ten, mixed $can, mixed $co): void
{
    global $sai, $so;
    $so++;
    if ($can !== $co) {
        $sai++;
        echo "SAI  $ten\n     cần: " . json_encode($can, JSON_UNESCAPED_UNICODE) . "\n     có:  " . json_encode($co, JSON_UNESCAPED_UNICODE) . "\n";
    }
}
$doc = function (string $td, string $nd, ?string $tu = null): array {
    $k = DocThu::doc($td, $nd, '2026-12-26 09:00:00', $tu);
    $cat = fn (?string $s): ?string => $s === null ? null : substr($s, 0, 16);
    return array_merge([$k['nhom']], array_map(fn (array $m): array => [$m['loai'], $cat($m['han'] ?? $m['bat_dau']), $cat($m['ket_thuc']), $m['ca_ngay']], $k['muc']));
};

la('mời họp: lấy câu có giờ', ['lich', ['hop', '2027-01-05 08:30', null, false]], $doc('Mời họp Khoa ngày 05/01/2027', "Văn phòng đã sắp xếp.\nThời gian:\n8g30, thứ Ba ngày 05/01/2027\nĐịa điểm: B11"));
la('hạn có giờ, bỏ ngày của văn bản căn cứ', ['han', ['thoi_han', '2027-01-08 17:00', null, false]], $doc('Nhập điểm', "Căn cứ Quyết định số 12 ngày 28/12/2026,\nĐề nghị Thầy Cô nhập điểm trước 17h00 ngày 08/01/2027."));
la('phần chép lại thư cũ không tính', ['can_lam'], $doc('Re: Họp', "Em xác nhận ạ.\n\nOn Sat, Dec 26, 2026 at 8:00 AM A <a@b.c> wrote:\n> Thời gian: 8h ngày 05/01/2027"));
la('đăng ký từ đến hết: hạn là ngày cuối', ['han', ['thoi_han', '2027-01-08 00:00', null, true]], $doc('Tập huấn', 'Thời gian đăng ký từ ngày 04/01 đến hết ngày 08/01/2027 tại https://x.vn/12/01'));
la('lịch nhiều ngày', ['lich', ['su_kien', '2027-01-11 00:00', '2027-01-15 00:00', true]], $doc('Lịch coi thi', 'Kỳ thi diễn ra từ ngày 11/01/2027 đến ngày 15/01/2027'));
la('ngày tiếng Anh', ['han', ['thoi_han', '2027-01-03 00:00', null, true], ['su_kien', '2027-01-05 14:00', null, false]], $doc('Seminar', 'The seminar will be held on January 5, 2027 at 14:00. Deadline for abstracts: 3 Jan 2027'));
la('phân số không phải ngày', ['tin'], $doc('Bản tin', 'Tỷ lệ 3/4 sinh viên tham gia các buổi học. Điện thoại 028.38.30.1234'));
la('ngày đã qua không lấy', ['tin'], $doc('Bản tin', 'Hội thảo diễn ra ngày 20/12/2026 rất thành công'));
la('thư cũ chỉ lấy từ ngày đã cho', ['tin'], $doc('Họp', 'Thời gian: 8h ngày 28/12/2026', '2026-12-30'));
la('tối đa hai lịch', 3, count($doc('Gác thi', "| lịch 06/01/2027 | 7h30 |\n| lịch 07/01/2027 | 7h30 |\n| lịch 08/01/2027 | 9h30 |")));
la('bỏ Re: khỏi tên', 'Họp tổ', DocThu::doc('Re: Fwd: Họp tổ', 'lúc 8h ngày 5/1', '2026-12-26 09:00:00')['muc'][0]['tieu_de']);
foreach (['', "\n", str_repeat('họp 30/12 ', 3000), '**', '[a](b', "\x01#@!", ' > > >'] as $la) {
    $doc($la, $la);
    $so++;
}

la('HTML sang Markdown', "Kính gửi **Thầy** & Cô,\n\n**Lịch**\n\n- Một\n- Hai [đây](https://x.vn/a%281%29)\n\n1. a\n2. b\n\n| Ngày | Giờ |\n| --- | --- |\n| 5/1 | 8h |\n\ndòng\nhai\n\n> cũ",
    HtmlMd::doi('<html><head><title>x</title><style>a{}</style></head><body><div>Kính gửi <b>Thầy</b> &amp; Cô,&nbsp;</div><h2>Lịch</h2><ul><li>Một</li><li>Hai <a href="https://x.vn/a(1)">đây</a></li></ul><ol><li>a<li>b</ol>'
        . '<table><tr><td><table><tr><th>Ngày</th><th>Giờ</th></tr><tr><td>5/1</td><td><p>8h</p></td></tr></table></td></tr></table><p>dòng<br>hai<img src="http://t/p.gif"></p><script>alert(1)</script><blockquote>cũ</blockquote>'));
la('liên kết lạ chỉ còn chữ', 'bấm', HtmlMd::doi('<a href="javascript:alert(1)">bấm</a>'));
foreach (['', '<', '<b>', str_repeat('<div>', 3000) . 'x', '<!-- a', "\0"] as $la) {
    HtmlMd::doi($la);
    $so++;
}
echo $sai === 0 ? "Đạt $so phép thử phân loại thư\n" : "$sai / $so phép thử sai\n";
exit($sai === 0 ? 0 : 1);
