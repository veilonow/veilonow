// Chat assistant widget. The conversation is kept for this browser tab only (sessionStorage).
(function () {
  var cfg = document.currentScript.dataset, KEY = 'veilo_chat';
  var state = { t: '', msgs: [], open: false };
  try { state = Object.assign(state, JSON.parse(sessionStorage.getItem(KEY) || '{}')); } catch (e) {}
  function save() { try { sessionStorage.setItem(KEY, JSON.stringify(state)); } catch (e) {} }

  function esc(s) { return s.replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function md(s) {
    return esc(s)
      .replace(/\[([^\]]{1,80})\]\(((?:\/|https?:\/\/)[^\s)]*)\)/g, function (m, text, url) {
        var a = document.createElement('a'); a.href = url.replace(/&amp;/g, '&');
        var own = a.host === location.host;
        return '<a href="' + (own ? a.pathname + a.search + a.hash : esc(a.href)) + '"' + (own ? '' : ' target="_blank" rel="noopener nofollow"') + '>' + text + '</a>';
      })
      .replace(/\*\*([^*]+)\*\*/g, '<b>$1</b>')
      .replace(/\n/g, '<br>');
  }

  var root = document.createElement('div');
  root.className = 'vchat';
  root.innerHTML =
    '<button class="vchat-fab" type="button" aria-label="Chat with us"><svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20.5l1.4-5.1A8 8 0 1 1 21 12z"/></svg></button>' +
    '<div class="vchat-panel" role="dialog" aria-label="Chat">' +
      '<div class="vchat-head"><div><b></b><span>AI assistant · usually instant</span></div><button type="button" class="vchat-x" aria-label="Close">×</button></div>' +
      '<div class="vchat-log" aria-live="polite"></div>' +
      '<div class="vchat-chips"></div>' +
      '<form class="vchat-form"><input type="text" maxlength="600" placeholder="Ask anything…" aria-label="Your message"><button type="submit" aria-label="Send">➤</button></form>' +
      '<div class="vchat-note">AI answers can be wrong. Chats are kept 30 days. <a href="/privacy.php">Privacy</a></div>' +
    '</div>';
  document.body.appendChild(root);
  var panel = root.querySelector('.vchat-panel'), log = root.querySelector('.vchat-log'),
      form = root.querySelector('.vchat-form'), input = form.querySelector('input'), chips = root.querySelector('.vchat-chips');
  root.querySelector('.vchat-head b').textContent = cfg.name;

  function bubble(role, text) {
    var d = document.createElement('div'); d.className = 'vchat-msg ' + role; d.innerHTML = md(text); log.appendChild(d); log.scrollTop = log.scrollHeight; return d;
  }
  function render() {
    log.innerHTML = ''; bubble('assistant', cfg.welcome);
    state.msgs.forEach(function (m) { bubble(m.r, m.c); });
    chips.style.display = state.msgs.length ? 'none' : '';
  }
  ['What is an antidetect browser?', 'Browser, proxies or a bundle?', 'How does the free trial work?', 'How do I pay?'].forEach(function (q) {
    var b = document.createElement('button'); b.type = 'button'; b.textContent = q; b.onclick = function () { send(q); }; chips.appendChild(b);
  });
  function setOpen(open) {
    state.open = open; save(); root.classList.toggle('open', open);
    if (open) { render(); setTimeout(function () { input.focus(); }, 50); if (window.veiloTrack) window.veiloTrack('Opened chat'); }
  }
  var busy = false;
  function send(text) {
    text = (text || '').trim(); if (!text || busy) return;
    busy = true; input.value = ''; chips.style.display = 'none';
    state.msgs.push({ r: 'user', c: text }); save(); bubble('user', text);
    var typing = bubble('assistant typing', ''); typing.innerHTML = '<i></i><i></i><i></i>';
    fetch('/chat-api.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, credentials: 'same-origin',
      body: JSON.stringify({ t: state.t, m: text, p: location.pathname }) })
      .then(function (r) { return r.json(); })
      .then(function (r) { typing.remove(); if (r.t) state.t = r.t; var reply = r.reply || 'Sorry, something went wrong. Please try again.'; state.msgs.push({ r: 'assistant', c: reply }); save(); bubble('assistant', reply); })
      .catch(function () { typing.remove(); bubble('assistant', 'I can’t connect right now. Please try again in a moment.'); })
      .then(function () { busy = false; });
  }
  root.querySelector('.vchat-fab').onclick = function () { setOpen(!root.classList.contains('open')); };
  root.querySelector('.vchat-x').onclick = function () { setOpen(false); };
  form.onsubmit = function (e) { e.preventDefault(); send(input.value); };
  if (state.open) setOpen(true);

  // Greets the visitor once per tab session; costs no AI quota until they actually write.
  var delay = parseInt(cfg.greetDelay || '0', 10);
  if (delay > 0 && !state.open && !state.greeted && !state.msgs.length) {
    setTimeout(function () {
      if (state.open || state.greeted) return;
      state.greeted = true; save();
      if (cfg.greetMode === 'open' && window.matchMedia('(min-width: 821px)').matches) { setOpen(true); if (window.veiloTrack) window.veiloTrack('Chat opened by itself'); return; }
      var tip = document.createElement('div');
      tip.className = 'vchat-greet';
      tip.innerHTML = '<button type="button" class="vchat-greet-x" aria-label="Dismiss">×</button><p></p><div class="vchat-greet-chips"></div>';
      tip.querySelector('p').textContent = cfg.greet;
      (cfg.greetChips || '').split('|').filter(Boolean).forEach(function (q) {
        var b = document.createElement('button'); b.type = 'button'; b.textContent = q;
        b.onclick = function (e) { e.stopPropagation(); tip.remove(); setOpen(true); send(q); if (window.veiloTrack) window.veiloTrack('Chat greeting: ' + q); };
        tip.querySelector('.vchat-greet-chips').appendChild(b);
      });
      tip.onclick = function () { tip.remove(); setOpen(true); if (window.veiloTrack) window.veiloTrack('Chat greeting opened'); };
      tip.querySelector('.vchat-greet-x').onclick = function (e) { e.stopPropagation(); tip.remove(); };
      root.appendChild(tip);
      requestAnimationFrame(function () { tip.classList.add('in'); });
    }, delay * 1000);
  }
})();
