import os, sys
os.chdir(sys.argv[1])
h = open('index.html', encoding='utf-8').read()
h2 = h.replace('pharmacies, care homes, home-care nurses.</p>', 'pharmacies, care homes and home-care nurses.</p>')
assert h2 != h; open('index.html', 'w', encoding='utf-8').write(h2)

p = 'assets/js/app.js'; s = open(p, encoding='utf-8').read()
def rep(old, new):
    global s
    assert s.count(old) == 1, old[:80]
    s = s.replace(old, new)

# Old pages still on the server: new section menus, footer links and company text
rep("  var knownCat = {};",
"""  (function upgradeOldPages() {
    var subs = (D.groups || []).filter(function (g) { return g.parent === 'surgical'; });
    if (!subs.length) return;
    var esc = R.esc;
    $$('details.dd').forEach(function (dd) {
      if (!dd.querySelector('[data-ddfill="surgical"]')) return;
      dd.insertAdjacentHTML('afterend', subs.map(function (g) {
        return '<details class="dd"><summary>' + esc(g.slug === 'surgical-instruments-equipment' ? 'Surgical Instruments' : g.name) + '</summary><div class="dd__panel"><a class="dd__all" href="/shop/' + g.slug + '/">All ' + esc(g.name) +
          ' <span aria-hidden="true">→</span></a><div data-ddfill="' + g.slug + '"></div></div></details>';
      }).join(''));
      dd.remove();
    });
    $$('a.menu__group[href="/shop/surgical/"]').forEach(function (a) {
      a.insertAdjacentHTML('afterend', subs.map(function (g) { return '<a class="menu__group" href="/shop/' + g.slug + '/">' + esc(g.name) + '</a>'; }).join(''));
      a.remove();
    });
    $$('.footer a[href="/shop/surgical/"]').forEach(function (a) {
      a.insertAdjacentHTML('afterend', subs.map(function (g) { return '<a href="/shop/' + g.slug + '/">' + esc(g.name) + '</a>'; }).join(''));
      a.remove();
    });
    var brand = $('.footer__brand');
    var blurb = brand && brand.nextElementSibling;
    if (blurb && blurb.tagName === 'P' && !blurb.hasAttribute('data-about-short') && /Medical consumables for/.test(blurb.textContent)) {
      blurb.textContent = 'Micheals Dynamics Results (Pty) Ltd: licensed medical device distributor (Class A & B), importer and exporter. Supplying hospitals, doctors, clinics, dentists, pharmacies, care homes, schools, home-care nurses and the public.';
    }
  })();
  var knownCat = {};""")

# Drop-down menus: a section shows only its own categories
rep("    var kids = function (code) { return D.categories.filter(function (c) { return c.parent === code; }); };",
    "    var kids = function (code) { return D.categories.filter(function (c) { return c.parent === code && (!g.parent || c.section === g.slug); }); };")
# Section product lists
rep("          if (group) { var c = R.catByCode(D, r[1]); if (!c || c.group !== group.slug) return false; }",
    "          if (group) { var c = R.catByCode(D, r[1]); if (!c || (c.group !== group.slug && c.section !== group.slug)) return false; }")
open(p, 'w', encoding='utf-8').write(s)
print('ok')
