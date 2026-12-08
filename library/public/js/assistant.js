/* ISET Library — shared AI helpers + floating chat assistant (role-based on the server). */
(function () {
  const cfg = document.getElementById('lib-ai-config');
  if (!cfg) return;
  const CSRF = cfg.dataset.csrf, CHAT_URL = cfg.dataset.chat, BOOK_URL = cfg.dataset.book, UID = cfg.dataset.uid;
  // Conversations are stored per user, and anything left by another account in this tab is dropped.
  if (sessionStorage.getItem('lib-ai-uid') !== UID) {
    Object.keys(sessionStorage).filter(k => k.startsWith('lib-ai')).forEach(k => sessionStorage.removeItem(k));
    sessionStorage.setItem('lib-ai-uid', UID);
  }

  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const inline = s => s
    .replace(/\[([^\]]+)\]\(#(?:book-?)?(\d+)\)/g, (m, t, id) => `<a class="book-link" href="${BOOK_URL.replace(/0$/, id)}"><i class="bi bi-book"></i> ${t}</a>`)
    .replace(/\[([^\]]+)\]\([^)]*\)/g, '<b>$1</b>') // any other link: never trust model URLs
    .replace(/\*\*(.+?)\*\*/g, '<b>$1</b>')
    .replace(/(^|[^*])\*([^*\n]+)\*/g, '$1<i>$2</i>')
    .replace(/`([^`]+)`/g, '<code>$1</code>');
  /** Small, safe Markdown: text is escaped first, then a few patterns are turned into tags. */
  const md = text => {
    const lines = esc(text).split('\n'); let html = '', list = null;
    const close = () => { if (list) { html += `</${list}>`; list = null; } };
    let code = null;
    for (const raw of lines) {
      const l = raw.trimEnd();
      if (/^\s*```/.test(l)) { if (code === null) { close(); code = []; } else { html += `<pre><code>${code.join('\n')}</code></pre>`; code = null; } continue; }
      if (code !== null) { code.push(raw); continue; }
      let m;
      if ((m = l.match(/^\s*[-*•]\s+(.*)/))) { if (list !== 'ul') { close(); html += '<ul>'; list = 'ul'; } html += `<li>${inline(m[1])}</li>`; }
      else if ((m = l.match(/^\s*\d+[.)]\s+(.*)/))) { if (list !== 'ol') { close(); html += '<ol>'; list = 'ol'; } html += `<li>${inline(m[1])}</li>`; }
      else if ((m = l.match(/^#{1,4}\s+(.*)/))) { close(); html += `<p class="md-h">${inline(m[1])}</p>`; }
      else { close(); if (l.trim()) html += `<p>${inline(l)}</p>`; }
    }
    close();
    if (code !== null) html += `<pre><code>${code.join('\n')}</code></pre>`;
    return html;
  };
  async function post(url, body) {
    const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF }, body: JSON.stringify(body || {}) });
    let j = {}; try { j = await r.json(); } catch (e) { /* non-JSON error page */ }
    if (!r.ok) throw new Error(j.error || 'Something went wrong (' + r.status + '). Please try again.');
    return j;
  }
  const thinking = '<span class="thinking" aria-label="Thinking"><i></i><i></i><i></i></span>';
  window.LibAI = { esc, md, post, thinking, CHAT_URL, BOOK_URL: id => BOOK_URL.replace(/0$/, id) };

  /* ---------- Reusable chat controller ---------- */
  window.LibAI.chat = function (log, form, storeKey) {
    let history = [];
    try { history = JSON.parse(sessionStorage.getItem(storeKey) || '[]'); } catch (e) { history = []; }
    const add = (role, html) => { const d = document.createElement('div'); d.className = 'msg ' + (role === 'user' ? 'u' : 'a'); d.innerHTML = html; log.appendChild(d); log.scrollTop = log.scrollHeight; return d; };
    history.forEach(h => add(h.role, h.role === 'user' ? esc(h.content) : md(h.content)));
    const input = form.querySelector('textarea,input');
    let busy = false;
    async function send(q) {
      q = (q || '').trim(); if (!q || busy) return;
      busy = true; form.querySelector('button[type=submit]').disabled = true;
      add('user', esc(q)); input.value = ''; input.style.height = '';
      const pending = add('assistant', thinking);
      try {
        const r = await post(CHAT_URL, { message: q, history });
        history.push({ role: 'user', content: q }, { role: 'assistant', content: r.answer });
        history = history.slice(-16);
        sessionStorage.setItem(storeKey, JSON.stringify(history));
        pending.innerHTML = md(r.answer);
      } catch (err) { pending.classList.add('err'); pending.innerHTML = '<i class="bi bi-exclamation-triangle"></i> ' + esc(err.message); }
      log.scrollTop = log.scrollHeight; busy = false; form.querySelector('button[type=submit]').disabled = false; input.focus();
    }
    form.addEventListener('submit', e => { e.preventDefault(); send(input.value); });
    input.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey && input.tagName === 'TEXTAREA') { e.preventDefault(); send(input.value); } });
    input.addEventListener('input', () => { if (input.tagName === 'TEXTAREA') { input.style.height = 'auto'; input.style.height = Math.min(input.scrollHeight, 120) + 'px'; } });
    return { send, clear() { history = []; sessionStorage.removeItem(storeKey); log.querySelectorAll('.msg:not(.welcome)').forEach(m => m.remove()); }, get count() { return history.length; } };
  };

  /* ---------- Floating bubble ---------- */
  const fab = document.getElementById('ai-fab'), win = document.getElementById('ai-window');
  if (!fab || !win) return;
  const log = win.querySelector('.ai-log'), form = win.querySelector('form');
  const chat = window.LibAI.chat(log, form, 'lib-ai-bubble');
  const sugg = win.querySelector('.ai-suggest');
  const syncSuggest = () => { sugg.hidden = chat.count > 0; };
  syncSuggest();
  const open = v => {
    win.classList.toggle('open', v); fab.classList.toggle('open', v);
    fab.setAttribute('aria-expanded', v); win.setAttribute('aria-hidden', !v);
    if (v) { setTimeout(() => form.querySelector('textarea').focus(), 120); log.scrollTop = log.scrollHeight; sessionStorage.setItem('lib-ai-open', '1'); }
    else { sessionStorage.removeItem('lib-ai-open'); fab.focus(); }
  };
  fab.addEventListener('click', () => open(!win.classList.contains('open')));
  win.querySelector('[data-close]').addEventListener('click', () => open(false));
  win.querySelector('[data-clear]').addEventListener('click', () => { chat.clear(); syncSuggest(); });
  sugg.querySelectorAll('button').forEach(b => b.addEventListener('click', () => { chat.send(b.textContent); sugg.hidden = true; }));
  form.addEventListener('submit', () => { sugg.hidden = true; });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && win.classList.contains('open')) open(false); });
  if (sessionStorage.getItem('lib-ai-open')) open(true);
})();
