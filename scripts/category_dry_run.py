import json
import urllib.request
from pathlib import Path
from copy import deepcopy

ROOT=Path(__file__).resolve().parents[1]
plan=json.loads((ROOT/'migration/category-plan.json').read_text())
origin='https://elcuquet.net'
url=origin+'/wp-json/elcuquet-pwa/v1/catalog'
with urllib.request.urlopen(urllib.request.Request(url,headers={'User-Agent':'ElCuquet-Category-DryRun'}),timeout=60) as response:
    assert response.url==url
    snapshot=json.load(response)
assert snapshot['source']==origin
rows=snapshot['categories']
assert len({r['id'] for r in rows})==len(rows)
assert len({r['slug'] for r in rows})==len(rows)
byid={r['id']:r['slug'] for r in rows}
before={r['slug']:{'id':r['id'],'name':r['name'],'parent':byid[r['parent']] if r['parent'] else None} for r in rows}
after=deepcopy(before)
changes=[]
for row in plan['creates']:
    slug=row['slug']
    assert slug not in after, ('already exists',slug)
    after[slug]={'id':None,'name':row['name'],'parent':row['parent']}
    changes.append({'operation':'create','slug':slug,'after':after[slug]})
for slug,name in plan['renames'].items():
    assert slug in after
    old=after[slug]['name']
    after[slug]['name']=name
    if old!=name: changes.append({'operation':'rename','slug':slug,'before':old,'after':name})
for parent,children in plan['moves'].items():
    assert parent in after
    for slug in children:
        assert slug in after
        old=after[slug]['parent']
        after[slug]['parent']=parent
        if old!=parent: changes.append({'operation':'move','slug':slug,'before':old,'after':parent})
for slug in after:
    seen={slug}
    parent=after[slug]['parent']
    while parent is not None:
        assert parent in after and parent not in seen, ('invalid hierarchy',slug,parent)
        seen.add(parent)
        parent=after[parent]['parent']
for slug in plan['preserve']:
    assert before[slug]==after[slug], ('protected category changed',slug)
assert all(after[s]['id']==row['id'] for s,row in before.items())
assert set(before)<=set(after)
def tree(parent=None):
    return [{'slug':s,'name':row['name'],'children':tree(s)} for s,row in sorted(after.items()) if row['parent']==parent]
report={'mode':'simulation only','source':origin,'updatedAt':snapshot['updatedAt'],'before_count':len(before),'after_count':len(after),'changes':changes,'tree':tree(),'product_assignments_modified':0}
Path('category-dry-run.json').write_text(json.dumps(report,ensure_ascii=False,indent=2))
print(json.dumps(report,ensure_ascii=False,indent=2))
