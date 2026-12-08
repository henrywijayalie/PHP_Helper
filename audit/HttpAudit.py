"""Browser tests for unchanged MySQL setup, plus a separate non-license fixture app."""
import argparse
from contextlib import contextmanager
import json
import os
from pathlib import Path
import secrets
import shutil
import socket
import subprocess
import tempfile
import time
from playwright.sync_api import sync_playwright

REPO = Path(__file__).resolve().parent.parent
PHP = shutil.which("php")
PHP_INI = subprocess.check_output([PHP, "-r", "echo php_ini_loaded_file();"], text=True).strip()
DB_ADMIN = r"""<?php
[$script,$port,$user,$filename,$database,$mode,$schema]=$argv;
if (preg_match('/\Aaudit_crud_[0-9a-f]{16}\z/', $database) !== 1) {exit(2);}
$pdo=new PDO("mysql:host=127.0.0.1;port=$port;charset=utf8mb4",$user,trim(file_get_contents($filename)));
if($mode==='create') {
    $pdo->exec("CREATE DATABASE $database");
    try {
        $pdo->exec("USE $database");
        $pdo->exec(file_get_contents($schema));
        echo $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
    } catch (Throwable $error) {
        $pdo->exec("DROP DATABASE $database");
        throw $error;
    }
} else {
    $pdo->exec("DROP DATABASE IF EXISTS $database");
}
"""


def php_literal(path):
    return "'" + Path(path).as_posix().replace("'", "\\'") + "'"


def private_tree(root, base, db_name, args, token):
    library = root / "PHP_Helper"
    library.mkdir()
    for name in (
        "helper.php", "QueryHelper.php", "SessionHelper/SessionHelper.php", "LogHelper/LogHelper.php",
        "EnvHelper/EnvHelper.php", "Utilities/DateHelper.php", "Utilities/NumberHelper.php",
        "Utilities/StringHelper.php", "Utilities/ValidationHelper.php", "ComponentHelper/ComponentHelper.php",
        "CsvHelper/CsvHelper.php", "PdfHelper/PdfHelper.php", "LicenseHelper/LicenseHelper.php",
        "examples/login-crud/bootstrap.php",
    ):
        target = library / name
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(REPO / name, target)
    private = library / "examples/login-crud"
    shutil.copytree(REPO / "examples/login-crud/public", private / "public")
    password = args.password_file.read_text(encoding="utf-8-sig").strip()
    def quoted(value):
        return '"' + value.replace("\\", "\\\\").replace('"', '\\"') + '"'
    common = f"DB_NAME={db_name}\nDB_PORT={args.port}\nDB_USER={quoted(args.user)}\nDB_PASSWORD={quoted(password)}\n"
    (private / ".env").write_text(
        common + f"APP_ENV=development\nSESSION_SECURE=false\nAPP_BASE_PATH={quoted(base)}\nSETUP_TOKEN={token}\n",
        encoding="utf-8",
    )
    (root / "fixture.env").write_text(common + f"COOKIE_PATH={quoted(base + '/')}\n", encoding="utf-8")
    return private


@contextmanager
def server(root, public, private, base):
    router = root / "router.php"
    router.write_text(
        "<?php\n$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);\n"
        f"if ($path === '{base}/audit-fixture') {{require {php_literal(REPO / 'audit/CrudFixture.php')}; return true;}}\n"
        + (f"if ($path === '{base}/style.css') {{ header('Content-Type: text/css'); readfile({php_literal(private/'public/style.css')}); return true;}}\n"
           f"if (in_array($path,['{base}/setup.php','{base}/login.php'],true)) "
           f"{{ require {php_literal(private/'public')} . '/' . basename($path); return true;}}\n" if base else "")
        + "return false;\n", encoding="utf-8",
    )
    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    (root / "sessions").mkdir()
    logs = (root / "http.log").open("w+", encoding="utf-8")
    ini = ["-c", PHP_INI] if PHP_INI else []
    proc = subprocess.Popen([PHP, *ini, "-d", f"session.save_path={root/'sessions'}", "-S", f"127.0.0.1:{port}",
                             "-t", str(public), str(router)], cwd=root,
                            stdout=subprocess.DEVNULL, stderr=logs)
    try:
        for _ in range(100):
            try:
                with socket.create_connection(("127.0.0.1", port), timeout=.1):
                    break
            except OSError:
                time.sleep(.05)
        else:
            raise RuntimeError("PHP loopback server did not start")
        yield f"http://127.0.0.1:{port}{base}"
    except BaseException:
        logs.seek(0)
        print(logs.read()[-4000:], flush=True)
        raise
    finally:
        proc.terminate()
        proc.wait(timeout=10)
        logs.close()


