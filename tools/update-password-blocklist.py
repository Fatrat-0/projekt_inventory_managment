"""Verify or reproduce the pinned public list. Never accepts a user's password."""
import argparse,hashlib,json,re,unicodedata,urllib.request
from pathlib import Path
root=Path(__file__).resolve().parents[1]
manifest=json.loads((root/'resources/security/password-list-manifest.json').read_text())
args=argparse.ArgumentParser();args.add_argument('--download',action='store_true');options=args.parse_args()
artifact=root/'resources/security/common-passwords.sha256'
if options.download:
    source='https://raw.githubusercontent.com/danielmiessler/SecLists/'+manifest['commit']+'/'
    data=urllib.request.urlopen(source+manifest['path'],timeout=30).read()
    if hashlib.sha256(data).hexdigest()!=manifest['source_sha256']:raise SystemExit('A forras integritasa nem megfelelo.')
    policy=(root/'app/Support/PasswordPolicy.php').read_text()
    low=int(re.search(r'const MIN = (\d+)',policy).group(1));high=int(re.search(r'const MAX = (\d+)',policy).group(1))
    hashes=sorted({hashlib.sha256(unicodedata.normalize('NFC',word.casefold()).encode()).hexdigest() for word in data.decode().splitlines() if low<=len(word)<=high})
    content=('\n'.join(hashes)+'\n').encode()
    if hashlib.sha256(content).hexdigest()!=manifest['artifact_sha256']:raise SystemExit('A szarmaztatott lista elter. Felulvizsgalat szukseges; nincs feluliras.')
    artifact.write_bytes(content)
if hashlib.sha256(artifact.read_bytes()).hexdigest()!=manifest['artifact_sha256']:raise SystemExit('A helyi lista serult.')
if hashlib.sha256((root/'resources/security/SecLists-LICENSE.txt').read_bytes()).hexdigest()!=manifest['license_sha256']:raise SystemExit('A licencfajl integritasa nem megfelelo.')
print('Helyi lista ellenorizve. Elemszam:',manifest['entries'])
