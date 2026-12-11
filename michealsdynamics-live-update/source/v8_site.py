"""v8: two surgical sections, company statement, softer photos, no supplier codes shown."""
import json, os, re, sys
root = sys.argv[1]
os.chdir(root)

ABOUT_SHORT = ('Micheals Dynamics Results (Pty) Ltd is a licensed medical device distributor (Class A and Class B), importer and exporter, '
               'based in Khayelitsha, Cape Town. We import from India and China and export to SADC countries, including Botswana, Lesotho, Namibia and Mozambique.')
WHO = 'hospitals, doctors, clinics, dentists, pharmacies, care homes, schools, home-care nurses and the public'

CONS = ['wound-care', 'bandaging', 'cotton-and-gauze', 'iv-access-needles-and-syringes', 'urology', 'ostomy-care', 'respiratory', 'gloves',
        'ppe-and-donning', 'cleaning-antiseptic-and-waste', 'surgical-general-miscellaneous', 'pop-plaster-casts-and-splints', 'non-chargeables',
        'aesthetics', 'renal', 'orthopaedic']
INSTR = ['surgical-instruments', 'blades', 'dental-surgical', 'patient-monitoring', 'equipment-and-accessories', 'physiotherapy',
         'furniture-and-trolleys', 'ent-ear-nose-and-throat']
SECTIONS = [
    ('surgical-consumables', 'Surgical Consumables', CONS,
     'Wound care, dressings, bandages, gauze and swabs, IV access, needles and syringes, catheters and urology, ostomy, respiratory, gloves, PPE and more.'),
    ('surgical-instruments-equipment', 'Surgical Instruments & Equipment', INSTR,
     'Surgical instruments (scissors, forceps, needle holders, instrument sets), blades and scalpels, dental, patient monitoring and ECG, equipment and more.'),
]

# ---------- 1. catalogue: sections ----------
t = open('data/catalogue.js', encoding='utf-8').read(); a, b = t.index('{'), t.rindex('}') + 1
cat = json.loads(t[a:b])
cats = cat['categories']
by_slug = {c['slug']: c for c in cats}
assert set(CONS + INSTR) == {c['slug'] for c in cats if c['level'] == 1}, set(c['slug'] for c in cats if c['level'] == 1) ^ set(CONS + INSTR)
sec_of = {}
for slug_, _, members, _ in SECTIONS:
    for m in members: sec_of[by_slug[m]['code']] = slug_
for c in cats:
    l1 = '-'.join(c['code'].split('-')[:2])
    if l1 in sec_of: c['section'] = sec_of[l1]
# order: root, then level-1 in section order, each followed by its children
order = [c for c in cats if c['level'] == 0]
for _, _, members, _ in SECTIONS:
    for m in members:
        l1 = by_slug[m]; order.append(l1)
        order += [c for c in cats if c['level'] > 1 and c['code'].startswith(l1['code'] + '-')]
assert len(order) == len(cats)
cat['categories'] = order
counts = {}
for slug_, name, members, desc in SECTIONS:
    counts[slug_] = sum(by_slug[m]['count'] for m in members)
    cat['groups'].append({'slug': slug_, 'name': name, 'roots': ['012'], 'parent': 'surgical', 'description': desc})
cat['groups'][0]['description'] = 'Medical and surgical supplies: surgical consumables, and surgical instruments and equipment.'
cat['version'] = re.sub(r'-(surg|v8)$', '', cat['version']) + '-v8'
open('data/catalogue.js', 'w', encoding='utf-8').write(t[:a] + json.dumps(cat, ensure_ascii=False, separators=(',', ':')) + t[b:])
print('sections:', counts)

# ---------- 2. shared header / footer markup ----------
DD_OLD = '<details class="dd"><summary>Surgical</summary><div class="dd__panel"><a class="dd__all" href="/shop/surgical/">All Surgical <span aria-hidden="true">→</span></a><div data-ddfill="surgical"></div></div></details>'
DD_NEW = ''.join('<details class="dd"><summary>%s</summary><div class="dd__panel"><a class="dd__all" href="/shop/%s/">All %s <span aria-hidden="true">→</span></a><div data-ddfill="%s"></div></div></details>'
                 % (('Surgical Instruments' if s == 'surgical-instruments-equipment' else n), s, n, s) for s, n, _, _ in SECTIONS)
MENU_OLD = '<a class="menu__group" href="/shop/surgical/">Surgical</a>'
MENU_NEW = ''.join('<a class="menu__group" href="/shop/%s/">%s</a>' % (s, n) for s, n, _, _ in SECTIONS)
FOOT_OLD = '<a href="/shop/surgical/">Surgical</a>'
FOOT_NEW = ''.join('<a href="/shop/%s/">%s</a>' % (s, n) for s, n, _, _ in SECTIONS)
BRAND_OLD = '<p>Medical consumables for clinics, practices, pharmacies, care homes, schools, home-care nurses and the public.</p>'
BRAND_NEW = '<p data-about-short>Micheals Dynamics Results (Pty) Ltd: licensed medical device distributor (Class A &amp; B), importer and exporter. Supplying %s.</p>' % WHO

