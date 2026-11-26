// End-to-end test: admin + customer quote/payment/invoice flow on the test copy.
const { chromium } = require('playwright-core');
const fs = require('fs');
const crypto = require('crypto');
const T = process.argv[2];
const B = 'http://127.0.0.1:8921';
const SLUG = 'nasal-aspirator-baby-intenscare-99541ea';
const ok = (c, m) => { console.log((c ? 'PASS ' : 'FAIL ') + m); if (!c) process.exitCode = 1; };
const mails = () => fs.existsSync(T + '/mail/mail.log') ? fs.readFileSync(T + '/mail/mail.log', 'utf8').trim().split('\n').map(JSON.parse) : [];

(async () => {
  const b = await chromium.launch({ executablePath: '/opt/pw-browsers/chromium-1243/chrome-linux64/chrome' });
  const errs = [];
  const adm = await (await b.newContext({ viewport: { width: 1200, height: 900 } })).newPage();
  adm.on('pageerror', (e) => errs.push('admin: ' + e.message));

  // ---------- Admin login ----------
  await adm.goto(B + '/admin/');
  await adm.fill('[name=user]', 'admin'); await adm.fill('[name=pass]', 'wrong-password-1'); await adm.click('button:has-text("Log in")');
  ok(await adm.isVisible('text=Wrong username or password'), 'wrong password refused');
  await adm.fill('[name=user]', 'admin'); await adm.fill('[name=pass]', 'owner-pass-123'); await adm.click('button:has-text("Log in")');
  ok(await adm.isVisible('h1:has-text("Dashboard")'), 'admin login works');
  ok(await adm.isVisible('text=Delivery fees set'), 'dashboard shows setup checklist');

  // ---------- Customer quote BEFORE delivery fees exist (owner must confirm fee) ----------
  const cust = await (await b.newContext({ viewport: { width: 390, height: 844 } })).newPage();
  cust.on('pageerror', (e) => errs.push('customer: ' + e.message));
  await cust.goto(B + '/product/' + SLUG + '/', { waitUntil: 'networkidle' });
  await cust.click('#addbtn');
  ok(await cust.isVisible('text=Get your instant quote'), 'after add-to-cart: instant quote link shown');
  await cust.click('#added a');
  await cust.waitForSelector('.mda');
  ok(true, 'assistant opened automatically from ?quote=1');
  const answer = async (v) => { await cust.fill('.mda__in input:not([name=website]), .mda__in textarea', v); await cust.click('.mda__in button:has-text("Next")'); };
  await answer('Thandi Mokoena');
  await cust.click('.mda__in [data-skip]');
  await answer('082 123 4567');
  await answer('not-an-email');
  ok(await cust.isVisible('text=Please check the email address'), 'assistant validates email');
  await answer('thandi@example.co.za');
  await cust.click('.mda__in [data-v=deliver]');
  await answer('1 Main Road');
  await answer('Khayelitsha, Cape Town');
  await answer('77');
  ok(await cust.isVisible('text=4-digit postal code'), 'assistant validates postal code');
  await answer('7784');
  await cust.click('.mda__in [data-skip]');
  await cust.click('[data-go]');
  ok(await cust.isVisible('text=Please tick the box'), 'consent required');
  await cust.check('#mda-ok'); await cust.click('[data-go]');
  await cust.waitForSelector('text=is ready', { timeout: 10000 });
  ok(await cust.isVisible('text=confirm the delivery cost'), 'no delivery fee set: customer told cost will be confirmed');
  const q1 = mails().find((m) => m.subject.startsWith('Your quote')); ok(!!q1, 'quote emailed to customer with PDF: ' + (q1 && q1.files));
  const q1id = q1.subject.match(/Q\d{6}-\d+/)[0];

  // Owner sets delivery fee in admin
  await adm.goto(B + '/admin/?p=quote&id=' + q1id);
  ok(await adm.isVisible('text=Delivery fee needed'), 'admin sees quote needing delivery fee');
  await adm.fill('[name=fee]', '80'); await adm.click('text=Save & email customer a payment link');
  ok(await adm.isVisible('text=Delivery fee saved'), 'admin set delivery fee');
  ok(mails().some((m) => m.subject.startsWith('Updated quote ' + q1id)), 'customer emailed updated quote + pay link');

  // ---------- Admin settings ----------
  await adm.goto(B + '/admin/?p=settings');
  await adm.fill('[name=cape_town_delivery_fee]', '80'); await adm.fill('[name=nationwide_delivery_fee]', '150');
  await adm.fill('[name=bank_name]', 'FNB'); await adm.fill('[name=bank_account_name]', 'Micheals Dynamics Results'); await adm.fill('[name=bank_account_number]', '62000000000');
  await adm.fill('[name=bank_branch_code]', '250655'); await adm.fill('[name=bank_account_type]', 'Business cheque');
  await adm.click('button:has-text("Save settings")');
  const sd = fs.readFileSync(T + '/home/site/data/shop-data.js', 'utf8');
  ok(/cape_town_delivery_fee: 80,/.test(sd) && /bank_account_number: "62000000000"/.test(sd) && /phone_1: "074 742 3962"/.test(sd), 'settings saved into shop-data.js (numbers intact)');
  ok(/\/\* Bank details for EFT/.test(sd), 'shop-data.js comments preserved');

  // ---------- Admin edits a product: price, description, photo ----------
  await adm.goto(B + '/admin/?p=products&q=nasal aspirator intenscare');
  await adm.click('a.btn:has-text("Edit")');
  await adm.fill('[name=price]', '60.00');
  await adm.fill('[name=description]', 'Gentle nasal aspirator for babies. New description from admin.');
  await adm.setInputFiles('[name=photo]', T + '/photo.png');
  await adm.click('button:has-text("Save changes")');
  ok(await adm.isVisible('text=Saved.'), 'product saved');
  const photoSrc = await adm.getAttribute('img.preview', 'src');
  ok(/^\/images\/products\/.+\.jpg$/.test(photoSrc), 'photo uploaded and converted: ' + photoSrc);
  const pimg = fs.readFileSync(T + '/home/site' + decodeURIComponent(photoSrc)); ok(pimg.length > 1000 && pimg[0] === 0xff, 'photo is a real JPEG (resized)');

  // Shop + old product page reflect the change
  await cust.goto(B + '/shop/?q=nasal%20aspirator%20baby%20intenscare', { waitUntil: 'networkidle' });
  const card = await cust.textContent('.card');
  ok(card.includes('R60.00'), 'shop card shows new price');
  ok((await cust.getAttribute('.card img', 'src')) === photoSrc, 'shop card shows new photo');
  await cust.goto(B + '/product/' + SLUG + '/', { waitUntil: 'networkidle' }); await cust.waitForTimeout(400);
  ok((await cust.textContent('#price')).includes('R60.00'), 'product page (old file) shows new price');
  ok((await cust.textContent('main')).includes('New description from admin'), 'product page shows new description');
  ok(((await cust.$$eval('main img', (i) => i.map((x) => x.getAttribute('src')))).join(' ')).includes(photoSrc), 'product page shows new photo');

  // ---------- Admin adds a product ----------
  await adm.goto(B + '/admin/?p=add');
  const opt = await adm.$eval('select[name=cat] option[value="012-105"]', (o) => o.value).catch(() => null);
  const cat = opt || await adm.$eval('select[name=cat] option:nth-child(3)', (o) => o.value);
  await adm.selectOption('select[name=cat]', cat);
  await adm.fill('[name=name]', 'TEST ADMIN WOUND DRESSING 10X10 10');
  await adm.fill('[name=price]', '99.90');
  await adm.fill('[name=description]', 'Added through the admin panel.');
  await adm.setInputFiles('[name=photo]', T + '/new.png');
  await adm.click('button:has-text("Add product")');
  ok(await adm.isVisible('text=Product added'), 'new product added in ' + cat);
  const newSlug = new URL(adm.url()).searchParams.get('slug');
  await cust.goto(B + '/product/' + newSlug + '/', { waitUntil: 'networkidle' });
  ok((await cust.textContent('main')).includes('TEST ADMIN WOUND DRESSING') && (await cust.textContent('#price')).includes('R99.90'), 'new product has its own page with price');
  await cust.goto(B + '/shop/?q=test%20admin%20wound', { waitUntil: 'networkidle' });
  ok((await cust.textContent('main')).includes('TEST ADMIN WOUND DRESSING'), 'new product found by shop search');

  // ---------- Full customer flow with the new product: quote -> pay -> invoice ----------
  await cust.goto(B + '/product/' + newSlug + '/', { waitUntil: 'networkidle' });
  await cust.fill('#qty', '3'); await cust.click('#addbtn');
  await cust.goto(B + '/cart/', { waitUntil: 'networkidle' });
  ok(await cust.isVisible('text=Get my instant quote'), 'cart shows instant quote button');
  await cust.click('text=Get my instant quote');
  ok(await cust.isVisible('text=Welcome back'), 'returning customer: details remembered');
  await cust.check('#mda-ok'); await cust.click('[data-go]');
  await cust.waitForSelector('text=is ready', { timeout: 10000 });
  const totalTxt = await cust.textContent('.mda__total');
  // aspirator R60 + 3 x 99.90 = 359.70 + delivery 80 (Cape Town) = 439.70
  ok(totalTxt === 'R439.70', 'quote total correct (R60 + 3 x R99.90 + R80 delivery): ' + totalTxt);
  const pdfHref = await cust.getAttribute('.mda__in a:has-text("PDF")', 'href');
  const pdfRes = await cust.request.get(B + pdfHref); const pdf = await pdfRes.body();
  ok(pdf.slice(0, 5).toString() === '%PDF-', 'quote PDF downloads');
  fs.writeFileSync(T + '/quote2.pdf', pdf);
  await cust.click('.mda__in a:has-text("Pay now")');
  await cust.waitForSelector('#pf');
  const fields = await cust.$$eval('#pf input', (i) => Object.fromEntries(i.map((x) => [x.name, x.value])));
  ok(fields.amount === '439.70' && /sandbox\.payfast/.test(await cust.getAttribute('#pf', 'action')), 'PayFast form for exact quote amount');
  const enc = (v) => encodeURIComponent(String(v).trim()).replace(/%20/g, '+');
  const { signature, ...rest } = fields;
  const sigStr = Object.entries(rest).filter(([, v]) => v !== '').map(([k, v]) => k + '=' + enc(v)).join('&') + '&passphrase=' + enc('jt7NOE43FZPn');
  ok(crypto.createHash('md5').update(sigStr).digest('hex') === signature, 'PayFast signature valid');

  // PayFast confirms payment (ITN)
  const itn = { m_payment_id: fields.m_payment_id, pf_payment_id: '2233445', payment_status: 'COMPLETE', item_name: fields.item_name, amount_gross: '439.70',
    amount_fee: '-12.50', amount_net: '427.20', custom_str1: fields.custom_str1, name_first: fields.name_first, name_last: fields.name_last, email_address: fields.email_address, merchant_id: '10000100' };
  const itnStr = Object.entries(itn).map(([k, v]) => k + '=' + encodeURIComponent(v).replace(/%20/g, '+')).join('&');
  const sig = crypto.createHash('md5').update(itnStr + '&passphrase=' + enc('jt7NOE43FZPn')).digest('hex');
  await cust.request.post(B + '/pay/notify.php', { data: itnStr + '&signature=' + sig, headers: { 'Content-Type': 'application/x-www-form-urlencoded' } });
  await cust.waitForTimeout(500);
  const inv = mails().find((m) => /^Invoice INV-/.test(m.subject));
  ok(!!inv && inv.files[0].startsWith('INV-'), 'invoice emailed to customer automatically: ' + (inv && inv.files));
  ok(mails().some((m) => m.subject.startsWith('PAID: ' + fields.m_payment_id)), 'owner told to dispatch');
  const qv = await cust.goto(B + '/q/?id=' + fields.m_payment_id + '&t=' + new URL(B + pdfHref).searchParams.get('t'));
  ok(await cust.isVisible('text=Download invoice (PDF)'), 'quote page now offers invoice download');

  // ---------- Admin: quotes, EFT, remove product, change password ----------
  await adm.goto(B + '/admin/?p=quotes&f=paid');
  ok((await adm.textContent('table')).includes(fields.m_payment_id), 'admin lists paid quote');
  await adm.goto(B + '/admin/?p=quote&id=' + q1id);
  adm.once('dialog', (d) => d.accept());
  await adm.fill('[name=ref]', 'FNB-REF-1'); await adm.click('text=Mark as paid & send invoice');
  ok(await adm.isVisible('text=Marked as paid'), 'EFT quote marked paid in admin');
  await adm.goto(B + '/admin/?p=product&slug=' + newSlug);
  adm.once('dialog', (d) => d.accept());
  await adm.click('text=Remove from website');
  await cust.goto(B + '/shop/?q=test%20admin%20wound', { waitUntil: 'networkidle' });
  ok(!(await cust.textContent('main')).includes('TEST ADMIN WOUND DRESSING'), 'removed product gone from shop');
  await adm.goto(B + '/admin/?p=account');
  await adm.fill('[name=current]', 'owner-pass-123'); await adm.fill('[name=new]', 'a-brand-new-pass-99'); await adm.click('button:has-text("Save")');
  ok(await adm.isVisible('text=Login details changed'), 'password changed');
  await adm.click('button:has-text("Log out")');
  await adm.fill('[name=user]', 'admin'); await adm.fill('[name=pass]', 'owner-pass-123'); await adm.click('button:has-text("Log in")');
  ok(await adm.isVisible('text=Wrong username or password'), 'old password no longer works');
  await adm.fill('[name=user]', 'admin'); await adm.fill('[name=pass]', 'a-brand-new-pass-99'); await adm.click('button:has-text("Log in")');
  ok(await adm.isVisible('h1:has-text("Dashboard")'), 'new password works');

  // screenshots for review
  await adm.goto(B + '/admin/'); await adm.screenshot({ path: T + '/shot-admin.png', fullPage: true });
  await cust.goto(B + '/cart/', { waitUntil: 'networkidle' });
  console.log(errs.length ? 'JS ERRORS: ' + errs.join(' | ') : 'PASS no JS errors');
  await b.close();
})().catch((e) => { console.error('TEST CRASH', e); process.exit(1); });
