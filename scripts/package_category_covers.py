import urllib.request, json, io, hashlib
from pathlib import Path
from PIL import Image
base='https://pruebas-app.elcuquet.net/wp-content/uploads/2026/11/'
items=[('celebraciones-especiales','categoria-69.png'),('globos','categoria-26.jpg'),('alquiler-de-maquinas','categoria-85.webp'),('decoracion-de-fiestas','categoria-87.jpg'),('especialidades-con-chuches','categoria-37.jpg'),('detalles-personalizados','categoria-35.png')]
out=Path('category-cover-package');out.mkdir(exist_ok=True)
report=[]
for slug,name in items:
    url=base+name
    with urllib.request.urlopen(urllib.request.Request(url,headers={'User-Agent':'ElCuquet-Cover-Migration'}),timeout=30) as r:
        assert r.url==url
        raw=r.read(15*1024*1024+1)
    assert len(raw)<=15*1024*1024
    with Image.open(io.BytesIO(raw)) as im:
        fmt=im.format; size=im.size; im.verify()
    assert fmt=={'.png':'PNG','.jpg':'JPEG','.webp':'WEBP'}[Path(name).suffix]
    dest=slug+Path(name).suffix
    (out/dest).write_bytes(raw)
    report.append({'slug':slug,'file':dest,'source_file':name,'dimensions':size,'format':fmt,'sha256':hashlib.sha256(raw).hexdigest()})
print(json.dumps(report,ensure_ascii=False,indent=2))
(out/'manifest.json').write_text(json.dumps(report,ensure_ascii=False,indent=2))
