<?php
/** HTML screens. All output is escaped with App::e(). */
final class Views
{
    private static function asset(string $f): string
    {
        $p = App::$editorDir . '/assets/' . $f;
        return 'assets/' . $f . '?v=' . (is_file($p) ? substr(md5_file($p), 0, 8) : App::VERSION);
    }

    private static function head(string $title, string $bodyClass = ''): void
    {
        $tool = App::e(App::$settings['tool_name']);
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; style-src 'self'; script-src 'self'; frame-ancestors 'self'; form-action 'self'; base-uri 'none'");
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
           . '<meta name="robots" content="noindex, nofollow"><title>' . App::e($title) . ' · ' . $tool . '</title>'
           . '<link rel="stylesheet" href="' . self::asset('admin.css') . '"></head><body class="' . App::e($bodyClass) . '">';
    }

    private static function nav(): void
    {
        $u = App::user();
        echo '<header class="top"><a class="brand" href="./">' . App::e(App::$settings['tool_name']) . '<small>' . App::e(App::$settings['site_name']) . '</small></a><nav>'
           . '<a href="./">Pages</a>';
        if (App::isAdmin()) echo '<a href="?a=colours">Colours</a><a href="?a=users">Users</a><a href="?a=settings">Settings</a>';
        echo '<a href="?a=account">' . App::e($u['name']) . '</a>'
           . '<form method="post" action="?a=logout"><input type="hidden" name="csrf" value="' . App::csrf() . '"><button class="link">Sign out</button></form>'
           . '</nav></header>';
    }

    private static function foot(): void { echo '</body></html>'; }

    private static function notice(string $flash, string $err): void
    {
        if ($flash !== '') echo '<p class="flash ok" role="status">' . App::e($flash) . '</p>';
        if ($err !== '') echo '<p class="flash err" role="alert">' . App::e($err) . '</p>';
    }

    private static function csrfField(): string { return '<input type="hidden" name="csrf" value="' . App::csrf() . '">'; }

    public static function message(string $title, string $text): void
    {
        self::head($title);
        self::nav();
        echo '<main class="wrap"><h1>' . App::e($title) . '</h1><p>' . App::e($text) . '</p><p><a class="btn" href="./">Back to pages</a></p></main>';
        self::foot();
    }

    public static function setup(string $err): void
    {
        self::head('Set up', 'auth');
        echo '<main class="card narrow"><h1>Set up ' . App::e(App::$settings['tool_name']) . '</h1>'
           . '<p>Create the first admin account. To prove you own this website, enter the setup code from the file <code>SETUP-CODE.txt</code> in this folder on the server:</p>'
           . '<p class="path"><code>' . App::e(App::$dataDir) . '</code></p>'
           . '<p class="muted">Open it in cPanel &gt; File Manager.</p>';
        self::notice('', $err);
        echo '<form method="post">' . self::csrfField()
           . '<label>Setup code<input name="code" required autocomplete="off" autocapitalize="characters"></label>'
           . '<label>Website name<input name="site_name" value="' . App::e($_POST['site_name'] ?? '') . '" placeholder="eg. Effiqx" required></label>'
           . '<label>Your user name<input name="user" value="' . App::e($_POST['user'] ?? '') . '" required autocomplete="username"></label>'
           . '<label>Password (at least 10 characters)<input type="password" name="password" required minlength="10" autocomplete="new-password"></label>'
           . '<label>Password again<input type="password" name="password2" required minlength="10" autocomplete="new-password"></label>'
           . '<button class="btn primary">Create account</button></form></main>';
        self::foot();
    }

    public static function login(string $err): void
    {
        self::head('Sign in', 'auth');
        $next = isset($_GET['a']) ? '?' . http_build_query(array_intersect_key($_GET, ['a' => 1, 'page' => 1])) : '';
        echo '<main class="card narrow"><h1>' . App::e(App::$settings['tool_name']) . '</h1><p class="muted">' . App::e(App::$settings['site_name']) . '</p>';
        self::notice('', $err);
        echo '<form method="post" action="?a=login">' . self::csrfField() . '<input type="hidden" name="next" value="' . App::e($next) . '">'
           . '<label>User name<input name="user" required autocomplete="username" autofocus></label>'
           . '<label>Password<input type="password" name="password" required autocomplete="current-password"></label>'
           . '<button class="btn primary">Sign in</button></form></main>';
        self::foot();
    }

