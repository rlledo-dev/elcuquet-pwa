"""Build an isolated production preview. No network, no deployment, no checkout."""
import json
from pathlib import Path
import re
import shutil
import sys

ROOT = Path(__file__).resolve().parents[1]
OUT = ROOT / 'dist-production-preview'
ORIGIN = 'https://elcuquet.net'
STAGING = 'https://pruebas-app.elcuquet.net'

def replace_once(s, old, new):
    if s.count(old) != 1:
        raise ValueError(f'Expected exactly one occurrence: {old[:100]}')
    return s.replace(old, new, 1)

def build():
    if OUT.exists():
        shutil.rmtree(OUT)
    OUT.mkdir()
    js = (ROOT / 'app.js').read_text()
    # Remove staging-only category images, do not infer production IDs.
    js, n = re.subn(r"forced=\(\{[^\n]*?\}\)\[String\(c\.id\)\]\|\|'',", "forced='',", js)
    assert n == 1, 'Category overrides changed'
    js = replace_once(js, "norm(c.name)==='celebraciones especiales'?'Montajes completos':text(c.name)", "text(c.name)")
    js = replace_once(js, "norm(c.name)==='globos'?'Arco de globos en una puerta de entrada':text(c.name)", "text(c.name)")
    assert js.count('p.id+" · "+text(p.name)') == 2
    js = js.replace('p.id+" · "+text(p.name)', 'text(p.name)')
    js = js.replace(STAGING, ORIGIN).replace(r'pruebas-app\.elcuquet\.net', r'elcuquet\.net')
    js = js.replace('elcuquet-cart-test-v1','elcuquet-cart-production-preview-v1').replace('elcuquet-live-catalog-v1','elcuquet-production-preview-catalog-v1')
    js = replace_once(js, "cartItems.length&&location.origin==='https://elcuquet.net'", "false")
    # Remove every checkout network action from the preview, not just its button.
    start = js.index('async function checkoutCart(){')
    assert js[start:].rstrip().endswith('}'), 'Unexpected code after checkout'
    js = js[:start] + "async function checkoutCart(){return;}\n"
    js = js.replace('CATÁLOGO DE PRUEBAS','CATÁLOGO REAL · VISTA PREVIA').replace(' (catálogo de pruebas, sin compras)',' (vista previa, compras desactivadas)').replace('de pruebas','real').replace(' en pruebas','').replace('Catálogo real','Catálogo real · Vista previa')
    (OUT / 'app.js').write_text(js)
    html = (ROOT / 'index.html').read_text()
    html = html.replace('Catálogo y checkout de pruebas, sin cobros reales.','Vista previa del catálogo real. Compras desactivadas.')
    html = html.replace('El Cuquet · Catálogo de pruebas','El Cuquet · Vista previa').replace('ESPACIO DE PRUEBAS · Sin cobros reales','VISTA PREVIA · Compras desactivadas')
    html = html.replace('Cargando el catálogo de pruebas','Cargando el catálogo real').replace('Primera PWA de pruebas.','Vista previa de producción.')
    html = html.replace('Catálogo procedente exclusivamente de la tienda de pruebas.','Catálogo procedente exclusivamente de la tienda real.')
    html = html.replace('Precios y disponibilidad orientativos de pruebas.','Precios y disponibilidad sujetos a confirmación.')
    html = html.replace('El checkout utiliza la tienda de pruebas; los precios, el stock y la entrega se validan allí. No confirmes un pedido de prueba sin revisar la pasarela.','Las compras están desactivadas en esta vista previa.')
    html = html.replace('Catálogo y checkout de pruebas','Vista previa del catálogo real').replace('El checkout está disponible solo en la PWA alojada en la tienda de pruebas.','Las compras están desactivadas en esta vista previa.')
    html = html.replace('<meta charset="utf-8">','<meta charset="utf-8"><meta name="robots" content="noindex,nofollow">')
    (OUT / 'index.html').write_text(html)
    sw = (ROOT / 'sw.js').read_text().replace('elcuquet-pwa-', 'elcuquet-production-preview-pwa-')
    (OUT / 'sw.js').write_text(sw)
    manifest = json.loads((ROOT / 'manifest.webmanifest').read_text())
    manifest.update(name='El Cuquet · Vista previa', description='Vista previa del catálogo real. Compras desactivadas.')
    (OUT / 'manifest.webmanifest').write_text(json.dumps(manifest,ensure_ascii=False))
    for name in ('style.css','version.json'):
        shutil.copyfile(ROOT / name, OUT / name)
    # Keep the dock styling already published in the real PWA.
    css = OUT / 'style.css'
    glass = (ROOT / 'scripts' / 'production-glass.css').read_text()
    assert 'Production Liquid Glass' not in css.read_text()
    css.write_text(css.read_text().rstrip() + '\n\n' + glass)
    for p in OUT.iterdir():
        if p.suffix in ('.png','.jpeg'):
            assert p.stat().st_size > 0, p.name
            continue
        s = p.read_text()
        assert 'pruebas-app' not in s and 'rlledo-dev.github.io' not in s, p.name
    assert "method:'POST'" not in js and '/add-item' not in js and '/remove-item' not in js
    assert ORIGIN + '/wp-json/elcuquet-pwa/v1/catalog' in js
    assert "next.source==='https://elcuquet.net'" in js
    print('Production preview built (brand assets supplied by validation workflow, no deployment).')

if __name__ == '__main__':
    build()
