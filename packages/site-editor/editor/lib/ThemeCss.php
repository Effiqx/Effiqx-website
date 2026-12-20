<?php
/**
 * Finds a site's colour settings: CSS custom properties declared in :root { ... }
 * whose values contain colours (#hex, rgb(), rgba()). Each colour in a value can be
 * changed; everything else in the file is left exactly as it was.
 *
 * Sites can give the colours friendly names with a comment anywhere in the CSS file:
 *   /* site-editor-colors: --bg=Page background; --text=Main text *\/
 * Only listed colours are shown when such a comment exists; otherwise all are shown.
 */
final class ThemeCss
{
    const TOKEN = '/#[0-9a-fA-F]{8}\b|#[0-9a-fA-F]{6}\b|#[0-9a-fA-F]{3,4}\b|rgba?\(\s*[0-9.]+%?\s*,\s*[0-9.]+%?\s*,\s*[0-9.]+%?\s*(?:,\s*[0-9.]+%?\s*)?\)/';

    /** Site-relative paths of CSS files that declare colours. */
    public static function files(): array
    {
        $out = [];
        $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator(App::$siteRoot, FilesystemIterator::SKIP_DOTS),
            function ($f) {
                if ($f->getFilename()[0] === '.') return false;
                if ($f->isDir()) return $f->getRealPath() !== App::$editorDir && !in_array($f->getFilename(), ['node_modules', 'uploads', 'cgi-bin'], true);
                return (bool)preg_match('/\.css$/i', $f->getFilename());
            }));
        foreach ($it as $f) {
            if (count($out) >= 50) break;
            if ($f->getSize() > 2000000) continue;
            $rel = App::relPath($f->getRealPath());
            if (self::parse((string)file_get_contents($f->getRealPath()))) $out[] = $rel;
        }
        sort($out);
        return $out;
    }

    public static function file(string $rel): ?string
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');
        if (!preg_match('/\.css$/i', $rel) || preg_match('#(^|/)\.#', $rel)) return null;
        $abs = realpath(App::$siteRoot . '/' . $rel);
        if (!$abs || strpos($abs, App::$siteRoot . DIRECTORY_SEPARATOR) !== 0 || strpos($abs, App::$editorDir . DIRECTORY_SEPARATOR) === 0) return null;
        return is_file($abs) ? $abs : null;
    }

    /**
     * Returns [name => ['label'=>..., 'value'=>..., 'start'=>, 'end'=>, 'tokens'=>[...]]] in file order.
     * start/end are the byte offsets of the value.
     */
    public static function parse(string $css): array
    {
        $labels = [];
        if (preg_match('/\/\*\s*site-editor-colou?rs:(.*?)\*\//s', $css, $m)) {
            foreach (preg_split('/;/', $m[1]) as $pair) {
                if (preg_match('/^\s*(--[A-Za-z0-9_-]+)\s*=\s*(.+?)\s*$/s', $pair, $p)) $labels[$p[1]] = preg_replace('/\s+/', ' ', $p[2]);
            }
        }
        $vars = [];
        if (!preg_match_all('/:root\s*\{/', $css, $roots, PREG_OFFSET_CAPTURE)) return [];
        foreach ($roots[0] as $r) {
            $open = $r[1] + strlen($r[0]);
            $close = strpos($css, '}', $open);
            if ($close === false) continue;
            $block = substr($css, $open, $close - $open);
            preg_match_all('/(--[A-Za-z0-9_-]+)\s*:\s*([^;]*?)\s*(?=;|$)/s', $block, $decl, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($decl as $d) {
                $name = $d[1][0];
                $value = $d[2][0];
                if ($labels && !isset($labels[$name])) continue;
                preg_match_all(self::TOKEN, $value, $t);
                if (!$t[0]) continue;
                $vars[$name] = ['label' => $labels[$name] ?? $name, 'value' => $value, 'start' => $open + $d[2][1],
                                'end' => $open + $d[2][1] + strlen($value), 'tokens' => $t[0]];
            }
        }
        if ($labels) { // list in the order the site author chose
            $ordered = [];
            foreach ($labels as $n => $_) if (isset($vars[$n])) $ordered[$n] = $vars[$n];
            $vars = $ordered;
        }
        return $vars;
    }

    /** A colour the editor will write: #rgb, #rrggbb, #rrggbbaa or rgb()/rgba() with plain numbers. */
    public static function validColour(string $c): bool
    {
        return (bool)preg_match('/^(#[0-9a-fA-F]{3}|#[0-9a-fA-F]{4}|#[0-9a-fA-F]{6}|#[0-9a-fA-F]{8}|rgba?\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*(,\s*(0|1|0?\.\d+)\s*)?\))$/', trim($c));
    }

    /** Replace the colour tokens of one value, in order, keeping everything else. */
    public static function rebuild(string $value, array $tokens): string
    {
        $i = 0;
        return preg_replace_callback(self::TOKEN, function ($m) use (&$i, $tokens) {
            $new = $tokens[$i] ?? $m[0];
            $i++;
            return $new;
        }, $value);
    }

    /**
     * Font settings: :root variables holding a font list (eg. --body: "Inter", sans-serif).
     * Friendly names come from a comment:  /* site-editor-fonts: --body=Main font; --display=Headings *\/
     */
    public static function fonts(string $css): array
    {
        $labels = [];
        if (preg_match('/\/\*\s*site-editor-fonts:(.*?)\*\//s', $css, $m)) {
            foreach (explode(';', $m[1]) as $pair) {
                if (preg_match('/^\s*(--[A-Za-z0-9_-]+)\s*=\s*(.+?)\s*$/s', $pair, $p)) $labels[$p[1]] = preg_replace('/\s+/', ' ', $p[2]);
            }
        }
        $out = [];
        if (!preg_match_all('/:root\s*\{([^}]*)\}/', $css, $roots)) return [];
        foreach ($roots[1] as $block) {
            preg_match_all('/(--[A-Za-z0-9_-]+)\s*:\s*([^;]*?)\s*(?=;|$)/s', $block, $decl, PREG_SET_ORDER);
            foreach ($decl as $d) {
                if ($labels ? !isset($labels[$d[1]]) : !preg_match('/\b(sans-serif|serif|monospace|system-ui|cursive)\b/i', $d[2])) continue;
                $first = trim(explode(',', $d[2])[0], " \"'");
                $out[$d[1]] = $labels[$d[1]] ?? $first;
            }
        }
        if ($labels) {
            $ordered = [];
            foreach ($labels as $n => $_) if (isset($out[$n])) $ordered[$n] = $out[$n];
            $out = $ordered;
        }
        return $out;
    }

    const DEFAULT_STYLES = ['Paragraph' => 'p', 'Heading' => 'h2', 'Subheading' => 'h3', 'Small heading' => 'h4',
                            'Quote' => 'blockquote', 'Bulleted list' => 'ul', 'Numbered list' => 'ol'];

    /**
     * Paragraph and list styles offered in the editor: label => selector (tag or tag.class).
     * Sites add their own design styles with a comment:
     *   /* site-editor-styles: Lead paragraph=p.lead; Tick list=ul.list-check *\/
     */
    public static function styles(): array
    {
        $out = self::DEFAULT_STYLES;
        foreach (self::files() as $f) {
            $css = (string)file_get_contents(self::file($f));
            if (!preg_match('/\/\*\s*site-editor-styles:(.*?)\*\//s', $css, $m)) continue;
            foreach (explode(';', $m[1]) as $pair) {
                if (preg_match('/^\s*([^=]{1,60}?)\s*=\s*((?:p|h[2-4]|blockquote|ul|ol|table)(?:\.[A-Za-z0-9_-]+)?)\s*$/', $pair, $p)) $out[trim($p[1])] = $p[2];
            }
        }
        return $out;
    }

    /** tag => list of classes the editor may write, taken from the styles above. */
    public static function allowedClasses(): array
    {
        $out = [];
        foreach (self::styles() as $sel) {
            $parts = explode('.', $sel, 2);
            if (isset($parts[1])) $out[$parts[0]][] = $parts[1];
        }
        return $out;
    }
}
