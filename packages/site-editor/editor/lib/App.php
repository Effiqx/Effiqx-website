<?php
/**
 * Shared plumbing: paths, settings, sign-in, CSRF, storage, backups and the edits log.
 * Everything private (settings, accounts, backups, tokens) lives in the data folder,
 * which sits outside the website folder so it is never served or overwritten by a deploy.
 */
require_once __DIR__ . '/HtmlUnits.php';
require_once __DIR__ . '/Sanitizer.php';
require_once __DIR__ . '/GitHubSync.php';
require_once __DIR__ . '/Licence.php';

final class App
{
    const VERSION = '0.3.0';
    const SESSION_IDLE = 7200;      // sign out after 2 hours idle
    const LOGIN_LIMIT = 5;          // failed sign-ins allowed ...
    const LOGIN_WINDOW = 900;       // ... per 15 minutes per address
    const BACKUPS_KEPT = 30;
    const UPLOAD_MAX = 8 * 1024 * 1024;

    public static $editorDir;  // .../site/editor
    public static $siteRoot;   // .../site
    public static $dataDir;    // .../site-editor-data
    public static $settings = [];

    public static function boot(): void
    {
        self::$editorDir = realpath(dirname(__DIR__));
        self::$siteRoot = realpath(dirname(self::$editorDir));
        self::$dataDir = self::resolveDataDir();
        self::$settings = self::readJson('settings.json', []) + self::defaults();
        self::headers();
        self::startSession();
    }

    private static function defaults(): array
    {
        return [
            'site_name' => 'Website',
            'tool_name' => 'Effiqx Site Editor',
            'site_url' => '',
            'exclude' => [],
            'uploads_dir' => 'assets/uploads',
            'github' => ['enabled' => false, 'owner' => '', 'repo' => '', 'branch' => 'main',
                         'site_path' => 'public', 'edits_path' => 'content/editor-edits.json', 'token' => ''],
        ];
    }

    private static function resolveDataDir(): string
    {
        // A site can name its own data folder in editor/data-path.php: <?php return '/home/me/editor-data';
        $custom = self::$editorDir . '/data-path.php';
        if (is_file($custom)) {
            $d = include $custom;
            if (is_string($d) && $d !== '') { self::ensureDir($d); return realpath($d); }
        }
        $outside = dirname(self::$siteRoot) . '/' . basename(self::$siteRoot) . '-editor-data';
        if (@is_dir($outside) || @mkdir($outside, 0700, true)) return realpath($outside);
        // Last resort: inside the editor folder, locked down by .htaccess.
        $inside = self::$editorDir . '/data';
        self::ensureDir($inside);
        @file_put_contents($inside . '/.htaccess', "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Deny from all\n</IfModule>\n");
        return realpath($inside);
    }

    public static function ensureDir(string $d): void
    {
        if (!is_dir($d) && !@mkdir($d, 0700, true)) throw new RuntimeException('Cannot create folder ' . $d);
    }

    private static function headers(): void
    {
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store');
    }

    private static function startSession(): void
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        session_name('eix_editor');
        session_set_cookie_params(['lifetime' => 0, 'path' => self::basePath() . '/', 'secure' => $https,
                                   'httponly' => true, 'samesite' => 'Strict']);
        $sess = self::$dataDir . '/sessions';
        if (is_dir($sess) || @mkdir($sess, 0700)) session_save_path($sess);
        session_start();
        if (isset($_SESSION['user'])) {
            if (time() - ($_SESSION['seen'] ?? 0) > self::SESSION_IDLE) { self::logout(); return; }
            $_SESSION['seen'] = time();
        }
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    /** URL path of the editor folder, eg. /editor */
    public static function basePath(): string
    {
        return rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/editor/index.php')), '/');
    }

    /** URL path of the site root, eg. '' or /client-site */
    public static function siteBase(): string
    {
        return rtrim(dirname(self::basePath()), '/\\');
    }

    // ---- JSON storage with locking ----

    public static function readJson(string $name, $default)
    {
        $f = self::$dataDir . '/' . $name;
        if (!is_file($f)) return $default;
        $d = json_decode((string)file_get_contents($f), true);
        return is_array($d) ? $d : $default;
    }

