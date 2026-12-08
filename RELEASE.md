# PHP_Helper 1.0.0-rc.2 — prepared candidate, not yet published

Basis: integrated main at 5edddf1b31dfafc8aefcafdfae3ed67bcf5e326f, with CsvHelper V1 and PdfHelper V1.
All 13 helpers on this development candidate include EncryptionHelper V1 (QueryHelper V2, LicenseHelper V3, and Log/Date/Number/String/Validation/Session/Env/Component/CSV/PDF/Encryption V1). Historical RC.2 build from main had 12; this branch is not published.

## Distribution
- PHP_Helper-1.0.0-rc.2-full.zip: all 13 helpers, documentation, PHP developer tests, six examples and vendor materials. No Python files or packaging tooling.
- PHP_Helper-1.0.0-rc.2-runtime.zip: all 13 runtime helpers, bundled FPDF engine/license/font definitions, CSS/JS, customer examples and docs. No license issuer, vendor server, Python or developer test runners.
- PHP_Helper-1.0.0-rc.2-license-vendor.zip: separate vendor server, generator, schema and EnvHelper. No Python.
- SHA256SUMS.txt: hashes for all three ZIPs.

All distribution ZIPs exclude .py, .pyc, .pyo, .pyw (case insensitive) and __pycache__ entries. Build and test tooling stays in Git source, not deployment ZIPs. The build validates ZIP members, required files and checksums before artifact upload. Git export-ignore rules also exclude Python files from Git archive exports. For deployment always use the custom named runtime asset, not a repository clone or source snapshot. RC.1 was published before this policy, remains a historical release and is not a Python-free distribution.

## Installation
PHP 8.2+, relevant PDO driver, sessions, OpenSSL for EncryptionHelper and LicenseHelper, Argon2id-capable PHP for EncryptionHelper password hashing, outbound HTTPS for LicenseHelper, iconv/zlib for PdfHelper and internet access to official pinned jQuery 4.1.0 for ComponentHelper. Extract runtime outside document root, require PHP_Helper/helper.php, keep .env and license.lic private. Map only example/app public/ directories. No mandatory Composer, Python, Node, SSH, CLI or OS environment settings. Vendor package deploy separately.

## Verification and limits
Previous 10-helper RC.1 CI passed (run 48027799034). CSV/PDF regression and hub tests passed on PHP 8.2/8.4 (run 48033036278): 35 CSV and 19 PDF checks per version. RC.2 package verification is separate from full application audit. Codex independent audit is pending; LicenseHelper audit deferred by user, not removed from runtime. No production certification, full shared-hosting or real license deployment verification. Do not publish RC.2 before review. Developer regression scripts (including Python) can be run from a Git checkout only.
