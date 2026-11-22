"""Catalogue clean-up import file: better descriptions (facts from the catalogue only), hide duplicates/unpriced, clearer names."""
import json
import re
import sys

import openpyxl
from openpyxl.styles import Font, PatternFill, Alignment

REPO = '/home/user/setwel-biz-suite'
items = json.load(open(REPO + '/store/app/seed/catalogue.json'))

HIDE_DUP = ['M49063BTS', 'D132634SS', 'D133075SS', 'D142206SS', 'DP176805SS']
HIDE_UNPRICED = ['M53650', 'DP177048', 'MSP1']
RENAME = {
    'SDSQUNR032GGN3MN': 'SanDisk Ultra Android microSD Memory Card 32GB',
    'SDSQUNR064GGN3MN': 'SanDisk Ultra Android microSD Memory Card 64GB',
    'SDSQUNR128GGN6MN': 'SanDisk Ultra Android microSD Memory Card 128GB',
}
CONSUMABLE = {'Toner cartridge', 'Ink cartridge', 'Ink bottle', 'Cartridge', 'Gel cartridge', 'Drum unit', 'Waste toner box', 'Transfer belt'}
STORAGE = {'USB flash drive', 'Hard drive', 'Memory card', 'SSD', 'Portable hard drive'}
CLOSING = ('Delivered nationwide by courier (free on orders of R2 500 or more), or collect free in Cape Town CBD. '
           'Questions or bulk orders? WhatsApp 082 082 9050 or get an instant quote on our website.')
FIT_CHECK = ('Not sure it fits? Check the model name on your printer (front or label at the back) or the code on your old cartridge, '
             'or send it to us on WhatsApp 082 082 9050 and we will confirm before you pay.')


def specs(i):
    out = {}
    for line in (i.get('specs') or '').split('\n'):
        if ':' in line:
            k, v = line.split(':', 1)
            out[k.strip()] = v.strip()
    return out


def clean_compat(c):
    c = (c or '').strip()
    if not c or re.search(r'Yiel|Pages|Pack|pack', c):
        return ''
    c = re.sub(r'\s+Only$', '', c, flags=re.I)
    toks = c.split()
    # Each token should look like a printer model (letters and digits).
    if not all(re.search(r'\d', t) and re.search(r'[A-Za-z]', t) for t in toks if t.upper() not in ('MAXIFY', 'PIXMA', 'I-SENSYS')):
        return ''
    return ', '.join(re.sub(r'(?i)(MAXIFY|PIXMA|I-SENSYS),', r'\1', ', '.join(toks)).split(', ')).replace('MAXIFY, ', 'MAXIFY ').replace('PIXMA, ', 'PIXMA ')


def models_from_name(i, code):
    found = []
    for m in re.finditer(r'\b((?:HL|DCP|MFC|LBP|MF|MP|SP|IM|TS|GX|G)-?[A-Z]?\d{3,4}[A-Za-z]{0,4}(?:/\d{3,4}[A-Za-z]{0,4})*)\b', i['name']):
        t = m.group(1)
        if code and t.replace('-', '').upper() in code.replace('-', '').upper():
            continue
        if t.upper().startswith(('SP', 'MP')) and len(found) == 0 and i['brand'] == 'Ricoh':
            found.append(t)  # Ricoh names carry the printer series
            continue
        found.append(t)
    return found


