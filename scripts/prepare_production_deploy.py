"""Prepare the real catalog and brand assets for the isolated production build."""
import datetime
import json
import urllib.request
from pathlib import Path
from PIL import Image

out = Path("dist-production-preview")
source = "https://pruebas-app.elcuquet.net/app/"
for name in ("logo.jpeg", "icon-180.png", "icon-192.png", "icon-512.png"):
    asset_url = ("https://elcuquet.net/pwa/icon-512.png" if name == "icon-512.png"
                 else source + name)
    with urllib.request.urlopen(asset_url, timeout=30) as response:
        assert response.status == 200 and response.url == asset_url
        data = response.read(5 * 1024 * 1024 + 1)
    assert 0 < len(data) <= 5 * 1024 * 1024
    (out / name).write_bytes(data)
    try:
        with Image.open(out / name) as image:
            if name == "logo.jpeg":
                assert image.format == "JPEG"
            else:
                size = int(name.split("-")[1].split(".")[0])
                assert image.format == "PNG" and image.size == (size, size)
            image.verify()
    except (OSError, AssertionError):
        if name != "icon-512.png":
            raise
        # The staging 512px file is truncated; derive a valid icon from the verified 192px brand asset.
        with Image.open(out / "icon-192.png") as original:
            original.resize((512, 512), Image.Resampling.LANCZOS).save(out / name, format="PNG")
        with Image.open(out / name) as image:
            assert image.size == (512, 512) and image.format == "PNG"
            image.verify()
        print("Rebuilt icon-512.png from verified icon-192.png")

manifest = out / "manifest.webmanifest"
data = json.loads(manifest.read_text())
data.update(id="/pwa/", scope="/pwa/", start_url="/pwa/", name="El Cuquet",
            description="Catálogo de El Cuquet. Compras desactivadas.")
manifest.write_text(json.dumps(data, ensure_ascii=False))
app = out / "app.js"
app.write_text(app.read_text().replace("elcuquet-cart-production-preview-v1", "elcuquet-pwa-real-cart-v1")
               .replace("elcuquet-production-preview-catalog-v1", "elcuquet-pwa-real-catalog-v1"))
sw = out / "sw.js"
sw.write_text(sw.read_text().replace("elcuquet-production-preview-pwa-", "elcuquet-real-pwa-"))

url = "https://elcuquet.net/wp-json/elcuquet-pwa/v1/catalog"
with urllib.request.urlopen(urllib.request.Request(url, headers={"Cache-Control": "no-cache"}), timeout=60) as response:
    assert response.status == 200 and response.url == url
    catalog = json.load(response)
assert catalog["source"] == "https://elcuquet.net" and catalog["products"] and catalog["categories"]
age = (datetime.datetime.now(datetime.timezone.utc) -
       datetime.datetime.fromisoformat(catalog["updatedAt"].replace("Z", "+00:00"))).total_seconds()
assert -120 <= age <= 1800, age
raw = json.dumps(catalog, ensure_ascii=False)
assert "pruebas-app.elcuquet.net" not in raw
(out / "catalog.json").write_text(raw)
assert "/add-item" not in app.read_text() and "method:'POST'" not in app.read_text()
assert all(f.is_file() and f.stat().st_size > 0 for f in out.iterdir())
