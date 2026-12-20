<?php
/**
 * Cleans text that comes from the editor before it is written into a page.
 * Only plain text and a small set of inline formatting tags survive; every
 * attribute except a safe href is removed.
 */
final class Sanitizer
{
    const ALLOWED = ['a', 'strong', 'em', 'b', 'i', 'u', 'br', 'small', 'sup', 'sub', 'mark', 's', 'strike'];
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
            // Styled words: keep only a colour, a font and a size, each checked against a safe pattern.
            $style = self::style($tag === 'font' ? 'color:' . $n->getAttribute('color') : $n->getAttribute('style'));
            return ($style === '' || $inner === '') ? $inner : '<span style="' . htmlspecialchars($style, ENT_QUOTES, 'UTF-8') . '">' . $inner . '</span>';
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

    const BLOCKS = ['p', 'h2', 'h3', 'h4', 'blockquote', 'ul', 'ol', 'table'];

    /**
     * Clean a run of block elements (paragraphs, headings, lists, tables) that replaces one part of a page.
     * $itemsOnly: the part was a list item, so only <li> elements are allowed at the top.
     * $classes: tag => classes allowed (from the site's styles).
     */
    public static function blocks(string $in, bool $itemsOnly, array $classes): string
    {
        if (strlen($in) > 200000) throw new InvalidArgumentException('That section is too long.');
        if (trim($in) === '') return '';
        $doc = new DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="eix-root">' . $in . '</div>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        $root = $doc->getElementById('eix-root');
        $out = [];
        foreach ($root->childNodes as $c) {
            if ($c instanceof DOMText) {
                if (trim($c->data) !== '') throw new InvalidArgumentException('Text must sit inside a paragraph, heading, list or table.');
                continue;
            }
            if (!($c instanceof DOMElement)) continue;
            $tag = strtolower($c->tagName);
            if ($itemsOnly ? $tag !== 'li' : !in_array($tag, self::BLOCKS, true)) {
                throw new InvalidArgumentException($itemsOnly ? 'Only list items can go here.' : 'That kind of section is not allowed here.');
            }
            $out[] = self::block($c, $classes);
        }
        return implode("\n", array_filter($out, 'strlen'));
    }

    private static function cls(DOMElement $n, string $tag, array $classes): string
    {
        $keep = array_intersect(preg_split('/\s+/', trim($n->getAttribute('class'))), $classes[$tag] ?? []);
        return $keep ? ' class="' . htmlspecialchars(implode(' ', $keep), ENT_QUOTES, 'UTF-8') . '"' : '';
    }

    private static function inline(DOMElement $n): string
    {
        $inner = '';
        foreach ($n->childNodes as $c) $inner .= self::node($c);
        $inner = preg_replace('/[ \t\n]+/', ' ', $inner);
        return trim(preg_replace(['/^(\s*<br>)+/', '/(<br>\s*)+$/'], '', trim($inner)));
    }

    private static function block(DOMElement $n, array $classes): string
    {
        $tag = strtolower($n->tagName);
        $c = self::cls($n, $tag, $classes);
        if ($tag === 'ul' || $tag === 'ol') {
            $items = '';
            foreach ($n->childNodes as $li) {
                if ($li instanceof DOMElement && strtolower($li->tagName) === 'li') $items .= self::block($li, $classes);
            }
            return $items === '' ? '' : "<$tag$c>$items</$tag>";
        }
        if ($tag === 'table') {
            $rows = [];
            foreach ($n->getElementsByTagName('tr') as $tr) {
                $cells = '';
                foreach ($tr->childNodes as $td) {
                    if (!($td instanceof DOMElement)) continue;
                    $t = strtolower($td->tagName) === 'th' ? 'th' : 'td';
                    $cells .= "<$t" . self::boxStyle($td->getAttribute('style'), true) . '>' . self::inline($td) . "</$t>";
                }
                if ($cells !== '') $rows[] = ['head' => strtolower($tr->parentNode->nodeName) === 'thead', 'html' => "<tr>$cells</tr>"];
            }
            if (!$rows) return '';
            $head = implode('', array_column(array_filter($rows, function ($r) { return $r['head']; }), 'html'));
            $body = implode('', array_column(array_filter($rows, function ($r) { return !$r['head']; }), 'html'));
            $ts = preg_match('/border-collapse\s*:\s*collapse/i', $n->getAttribute('style')) ? ' style="border-collapse:collapse"' : '';
            return "<table$c$ts>" . ($head !== '' ? "<thead>$head</thead>" : '') . ($body !== '' ? "<tbody>$body</tbody>" : '') . '</table>';
        }
        return "<$tag$c" . self::boxStyle($n->getAttribute('style'), false) . '>' . self::inline($n) . "</$tag>";
    }

    /** Alignment for any block; borders and background for table cells. Returns ' style="..."' or ''. */
    private static function boxStyle(string $style, bool $cell): string
    {
        $out = [];
        foreach (explode(';', $style) as $d) {
            if (strpos($d, ':') === false) continue;
            [$p, $v] = array_map('trim', explode(':', $d, 2));
            $p = strtolower($p);
            if ($p === 'text-align' && in_array($v, ['left', 'center', 'right', 'justify'], true)) $out[] = "text-align:$v";
            if (!$cell) continue;
            if ($p === 'background-color' && ($c = self::colour($v)) !== '') $out[] = "background-color:$c";
            if ($p === 'border' || $p === 'border-style' || $p === 'border-width' || $p === 'border-color') {
                if ($p !== 'border') continue; // browsers expand our shorthand; the shorthand is what we write back
                if ($v === 'none' || preg_match('/^none\b/', $v)) { $out[] = 'border:none'; continue; }
                if (preg_match('/^([1-6])px (solid|dashed|dotted|double) (.+)$/', $v, $m) && ($c = self::colour($m[3])) !== '') $out[] = "border:{$m[1]}px {$m[2]} $c";
            }
        }
        return $out ? ' style="' . htmlspecialchars(implode(';', $out), ENT_QUOTES, 'UTF-8') . '"' : '';
    }

    public static function style(string $style): string
    {
        $out = [];
        foreach (explode(';', $style) as $d) {
            if (strpos($d, ':') === false) continue;
            [$prop, $val] = array_map('trim', explode(':', $d, 2));
            $prop = strtolower($prop);
            if ($prop === 'color' && ($v = self::colour($val)) !== '') $out['color'] = $v;
            if ($prop === 'font-size' && preg_match('/^(0?\.[5-9]\d*|[1-3](\.\d+)?|4)em$/', $val)) $out['font-size'] = $val;
            if ($prop === 'font-family' && (preg_match('/^var\(--[A-Za-z0-9_-]+\)$/', $val) || preg_match('/^[A-Za-z0-9 ,"\'-]{1,120}$/', $val))) {
                $out['font-family'] = str_replace('"', "'", $val);
            }
        }
        $s = [];
        foreach ($out as $k => $v) $s[] = "$k:$v";
        return implode(';', $s);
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