    private static function licenceBanner(): void
    {
        $l = Licence::status();
        if ($l['state'] === 'valid' && empty($l['soon'])) return;
        $cls = $l['canSave'] ? 'warn' : 'err';
        echo '<div class="flash ' . $cls . '" role="alert">' . App::e($l['message'])
           . (App::isAdmin() && !$l['canSave'] ? ' <a href="?a=settings#licence">Add a licence key</a>' : '') . '</div>';
    }

    private static function syncBanner(): void
    {
        self::licenceBanner();
        $gh = App::github();
        $p = $gh->pending();
        if ($gh->enabled() && $p) {
            echo '<div class="flash err" role="alert">' . count($p) . ' saved change(s) have not been copied to GitHub yet. Until they are, the next deploy would undo them. '
               . '<button class="btn small" data-sync-retry>Retry now</button></div>';
        } elseif (!$gh->enabled()) {
            echo '<div class="flash warn">Changes are saved straight to the website. GitHub sync is off'
               . (App::isAdmin() ? ' (<a href="?a=settings">turn it on</a>)' : '')
               . ', so if this site is deployed from GitHub, the next deploy will undo changes made here.</div>';
        }
    }

    public static function dashboard(): void
    {
        self::head('Pages');
        self::nav();
        echo '<main class="wrap">';
        self::syncBanner();
        echo '<h1>Pages</h1><p class="muted">Choose a page to edit its words, links and pictures.</p><table class="list"><thead><tr><th>Page</th><th>Address</th><th>Last changed</th><th></th></tr></thead><tbody>';
        foreach (App::pages() as $rel => $p) {
            $q = '&page=' . rawurlencode($rel);
            echo '<tr><td><a href="?a=edit' . App::e($q) . '"><strong>' . App::e($p['title']) . '</strong></a></td>'
               . '<td><a href="' . App::e($p['url']) . '" target="_blank" rel="noopener">' . App::e($p['url']) . '</a></td>'
               . '<td>' . App::e(date('j M Y, g:ia', $p['modified'])) . '</td>'
               . '<td class="actions"><a class="btn small primary" href="?a=edit' . App::e($q) . '">Edit</a> <a class="btn small" href="?a=history' . App::e($q) . '">History</a></td></tr>';
        }
        echo '</tbody></table>';
        self::config([]);
        echo '<script src="' . self::asset('admin.js') . '"></script></main>';
        self::foot();
    }

