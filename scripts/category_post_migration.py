import json, urllib.request
from pathlib import Path
plan=json.loads(Path('migration/category-plan.json').read_text())
base='https://elcuquet.net'
def get(path):
    url=base+path
    with urllib.request.urlopen(urllib.request.Request(url,headers={'User-Agent':'ElCuquet-PostMigration-Audit','Cache-Control':'no-cache'}),timeout=60) as r:
        assert r.url==url
        return json.load(r)
rows=[]
for page in range(1,20):
    batch=get('/wp-json/wc/store/v1/products/categories?hide_empty=false&per_page=100&page='+str(page))
    rows.extend(batch)
    if len(batch)<100: break
else: raise RuntimeError('pagination limit')
byid={r['id']:r['slug'] for r in rows}
by={r['slug']:r for r in rows}
assert len(by)==len(rows)
errors=[]
def check(slug,name=None,parent=None,verify_parent=False):
    row=by.get(slug)
    if not row: errors.append('Missing '+slug);return
    if name is not None and row['name']!=name: errors.append('Name mismatch '+slug)
    if verify_parent and byid.get(row['parent'])!=parent: errors.append('Parent mismatch '+slug)
for c in plan['creates']:check(c['slug'],c['name'],c['parent'],True)
for slug,name in plan['renames'].items():check(slug,name)
for parent,children in plan['moves'].items():
    for slug in children:check(slug,parent=parent,verify_parent=True)
for slug in plan['preserve']:check(slug)
snap=get('/wp-json/elcuquet-pwa/v1/catalog')
assert snap['source']==base
products=snap['products']
report={'category_count':len(rows),'expected_total_count':45,'errors':errors,'snapshot_updated':snap['updatedAt'],'snapshot_category_count':len(snap['categories']),'snapshot_matches_live':{(r['slug'],r['name'],r['parent']) for r in rows}=={(r['slug'],r['name'],r['parent']) for r in snap['categories']},'product_count':len(products),'nested_variations':sum(len(p.get('variantDetails',[])) for p in products)}
print(json.dumps(report,ensure_ascii=False,indent=2))
Path('category-post-migration.json').write_text(json.dumps(report,ensure_ascii=False,indent=2))
assert not errors, errors

# Verify native category thumbnails, including empty categories.
from urllib.parse import urlsplit
covers=[]
for slug in ('celebraciones-especiales','globos','alquiler-de-maquinas','decoracion-de-fiestas','especialidades-con-chuches','detalles-personalizados'):
    row=by[slug]; im=row.get('image') or {}; src=im.get('src') or ''
    covers.append({'slug':slug,'name':row['name'],'image':src,'local':urlsplit(src).scheme=='https' and urlsplit(src).hostname=='elcuquet.net','visible_in_snapshot':any(c['slug']==slug for c in snap['categories'])})
print('COVERS',json.dumps(covers,ensure_ascii=False))
report['covers']=covers
Path('category-post-migration.json').write_text(json.dumps(report,ensure_ascii=False,indent=2))
