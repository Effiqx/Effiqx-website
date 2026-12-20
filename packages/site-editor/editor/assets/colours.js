/* Effiqx Site Editor: the Colours page. Live preview in the page, then one save. */
(function () {
  'use strict';
  var cfg = JSON.parse(document.getElementById('eix-config').textContent);
  var TOKEN = /#[0-9a-fA-F]{8}\b|#[0-9a-fA-F]{6}\b|#[0-9a-fA-F]{3,4}\b|rgba?\(\s*[0-9.]+%?\s*,\s*[0-9.]+%?\s*,\s*[0-9.]+%?\s*(?:,\s*[0-9.]+%?\s*)?\)/g;
  function $(id) { return document.getElementById(id); }
  var frame = $('frame'), status = $('status');
  var current = {};   // name -> tokens as now shown
  var hash = cfg.hash, saving = false, toastTimer = null;

  // ---- colour conversions ----
  function parse(tok) {
    var m, h = tok.trim();
    if (h[0] === '#') {
      h = h.slice(1);
      if (h.length <= 4) h = h.split('').map(function (c) { return c + c; }).join('');
      return { r: parseInt(h.slice(0, 2), 16), g: parseInt(h.slice(2, 4), 16), b: parseInt(h.slice(4, 6), 16),
               a: h.length === 8 ? Math.round(parseInt(h.slice(6, 8), 16) / 255 * 100) / 100 : 1 };
    }
    m = h.match(/rgba?\(([^)]*)\)/);
    var p = m[1].split(',').map(function (x) { return x.trim(); });
    function ch(v) { return /%$/.test(v) ? Math.round(parseFloat(v) * 2.55) : Math.round(parseFloat(v)); }
    return { r: ch(p[0]), g: ch(p[1]), b: ch(p[2]), a: p[3] === undefined ? 1 : (/%$/.test(p[3]) ? parseFloat(p[3]) / 100 : parseFloat(p[3])) };
  }
  function hex(c) { return '#' + [c.r, c.g, c.b].map(function (v) { return ('0' + Math.max(0, Math.min(255, v)).toString(16)).slice(-2); }).join('').toUpperCase(); }
  function write(c) { return c.a >= 1 ? hex(c) : 'rgba(' + c.r + ',' + c.g + ',' + c.b + ',' + (Math.round(c.a * 100) / 100) + ')'; }
  function rebuild(value, tokens) { var i = 0; return value.replace(TOKEN, function (m) { return tokens[i++] || m; }); }

  // ---- preview ----
  function applyAll() {
    var doc = frame.contentDocument;
    if (!doc) return;
    Object.keys(cfg.vars).forEach(function (n) {
      if (current[n]) doc.documentElement.style.setProperty(n, rebuild(cfg.vars[n].value, current[n]));
      else doc.documentElement.style.removeProperty(n);
    });
  }
  frame.addEventListener('load', function () {
    applyAll();
    // Links inside the preview should not navigate away.
    frame.contentDocument.addEventListener('click', function (e) { if (e.target.closest('a, button, form')) e.preventDefault(); }, true);
  });
  $('preview-page').addEventListener('change', function () { frame.src = '?a=preview&plain=1&page=' + encodeURIComponent(this.value); });

  // ---- the list ----
  var list = $('colour-list');
  Object.keys(cfg.vars).forEach(function (name) {
    var v = cfg.vars[name];
    var box = document.createElement('div');
    box.className = 'colour-row';
    var title = document.createElement('div');
    title.className = 'colour-label';
    title.textContent = v.label;
    box.appendChild(title);
    v.tokens.forEach(function (tok, i) {
      var c = parse(tok);
      var row = document.createElement('div');
      row.className = 'colour-input';
      var pick = document.createElement('input');
      pick.type = 'color';
      pick.value = hex(c).toLowerCase();
      pick.setAttribute('aria-label', v.label + (v.tokens.length > 1 ? ' colour ' + (i + 1) : ''));
      var code = document.createElement('input');
      code.className = 'colour-code';
      code.value = hex(c);
      code.setAttribute('aria-label', 'Colour code');
      row.appendChild(pick);
      row.appendChild(code);
      var alpha = null;
      if (c.a < 1) {
        alpha = document.createElement('input');
        alpha.type = 'range'; alpha.min = 0; alpha.max = 100; alpha.value = Math.round(c.a * 100);
        alpha.title = 'See-through: ' + alpha.value + '%';
        alpha.setAttribute('aria-label', 'Strength');
        row.appendChild(alpha);
      }
      function update(fromCode) {
        var base = parse(fromCode ? code.value : pick.value);
        if (!fromCode) code.value = hex(base);
        else pick.value = hex(base).toLowerCase();
        base.a = alpha ? alpha.value / 100 : 1;
        var tokens = current[name] ? current[name].slice() : v.tokens.slice();
        tokens[i] = write(base);
        if (tokens.join('|') === v.tokens.map(function (t) { return write(parse(t)); }).join('|')) delete current[name];
        else current[name] = tokens;
        applyAll();
        refresh();
      }
      pick.addEventListener('input', function () { update(false); });
      code.addEventListener('change', function () {
        if (!/^#?[0-9a-fA-F]{6}$/.test(code.value.trim())) { code.value = hex(parse(pick.value)); return; }
        if (code.value[0] !== '#') code.value = '#' + code.value;
        update(true);
      });
      if (alpha) alpha.addEventListener('input', function () { alpha.title = 'See-through: ' + alpha.value + '%'; update(false); });
      box.appendChild(row);
    });
    list.appendChild(box);
  });

  function count() { return Object.keys(current).length; }
  function setStatus(t, kind) {
    status.textContent = t;
    status.className = 'status' + (kind ? ' ' + kind : '');
    if (!kind) return;
    var toast = $('toast');
    toast.textContent = t; toast.className = 'toast ' + kind; toast.hidden = false;
    clearTimeout(toastTimer);
    if (kind === 'ok') toastTimer = setTimeout(function () { toast.hidden = true; }, 8000);
  }
  $('toast').addEventListener('click', function () { this.hidden = true; });
  function refresh() {
    var n = count();
    $('save').disabled = saving || !n;
    $('discard').disabled = saving || !n;
    if (!saving) setStatus(n ? n + ' colour' + (n > 1 ? 's' : '') + ' changed. Press Save colours when you are happy.' : 'Pick a colour to see it on the page. Nothing changes on the live site until you save.');
  }

  $('save').addEventListener('click', function () {
    if (!count() || saving) return;
    saving = true; refresh();
    setStatus('Saving… this can take a few seconds while it is copied to GitHub.');
    fetch('?api=colours', { method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': cfg.csrf },
      body: JSON.stringify({ file: cfg.file, hash: hash, vars: current }) })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'The server sent an unexpected reply (' + r.status + ').' }; }); },
            function () { return { ok: false, error: 'Could not reach the server. Check your connection and try again.' }; })
      .then(function (d) {
        saving = false;
        if (!d.ok) { refresh(); setStatus(d.error || 'Saving failed.', 'err'); return; }
        current = {};
        var msg = d.message + (d.sync && !d.sync.skipped ? ' ' + d.sync.message : '');
        setTimeout(function () { location.reload(); }, 2500);
        refresh();
        setStatus(msg + ' Reloading…', d.sync && d.sync.ok === false ? 'warn' : 'ok');
      });
  });
  $('discard').addEventListener('click', function () { if (confirm('Undo all colour changes since your last save?')) location.reload(); });
  var sw = $('css-switch');
  if (sw) sw.addEventListener('change', function () { location.href = '?a=colours&file=' + encodeURIComponent(this.value); });
  document.querySelectorAll('[data-leave]').forEach(function (a) {
    a.addEventListener('click', function (e) { if (count() && !confirm('You have unsaved colour changes. Leave without saving?')) e.preventDefault(); else current = {}; });
  });
  window.addEventListener('beforeunload', function (e) { if (count() && !saving) { e.preventDefault(); e.returnValue = ''; } });
  refresh();
})();
