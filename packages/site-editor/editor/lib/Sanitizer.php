<?php
/**
 * Cleans text that comes from the editor before it is written into a page.
 * Only plain text and a small set of inline formatting tags survive; every
 * attribute except a safe href is removed.
 */
final class Sanitizer
{
    const ALLOWED = ['a', 'strong', 'em', 'b', 'i', 'u', 'br', 'small', 'sup', 'sub', 'mark', 's'];
    const MAX_LEN = 20000;

    public static function html(string $in): string
    {
        if (strlen($in) > self::MAX_LEN) throw new InvalidArgumentException('Text is too long.');
        $in = str_replace(["\r\n", "\r"], "\n", $in);
        if (trim($in) === '') return '';
        $doc = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="eix-root">' . $in . '</div>', LIBXML_NONET | LIBXML_NOBLANKS);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $doc->getElementById('eix-root');
        if (!$root) return htmlspecialchars(strip_tags($in), ENT_NOQUOTES, 'UTF-8');
        $out = '';
        foreach ($root->childNodes as $c) $out .= self::node($c);
        // Collapse stray whitespace that editors leave behind, keep explicit <br>.
        $out = preg_replace('/[ \t\n]+/', ' ', $out);
        $out = preg_replace(['/^(\s*<br>)+/', '/(<br>\s*)+$/'], '', trim($out));
        return $out;
    }

    private static function node(DOMNode $n): string
    {
        if ($n instanceof DOMText) return htmlspecialchars($n->data, ENT_NOQUOTES, 'UTF-8');
        if (!($n instanceof DOMElement)) return '';
        $tag = strtolower($n->tagName);
        if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'template', 'svg', 'math'], true)) return '';
        $inner = '';
        foreach ($n->childNodes as $c) $inner .= self::node($c);
        // Browsers wrap new lines in <div> or <p>: turn those into line breaks.
        if (in_array($tag, ['div', 'p'], true)) return ($inner === '' ? '' : '<br>' . $inner);
        if ($tag === 'span' || $tag === 'font') {
            // Coloured words: keep only a plain colour (a theme colour, hex or rgb).
            $c = $tag === 'font' ? $n->getAttribute('color')
                : (preg_match('/^\s*color\s*:\s*([^;]+?)\s*;?\s*$/i', $n->getAttribute('style'), $m) ? $m[1] : '');
            $c = self::colour($c);
            return ($c === '' || $inner === '') ? $inner : '<span style="color:' . htmlspecialchars($c, ENT_QUOTES, 'UTF-8') . '">' . $inner . '</span>';
        }
        if (!in_array($tag, self::ALLOWED, true)) return $inner;
        if ($tag === 'br') return '<br>';
        if ($tag === 'a') {
            $href = self::url($n->getAttribute('href'));
            if ($href === '') return $inner;
            $attrs = ' href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '"';
            if ($n->getAttribute('target') === '_blank') $attrs .= ' target="_blank" rel="noopener"';
            return "<a$attrs>$inner</a>";
        }
        if ($inner === '') return '';
        return "<$tag>$inner</$tag>";
    }

    /** Allow http(s), mailto, tel and site-relative links. Returns '' for anything else. */
    public static function url(string $u): string
    {
        $u = trim($u);
        if ($u === '' || strlen($u) > 2000) return '';
        if (preg_match('/[\x00-\x1f\x7f]/', $u)) return '';
        if (preg_match('/^([a-zA-Z][a-zA-Z0-9+.-]*):/', $u, $m)) {
            return in_array(strtolower($m[1]), ['http', 'https', 'mailto', 'tel'], true) ? $u : '';
        }
        if (strpos($u, '//') === 0) return 'https:' . $u;
        return $u; // relative: /page, page.html, #anchor, ?q
    }

    public static function colour(string $c): string
    {
        $c = trim($c);
        $ok = preg_match('/^(#[0-9a-fA-F]{3,8}|rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*(0|1|0?\.\d+)\s*)?\)|var\(--[A-Za-z0-9_-]+\))$/', $c);
        return $ok ? $c : '';
    }

    public static function text(string $s, int $max = 500): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', strip_tags($s)));
        return mb_substr($s, 0, $max);
    }
}