n = 0
for d, _, fs in os.walk('.'):
    for f in fs:
        if not f.endswith('.html') or d.startswith('./lib'): continue
        p = os.path.join(d, f); h = open(p, encoding='utf-8').read(); h0 = h
        h = h.replace(DD_OLD, DD_NEW).replace(MENU_OLD, MENU_NEW).replace(FOOT_OLD, FOOT_NEW).replace(BRAND_OLD, BRAND_NEW)
        if h != h0: open(p, 'w', encoding='utf-8').write(h); n += 1
print('header/footer updated in', n, 'pages')
# the product-page template used by the admin panel gets the same header/footer
p = 'lib/product-template.html'; h = open(p, encoding='utf-8').read()
open(p, 'w', encoding='utf-8').write(h.replace(DD_OLD, DD_NEW).replace(MENU_OLD, MENU_NEW).replace(FOOT_OLD, FOOT_NEW).replace(BRAND_OLD, BRAND_NEW))

# ---------- 3. home page: company statement + two sections ----------
h = open('index.html', encoding='utf-8').read()
m = re.search(r'<section class="wrap section">\s*<div class="section__head"><h2>Surgical</h2>.*?</section>', h, re.S)
block = m.group(0)
tiles = {mm.group(1): mm.group(0) for mm in re.finditer(r'<a class="ctile" href="/shop/([^/]+)/">.*?</a>', block, re.S)}
assert set(tiles) == set(CONS + INSTR), set(tiles) ^ set(CONS + INSTR)
def section_html(s, name, members, cls=''):
    return ('<section class="wrap section%s">\n    <div class="section__head"><h2>%s</h2><a href="/shop/%s/">All %s →</a></div>\n    <div class="ctiles">%s</div>\n  </section>'
            % (cls, name, s, name, ''.join(tiles[x] for x in members)))
about_band = ('<section class="wrap section about-band">\n    <h2>About Micheals Dynamics Results (Pty) Ltd</h2>\n    <p>%s</p>\n    <p>We supply %s.</p>\n    <p><a href="/about/">More about us →</a></p>\n  </section>'
              % (ABOUT_SHORT, WHO))
h = h.replace(block, about_band + '\n  ' + '\n  '.join(section_html(s, nm, mem) for s, nm, mem, _ in SECTIONS))
h = re.sub(r'(<p class="hero__sub">)([^<]*?)medical and surgical supplies for [^<]*\.', lambda mm: mm.group(1) + mm.group(2) + 'medical and surgical supplies for ' + WHO.replace(', schools', '').replace(' and the public', '') + '.', h)
h = h.replace('content="Buy medical and surgical supplies online:', 'content="Licensed medical device distributor, importer and exporter in Cape Town. Buy medical and surgical supplies online:')
open('index.html', 'w', encoding='utf-8').write(h)

# ---------- 4. section pages ----------
base = open('shop/surgical/index.html', encoding='utf-8').read()
sm = re.search(r'<div class="ctiles">.*?</div>(?=\s*</div>|\s*<)', base, re.S)
st = {mm.group(1): mm.group(0) for mm in re.finditer(r'<a class="ctile" href="/shop/([^/]+)/">.*?</a>', base, re.S)}
assert set(st) == set(CONS + INSTR)
# /shop/surgical/ itself: two headed blocks
both = ''.join('<h2 style="margin-top:1.4em">%s</h2><p class="muted">%s <a href="/shop/%s/">View all →</a></p><div class="ctiles">%s</div>' % (nm, desc, s, ''.join(st[x] for x in mem))
               for s, nm, mem, desc in SECTIONS)
tiles_re = re.compile(r'<div class="ctiles">(?:<a class="ctile".*?</a>)+</div>', re.S)
surg = tiles_re.sub(lambda _: both, base, count=1)
open('shop/surgical/index.html', 'w', encoding='utf-8').write(surg)
for s, nm, mem, desc in SECTIONS:
    pg = tiles_re.sub(lambda _: '<div class="ctiles">' + ''.join(st[x] for x in mem) + '</div>', base, count=1)
    pg = pg.replace('/shop/surgical/"', '/shop/%s/"' % s)
    pg = re.sub(r'<title>[^<]*</title>', '<title>%s | Micheals Dynamics</title>' % nm.replace('&', '&amp;'), pg, count=1)
    pg = re.sub(r'(<meta (?:name="description"|property="og:description") content=")[^"]*', lambda mm: mm.group(1) + desc, pg)
    pg = re.sub(r'(<meta property="og:title" content=")[^"]*', lambda mm: mm.group(1) + nm.replace('&', '&amp;') + ' | Micheals Dynamics', pg)
    pg = pg.replace('<a href="/shop/">Shop</a> / Surgical</nav>', '<a href="/shop/">Shop</a> / <a href="/shop/surgical/">Surgical</a> / %s</nav>' % nm.replace('&', '&amp;'))
    pg = re.sub(r'<h1>Surgical</h1>', '<h1>%s</h1>' % nm.replace('&', '&amp;'), pg, count=1)
    pg = re.sub(r'<p class="lead">[^<]*</p>', '<p class="lead">%s</p>' % desc, pg, count=1)
    os.makedirs('shop/' + s, exist_ok=True)
    open('shop/%s/index.html' % s, 'w', encoding='utf-8').write(pg)
