// Private analytics: one request per page, one when the page is left, one per click on a link or button.
(function () {
  var id = 0, start = Date.now(), hidden = 0, hiddenAt = 0, maxScroll = 0;
  function post(data, beacon) {
    var body = JSON.stringify(data);
    if (beacon && navigator.sendBeacon) { navigator.sendBeacon('/a.php', new Blob([body], { type: 'application/json' })); return null; }
    return fetch('/a.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: body, keepalive: true, credentials: 'same-origin' })
      .then(function (r) { return r.json(); }).catch(function () { return {}; });
  }
  function scrolled() {
    var h = document.documentElement, max = h.scrollHeight - h.clientHeight;
    maxScroll = Math.max(maxScroll, max > 0 ? Math.round(h.scrollTop * 100 / max) : 100);
  }
  function report(beacon) {
    if (!id) return;
    var visible = Date.now() - start - hidden - (hiddenAt ? Date.now() - hiddenAt : 0);
    post({ e: 'end', id: id, d: Math.round(visible / 1000), s: maxScroll }, beacon);
  }
  function finish() { report(true); }
  // The leave-page beacon is often lost (mobile Safari, fast navigations), so also report while open.
  var beats = 0, timer = setInterval(function () {
    if (document.visibilityState === 'visible') report(false);
    if (++beats >= 120) clearInterval(timer);
  }, 15000);
  post({ e: 'pv', u: location.pathname + location.search, r: document.referrer }).then(function (r) { if (r && r.id) id = r.id; });
  window.addEventListener('scroll', scrolled, { passive: true });
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'hidden') { hiddenAt = Date.now(); finish(); }
    else if (hiddenAt) { hidden += Date.now() - hiddenAt; hiddenAt = 0; }
  });
  window.addEventListener('pagehide', finish);
  document.addEventListener('click', function (ev) {
    var el = ev.target.closest && ev.target.closest('a, button, summary, [data-track]');
    if (!el || !id || el.closest('.vchat')) return;
    var label = el.getAttribute('data-track') || (el.innerText || el.getAttribute('aria-label') || el.title || '').trim().slice(0, 60);
    if (label) post({ e: 'click', id: id, l: label }, true);
  }, true);
  window.veiloTrack = function (label) { if (id) post({ e: 'click', id: id, l: label }, true); };
})();

// Tabs: [data-tabs] with buttons [data-tab=x] and panes [data-pane=x].
document.querySelectorAll('[data-tabs]').forEach(function (box) {
  box.querySelectorAll('[data-tab]').forEach(function (b) {
    b.addEventListener('click', function () {
      box.querySelectorAll('[data-tab]').forEach(function (x) { x.classList.toggle('on', x === b); });
      box.querySelectorAll('[data-pane]').forEach(function (p) { p.hidden = p.getAttribute('data-pane') !== b.getAttribute('data-tab'); });
    });
  });
});

// Code windows: tabs, light syntax colouring, Copy, and Run (plays back the sample output).
document.querySelectorAll('[data-codewin]').forEach(function (w) {
  var esc = function (t) { return t.replace(/[&<>]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]; }); };
  w.querySelectorAll('.cw-code code').forEach(function (c) {
    var src = c.textContent, out = '', re = /((?:^|(?<=\s))(?:#|\/\/)[^\n]*)|("(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'|`[^`]*`)|\b(import|from|const|let|await|async|with|as|def|return|package|func|if|err|nil|new|curl)\b|\b(\d+)\b|\b([A-Za-z_]\w*)(?=\()/g, last = 0, m;
    while ((m = re.exec(src))) {
      out += esc(src.slice(last, m.index));
      var cls = m[1] ? 'c' : m[2] ? 's' : m[3] ? 'k' : m[4] ? 'n' : 'f';
      out += '<span class="' + cls + '">' + esc(m[0]) + '</span>'; last = re.lastIndex;
    }
    c.innerHTML = out + esc(src.slice(last));
  });
  var tabs = w.querySelectorAll('[data-cw-tab]'), panes = w.querySelectorAll('[data-cw-pane]');
  var current = function () { return w.querySelector('[data-cw-pane]:not([hidden])'); };
  tabs.forEach(function (b) {
    b.addEventListener('click', function () {
      tabs.forEach(function (x) { x.classList.toggle('on', x === b); });
      panes.forEach(function (p) { p.hidden = p.getAttribute('data-cw-pane') !== b.getAttribute('data-cw-tab'); });
    });
  });
  var copy = w.querySelector('.cw-copy');
  copy.addEventListener('click', function () {
    navigator.clipboard.writeText(current().textContent).then(function () { copy.textContent = 'Copied ✓'; setTimeout(function () { copy.textContent = 'Copy'; }, 1500); });
  });
  var run = w.querySelector('.cw-run'), out = w.querySelector('.cw-out'), pre = out.querySelector('pre'), status = out.querySelector('.cw-status');
  var lines = JSON.parse(pre.getAttribute('data-lines') || '[]');
  run.addEventListener('click', function () {
    run.disabled = true; run.textContent = '● Running'; out.hidden = false; pre.innerHTML = '<span class="cw-cursor"></span>'; status.textContent = '';
    var t0 = performance.now(), i = 0;
    setTimeout(function next() {
      if (i >= lines.length) {
        pre.innerHTML = pre.innerHTML.replace('<span class="cw-cursor"></span>', '');
        status.textContent = '✓ ' + Math.round(performance.now() - t0) + ' ms';
        run.disabled = false; run.textContent = '▶ Run'; return;
      }
      var l = lines[i++], cls = /^\s*(✓|HTTP\/)/.test(l) ? 'ok' : /^\s*(\$|#)/.test(l) ? 'dim' : '';
      pre.innerHTML = pre.innerHTML.replace('<span class="cw-cursor"></span>', '') + (cls ? '<span class="' + cls + '">' + esc(l) + '</span>' : esc(l)) + '\n<span class="cw-cursor"></span>';
      setTimeout(next, i === 1 ? 650 : 70);
    }, 350);
  });
  // Play the hero demo once on its own, so visitors see the result without clicking.
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  if (w.closest('.hero')) setTimeout(function () { run.click(); }, 900);
  else if ('IntersectionObserver' in window) {
    // Elsewhere, play once the first time the window scrolls into view.
    var io = new IntersectionObserver(function (es) {
      if (es[0].isIntersecting) { io.disconnect(); setTimeout(function () { run.click(); }, 300); }
    }, { threshold: 0.6 });
    io.observe(w);
  }
});
