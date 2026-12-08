"""Optional HTTP integration test; Python 3 standard library and PHP CLI only."""
import http.client
import os
from pathlib import Path
import socket
import subprocess
import tempfile
import time

ROUTER = r'''<?php
require_once getenv('SESSION_HELPER_SOURCE');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
SessionHelper::start(secure: $path === '/secure', loginRedirect: $path === '/custom' ? '/auth/signin.php' : '/login.php');
if ($path === '/signin') {
    SessionHelper::regenerate();
    SessionHelper::set('user_id', 123);
    SessionHelper::close();
} elseif ($path === '/logout') {
    SessionHelper::destroy();
} elseif ($path === '/expire') {
    $_SESSION['__php_helper_session']['last'] = time() - 900;
    $_SESSION['__php_helper_session']['created'] = time() - 901;
    SessionHelper::close();
} elseif ($path === '/api') {
    SessionHelper::requireLoginApi();
} elseif ($path === '/protected' || $path === '/custom') {
    SessionHelper::requireLogin();
}
echo 'OK';
'''

def main():
    with tempfile.TemporaryDirectory() as tmp:
        root = Path(tmp)
        (root / 'router.php').write_text(ROUTER)
        with socket.socket() as sock:
            sock.bind(('127.0.0.1', 0))
            port = sock.getsockname()[1]
        env = dict(os.environ, SESSION_HELPER_SOURCE=str(Path(__file__).with_name('SessionHelper.php').resolve()))
        proc = subprocess.Popen(['php', '-d', 'session.save_handler=files', '-d', f'session.save_path={tmp}', '-S', f'127.0.0.1:{port}', str(root / 'router.php')], cwd=tmp, env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
        def request(path, cookie=None):
            conn = http.client.HTTPConnection('127.0.0.1', port, timeout=3)
            try:
                conn.request('GET', path, headers={'Cookie': cookie} if cookie else {})
                res = conn.getresponse()
                return res.status, dict((k.lower(), v) for k, v in res.getheaders()), res.read().decode()
            finally:
                conn.close()
        count = 0
        def check(condition, label):
            nonlocal count
            if not condition:
                raise AssertionError(label)
            count += 1
            print('PASS', label)
        try:
            for _ in range(100):
                try:
                    request('/'); break
                except OSError:
                    time.sleep(.05)
            else:
                raise RuntimeError('PHP test server did not start')
            status, h, body = request('/protected')
            check(status == 303 and h.get('location') == '/login.php' and body == '', 'default login redirect')
            cookie = h['set-cookie'].split(';')[0]
            status, h, body = request('/custom')
            check(status == 303 and h.get('location') == '/auth/signin.php', 'custom login redirect')
            status, h, body = request('/api')
            check(status == 401 and 'location' not in h and body == '{"error":"unauthenticated"}' and h.get('content-type','').startswith('application/json'), 'unauthenticated API JSON 401')
            status, h, _ = request('/secure')
            flags = h['set-cookie'].lower()
            check(status == 200 and 'secure' in flags and 'httponly' in flags and 'samesite=lax' in flags and 'domain=' not in flags, 'secure host-only cookie')
            status, h, _ = request('/signin', cookie)
            logged = h['set-cookie'].split(';')[0]
            check(status == 200 and logged != cookie, 'login regenerates ID')
            check(request('/protected', logged)[0] == 200, 'authenticated page allowed')
            check(request('/api', logged)[0] == 200, 'authenticated API allowed')
            check(request('/protected', cookie)[0] == 303, 'old pre-login ID rejected')
            check(request('/expire', logged)[0] == 200 and request('/protected', logged)[0] == 303, 'expired session redirects')
            status, h, _ = request('/signin')
            logged = h['set-cookie'].split(';')[0]
            status, h, _ = request('/logout', logged)
            check(status == 200 and 'expires=' in h['set-cookie'].lower(), 'logout expires cookie')
            check(request('/protected', logged)[0] == 303, 'old logout ID rejected')
            print(f'PASS {count} | FAIL 0')
        finally:
            proc.terminate()
            proc.wait(timeout=5)

if __name__ == '__main__':
    main()
