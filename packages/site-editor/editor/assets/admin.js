/* Effiqx Site Editor: the editor window (page list, history and the page editor). */
(function () {
  'use strict';
  var cfgEl = document.getElementById('eix-config');
  var cfg = cfgEl ? JSON.parse(cfgEl.textContent) : {};
  function $(id) { return document.getElementById(id); }

  function api(action, body, isForm) {
    var opts = { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': cfg.csrf } };
    if (isForm) opts.body = body;
    else { opts.headers['Content-Type'] = 'application/json'; opts.body = JSON.stringify(body || {}); }
    return fetch(cfg.api + encodeURIComponent(action), opts).then(function (r) {
      return r.json().catch(function () { return { ok: false, error: 'The server sent an unexpected reply (' + r.status + ').' }; })
        .then(function (d) { d.status = r.status; return d; });
    }, function () { return { ok: false, error: 'Could not reach the server. Check your connection and try again.' }; });
  }

  // Confirm before destructive form posts.
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) { if (!confirm(f.getAttribute('data-confirm'))) e.preventDefault(); });
  });

  // Retry GitHub sync.
  document.querySelectorAll('[data-sync-retry]').forEach(function (b) {
    b.addEventListener('click', function () {
      b.disabled = true;
      b.textContent = 'Trying…';
      api('sync').then(function (d) {
        alert(d.ok ? 'Done: ' + d.message : (d.error || d.message));
        location.reload();
      });
    });
  });

  // History: restore a version.
  document.querySelectorAll('[data-restore]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (!confirm('Put this earlier version back on the live website? The current version is kept as a backup.')) return;
      b.disabled = true;
      api('restore', { page: cfg.page, id: b.getAttribute('data-restore') }).then(function (d) {
        if (!d.ok) { alert(d.error); b.disabled = false; return; }
        alert('Restored.' + (d.sync && !d.sync.skipped ? ' ' + d.sync.message : ''));
        location.href = '?a=edit&page=' + encodeURIComponent(cfg.page);
      });
    });
  });

  // ---------------- Page editor ----------------
  var frame = $('frame');
  if (!frame || !$('save')) return;
  var changes = {};
  var meta = {};
  var current = null;
  var hash = cfg.hash;
  var saving = false;
  var status = $('status');
  var toastTimer = null;

  function dirty() { return Object.keys(changes).length > 0 || Object.keys(meta).length > 0; }
  function refresh() {
    var n = Object.keys(changes).length + Object.keys(meta).length;
    $('save').disabled = saving || !n;
    if ($('undo')) updateUndo();
    $('discard').disabled = saving || !n;
    if (!saving) setStatus(n ? n + ' unsaved change' + (n > 1 ? 's' : '') + '. Press Save changes when you are ready.' : 'Click any words or picture on the page to change them.');
  }
  function setStatus(t, kind) {
    status.textContent = t;
    status.className = 'status' + (kind ? ' ' + kind : '');
    if (!kind) return;
    var toast = $('toast');
    toast.textContent = t;
    toast.className = 'toast ' + kind;
    toast.hidden = false;
    clearTimeout(toastTimer);
    if (kind !== 'err') toastTimer = setTimeout(function () { toast.hidden = true; }, kind === 'ok' ? 8000 : 15000);
  }
  $('toast').addEventListener('click', function () { this.hidden = true; });
  // Undo and redo. Each step keeps the list of changes and, in the page preview, a copy of the page.
  var undoStack = [], redoStack = [], snapN = 0, lastRec = { k: null, t: 0 };
  function stateCopy() { return JSON.stringify({ changes: changes, meta: meta }); }
  function updateUndo() {
    $('undo').disabled = saving || !undoStack.length;
    $('redo').disabled = saving || !redoStack.length;
  }
  function dropRedo() { redoStack.forEach(function (x) { toFrame({ type: 'forget', id: x.id }); }); redoStack = []; }
  function pushUndo(id) {
    undoStack.push({ id: id, state: stateCopy() });
    if (undoStack.length > 100) toFrame({ type: 'forget', id: undoStack.shift().id });
    dropRedo();
    updateUndo();
  }
  // Called just before the editor window changes something. Steps with the same group close together are merged.
  function record(group) {
    var now = Date.now();
    if (group && lastRec.k === group && now - lastRec.t < 1500) { lastRec.t = now; return; }
    lastRec = { k: group, t: now };
    var id = 'p' + (++snapN);
    toFrame({ type: 'snap', id: id });
    pushUndo(id);
  }
  function step(from, to) {
    if (!from.length || saving) return;
    var e = from.pop();
    var id = 'p' + (++snapN);
    toFrame({ type: 'snap', id: id });
    to.push({ id: id, state: stateCopy() });
    var st = JSON.parse(e.state);
    changes = st.changes;
    meta = st.meta;
    ['title', 'description'].forEach(function (k) { $('meta-' + k).value = meta[k] !== undefined ? meta[k] : cfg.meta[k]; });
    toFrame({ type: 'restore', id: e.id });
    lastRec = { k: null, t: 0 };
    current = null;
    closeMenus();
    $('link-box').hidden = true;
    show('p-help');
    ribbon(false);
    refresh();
    updateUndo();
  }
  function undo() { step(undoStack, redoStack); }
  function redo() { step(redoStack, undoStack); }
  function clearUndo() { undoStack = []; redoStack = []; lastRec = { k: null, t: 0 }; updateUndo(); }

  function toFrame(msg) { frame.contentWindow.postMessage(Object.assign({ eix: true }, msg), location.origin); }
  function cmd(name, value, extra) { record(null); toFrame(Object.assign({ type: 'cmd', cmd: name, value: value }, extra || {})); }
  function change(key, field, value) {
    changes[key] = changes[key] || {};
    if (field === 'block') changes[key] = { block: value };
    else if (changes[key].block === undefined) changes[key][field] = value;
    refresh();
  }
  function show(id) { ['p-help', 'p-text', 'p-image', 'p-section'].forEach(function (s) { $(s).hidden = s !== id; }); }
  function ribbon(on, d) {
    $('ribbon').setAttribute('data-off', on ? '' : '1');
    $('ribbon').querySelectorAll('button, select').forEach(function (x) { x.disabled = !on; });
    $('table-ribbon').hidden = !(on && d && d.tag === 'table');
    if (on && d) {
      var canBlock = d.blockable && d.tag !== 'table';
      $('style').disabled = !canBlock || d.tag === 'li';
      $('style').value = Array.prototype.some.call($('style').options, function (o) { return o.value === d.style; }) ? d.style : '';
      ribbonBtns('insert').forEach(function (x) { x.disabled = !d.blockable; });
      ribbonBtns('remove').forEach(function (x) { x.disabled = !d.blockable; });
      $('insert-btn').disabled = !d.blockable;
      ribbonBtns('list').forEach(function (x) { x.disabled = !canBlock || d.tag === 'li'; });
    }
  }
  function ribbonBtns(c) { return Array.prototype.slice.call(document.querySelectorAll('[data-cmd="' + c + '"]')); }
  function closeMenus() { document.querySelectorAll('.dropdown').forEach(function (m) { m.hidden = true; }); }
  ribbon(false);

  window.addEventListener('message', function (e) {
    if (e.origin !== location.origin || e.source !== frame.contentWindow || !e.data || !e.data.eix) return;
    var d = e.data;
    if (d.type === 'ready') {
      if (!d.count) setStatus('Nothing on this page can be edited automatically.', 'warn');
    } else if (d.type === 'select') {
      current = d;
      closeMenus();
      $('link-box').hidden = true;
      if (d.kind === 'section') {
        show('p-section');
        ribbon(false);
        $('p-section').querySelector('.shared-note').hidden = !d.shared;
        markBg((changes[d.key] || {}).bg !== undefined ? changes[d.key].bg : d.bg);
      } else if (d.kind === 'image') {
        show('p-image');
        ribbon(false);
        $('p-image').querySelector('.shared-note').hidden = !d.shared;
        var c = changes[d.key] || {};
        $('img-src').value = c.src !== undefined ? c.src : d.src;
        $('img-alt').value = c.alt !== undefined ? c.alt : d.alt;
        var w = c.width !== undefined ? c.width : d.width;
        $('img-size').value = w || 100;
        $('img-size-label').textContent = w ? w + '% of the space available' : 'automatic';
        $('img-preview').src = new URL($('img-src').value, frame.contentWindow.location.href).href;
      } else {
        show('p-text');
        ribbon(true, d);
        $('p-text').querySelector('.shared-note').hidden = !d.shared;
        $('p-text-title').textContent = d.tag === 'table' ? 'Table' : (d.tag === 'ul' || d.tag === 'ol') ? 'List' : 'Text';
        $('p-text-tip').textContent = (d.tag === 'table' || d.tag === 'ul' || d.tag === 'ol')
          ? 'Type straight into the ' + (d.tag === 'table' ? 'table. Use the Table toolbar for rows, columns and borders.' : 'list. Press Enter for a new item.')
          : 'Press Enter to finish, Shift+Enter for a new line.';
        $('href-wrap').hidden = d.tag !== 'a';
        if (d.tag === 'a') {
          var ch = changes[d.key] || {};
          $('href').value = ch.href !== undefined ? ch.href : d.href;
          $('href-blank').checked = ch.target !== undefined ? ch.target === '_blank' : d.blank;
        }
      }
    } else if (d.type === 'deselected') {
      current = null; ribbon(false); show('p-help'); $('link-box').hidden = true;
    } else if (d.type === 'change') {
      change(d.key, 'html', d.html);
    } else if (d.type === 'block') {
      change(d.key, 'block', d.html);
    } else if (d.type === 'inlink') {
      if (d.none) { if ($('link-title').textContent === 'Edit link') $('link-box').hidden = true; return; }
      $('link-title').textContent = 'Edit link';
      $('link-href').value = d.href;
      $('link-blank').checked = d.blank;
      $('link-remove').hidden = false;
      $('link-box').hidden = false;
    } else if (d.type === 'snapped') {
      lastRec = { k: null, t: 0 };
      pushUndo(d.id);
    } else if (d.type === 'key-undo') {
      undo();
    } else if (d.type === 'key-redo') {
      redo();
    } else if (d.type === 'notice') {
      setStatus(d.text, 'warn');
    }
  });

  // Toolbar buttons
  document.querySelectorAll('[data-cmd]').forEach(function (b) {
    b.addEventListener('mousedown', function (e) { e.preventDefault(); }); // keep the selection in the page
    b.addEventListener('click', function () {
      var c = b.getAttribute('data-cmd'), v = b.getAttribute('data-value');
      closeMenus();
      if (c === 'link-open') {
        $('link-title').textContent = 'Add link';
        $('link-href').value = '';
        $('link-blank').checked = false;
        $('link-remove').hidden = true;
        $('link-box').hidden = false;
        $('link-href').focus();
        return;
      }
      if (c === 'remove' && !confirm('Remove this section from the page? (You can use Undo to bring it back.)')) return;
      cmd(c, v);
    });
  });
  ['colour-btn', 'insert-btn'].forEach(function (id) {
    var menu = $(id.replace('-btn', '-menu'));
    $(id).addEventListener('mousedown', function (e) { e.preventDefault(); });
    $(id).addEventListener('click', function () { var open = menu.hidden; closeMenus(); menu.hidden = !open; });
  });
  document.addEventListener('click', function (e) { if (!e.target.closest('.menu')) closeMenus(); });
  $('style').addEventListener('change', function () { if (this.value) cmd('style', this.value); });
  (cfg.fonts || []).concat([]).forEach(function (f, i) {
    if (i === 0) { var o0 = document.createElement('option'); o0.value = ''; o0.textContent = 'Font…'; $('font-family').appendChild(o0); }
    var o = document.createElement('option'); o.value = f.value; o.textContent = f.label; $('font-family').appendChild(o);
  });
  $('font-family').addEventListener('change', function () { if (this.value) cmd('font', this.value); this.value = ''; });
  $('font-size').addEventListener('change', function () { if (this.value) cmd('size', this.value); this.value = ''; });

  // Text colour: the website's colours (they follow later colour changes) and any other colour.
  (cfg.swatches || []).forEach(function (sw) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'swatch';
    b.title = sw.label;
    b.setAttribute('aria-label', 'Colour: ' + sw.label);
    b.style.background = sw.colour;
    b.addEventListener('mousedown', function (e) { e.preventDefault(); });
    b.addEventListener('click', function () { closeMenus(); cmd('color', 'var(' + sw.name + ')'); });
    $('swatches').appendChild(b);
  });
  $('custom-colour').addEventListener('change', function () { closeMenus(); cmd('color', this.value); });

  // Section backgrounds
  function markBg(v) {
    $('bg-swatches').querySelectorAll('.swatch').forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-value') === v); });
    $('bg-default').disabled = !v;
  }
  function setBg(v) {
    if (!current || current.kind !== 'section') return;
    record(null);
    change(current.key, 'bg', v);
    toFrame({ type: 'set-bg', key: current.key, value: v });
    markBg(v);
  }
  (cfg.swatches || []).forEach(function (sw) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'swatch';
    b.title = sw.label;
    b.setAttribute('aria-label', 'Background: ' + sw.label);
    b.setAttribute('data-value', 'var(' + sw.name + ')');
    b.style.background = sw.colour;
    b.addEventListener('click', function () { setBg('var(' + sw.name + ')'); });
    $('bg-swatches').appendChild(b);
  });
  $('bg-custom').addEventListener('change', function () { setBg(this.value); });
  $('bg-default').addEventListener('click', function () { setBg(''); });
  $('to-section').addEventListener('mousedown', function (e) { e.preventDefault(); });
  $('to-section').addEventListener('click', function () { if (current) toFrame({ type: 'select-section', key: current.key }); });

  // Links in text
  $('link-apply').addEventListener('click', function () {
    var href = $('link-href').value.trim();
    if (!href) { $('link-href').focus(); return; }
    if (!/^(https?:|mailto:|tel:|\/|#|\.)/i.test(href) && /\./.test(href)) href = 'https://' + href;
    cmd($('link-title').textContent === 'Edit link' ? 'link-edit' : 'link-add', null, { href: href, blank: $('link-blank').checked });
    $('link-box').hidden = true;
  });
  $('link-remove').addEventListener('click', function () { cmd('link-remove'); $('link-box').hidden = true; });
  $('link-close').addEventListener('click', function () { $('link-box').hidden = true; });

  // Buttons and links that are their own part of the page
  $('href').addEventListener('input', function () {
    if (!current) return;
    record('href:' + current.key);
    change(current.key, 'href', this.value);
    toFrame({ type: 'set-href', key: current.key, value: this.value });
  });
  $('href-blank').addEventListener('change', function () {
    if (!current) return;
    record(null);
    change(current.key, 'target', this.checked ? '_blank' : '');
    toFrame({ type: 'set-href', key: current.key, blank: this.checked });
  });

  // Tables
  var border = { width: 1, style: 'solid' };
  $('border-style').addEventListener('change', function () {
    if (!this.value) return;
    var p = this.value.split(' ');
    if (p[0] === 'none') { cmd('borders', { style: 'none' }); }
    else { border = { width: p[0], style: p[1] }; cmd('borders', { width: p[0], style: p[1], color: $('border-colour').value }); }
    this.value = '';
  });
  $('border-colour').addEventListener('change', function () { cmd('borders', { width: border.width, style: border.style, color: this.value }); });
  $('cell-colour').addEventListener('change', function () { cmd('cell-bg', this.value); });
  $('row-colour').addEventListener('change', function () { cmd('row-bg', this.value); });

  // Pictures
  $('img-src').addEventListener('change', function () {
    if (!current) return;
    record(null);
    change(current.key, 'src', this.value);
    toFrame({ type: 'set-image', key: current.key, src: this.value });
    $('img-preview').src = this.value;
  });
  $('img-alt').addEventListener('input', function () {
    if (!current) return;
    record('alt:' + current.key);
    change(current.key, 'alt', this.value);
    toFrame({ type: 'set-image', key: current.key, alt: this.value });
  });
  function setSize(w) {
    if (!current) return;
    record('size:' + current.key);
    change(current.key, 'width', w);
    toFrame({ type: 'set-image', key: current.key, width: w });
    $('img-size-label').textContent = w ? w + '% of the space available' : 'automatic';
  }
  $('img-size').addEventListener('input', function () { setSize(String(this.value)); });
  $('img-size-auto').addEventListener('click', function () { $('img-size').value = 100; setSize(''); });
  $('upload').addEventListener('change', function () {
    var file = this.files[0], input = this;
    if (!file || !current) return;
    var key = current.key;
    if (file.size > 8 * 1024 * 1024) { alert('Pictures must be under 8 MB.'); input.value = ''; return; }
    var fd = new FormData();
    fd.append('file', file);
    setStatus('Uploading ' + file.name + '…');
    api('upload', fd, true).then(function (d) {
      input.value = '';
      if (!d.ok) { setStatus(d.error, 'err'); return; }
      record(null);
      change(key, 'src', d.url);
      toFrame({ type: 'set-image', key: key, src: d.url });
      if (current && current.key === key) { $('img-src').value = d.url; $('img-preview').src = d.url; }
      refresh();
    });
  });

  ['title', 'description'].forEach(function (k) {
    $('meta-' + k).addEventListener('input', function () {
      record('meta:' + k);
      if (this.value === cfg.meta[k]) delete meta[k]; else meta[k] = this.value;
      refresh();
    });
  });

  $('save').addEventListener('click', function () {
    if (!dirty() || saving) return;
    saving = true;
    refresh();
    setStatus('Saving… this can take a few seconds while it is copied to GitHub.');
    $('toast').hidden = true;
    toFrame({ type: 'deselect' });
    api('save', { page: cfg.page, hash: hash, changes: changes, meta: meta }).then(function (d) {
      saving = false;
      if (!d.ok) { refresh(); setStatus(d.error || 'Saving failed.', 'err'); return; }
      hash = d.hash;
      changes = {};
      clearUndo();
      Object.keys(meta).forEach(function (k) { cfg.meta[k] = $('meta-' + k).value; });
      meta = {};
      refresh();
      var msg = d.message;
      if (d.sync && !d.sync.skipped) msg += ' ' + d.sync.message;
      setStatus(msg, d.sync && d.sync.ok === false ? 'warn' : 'ok');
      show('p-help');
      ribbon(false);
      frame.contentWindow.location.reload();
    });
  });

  $('undo').addEventListener('click', undo);
  $('redo').addEventListener('click', redo);
  document.addEventListener('keydown', function (e) {
    if (!(e.ctrlKey || e.metaKey) || e.altKey || e.target.closest('input, textarea, select')) return;
    var k = e.key.toLowerCase();
    if (k === 'z' || k === 'y') { e.preventDefault(); if (k === 'y' || e.shiftKey) redo(); else undo(); }
  });

  $('discard').addEventListener('click', function () {
    if (!confirm('Undo all changes since your last save?')) return;
    clearUndo();
    changes = {};
    meta = {};
    ['title', 'description'].forEach(function (k) { $('meta-' + k).value = cfg.meta[k]; });
    show('p-help');
    ribbon(false);
    frame.contentWindow.location.reload();
    refresh();
  });

  $('page-switch').addEventListener('change', function () {
    if (dirty() && !confirm('You have unsaved changes. Leave this page without saving?')) { this.value = cfg.page; return; }
    changes = {}; meta = {};
    location.href = '?a=edit&page=' + encodeURIComponent(this.value);
  });
  document.querySelectorAll('[data-leave]').forEach(function (a) {
    a.addEventListener('click', function (e) {
      if (dirty() && !confirm('You have unsaved changes. Leave without saving?')) e.preventDefault();
      else { changes = {}; meta = {}; }
    });
  });
  window.addEventListener('beforeunload', function (e) { if (dirty()) { e.preventDefault(); e.returnValue = ''; } });
  refresh();
})();