sm_ = open('sitemap.xml', encoding='utf-8').read()
for s, _, _, _ in SECTIONS:
    if '/shop/%s/' % s not in sm_:
        sm_ = sm_.replace('</urlset>', '  <url><loc>https://michealsdynamics.co.za/shop/%s/</loc></url>\n</urlset>' % s)
open('sitemap.xml', 'w', encoding='utf-8').write(sm_)

# ---------- 5. About page ----------
tpl = open('cart/index.html', encoding='utf-8').read()
about = ('<div class="wrap section narrow prose"><nav class="crumbs" aria-label="Breadcrumb"><a href="/">Home</a> / About us</nav>'
         '<h1>About Micheals Dynamics Results (Pty) Ltd</h1>'
         '<p class="lead">' + ABOUT_SHORT + '</p>'
         '<h2>Who we supply</h2><p>We supply ' + WHO + ', across the Western Cape and nationwide, and to SADC countries.</p>'
         '<h2>What we supply</h2><ul><li><b>Surgical consumables:</b> wound care and dressings, bandages, gauze and swabs, IV access, needles and syringes, catheters and urology, ostomy, respiratory products, gloves and PPE.</li>'
         '<li><b>Surgical instruments &amp; equipment:</b> surgical instruments, blades and scalpels, dental, patient monitoring and ECG, and equipment.</li></ul>'
         '<h2>Licensed and compliant</h2><ul><li>SAHPRA medical device licence no. <span data-s="sahpra_no">00005896MD</span>: distributor of Class A and Class B medical devices, importer and exporter.</li>'
         '<li>Company registration no. <span data-s="reg_no">2024/551935/07</span>.</li><li>Not VAT registered: no VAT is added to our prices.</li></ul>'
         '<h2>Import and export</h2><p>We import medical devices and consumables from manufacturers in India and China, and export to SADC countries, including Botswana, Lesotho, Namibia and Mozambique. '
         'For export or bulk orders, <a href="/quote/">request a quote</a> or use <b>Ask us</b>.</p>'
         '<h2>Visit or contact us</h2><p><span data-s="address">33483 Hluhla Street, Harare, Khayelitsha, Cape Town, 7784</span><br>'
         'Phone / WhatsApp: <a data-link="tel:phone_1" href="tel:0747423962"><span data-s="phone_1">074 742 3962</span></a> · '
         '<a data-link="mail:email" href="mailto:michealsdynamicresults@gmail.com"><span data-s="email">michealsdynamicresults@gmail.com</span></a></p></div>')
pg = re.sub(r'<main id="main">.*?</main>', '<main id="main">' + about + '</main>', tpl, count=1, flags=re.S)
pg = pg.replace('<title>My order | Micheals Dynamics</title>', '<title>About Us | Micheals Dynamics Results (Pty) Ltd</title>')
pg = pg.replace('<meta name="robots" content="noindex">\n', '').replace('https://michealsdynamics.co.za/cart/', 'https://michealsdynamics.co.za/about/')
pg = re.sub(r'(<meta (?:name="description"|property="og:description") content=")[^"]*', lambda mm: mm.group(1) + ABOUT_SHORT[:155], pg)
pg = pg.replace('<meta property="og:title" content="My order | Micheals Dynamics">', '<meta property="og:title" content="About Us | Micheals Dynamics Results (Pty) Ltd">')
pg = pg.replace('<script src="/assets/js/assistant.js?v=1"></script>', '')
os.makedirs('about', exist_ok=True); open('about/index.html', 'w', encoding='utf-8').write(pg)
print('about page written')

# ---------- 6. softer product photos; no supplier codes shown ----------
css = open('assets/css/static.css', encoding='utf-8').read()
if 'md-photo-tone' not in css:
    css += ('\n/* md-photo-tone: softer product photos (less bright, less contrast) */\n'
            'main img:not([src$=".svg"]) { filter: brightness(.94) contrast(.88) saturate(.92); }\n'
            '.about-band { background: #F2F8F9; border-radius: 14px; padding: 22px 20px; margin-top: 18px; }\n'
            '.about-band h2 { margin-top: 0; }\n')
open('assets/css/static.css', 'w', encoding='utf-8').write(css)
r = open('assets/js/render.js', encoding='utf-8').read()
r2 = r.replace(",\n      ['Product code', p.sku]];", "];")
assert r2 != r; open('assets/js/render.js', 'w', encoding='utf-8').write(r2)
dz = open('lib/docs.php', encoding='utf-8').read()
dz2 = dz.replace("$name = $l['name'] . ($l['sku'] ? '  [' . $l['sku'] . ']' : '') .", "$name = $l['name'] .")
assert dz2 != dz; open('lib/docs.php', 'w', encoding='utf-8').write(dz2)
print('photo tone + codes done')
