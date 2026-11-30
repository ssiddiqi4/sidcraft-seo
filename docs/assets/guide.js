/* Sidcraft Search Boost Suite: User Guide behaviour. No external resources. */
(function () {
  'use strict';
  var $ = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
  var esc = function (s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };

  /* Mobile menu */
  var menu = $('.menu'), nav = $('#nav');
  if (menu && nav) { menu.addEventListener('click', function () { nav.classList.toggle('open'); }); }

  /* Image viewer */
  var lb = document.createElement('div'); lb.className = 'lb'; lb.innerHTML = '<img alt="">'; document.body.appendChild(lb);
  lb.addEventListener('click', function () { lb.classList.remove('open'); });
  $$('figure img').forEach(function (im) { im.addEventListener('click', function () { $('img', lb).src = im.src; $('img', lb).alt = im.alt; lb.classList.add('open'); }); });

  /* Copy buttons */
  $$('pre').forEach(function (pre) {
    var b = document.createElement('button'); b.className = 'copy'; b.type = 'button'; b.textContent = 'Copy';
    b.addEventListener('click', function () {
      var t = pre.querySelector('code').textContent;
      var done = function () { b.textContent = 'Copied'; setTimeout(function () { b.textContent = 'Copy'; }, 1400); };
      if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(t).then(done, done); }
    });
    pre.appendChild(b);
  });

  /* On-this-page list */
  var toc = $('#toc');
  if (toc) {
    var hs = $$('article h2');
    if (hs.length < 2) { toc.style.display = 'none'; } else {
      var html = '<h4>On this page</h4>';
      hs.forEach(function (h, i) { if (!h.id) { h.id = 'sec-' + (i + 1); } html += '<a href="#' + h.id + '">' + esc(h.textContent) + '</a>'; });
      toc.innerHTML = html;
      var links = $$('a', toc);
      var onScroll = function () {
        var cur = 0; hs.forEach(function (h, i) { if (h.getBoundingClientRect().top < 120) { cur = i; } });
        links.forEach(function (a, i) { a.classList.toggle('on', i === cur); });
      };
      window.addEventListener('scroll', onScroll, { passive: true }); onScroll();
    }
  }

  /* Search */
  var input = $('#q'), box = $('#results'), idx = window.GUIDE_INDEX || [];
  if (!input || !box) { return; }
  var sel = -1, items = [];
  var terms = function (q) { return q.toLowerCase().split(/[^a-z0-9]+/).filter(function (w) { return w.length > 1; }); };
  var mark = function (text, ts) {
    var out = esc(text);
    ts.forEach(function (t) { out = out.replace(new RegExp('(' + t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'ig'), '<mark>$1</mark>'); });
    return out;
  };
  var snippet = function (txt, ts) {
    var low = txt.toLowerCase(), at = -1;
    for (var i = 0; i < ts.length && at < 0; i++) { at = low.indexOf(ts[i]); }
    if (at < 0) { return txt.slice(0, 120); }
    var s = Math.max(0, at - 50);
    return (s ? '…' : '') + txt.slice(s, s + 150) + '…';
  };
  var run = function () {
    var q = input.value.trim(), ts = terms(q);
    if (!ts.length) { box.classList.remove('open'); box.innerHTML = ''; return; }
    var res = [];
    idx.forEach(function (e) {
      var title = e.t.toLowerCase(), head = (e.h || '').toLowerCase(), body = e.x.toLowerCase(), score = 0, ok = true;
      ts.forEach(function (t) {
        var s = 0;
        if (title.indexOf(t) > -1) { s += 12; }
        if (head.indexOf(t) > -1) { s += 6; }
        if (body.indexOf(t) > -1) { s += 2 + Math.min(4, body.split(t).length - 1); }
        if (!s) { ok = false; }
        score += s;
      });
      if (ok) { res.push({ e: e, s: score }); }
    });
    res.sort(function (a, b) { return b.s - a.s; });
    res = res.slice(0, 12);
    if (!res.length) { box.innerHTML = '<div class="none">No pages match “' + esc(q) + '”. Try a shorter or different word.</div>'; } else {
      box.innerHTML = res.map(function (r) {
        return '<a href="' + r.e.u + '"><b>' + mark(r.e.t, ts) + '</b><small>' + mark(snippet(r.e.x, ts), ts) + '</small></a>';
      }).join('');
    }
    items = $$('a', box); sel = -1; box.classList.add('open');
  };
  input.addEventListener('input', run);
  input.addEventListener('focus', run);
  input.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault(); if (!items.length) { return; }
      sel = (sel + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
      items.forEach(function (a, i) { a.classList.toggle('sel', i === sel); }); items[sel].scrollIntoView({ block: 'nearest' });
    } else if (e.key === 'Enter') { var t = items[sel] || items[0]; if (t) { window.location.href = t.getAttribute('href'); } }
    else if (e.key === 'Escape') { box.classList.remove('open'); input.blur(); }
  });
  document.addEventListener('click', function (e) { if (!box.contains(e.target) && e.target !== input) { box.classList.remove('open'); } });
  document.addEventListener('keydown', function (e) {
    if (e.key === '/' && document.activeElement !== input && !/INPUT|TEXTAREA/.test(document.activeElement.tagName)) { e.preventDefault(); input.focus(); }
  });
})();