def build(i):
    s = specs(i)
    typ = s.get('Type', 'Product')
    code = s.get('Manufacturer code', i.get('mpn') or i['sku'])
    brand = i.get('brand') or ''
    colour = s.get('Colour', '')
    yld = s.get('Page yield (approx.)', '')
    cap = s.get('Capacity', '')
    genuine = 'genuine' in (i.get('description') or '').lower()
    name = RENAME.get(i['sku'], i['name'])

    if typ in CONSUMABLE:
        compat = clean_compat(i.get('compatible'))
        if not compat:
            compat = ', '.join(models_from_name(i, code))
        what = ' '.join(x for x in [('Genuine ' if genuine else '') + brand, colour.lower(), typ.lower()] if x).strip()
        short = f'{what[0].upper() + what[1:]} ({code})'
        short += f', approx. {yld}' if yld else ''
        short += f'. Fits {compat}.' if compat else '.'
        p1 = f'{what[0].upper() + what[1:]}, manufacturer code {code}.'
        if yld:
            p1 += f' Rated yield: approx. {yld}.'
        if typ == 'Drum unit':
            p1 += ' The drum unit works together with your toner cartridge and is replaced separately, less often than the toner.'
        if typ == 'Waste toner box':
            p1 += ' Collects used toner inside the printer; replace it when the printer asks for a new waste toner box.'
        p2 = f'Compatible printers: {compat}. ' + FIT_CHECK if compat else FIT_CHECK
        return name, short, '\n\n'.join([p1, p2, CLOSING])

    if typ in STORAGE:
        bits = [x for x in [cap, colour.lower() if colour else ''] if x and x.lower() not in name.lower()]
        short = f'{name}' + (f' — {", ".join(bits)}' if bits else '') + '.'
        p1 = f'{name} from {brand}.' if brand and not name.lower().startswith(brand.lower()) else f'{name}.'
        p1 += f' Type: {typ}.' + (f' Capacity: {cap}.' if cap else '') + (f' Colour: {colour}.' if colour else '')
        p1 += f' Manufacturer code: {code}.'
        return name, short, '\n\n'.join([p1, CLOSING])

    if typ == 'Battery':
        size = re.search(r'\b(AAA|AA|C|D|9V|CR\d{4}|LR\d+)\b', name, re.I)
        short = f'{name}.' + (f' Size: {size.group(1).upper()}.' if size else '')
        p1 = f'{name}. ' + (f'Battery size: {size.group(1).upper()}. ' if size else '') + f'Manufacturer code: {code}.'
        return name, short, '\n\n'.join([p1, CLOSING])

    if typ in ('Label tape', 'Labels', 'Labelling machine', 'Labelling accessory'):
        width = re.search(r'(\d+(?:\.\d+)?)\s?mm', name, re.I)
        short = (f'Genuine ' if genuine else '') + f'{name} ({code}).'
        p1 = short + (f' Width: {width.group(1)}mm.' if width and typ == 'Label tape' else '')
        p2 = 'Not sure it fits your labeller? Send us the model on WhatsApp 082 082 9050 and we will confirm.' if typ != 'Labelling machine' else ''
        return name, short, '\n\n'.join(x for x in [p1, p2, CLOSING] if x)

    if typ == 'Cleaning':
        size = re.search(r'(\d+(?:\.\d+)?\s?(?:L|ml|kg|g)|x\s?\d+)\b', name, re.I)
        short = f'{name}' + (f' — {size.group(1)}' if size and size.group(1) not in name[-6:] else '') + '. For offices, schools and workplaces.'
        p1 = f'{name}' + (f' by {brand}' if brand and brand.lower() not in name.lower() else '') + f'. Product code: {code}. Suitable for offices, schools and workplaces; bulk quantities available on request.'
        return name, short, '\n\n'.join([p1, CLOSING])

    short = f'{name}' + (f' ({colour})' if colour else '') + '.'
    p1 = f'{name}' + (f' from {brand}' if brand and brand.lower() not in name.lower() else '') + f'. Type: {typ.lower()}. Manufacturer code: {code}.'
    return name, short, '\n\n'.join([p1, CLOSING])


rows = []
for i in items:
    sku = i['sku']
    needs_desc = len((i.get('description') or '').strip()) < 80
    hide = sku in HIDE_DUP or sku in HIDE_UNPRICED
    if not (needs_desc or hide or sku in RENAME):
        continue
    name, short, desc = build(i)
    keep = (needs_desc or sku in RENAME) and not hide
    rows.append([sku, name if sku in RENAME else '', short if keep else '', desc if keep else '',
                 'no' if hide else '', 'Hidden: duplicate' if sku in HIDE_DUP else 'Hidden: no price' if sku in HIDE_UNPRICED else ''])
    if needs_desc and not hide:
        i['short'], i['description'] = short, desc
    if sku in RENAME:
        i['name'] = name

wb = openpyxl.Workbook()
ws = wb.active
ws.title = 'Catalogue clean-up'
ws.append(['SKU', 'Product name', 'Short description', 'Full description', 'Visible', 'Note (ignored)'])
for r in rows:
    ws.append(r)
for c in ws[1]:
    c.font = Font(bold=True, color='FFFFFF')
    c.fill = PatternFill('solid', fgColor='1A2F45')
for col, w in zip('ABCDEF', [18, 48, 60, 90, 9, 20]):
    ws.column_dimensions[col].width = w
for row in ws.iter_rows(min_row=2):
    for c in row:
        c.alignment = Alignment(wrap_text=True, vertical='top')
ws.freeze_panes = 'B2'
wb.save(REPO + '/dist/Catalogue-cleanup-descriptions.xlsx')
if '--json' in sys.argv:
    json.dump(items, open(REPO + '/store/app/seed/catalogue.json', 'w'), ensure_ascii=False, indent=0)
print(len(rows), 'rows')
