#!/usr/bin/env python3
"""Maintainer-only builder: no Python files or runtime dependency in release ZIPs."""
from pathlib import Path, PurePosixPath
import hashlib
import re
import subprocess
import zipfile

ROOT = Path(__file__).resolve().parents[1]
VERSION = (ROOT / 'VERSION').read_text().strip()
if not re.fullmatch(r'\d+\.\d+\.\d+(?:-rc\.\d+)?', VERSION):
    raise SystemExit('Invalid release version')
OUT = ROOT / 'dist'
OUT.mkdir(exist_ok=True)

runtime = [
    'helper.php', 'QueryHelper.php', 'LogHelper/LogHelper.php',
    'Utilities/DateHelper.php', 'Utilities/NumberHelper.php',
    'Utilities/StringHelper.php', 'Utilities/ValidationHelper.php',
    'SessionHelper/SessionHelper.php', 'EnvHelper/EnvHelper.php',
    'LicenseHelper/LicenseHelper.php', 'ComponentHelper/ComponentHelper.php',
    'ComponentHelper/assets/component-helper.css',
    'ComponentHelper/assets/component-helper.js',
    'CsvHelper/CsvHelper.php', 'PdfHelper/PdfHelper.php',
    'EncryptionHelper/EncryptionHelper.php',
    'PdfHelper/vendor/fpdf/fpdf.php', 'PdfHelper/vendor/fpdf/license.txt',
    'PdfHelper/vendor/fpdf/UPSTREAM.md',
    'PdfHelper/vendor/fpdf/font/helvetica.json',
    'PdfHelper/vendor/fpdf/font/helveticab.json',
    'PdfHelper/vendor/fpdf/font/helveticai.json',
]
tracked = sorted(set(filter(None, subprocess.check_output(
    ['git', 'ls-files', '-z'], cwd=ROOT).decode().split('\0'))))

def python_file(name):
    p = PurePosixPath(name)
    return p.suffix.lower() in {'.py', '.pyc', '.pyo', '.pyw'} or any(
        part.lower() == '__pycache__' for part in p.parts)

def sensitive(name):
    p = PurePosixPath(name)
    return any(x.lower() == '.env' or (x.lower().startswith('.env.') and x.lower() != '.env.example') for x in p.parts) or p.suffix.lower() in {'.lic','.pem','.key','.log','.pfx','.p12'}

if any(sensitive(p) for p in tracked):
    raise SystemExit('Potential sensitive tracked files: release blocked')

def customer_example(p):
    if not p.startswith(('examples/login-crud/', 'examples/license-client/',
                         'examples/component-demo/', 'examples/csv-demo/', 'examples/pdf-demo/')):
        return False
    return not python_file(p) and PurePosixPath(p).name != 'create-admin.php'

docs = [p for p in tracked if p.startswith('docs/') and p.endswith('.md')]
meta = ['VERSION','RELEASE.md','README.md','.gitignore']
customer = runtime + meta + docs + [p for p in tracked if customer_example(p)]
vendor = ['VERSION','RELEASE.md','.gitignore','EnvHelper/EnvHelper.php','docs/EnvHelper.md','docs/LicenseHelper.md'] + [p for p in tracked if p.startswith('examples/license-server/')]
full = [p for p in tracked if not p.startswith(('.github/', 'dist/', 'tools/', 'audit/'))]

def package(label, paths, required):
    files = sorted({p for p in paths if not python_file(p)})
    if not set(required).issubset(files):
        raise SystemExit('Required file missing in ' + label)
    if not all(p in tracked and not sensitive(p) for p in files):
        raise SystemExit('Untracked or sensitive package input: ' + label)
    if label == 'runtime' and any('license-server/' in p or 'LicenseIssuer' in p for p in files):
        raise SystemExit('Vendor material in customer runtime')
    name = 'PHP_Helper-' + VERSION + '-' + label + '.zip'
    tmp = OUT / (name + '.tmp')
    try:
        with zipfile.ZipFile(tmp, 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=9) as z:
            for path in files:
                src = ROOT / path
                if not src.is_file() or src.is_symlink() or any(
                        parent.is_symlink() for parent in src.parents if parent != ROOT.parent):
                    raise SystemExit('Invalid source: ' + path)
                z.write(src, 'PHP_Helper/' + path)
        with zipfile.ZipFile(tmp) as z:
            names = z.namelist()
            expected = {'PHP_Helper/' + p for p in files}
            if z.testzip() is not None or len(names) != len(expected) or set(names) != expected:
                raise SystemExit('Invalid archive: ' + label)
            if any(python_file(n) or sensitive(n) for n in names):
                raise SystemExit('Forbidden archive member: ' + label)
            print(name, len(names), 'files; 0 Python files')
        tmp.replace(OUT / name)
    finally:
        tmp.unlink(missing_ok=True)
    return name

demo_required = ['examples/csv-demo/public/index.php','examples/pdf-demo/public/index.php']
vendor_required = ['examples/license-server/public/generate.php','examples/license-server/public/validate.php','examples/license-server/schema.sql','EnvHelper/EnvHelper.php']
names = [package('full', full, runtime + demo_required + vendor_required),
         package('runtime', customer, runtime + demo_required),
         package('license-vendor', vendor, vendor_required)]
(OUT / 'SHA256SUMS.txt').write_text(''.join(hashlib.sha256((OUT/n).read_bytes()).hexdigest()+'  '+n+'\n' for n in names))
