# PHP_Helper 1.0.0-rc.1

Tanggal: 8 Desember 2026. Basis: feature/component-helper @ a184ac6f2f45b3056599ddab379fc8b3cf5e629c.

**Release candidate**: full integrated source for local/staging use; not production banking certification. Keep main unchanged pending review. GitHub Actions is intended to build and publish the prerelease only after its gate passes. A source archive is not evidence that the gate passed.

## Included helpers

| Helper | Version |
|---|---|
| QueryHelper | V2 |
| LogHelper | V1 |
| DateHelper | V1 |
| NumberHelper | V1 |
| StringHelper | V1 |
| ValidationHelper | V1 |
| SessionHelper | V1 |
| EnvHelper | V1 |
| LicenseHelper | V3 |
| ComponentHelper | V1 |

## Release packages

- PHP_Helper-1.0.0-rc.1-full.zip — full source, all 10 helpers, docs, developer tests and four examples (login-crud, license-client, license-server, component-demo). Vendor-only material included; **do not deploy the full archive to customers**.
- PHP_Helper-1.0.0-rc.1-runtime.zip — all 10 runtime helpers, CSS/JS, reference docs and customer examples; no issuer, generator, license registry, vendor database schema or vendor environment template; no developer test runners or CLI setup. 
- PHP_Helper-1.0.0-rc.1-license-vendor.zip — isolated vendor license generator and validation server; includes EnvHelper and required vendor files, documentation. Not for customer servers.
- SHA256SUMS.txt — hashes of the packaged ZIP files.

All packages preserve PHP_Helper/ root and relative paths. Build tooling is for maintainers only, not required on a customer's host.

## Installation

PHP 8.2+; choose the relevant PDO driver, sessions, OpenSSL/outbound HTTPS for LicenseHelper, and modern browser with HTTPS internet access to the official pinned jQuery 4.1.0 full-build CDN for ComponentHelper. Server code requires no Composer, Node, PowerShell, SSH or mandatory OS environment variables.

1. Extract the appropriate package outside document root.
2. In your app, require PHP_Helper/helper.php once.
3. Store private .env and license.lic outside public. For frontend components, copy ComponentHelper/assets CSS/JS to public assets and load jQuery CDN first.
4. For login CRUD, follow examples/login-crud/README.md: create MySQL database via panel/phpMyAdmin, import schema, edit .env, create admin from setup.php and obtain a registered license from vendor. The license server is a separate deployment.
5. For an independent UI sample, open the component demo with its public/ directory mapped as document root. For the vendor, configure database and secrets privately and serve only license-server/public.

Never include real .env, license tokens, private keys or logs in an archive. Set restrictive file permissions and do not expose source, setup tokens or vendor admin endpoints. License check happens once per successful login; cached status and expiration guard business requests. A revoked/renewed token is recognized at next login. Browser generator is vendor-only.

## Verification and limits

Fresh local execution on PHP 8.4.24: Utilities 62, Env 40, License 27, Component PHP 23, Session HTTP 11, License HTTPS fixture 4 = 167 passed with test files matching the base Git snapshot. Local Log/Session CLI test variants passed 18 and 46 respectively, but their hashes differ from GitHub's test files; these counts are not included in the 167. The GitHub workflow should run the exact checked-out tests. Earlier QueryHelper V2 regression reports are historical, not fresh integration evidence. No PDO drivers or direct GitHub/CDN access in the local execution environment.

The release gate is intended to lint PHP, run all checked-out module suites, test QueryHelper with SQLite and MySQL fixtures, verify CDN SRI and jQuery version, run Chromium component tests, and build separated packages. A passing gate is not a certification of production security. Full customer login CRUD against real license server, vendor generator deployment, shared-hosting behavior, PostgreSQL/MariaDB/SQL Server, browser variants and banking audit remain outside this gate. Do not assume any of these passed.

jQuery 4.1.0 reference: https://blog.jquery.com/2026/11/17/jquery-4-1-0-and-3-8-0-released-passing-the-torch/

See docs/ per helper and the historical reports for more detail.
