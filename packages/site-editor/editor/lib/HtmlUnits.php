<?php
/**
 * HtmlUnits: finds the editable pieces ("units") of a static HTML page and
 * splices edits back into the file without re-serialising anything else.
 *
 * The same algorithm is implemented in tools/apply_edits.py so that sites built
 * by a generator can re-apply edits after a rebuild. Keep the two in step.
 *
 * A unit is:
 *  - an element with data-edit="name" (key = that name), or
 *  - an <img>, or
 *  - an element whose tag is in TEXT_TAGS and whose content is only plain text
 *    and inline formatting (PHRASING), and which is not inside another unit,
 * and which sits inside one of the regions (main, header, footer).
 * Elements inside data-noedit are never units.
 *
 * Key = "<region>/<tag>:<n>" where n counts units of that tag in that region,
 * in document order, starting at 1. Header and footer are "shared" regions:
 * the editor applies changes there to every page that has the same content.
 */
final class HtmlUnits
{
    const VOID = ['area','base','br','col','embed','hr','img','input','link','meta','source','track','wbr'];
    const RAW = ['script','style','textarea','title','template','svg'];
    const TEXT_TAGS = ['h1','h2','h3','h4','h5','h6','p','li','dt','dd','summary','figcaption',
                       'blockquote','td','th','caption','label','legend','a','button','span'];
    const PHRASING = ['a','strong','em','b','i','u','br','span','small','sup','sub','code','mark','abbr','time','s','strike','font'];
    const TABLE_PARTS = ['thead','tbody','tfoot','tr','td','th','caption'];
    const REGIONS = ['main','header','footer'];
    const SHARED_REGIONS = ['header','footer'];
    const CLOSES_P = ['address','article','aside','blockquote','details','div','dl','fieldset','figcaption','figure',
                      'footer','form','h1','h2','h3','h4','h5','h6','header','hr','main','nav','ol','p','pre',
                      'section','table','ul'];

    /** @var string */ public $html;
    /** @var array[] */ public $elements = [];

    public function __construct(string $html)
    {
        $this->html = $html;
        $this->parse();
    }

    /** Tokenise into a flat list of elements with byte offsets and parent links. */
    private function parse(): void
    {
        $h = $this->html;
        $len = strlen($h);
        $i = 0;
        $stack = [];
        $els = [];
        while ($i < $len) {
            $lt = strpos($h, '<', $i);
            if ($lt === false) break;
            if (substr_compare($h, '<!--', $lt, 4) === 0) {
                $end = strpos($h, '-->', $lt + 4);
                $i = $end === false ? $len : $end + 3;
                continue;
            }
            if ($lt + 1 < $len && ($h[$lt + 1] === '!' || $h[$lt + 1] === '?')) {
                $end = strpos($h, '>', $lt);
                $i = $end === false ? $len : $end + 1;
                continue;
            }
            if (!preg_match('/\G<(\/?)([a-zA-Z][a-zA-Z0-9-]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/A', $h, $m, 0, $lt)) {
                $i = $lt + 1;
                continue;
            }
            $tagEnd = $lt + strlen($m[0]);
            $name = strtolower($m[2]);
            if ($m[1] === '/') {
                for ($k = count($stack) - 1; $k >= 0; $k--) {
                    if ($els[$stack[$k]]['name'] === $name) {
                        while (count($stack) > $k) {
                            $idx = array_pop($stack);
                            $els[$idx]['innerEnd'] = $lt;
                            $els[$idx]['end'] = $tagEnd;
                        }
                        break;
                    }
                }
                $i = $tagEnd;
                continue;
            }
            // Implied end tags for loosely written HTML.
            if ($stack) {
                $top = $els[end($stack)]['name'];
                if (($top === 'p' && in_array($name, self::CLOSES_P, true))
                    || ($top === 'li' && $name === 'li')
                    || (in_array($top, ['dt','dd'], true) && in_array($name, ['dt','dd'], true))) {
                    $idx = array_pop($stack);
                    $els[$idx]['innerEnd'] = $lt;
                    $els[$idx]['end'] = $lt;
                }
            }
            $el = [
                'name' => $name, 'start' => $lt, 'tagEnd' => $tagEnd,
                'innerStart' => $tagEnd, 'innerEnd' => $tagEnd, 'end' => $tagEnd,
                'attrs' => self::parseAttrs($m[3]),
                'parent' => $stack ? end($stack) : -1, 'void' => false,
            ];
            $selfClose = substr(rtrim($m[3]), -1) === '/';
            $idx = count($els);
            $els[] = $el;
            if (in_array($name, self::VOID, true) || $selfClose) {
                $els[$idx]['void'] = true;
                $i = $tagEnd;
                continue;
            }
            if (in_array($name, self::RAW, true)) {
                $close = stripos($h, '</' . $name, $tagEnd);
                if ($close === false) $close = $len;
                $gt = strpos($h, '>', $close);
                $els[$idx]['innerEnd'] = $close;
                $els[$idx]['end'] = $gt === false ? $len : $gt + 1;
                $i = $els[$idx]['end'];
                continue;
            }
            $stack[] = $idx;
            $i = $tagEnd;
        }
        foreach ($stack as $idx) { $els[$idx]['innerEnd'] = $len; $els[$idx]['end'] = $len; }
        $this->elements = $els;
    }

