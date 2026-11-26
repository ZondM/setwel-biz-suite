/* Micheals Dynamics — Order Assistant.
   Asks the customer for their details one step at a time, then creates a PDF quote on the server
   (prices are always checked there), with online payment and an automatic invoice once paid. */
(function () {
  'use strict';
  var S = (window.MD && window.MD.settings) || {};
  var KEY_CART = 'md-order', KEY_ME = 'md-customer';
  var store = {
    get: function (k, d) { try { var v = JSON.parse(localStorage.getItem(k)); return v === null ? d : v; } catch (e) { return d; } },
    set: function (k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* private mode */ } }
  };
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function money(n) { var p = (Math.round(n * 100) / 100).toFixed(2).split('.'); return 'R' + p[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',') + '.' + p[1]; }

  var css = '.mda{position:fixed;inset:0;z-index:1000;background:rgba(10,25,35,.55);display:flex;align-items:flex-end;justify-content:center}' +
    '@media(min-width:700px){.mda{align-items:center}}' +
    '.mda__box{background:#fff;width:100%;max-width:520px;max-height:92vh;display:flex;flex-direction:column;border-radius:16px 16px 0 0;box-shadow:0 10px 40px rgba(0,0,0,.3)}' +
    '@media(min-width:700px){.mda__box{border-radius:16px}}' +
    '.mda__head{display:flex;align-items:center;gap:10px;padding:14px 16px;background:#073D6D;color:#fff;border-radius:16px 16px 0 0}' +
    '.mda__head b{flex:1}.mda__x{background:none;border:0;color:#fff;font-size:26px;line-height:1;cursor:pointer;padding:0 4px}' +
    '.mda__dot{width:34px;height:34px;border-radius:50%;background:#0B6E78;display:grid;place-items:center;font-weight:800}' +
    '.mda__log{flex:1;overflow-y:auto;padding:14px;display:flex;flex-direction:column;gap:8px;background:#F4F7F8}' +
    '.mda__m{max-width:86%;padding:9px 12px;border-radius:14px;font-size:15px;line-height:1.45}' +
    '.mda__m--bot{background:#fff;border:1px solid #DCE4E6;align-self:flex-start;border-bottom-left-radius:4px}' +
    '.mda__m--me{background:#0B6E78;color:#fff;align-self:flex-end;border-bottom-right-radius:4px}' +
    '.mda__in{padding:12px;border-top:1px solid #DCE4E6;display:flex;flex-direction:column;gap:8px}' +
    '.mda__row{display:flex;gap:8px}.mda__row input,.mda__row textarea{flex:1;min-width:0;font:inherit;font-size:16px;padding:10px 12px;border:1px solid #9AABB0;border-radius:10px}' +
    '.mda__b{font:inherit;font-weight:700;border:0;border-radius:10px;padding:11px 16px;cursor:pointer;background:#0B6E78;color:#fff;text-decoration:none;text-align:center;display:inline-block}' +
    '.mda__b--ghost{background:#fff;color:#0B6E78;border:2px solid #0B6E78}.mda__b--wa{background:#157A3E}' +
    '.mda__chips{display:flex;flex-wrap:wrap;gap:8px}.mda__err{color:#B42318;font-size:14px}' +
    '.mda__sum{background:#fff;border:1px solid #DCE4E6;border-radius:12px;padding:10px 12px;font-size:14px;align-self:stretch}' +
    '.mda__sum dt{color:#5A6A70;font-size:12px}.mda__sum dd{margin:0 0 6px;font-weight:600}' +
    '.mda__check{display:flex;gap:8px;align-items:flex-start;font-size:14px}.mda__check input{width:20px;height:20px;margin-top:2px}' +
    '.mda__total{font-size:22px;font-weight:800;color:#0B6E78}';

  var root, log, input, data, step;

  function cartItems() {
    return store.get(KEY_CART, []).filter(function (l) { return l && l.slug && Number(l.qty) > 0; })
      .map(function (l) { return { slug: l.slug, qty: Number(l.qty), name: l.name, price: l.price }; });
  }

  function say(html, who) {
    var m = document.createElement('div');
    m.className = 'mda__m mda__m--' + (who || 'bot');
    m.innerHTML = html;
    log.appendChild(m);
    log.scrollTop = log.scrollHeight;
    return m;
  }

  /* The questions, in order. */
  var STEPS = [
    { key: 'name', q: 'What is your <b>full name</b>?', type: 'text', auto: 'name', check: function (v) { return v.length >= 2 || 'Please enter your name.'; } },
    { key: 'organisation', q: 'Which <b>practice, clinic or organisation</b> is this for? (Tap Skip if it\'s for yourself.)', type: 'text', auto: 'organization', optional: true },
    { key: 'phone', q: 'Your <b>cellphone / WhatsApp number</b>?', type: 'tel', auto: 'tel', check: function (v) { return v.replace(/\D/g, '').length >= 9 || 'Please enter a valid phone number.'; } },
    { key: 'email', q: 'Your <b>email address</b>? Your PDF quote and invoice are sent there.', type: 'email', auto: 'email', check: function (v) { return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v) || 'Please check the email address.'; } },
    { key: 'method', q: 'Should we <b>deliver</b> or will you <b>collect</b>?', choices: [['deliver', 'Deliver to me'], ['collect', 'I\'ll collect in Khayelitsha (free)']] },
    { key: 'address', q: 'Your <b>street address</b> for delivery?', type: 'text', auto: 'street-address', when: function () { return data.method === 'deliver'; }, check: function (v) { return v.length >= 4 || 'Please enter the street address.'; } },
    { key: 'city', q: '<b>Suburb and city</b>?', type: 'text', auto: 'address-level2', when: function () { return data.method === 'deliver'; }, check: function (v) { return v.length >= 2 || 'Please enter the suburb and city.'; } },
    { key: 'postal_code', q: 'And the <b>postal code</b>? (4 digits)', type: 'tel', auto: 'postal-code', when: function () { return data.method === 'deliver'; }, check: function (v) { return /^\d{4}$/.test(v) || 'Please enter a 4-digit postal code.'; } },
    { key: 'notes', q: 'Anything we should know? (delivery instructions, order number…) Tap Skip if not.', type: 'textarea', optional: true }
  ];
  if (S.allow_collection === false) STEPS[4].choices = [['deliver', 'Deliver to me']];

  function ask() {
    while (step < STEPS.length && STEPS[step].when && !STEPS[step].when()) step++;
    if (step >= STEPS.length) return confirmStep();
    var st = STEPS[step];
    say(st.q);
    if (st.choices) {
      input.innerHTML = '<div class="mda__chips">' + st.choices.map(function (c) { return '<button type="button" class="mda__b mda__b--ghost" data-v="' + c[0] + '">' + esc(c[1]) + '</button>'; }).join('') + '</div>';
      input.querySelectorAll('[data-v]').forEach(function (b) {
        b.addEventListener('click', function () { answer(b.getAttribute('data-v'), b.textContent); });
      });
      return;
    }
    var field = st.type === 'textarea'
      ? '<textarea rows="2" maxlength="1000" aria-label="Your answer"></textarea>'
      : '<input type="' + st.type + '" autocomplete="' + (st.auto || 'off') + '" maxlength="200" aria-label="Your answer"' + (st.key === 'postal_code' ? ' inputmode="numeric" maxlength="4"' : '') + '>';
    input.innerHTML = '<form class="mda__row" novalidate>' + field + '<button class="mda__b">Next</button></form>' +
      (st.optional ? '<button type="button" class="mda__b mda__b--ghost" data-skip>Skip</button>' : '') + '<div class="mda__err" role="alert"></div>';
    var f = input.querySelector('form'), el = f.querySelector('input,textarea');
    if (data[st.key]) el.value = data[st.key];
    el.focus();
    f.addEventListener('submit', function (ev) {
      ev.preventDefault();
      var v = el.value.trim();
      if (!v && st.optional) return answer('', 'Skipped');
      var ok = st.check ? st.check(v) : true;
      if (ok !== true) { input.querySelector('.mda__err').textContent = ok; return; }
      answer(v, v);
    });
    var sk = input.querySelector('[data-skip]');
    if (sk) sk.addEventListener('click', function () { answer('', 'Skipped'); });
  }
  function answer(value, shown) {
    data[STEPS[step].key] = value;
    say(esc(shown), 'me');
    step++;
    ask();
  }

  function confirmStep() {
    var items = cartItems();
    var rows = [['Name', data.name], ['Organisation', data.organisation], ['Phone', data.phone], ['Email', data.email],
      ['Delivery', data.method === 'collect' ? 'Collect in Khayelitsha' : data.address + ', ' + data.city + ', ' + data.postal_code], ['Notes', data.notes]]
      .filter(function (r) { return r[1]; });
    say('Please check your details:');
    var sum = say('<dl>' + rows.map(function (r) { return '<dt>' + esc(r[0]) + '</dt><dd>' + esc(r[1]) + '</dd>'; }).join('') +
      '<dt>Products</dt><dd>' + items.length + ' line' + (items.length === 1 ? '' : 's') + ' from your order list</dd></dl>');
    sum.className = 'mda__sum';
    input.innerHTML = '<label class="mda__check"><input type="checkbox" id="mda-ok"> <span>I agree to the <a href="/terms/" target="_blank">Terms</a> and that my details are used to prepare this quote (<a href="/privacy-policy/" target="_blank">Privacy Policy</a>).</span></label>' +
      '<input type="text" name="website" tabindex="-1" autocomplete="off" style="position:absolute;left:-9999px" aria-hidden="true">' +
      '<div class="mda__chips"><button type="button" class="mda__b" data-go>Create my quote</button><button type="button" class="mda__b mda__b--ghost" data-edit>Change details</button></div><div class="mda__err" role="alert"></div>';
    input.querySelector('[data-edit]').addEventListener('click', function () { step = 0; say('No problem — let\'s go through it again. Your previous answers are filled in.'); ask(); });
    input.querySelector('[data-go]').addEventListener('click', function () {
      if (!input.querySelector('#mda-ok').checked) { input.querySelector('.mda__err').textContent = 'Please tick the box to agree.'; return; }
      submit(this);
    });
  }

  function submit(btn) {
    btn.disabled = true; btn.textContent = 'Preparing your quote…';
    var payload = {
      items: cartItems(), method: data.method, consent: true, website: (input.querySelector('[name=website]') || {}).value || '',
      customer: { name: data.name, organisation: data.organisation || '', phone: data.phone, email: data.email, address: data.address || '', city: data.city || '', postal_code: data.postal_code || '', notes: data.notes || '' }
    };
    fetch('/api/quote.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })
      .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (res) {
        if (!res.ok || !res.j.id) throw new Error(res.j.error || 'error');
        store.set(KEY_ME, data);
        done(res.j);
      })
      .catch(function (e) {
        btn.disabled = false; btn.textContent = 'Try again';
        input.querySelector('.mda__err').textContent = (e && e.message && e.message !== 'error' ? e.message : 'Sorry, something went wrong.') + ' You can also WhatsApp us on ' + (S.phone_1 || '') + '.';
      });
  }

  function done(q) {
    var skipped = (q.skipped || []).map(function (s) { return esc(s.name) + ' (' + esc(s.why) + ')'; }).join(', ');
    say('✅ Your quote <b>' + esc(q.id) + '</b> is ready and has been emailed to <b>' + esc(data.email) + '</b>.' +
      (skipped ? '<br><small>Not included: ' + skipped + '. Contact us if you need these.</small>' : ''));
    if (q.total !== null) {
      say('Total: <span class="mda__total">' + money(q.total) + '</span><br><small>' + esc(q.delivery_label) + ' · valid until ' + esc(q.valid_until) + ' · no VAT charged</small>');
    } else {
      say('Products: <b>' + money(q.goods) + '</b>. We\'ll confirm the <b>delivery cost</b> for your area and email you a payment link — usually within one business day.');
    }
    input.innerHTML = '<div class="mda__chips">' +
      (q.pay ? '<a class="mda__b" href="' + esc(q.pay) + '">Pay now — card or instant EFT</a>' : '') +
      '<a class="mda__b mda__b--ghost" href="' + esc(q.pdf) + '" target="_blank">Download PDF quote</a>' +
      '<a class="mda__b mda__b--ghost" href="' + esc(q.view) + '">' + (q.eft ? 'Pay by EFT / view quote' : 'View quote') + '</a></div>' +
      '<p style="margin:6px 0 0;font-size:13px;color:#5A6A70">Once paid, your invoice is emailed to you automatically. Only need help with payment? <a href="https://wa.me/' + esc(S.whatsapp || '') + '" target="_blank" rel="noopener">WhatsApp us</a>.</p>';
  }

  function open() {
    var items = cartItems();
    if (!items.length) { alert('Your order list is empty. Add products first.'); return; }
    if (!root) {
      var st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);
      root = document.createElement('div');
      root.className = 'mda'; root.setAttribute('role', 'dialog'); root.setAttribute('aria-modal', 'true'); root.setAttribute('aria-label', 'Order Assistant');
      root.innerHTML = '<div class="mda__box"><div class="mda__head"><span class="mda__dot">MD</span><b>Order Assistant<br><small style="font-weight:400;opacity:.85">Instant PDF quote</small></b><button type="button" class="mda__x" aria-label="Close">×</button></div><div class="mda__log" aria-live="polite"></div><div class="mda__in"></div></div>';
      document.body.appendChild(root);
      root.querySelector('.mda__x').addEventListener('click', close);
      root.addEventListener('click', function (ev) { if (ev.target === root) close(); });
      document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && root && !root.hidden) close(); });
    }
    root.hidden = false;
    document.body.style.overflow = 'hidden';
    log = root.querySelector('.mda__log'); input = root.querySelector('.mda__in');
    log.innerHTML = ''; step = 0;
    var saved = store.get(KEY_ME, null);
    data = saved && saved.email ? saved : {};
    var priced = items.filter(function (i) { return i.price !== null && i.price !== '' && !isNaN(Number(i.price)); });
    var est = priced.reduce(function (a, i) { return a + Number(i.price) * i.qty; }, 0);
    say('Hi! 👋 I\'ll prepare your <b>official quote</b> for the ' + items.length + ' product line' + (items.length === 1 ? '' : 's') + ' in your order' +
      (est ? ' (about ' + money(est) + ' before delivery)' : '') + '. It takes about a minute, then you can pay online straight away.');
    if (data.email) {
      say('Welcome back, <b>' + esc(data.name) + '</b>! I\'ve kept your details from last time.');
      step = STEPS.length; confirmStep();
    } else ask();
  }
  function close() { root.hidden = true; document.body.style.overflow = ''; }

  window.MDAssistant = { open: open };
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest && ev.target.closest('[data-assistant]');
    if (b) { ev.preventDefault(); open(); }
  });
  if (/[?&]quote=1/.test(location.search)) {
    var tries = 0, t = setInterval(function () {
      if (document.querySelector('[data-assistant]') || ++tries > 20) { clearInterval(t); if (cartItems().length) open(); }
    }, 150);
  }
})();
