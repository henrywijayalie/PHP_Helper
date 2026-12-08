"""Optional masked password prompt; PHP application itself has no Python dependency."""
import getpass
from pathlib import Path
import subprocess
import sys
import warnings

if len(sys.argv) != 3:
    raise SystemExit('Usage: python create-admin.py username "Full Name"')
warnings.filterwarnings('error', category=getpass.GetPassWarning)
password = getpass.getpass('New admin password: ')
confirmation = getpass.getpass('Confirm password: ')
if not password or password != confirmation:
    raise SystemExit('Password missing or confirmation mismatch.')
script = Path(__file__).with_name('create-admin.php')
result = subprocess.run(['php', str(script), *sys.argv[1:]], input=(password + '\n').encode('utf-8'))
raise SystemExit(result.returncode)
