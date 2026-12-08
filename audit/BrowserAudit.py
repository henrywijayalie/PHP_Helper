"""Independent browser coverage using byte-verified jQuery and a loopback JSON route."""
import base64
from functools import partial
import hashlib
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
import json
from pathlib import Path
import re
import subprocess
from threading import Thread
from urllib.request import urlopen
from playwright.sync_api import sync_playwright


class FixtureServer(SimpleHTTPRequestHandler):
    def do_GET(self):
        if self.path != "/audit-options.json":
            return super().do_GET()
        payload = json.dumps([{"value": "007", "label": "<audit-note>文字</audit-note>"}]).encode()
        self.send_response(200)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(payload)))
        self.end_headers()
        self.wfile.write(payload)

    def log_message(self, *_):
        pass


def main():
    repo = Path(__file__).resolve().parent.parent
    public = repo / "examples/component-demo/public"
    html = subprocess.check_output(["php", str(public / "index.php")]).decode("utf-8")
    tag = re.search(r'<script src="(https://code\.jquery\.com/jquery-4\.1\.0\.min\.js)" integrity="([^"]+)"', html)
    assert tag is not None
    with urlopen(tag[1], timeout=20) as response:
        data = response.read(1024 * 1024 + 1)
        assert response.geturl() == tag[1] and len(data) <= 1024 * 1024
    digest = "sha256-" + base64.b64encode(hashlib.sha256(data).digest()).decode()
    assert digest == tag[2]
    html = re.sub(r'<script\b[^>]*></script>', "", html)
    assets = [data.decode("utf-8")] + [(public / "assets" / f).read_text(encoding="utf-8")
                                     for f in ("component-helper.js", "demo.js")]
    with ThreadingHTTPServer(("127.0.0.1", 0), partial(FixtureServer, directory=public)) as server:
        thread = Thread(target=server.serve_forever, daemon=True)
        thread.start()
        try:
            with sync_playwright() as pw:
                browser = pw.chromium.launch()
                page = browser.new_page()
                page.goto(f"http://127.0.0.1:{server.server_port}/assets/demo.css")
                page.set_content(html)
                for contents in assets:
                    page.add_script_tag(content=contents)
                assert page.evaluate('jQuery.fn.jquery === "4.1.0" && typeof jQuery.ajax === "function"')
                with page.expect_response(lambda r: r.url.endswith("/audit-options.json") and r.status == 200):
                    report = page.evaluate("""async () => {
                      let changes = 0;
                      $("#branch").on("phc:change", () => changes++);
                      const options = await $.ajax({url: "/audit-options.json", dataType: "json"});
                      Component.setOptions("branch", options, "007");
                      const select = document.querySelector("#branch--input");
                      return {
                        ajaxValue: Component.get("branch"),
                        literalLabel: select.selectedOptions[0].textContent,
                        injectedNodes: document.querySelectorAll("audit-note").length,
                        changes,
                      };
                    }""")
                assert report == {"ajaxValue": "007", "literalLabel": "<audit-note>文字</audit-note>",
                                  "injectedNodes": 0, "changes": 1}, report
                print(json.dumps({"browser": browser.version, "sri": digest, "checks": report}, ensure_ascii=True))
                browser.close()
        finally:
            server.shutdown()
            thread.join()


if __name__ == "__main__":
    main()
