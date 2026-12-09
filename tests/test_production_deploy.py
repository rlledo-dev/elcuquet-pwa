"""Exercise the actual deployment script with a fake FTPS server and HTTPS."""
import ftplib
import io
import json
import os
from pathlib import Path
import runpy
import tempfile
import unittest
from unittest.mock import patch
import urllib.parse
import urllib.request

SCRIPT = Path(__file__).resolve().parents[1] / "scripts/deploy_production_ftps.py"
NAMES = ("index.html","app.js","style.css","sw.js","manifest.webmanifest",
         "version.json","catalog.json","logo.jpeg","icon-180.png","icon-192.png","icon-512.png")

class Response(io.BytesIO):
    status = 200
    def __init__(self,url,data):
        super().__init__(data)
        self.url=url

class FakeFTP:
    def __init__(self, initial, fail=None):
        self.data=initial.copy()
        self.fail=fail
        self.writes=[]
    def __enter__(self): return self
    def __exit__(self,*args): pass
    def connect(self,*args): pass
    def login(self,*args): pass
    def prot_p(self): pass
    def cwd(self,path):
        if path!="/": raise ftplib.error_perm("denied")
    def pwd(self): return "/"
    def nlst(self): return list(self.data)
    def retrbinary(self,cmd,callback): callback(self.data[cmd[5:]])
    def storbinary(self,cmd,source):
        name=cmd[5:]
        raw=source.read()
        self.writes.append(name)
        if name==self.fail:
            self.data[name]=raw[:2]
            self.fail=None
            raise OSError("simulated partial transfer")
        self.data[name]=raw
    def delete(self,name): del self.data[name]

class DeploymentTests(unittest.TestCase):
    def simulate(self,scenario):
        initial={n:("old "+n).encode() for n in NAMES}
        initial["version.json"]=b'{"version":"0.1.37"}'
        initial["unrelated.txt"]=b"preserve"
        if scenario=="new_file": del initial["icon-180.png"]
        candidate={n:("new "+n).encode() for n in NAMES}
        candidate["version.json"]=b'{"version":"0.1.36"}' if scenario=="downgrade" else b'{"version":"0.1.38"}'
        ftp=FakeFTP(initial, "icon-180.png" if scenario in ("partial","new_file") else None)
        def https(req,timeout):
            url=req.full_url
            name=urllib.parse.urlsplit(url).path.rsplit("/",1)[-1]
            raw=ftp.data[name]
            if scenario=="verification" and "verify=" in url and name=="app.js":
                raw=b"wrong content"
            return Response(url,raw)
        cwd=os.getcwd()
        with tempfile.TemporaryDirectory() as tmp:
            try:
                os.chdir(tmp)
                d=Path("dist-production-preview")
                d.mkdir()
                for n,data in candidate.items(): (d/n).write_bytes(data)
                with patch.dict(os.environ,{"FTP_SERVER":"elcuquet-net.espacioseguro.com","FTP_USERNAME":"pwa-real","FTP_PASSWORD":"fake"}), patch.object(ftplib,"FTP_TLS",return_value=ftp), patch.object(urllib.request,"urlopen",side_effect=https), patch("time.sleep"):
                    if scenario=="success":
                        runpy.run_path(str(SCRIPT))
                    else:
                        with self.assertRaises((OSError,RuntimeError,AssertionError)):
                            runpy.run_path(str(SCRIPT))
            finally:
                os.chdir(cwd)
        if scenario=="success":
            self.assertEqual(ftp.data,{**initial,**candidate})
            self.assertEqual(ftp.writes[-2:],["sw.js","version.json"])
        else:
            self.assertEqual(ftp.data,initial)
            if scenario=="downgrade": self.assertEqual(ftp.writes,[])
            else: self.assertTrue(ftp.writes)
    def test_success(self): self.simulate("success")
    def test_partial_existing_file(self): self.simulate("partial")
    def test_partial_new_file(self): self.simulate("new_file")
    def test_https_mismatch(self): self.simulate("verification")
    def test_downgrade(self): self.simulate("downgrade")

if __name__=="__main__": unittest.main(verbosity=2)
