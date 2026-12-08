"""MySQL demo E2E. Run only on the isolated demo database and local test server."""
import getpass
import warnings
import re
import secrets
import urllib.error
import urllib.parse
import urllib.request
from http.cookiejar import CookieJar

BASE = 'http://127.0.0.1:8080'
ADMIN = input('Fixture admin username [admin]: ').strip() or 'admin'
warnings.filterwarnings('error', category=getpass.GetPassWarning)
PASSWORD = getpass.getpass('Fixture admin password: ')
if not PASSWORD:
    raise SystemExit('Password required for the isolated demo.')

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None

def client():
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(CookieJar()), NoRedirect())

def request(c, path, data=None):
    encoded = urllib.parse.urlencode(data).encode() if data is not None else None
    try:
        response = c.open(BASE + path, data=encoded, timeout=10)
    except urllib.error.HTTPError as exc:
        response = exc
    with response:
        return response.status, response.headers, response.read().decode('utf-8')

def csrf(html):
    match = re.search(r'name="csrf" value="([0-9a-f]{64})"', html)
    if not match:
        raise AssertionError('CSRF token missing')
    return match.group(1)

def login(c, username, password):
    status, _, body = request(c, '/login.php')
    assert status == 200, 'Login form unavailable'
    return request(c, '/login.php', {'csrf': csrf(body), 'username': username, 'password': password})

count = 0
def check(condition, message):
    global count
    if not condition:
        raise AssertionError(message)
    count += 1
    print('PASS', message)

admin = client()
normal = client()
name = 'fixture_' + secrets.token_hex(5)
password = 'TestOnly!' + secrets.token_hex(16)
user_id = None
try:
    status, headers, _ = request(admin, '/index.php')
    check(status == 303 and headers.get('Location') == '/login.php', 'unauthenticated redirect')
    status, _, body = login(admin, name, password)
    check(status == 200 and 'Username atau password salah.' in body, 'invalid credentials')
    status, headers, _ = login(admin, ADMIN, PASSWORD)
    check(status == 303 and headers.get('Location') == '/index.php', 'admin login')
    status, _, body = request(admin, '/index.php')
    check(status == 200 and 'Dashboard' in body and 'Total user' in body, 'admin dashboard')
    status, _, body = request(admin, '/index.php?menu=users')
    check(status == 200 and 'Master User' in body, 'admin master user')
    token = csrf(body)
    data = {'action':'create','username':name,'full_name':'Fixture User','role':'USER','active':'1','password':password}
    status, _, _ = request(admin, '/index.php?menu=users', data)
    check(status == 403, 'missing CSRF rejected')
    status, _, _ = request(admin, '/index.php?menu=users', dict(data, csrf=token))
    check(status == 303, 'create user')
    # Lookup fixture even if it is beyond the first page. Demo pagination is deterministic.
    for page in range(1, 1001):
        status, _, body = request(admin, '/index.php?menu=users&page=' + str(page))
        assert status == 200, 'Cannot read users'
        match = re.search(r'<tr><td>([0-9]+)</td><td>' + re.escape(name) + r'</td>', body)
        if match:
            user_id = match.group(1)
            break
        if 'Berikutnya' not in body:
            break
    check(user_id is not None, 'read created user')
    status, _, _ = login(normal, name, password)
    check(status == 303, 'normal user login')
    status, _, body = request(normal, '/index.php')
    check(status == 200 and 'Dashboard' in body and 'Master User' not in body, 'normal user dashboard only')
    check(request(normal, '/index.php?menu=users')[0] == 403, 'normal user forbidden from master')
    check(request(normal, '/index.php', dict(data, csrf=csrf(body)))[0] == 403, 'normal user cannot create')
    status, _, body = request(admin, '/index.php?menu=users&edit=' + user_id)
    check(status == 200 and 'Edit User' in body, 'read edit form')
    token = csrf(body)
    data = {'action':'update','id':user_id,'username':name,'full_name':'Fixture <Updated>','role':'USER','active':'0','password':'','csrf':token}
    check(request(admin, '/index.php?menu=users', data)[0] == 303, 'update user')
    status, _, body = request(admin, '/index.php?menu=users&edit=' + user_id)
    check(status == 200 and 'Fixture &lt;Updated&gt;' in body, 'escaped updated name')
    check(request(normal, '/index.php')[0] == 303, 'disabled session revoked')
    check(request(admin, '/index.php', {'action':'delete','id':user_id,'csrf':csrf(body)})[0] == 200, 'delete requires explicit confirmation')
    check(request(admin, '/index.php?menu=users&edit=' + user_id)[0] == 200, 'unconfirmed delete did not remove user')
    status, _, body = request(admin, '/index.php?menu=users&edit=' + user_id)
    check(request(admin, '/index.php', {'action':'delete','id':user_id,'confirm':'1','csrf':csrf(body)})[0] == 303, 'delete user')
    check(request(admin, '/index.php?menu=users&edit=' + user_id)[0] == 404, 'deleted user absent')
    user_id = None
    status, _, body = request(admin, '/index.php')
    status, headers, _ = request(admin, '/index.php', {'action':'logout','csrf':csrf(body)})
    check(status == 303 and headers.get('Location') == '/login.php', 'logout')
    check(request(admin, '/index.php')[0] == 303, 'logged out access denied')
    print(f'PASS {count} | FAIL 0')
finally:
    if user_id is not None:
        try:
            status, _, body = request(admin, '/index.php?menu=users&edit=' + user_id)
            if status == 200:
                result = request(admin, '/index.php', {'action':'delete','id':user_id,'confirm':'1','csrf':csrf(body)})
                if result[0] != 303:
                    print('WARNING: cleanup fixture manually:', name)
            elif status != 404:
                print('WARNING: cleanup fixture manually:', name)
        except Exception:
            print('WARNING: cleanup fixture manually:', name)
