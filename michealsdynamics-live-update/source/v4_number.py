import os, re, sys
root = sys.argv[1]
os.chdir(root)

# 1. settings: one number for calls and WhatsApp, second number hidden
p = 'data/shop-data.js'; s = open(p).read()
for old, new in (('phone_1: "074 742 3962"', 'phone_1: "061 583 3802"'),
                 ('phone_2: "061 583 3802"', 'phone_2: ""'),
                 ('whatsapp: "27747423962"', 'whatsapp: "27615833802"')):
    assert old in s, old
    s = s.replace(old, new)
open(p, 'w').write(s)
print('settings updated')

# 2. every page in the package: 074 -> 061, and drop the now-duplicate second-number span
span = re.compile(r'<span data-show="phone_2">.*?</span></a></span>', re.S)
changed = spans = 0
for d, _, fs in os.walk('.'):
    for f in fs:
        if not f.endswith(('.html', '.js', '.php', '.json', '.xml')):
            continue
        fp = os.path.join(d, f)
        t = open(fp, encoding='utf-8', errors='surrogateescape').read()
        t2 = (t.replace('074 742 3962', '061 583 3802').replace('0747423962', '0615833802')
               .replace('27747423962', '27615833802').replace('+27 74 742 3962', '+27 61 583 3802'))
        if f.endswith('.html'):
            t2, n = span.subn('', t2); spans += n
        if t2 != t:
            open(fp, 'w', encoding='utf-8', errors='surrogateescape').write(t2); changed += 1
print('files changed:', changed, '| second-number spans removed:', spans)