    public static function writeJson(string $name, $data): void
    {
        self::atomicWrite(self::$dataDir . '/' . $name, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    public static function atomicWrite(string $file, string $content): void
    {
        self::ensureDir(dirname($file));
        $tmp = $file . '.tmp' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $content) === false) throw new RuntimeException('Could not write ' . basename($file));
        $perm = is_file($file) ? (fileperms($file) & 0777) : 0644;
        if (!rename($tmp, $file)) { @unlink($tmp); throw new RuntimeException('Could not save ' . basename($file)); }
        @chmod($file, $perm);
    }

    /** Run $fn while holding the site-wide write lock, so two people saving at once can't clash. */
    public static function locked(callable $fn)
    {
        $h = fopen(self::$dataDir . '/write.lock', 'c');
        flock($h, LOCK_EX);
        try { return $fn(); } finally { flock($h, LOCK_UN); fclose($h); }
    }

    // ---- Accounts and sign-in ----

    public static function users(): array { return self::readJson('users.json', []); }

    public static function needsSetup(): bool { return !self::users(); }

    public static function user(): ?array
    {
        if (empty($_SESSION['user'])) return null;
        $u = self::users()[$_SESSION['user']] ?? null;
        return $u ? ['name' => $_SESSION['user']] + $u : null;
    }

    public static function isAdmin(): bool { return (self::user()['role'] ?? '') === 'admin'; }

    public static function clientIp(): string { return $_SERVER['REMOTE_ADDR'] ?? 'unknown'; }

    public static function loginBlocked(): bool
    {
        $a = self::readJson('login-attempts.json', []);
        $ip = hash('sha256', self::clientIp());
        $recent = array_filter($a[$ip] ?? [], function ($t) { return $t > time() - self::LOGIN_WINDOW; });
        return count($recent) >= self::LOGIN_LIMIT;
    }

    public static function login(string $name, string $pass): bool
    {
        $name = strtolower(trim($name));
        $users = self::users();
        $ok = isset($users[$name]) && password_verify($pass, $users[$name]['hash']);
        if (!isset($users[$name])) password_hash($pass, PASSWORD_DEFAULT); // same delay whether or not the name exists
        $a = self::readJson('login-attempts.json', []);
        $ip = hash('sha256', self::clientIp());
        if (!$ok) {
            $a[$ip] = array_values(array_filter($a[$ip] ?? [], function ($t) { return $t > time() - self::LOGIN_WINDOW; }));
            $a[$ip][] = time();
            self::writeJson('login-attempts.json', $a);
            self::log('Failed sign-in for "' . $name . '"');
            return false;
        }
        unset($a[$ip]);
        self::writeJson('login-attempts.json', $a);
        if (password_needs_rehash($users[$name]['hash'], PASSWORD_DEFAULT)) {
            $users[$name]['hash'] = password_hash($pass, PASSWORD_DEFAULT);
            self::writeJson('users.json', $users);
        }
        session_regenerate_id(true);
        $_SESSION['user'] = $name;
        $_SESSION['seen'] = time();
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        self::log('Signed in', $name);
        return true;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }

    public static function saveUser(string $name, ?string $pass, string $role): void
    {
        $name = strtolower(trim($name));
        if (!preg_match('/^[a-z0-9._@-]{3,60}$/', $name)) throw new InvalidArgumentException('User names can use letters, numbers, dots, dashes and @ (3 to 60 characters).');
        if (!in_array($role, ['admin', 'editor'], true)) throw new InvalidArgumentException('Unknown role.');
        $users = self::users();
        if ($pass !== null) {
            if (strlen($pass) < 10) throw new InvalidArgumentException('Passwords need at least 10 characters.');
            $users[$name]['hash'] = password_hash($pass, PASSWORD_DEFAULT);
        } elseif (!isset($users[$name])) {
            throw new InvalidArgumentException('A new user needs a password.');
        }
        $users[$name]['role'] = $role;
        $users[$name]['created'] = $users[$name]['created'] ?? date('c');
        if (!array_filter($users, function ($u) { return $u['role'] === 'admin'; })) throw new InvalidArgumentException('There must be at least one admin.');
        self::writeJson('users.json', $users);
    }