    private static function config(array $extra): void
    {
        $cfg = $extra + ['csrf' => App::csrf(), 'api' => '?api='];
        echo '<script type="application/json" id="eix-config">' . json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) . '</script>';
    }

    public static function editor(string $rel, string $html): void
    {
        require_once __DIR__ . '/ThemeCss.php';
        $meta = HtmlUnits::getMeta($html);
        self::head('Edit ' . ($meta['title'] ?: $rel), 'editing');
        $pages = App::pages();
        $b = function ($cmd, $label, $title, $extra = '') { return '<button type="button" class="rb" data-cmd="' . $cmd . '" title="' . App::e($title) . '" aria-label="' . App::e($title) . '"' . $extra . '>' . $label . '</button>'; };
        echo '<header class="bar">'
           . '<a class="btn small" href="./" data-leave>← Pages</a>'
           . '<select id="page-switch" aria-label="Choose another page">';
        foreach ($pages as $r => $p) echo '<option value="' . App::e($r) . '"' . ($r === $rel ? ' selected' : '') . '>' . App::e($p['title']) . '</option>';
        echo '</select><span id="status" class="status" role="status" aria-live="polite">Click any words or picture on the page to change them.</span>'
           . '<a class="btn small" href="' . App::e(App::pageUrl($rel)) . '" target="_blank" rel="noopener">View live</a>'
           . '<a class="btn small" href="?a=history&amp;page=' . App::e(rawurlencode($rel)) . '" data-leave>History</a>'
           . '<button class="btn small" id="undo" disabled title="Undo (Ctrl+Z)" aria-label="Undo (Ctrl+Z)">↶ Undo</button>'
           . '<button class="btn small" id="redo" disabled title="Redo (Ctrl+Y)" aria-label="Redo (Ctrl+Y)">↷ Redo</button>'
           . '<button class="btn small" id="discard" disabled>Undo all</button>'
           . '<button class="btn small primary" id="save" disabled>Save changes</button></header>';
        self::licenceBanner();

        // Word-style toolbar
        echo '<div class="ribbon" id="ribbon" aria-label="Formatting" data-off="1">'
           . '<div class="rg"><select id="style" aria-label="Style" title="Paragraph style"><option value="">Style…</option>';
        foreach (ThemeCss::styles() as $label => $sel) echo '<option value="' . App::e($sel) . '">' . App::e($label) . '</option>';
        echo '</select><select id="font-family" aria-label="Font" title="Font"></select>'
           . '<select id="font-size" aria-label="Size" title="Text size"><option value="">Size…</option><option value="0.8em">Small</option><option value="1em">Normal</option><option value="1.25em">Large</option><option value="1.5em">Larger</option><option value="2em">Very large</option><option value="3em">Huge</option></select></div>'
           . '<div class="rg">' . $b('bold', '<b>B</b>', 'Bold (Ctrl+B)') . $b('italic', '<i>I</i>', 'Italic (Ctrl+I)') . $b('underline', '<u>U</u>', 'Underline (Ctrl+U)')
           . $b('strikeThrough', '<s>S</s>', 'Strikethrough') . $b('superscript', 'x²', 'Superscript') . $b('subscript', 'x₂', 'Subscript') . '</div>'
           . '<div class="rg"><div class="menu"><button type="button" class="rb" id="colour-btn" title="Text colour" aria-haspopup="true"><span class="a-colour">A</span> ▾</button>'
           . '<div class="dropdown" id="colour-menu" hidden><div class="swatches" id="swatches"></div><label class="btn small colour-pick">Other colour…<input type="color" id="custom-colour" value="#ffffff"></label>'
           . $b('uncolor', 'Remove colour', 'Remove colour', ' data-small="1"') . '</div></div></div>'
           . '<div class="rg">' . $b('align', '⯇≡', 'Align left', ' data-value="left"') . $b('align', '≡', 'Centre', ' data-value="center"') . $b('align', '≡⯈', 'Align right', ' data-value="right"') . $b('align', '☰', 'Justify', ' data-value="justify"') . '</div>'
           . '<div class="rg">' . $b('list', '• ≡', 'Bullets', ' data-value="ul"') . $b('list', '1. ≡', 'Numbering', ' data-value="ol"') . '</div>'
           . '<div class="rg">' . $b('link-open', '🔗 Link', 'Add or change a link') . '</div>'
           . '<div class="rg"><div class="menu"><button type="button" class="rb" id="insert-btn" aria-haspopup="true">Insert ▾</button><div class="dropdown" id="insert-menu" hidden>'
           . '<p class="muted small">Adds a new section below the one you clicked.</p>'
           . $b('insert', 'Paragraph', 'Insert a paragraph', ' data-value="p"') . $b('insert', 'Heading', 'Insert a heading', ' data-value="h2"') . $b('insert', 'Subheading', 'Insert a subheading', ' data-value="h3"')
           . $b('insert', 'Bulleted list', 'Insert a bulleted list', ' data-value="ul"') . $b('insert', 'Numbered list', 'Insert a numbered list', ' data-value="ol"') . $b('insert', 'Table', 'Insert a table', ' data-value="table"')
           . '</div></div>' . $b('remove', 'Remove section', 'Remove this section') . $b('clear', 'Clear formatting', 'Clear formatting') . '</div>'
           . '</div>'
           . '<div class="ribbon table-ribbon" id="table-ribbon" hidden><strong>Table</strong>'
           . '<div class="rg">' . $b('row-above', 'Row above', 'Insert a row above') . $b('row-below', 'Row below', 'Insert a row below') . $b('col-left', 'Column left', 'Insert a column to the left') . $b('col-right', 'Column right', 'Insert a column to the right') . '</div>'
           . '<div class="rg">' . $b('row-del', 'Delete row', 'Delete this row') . $b('col-del', 'Delete column', 'Delete this column') . $b('header', 'Header row', 'Turn the header row on or off') . '</div>'
           . '<div class="rg"><label class="inline">Borders <select id="border-style"><option value="">Choose…</option><option value="none">No borders (hidden)</option><option value="1 solid">Thin line</option><option value="2 solid">Medium line</option><option value="4 solid">Thick line</option><option value="2 dashed">Dashed</option><option value="2 dotted">Dotted</option><option value="4 double">Double</option></select></label>'
           . '<label class="inline">Border colour <input type="color" id="border-colour" value="#b4bae0"></label></div>'
           . '<div class="rg"><label class="inline">Cell colour <input type="color" id="cell-colour" value="#0b0d26"></label>' . $b('cell-bg', 'No cell colour', 'Remove the cell colour', ' data-value=""')
           . '<label class="inline">Row colour <input type="color" id="row-colour" value="#0b0d26"></label>' . $b('row-bg', 'No row colour', 'Remove the row colour', ' data-value=""') . '</div>'
           . '</div>';

        echo '<div class="editor"><iframe id="frame" title="Page preview" src="?a=preview&amp;page=' . App::e(rawurlencode($rel)) . '"></iframe>'
           . '<aside class="panel" id="panel">'
           . '<section id="p-help"><h2>How to edit</h2><ol><li>Click any heading, paragraph, list, table, button or link to change it. Use the toolbar like in Word.</li><li>Click a picture to replace or resize it.</li><li>To change a section\'s background colour, click an empty part of the section, or click its text and choose <b>Section background</b>.</li><li>Press <b>Save changes</b> when you are done. Nothing changes on the live site until you save.</li></ol>'
           . '<p class="muted">Parts with an orange outline appear on every page (the header and footer). Changing them changes every page.</p><p class="muted"><b>Undo</b> (Ctrl+Z) and <b>Redo</b> (Ctrl+Y) step back and forward through your changes. <b>Undo all</b> drops every change since your last save.</p></section>'
           . '<section id="p-text" hidden><h2 id="p-text-title">Text</h2><p class="shared-note" hidden>This appears on every page. Saving changes it everywhere.</p>'
           . '<p class="muted" id="p-text-tip">Press Enter to finish, Shift+Enter for a new line.</p>'
           . '<div class="tools"><button class="btn small" id="to-section" type="button">Section background…</button></div>'
           . '<div id="href-wrap" hidden><h3>Button or link</h3><label>Goes to<input id="href" placeholder="/contact/ or https://…"></label>'
           . '<label class="check"><input type="checkbox" id="href-blank"> Open in a new window</label></div></section>'
           . '<section id="link-box" class="link-box" hidden><h2 id="link-title">Link</h2>'
           . '<label>Goes to<input id="link-href" placeholder="/contact/, https://…, mailto:… or tel:…"></label>'
           . '<label class="check"><input type="checkbox" id="link-blank"> Open in a new window</label>'
           . '<div class="tools"><button class="btn small primary" id="link-apply">Apply link</button><button class="btn small" id="link-remove">Remove link</button><button class="btn small" id="link-close">Close</button></div></section>'
           . '<section id="p-image" hidden><h2>Picture</h2><p class="shared-note" hidden>This appears on every page. Saving changes it everywhere.</p><img id="img-preview" alt="">'
           . '<label class="btn primary file">Upload a new picture<input type="file" id="upload" accept="image/jpeg,image/png,image/gif,image/webp"></label>'
           . '<label>Or picture address<input id="img-src"></label>'
           . '<label>Size: <span id="img-size-label">automatic</span><input type="range" id="img-size" min="5" max="100" step="5" value="100"></label>'
           . '<div class="tools"><button class="btn small" id="img-size-auto">Automatic size</button></div>'
           . '<p class="muted">The size is a share of the space available, so the picture still shrinks to fit on phones and tablets.</p>'
           . '<label>Description for screen readers and search engines<textarea id="img-alt" rows="3"></textarea></label></section>'
           . '<section id="p-section" hidden><h2>Section background</h2><p class="shared-note" hidden>This appears on every page. Saving changes it everywhere.</p>'
           . '<p class="muted">Pick a colour for the background of this section.</p><div class="swatches" id="bg-swatches"></div>'
           . '<div class="tools"><label class="btn small colour-pick">Other colour…<input type="color" id="bg-custom" value="#0b1030"></label>'
           . '<button class="btn small" id="bg-default" type="button">Back to the design\'s colour</button></div>'
           . '<p class="muted">Website colours follow any later change on the Colours page. If the section has a background picture, the picture stays on top.</p></section>'
           . '<section id="p-meta"><h2>Page settings</h2><label>Title in the browser tab and search results<input id="meta-title" maxlength="200" value="' . App::e($meta['title']) . '"></label>'
           . '<label>Search engine description<textarea id="meta-description" rows="4" maxlength="400">' . App::e($meta['description']) . '</textarea></label></section>'
           . '</aside></div><div id="toast" class="toast" role="alert" hidden></div>';
        self::config(['page' => $rel, 'hash' => sha1($html), 'meta' => $meta, 'swatches' => self::swatches(), 'fonts' => self::fonts()]);
        echo '<script src="' . self::asset('admin.js') . '"></script>';
        self::foot();
    }

    /** The page itself, marked up for the overlay. Served inside the editor's iframe only. */
    public static function preview(string $rel, string $html, bool $plain = false): void
    {
        $doc = new HtmlUnits($html);
        $out = $plain ? $html : $doc->annotate();
        $dir = trim(dirname('/' . $rel), '/');
        $base = App::siteBase() . '/' . ($dir === '' ? '' : $dir . '/');
        $ed = App::basePath() . '/';
        $inject = '<base href="' . App::e($base) . '">' . ($plain ? '' : '<link rel="stylesheet" href="' . App::e($ed . self::asset('overlay.css')) . '">');
        $out = preg_match('/<head[^>]*>/i', $out) ? preg_replace('/<head[^>]*>/i', '$0' . $inject, $out, 1) : $inject . $out;
        $script = $plain ? '' : '<script src="' . App::e($ed . self::asset('overlay.js')) . '"></script>';
        $out = stripos($out, '</body>') !== false ? preg_replace('/<\/body>/i', $script . '</body>', $out, 1) : $out . $script;
        header('Content-Type: text/html; charset=utf-8');
        echo $out;
    }

    public static function history(string $rel): void
    {
        self::head('History');
        self::nav();
        echo '<main class="wrap"><p><a href="?a=edit&amp;page=' . App::e(rawurlencode($rel)) . '">← Back to editing</a></p><h1>History: ' . App::e($rel) . '</h1>'
           . '<p class="muted">A copy of the page is kept before every save (the last ' . App::BACKUPS_KEPT . '). Restoring a copy keeps a backup of the current page too, so you can always undo.</p>';
        $b = App::backups($rel);
        if (!$b) echo '<p>No earlier versions yet.</p>';
        else {
            echo '<table class="list"><thead><tr><th>Saved</th><th>By</th><th>Note</th><th></th></tr></thead><tbody>';
            foreach ($b as $id => $info) {
                echo '<tr><td>' . App::e(date('j M Y, g:i:sa', (int)$info['time'])) . '</td><td>' . App::e($info['user']) . '</td><td>' . App::e($info['note']) . '</td>'
                   . '<td class="actions"><a class="btn small" target="_blank" href="?a=history&amp;page=' . App::e(rawurlencode($rel)) . '&amp;view=' . App::e($id) . '">View code</a> '
                   . '<button class="btn small primary" data-restore="' . App::e($id) . '">Restore this version</button></td></tr>';
            }
            echo '</tbody></table>';
        }
        self::config(['page' => $rel]);
        echo '<script src="' . self::asset('admin.js') . '"></script></main>';
        self::foot();
    }

    public static function users(string $flash, string $err): void
    {
        self::head('Users');
        self::nav();
        echo '<main class="wrap"><h1>Users</h1>';
        self::notice($flash, $err);
        echo '<p class="muted">Admins can manage users and settings. Editors can only edit pages.</p><table class="list"><thead><tr><th>User</th><th>Role</th><th>Added</th><th></th></tr></thead><tbody>';
        foreach (App::users() as $name => $u) {
            echo '<tr><td>' . App::e($name) . '</td><td>' . App::e($u['role']) . '</td><td>' . App::e(substr($u['created'] ?? '', 0, 10)) . '</td><td class="actions">';
            if ($name !== App::user()['name']) {
                echo '<form method="post" data-confirm="Delete ' . App::e($name) . '?">' . self::csrfField() . '<input type="hidden" name="do" value="delete"><input type="hidden" name="user" value="' . App::e($name) . '"><button class="btn small danger">Delete</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table><h2>Add a user or reset a password</h2><form method="post" class="card">' . self::csrfField()
           . '<label>User name<input name="user" required></label>'
           . '<label>Password (at least 10 characters; leave blank to keep an existing user\'s password)<input type="password" name="password" minlength="10" autocomplete="new-password"></label>'
           . '<label>Role<select name="role"><option value="editor">Editor</option><option value="admin">Admin</option></select></label>'
           . '<button class="btn primary">Save user</button></form>';
        self::config([]);
        echo '<script src="' . self::asset('admin.js') . '"></script></main>';
        self::foot();
    }

    public static function account(string $flash, string $err): void
    {
        self::head('Your account');
        self::nav();
        echo '<main class="wrap"><h1>Change your password</h1>';
        self::notice($flash, $err);
        echo '<form method="post" class="card">' . self::csrfField()
           . '<label>Current password<input type="password" name="current" required autocomplete="current-password"></label>'
           . '<label>New password (at least 10 characters)<input type="password" name="password" required minlength="10" autocomplete="new-password"></label>'
           . '<label>New password again<input type="password" name="password2" required minlength="10" autocomplete="new-password"></label>'
           . '<button class="btn primary">Change password</button></form></main>';
        self::foot();
    }

    private static function licenceInfo(): string
    {
        $l = Licence::status();
        $lic = $l['licence'];
        $cls = $l['state'] === 'valid' && empty($l['soon']) ? 'ok' : ($l['canSave'] ? 'warn' : 'err');
        $out = '<p class="flash ' . $cls . '">' . App::e($l['message']) . '</p>';
        if ($lic) {
            $out .= '<p class="muted">Customer: ' . App::e($lic['customer'] ?? '') . ' · Websites: ' . App::e(implode(', ', (array)($lic['domains'] ?? [])))
                  . ' · Plan: ' . App::e($lic['plan'] ?? '') . ' · Ends: ' . App::e($lic['expires'] ?? 'no end date') . ' · Licence number: ' . App::e($lic['id'] ?? '') . '</p>';
        }
        return $out;
    }

    public static function settings(string $flash, string $err): void
    {
        $s = App::$settings;
        $g = $s['github'];
        self::head('Settings');
        self::nav();
        echo '<main class="wrap"><h1>Settings</h1>';
        self::notice($flash, $err);
        $chk = !empty($g['enabled']) ? ' checked' : '';
        echo '<form method="post" class="card">' . self::csrfField()
           . '<h2>Website</h2>'
           . '<label>Website name<input name="site_name" value="' . App::e($s['site_name']) . '"></label>'
           . '<label>Name of this editor (shown at the top; handy when you set it up for a customer)<input name="tool_name" value="' . App::e($s['tool_name']) . '"></label>'
           . '<label>Pages that cannot be edited (one per line, eg. 404.html)<textarea name="exclude" rows="3">' . App::e(implode("\n", $s['exclude'])) . '</textarea></label>'
           . '<h2 id="licence">Licence</h2>' . self::licenceInfo()
           . (Licence::fromFile() ? '<p class="muted">This website\'s key is installed in the editor folder (licence.key).</p>'
               : '<label>Licence key from Effiqx<textarea name="licence_key" rows="3" placeholder="Paste the licence key here">' . App::e(App::$settings['licence_key'] ?? '') . '</textarea></label>')
           . '<h2>GitHub sync</h2><p class="muted">Turn this on if the website is deployed from a GitHub repository. Every save is then also committed to GitHub, so a deploy or rebuild keeps your changes.</p>'
           . '<label class="check"><input type="checkbox" name="gh_enabled" value="1"' . $chk . '> Copy every save to GitHub</label>'
           . '<div class="row"><label>Owner<input name="gh_owner" value="' . App::e($g['owner']) . '" placeholder="eg. Effiqx"></label>'
           . '<label>Repository<input name="gh_repo" value="' . App::e($g['repo']) . '" placeholder="eg. Effiqx-website"></label>'
           . '<label>Branch<input name="gh_branch" value="' . App::e($g['branch']) . '"></label></div>'
           . '<div class="row"><label>Folder in the repository that holds the website<input name="gh_site_path" value="' . App::e($g['site_path']) . '" placeholder="eg. public (blank = top level)"></label>'
           . '<label>Edits log file in the repository<input name="gh_edits_path" value="' . App::e($g['edits_path']) . '"></label></div>'
           . '<label>Access token ' . ($g['token'] !== '' ? '<span class="pill">saved</span>' : '') . '<input type="password" name="gh_token" autocomplete="off" placeholder="' . ($g['token'] !== '' ? 'Leave blank to keep the saved token' : 'github_pat_…') . '"></label>'
           . ($g['token'] !== '' ? '<label class="check"><input type="checkbox" name="gh_forget" value="1"> Remove the saved token</label>' : '')
           . '<p class="muted">Create a fine-grained token on GitHub (Settings &gt; Developer settings &gt; Fine-grained tokens) for this one repository, with <b>Contents: Read and write</b>. It is stored only on this server, outside the website folder.</p>'
           . '<button class="btn primary">Save settings</button></form>'
           . '<p class="muted">Version ' . App::VERSION . ' · Data folder: <code>' . App::e(App::$dataDir) . '</code></p></main>';
        self::foot();
    }

    /** Single-colour theme settings, offered as one-click text colours. */
    private static function swatches(): array
    {
        require_once __DIR__ . '/ThemeCss.php';
        $out = [];
        foreach (ThemeCss::files() as $f) {
            foreach (ThemeCss::parse((string)file_get_contents(ThemeCss::file($f))) as $name => $v) {
                if (count($v['tokens']) === 1 && trim($v['value']) === $v['tokens'][0] && stripos($v['value'], 'rgba') === false) {
                    $out[] = ['name' => $name, 'label' => $v['label'], 'colour' => $v['value']];
                }
            }
        }
        return array_slice($out, 0, 16);
    }

    /** Fonts offered for selected words: the site's own fonts, then common safe ones. */
    private static function fonts(): array
    {
        require_once __DIR__ . '/ThemeCss.php';
        $out = [];
        foreach (ThemeCss::files() as $f) {
            foreach (ThemeCss::fonts((string)file_get_contents(ThemeCss::file($f))) as $name => $label) $out[] = ['label' => $label, 'value' => 'var(' . $name . ')'];
        }
        $seen = [];
        $out = array_values(array_filter($out, function ($f) use (&$seen) { if (isset($seen[$f['label']])) return false; $seen[$f['label']] = 1; return true; }));
        foreach ([['Arial', 'Arial, Helvetica, sans-serif'], ['Georgia', "Georgia, 'Times New Roman', serif"], ['Verdana', 'Verdana, Geneva, sans-serif'],
                  ['Courier', "'Courier New', Courier, monospace"]] as [$l, $v]) $out[] = ['label' => $l, 'value' => $v];
        return $out;
    }

    public static function colours(string $rel): void
    {
        require_once __DIR__ . '/ThemeCss.php';
        $files = ThemeCss::files();
        self::head('Colours', 'editing');
        echo '<header class="bar"><a class="btn small" href="./" data-leave>← Pages</a><strong>Colours</strong>';
        if (count($files) > 1) {
            echo '<select id="css-switch" aria-label="Style file">';
            foreach ($files as $f) echo '<option value="' . App::e($f) . '"' . ($f === $rel ? ' selected' : '') . '>' . App::e($f) . '</option>';
            echo '</select>';
        }
        echo '<span id="status" class="status" role="status" aria-live="polite">Pick a colour to see it on the page. Nothing changes on the live site until you save.</span>'
           . '<button class="btn small" id="discard" disabled>Undo all</button><button class="btn small primary" id="save" disabled>Save colours</button></header>';
        self::licenceBanner();
        if (!$files) {
            echo '<main class="wrap"><p>This website\'s style files don\'t list any colour settings that the editor can change.</p>'
               . '<p class="muted">Site builders: declare colours as CSS variables in <code>:root { --name: #hex; }</code>.</p></main>';
            self::foot();
            return;
        }
        $rel = in_array($rel, $files, true) ? $rel : $files[0];
        $css = (string)file_get_contents(ThemeCss::file($rel));
        $vars = [];
        foreach (ThemeCss::parse($css) as $name => $v) $vars[$name] = ['label' => $v['label'], 'value' => $v['value'], 'tokens' => $v['tokens']];
        $pages = App::pages();
        echo '<div class="editor"><iframe id="frame" title="Page preview" src="?a=preview&amp;plain=1&amp;page=' . App::e(rawurlencode((string)array_key_first($pages))) . '"></iframe>'
           . '<aside class="panel"><h2>Website colours</h2><p class="muted">These colours are used across every page.</p><div id="colour-list"></div>'
           . '<label>Preview page<select id="preview-page">';
        foreach ($pages as $r => $p) echo '<option value="' . App::e($r) . '">' . App::e($p['title']) . '</option>';
        echo '</select></label></aside></div><div id="toast" class="toast" role="alert" hidden></div>';
        self::config(['file' => $rel, 'hash' => sha1($css), 'vars' => $vars]);
        echo '<script src="' . self::asset('colours.js') . '"></script>';
        self::foot();
    }
}
