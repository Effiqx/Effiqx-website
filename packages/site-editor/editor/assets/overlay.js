/* Runs inside the page preview. Makes marked parts editable and talks to the editor window. */
(function () {
  'use strict';
  if (window.parent === window) return;
  var parentWin = window.parent;
  var origin = location.origin;
  var active = null;        // element being edited
  var savedRange = null;    // last selection inside the active element
  var BLOCK_TAGS = /^(P|H[1-6]|BLOCKQUOTE|UL|OL|TABLE)$/;

  function send(msg) { parentWin.postMessage(Object.assign({ eix: true }, msg), origin); }
  function unitOf(node) {
    while (node && node !== document) {
      if (node.nodeType === 1 && node.hasAttribute('data-eix-key')) return node;
      node = node.parentNode;
    }
    return null;
  }
  function keyOf(el) { return el.getAttribute('data-eix-key'); }
  function blockable(el) {
    if (!/^(main|id)\//.test(keyOf(el))) return false;
    return BLOCK_TAGS.test(el.tagName) || el.tagName === 'LI' || el.hasAttribute('data-eix-group');
  }
  function styleOf(el) {
    var cls = (el.className || '').split(/\s+/).filter(function (c) { return c && !/^eix-/.test(c); });
    return el.tagName.toLowerCase() + (cls.length ? '.' + cls[0] : '');
  }
  function tableBorders(t) {
    var c = t.querySelector('td, th');
    var cs = c ? c.style : null;
    return cs && cs.borderStyle ? { style: cs.borderStyle, width: parseInt(cs.borderWidth, 10) || 1, color: cs.borderColor } : null;
  }
  function info(el) {
    var t = el.tagName;
    return {
      key: keyOf(el), kind: el.getAttribute('data-eix-kind'), tag: t.toLowerCase(),
      shared: el.hasAttribute('data-eix-shared'),
      href: t === 'A' ? el.getAttribute('href') || '' : null,
      blank: t === 'A' ? el.getAttribute('target') === '_blank' : null,
      src: t === 'IMG' ? el.getAttribute('src') || '' : null,
      alt: t === 'IMG' ? el.getAttribute('alt') || '' : null,
      width: t === 'IMG' ? ((el.getAttribute('style') || '').match(/width\s*:\s*(\d+)%/) || [])[1] || '' : null,
      blockable: blockable(el), style: styleOf(el),
      borders: t === 'TABLE' ? tableBorders(el) : null,
      bg: el.getAttribute('data-eix-kind') === 'section' ? el.style.backgroundColor ? (el.getAttribute('style').match(/background-color\s*:\s*([^;]+)/i) || [])[1] || '' : '' : null
    };
  }
  function finish() {
    if (!active) return;
    active.removeAttribute('contenteditable');
    active.classList.remove('eix-active');
    active = null;
    savedRange = null;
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

  // ---- groups: a part that was restyled, or had sections added or removed, is saved as a block of HTML ----
  function mark(el) { el.setAttribute('data-eix-group', keyOf(el)); }
  function clean(el) {
    var c = el.cloneNode(true);
    [c].concat(Array.prototype.slice.call(c.querySelectorAll('*'))).forEach(function (n) {
      ['data-eix-key', 'data-eix-kind', 'data-eix-shared', 'data-eix-group', 'contenteditable', 'title'].forEach(function (a) { n.removeAttribute(a); });
      if (n.classList) {
        Array.prototype.slice.call(n.classList).forEach(function (x) { if (/^eix-/.test(x)) n.classList.remove(x); });
        if (!n.getAttribute('class')) n.removeAttribute('class');
      }
    });
    return c.outerHTML;
  }
  function groupHtml(key) {
    return Array.prototype.map.call(document.querySelectorAll('[data-eix-group="' + CSS.escape(key) + '"]'), clean).join('\n');
  }
  function changed(el) {
    if (/^(UL|OL|TABLE)$/.test(el.tagName) && blockable(el)) mark(el); // whole lists and tables are saved as a block
    if (el.hasAttribute('data-eix-group')) send({ type: 'block', key: keyOf(el), html: groupHtml(keyOf(el)) });
    else send({ type: 'change', key: keyOf(el), html: el.innerHTML });
  }
  function adopt(fresh, like) {
    fresh.setAttribute('data-eix-key', keyOf(like));
    fresh.setAttribute('data-eix-kind', 'text');
    fresh.setAttribute('data-eix-group', keyOf(like));
    fresh.classList.add('eix-unit');
    fresh.title = 'Click to edit';
    return fresh;
  }
  function make(sel, html) {
    var p = sel.split('.');
    var el = document.createElement(p[0]);
    if (p[1]) el.className = p[1];
    if (html !== undefined) el.innerHTML = html;
    return el;
  }
  function listItems(el) { return Array.prototype.map.call(el.querySelectorAll(':scope > li'), function (li) { return li.innerHTML; }); }
  function newTable() {
    var t = document.createElement('table');
    t.innerHTML = '<thead><tr><th>Heading</th><th>Heading</th><th>Heading</th></tr></thead><tbody><tr><td>Text</td><td>Text</td><td>Text</td></tr><tr><td>Text</td><td>Text</td><td>Text</td></tr></tbody>';
    return t;
  }

  function setStyle(sel) {
    var el = active;
    if (!el || !blockable(el) || el.tagName === 'LI' || el.tagName === 'TABLE') return;
    var tag = sel.split('.')[0];
    var fresh;
    var isList = el.tagName === 'UL' || el.tagName === 'OL';
    if (tag === 'ul' || tag === 'ol') {
      var items = isList ? listItems(el) : el.innerHTML.split(/<br\s*\/?>/i).filter(function (x) { return x.trim(); });
      fresh = make(sel);
      (items.length ? items : ['New item']).forEach(function (h) { fresh.appendChild(make('li', h)); });
    } else {
      fresh = make(sel, isList ? listItems(el).join('<br>') : el.innerHTML);
    }
    mark(el);
    adopt(fresh, el);
    el.replaceWith(fresh);
    active = null;
    changed(fresh);
    select(fresh);
  }

  function insertAfter(type) {
    var el = active;
    if (!el || !blockable(el)) return;
    var fresh;
    if (el.tagName === 'LI') fresh = make('li', 'New item');
    else if (type === 'table') fresh = newTable();
    else if (/^(ul|ol)/.test(type)) { fresh = make(type); fresh.appendChild(make('li', 'New item')); }
    else fresh = make(type, /^h/.test(type) ? 'New heading' : 'New paragraph');
    mark(el);
    adopt(fresh, el);
    el.after(fresh);
    changed(fresh);
    select(fresh);
    var r = document.createRange();
    r.selectNodeContents(fresh.querySelector('li, th, td') || fresh);
    var s = window.getSelection(); s.removeAllRanges(); s.addRange(r);
  }

  function removeActive() {
    var el = active;
    if (!el || !blockable(el)) return;
    var key = keyOf(el);
    mark(el);
    finish();
    el.remove();
    send({ type: 'block', key: key, html: groupHtml(key) });
    send({ type: 'deselected' });
  }

  // ---- tables ----
  function currentCell() {
    if (!active) return null;
    var s = window.getSelection();
    var n = s.rangeCount ? s.getRangeAt(0).startContainer : null;
    if ((!n || !active.contains(n)) && savedRange) n = savedRange.startContainer;
    while (n && n !== active) { if (n.nodeType === 1 && /^(TD|TH)$/.test(n.tagName)) return n; n = n.parentNode; }
    return null;
  }
  function tableOp(op, value) {
    if (!active || active.tagName !== 'TABLE') return;
    var t = active, cell = currentCell();
    if (op === 'borders') {
      // value: {style: none|solid|dashed|dotted|double, width: 1-6, color}
      t.style.borderCollapse = 'collapse';
      t.querySelectorAll('td, th').forEach(function (c) {
        if (value.style === 'none') c.style.border = 'none';
        else c.style.border = value.width + 'px ' + value.style + ' ' + value.color;
      });
      changed(t);
      return;
    }
    if (op === 'header') {
      var head = t.tHead;
      if (head) {
        var body = t.tBodies[0] || t.appendChild(document.createElement('tbody'));
        Array.prototype.slice.call(head.rows).reverse().forEach(function (r) {
          var nr = document.createElement('tr');
          Array.prototype.forEach.call(r.cells, function (c) { var x = make('td', c.innerHTML); x.style.cssText = c.style.cssText; nr.appendChild(x); });
          body.insertBefore(nr, body.firstChild);
        });
        head.remove();
      } else if (t.rows.length) {
        var first = t.rows[0], th = document.createElement('thead'), nr2 = document.createElement('tr');
        Array.prototype.forEach.call(first.cells, function (c) { var x = make('th', c.innerHTML); x.style.cssText = c.style.cssText; nr2.appendChild(x); });
        th.appendChild(nr2);
        first.remove();
        t.insertBefore(th, t.firstChild);
      }
      changed(t);
      return;
    }
    if (!cell) { send({ type: 'notice', text: 'Click inside a table cell first.' }); return; }
    var row = cell.parentNode, idx = cell.cellIndex;
    function blankLike(c, tag) { var x = make(tag || c.tagName.toLowerCase(), '&nbsp;'); x.style.border = c.style.border; return x; }
    if (op === 'cell-bg') {
      if (value) cell.style.backgroundColor = value; else cell.style.removeProperty('background-color');
    } else if (op === 'row-bg') {
      Array.prototype.forEach.call(row.cells, function (c) { if (value) c.style.backgroundColor = value; else c.style.removeProperty('background-color'); });
    } else if (op === 'row-above' || op === 'row-below') {
      var nr = document.createElement('tr');
      Array.prototype.forEach.call(row.cells, function (c) { nr.appendChild(blankLike(c)); });
      if (op === 'row-above') row.before(nr); else row.after(nr);
    } else if (op === 'col-left' || op === 'col-right') {
      Array.prototype.forEach.call(t.rows, function (r) {
        var ref = r.cells[Math.min(idx, r.cells.length - 1)];
        var c = ref ? blankLike(ref) : make(r.parentNode.tagName === 'THEAD' ? 'th' : 'td', '&nbsp;');
        if (!ref) r.appendChild(c); else if (op === 'col-left') ref.before(c); else ref.after(c);
      });
    } else if (op === 'row-del') {
      if (t.rows.length <= 1) { send({ type: 'notice', text: 'A table needs at least one row. Use Remove this section to delete the table.' }); return; }
      var sec = row.parentNode;
      row.remove();
      if (!sec.rows.length) sec.remove();
    } else if (op === 'col-del') {
      if (row.cells.length <= 1) { send({ type: 'notice', text: 'A table needs at least one column. Use Remove this section to delete the table.' }); return; }
      Array.prototype.forEach.call(t.rows, function (r) { if (r.cells[idx]) r.cells[idx].remove(); });
    }
    changed(t);
  }

  // ---- inline styles on selected words ----
  function rangeInActive() {
    var sel = window.getSelection();
    var r = sel.rangeCount ? sel.getRangeAt(0) : null;
    if (r && !r.collapsed && active.contains(r.commonAncestorContainer)) return r;
    if (savedRange && !savedRange.collapsed && active.contains(savedRange.commonAncestorContainer)) return savedRange;
    r = document.createRange();
    r.selectNodeContents(currentCell() || active);
    return r;
  }
  function unwrap(el) { while (el.firstChild) el.parentNode.insertBefore(el.firstChild, el); el.remove(); }
  function restyle(prop, value) {
    var r = rangeInActive();
    var span = document.createElement('span');
    span.style.setProperty(prop, value);
    span.appendChild(r.extractContents());
    span.querySelectorAll('span[style]').forEach(function (s) { s.style.removeProperty(prop); if (!s.getAttribute('style')) unwrap(s); });
    r.insertNode(span);
    active.querySelectorAll('span').forEach(function (s) { if (!s.textContent) s.remove(); });
    var keep = document.createRange();
    keep.selectNodeContents(span);
    var sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(keep);
    savedRange = keep;
  }
  function clearFormatting() {
    var r = rangeInActive();
    active.querySelectorAll('span, font, b, strong, i, em, u, s, mark, small, sup, sub').forEach(function (s) { if (r.intersectsNode(s)) unwrap(s); });
  }
  function uncolour() {
    var r = rangeInActive();
    active.querySelectorAll('span[style], font[color]').forEach(function (s) {
      if (!r.intersectsNode(s)) return;
      if (s.tagName === 'FONT') { unwrap(s); return; }
      s.style.removeProperty('color');
      if (!s.getAttribute('style')) unwrap(s);
    });
  }

  // ---- links inside text ----
  var currentLink = null;
  function linkAtSelection() {
    var s = window.getSelection();
    var n = s.rangeCount ? s.getRangeAt(0).startContainer : null;
    while (n && n !== active && n !== document) { if (n.nodeType === 1 && n.tagName === 'A') return n; n = n.parentNode; }
    return null;
  }
  function setBlank(a, blank) {
    if (blank) { a.setAttribute('target', '_blank'); a.setAttribute('rel', 'noopener'); }
    else { a.removeAttribute('target'); if (a.getAttribute('rel') === 'noopener') a.removeAttribute('rel'); }
  }
  function addLink(href, blank) {
    var r = rangeInActive();
    var a = document.createElement('a');
    a.setAttribute('href', href);
    setBlank(a, blank);
    var whole = r.toString() === active.textContent;
    if (!r.toString().trim() || (whole && savedRange && savedRange.collapsed)) {
      r = savedRange && active.contains(savedRange.startContainer) ? savedRange : r;
      r.collapse(false);
      a.textContent = href.replace(/^(mailto|tel):/, '');
    } else {
      a.appendChild(r.extractContents());
    }
    a.querySelectorAll('a').forEach(unwrap);
    r.insertNode(a);
    currentLink = a;
  }

  // Remember the selection when the person makes it (mouse or keyboard). Browsers can drop or
  // collapse it when the toolbar takes focus, so selectionchange alone is not reliable.
  function capture() {
    if (!active) return;
    var s = window.getSelection();
    if (s.rangeCount && active.contains(s.getRangeAt(0).commonAncestorContainer)) savedRange = s.getRangeAt(0).cloneRange();
    else return;
    var a = linkAtSelection();
    if (a !== currentLink) {
      currentLink = a;
      send(a ? { type: 'inlink', href: a.getAttribute('href') || '', blank: a.getAttribute('target') === '_blank' } : { type: 'inlink', none: true });
    }
  }
  document.addEventListener('mouseup', function () { setTimeout(capture, 0); }, true);
  document.addEventListener('keyup', capture, true);

  // ---- undo and redo: snapshots of the editable parts of the page, kept by id for the editor window ----
  var roots = [];
  document.querySelectorAll('[data-eix-key]').forEach(function (el) {
    var r = el.closest('header, main, footer') || document.body;
    if (roots.indexOf(r) < 0) roots.push(r);
  });
  roots = roots.filter(function (r) { return !roots.some(function (o) { return o !== r && o.contains(r); }); });
  var snaps = {}, snapN = 0, lastType = { el: null, t: 0 };
  function snap(id) { snaps[id] = roots.map(function (r) { return r.innerHTML; }); }
  function restore(id) {
    var html = snaps[id];
    if (!html) return;
    finish();
    currentLink = null;
    roots.forEach(function (r, i) { r.innerHTML = html[i]; });
    document.querySelectorAll('[contenteditable]').forEach(function (x) { x.removeAttribute('contenteditable'); });
    document.querySelectorAll('.eix-active, .eix-selected').forEach(function (x) { x.classList.remove('eix-active', 'eix-selected'); });
    delete snaps[id];
    lastType = { el: null, t: 0 };
  }
  // Typing is grouped like Word: a pause of more than 1.5 seconds, or moving to another part, starts a new undo step.
  function typingSnap(el, force) {
    var now = Date.now();
    if (!force && lastType.el === el && now - lastType.t < 1500) { lastType.t = now; return; }
    lastType = { el: el, t: now };
    var id = 't' + (++snapN);
    snap(id);
    send({ type: 'snapped', id: id });
  }
  document.addEventListener('beforeinput', function (e) {
    if (e.inputType === 'historyUndo' || e.inputType === 'historyRedo') {
      e.preventDefault();
      send({ type: e.inputType === 'historyUndo' ? 'key-undo' : 'key-redo' });
      return;
    }
    var u = unitOf(e.target);
    if (u) typingSnap(u, /^(insertFromPaste|insertFromDrop|deleteByCut)$/.test(e.inputType));
  }, true);
  document.addEventListener('keydown', function (e) {
    if (!(e.ctrlKey || e.metaKey) || e.altKey) return;
    var k = e.key.toLowerCase();
    if (k === 'z' || k === 'y') { e.preventDefault(); e.stopPropagation(); send({ type: (k === 'y' || e.shiftKey) ? 'key-redo' : 'key-undo' }); }
  }, true);

  // ---- setup and events ----
  document.querySelectorAll('[data-eix-key]').forEach(function (el) {
    if (el.getAttribute('data-eix-kind') === 'section') {
      el.classList.add('eix-section');
      el.setAttribute('title', 'Click an empty part to change this section\'s background');
      return;
    }
    el.classList.add('eix-unit');
    if (el.hasAttribute('data-eix-shared')) el.classList.add('eix-shared');
    el.setAttribute('title', el.hasAttribute('data-eix-shared') ? 'Click to edit (appears on every page)' : 'Click to edit');
  });

  // Never follow links or submit forms while editing.
  document.addEventListener('click', function (e) {
    var u = unitOf(e.target);
    if (e.target.closest && e.target.closest('a, button, form, summary, label')) e.preventDefault();
    if (u) { e.preventDefault(); select(u); } else { finish(); send({ type: 'deselected' }); }
  }, true);
  document.addEventListener('submit', function (e) { e.preventDefault(); }, true);
  document.addEventListener('dragover', function (e) { e.preventDefault(); }, true);
  document.addEventListener('drop', function (e) { e.preventDefault(); }, true);

  document.addEventListener('input', function (e) { var u = unitOf(e.target); if (u) changed(u); }, true);
  document.addEventListener('keydown', function (e) {
    if (!active) return;
    var multi = /^(UL|OL|TABLE)$/.test(active.tagName); // lists and tables use Enter as normal
    if (e.key === 'Enter' && !e.shiftKey && !multi) { e.preventDefault(); finish(); }
    else if (e.key === 'Enter' && e.shiftKey && !multi) { e.preventDefault(); typingSnap(active, true); document.execCommand('insertLineBreak'); changed(active); }
    else if (e.key === 'Escape') { finish(); }
    if (e.key === ' ' && /^(BUTTON|SUMMARY)$/.test(active.tagName)) { e.preventDefault(); document.execCommand('insertText', false, ' '); }
  }, true);
  document.addEventListener('paste', function (e) {
    if (!active) return;
    e.preventDefault();
    var text = (e.clipboardData || window.clipboardData).getData('text/plain');
    typingSnap(active, true);
    document.execCommand('insertText', false, /^(UL|OL|TABLE)$/.test(active.tagName) ? text : text.replace(/\s*\n\s*/g, ' '));
  }, true);

  window.addEventListener('message', function (e) {
    if (e.origin !== origin || e.source !== parentWin || !e.data || !e.data.eix) return;
    var d = e.data;
    var el = d.key ? document.querySelector('[data-eix-key="' + CSS.escape(d.key) + '"]') : active;
    if (d.type === 'cmd' && active) {
      active.focus();
      if (savedRange) { var s = window.getSelection(); s.removeAllRanges(); s.addRange(savedRange); }
      switch (d.cmd) {
        case 'bold': case 'italic': case 'underline': document.execCommand(d.cmd, false, null); break;
        case 'color': restyle('color', d.value); break;
        case 'font': restyle('font-family', d.value); break;
        case 'size': restyle('font-size', d.value); break;
        case 'uncolor': uncolour(); break;
        case 'clear': clearFormatting(); break;
        case 'link-add': addLink(d.href, d.blank); break;
        case 'link-edit': if (currentLink) { currentLink.setAttribute('href', d.href); setBlank(currentLink, d.blank); } break;
        case 'link-remove': if (currentLink) { unwrap(currentLink); currentLink = null; send({ type: 'inlink', none: true }); } break;
        case 'align':
          var cellA = active.tagName === 'TABLE' ? currentCell() : null;
          var target = cellA || active;
          if (!cellA && !blockable(active)) { send({ type: 'notice', text: 'This part can\'t be aligned on its own.' }); return; }
          if (!cellA) mark(active);
          target.style.textAlign = d.value === 'left' ? '' : d.value;
          if (!target.getAttribute('style')) target.removeAttribute('style');
          changed(active);
          return;
        case 'strikeThrough': case 'superscript': case 'subscript': document.execCommand(d.cmd, false, null); break;
        case 'list':
          if (!blockable(active) || active.tagName === 'TABLE' || active.tagName === 'LI') { send({ type: 'notice', text: 'Click a paragraph in the main part of the page to turn it into a list.' }); return; }
          setStyle(active.tagName.toLowerCase() === d.value ? 'p' : d.value);
          return;
        case 'style': setStyle(d.value); return;
        case 'insert': insertAfter(d.value); return;
        case 'remove': removeActive(); return;
        default: if (/^(row|col|header|borders|cell)/.test(d.cmd)) { tableOp(d.cmd, d.value); return; }
      }
      if (active) { capture(); changed(active); }
    } else if (d.type === 'set-href' && el) {
      if (d.value !== undefined) el.setAttribute('href', d.value);
      if (d.blank !== undefined) setBlank(el, d.blank);
    } else if (d.type === 'set-image' && el) {
      if (d.src !== undefined && d.src !== el.getAttribute('src')) {
        el.setAttribute('src', d.src);
        el.removeAttribute('srcset');
        var pic = el.parentNode;
        if (pic && pic.tagName === 'PICTURE') pic.querySelectorAll('source').forEach(function (x) { x.remove(); });
      }
      if (d.alt !== undefined) el.setAttribute('alt', d.alt);
      if (d.width !== undefined) {
        el.style.removeProperty('max-width');
        if (d.width === '') { el.style.removeProperty('width'); el.style.removeProperty('height'); }
        else { el.style.width = d.width + '%'; el.style.height = 'auto'; }
      }
    } else if (d.type === 'set-bg' && el) {
      if (d.value) el.style.backgroundColor = d.value; else el.style.removeProperty('background-color');
      if (!el.getAttribute('style')) el.removeAttribute('style');
    } else if (d.type === 'select-section' && el) {
      var sec = el.parentNode && el.parentNode.closest ? el.parentNode.closest('[data-eix-kind="section"]') : null;
      if (sec) select(sec); else send({ type: 'notice', text: 'This part is not inside a section with its own background.' });
    } else if (d.type === 'deselect') {
      finish();
    } else if (d.type === 'snap') {
      snap(d.id);
      lastType = { el: null, t: 0 };
    } else if (d.type === 'restore') {
      restore(d.id);
    } else if (d.type === 'forget') {
      delete snaps[d.id];
    }
  });

  send({ type: 'ready', count: document.querySelectorAll('[data-eix-key]').length });
})();