    public static function deleteUser(string $name): void
    {
        $users = self::users();
        unset($users[$name]);
        $admins = array_filter($users, function ($u) { return $u['role'] === 'admin'; });
        if (!$admins) throw new InvalidArgumentException('There must be at least one admin.');
        self::writeJson('users.json', $users);
    }

    /** One-time code shown only in the data folder, so nobody else can claim a fresh install. */
    public static function setupCode(): string
    {
        $f = self::$dataDir . '/SETUP-CODE.txt';
        if (!is_file($f)) {
            $code = strtoupper(substr(bin2hex(random_bytes(6)), 0, 10));
            file_put_contents($f, "Effiqx Site Editor setup code: $code\n\nType this code on the setup page to create the first admin account.\nThis file is deleted once setup is finished.\n");
            @chmod($f, 0600);
        }
        return preg_match('/code: ([A-F0-9]+)/', file_get_contents($f), $m) ? $m[1] : '';
    }

    public static function finishSetup(): void { @unlink(self::$dataDir . '/SETUP-CODE.txt'); }

    // ---- Request helpers ----

    public static function csrf(): string { return $_SESSION['csrf']; }

    public static function checkCsrf(?string $t): void
    {
        if (!is_string($t) || !hash_equals($_SESSION['csrf'] ?? '', $t)) {
            http_response_code(400);
            throw new RuntimeException('Your session has expired. Please reload the page and try again.');
        }
    }

