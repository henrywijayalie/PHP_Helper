# CsvHelper V1

PHP 8.2+, native fputcsv/fgetcsv, no Composer. Explicit ordered column map: source key => CSV header. String values preserved as UTF-8 bytes, including leading zeros (Excel's automatic type inference can still remove zeros; import the column as Text). Null becomes empty, booleans 1/0. Use decimal strings for exact money.

```php
require_once __DIR__.'/PHP_Helper/helper.php';
$rows = [['code'=>'001','name'=>'Nasabah A','balance'=>'10000000.00']];
$columns = ['code'=>'Kode','name'=>'Nama','balance'=>'Saldo'];
CsvHelper::download('nasabah.csv', $rows, $columns, delimiter:';');
```

API:
- generate(data, columns, delimiter=',', header=true, bom=false, spreadsheetSafe=true): string — entire output in memory.
- save(path, data, columns, delimiter=',', header=true, bom=false, spreadsheetSafe=true): int — exclusive create, no overwrite, cleans incomplete file on error; trusted private local directory only.
- download(filename, data, columns, delimiter=',', header=true, bom=true, spreadsheetSafe=true): never — stage on php://temp (disk after 2 MiB) before HTTP headers; exits. Must run before output and after application auth/license checks.
- export(stream, data, columns, delimiter=',', header=true, bom=false, spreadsheetSafe=true): int — caller-owned writable stream, accepts generators; does not close it.
- stream(path, delimiter=',', header=true): Generator — associative rows if header, indexed rows otherwise. UTF-8 BOM removed, blank physical lines skipped, duplicate/empty header and inconsistent width rejected.
- read(path, delimiter=',', header=true): array — all parsed rows in memory.
- validate(path, delimiter=',', header=true, expectedColumns=null): array — valid/rows/error; exact ordered header comparison if provided.

Delimiter comma, semicolon, pipe, tab; double quote enclosure, empty proprietary escape, CRLF output. Column mapping can select/reorder fields and requires every mapped key; extra keys ignored. Header labels are also formula-protected in default mode. Spreadsheet mode prefixes risky text with apostrophe (including leading whitespace followed by =,+,-,@ and some fullwidth variants); intentionally changes data. Set spreadsheetSafe:false for trusted machine interchange. This is defense in depth, not a universal Excel/LibreOffice guarantee. Do not open untrusted raw exports in spreadsheets.

For large exports pass db_stream or a generator to export/download. Source driver buffering, a single huge record, disk space, output buffers and server timeout can still limit capacity. Native PHP CSV parser is permissive about malformed quoting; validate checks parsed width/headers/UTF-8, not full RFC lexical validity or business types. Set external size limits for uploads; never pass request paths directly. No implicit HTTP calls, SQL, date formatting or server environment variables. Use native PHP import validation in the application.

Demo: examples/csv-demo/public/index.php. Map only public/ via web server, no CLI required. Test: php CsvHelper/CsvHelperTest.php (developer only). CI results are required before claiming tests pass.
