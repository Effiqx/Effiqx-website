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
  if (!frame) return;
  var changes = {};
  var meta = {};
  var current = null;
  var hash = cfg.hash;
  var saving = false;
  var status = $('status');

  function dirty() { return Object.keys(changes).length > 0 || Object.keys(meta).length > 0; }
  function refresh() {
    var n = Object.keys(changes).length + Object.keys(meta).length;
    $('save').disabled = saving || !n;
    $('discard').disabled = saving || !n;
    if (!saving) setStatus(n ? n + ' unsaved change' + (n > 1 ? 's' : '') + '. Press Save changes when you are ready.' : 'Click any words or picture on the page to change them.');
  }
  var toastTimer = null;
  function setStatus(t, kind) {
    status.textContent = t;
    status.className = 'status' + (kind ? ' ' + kind : '');
    // Results also pop up beside the Save button, so they can't be missed.
    if (!kind) return;
    var toast = $('toast');
    toast.textContent = t;
    toast.className = 'toast ' + kind;
    toast.hidden = false;
    clearTimeout(toastTimer);
    if (kind === 'ok') toastTimer = setTimeout(function () { toast.hidden = true; }, 8000);
  }
  function toFrame(msg) { frame.contentWindow.postMessage(Object.assign({ eix: true }, msg), location.origin); }
  function change(key, field, value) { changes[key] = changes[key] || {}; changes[key][field] = value; refresh(); }
  function show(id) { ['p-help', 'p-text', 'p-image'].forEach(function (s) { $(s).hidden = s !== id; }); }

  window.addEventListener('message', function (e) {
    if (e.origin !== location.origin || e.source !== frame.contentWindow || !e.data || !e.data.eix) return;
    var d = e.data;
    if (d.type === 'ready') {
      if (!d.count) setStatus('Nothing on this page can be edited automatically.', 'warn');
      // Re-apply unsaved image and link changes after a reload of the preview.
    } else if (d.type === 'select') {
      current = d;
      var panel = d.kind === 'image' ? 'p-image' : 'p-text';
      show(panel);
      $(panel).querySelector('.shared-note').hidden = !d.shared;
      if (d.kind === 'image') {
        var c = changes[d.key] || {};
        $('img-src').value = c.src !== undefined ? c.src : d.src;
        $('img-alt').value = c.alt !== undefined ? c.alt : d.alt;
        $('img-preview').src = new URL($('img-src').value, frame.contentWindow.location.href).href;
      } else {
        $('href-wrap').hidden = d.tag !== 'a';
        if (d.tag === 'a') $('href').value = (changes[d.key] && changes[d.key].href !== undefined) ? changes[d.key].href : d.href;
      }
    } else if (d.type === 'change') {
      change(d.key, 'html', d.html);
    }
  });

  document.querySelectorAll('[data-cmd]').forEach(function (b) {
    b.addEventListener('mousedown', function (e) { e.preventDefault(); }); // keep the selection in the page
    b.addEventListener('click', function () {
      var cmd = b.getAttribute('data-cmd'), value = null;
      if (cmd === 'link') {
        value = prompt('Link to (a page like /contact/, a web address, mailto:you@example.com or tel:0400000000):', 'https://');
        if (!value || value === 'https://') return;
      }
      toFrame({ type: 'cmd', cmd: cmd, value: value });
    });
  });

  // Text colour: theme colours (they follow later colour changes) and any other colour.
  (cfg.swatches || []).forEach(function (sw) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'swatch';
    b.title = sw.label;
    b.setAttribute('aria-label', 'Colour: ' + sw.label);
    b.style.background = sw.colour;
    b.addEventListener('mousedown', function (e) { e.preventDefault(); });
    b.addEventListener('click', function () { toFrame({ type: 'cmd', cmd: 'color', value: 'var(' + sw.name + ')' }); });
    $('swatches').appendChild(b);
  });
  $('custom-colour').addEventListener('change', function () { toFrame({ type: 'cmd', cmd: 'color', value: this.value }); });

  $('href').addEventListener('input', function () {
    if (!current) return;
    change(current.key, 'href', this.value);
    toFrame({ type: 'set-href', key: current.key, value: this.value });
  });
  $('img-src').addEventListener('change', function () {
    if (!current) return;
    change(current.key, 'src', this.value);
    toFrame({ type: 'set-image', key: current.key, src: this.value });
    $('img-preview').src = this.value;
  });
  $('img-alt').addEventListener('input', function () {
    if (!current) return;
    change(current.key, 'alt', this.value);
    toFrame({ type: 'set-image', key: current.key, alt: this.value });
  });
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
      change(key, 'src', d.url);
      toFrame({ type: 'set-image', key: key, src: d.url });
      if (current && current.key === key) { $('img-src').value = d.url; $('img-preview').src = d.url; }
      refresh();
    });
  });

  ['title', 'description'].forEach(function (k) {
    $('meta-' + k).addEventListener('input', function () {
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
      Object.keys(meta).forEach(function (k) { cfg.meta[k] = $('meta-' + k).value; });
      meta = {};
      refresh();
      var msg = d.message;
      if (d.sync && !d.sync.skipped) msg += ' ' + d.sync.message;
      setStatus(msg, d.sync && d.sync.ok === false ? 'warn' : 'ok');
      show('p-help');
      frame.contentWindow.location.reload();
    });
  });

  $('discard').addEventListener('click', function () {
    if (!confirm('Undo all changes since your last save?')) return;
    changes = {};
    meta = {};
    ['title', 'description'].forEach(function (k) { $('meta-' + k).value = cfg.meta[k]; });
    show('p-help');
    frame.contentWindow.location.reload();
    refresh();
  });

  $('toast').addEventListener('click', function () { this.hidden = true; });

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
