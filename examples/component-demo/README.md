# ComponentHelper demo

A separate Master User form demonstrating the six reusable controls, Get Data, Set Data, dynamic dropdown replacement and native reset. No database, actual login, save endpoint, or license setup required.

1. Deploy PHP_Helper outside the document root. Map a test site to examples/component-demo/public/ (or use a server mapping that preserves the private library path).
2. Copy the application's maintained jQuery file into public/assets/jquery.min.js. jQuery is not bundled in GitHub. ComponentHelper CSS and JS copies are included. No CDN or mandatory terminal.
3. Open index.php in the browser. Change inputs and click Get Data. JSON is printed in the output panel, not saved anywhere.
4. Set Data applies sample values; Ganti opsi cabang replaces options safely from a sample array. Reset restores native form defaults for the current controls; it does not restore an earlier options list.

For a different physical document root, adjust the require_once path in index.php. Do not upload the full repository into public_html.

The developer test uses PHP CLI and optional Python Playwright/Chromium. Browser test executes generated HTML and local assets without HTTP. These tools are not installation or runtime requirements.

[Full API documentation](../../docs/ComponentHelper.md)
