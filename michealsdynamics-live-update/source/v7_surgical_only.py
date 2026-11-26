"""Make the shop medical/surgical only: remove every General Merchandise category and product."""
import json, os, re, sys, glob, shutil
root = sys.argv[1]
os.chdir(root)

t = open('data/catalogue.js', encoding='utf-8').read()
a, b = t.index('{'), t.rindex('}') + 1
cat = json.loads(t[a:b])
gm_group = next(g for g in cat['groups'] if g['slug'] == 'general-merchandise')
gm_roots = set(gm_group['roots'])
gm_cats = [c for c in cat['categories'] if c['root'] in gm_roots or c['group'] == 'general-merchandise']
gm_slugs = {c['slug'] for c in gm_cats} | {'general-merchandise'}
keep_slugs = {c['slug'] for c in cat['categories'] if c not in gm_cats} | {'surgical'}
assert not (gm_slugs & keep_slugs), gm_slugs & keep_slugs

# 1. product lists
removed_products, removed_lists = [], []
for f in sorted(glob.glob('data/list/*.json')):
    code = os.path.basename(f)[:-5]
    if code.split('-')[0] in gm_roots:
        removed_products += [r[0] for r in json.load(open(f, encoding='utf-8'))]
        removed_lists.append(code)
        os.remove(f)
print('removed products:', len(removed_products), 'lists:', len(removed_lists))

# 2. search index (whole lists removed, so positions of the rest don't change)
s = json.load(open('data/search.json', encoding='utf-8'))
s2 = [e for e in s if e[1].split('-')[0] not in gm_roots]
json.dump(s2, open('data/search.json', 'w', encoding='utf-8'), ensure_ascii=False, separators=(',', ':'))
print('search entries:', len(s), '->', len(s2))

# 3. catalogue: drop GM group, categories and any GM featured products
cat['groups'] = [g for g in cat['groups'] if g['slug'] != 'general-merchandise']
cat['categories'] = [c for c in cat['categories'] if c not in gm_cats]
cat['products'] = [p for p in cat['products'] if p['category'] not in gm_slugs]
cat['version'] = re.sub(r'-u\d+$', '', cat['version']) + '-surg'
open('data/catalogue.js', 'w', encoding='utf-8').write(t[:a] + json.dumps(cat, ensure_ascii=False, separators=(',', ':')) + t[b:])
total = sum(len(json.load(open(f, encoding='utf-8'))) for f in glob.glob('data/list/*.json'))
print('categories left:', len(cat['categories']), '| products left:', total, '| featured:', len(cat['products']))

# 4. slug index + extras
idx = {r[0]: os.path.basename(f)[:-5] for f in glob.glob('data/list/*.json') for r in json.load(open(f, encoding='utf-8'))}
json.dump(idx, open('data/slug-index.json', 'w'), separators=(',', ':'))
x = json.load(open('data/product-extra.json'))
json.dump({k: v for k, v in x.items() if k in idx}, open('data/product-extra.json', 'w'))

# 5. sitemap
sm = open('sitemap.xml', encoding='utf-8').read(); n0 = sm.count('<url>')
rm = set(removed_products)
def keep_url(m):
    loc = re.search(r'<loc>([^<]*)</loc>', m.group(0)).group(1)
    mm = re.search(r'/(product|shop)/([^/]+)/$', loc)
    if mm and ((mm.group(1) == 'product' and mm.group(2) in rm) or (mm.group(1) == 'shop' and mm.group(2) in gm_slugs)): return ''
    return m.group(0)
sm = re.sub(r'\s*<url>.*?</url>', keep_url, sm, flags=re.S)
open('sitemap.xml', 'w', encoding='utf-8').write(sm)
print('sitemap urls:', n0, '->', sm.count('<url>'))

# 6. category page folders in this package
for slug in gm_slugs:
    if os.path.isdir('shop/' + slug): shutil.rmtree('shop/' + slug)

# 7. pages: remove GM menus, links, tiles and the home-page section; medical/surgical wording
link_re = re.compile(r'<a\b[^>]*href="/shop/(' + '|'.join(sorted(map(re.escape, gm_slugs), key=len, reverse=True)) + r')/"[^>]*>.*?</a>', re.S)
n_pages = 0
for d, _, fs in os.walk('.'):
    for f in fs:
        if not f.endswith('.html'): continue
        p = os.path.join(d, f); h = open(p, encoding='utf-8').read(); h0 = h
        h = re.sub(r'<details class="dd"><summary>General Merchandise</summary>.*?</details>', '', h, flags=re.S)
        h = re.sub(r'\s*<section class="wrap section">\s*<div class="section__head"><h2>General Merchandise</h2>.*?</section>', '', h, flags=re.S)
        h = link_re.sub('', h)
        h = h.replace('surgical supplies and general merchandise online', 'medical and surgical supplies online')
        h = h.replace('Buy surgical supplies and general merchandise', 'Buy medical and surgical supplies')
        h = re.sub(r'Shop \d+ surgical supplies and general merchandise', 'Shop %d medical and surgical supplies' % total, h)
        h = re.sub(r'8(\s| | )853 surgical supplies and general merchandise products for clinics, practices, pharmacies, care homes, home-care nurses and families\.',
                   lambda m: '2' + m.group(1) + '%03d' % (total - 2000) + ' medical and surgical supplies for clinics, GPs, dentists, pharmacies, care homes, hospitals and home-care nurses.', h)
        if h != h0: open(p, 'w', encoding='utf-8').write(h); n_pages += 1
print('pages updated:', n_pages)

# 8. redirects: old GM category addresses -> surgical
ht = open('.htaccess', encoding='utf-8').read()
ht = ht.replace('RewriteRule ^shop/(baby-infant)/?$ /shop/baby/ [R=301,L]', 'RewriteRule ^shop/(baby-infant)/?$ /shop/surgical/ [R=301,L]')
ht = ht.replace('RewriteRule ^shop/(home-personal-care)/?$ /shop/general-merchandise/ [R=301,L]', 'RewriteRule ^shop/(home-personal-care)/?$ /shop/surgical/ [R=301,L]')
ht = re.sub(r'(RewriteRule \^product/[^\n]*?) /shop/baby-food-and-formula/ \[R=301,L\]', r'\1 /shop/surgical/ [R=301,L]', ht)
slugs = sorted(gm_slugs)
rules = '  # General Merchandise removed (Nov 2026): the shop is medical and surgical only\n'
for i in range(0, len(slugs), 30):
    rules += '  RewriteRule ^shop/(' + '|'.join(map(re.escape, slugs[i:i + 30])) + ')/?$ /shop/surgical/ [R=301,L]\n'
anchor = '  # Any other shop or product page that no longer exists -> the shop\n'
assert anchor in ht and 'General Merchandise removed' not in ht
ht = ht.replace(anchor, rules + '\n' + anchor)
open('.htaccess', 'w', encoding='utf-8').write(ht)

# 9. list for the one-click admin cleanup of old pages still on the server
json.dump({'products': removed_products, 'shop': sorted(gm_slugs), 'lists': removed_lists}, open('lib/removed-gm.json', 'w'), separators=(',', ':'))
print('cleanup list written')