    public static function parseAttrs(string $s): array
    {
        $out = [];
        preg_match_all('/([^\s=\/"\'>]+)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+))?/', $s, $mm, PREG_SET_ORDER);
        foreach ($mm as $a) {
            $v = $a[2] ?? '';
            if ($v !== '' && ($v[0] === '"' || $v[0] === "'")) $v = substr($v, 1, -1);
            $out[strtolower($a[1])] = html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return $out;
    }

    /** Returns units in document order: [key => ['el'=>index, 'region'=>..., 'kind'=>'text'|'image'|'section', 'shared'=>bool]] */
    public function units(): array
    {
        $els = $this->elements;
        $n = count($els);
        // Pure = only phrasing children (computed bottom-up; children come after parents).
        $pure = array_fill(0, $n, true);
        for ($i = $n - 1; $i >= 0; $i--) {
            $p = $els[$i]['parent'];
            if ($p >= 0 && (!$pure[$i] || !in_array($els[$i]['name'], self::PHRASING, true))) $pure[$p] = false;
        }
        // Whole tables and lists in the main area are edited as one piece when they hold only simple content.
        $badT = array_fill(0, $n, false);
        $badL = array_fill(0, $n, false);
        for ($i = $n - 1; $i >= 0; $i--) {
            $p = $els[$i]['parent'];
            if ($p < 0) continue;
            $nm = $els[$i]['name'];
            if ($badT[$i] || !in_array($nm, array_merge(self::TABLE_PARTS, self::PHRASING), true)) $badT[$p] = true;
            if ($nm !== 'li' || !$pure[$i]) $badL[$p] = true;
        }
        $units = [];
        $counts = [];
        $isUnit = array_fill(0, $n, false);
        $blocked = array_fill(0, $n, false); // inside a unit or data-noedit
        $region = array_fill(0, $n, null);
        for ($i = 0; $i < $n; $i++) {
            $e = $els[$i];
            $p = $e['parent'];
            if ($p >= 0) {
                $region[$i] = $region[$p];
                $blocked[$i] = $blocked[$p] || $isUnit[$p];
            }
            if ($region[$i] === null && in_array($e['name'], self::REGIONS, true)) $region[$i] = $e['name'];
            if (isset($e['attrs']['data-noedit'])) $blocked[$i] = true;
            if ($blocked[$i] || $region[$i] === null) continue;
            $key = null;
            $kind = 'text';
            $hasId = isset($e['attrs']['data-edit']) && $e['attrs']['data-edit'] !== '';
            if (!$hasId && (($e['name'] === 'section' && $region[$i] === 'main') || ($e['name'] === 'footer' && ($p < 0 || $region[$p] === null)))) {
                // A section (or the footer) whose background colour can be changed. Its contents stay editable.
                $c = $region[$i] . '/' . $e['name'];
                $counts[$c] = ($counts[$c] ?? 0) + 1;
                $units[$c . ':' . $counts[$c]] = ['el' => $i, 'region' => $region[$i], 'kind' => 'section', 'tag' => $e['name'],
                                                  'shared' => in_array($region[$i], self::SHARED_REGIONS, true)];
                continue;
            }
            if (isset($e['attrs']['data-edit']) && $e['attrs']['data-edit'] !== '' && !$e['void']) {
                $key = 'id/' . $e['attrs']['data-edit'];
            } elseif ($e['name'] === 'img') {
                $kind = 'image';
            } elseif ($region[$i] === 'main' && (($e['name'] === 'table' && !$badT[$i]) || (in_array($e['name'], ['ul', 'ol'], true) && !$badL[$i]))) {
                // a simple table or list: one unit
            } elseif (!(in_array($e['name'], self::TEXT_TAGS, true) && $pure[$i] && !$e['void'])) {
                continue;
            } elseif (trim(strip_tags(substr($this->html, $e['innerStart'], $e['innerEnd'] - $e['innerStart']))) === ''
                      && $e['name'] !== 'a') {
                continue; // empty containers (eg. form status lines) are not content
            }
            if ($key === null) {
                $c = $region[$i] . '/' . $e['name'];
                $counts[$c] = ($counts[$c] ?? 0) + 1;
                $key = $c . ':' . $counts[$c];
            }
            $isUnit[$i] = true;
            $units[$key] = ['el' => $i, 'region' => $region[$i], 'kind' => $kind, 'tag' => $e['name'],
                            'shared' => in_array($region[$i], self::SHARED_REGIONS, true)];
        }
        return $units;
    }

    public function inner(int $i): string
    {
        $e = $this->elements[$i];
        return substr($this->html, $e['innerStart'], $e['innerEnd'] - $e['innerStart']);
    }

    /** Current editable values for a unit, as the editor and edits log store them. */
    public function value(array $u): array
    {
        $e = $this->elements[$u['el']];
        if ($u['kind'] === 'image') {
            return ['src' => $e['attrs']['src'] ?? '', 'alt' => $e['attrs']['alt'] ?? '',
                    'width' => preg_match('/(?:^|;)\s*width\s*:\s*(\d+)%/i', $e['attrs']['style'] ?? '', $m) ? $m[1] : ''];
        }
        if ($u['kind'] === 'section') {
            return ['bg' => preg_match('/(?:^|;)\s*background-color\s*:\s*([^;]+)/i', $e['attrs']['style'] ?? '', $m) ? trim($m[1]) : ''];
        }
        $v = ['html' => $this->inner($u['el'])];
        if ($e['name'] === 'a') {
            $v['href'] = $e['attrs']['href'] ?? '';
            $v['target'] = ($e['attrs']['target'] ?? '') === '_blank' ? '_blank' : '';
        }
        return $v;
    }

    /**
     * Build the replacement ranges for one change. $change may contain html, href, src, alt.
     * Values must already be sanitised.
     */
    public function rangesFor(array $u, array $change): array
    {
        $i = $u['el'];
        $e = $this->elements[$i];
        $r = [];
        $attrSet = [];
        $attrDrop = [];
        if ($u['kind'] === 'image') {
            if (isset($change['src']) && $change['src'] !== ($e['attrs']['src'] ?? '')) {
                $attrSet['src'] = $change['src'];
                $attrDrop = ['srcset', 'sizes', 'width', 'height'];
                // A <picture> wrapper's <source> tags would override the new image: remove them.
                $p = $e['parent'];
                if ($p >= 0 && $this->elements[$p]['name'] === 'picture') {
                    foreach ($this->elements as $s) {
                        if ($s['parent'] === $p && $s['name'] === 'source') $r[] = [$s['start'], $s['end'], ''];
                    }
                }
            }
            if (isset($change['alt'])) $attrSet['alt'] = $change['alt'];
            if (isset($change['width'])) {
                // Size as a share of the space available, so it still shrinks on phones.
                $style = self::styleWithout($e['attrs']['style'] ?? '', ['width', 'height', 'max-width']);
                if ($change['width'] !== '') $style = ltrim($style . ';width:' . (int)$change['width'] . '%;height:auto', ';');
                if ($style === '') $attrDrop[] = 'style'; else $attrSet['style'] = $style;
                if ($change['width'] !== '') $attrDrop = array_merge($attrDrop, ['width', 'height']);
            }
        } elseif ($u['kind'] === 'section') {
            if (isset($change['bg'])) {
                $style = self::styleWithout($e['attrs']['style'] ?? '', ['background-color']);
                if ($change['bg'] !== '') $style = ltrim($style . ';background-color:' . $change['bg'], ';');
                if ($style === '') $attrDrop[] = 'style'; else $attrSet['style'] = $style;
            }
        } else {
            if (isset($change['html'])) $r[] = [$e['innerStart'], $e['innerEnd'], $change['html']];
            if (isset($change['href']) && $e['name'] === 'a') $attrSet['href'] = $change['href'];
            if (isset($change['target']) && $e['name'] === 'a') {
                if ($change['target'] === '_blank') { $attrSet['target'] = '_blank'; $attrSet['rel'] = 'noopener'; }
                else {
                    $attrDrop[] = 'target';
                    if (in_array($e['attrs']['rel'] ?? '', ['noopener', 'noopener noreferrer', 'noreferrer noopener'], true)) $attrDrop[] = 'rel';
                }
            }
        }
        $attrDrop = array_values(array_diff(array_unique($attrDrop), array_keys($attrSet)));
        if ($attrSet || $attrDrop) {
            $r[] = [$e['start'], $e['tagEnd'], self::rewriteTag(substr($this->html, $e['start'], $e['tagEnd'] - $e['start']), $attrSet, $attrDrop)];
        }
        return $r;
    }

    /** An inline style with the named properties removed. */
    public static function styleWithout(string $style, array $props): string
    {
        $keep = [];
        foreach (explode(';', $style) as $d) {
            $d = trim($d);
            if ($d === '' || strpos($d, ':') === false) continue;
            if (in_array(strtolower(trim(explode(':', $d, 2)[0])), $props, true)) continue;
            $keep[] = $d;
        }
        return implode(';', $keep);
    }

    /** Rewrite a start tag, changing only the named attributes. */
    public static function rewriteTag(string $tag, array $set, array $drop): string
    {
        $self = preg_match('/\/\s*>$/', $tag) === 1;
        $body = preg_replace('/\s*\/?\s*>$/', '', $tag);
        foreach (array_merge(array_keys($set), $drop) as $name) {
            $body = preg_replace('/\s' . preg_quote($name, '/') . '(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+))?(?=[\s\/>]|$)/i', '', $body);
        }
        foreach ($set as $name => $val) {
            $body .= ' ' . $name . '="' . htmlspecialchars($val, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '"';
        }
        return $body . ($self ? ' />' : '>');
    }

    /** Apply [start, end, replacement] ranges (non-overlapping) and return the new HTML. */
    public static function splice(string $html, array $ranges): string
    {
        usort($ranges, function ($a, $b) { return $b[0] <=> $a[0]; });
        $last = PHP_INT_MAX;
        foreach ($ranges as [$s, $e, $rep]) {
            if ($e > $last) throw new RuntimeException('Overlapping edits');
            $html = substr($html, 0, $s) . $rep . substr($html, $e);
            $last = $s;
        }
        return $html;
    }

    /** Add data-eix-key attributes so the editor overlay can find each unit. */
    public function annotate(): string
    {
        $ranges = [];
        foreach ($this->units() as $key => $u) {
            $e = $this->elements[$u['el']];
            $tag = substr($this->html, $e['start'], $e['tagEnd'] - $e['start']);
            $extra = ' data-eix-key="' . htmlspecialchars($key, ENT_QUOTES) . '" data-eix-kind="' . $u['kind'] . '"'
                   . ($u['shared'] ? ' data-eix-shared="1"' : '');
            $new = preg_replace('/(\s*\/?\s*>)$/', $extra . '$1', $tag, 1);
            $ranges[] = [$e['start'], $e['tagEnd'], $new];
        }
        return self::splice($this->html, $ranges);
    }

    // ---- Page title and meta description ----

    public static function getMeta(string $html): array
    {
        $title = preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m) ? html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
        $desc = '';
        if (preg_match('/<meta\s[^>]*name\s*=\s*["\']description["\'][^>]*>/i', $html, $m)) {
            $a = self::parseAttrs($m[0]);
            $desc = $a['content'] ?? '';
        }
        return ['title' => $title, 'description' => $desc];
    }

    public static function setMeta(string $html, array $meta): string
    {
        $esc = function ($s) { return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8'); };
        if (isset($meta['title'])) {
            $t = $esc($meta['title']);
            $html = preg_match('/<title[^>]*>.*?<\/title>/is', $html)
                ? preg_replace_callback('/(<title[^>]*>).*?(<\/title>)/is', function ($m) use ($t) { return $m[1] . $t . $m[2]; }, $html, 1)
                : preg_replace('/<\/head>/i', "<title>$t</title>\n</head>", $html, 1);
        }
        if (isset($meta['description'])) {
            $tag = '<meta name="description" content="' . $esc($meta['description']) . '">';
            $html = preg_match('/<meta\s[^>]*name\s*=\s*["\']description["\'][^>]*>/i', $html)
                ? preg_replace_callback('/<meta\s[^>]*name\s*=\s*["\']description["\'][^>]*>/i', function () use ($tag) { return $tag; }, $html, 1)
                : preg_replace('/<\/head>/i', "$tag\n</head>", $html, 1);
        }
        return $html;
    }
}
