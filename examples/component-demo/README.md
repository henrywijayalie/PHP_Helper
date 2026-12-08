# ComponentHelper demo

A separate Master User form demonstrating the six reusable controls, Get Data, Set Data, dynamic dropdown replacement and native reset. No database, actual login, save endpoint, or license setup required.

1. Deploy PHP_Helper outside the document root. Map a test site to examples/component-demo/public/ (or use a server mapping that preserves the private library path).
2. jQuery 4.1.0 (full minified build) loads automatically from the official HTTPS CDN, code.jquery.com, with Subresource Integrity (SRI). No manual jQuery download or mandatory terminal. ComponentHelper CSS and JS remain local. The browser must have internet access to the CDN.
3. Open index.php in the browser. Change inputs and click Get Data. JSON is printed in the output panel, not saved anywhere.
4. Set Data applies sample values; Ganti opsi cabang replaces options safely from a sample array. Reset restores native form defaults for the current controls; it does not restore an earlier options list.

For a different physical document root, adjust the require_once path in index.php. Do not upload the full repository into public_html.

The developer test uses PHP CLI and optional Python Playwright/Chromium. Browser test downloads the same pinned CDN script, verifies its SHA-256 SRI and version, and executes generated HTML with local component assets. The CDN must be reachable. The previous 21 passing browser checks used jQuery 3.6.1; the 4.1.0 run is pending. These tools are not installation or runtime requirements.

[Full API documentation](../../docs/ComponentHelper.md)

Python browser test runner is available in the developer checkout only, not the distribution ZIP.
