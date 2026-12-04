"""Download attributed Commons fixtures once; the PHP seeder runs offline."""
import html
import json
import re
import time
import urllib.parse
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / 'database/seeders/assets/cafe'
FILES = {'CF50-11': 'Cold brew coffee.jpg', 'CF50-16': 'Matcha latte.jpg', 'CF50-22': 'Lychee tea.jpg', 'CF50-24': 'Mango lassi.jpg', 'CF50-25': 'Strawberry smoothie.jpg'}
HEADERS = {'User-Agent': 'KasirAjaDemo/1.0 (local development fixtures; Wikimedia Commons attribution retained)'}


def fetch(url, binary=False):
    for attempt in range(2):
        try:
            with urllib.request.urlopen(urllib.request.Request(url, headers=HEADERS), timeout=12) as response:
                body = response.read()
                return body if binary else json.loads(body)
        except Exception:
            if attempt == 1:
                raise
            time.sleep(2 + attempt * 3)


def plain(value):
    return html.unescape(re.sub('<[^>]+>', '', value or '')).strip()


def download(product):
    target = OUT / (product['code'] + '.jpg')
    credit = OUT / (product['code'] + '.json')
    if target.exists() and credit.exists():
        cached = json.loads(credit.read_text(encoding='utf-8'))
        if cached.get('metadata_version') == 2 and (product['code'] not in FILES or urllib.parse.unquote(cached['source_page']).endswith(FILES[product['code']])):
            return cached
    aliases = {'Matcha latte': 'Matcha', 'Cold brew coffee': 'Coffee', 'Coffee grinder': 'Burr mill', 'Continental breakfast': 'Breakfast', 'Kopi susu': 'White coffee', 'Spaghetti alla bolognese': 'Bolognese sauce', 'Mango': 'Lassi'}
    title = aliases.get(product['wikipedia'], product['wikipedia'])
    page = {} if product['code'] in FILES else fetch('https://en.wikipedia.org/api/rest_v1/page/summary/' + urllib.parse.quote(title.replace(' ', '_')))
    original = page.get('originalimage', {}).get('source', 'https://upload.wikimedia.org/wikipedia/commons/' + FILES.get(product['code'], ''))
    if '/commons/' not in original:
        raise ValueError('Not a Commons image: ' + title)
    filename = FILES.get(product['code']) or urllib.parse.unquote(original.split('?')[0].rsplit('/', 2)[-2] if '/thumb/' in original else original.split('?')[0].rsplit('/', 1)[1])
    source_page = 'https://commons.wikimedia.org/wiki/File:' + urllib.parse.quote(filename)
    document = html.unescape(fetch(source_page, binary=True).decode('utf-8'))
    license_links = re.findall(r'class="licensetpl_link"[^>]*>(.*?)</span>', document, re.S)
    short_names = [plain(value) for value in re.findall(r'class="licensetpl_short"[^>]*>(.*?)</span>', document, re.S)]
    license_url = next((plain(value) for value in license_links if 'creativecommons.org/' in value), '')
    if not license_url and any('public domain' in name.lower() for name in short_names):
        license_url = 'https://commons.wikimedia.org/wiki/Commons:Public_domain'
    license_name = ('CC ' + license_url.split('/licenses/')[1].strip('/').replace('/', ' ').upper()) if '/licenses/' in license_url else 'Public domain / CC0'
    author_match = re.search(r'id="fileinfotpl_aut"[^>]*>.*?</td>\s*<td[^>]*>(.*?)</td>', document, re.S)
    author = plain(author_match.group(1)) if author_match else ''
    if not license_url:
        raise ValueError('Review license: ' + title + ' / ' + license_name)
    if not author and 'Public domain' not in license_name:
        raise ValueError('Review author: ' + title)
    image_url = page.get('thumbnail', {}).get('source') or re.search(r'<meta property="og:image" content="([^"]+)"', document).group(1)
    if not target.exists():
        target.write_bytes(fetch(image_url, binary=True))
    record = {'metadata_version': 2, 'code': product['code'], 'product': product['name'], 'source_page': source_page, 'image_url': image_url,
              'author': author, 'license': license_name,
              'license_url': license_url, 'caption': page.get('description', '')}
    credit.write_text(json.dumps(record, ensure_ascii=False, indent=2), encoding='utf-8')
    print(product['code'], product['name'], license_name, flush=True)
    return record


if __name__ == '__main__':
    OUT.mkdir(parents=True, exist_ok=True)
    products = json.loads((ROOT / 'database/seeders/data/cafe-products.json').read_text(encoding='utf-8'))['products']
    credits = []
    errors = []
    for product in products:
        try:
            credits.append(download(product))
        except Exception as error:
            errors.append(product['code'] + ': ' + str(error))
    (OUT / 'credits.json').write_text(json.dumps(sorted(credits, key=lambda item: item['code']), ensure_ascii=False, indent=2), encoding='utf-8')
    if errors:
        raise SystemExit('\n'.join(errors))
    entries = []
    for credit in sorted(credits, key=lambda item: item['code']):
        entries.append('<li><h2>' + html.escape(credit['product']) + '</h2><p>' + html.escape(credit['author'] or 'Public domain') + ' · <a href="' + html.escape(credit['license_url'], quote=True) + '">' + html.escape(credit['license']) + '</a> · <a href="' + html.escape(credit['source_page'], quote=True) + '">Sumber foto</a></p></li>')
    document = '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Atribusi foto demo KasirAja</title><style>body{font:16px/1.6 system-ui;margin:40px auto;padding:0 24px;max-width:900px;color:#1c1d1d}h2{font-size:18px;margin-bottom:4px}li{padding:12px 0;border-bottom:1px solid #e5e5e5}a{color:#006d0c;overflow-wrap:anywhere}</style><h1>Atribusi foto demo KasirAja</h1><p>50 gambar ilustratif untuk fixture sintetis kafe. Foto sumber tidak selalu menampilkan sajian yang persis sama. Berkas demo dikonversi ke WebP dan diperkecil tanpa mengubah isi foto. Hak cipta dan lisensi masing-masing sumber tetap berlaku.</p><ol>' + ''.join(entries) + '</ol></html>'
    (ROOT / 'public/demo-image-credits.html').write_text(document, encoding='utf-8')
    print('50 gambar dan atribusi tersimpan lokal.')