def scenario(browser, url, base, token):
    results = []
    def check(condition, name):
        results.append({"layout": base or "/", "test": name, "status": "PASS" if condition else "FAIL"})
        if not condition:
            print(json.dumps(results), flush=True)
            raise AssertionError(name)
    password = "Fixture-password-87!"
    admin = browser.new_context()
    page = admin.new_page()
    try:
        setup = page.goto(url + "/setup.php")
        check(setup.ok, f"setup loads in browser (HTTP {setup.status})")
        check(admin.request.get(url + "/.env").status == 404, "private .env blocked")
        check(admin.request.get(url + "/bootstrap.php").status == 404, "private bootstrap blocked")
        check(admin.request.post(url + "/setup.php", form={"setup_token": token}).status == 403, "setup requires CSRF")
        for name, value in {"setup_token": token, "username": "auditadmin", "full_name": "Audit admin",
                            "password": password, "password_confirmation": password}.items():
            page.locator(f'[name="{name}"]').fill(value)
        page.locator("form button").click()
        page.wait_for_url(url + "/login.php")
        check(admin.request.get(url + "/setup.php").status == 404, "one-time setup is locked")
        check(admin.request.post(url + "/login.php", form={"username":"auditadmin"}).status == 403, "actual login requires CSRF")
        page.locator('[name="username"]').fill("auditadmin")
        page.locator('[name="password"]').fill("wrong-fixture-password")
        page.locator("form button").click()
        check(page.locator(".error").count() == 1, "actual login rejects wrong password")

        endpoint = url + "/audit-fixture"
        csrf = admin.request.get(endpoint).json()["csrf"]
        before = next(c["value"] for c in admin.cookies() if c["name"] == "ISSUE1CRUD")
        def call(ctx, action, token=csrf, **extra):
            return ctx.request.post(endpoint, data={"action":action,"csrf":token,**extra})
        check(call(admin, "login", username="auditadmin", password=password).json()["role"] == "ADMIN", "standalone fixture admin login")
        after = next(c["value"] for c in admin.cookies() if c["name"] == "ISSUE1CRUD")
        check(before != after, "fixture rotates session ID")
        creds = {"username":"audituser","password":password}
        check(call(admin, "create", "wrong", **creds).status == 403, "fixture rejects missing/invalid CSRF")
        check(call(admin, "create", **creds).json()["rows"] == 1, "fixture admin creates row")
        check(call(admin, "create", **creds).status == 409, "fixture duplicate create rejected")
        user = browser.new_context()
        try:
            user_csrf = user.request.get(endpoint).json()["csrf"]
            check(call(user, "login", user_csrf, **creds).json()["role"] == "USER", "fixture user login")
            check(call(user, "delete", user_csrf, username="audituser").status == 403, "fixture user role denied")
        finally:
            user.close()
        check(call(admin, "update", username="audituser").json()["rows"] == 1, "fixture admin updates")
        check(call(admin, "rollback", username="audituser").status == 409
              and call(admin, "read", username="audituser").json()["rows"] == 1, "fixture rollback preserves updated row")
        check(call(admin, "delete", username="audituser").json()["rows"] == 1, "fixture admin deletes")
        check(call(admin, "logout").status == 200 and not admin.request.get(endpoint).json()["signedIn"], "fixture logout clears identity")
    finally:
        admin.close()
    return results


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--port", type=int, required=True)
    parser.add_argument("--user", default="root")
    parser.add_argument("--password-file", type=lambda p: Path(p).resolve(), required=True)
    args = parser.parse_args()
    with sync_playwright() as pw:
        browser = pw.chromium.launch()
        for base in ("", "/demo"):
            with tempfile.TemporaryDirectory(prefix="issue1-web-") as temp:
                root = Path(temp)
                database = "audit_crud_" + secrets.token_hex(8)
                token = secrets.token_hex(20)
                private = private_tree(root, base, database, args, token)
                public = root / "public_html"
                if base:
                    public.mkdir()
                else:
                    shutil.copytree(private / "public", public)
                db_script = root / "db.php"
                db_script.write_text(DB_ADMIN, encoding="utf-8")
                def db_admin(mode):
                    return subprocess.check_output([PHP,str(db_script),str(args.port),args.user,str(args.password_file),
                                                    database,mode,str(REPO/"examples/login-crud/schema.sql")], text=True)
                version = db_admin("create")
                try:
                    preflight = root / "preflight.php"
                    preflight.write_text(
                        f"<?php require {php_literal(private / 'bootstrap.php')};\n"
                        "try { if (!installationOpen(db())) { exit(3); } } catch (Throwable $error) {\n"
                        " for ($cause=$error; $cause!==null; $cause=$cause->getPrevious()) {"
                        " if ($cause instanceof PDOException) {"
                        " fwrite(STDERR, 'Fixture PDO diagnostic: '.json_encode(array_slice($cause->errorInfo ?? [],0,2)).PHP_EOL);"
                        " } } exit(4); }\n",
                        encoding="utf-8",
                    )
                    subprocess.run([PHP, str(preflight)], check=True)
                    with server(root, public, private, base) as url:
                        results = scenario(browser, url, base, token)
                    print(json.dumps({"mysql":version,"browser":browser.version,"results":results}))
                finally:
                    db_admin("drop")
        browser.close()


if __name__ == "__main__":
    main()
