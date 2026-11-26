import os, sys
os.chdir(sys.argv[1]); n = 0
for d, _, fs in os.walk('.'):
    for f in fs:
        if not f.endswith(('.html', '.js', '.php', '.json', '.xml')): continue
        fp = os.path.join(d, f); t = open(fp, encoding='utf-8', errors='surrogateescape').read()
        t2 = t.replace('061 583 3802', '071 076 2953').replace('0615833802', '0710762953').replace('27615833802', '27710762953')
        if t2 != t: open(fp, 'w', encoding='utf-8', errors='surrogateescape').write(t2); n += 1
print('files changed', n)
