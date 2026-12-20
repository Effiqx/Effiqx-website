<?php
/**
 * Effiqx Site Editor: edit the text, links and images of a static website in the browser.
 * Drop this folder into a site's web root as /editor/. No database needed.
 */
declare(strict_types=1);
require __DIR__ . '/lib/App.php';
require __DIR__ . '/lib/Views.php';

if (PHP_VERSION_ID < 70400) { http_response_code(500); exit('Effiqx Site Editor needs PHP 7.4 or newer.'); }
$missing = array_filter(['dom', 'mbstring', 'json'], function ($x) { return !extension_loaded($x); });
if ($missing) { http_response_code(500); exit('Effiqx Site Editor needs these PHP extensions turned on: ' . implode(', ', $missing) . '. Ask your web host, or turn them on in cPanel > Select PHP Version.'); }

try {
    App::boot();
} catch (Throwable $e) {
    http_response_code(500);
    exit('Effiqx Site Editor could not start: ' . htmlspecialchars($e->getMessage()));
}

$action = $_GET['a'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

// ---------- JSON API (used by the page editor) ----------
if (isset($_GET['api'])) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        if (!App::user()) { http_response_code(401); throw new RuntimeException('Please sign in again.'); }
        if ($method !== 'POST') { http_response_code(405); throw new RuntimeException('Use POST.'); }
        $isJson = stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false;
        $in = $isJson ? (json_decode((string)file_get_contents('php://input'), true) ?: []) : $_POST;
        App::checkCsrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($in['csrf'] ?? null));
        require __DIR__ . '/lib/Api.php';
        echo json_encode(Api::handle((string)$_GET['api'], $in), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    } catch (Throwable $e) {
        if (http_response_code() < 400) http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
        echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// ---------- First run: create the admin account ----------
if (App::needsSetup()) {
    $err = '';
    $code = App::setupCode();
    if ($method === 'POST') {
        try {
            App::checkCsrf($_POST['csrf'] ?? null);
            if (App::loginBlocked()) throw new InvalidArgumentException('Too many attempts. Wait 15 minutes and try again.');
            if (!hash_equals($code, strtoupper(trim((string)($_POST['code'] ?? ''))))) {
                App::login('-', '-'); // counts as a failed attempt
                throw new InvalidArgumentException('That setup code is not right. Check SETUP-CODE.txt in the editor data folder.');
            }
            if (($_POST['password'] ?? '') !== ($_POST['password2'] ?? '')) throw new InvalidArgumentException('The two passwords do not match.');
            App::saveUser((string)$_POST['user'], (string)$_POST['password'], 'admin');
            $s = App::readJson('settings.json', []);
            $s['site_name'] = Sanitizer::text((string)($_POST['site_name'] ?? 'Website'), 80) ?: 'Website';
            App::writeJson('settings.json', $s);
            App::finishSetup();
            App::login((string)$_POST['user'], (string)$_POST['password']);
            App::log('Setup finished');
            header('Location: ./');
            exit;
        } catch (Throwable $e) { $err = $e->getMessage(); }
    }
    Views::setup($err);
    exit;
}

// ---------- Sign in / out ----------
if ($action === 'logout' && $method === 'POST') {
    App::checkCsrf($_POST['csrf'] ?? null);
    App::log('Signed out');
    App::logout();
    header('Location: ./');
    exit;
}

if (!App::user()) {
    $err = '';
    if ($method === 'POST' && $action === 'login') {
        try {
            App::checkCsrf($_POST['csrf'] ?? null);
            if (App::loginBlocked()) throw new InvalidArgumentException('Too many failed attempts. Wait 15 minutes and try again.');
            if (App::login((string)($_POST['user'] ?? ''), (string)($_POST['password'] ?? ''))) {
                $next = (string)($_POST['next'] ?? '');
                header('Location: ' . (preg_match('/^\?a=[a-z]+(&page=[^&]*)?$/', $next) ? $next : './'));
                exit;
            }
            $err = 'That user name or password is not right.';
        } catch (Throwable $e) { $err = $e->getMessage(); }
    }
    Views::login($err);
    exit;
}

// ---------- Signed in ----------
$page = (string)($_GET['page'] ?? '');
$flash = '';
$err = '';

switch ($action) {
    case 'preview':
        $file = App::pageFile($page);
        if (!$file) { http_response_code(404); exit('Page not found.'); }
        header("Content-Security-Policy: frame-ancestors 'self'");
        Views::preview($page, (string)file_get_contents($file), isset($_GET['plain']));
        break;

    case 'edit':
        $file = App::pageFile($page);
        if (!$file) { http_response_code(404); Views::message('Page not found', 'That page does not exist or cannot be edited.'); break; }
        Views::editor($page, (string)file_get_contents($file));
        break;

    case 'history':
        $file = App::pageFile($page);
        if (!$file) { http_response_code(404); Views::message('Page not found', 'That page does not exist or cannot be edited.'); break; }
        if (isset($_GET['view'])) {
            $c = App::backupContent($page, (string)$_GET['view']);
            if ($c === null) { http_response_code(404); exit('Backup not found.'); }
            header('Content-Type: text/plain; charset=utf-8');
            echo $c;
            break;
        }
        Views::history($page);
        break;

    case 'colours':
        if (!App::isAdmin()) { http_response_code(403); Views::message('Admins only', 'Only an admin can change the website colours.'); break; }
        Views::colours((string)($_GET['file'] ?? ''));
        break;

    case 'users':
        if (!App::isAdmin()) { http_response_code(403); Views::message('Admins only', 'Only an admin can manage users.'); break; }
        if ($method === 'POST') {
            try {
                App::checkCsrf($_POST['csrf'] ?? null);
                if (($_POST['do'] ?? '') === 'delete') {
                    if ($_POST['user'] === App::user()['name']) throw new InvalidArgumentException('You cannot delete your own account.');
                    App::deleteUser((string)$_POST['user']);
                    App::log('Deleted user ' . $_POST['user']);
                    $flash = 'User deleted.';
                } else {
                    $pw = (string)($_POST['password'] ?? '');
                    App::saveUser((string)$_POST['user'], $pw === '' ? null : $pw, (string)($_POST['role'] ?? 'editor'));
                    App::log('Saved user ' . $_POST['user']);
                    $flash = 'User saved.';
                }
            } catch (Throwable $e) { $err = $e->getMessage(); }
        }
        Views::users($flash, $err);
        break;

    case 'account':
        if ($method === 'POST') {
            try {
                App::checkCsrf($_POST['csrf'] ?? null);
                $me = App::user();
                if (!password_verify((string)($_POST['current'] ?? ''), $me['hash'])) throw new InvalidArgumentException('Your current password is not right.');
                if (($_POST['password'] ?? '') !== ($_POST['password2'] ?? '')) throw new InvalidArgumentException('The two new passwords do not match.');
                App::saveUser($me['name'], (string)$_POST['password'], $me['role']);
                App::log('Changed password');
                $flash = 'Password changed.';
            } catch (Throwable $e) { $err = $e->getMessage(); }
        }
        Views::account($flash, $err);
        break;

    case 'settings':
        if (!App::isAdmin()) { http_response_code(403); Views::message('Admins only', 'Only an admin can change settings.'); break; }
        if ($method === 'POST') {
            try {
                App::checkCsrf($_POST['csrf'] ?? null);
                $s = App::readJson('settings.json', []);
                $s['site_name'] = Sanitizer::text((string)($_POST['site_name'] ?? ''), 80) ?: 'Website';
                $s['tool_name'] = Sanitizer::text((string)($_POST['tool_name'] ?? ''), 80) ?: 'Effiqx Site Editor';
                $url = Sanitizer::url((string)($_POST['site_url'] ?? ''));
                $s['site_url'] = preg_match('#^https?://#', $url) ? rtrim($url, '/') : '';
                $s['exclude'] = array_values(array_filter(array_map('trim', preg_split('/\R/', (string)($_POST['exclude'] ?? '')))));
                if (isset($_POST['licence_key'])) {
                    $key = preg_replace('/\s+/', '', (string)$_POST['licence_key']);
                    if ($key !== '' && !Licence::decode($key)) throw new InvalidArgumentException('That licence key is not valid. Check it was copied in full.');
                    $s['licence_key'] = $key;
                }
                $gh = App::$settings['github'];
                $gh['enabled'] = !empty($_POST['gh_enabled']);
                foreach (['owner', 'repo', 'branch', 'site_path', 'edits_path'] as $k) {
                    $gh[$k] = preg_replace('#[^A-Za-z0-9._/-]#', '', (string)($_POST['gh_' . $k] ?? ''));
                }
                $gh['branch'] = $gh['branch'] ?: 'main';
                if (trim((string)($_POST['gh_token'] ?? '')) !== '') $gh['token'] = trim((string)$_POST['gh_token']);
                if (!empty($_POST['gh_forget'])) $gh['token'] = '';
                $s['github'] = $gh;
                App::writeJson('settings.json', $s);
                App::$settings = $s + App::$settings;
                App::log('Changed settings');
                $flash = 'Settings saved.';
                if ($gh['enabled']) {
                    try { $flash .= ' ' . App::github()->test(); }
                    catch (Throwable $e) { $err = 'Settings saved, but the GitHub check failed: ' . $e->getMessage(); $flash = ''; }
                }
            } catch (Throwable $e) { $err = $e->getMessage(); }
        }
        Views::settings($flash, $err);
        break;

    default:
        Views::dashboard();
}
