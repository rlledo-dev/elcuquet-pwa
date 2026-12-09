"""Deploy only the validated PWA files to the jailed FTPS root, with rollback."""
import ftplib
import hashlib
import io
import os
from pathlib import Path
import ssl
import time
import urllib.request

host = os.environ["FTP_SERVER"]
user = os.environ["FTP_USERNAME"]
password = os.environ["FTP_PASSWORD"].rstrip("\r\n")
assert host == "elcuquet-net.espacioseguro.com" and user == "pwa-real" and password
directory = Path("dist-production-preview")
expected = {"index.html", "app.js", "style.css", "sw.js", "manifest.webmanifest",
            "version.json", "catalog.json", "logo.jpeg", "icon-180.png",
            "icon-192.png", "icon-512.png"}
files = {p.name: p for p in directory.iterdir()}
assert set(files) == expected
assert all(p.is_file() and p.stat().st_size for p in files.values())

with ftplib.FTP_TLS(context=ssl.create_default_context(), timeout=30) as ftp:
    ftp.connect(host, 21)
    ftp.login(user, password)
    ftp.prot_p()
    ftp.cwd("/")
    assert ftp.pwd() == "/"
    try:
        ftp.cwd("/wp-admin")
    except ftplib.error_perm:
        pass
    else:
        raise RuntimeError("FTPS account is not restricted to the PWA")
    ftp.cwd("/")
    existing = {name.rsplit("/", 1)[-1] for name in ftp.nlst()}
    backup = {}
    for name in files:
        if name in existing:
            buffer = io.BytesIO()
            ftp.retrbinary("RETR " + name, buffer.write)
            backup[name] = buffer.getvalue()
    uploaded = []
    try:
        for name, path in files.items():
            with path.open("rb") as source:
                ftp.storbinary("STOR " + name, source)
            uploaded.append(name)
        for name, path in files.items():
            url = "https://elcuquet.net/pwa/" + name + "?verify=" + str(time.time_ns())
            for attempt in range(3):
                with urllib.request.urlopen(urllib.request.Request(url, headers={"Cache-Control": "no-cache"}), timeout=30) as response:
                    assert response.status == 200 and response.url == url
                    observed = response.read()
                if hashlib.sha256(observed).digest() == hashlib.sha256(path.read_bytes()).digest():
                    break
                time.sleep(2)
            else:
                raise RuntimeError("Published file differs: " + name)
    except Exception:
        for name in uploaded:
            if name in backup:
                ftp.storbinary("STOR " + name, io.BytesIO(backup[name]))
            else:
                ftp.delete(name)  # Only files created by this failed attempt.
        raise
print("Production PWA verified; no checkout enabled.")
