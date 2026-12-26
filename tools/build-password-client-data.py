"""Reproduce public client policy data. Never accepts private passwords."""
import hashlib, json, sys, unicodedata, urllib.request
from pathlib import Path
root = Path(__file__).resolve().parents[1]
manifest = json.loads((root / 'resources/security/password-list-manifest.json').read_text())
target = root / 'resources/security/password-client-data.json'
if '--download' in sys.argv:
    url = 'https://raw.githubusercontent.com/danielmiessler/SecLists/' + manifest['commit'] + '/' + manifest['path']
    data = urllib.request.urlopen(url, timeout=30).read()
    if hashlib.sha256(data).hexdigest() != manifest['source_sha256']:
        raise SystemExit('A nyilvanos forras integritasa nem megfelelo.')
    words = sorted({unicodedata.normalize('NFC', w.casefold()) for w in data.decode().splitlines() if 15 <= len(w) <= 1024})
    # Full Unicode case folding differs from lowercasing for these public characters.
    folds = {chr(i): chr(i).casefold() for i in range(sys.maxunicode + 1) if chr(i).casefold() != chr(i).lower()}
    target.write_text(json.dumps({'server_sha256': manifest['artifact_sha256'], 'words': words, 'folds': folds}, ensure_ascii=True, separators=(',', ':')) + '\n', encoding='utf8')
client = json.loads(target.read_text())
hashes = sorted({hashlib.sha256(w.encode()).hexdigest() for w in client['words']})
digest = hashlib.sha256(('\n'.join(hashes) + '\n').encode()).hexdigest()
if digest != manifest['artifact_sha256'] or client['server_sha256'] != digest:
    raise SystemExit('A kliens es szerver nyilvanos listaja elter.')
print('Azonos nyilvanos kliens/szerver lista:', len(hashes))
