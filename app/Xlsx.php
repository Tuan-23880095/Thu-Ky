<?php
declare(strict_types=1);

namespace ThuKy;

/** Ghi tệp Excel tối giản: chữ, số, ngày, chữ đậm, chữ tự xuống dòng và độ rộng cột. Chữ luôn là chữ, không bao giờ thành công thức. */
final class Xlsx
{
    /** @param array<string, array{0:list<int>, 1:list<list<mixed>>}> $trang tên trang => [độ rộng cột, các dòng] */
    public static function tao(array $trang): string
    {
        $tep = tempnam(sys_get_temp_dir(), 'tk');
        $z = new \ZipArchive();
        if ($tep === false || $z->open($tep, \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Không tạo được tệp Excel');
        }
        $dau = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $goi = 'http://schemas.openxmlformats.org/package/2006';
        $vp = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $ss = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $loai = $noi = $ds = '';
        $i = 0;
        foreach ($trang as $ten => [$rong, $dong]) {
            $i++;
            $loai .= "<Override PartName=\"/xl/worksheets/sheet$i.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $noi .= "<Relationship Id=\"r$i\" Type=\"$vp/worksheet\" Target=\"worksheets/sheet$i.xml\"/>";
            $ds .= '<sheet name="' . self::chu($ten) . "\" sheetId=\"$i\" r:id=\"r$i\"/>";
            $cot = '';
            foreach ($rong as $c => $r) {
                $cot .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . "\" width=\"$r\" customWidth=\"1\"/>";
            }
            $z->addFromString("xl/worksheets/sheet$i.xml", "$dau<worksheet xmlns=\"$ss\"><cols>$cot</cols><sheetData>" . implode('', array_map(self::dong(...), $dong, array_keys($dong))) . '</sheetData></worksheet>');
        }
        $z->addFromString('[Content_Types].xml', "$dau<Types xmlns=\"$goi/content-types\"><Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/><Default Extension=\"xml\" ContentType=\"application/xml\"/>"
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $loai . '</Types>');
        $z->addFromString('_rels/.rels', "$dau<Relationships xmlns=\"$goi/relationships\"><Relationship Id=\"r1\" Type=\"$vp/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>");
        $z->addFromString('xl/workbook.xml', "$dau<workbook xmlns=\"$ss\" xmlns:r=\"$vp\"><sheets>$ds</sheets></workbook>");
        $z->addFromString('xl/_rels/workbook.xml.rels', "$dau<Relationships xmlns=\"$goi/relationships\">$noi<Relationship Id=\"rs\" Type=\"$vp/styles\" Target=\"styles.xml\"/></Relationships>");
        // Kiểu 0: thường; 1: đậm; 2: ngày; 3: tự xuống dòng.
        $z->addFromString('xl/styles.xml', "$dau<styleSheet xmlns=\"$ss\"><numFmts count=\"1\"><numFmt numFmtId=\"164\" formatCode=\"dd/mm/yyyy\"/></numFmts>"
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
        $xong = $z->close();
        $noiDung = $xong ? file_get_contents($tep) : false;
        unlink($tep);
        return $noiDung === false ? throw new \RuntimeException('Không ghi được tệp Excel') : $noiDung;
    }

    private static function dong(array $o, int $so): string
    {
        $ra = '';
        foreach (array_values($o) as $c => $v) {
            $vt = chr(65 + $c) . ($so + 1); // Không trang nào quá 26 cột.
            $ra .= match (true) {
                $v === null || $v === '' => '',
                ($v['xuong'] ?? null) === '' => '',
                is_int($v) => "<c r=\"$vt\"><v>$v</v></c>",
                isset($v['ngay']) => "<c r=\"$vt\" s=\"2\"><v>" . (int) (new \DateTimeImmutable('1899-12-30'))->diff(new \DateTimeImmutable($v['ngay']))->days . '</v></c>',
                default => "<c r=\"$vt\" t=\"inlineStr\"" . (isset($v['dam']) ? ' s="1"' : (isset($v['xuong']) ? ' s="3"' : '')) . '><is><t xml:space="preserve">' . self::chu($v['dam'] ?? $v['xuong'] ?? $v) . '</t></is></c>',
            };
        }
        return '<row r="' . ($so + 1) . "\">$ra</row>";
    }

    private static function chu(string $s): string
    {
        return htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s), ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
