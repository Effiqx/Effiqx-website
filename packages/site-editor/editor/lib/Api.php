<?php
/** JSON actions used by the page editor. The caller has already checked sign-in and CSRF. */
final class Api
{
    public static function handle(string $action, array $in): array
    {
        if (in_array($action, ['save', 'upload', 'restore', 'colours'], true)) Licence::requireSave();
        switch ($action) {
            case 'save': return self::save($in);
            case 'upload': return self::upload();
            case 'restore': return self::restore($in);
            case 'sync': return self::retrySync();
            case 'colours': return self::saveColours($in);
        }
        http_response_code(404);
        throw new RuntimeException('Unknown action.');
    }

    /** Clean one change from the browser. Returns only the fields that are allowed for that kind of unit. */
    private static function clean(array $unit, array $c, array $attrs = []): array
    {
        $out = [];
        if ($unit['kind'] === 'image') {
            if (isset($c['src'])) {
                $src = Sanitizer::url((string)$c['src']);
                if ($src === '' || preg_match('/^(mailto|tel):/i', $src)) throw new InvalidArgumentException('That image address is not allowed.');
                $out['src'] = $src;
            }
            if (isset($c['alt'])) $out['alt'] = Sanitizer::text((string)$c['alt'], 300);
            if (isset($c['width'])) {
                $w = trim((string)$c['width']);
                if ($w !== '' && (!ctype_digit($w) || (int)$w < 5 || (int)$w > 100)) throw new InvalidArgumentException('Picture sizes go from 5% to 100%.');
                $out['width'] = $w === '' ? '' : (string)(int)$w;
            }
            return $out;
        }
        if ($unit['kind'] === 'section') {
            if (isset($c['bg'])) {
                $bg = trim((string)$c['bg']);
                if ($bg !== '' && Sanitizer::colour($bg) === '') throw new InvalidArgumentException('That background colour is not allowed.');
                $out['bg'] = $bg;
            }
            return $out;
        }
        if (isset($c['block'])) {
            // The part was restyled, turned into a list or table, or had sections added or removed.
            $blockable = in_array($unit['tag'], ['p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'li', 'ul', 'ol', 'table'], true);
            if (!$blockable || $unit['region'] !== 'main') throw new InvalidArgumentException('Styles, lists and tables can only be changed in the main part of the page.');
            require_once __DIR__ . '/ThemeCss.php';
            $classes = ThemeCss::allowedClasses();
            // Classes the part already had stay allowed, so its design is kept.
            foreach (preg_split('/\s+/', trim($attrs['class'] ?? '')) as $cl) if ($cl !== '') $classes[$unit['tag']][] = $cl;
            $out['block'] = Sanitizer::blocks((string)$c['block'], $unit['tag'] === 'li', $classes);
            return $out;
        }
        if (isset($c['html'])) $out['html'] = Sanitizer::html((string)$c['html']);
        if (isset($c['href']) && $unit['tag'] === 'a') {
            $href = Sanitizer::url((string)$c['href']);
            if ($href === '' && trim((string)$c['href']) !== '') throw new InvalidArgumentException('That link address is not allowed. Use a web address, a page on this site, mailto: or tel:.');
            $out['href'] = $href;
        }
        if (isset($c['target']) && $unit['tag'] === 'a') $out['target'] = $c['target'] === '_blank' ? '_blank' : '';
        return $out;
    }

    private static function save(array $in): array
    {
        $rel = (string)($in['page'] ?? '');
        $file = App::pageFile($rel);
        if (!$file) throw new InvalidArgumentException('That page cannot be edited.');
        $changes = is_array($in['changes'] ?? null) ? $in['changes'] : [];
        $meta = is_array($in['meta'] ?? null) ? $in['meta'] : [];
        if (count($changes) > 2000) throw new InvalidArgumentException('Too many changes at once.');

        return App::locked(function () use ($rel, $file, $changes, $meta, $in) {
            $html = (string)file_get_contents($file);
            if (!hash_equals(sha1($html), (string)($in['hash'] ?? ''))) {
                http_response_code(409);
                throw new RuntimeException('This page was changed by someone else (or by a deploy) since you opened it. Copy any text you need, then reload the page.');
            }
            $doc = new HtmlUnits($html);
            $units = $doc->units();
            $ranges = [];
            $before = [];
            $after = [];
            $shared = [];
            foreach ($changes as $key => $c) {
                $key = (string)$key;
                if (!isset($units[$key]) || !is_array($c)) throw new InvalidArgumentException('Part of the page could not be found. Reload the page and try again.');
                $u = $units[$key];
                $clean = self::clean($u, $c, $doc->elements[$u['el']]['attrs']);
                $old = $doc->value($u);
                if (isset($clean['block'])) {
                    $e = $doc->elements[$u['el']];
                    $outer = substr($html, $e['start'], $e['end'] - $e['start']);
                    if ($clean['block'] === $outer) continue;
                    $ranges[] = [$e['start'], $e['end'], $clean['block']];
                    $before[$key] = ['block' => $outer];
                    $after[$key] = $clean;
                    continue;
                }
                $clean = array_filter($clean, function ($v, $k) use ($old) { return !array_key_exists($k, $old) || $old[$k] !== $v; }, ARRAY_FILTER_USE_BOTH);
                if (!$clean) continue;
                $ranges = array_merge($ranges, $doc->rangesFor($u, $clean));
                $before[$key] = array_intersect_key($old, $clean);
                $after[$key] = $clean;
                if ($u['shared']) $shared[$key] = ['old' => $before[$key], 'new' => $clean];
            }
            $new = HtmlUnits::splice($html, $ranges);
            $oldMeta = HtmlUnits::getMeta($html);
            $setMeta = [];
            foreach (['title' => 200, 'description' => 400] as $k => $max) {
                if (!isset($meta[$k])) continue;
                $v = Sanitizer::text((string)$meta[$k], $max);
                if ($v === $oldMeta[$k]) continue;
                $setMeta[$k] = $v;
                $before['meta/' . $k] = ['text' => $oldMeta[$k]];
                $after['meta/' . $k] = ['text' => $v];
            }
            $new = HtmlUnits::setMeta($new, $setMeta);
            if ($new === $html) return ['ok' => true, 'hash' => sha1($html), 'message' => 'Nothing to save.', 'pages' => 0];

            $writes = [$rel => [$file, $html, $new, $before, $after]];
            // Header and footer appear on every page: update other pages that show the same content.
            if ($shared) {
                foreach (array_keys(App::pages()) as $other) {
                    if ($other === $rel) continue;
                    $of = App::pageFile($other);
                    $oh = (string)file_get_contents($of);
                    $od = new HtmlUnits($oh);
                    $ou = $od->units();
                    $or = []; $ob = []; $oa = [];
                    foreach ($shared as $key => $s) {
                        if (!isset($ou[$key])) continue;
                        $cur = array_intersect_key($od->value($ou[$key]), $s['new']);
                        if ($cur != $s['old']) continue;
                        $or = array_merge($or, $od->rangesFor($ou[$key], $s['new']));
                        $ob[$key] = $s['old'];
                        $oa[$key] = $s['new'];
                    }
                    if ($or) $writes[$other] = [$of, $oh, HtmlUnits::splice($oh, $or), $ob, $oa];
                }
            }
            $sync = [];
            foreach ($writes as $r => [$f, $oldHtml, $newHtml, $b, $a]) {
                App::backup($r, $oldHtml, 'Before edit');
                App::atomicWrite($f, $newHtml);
                App::recordEdits($r, $b, $a);
                $sync[$r] = $f;
            }
            // Include newly uploaded images used by this save.
            foreach ($after as $a) {
                if (empty($a['src'])) continue;
                $up = self::uploadFileFor($a['src']);
                if ($up) $sync[App::relPath($up)] = $up;
            }
            $n = count($writes);
            App::log('Saved ' . $rel . ($n > 1 ? " (+" . ($n - 1) . ' pages sharing the header/footer)' : ''));
            $gh = App::github()->push($sync, 'Site editor: update ' . $rel, App::$siteRoot, App::editsJson());
            return ['ok' => true, 'hash' => sha1($new), 'pages' => $n, 'sync' => $gh,
                    'message' => $n > 1 ? "Saved. The header/footer change was also made on " . ($n - 1) . " other pages." : 'Saved.'];
        });
    }

    /** If $src points at a file in the uploads folder, return its absolute path. */
    private static function uploadFileFor(string $src): ?string
    {
        $prefix = App::siteBase() . '/' . trim(App::$settings['uploads_dir'], '/') . '/';
        if (strpos($src, $prefix) !== 0) return null;
        $abs = realpath(App::$siteRoot . '/' . substr($src, strlen(App::siteBase()) + 1));
        $dir = realpath(App::$siteRoot . '/' . trim(App::$settings['uploads_dir'], '/'));
        return ($abs && $dir && strpos($abs, $dir . DIRECTORY_SEPARATOR) === 0 && is_file($abs)) ? $abs : null;
    }

    private static function upload(): array
    {
        $f = $_FILES['file'] ?? null;
        if (!$f || !is_array($f) || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) {
            $code = $f['error'] ?? -1;
            throw new InvalidArgumentException(in_array($code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 'That image is too big for this server.' : 'The upload did not arrive. Please try again.');
        }
        if ($f['size'] > App::UPLOAD_MAX) throw new InvalidArgumentException('Images must be under 8 MB.');
        $info = @getimagesize($f['tmp_name']);
        $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
        if (!$info || !isset($types[$info[2]])) throw new InvalidArgumentException('Please choose a JPG, PNG, GIF or WebP image.');
        if (function_exists('finfo_open')) {
            $mime = finfo_file(finfo_open(FILEINFO_MIME_TYPE), $f['tmp_name']);
            if (strpos((string)$mime, 'image/') !== 0) throw new InvalidArgumentException('That file is not an image.');
        }
        $root = App::$siteRoot . '/' . trim(App::$settings['uploads_dir'], '/');
        App::ensureDir($root);
        if (!is_file("$root/.htaccess")) {
            // Belt and braces: nothing in the uploads folder may ever run as code.
            file_put_contents("$root/.htaccess", "Options -Indexes -ExecCGI\n<FilesMatch \"\\.(php[0-9]?|phtml|phar|cgi|pl|py|sh)$\">\n  Require all denied\n</FilesMatch>\n");
        }
        $dir = $root . '/' . date('Y/m');
        App::ensureDir($dir);
        @chmod($dir, 0755);
        $base = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', pathinfo((string)$f['name'], PATHINFO_FILENAME)));
        $base = trim(substr($base, 0, 50), '-') ?: 'image';
        $name = $base . '-' . bin2hex(random_bytes(3)) . '.' . $types[$info[2]];
        if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) throw new RuntimeException('Could not store the image.');
        @chmod("$dir/$name", 0644);
        App::log('Uploaded ' . App::relPath("$dir/$name"));
        return ['ok' => true, 'url' => App::siteBase() . '/' . App::relPath("$dir/$name"), 'width' => $info[0], 'height' => $info[1]];
    }

    private static function restore(array $in): array
    {
        $rel = (string)($in['page'] ?? '');
        $file = App::pageFile($rel);
        if (!$file) throw new InvalidArgumentException('That page cannot be edited.');
        $content = App::backupContent($rel, (string)($in['id'] ?? ''));
        if ($content === null) throw new InvalidArgumentException('That backup no longer exists.');
        return App::locked(function () use ($rel, $file, $content, $in) {
            App::backup($rel, (string)file_get_contents($file), 'Before restore');
            App::atomicWrite($file, $content);
            App::reconcileEdits($rel, $content);
            App::log('Restored ' . $rel . ' from ' . $in['id']);
            $gh = App::github()->push([$rel => $file], 'Site editor: restore ' . $rel, App::$siteRoot, App::editsJson());
            return ['ok' => true, 'message' => 'Restored.', 'sync' => $gh];
        });
    }

    private static function retrySync(): array
    {
        return App::locked(function () {
            $gh = App::github()->push([], 'Site editor: sync pending changes', App::$siteRoot, App::editsJson());
            return ['ok' => $gh['ok'], 'sync' => $gh, 'message' => $gh['message']];
        });
    }

    private static function saveColours(array $in): array
    {
        require_once __DIR__ . '/ThemeCss.php';
        $rel = (string)($in['file'] ?? '');
        $file = ThemeCss::file($rel);
        if (!$file) throw new InvalidArgumentException('That style file cannot be edited.');
        $rel = App::relPath($file);
        $vars = is_array($in['vars'] ?? null) ? $in['vars'] : [];
        return App::locked(function () use ($rel, $file, $vars, $in) {
            $css = (string)file_get_contents($file);
            if (!hash_equals(sha1($css), (string)($in['hash'] ?? ''))) {
                http_response_code(409);
                throw new RuntimeException('The colours were changed somewhere else since you opened this page. Reload and try again.');
            }
            $found = ThemeCss::parse($css);
            $ranges = [];
            foreach ($vars as $name => $tokens) {
                if (!isset($found[$name]) || !is_array($tokens) || count($tokens) !== count($found[$name]['tokens'])) {
                    throw new InvalidArgumentException('A colour could not be found. Reload the page and try again.');
                }
                foreach ($tokens as $t) {
                    if (!is_string($t) || !ThemeCss::validColour($t)) throw new InvalidArgumentException('That is not a colour the editor can save.');
                }
                $new = ThemeCss::rebuild($found[$name]['value'], array_map('trim', $tokens));
                if ($new !== $found[$name]['value']) $ranges[] = [$found[$name]['start'], $found[$name]['end'], $new];
            }
            if (!$ranges) return ['ok' => true, 'hash' => sha1($css), 'message' => 'Nothing to save.'];
            $newCss = HtmlUnits::splice($css, $ranges);
            App::backup($rel, $css, 'Before colour change');
            App::atomicWrite($file, $newCss);
            $sync = [$rel => $file];
            // Pages link the style file as site.css?v=<hash>: update it so browsers fetch the new colours straight away.
            $v = substr(sha1($newCss), 0, 8);
            foreach (array_keys(App::pages()) as $page) {
                $pf = App::pageFile($page);
                $html = (string)file_get_contents($pf);
                $dir = trim(dirname('/' . $page), '/');
                $newHtml = preg_replace_callback('/(href\s*=\s*["\'])([^"\'?#]+\.css)\?v=[A-Za-z0-9._-]*(["\'])/i', function ($m) use ($rel, $dir, $v) {
                    return self::resolve($m[2], $dir) === $rel ? $m[1] . $m[2] . '?v=' . $v . $m[3] : $m[0];
                }, $html);
                if ($newHtml !== $html) { App::atomicWrite($pf, $newHtml); $sync[$page] = $pf; }
            }
            App::log('Changed colours in ' . $rel);
            $gh = App::github()->push($sync, 'Site editor: change colours', App::$siteRoot, App::editsJson());
            return ['ok' => true, 'hash' => sha1($newCss), 'message' => 'Colours saved.', 'sync' => $gh];
        });
    }

    /** Resolve a link from a page in $dir to a site-relative path. */
    private static function resolve(string $href, string $dir): string
    {
        $base = App::siteBase();
        if (preg_match('#^https?://#i', $href)) return '';
        if ($href[0] === '/') {
            if ($base !== '' && strpos($href, $base . '/') !== 0) return '';
            $path = substr($href, strlen($base) + 1);
        } else {
            $path = ($dir === '' ? '' : $dir . '/') . $href;
        }
        $out = [];
        foreach (explode('/', $path) as $seg) {
            if ($seg === '' || $seg === '.') continue;
            if ($seg === '..') array_pop($out); else $out[] = $seg;
        }
        return implode('/', $out);
    }
}
