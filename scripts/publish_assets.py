import datetime
import io
import json
import os
import pathlib
import urllib.request
from PIL import Image, ImageDraw

OUT = pathlib.Path('dist')
PAGES = 'https://rlledo-dev.github.io/elcuquet-pwa/'
DINAHOSTING = 'https://pruebas-app.elcuquet.net/app/'
LIVE = 'https://pruebas-app.elcuquet.net/wp-json/elcuquet-pwa/v1/catalog'
target = os.environ.get('PWA_PUBLISH_TARGET', 'pages')
if target not in ('pages', 'dinahosting'):
    raise ValueError('Unknown publication target')
backup = DINAHOSTING if target == 'dinahosting' else PAGES

def download(url):
    request = urllib.request.Request(url, headers={
        'User-Agent': 'ElCuquet-PWA-Publisher', 'Cache-Control': 'no-cache'})
    with urllib.request.urlopen(request, timeout=20) as response:
        return response.read()

def valid(raw):
    x = json.loads(raw)
    if x['source'] != 'https://pruebas-app.elcuquet.net':
        raise ValueError('Unexpected catalog source')
    if not all(isinstance(x[k], list) and x[k] for k in ('products', 'categories')):
        raise ValueError('Empty or invalid catalog')
    stamp = datetime.datetime.fromisoformat(x['updatedAt'].replace('Z', '+00:00'))
    if stamp.tzinfo is None:
        raise ValueError('Catalog timestamp has no timezone')
    return raw, stamp

candidates = []
for url in (LIVE, backup + 'catalog.json'):
    try:
        raw, stamp = valid(download(url))
        candidates.append((stamp, raw, url))
    except Exception as e:
        print('Catalog unavailable:', url, str(e))
if not candidates:
    raise RuntimeError('No valid catalog; refusing publication')
stamp, raw, url = max(candidates, key=lambda x: x[0])
(OUT / 'catalog.json').write_bytes(raw)
print('Catalog selected:', url, stamp.isoformat())

for name in ('logo.jpeg', 'icon-180.png', 'icon-192.png', 'icon-512.png'):
    try:
        raw = download(backup + name)
        with Image.open(io.BytesIO(raw)) as im:
            im.verify()
        with Image.open(io.BytesIO(raw)) as im:
            if name != 'logo.jpeg':
                size = int(name.split('-')[1].split('.')[0])
                if im.size != (size, size) or im.format != 'PNG':
                    raise ValueError('Invalid icon size or format')
            elif im.format != 'JPEG':
                raise ValueError('Invalid logo format')
        (OUT / name).write_bytes(raw)
    except Exception:
        if target == 'dinahosting':
            raise RuntimeError('Missing valid existing brand asset: ' + name)
        print('Could not retrieve', name)
        size = 512 if name == 'logo.jpeg' else int(name.split('-')[1].split('.')[0])
        im = Image.new('RGB', (size, size), 'white')
        d = ImageDraw.Draw(im)
        d.text((size//2, size//2), 'El Cuquet', fill='#e82e87', anchor='mm')
        im.save(OUT / name)
