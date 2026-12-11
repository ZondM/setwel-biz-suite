/* "Ask us" chat button: AI sales assistant with hand-over to a person. Loaded on every page by app.js. */
(function () {
  'use strict';
  if (window.MDAskUs) return; window.MDAskUs = true;
  var API = '/api/chat.php', KEY = 'md-chat', KEY_CART = 'md-order';
  var store = {
    get: function (k, d) { try { var v = JSON.parse(localStorage.getItem(k)); return v === null ? d : v; } catch (e) { return d; } },
    set: function (k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* private mode */ } }
  };
  var S = (window.MD && window.MD.settings) || {};
  var waNum = String(S.whatsapp || '27747423962').replace(/\D/g, '').replace(/^0(\d{9})$/, '27$1');

  var css = '.aus-btn{position:fixed;right:14px;bottom:72px;z-index:45;display:flex;align-items:center;gap:7px;background:#073D6D;color:#fff;border:0;' +
    'padding:10px 16px 10px 12px;border-radius:99px;font:700 15px/1.2 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;box-shadow:0 4px 14px rgba(0,0,0,.25);cursor:pointer}' +
    '.aus-btn:hover{background:#052A4B}.aus-btn svg{flex:none}' +
    '.aus{position:fixed;z-index:1001;right:0;bottom:0;left:0;top:0;display:flex;flex-direction:column;background:#fff;color:#0B2540;font:15px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif}' +
    '@media(min-width:700px){.aus{left:auto;top:auto;right:18px;bottom:18px;width:390px;height:min(640px,calc(100vh - 36px));border-radius:14px;box-shadow:0 12px 40px rgba(0,0,0,.3);overflow:hidden}}' +
    '.aus[hidden]{display:none}' +
    '.aus__head{display:flex;align-items:center;gap:10px;padding:12px 14px;background:#073D6D;color:#fff}' +
    '.aus__head b{display:block;font-size:15px}.aus__head small{display:block;opacity:.85;font-size:12px}' +
    '.aus__dot{width:34px;height:34px;border-radius:50%;background:#0B8486;display:grid;place-items:center;font-weight:800;flex:none}' +
    '.aus__x{margin-left:auto;background:transparent;border:0;color:#fff;font-size:26px;line-height:1;cursor:pointer;padding:4px 8px}' +
    '.aus__log{flex:1;overflow-y:auto;padding:14px;background:#F4F7FA;display:flex;flex-direction:column;gap:8px}' +
    '.aus__m{max-width:86%;padding:9px 12px;border-radius:14px;white-space:pre-wrap;word-wrap:break-word;overflow-wrap:anywhere}' +
    '.aus__m--a{background:#fff;border:1px solid #D9E3EA;align-self:flex-start;border-bottom-left-radius:4px}' +
    '.aus__m--u{background:#0B8486;color:#fff;align-self:flex-end;border-bottom-right-radius:4px}' +
    '.aus__m--s{align-self:center;background:transparent;color:#5A6A78;font-size:13px;text-align:center}' +
    '.aus__m a{color:#076A6C}.aus__m--u a{color:#fff}' +
    '.aus__acts{display:flex;flex-direction:column;gap:6px;align-self:flex-start;max-width:86%}' +
    '.aus__act{display:block;text-align:center;padding:9px 12px;border-radius:10px;background:#0B8486;color:#fff!important;text-decoration:none;font-weight:700}' +
    '.aus__act--whatsapp{background:#157A3E}.aus__act--pdf,.aus__act--view{background:#fff;color:#073D6D!important;border:1px solid #073D6D}' +
    '.aus__chips{display:flex;flex-wrap:wrap;gap:6px}' +
    '.aus__chip{border:1px solid #0B8486;background:#fff;color:#076A6C;border-radius:99px;padding:6px 11px;font:600 13px/1.2 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;cursor:pointer}' +
    '.aus__typing{align-self:flex-start;color:#5A6A78;font-size:13px;padding:2px 4px}' +
    '.aus__form{display:flex;gap:8px;padding:10px;border-top:1px solid #D9E3EA;background:#fff}' +
    '.aus__form textarea{flex:1;resize:none;border:1px solid #B9C7D2;border-radius:10px;padding:9px 10px;font:16px/1.35 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;max-height:120px;min-height:42px}' +
    '.aus__form button{border:0;background:#073D6D;color:#fff;border-radius:10px;padding:0 14px;font-weight:700;cursor:pointer}' +
    '.aus__form button:disabled{opacity:.5}' +
    '.aus__foot{padding:6px 12px 10px;font-size:12px;color:#5A6A78;background:#fff;text-align:center}' +
    '.aus__foot button{background:none;border:0;color:#076A6C;font:700 12px system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;text-decoration:underline;cursor:pointer;padding:0}' +
    '.aus__hp{position:absolute;left:-9999px}' +
    '.aus__person{display:flex;flex-direction:column;gap:6px;background:#fff;border:1px solid #D9E3EA;border-radius:12px;padding:10px;align-self:stretch}' +
    '.aus__person input{border:1px solid #B9C7D2;border-radius:8px;padding:8px;font:16px system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif}' +
    '.aus__person button{border:0;background:#157A3E;color:#fff;border-radius:8px;padding:9px;font-weight:700;cursor:pointer}';
  var st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);

  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function fmt(t) {   // escape, then link URLs (shop links stay on this site)
    return esc(t).replace(/https?:\/\/[^\s<]+[^\s<.,;:!?)\]'"]/g, function (u) {
      var href = u.replace(/^https?:\/\/(www\.)?michealsdynamics\.co\.za/, '') || '/';
      var label = /\/product\//.test(href) ? 'View product' : u;
      var ext = href === u;
      return '<a href="' + href + '"' + (ext ? ' target="_blank" rel="noopener"' : '') + '>' + label + '</a>';
    });
  }

  var state = store.get(KEY, null) || { chat: null, token: null, log: [] };
  var btn = document.createElement('button');
  btn.className = 'aus-btn'; btn.type = 'button'; btn.setAttribute('aria-haspopup', 'dialog');
  btn.innerHTML = '<svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M4 3h16a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H9l-5 4v-4H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2zm3 6.5A1.5 1.5 0 1 0 7 12a1.5 1.5 0 0 0 0-2.5zm5 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm5 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3z"/></svg><span>Ask us</span>';
  document.body.appendChild(btn);

  var box = document.createElement('div');
  box.className = 'aus'; box.hidden = true; box.setAttribute('role', 'dialog'); box.setAttribute('aria-label', 'Ask us');
  box.innerHTML = '<div class="aus__head"><span class="aus__dot">MD</span><div><b>Ask us</b><small>Quotes, products, delivery &amp; payment</small></div>' +
    '<button class="aus__x" type="button" aria-label="Close">&times;</button></div>' +
    '<div class="aus__log" aria-live="polite"></div>' +
    '<form class="aus__form"><input class="aus__hp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">' +
    '<label class="sr" for="aus-in">Your message</label><textarea id="aus-in" rows="1" maxlength="2000" placeholder="Type your question…"></textarea>' +
    '<button type="submit">Send</button></form>' +
    '<div class="aus__foot">Automated assistant – it can make mistakes. <button type="button" data-person>Talk to a person</button></div>';
  document.body.appendChild(box);
  var log = box.querySelector('.aus__log'), form = box.querySelector('form'), input = box.querySelector('textarea'), send = form.querySelector('button[type=submit]');

  function add(kind, text, actions, save) {
    if (text) {
      var m = document.createElement('div');
      m.className = 'aus__m aus__m--' + kind;
      m.innerHTML = kind === 'u' ? esc(text) : fmt(text);
      log.appendChild(m);
    }
    if (actions && actions.length) {
      var a = document.createElement('div'); a.className = 'aus__acts';
      actions.forEach(function (x) {
        if (!/^(\/|https:\/\/wa\.me\/)/.test(x.url)) return;
        a.insertAdjacentHTML('beforeend', '<a class="aus__act aus__act--' + esc(x.type) + '" href="' + esc(x.url) + '"' + (/^https/.test(x.url) || x.type === 'pdf' ? ' target="_blank" rel="noopener"' : '') + '>' + esc(x.label) + '</a>');
      });
      log.appendChild(a);
    }
    if (save !== false) { state.log.push([kind, text || '', actions || []]); state.log = state.log.slice(-60); store.set(KEY, state); }
    log.scrollTop = log.scrollHeight;
  }

  function welcome() {
    add('a', 'Hi! I can help you find products, check prices and delivery, and prepare your official quote so you can pay online or by EFT. What do you need today?', null, false);
    var chips = document.createElement('div'); chips.className = 'aus__chips';
    var cart = store.get(KEY_CART, []);
    var opts = (cart.length ? ['Quote for my order list (' + cart.length + ' item' + (cart.length > 1 ? 's' : '') + ')'] : []).concat(['Find a product', 'Delivery & payment', 'Talk to a person']);
    opts.forEach(function (o) { chips.insertAdjacentHTML('beforeend', '<button type="button" class="aus__chip">' + esc(o) + '</button>'); });
    chips.addEventListener('click', function (e) {
      var b = e.target.closest('.aus__chip'); if (!b) return;
      chips.remove();
      if (b.textContent === 'Talk to a person') return person();
      if (b.textContent === 'Find a product') { input.value = 'I am looking for '; input.focus(); return; }
      ask(/^Quote/.test(b.textContent) ? 'Please prepare a quote for the items in my order list.' : 'How do delivery and payment work?');
    });
    log.appendChild(chips);
  }

  function render() {
    log.innerHTML = '';
    if (!state.log.length) return welcome();
    add('s', 'Earlier in this chat', null, false);
    state.log.forEach(function (m) { add(m[0], m[1], m[2], false); });
  }

  var busy = false;
  function post(body, done) {
    var xhr = new XMLHttpRequest();
    xhr.open('POST', API); xhr.setRequestHeader('Content-Type', 'application/json'); xhr.timeout = 120000;
    xhr.onload = function () { var r = null; try { r = JSON.parse(xhr.responseText); } catch (e) { /* not JSON */ } done(r); };
    xhr.onerror = xhr.ontimeout = function () { done(null); };
    body.chat = state.chat; body.token = state.token; body.page = location.pathname;
    body.website = form.website.value;
    xhr.send(JSON.stringify(body));
  }
  function result(r) {
    if (r && r.chat) { state.chat = r.chat; state.token = r.token; store.set(KEY, state); }
    if (!r) add('a', 'Sorry, I could not connect. Please check your internet, or tap WhatsApp to talk to a person.', [{ type: 'whatsapp', label: 'Chat with a person on WhatsApp', url: 'https://wa.me/' + waNum }]);
    else add('a', r.reply || r.error || '', r.actions);
  }
  function ask(text) {
    text = String(text || '').trim();
    if (!text || busy) return;
    busy = true; send.disabled = true;
    var c = log.querySelector('.aus__chips'); if (c) c.remove();
    add('u', text);
    var t = document.createElement('div'); t.className = 'aus__typing'; t.textContent = 'Typing…'; log.appendChild(t); log.scrollTop = log.scrollHeight;
    var cart = store.get(KEY_CART, []).map(function (l) { return { slug: l.slug, qty: l.qty, name: l.name }; });
    post({ message: text, cart: cart }, function (r) { t.remove(); busy = false; send.disabled = false; result(r); input.focus(); });
  }

  function person() {
    if (log.querySelector('.aus__person')) return;
    var p = document.createElement('form'); p.className = 'aus__person';
    p.innerHTML = '<b>Talk to a person</b><span class="small">Leave your number or email and we\'ll contact you, or tap WhatsApp after sending.</span>' +
      '<label class="sr" for="aus-pn">Your name</label><input id="aus-pn" name="name" placeholder="Your name" maxlength="100" autocomplete="name">' +
      '<label class="sr" for="aus-pc">Phone or email</label><input id="aus-pc" name="contact" placeholder="Phone or email" maxlength="160" autocomplete="tel">' +
      '<button type="submit">Ask a person to help me</button>';
    p.addEventListener('submit', function (e) {
      e.preventDefault(); if (busy) return; busy = true;
      var name = p.name.value.trim(), contact = p.contact.value.trim();
      p.remove();
      add('u', 'I would like to talk to a person.' + (contact ? ' (' + contact + ')' : ''));
      post({ human: true, name: name, contact: contact, message: '' }, function (r) { busy = false; result(r); });
    });
    log.appendChild(p); log.scrollTop = log.scrollHeight;
    p.name.focus();
  }

  function open() {
    render(); box.hidden = false; btn.hidden = true;
    document.documentElement.style.overflow = window.innerWidth < 700 ? 'hidden' : '';
    setTimeout(function () { input.focus(); }, 50);
  }
  function close() { box.hidden = true; btn.hidden = false; document.documentElement.style.overflow = ''; btn.focus(); }

  btn.addEventListener('click', open);
  box.querySelector('.aus__x').addEventListener('click', close);
  box.querySelector('[data-person]').addEventListener('click', person);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !box.hidden) close(); });
  form.addEventListener('submit', function (e) { e.preventDefault(); var v = input.value; input.value = ''; input.style.height = ''; ask(v); });
  input.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit')); } });
  input.addEventListener('input', function () { input.style.height = ''; input.style.height = Math.min(input.scrollHeight, 120) + 'px'; });
  document.addEventListener('click', function (e) { var a = e.target.closest && e.target.closest('[data-askus]'); if (a) { e.preventDefault(); open(); } });
  if (/[?&]ask=1\b/.test(location.search)) open();
})();
