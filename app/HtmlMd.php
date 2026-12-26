<?php
declare(strict_types=1);

namespace ThuKy;

use DOMElement;
use DOMNode;

/** Đổi thư HTML thành Markdown: giữ chữ, liên kết, danh sách, bảng và phần trích; bỏ hình, kiểu dáng và mã. */
final class HtmlMd
{
    private const BO = ['script', 'style', 'head', 'title', 'meta', 'link', 'noscript', 'template', 'svg', 'object', 'iframe', 'form', 'input', 'button', 'select'];
    private const KHOI = ['p', 'div', 'section', 'article', 'header', 'footer', 'main', 'center', 'address', 'figure', 'dl', 'dt', 'dd', 'fieldset'];

    public static function doi(string $html): string
    {
        $d = new \DOMDocument();
        $cu = libxml_use_internal_errors(true);
        $d->loadHTML('<?xml encoding="UTF-8"><body>' . preg_replace('~<\?xml[^>]*>|<meta[^>]*charset[^>]*>~i', '', $html), LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($cu);
        return self::gon($d->documentElement === null ? '' : self::nut($d->documentElement, 0));
    }

    public static function gon(string $s): string
    {
        $s = preg_replace(['~[\x{200B}-\x{200D}\x{FEFF}\x{034F}\x{00AD}]~u', '~[ \t\x{00A0}]+~u', '~ ?\n ?~u', '~\n(?:> ?\n){2,}~u', '~\n{3,}~u'], ['', ' ', "\n", "\n>\n", "\n\n"], $s) ?? '';
        return trim($s);
    }

    private static function con(DOMNode $n, int $sau): string
    {
        $ra = '';
        foreach ($n->childNodes as $c) {
            $ra .= self::nut($c, $sau + 1);
        }
        return $ra;
    }

    private static function nut(DOMNode $n, int $sau): string
    {
        if ($n->nodeType === XML_TEXT_NODE || $n->nodeType === XML_CDATA_SECTION_NODE) {
            return preg_replace('~\s+~u', ' ', $n->textContent) ?? '';
        }
        if (!$n instanceof DOMElement) {
            return '';
        }
        $ten = strtolower($n->tagName);
        if (in_array($ten, self::BO, true) || preg_match('~display\s*:\s*none~i', $n->getAttribute('style'))) {
            return '';
        }
        if ($sau > 200) {
            return ' ' . $n->textContent . ' ';
        }
        if ($ten === 'table') {
            return self::bang($n, $sau);
        }
        $trong = self::con($n, $sau);
        $chu = trim($trong);
        switch ($ten) {
            case 'br':
                return "\n";
            case 'hr':
                return "\n\n---\n\n";
            case 'img':
                return '';
            case 'b':
            case 'strong':
                return $chu === '' || str_contains($chu, "\n") || str_contains($chu, '**') ? $trong
                    : (str_starts_with($trong, ' ') ? ' ' : '') . "**$chu**" . (str_ends_with($trong, ' ') ? ' ' : '');
            case 'a':
                $toi = trim($n->getAttribute('href'));
                if ($chu === '' || !preg_match('~^(?:https?|mailto):~i', $toi) || str_contains($chu, "\n") || str_contains($chu, '](')) {
                    return $trong;
                }
                return $chu === $toi || 'mailto:' . $chu === $toi ? $chu : '[' . $chu . '](' . str_replace([' ', '(', ')'], ['%20', '%28', '%29'], $toi) . ')';
            case 'li':
                $cha = $n->parentNode instanceof DOMElement ? strtolower($n->parentNode->tagName) : '';
                $so = 1;
                for ($t = $n->previousSibling; $t !== null; $t = $t->previousSibling) {
                    $so += $t instanceof DOMElement && strtolower($t->tagName) === 'li' ? 1 : 0;
                }
                return $chu === '' ? '' : "\n" . ($cha === 'ol' ? "$so. " : '- ') . preg_replace('~\n+~', "\n", $chu);
            case 'ul':
            case 'ol':
                return "\n$trong\n\n";
            case 'blockquote':
                return $chu === '' ? '' : "\n\n> " . str_replace("\n", "\n> ", self::gon($trong)) . "\n\n";
            case 'pre':
                return "\n\n" . trim($n->textContent) . "\n\n";
            case 'tr':
            case 'p':
                return "\n\n$trong\n\n";
        }
        if (preg_match('~^h[1-6]$~', $ten)) {
            return $chu === '' ? '' : "\n\n**" . trim(str_replace(['**', "\n"], ['', ' '], $chu)) . "**\n\n";
        }
        return in_array($ten, self::KHOI, true) ? "\n$trong\n" : $trong;
    }

    /** Bảng có số liệu thành bảng Markdown; bảng chỉ để dàn trang thì đọc như đoạn văn. */
    private static function bang(DOMElement $b, int $sau): string
    {
        $dong = [];
        $dan = $b->getElementsByTagName('table')->length > 0;
        foreach ($b->getElementsByTagName('tr') as $tr) {
            if ($dan) {
                break;
            }
            $o = [];
            foreach ($tr->childNodes as $c) {
                if ($c instanceof DOMElement && in_array(strtolower($c->tagName), ['td', 'th'], true)) {
                    $o[] = self::gon(self::con($c, $sau + 1));
                }
            }
            if (implode('', $o) !== '') {
                $dong[] = $o;
            }
        }
        $cot = $dong === [] ? 0 : max(array_map('count', $dong));
        $dai = $dong === [] ? 0 : max(array_map(fn (array $o): int => max(array_map('mb_strlen', $o)), $dong));
        if ($dan || $cot < 2 || count($dong) < 2 || $dai > 400) {
            return "\n\n" . self::con($b, $sau) . "\n\n";
        }
        $ve = fn (array $o): string => '| ' . implode(' | ', array_map(fn (string $s): string => str_replace(["\n", '|'], [' ', '/'], $s), array_pad($o, $cot, ''))) . ' |';
        $ra = array_map($ve, $dong);
        array_splice($ra, 1, 0, ['|' . str_repeat(' --- |', $cot)]);
        return "\n\n" . implode("\n", $ra) . "\n\n";
    }
}