    public static function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_HTML5, 'UTF-8'); }

    public static function log(string $msg, ?string $user = null): void
    {
        $user = $user ?? ($_SESSION['user'] ?? '-');
        $line = date('c') . "\t" . $user . "\t" . str_replace(["\n", "\t"], ' ', $msg) . "\n";
        @file_put_contents(self::$dataDir . '/activity.log', $line, FILE_APPEND | LOCK_EX);
    }

    // ---- Pages ----

    /** Turn a page path from the browser into a safe absolute file path inside the site, or null. */
    public static function pageFile(string $rel): ?string
    {
        $rel = ltrim(str_replace('\\', '/', $rel), '/');
        if ($rel === '' || !preg_match('/\.html?$/i', $rel) || preg_match('#(^|/)\.#', $rel)) return null;
        $abs = realpath(self::$siteRoot . '/' . $rel);
        if (!$abs || strpos($abs, self::$siteRoot . DIRECTORY_SEPARATOR) !== 0) return null;
        if (strpos($abs, self::$editorDir . DIRECTORY_SEPARATOR) === 0) return null;
        if (in_array($rel, self::$settings['exclude'], true)) return null;
        return is_file($abs) ? $abs : null;
    }

    public static function relPath(string $abs): string
    {
        return ltrim(str_replace('\\', '/', substr($abs, strlen(self::$siteRoot))), '/');
    }

    public static function pages(): array
    {
        $out = [];
        $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator(self::$siteRoot, FilesystemIterator::SKIP_DOTS),
            function ($f) {
                if ($f->getFilename()[0] === '.') return false;
                if ($f->isDir()) return $f->getRealPath() !== self::$editorDir && !in_array($f->getFilename(), ['cgi-bin', 'node_modules'], true);
                return (bool)preg_match('/\.html?$/i', $f->getFilename());
            }));
        foreach ($it as $f) {
            $rel = self::relPath($f->getRealPath());
            if (in_array($rel, self::$settings['exclude'], true)) continue;
            $meta = HtmlUnits::getMeta((string)file_get_contents($f->getRealPath()));
            $out[$rel] = ['title' => $meta['title'] ?: $rel, 'url' => self::pageUrl($rel), 'modified' => $f->getMTime()];
        }
        uksort($out, function ($a, $b) {
            $da = substr_count($a, '/'); $db = substr_count($b, '/');
            return $da === $db ? strcmp($a, $b) : $da <=> $db;
        });
        return $out;
    }

    public static function pageUrl(string $rel): string
    {
        $u = self::siteBase() . '/' . preg_replace('#(^|/)index\.html?$#i', '$1', $rel);
        return $u === '' ? '/' : $u;
    }

    // ---- Backups ----

    private static function backupDir(string $rel): string
    {
        return self::$dataDir . '/backups/' . str_replace('/', '__', $rel);
    }

    public static function backup(string $rel, string $content, string $note): void
    {
        $d = self::backupDir($rel);
        self::ensureDir($d);
        $name = date('Ymd-His') . '-' . bin2hex(random_bytes(2));
        file_put_contents("$d/$name.html", $content);
        file_put_contents("$d/$name.json", json_encode(['user' => $_SESSION['user'] ?? '-', 'note' => $note, 'time' => time()]));
        $all = glob("$d/*.html");
        sort($all);
        foreach (array_slice($all, 0, max(0, count($all) - self::BACKUPS_KEPT)) as $old) {
            @unlink($old);
            @unlink(substr($old, 0, -5) . '.json');
        }
    }

    public static function backups(string $rel): array
    {
        $out = [];
        foreach (glob(self::backupDir($rel) . '/*.html') ?: [] as $f) {
            $id = basename($f, '.html');
            $info = json_decode((string)@file_get_contents(substr($f, 0, -5) . '.json'), true) ?: [];
            $out[$id] = $info + ['time' => filemtime($f), 'user' => '-', 'note' => ''];
        }
        krsort($out);
        return $out;
    }

    public static function backupContent(string $rel, string $id): ?string
    {
        if (!preg_match('/^[0-9]{8}-[0-9]{6}-[0-9a-f]{4}$/', $id)) return null;
        $f = self::backupDir($rel) . "/$id.html";
        return is_file($f) ? file_get_contents($f) : null;
    }

    // ---- Edits log (lets a site generator re-apply edits after a rebuild) ----

    public static function recordEdits(string $rel, array $before, array $after): void
    {
        $log = self::readJson('edits.json', ['version' => 1, 'pages' => []]);
        foreach ($after as $key => $value) {
            if (isset($value['block'])) {
                // Structure changes are matched by their exact HTML, not by position.
                $log['pages'][$rel]['block:' . substr(sha1($before[$key]['block'] . microtime()), 0, 10)] = [
                    'original' => $before[$key], 'value' => $value, 'updated' => date('c'), 'by' => $_SESSION['user'] ?? '-'];
                continue;
            }
            $entry = $log['pages'][$rel][$key] ?? ['original' => $before[$key] ?? []];
            $entry['value'] = $value;
            $entry['updated'] = date('c');
            $entry['by'] = $_SESSION['user'] ?? '-';
            $log['pages'][$rel][$key] = $entry;
        }
        self::writeJson('edits.json', $log);
    }

    /** After a restore, make the edits log match what the page now shows. */
    public static function reconcileEdits(string $rel, string $html): void
    {
        $log = self::readJson('edits.json', ['version' => 1, 'pages' => []]);
        if (empty($log['pages'][$rel])) return;
        $doc = new HtmlUnits($html);
        $units = $doc->units();
        $meta = HtmlUnits::getMeta($html);
        foreach ($log['pages'][$rel] as $key => $entry) {
            if (strpos($key, 'block:') === 0) {
                if (strpos($html, $entry['value']['block']) === false && ($entry['value']['block'] === '' || strpos($html, $entry['original']['block']) !== false)) unset($log['pages'][$rel][$key]);
                continue;
            }
            if (strpos($key, 'meta/') === 0) {
                $cur = ['text' => $meta[substr($key, 5)] ?? ''];
            } elseif (isset($units[$key])) {
                $cur = array_intersect_key($doc->value($units[$key]), $entry['value']);
            } else {
                continue;
            }
            if ($cur == $entry['original']) unset($log['pages'][$rel][$key]);
            else $log['pages'][$rel][$key]['value'] = $cur;
        }
        if (!$log['pages'][$rel]) unset($log['pages'][$rel]);
        self::writeJson('edits.json', $log);
    }

    public static function editsJson(): string
    {
        return json_encode(self::readJson('edits.json', ['version' => 1, 'pages' => []]), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }

    public static function github(): GitHubSync { return new GitHubSync(self::$settings['github'], self::$dataDir); }
}
