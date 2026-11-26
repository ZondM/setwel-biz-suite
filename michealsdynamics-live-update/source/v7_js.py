import os, sys
os.chdir(sys.argv[1])
p = 'assets/js/app.js'
s = open(p, encoding='utf-8').read()
def rep(old, new):
    global s
    assert s.count(old) == 1, old[:80]
    s = s.replace(old, new)

# 1. Hide menus/links to sections that no longer exist (old pages still on the server have them)
rep("  D.products.forEach(function (p) { bySlug[p.slug] = p; });\n",
"""  D.products.forEach(function (p) { bySlug[p.slug] = p; });
  var knownCat = {};
  (D.categories || []).forEach(function (c) { knownCat[c.slug] = 1; });
  (D.groups || []).forEach(function (g) { knownCat[g.slug] = 1; });
  if (D.categories) {
    $$('[data-ddfill]').forEach(function (box) { if (!knownCat[box.getAttribute('data-ddfill')]) { var dd = box.closest('details'); if (dd) dd.remove(); } });
    $$('a[href^="/shop/"]').forEach(function (a) {
      var m = a.getAttribute('href').match(/^\\/shop\\/([^\\/?#]+)\\/?/);
      if (m && !knownCat[m[1]]) a.remove();
    });
  }
""")

# 2. Old product pages for removed products: "no longer available"
rep("    if (!p && pd) { try { p = JSON.parse(pd.textContent); bySlug[p.slug] = p; fromPage = true; } catch (err) { p = null; } }",
    "    if (!p && pd) { try { p = JSON.parse(pd.textContent); bySlug[p.slug] = p; fromPage = true; } catch (err) { p = null; } }\n"
    "    if (p && fromPage && D.categories && !knownCat[p.category]) p = null; // section no longer sold")
s = s.replace("'<div class=\"wrap section narrow\"><h1>Product not found</h1><p>This product may have been removed.</p>",
              "'<div class=\"wrap section narrow\"><h1>Product no longer available</h1><p>This product is no longer sold on our website. We specialise in medical and surgical supplies.</p>", 1)

# 3. Cart: refresh prices by product code, and drop products that are no longer sold
start = s.index("  function refreshCartPrices(then) {"); end = s.index("  function lineDiscount(p, qty) {")
s = s[:start] + """  function refreshCartPrices(then) {
    var c = getCart();
    if (!c.length) return;
    var idxP = fetch('/data/slug-index.json?v=' + VER).then(function (r) { if (!r.ok) throw new Error('idx'); return r.json(); });
    idxP.then(function (idx) {
      var codes = {};
      c.forEach(function (l) { if (idx[l.slug]) codes[idx[l.slug]] = 1; });
      return Promise.all(Object.keys(codes).map(getList)).then(function (lists) { return { idx: idx, lists: lists }; });
    }).then(function (res) {
      var price = {}, changed = false, gone = [];
      res.lists.forEach(function (rows) { rows.forEach(function (r) { price[r.slug] = r.options[0].price; }); });
      c = c.filter(function (l) {
        if (bySlug[l.slug] || res.idx[l.slug]) return true;
        gone.push(l.name || l.slug); changed = true; return false;
      });
      c.forEach(function (l) {
        if (bySlug[l.slug] || !(l.slug in price) || !R.hasPrice({ price: price[l.slug] })) return;
        if (Number(price[l.slug]) !== Number(l.price)) { l.price = price[l.slug]; changed = true; }
      });
      if (changed) {
        setCart(c); then();
        if (gone.length && app) app.insertAdjacentHTML('afterbegin', '<p class="flash flash--error">Removed from your order (no longer sold): ' + gone.map(e).join(', ') + '</p>');
      }
    }).catch(function () { /* keep saved prices */ });
  }
""" + s[end:]
open(p, 'w', encoding='utf-8').write(s)
print('app.js patched')
