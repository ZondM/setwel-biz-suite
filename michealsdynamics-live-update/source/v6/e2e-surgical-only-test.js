const { chromium } = require('playwright-core');
const fs = require('fs');
const T = process.argv[2];
const info = JSON.parse(fs.readFileSync(T + '/home/test.json', 'utf8'));
const B = 'http://127.0.0.1:8931';
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) process.exitCode = 1; };
const GM = /general merchandise|\bbaby\b|toiletries|\bbeauty\b|\bfoods\b/i;

(async () => {
  const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium-1243/chrome-linux64/chrome' });
  const p = await (await b.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
  const errs = []; p.on('pageerror', (e) => errs.push(e.message));
  const visibleGM = async () => p.evaluate((src) => {
    const re = new RegExp(src, 'i');
    const links = [...document.querySelectorAll('a')].filter((a) => /\/shop\/(general-merchandise|baby|beauty|toiletries|foods)/.test(a.getAttribute('href') || '')).length;
    return { text: re.test(document.body.innerText), links };
  }, GM.source);

  await p.goto(B + '/', { waitUntil: 'networkidle' });
  let v = await visibleGM(); ok(!v.text && !v.links, 'home: no General Merchandise text or links');
  ok((await p.textContent('.hero__sub')).includes('2 500 medical and surgical supplies'), 'home: medical/surgical wording');
  await p.click('summary:has-text("Surgical")'); ok(await p.isVisible('.dd__panel a:has-text("All Surgical")'), 'Surgical menu still works');

  await p.goto(B + '/product/' + info.gm + '/', { waitUntil: 'networkidle' });
  ok(await p.isVisible('text=Product no longer available'), 'old General Merchandise product page shows "no longer available"');
  ok(!(await p.isVisible('#addbtn')), 'cannot add old GM product to the order');
  v = await visibleGM(); ok(!v.links, 'old page header: General Merchandise menu hidden');

  await p.goto(B + '/product/' + info.surg + '/', { waitUntil: 'networkidle' });
  v = await visibleGM(); ok(!v.text && !v.links, 'old surgical page: no GM menu, product shown');
  ok(await p.isVisible('#addbtn'), 'surgical product can still be ordered');

  await p.goto(B + '/shop/?q=' + encodeURIComponent(info.gmname), { waitUntil: 'networkidle' });
  ok(!(await p.textContent('main')).includes(info.gmname), 'GM product not found in shop search');
  await p.goto(B + '/shop/', { waitUntil: 'networkidle' });
  ok(/2500 products|2,500 products|2 500 products/.test(await p.textContent('[data-count]')), 'shop shows 2 500 products: ' + (await p.textContent('[data-count]')).trim());
  await p.goto(B + '/shop/surgical/', { waitUntil: 'networkidle' });
  ok((await p.$$('.card, .ctile, .tile')).length > 0, 'Surgical section page lists categories/products');

  // a customer who had a GM product in their cart before the change
  await p.evaluate((i) => localStorage.setItem('md-order', JSON.stringify([
    { slug: i.gm, option: 'Standard', qty: 1, name: i.gmname, price: 50, url: '/product/' + i.gm + '/' },
    { slug: i.surg, option: 'Standard', qty: 2, name: i.name, price: 1, url: '/product/' + i.surg + '/' }])), info);
  await p.goto(B + '/cart/', { waitUntil: 'networkidle' }); await p.waitForTimeout(600);
  ok(await p.isVisible('text=Removed from your order (no longer sold)'), 'old GM item removed from cart with a notice');
  ok(!(await p.textContent('#cart-app')).includes(info.gmname) && (await p.textContent('#cart-app')).includes(info.name), 'surgical item kept in cart');

  // server refuses to quote GM products even if sent directly
  const r = await p.request.post(B + '/api/quote.php', { data: { items: [{ slug: info.gm, qty: 1 }], method: 'collect', consent: true,
    customer: { name: 'Test', phone: '0821234567', email: 't@example.co.za' } } });
  ok(r.status() === 422, 'quote API refuses General Merchandise products (' + r.status() + ')');

  // admin cleanup of old pages still on the server
  await p.goto(B + '/admin/');
  await p.fill('[name=user]', 'admin'); await p.fill('[name=pass]', 'a-brand-new-pass-99'); await p.click('button:has-text("Log in")');
  ok(await p.isVisible('text=Finish removing General Merchandise'), 'admin shows cleanup box: ' + (await p.textContent('text=still on the server').catch(() => '')).slice(0, 60));
  await p.click('text=Remove old pages now');
  ok(await p.isVisible('text=All done'), 'cleanup finished');
  ok(!fs.existsSync(T + '/home/site/product/' + info.gm) && !fs.existsSync(T + '/home/site/shop/baby') && !fs.existsSync(T + '/home/site/data/list/001-001.json'), 'old GM page, category folder and data moved off the website');
  ok(fs.readdirSync(T + '/home/md-data/removed-general-merchandise').length === 3, 'moved (not deleted) into md-data');
  ok(!(await p.isVisible('text=Finish removing General Merchandise')), 'cleanup box gone');
  ok(fs.existsSync(T + '/home/site/product/' + info.surg), 'surgical product page untouched');
  await p.goto(B + '/admin/?p=add');
  const groups = await p.$$eval('select[name=cat] optgroup', (g) => g.map((x) => x.label));
  ok(groups.length === 1 && groups[0] === 'Surgical', 'admin "Add product" offers Surgical categories only: ' + groups.join(','));
  console.log(errs.length ? 'JS ERRORS: ' + errs.join(' | ') : 'PASS no JS errors');
  await p.goto(B + '/', { waitUntil: 'networkidle' }); await p.screenshot({ path: T + '/home.png' });
  await b.close();
})().catch((e) => { console.error('CRASH', e); process.exit(1); });
