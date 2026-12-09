"""Deploy only the validated PWA files to the jailed FTPS root, with rollback."""
import ftplib
import hashlib
import io
import json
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

# Refuse to replace a newer live version. This check runs before any FTPS write.
candidate_version = json.loads(files["version.json"].read_text())["version"]
def version_parts(value):
    parts = value.split(".")
    assert len(parts) == 3 and all(part.isdecimal() for part in parts), value
    return tuple(map(int, parts))
live_url = "https://elcuquet.net/pwa/version.json"
with urllib.request.urlopen(
    urllib.request.Request(live_url, headers={"Cache-Control": "no-cache"}),
    timeout=30,
) as response:
    assert response.status == 200 and response.url == live_url
    live_version = json.loads(response.read(4096))["version"]
assert version_parts(candidate_version) >= version_parts(live_version), (
    f"Refusing production downgrade: candidate {candidate_version}, live {live_version}"
)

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
        for name in sorted(files, key=lambda n: (n == "version.json", n == "sw.js", n)):
            path = files[name]
            uploaded.append(name)  # Track before STOR: a failed transfer may truncate the target.
            with path.open("rb") as source:
                ftp.storbinary("STOR " + name, source)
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
        failures = []
        for name in reversed(uploaded):
            try:
                if name in backup:
                    ftp.storbinary("STOR " + name, io.BytesIO(backup[name]))
                    check = io.BytesIO()
                    ftp.retrbinary("RETR " + name, check.write)
                    assert check.getvalue() == backup[name], name
                elif name in {n.rsplit("/", 1)[-1] for n in ftp.nlst()}:
                    ftp.delete(name)  # Only files created by this failed attempt.
            except Exception as error:
                failures.append((name, str(error)))
        if failures:
            raise RuntimeError(f"Incomplete rollback: {failures}")
        raise
print("Production PWA verified; no checkout enabled.")
