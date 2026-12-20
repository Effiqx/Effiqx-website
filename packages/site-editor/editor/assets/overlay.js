/* Runs inside the page preview. Makes marked parts editable and talks to the editor window. */
(function () {
  'use strict';
  if (window.parent === window) return;
  var parentWin = window.parent;
  var origin = location.origin;
  var active = null;

  function send(msg) { parentWin.postMessage(Object.assign({ eix: true }, msg), origin); }
  function unitOf(node) {
    while (node && node !== document) {
      if (node.nodeType === 1 && node.hasAttribute('data-eix-key')) return node;
      node = node.parentNode;
    }
    return null;
  }
  function info(el) {
    return {
      key: el.getAttribute('data-eix-key'),
      kind: el.getAttribute('data-eix-kind'),
      tag: el.tagName.toLowerCase(),
      shared: el.hasAttribute('data-eix-shared'),
      href: el.tagName === 'A' ? el.getAttribute('href') || '' : null,
      src: el.tagName === 'IMG' ? el.getAttribute('src') || '' : null,
      alt: el.tagName === 'IMG' ? el.getAttribute('alt') || '' : null
    };
  }
  function finish() {
    if (!active) return;
    active.removeAttribute('contenteditable');
    active.classList.remove('eix-active');
    active = null;
  }
  function select(el) {
    if (active === el) return;
    finish();
    document.querySelectorAll('.eix-selected').forEach(function (x) { x.classList.remove('eix-selected'); });
    el.classList.add('eix-selected');
    if (el.getAttribute('data-eix-kind') === 'text') {
      active = el;
      el.setAttribute('contenteditable', 'true');
      el.classList.add('eix-active');
      el.focus();
    }
    send(Object.assign({ type: 'select' }, info(el)));
  }
  // The selection inside the item being edited, or the whole item if nothing is selected.
  function rangeInActive() {
    var sel = window.getSelection();
    var r = sel.rangeCount ? sel.getRangeAt(0) : null;
    if (!r || r.collapsed || !active.contains(r.commonAncestorContainer)) {
      r = document.createRange();
      r.selectNodeContents(active);
    }
    return r;
  }
  function unwrap(el) { while (el.firstChild) el.parentNode.insertBefore(el.firstChild, el); el.remove(); }
  function colour(value) {
    if (!value) return;
    var r = rangeInActive();
    var span = document.createElement('span');
    span.style.color = value;
    span.appendChild(r.extractContents());
    span.querySelectorAll('span[style]').forEach(function (s) { s.style.color = ''; if (!s.getAttribute('style')) unwrap(s); });
    r.insertNode(span);
    active.querySelectorAll('span').forEach(function (s) { if (!s.textContent) s.remove(); });
    var sel = window.getSelection();
    sel.removeAllRanges();
    var keep = document.createRange();
    keep.selectNodeContents(span);
    sel.addRange(keep);
  }
  function uncolour() {
    var r = rangeInActive();
    active.querySelectorAll('span[style], font[color]').forEach(function (s) { if (r.intersectsNode(s)) unwrap(s); });
  }
  function changed(el) { send({ type: 'change', key: el.getAttribute('data-eix-key'), html: el.innerHTML }); }

  document.querySelectorAll('[data-eix-key]').forEach(function (el) {
    el.classList.add('eix-unit');
    if (el.hasAttribute('data-eix-shared')) el.classList.add('eix-shared');
    el.setAttribute('title', el.hasAttribute('data-eix-shared') ? 'Click to edit (appears on every page)' : 'Click to edit');
  });

  // Never follow links or submit forms while editing.
  document.addEventListener('click', function (e) {
    var u = unitOf(e.target);
    if (e.target.closest && e.target.closest('a, button, form, summary, label')) e.preventDefault();
    if (u) { e.preventDefault(); select(u); } else { finish(); }
  }, true);
  document.addEventListener('submit', function (e) { e.preventDefault(); }, true);
  document.addEventListener('dragover', function (e) { e.preventDefault(); }, true);
  document.addEventListener('drop', function (e) { e.preventDefault(); }, true);

  document.addEventListener('input', function (e) { var u = unitOf(e.target); if (u) changed(u); }, true);
  document.addEventListener('keydown', function (e) {
    if (!active) return;
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); finish(); }
    else if (e.key === 'Enter' && e.shiftKey) { e.preventDefault(); document.execCommand('insertLineBreak'); changed(active); }
    else if (e.key === 'Escape') { finish(); }
    // Keep space and arrow keys inside buttons/summaries from toggling them.
    if (e.key === ' ' && /^(BUTTON|SUMMARY)$/.test(active.tagName)) { e.preventDefault(); document.execCommand('insertText', false, ' '); }
  }, true);
  document.addEventListener('paste', function (e) {
    if (!active) return;
    e.preventDefault();
    var text = (e.clipboardData || window.clipboardData).getData('text/plain');
    document.execCommand('insertText', false, text.replace(/\s*\n\s*/g, ' '));
  }, true);

  window.addEventListener('message', function (e) {
    if (e.origin !== origin || e.source !== parentWin || !e.data || !e.data.eix) return;
    var d = e.data;
    var el = d.key ? document.querySelector('[data-eix-key="' + CSS.escape(d.key) + '"]') : active;
    if (d.type === 'cmd' && active) {
      active.focus();
      if (d.cmd === 'color') {
        colour(d.value);
      } else if (d.cmd === 'uncolor') {
        uncolour();
      } else if (d.cmd === 'link') {
        if (!d.value) return;
        document.execCommand('createLink', false, d.value);
      } else {
        document.execCommand(d.cmd, false, null);
      }
      changed(active);
    } else if (d.type === 'set-href' && el) {
      el.setAttribute('href', d.value);
    } else if (d.type === 'set-image' && el) {
      if (d.src !== undefined && d.src !== el.getAttribute('src')) {
        el.setAttribute('src', d.src);
        el.removeAttribute('srcset');
        var pic = el.parentNode;
        if (pic && pic.tagName === 'PICTURE') pic.querySelectorAll('source').forEach(function (s) { s.remove(); });
      }
      if (d.alt !== undefined) el.setAttribute('alt', d.alt);
    } else if (d.type === 'deselect') {
      finish();
    }
  });

  send({ type: 'ready', count: document.querySelectorAll('[data-eix-key]').length });
})();
