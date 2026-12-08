#!/usr/bin/env python3
"""Maintainer-only release builder. No customer runtime dependency."""
from pathlib import Path, PurePosixPath
import hashlib
import subprocess
import zipfile

ROOT = Path(__file__).resolve().parents[1]
VERSION = (ROOT / 'VERSION').read_text().strip()
if VERSION != '1.0.0-rc.1':
    raise SystemExit('Unexpected release version')
OUT = ROOT / 'dist'
OUT.mkdir(exist_ok=True)

runtime = ["helper.php","QueryHelper.php","LogHelper/LogHelper.php","Utilities/DateHelper.php","Utilities/NumberHelper.php","Utilities/StringHelper.php","Utilities/ValidationHelper.php","SessionHelper/SessionHelper.php","EnvHelper/EnvHelper.php","LicenseHelper/LicenseHelper.php","ComponentHelper/ComponentHelper.php","ComponentHelper/assets/component-helper.css","ComponentHelper/assets/component-helper.js"]
tracked = subprocess.check_output(['git', 'ls-files', '-z'], cwd=ROOT).decode().split('\0')
tracked = sorted(set(x for x in tracked if x))
def sensitive(name):
    p = PurePosixPath(name)
    return any(x == '.env' or (x.startswith('.env.') and x != '.env.example') for x in p.parts) or p.suffix.lower() in {'.lic','.pem','.key','.log','.pfx','.p12'}

if any(sensitive(p) for p in tracked):
    raise SystemExit('Potential sensitive tracked files: release blocked')
def customer_example(p):
    if not p.startswith(('examples/login-crud/', 'examples/license-client/', 'examples/component-demo/')):
        return False
    return not PurePosixPath(p).name.endswith(('.py',)) and PurePosixPath(p).name != 'create-admin.php'
docs = [p for p in tracked if p.startswith('docs/') and p.endswith('.md')]
meta = ['VERSION','RELEASE.md','README.md','.gitignore']
customer = runtime + meta + docs + [p for p in tracked if customer_example(p)]
vendor = ['VERSION','RELEASE.md','.gitignore','EnvHelper/EnvHelper.php','docs/EnvHelper.md','docs/LicenseHelper.md'] + [p for p in tracked if p.startswith('examples/license-server/')]
full = [p for p in tracked if not p.startswith(('.github/', 'dist/'))]
def package(label, paths):
    files = sorted(set(paths))
    assert all(p in tracked and not sensitive(p) for p in files)
    if label == 'runtime':
        assert not any('license-server/' in p or 'LicenseIssuer' in p for p in files)
    name = 'PHP_Helper-' + VERSION + '-' + label + '.zip'
    with zipfile.ZipFile(OUT / name, 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        for path in files:
            src = ROOT / path
            if not src.is_file() or src.is_symlink():
                raise SystemExit('Invalid source: ' + path)
            z.write(src, 'PHP_Helper/' + path)
    with zipfile.ZipFile(OUT / name) as z:
        if z.testzip() is not None or len(z.namelist()) != len(files):
            raise SystemExit('Invalid archive')
    print(name, len(files), 'files')
    return name
names = [package('full',full),package('runtime',customer),package('license-vendor',vendor)]
(OUT / 'SHA256SUMS.txt').write_text(''.join(hashlib.sha256((OUT/n).read_bytes()).hexdigest()+'  '+n+'\n' for n in names))
