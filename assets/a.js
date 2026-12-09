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
