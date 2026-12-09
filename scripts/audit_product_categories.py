import json, urllib.request, collections
from pathlib import Path
def catalog(origin):
    url=origin+'/wp-json/elcuquet-pwa/v1/catalog'
    with urllib.request.urlopen(urllib.request.Request(url,headers={'User-Agent':'ElCuquet-Assignment-Audit'}),timeout=60) as response:
        assert response.url==url
        data=json.load(response)
    assert data['source']==origin
    return data
prod=catalog('https://elcuquet.net')
stage=catalog('https://pruebas-app.elcuquet.net')
def index(rows,key):
    out=collections.defaultdict(list)
    for p in rows:
        k=str(p.get(key) or '').strip()
        if k: out[k].append(p)
    return out
sku=index(prod['products'],'sku')
slug=index(prod['products'],'slug')
stage_sku=index(stage['products'],'sku')
stage_slug=index(stage['products'],'slug')
byid={p['id']:p for p in prod['products']}
alias={'chuches-y-dulces':'especialidades-con-chuches','regalos-personalizados':'detalles-personalizados'}
def cats(p):return {alias.get(c.get('slug'),c.get('slug')) for c in p.get('categories',[]) if c.get('slug')}
proposals=[]; review=[]; matched=0
for p in stage['products']:
    candidates=[]
    for key,idx,sidx in [('sku',sku,stage_sku),('slug',slug,stage_slug)]:
        k=str(p.get(key) or '').strip()
        if k and len(idx[k])==len(sidx[k])==1:candidates.append((key,idx[k][0]))
    if not candidates or len({q['id'] for _,q in candidates})!=1:
        review.append({'stage_id':p['id'],'name':p['name'],'reason':'no unique match or conflicting identifiers','stage_categories':sorted(cats(p))});continue
    q=candidates[0][1]
    if q['name']!=p['name'] or q['type']!=p['type'] or (q.get('sku') and p.get('sku') and q['sku']!=p['sku']):
        review.append({'stage_id':p['id'],'production_id':q['id'],'name':p['name'],'reason':'identity discrepancy','stage_categories':sorted(cats(p))});continue
    matched+=1
    adds=cats(p)-cats(q)
    if adds:proposals.append({'production_id':q['id'],'stage_id':p['id'],'name':q['name'],'matched_by':[k for k,_ in candidates],'add_categories':sorted(adds),'existing_categories':sorted(cats(q))})
counts=collections.Counter(c for p in proposals for c in p['add_categories'])
report={'mode':'read only; additions proposed, never applied','production_count':len(prod['products']),'staging_count':len(stage['products']),'matched':matched,'review_count':len(review),'proposed_products':len(proposals),'additions_by_category':dict(counts),'proposals':proposals,'manual_review':review}
Path('product-category-audit.json').write_text(json.dumps(report,ensure_ascii=False,indent=2))
print(json.dumps({k:v for k,v in report.items() if k not in ('proposals','manual_review')},ensure_ascii=False))
for p in proposals:print('PROPOSAL',json.dumps(p,ensure_ascii=False))
for p in review:print('REVIEW',json.dumps(p,ensure_ascii=False))
