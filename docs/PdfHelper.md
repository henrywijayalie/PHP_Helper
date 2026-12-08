# PdfHelper V1

Report builder for PHP 8.2+. Bundled unmodified FPDF 1.9.0 (MIT), with Helvetica regular/bold/italic font definitions, no Composer or runtime downloads. Needs iconv and zlib; supported local JPEG/PNG inputs. FPDF is loaded lazily by create(), not at require helper.php. The upstream FPDF distribution declares GD as a dependency for its full image support; this wrapper deliberately uses only JPEG/PNG, not GIF/WebP conversions. Retain vendor license and font definitions.

```php
require_once __DIR__.'/PHP_Helper/helper.php';
$pdf = PdfHelper::create(orientation:'P', paper:'A4', margin:15);
$pdf->addHeader('PT CONTOH');
$pdf->addFooter('Internal report', pageNumber:true);
$pdf->addWatermark('CONFIDENTIAL');
$pdf->addText('Laporan Data Nasabah', size:18, bold:true);
$pdf->addTable(
    headers:['No','Nama','Saldo'],
    data:[[1,'Nasabah A','10.000.000'],[2,'Nasabah B','25.000.000']],
    widths:[15,100,65], alignments:['R','L','R']
);
$pdf->download('laporan.pdf');
```

## Methods

- create(orientation='P', paper='A4', margin=15): self — P/L, A3/A4/A5/Letter/Legal or [width,height] in mm; 8–40 mm margin.
- addHeader(text): self — single-line recurring title.
- addFooter(text='', pageNumber=true): self — recurring footer/current page number.
- addWatermark(text): self — light gray horizontal text behind page content.
- addPage(): self — manual page break; page created lazily otherwise.
- addText(text, size=11, bold=false, align='L'): self — wrapped text and automatic page breaks.
- addTable(headers, data, widths=null, alignments=null): self — iterable of positional rows, scalar/null cells, column widths mm and L/C/R alignment, default equal widths; wrap cells, repeat header after page break. Rows that cannot fit with header on one page rejected rather than clipped. An exception mid-iteration may leave an incomplete in-memory document; discard it.
- addImage(path, width=35): self — trusted local JPEG/PNG only, max 5 MiB and 10 megapixels, aspect ratio preserved. Use prevalidated assets, not arbitrary user uploads; no URL fetching.
- generate(): string — in-memory PDF bytes; seals document, repeat returns same bytes.
- save(path): int — exclusive create, returns byte count, no overwrite.
- preview(filename='document.pdf'): never — HTTP inline; exits.
- download(filename='document.pdf'): never — HTTP attachment; exits.

Configure header/footer/watermark before first page. Text input UTF-8 converts strictly to Windows-1252; unsupported characters rejected. No full Unicode/CJK, embedded custom fonts, HTML-to-PDF, PDF encryption/password, digital signing, PDF/A, rotating watermark or row spanning pages in V1. FPDF holds all pages in memory; iterable avoids materializing source rows but PDF output is NOT streaming. Set application limits on record count, time and memory. Use decimal strings rather than floats for money. Authorize user, validate license, and verify report inputs before output. Never let HTTP input supply arbitrary local paths; save private outside document root. HTTP methods must be called before any output. Watermark is visual only, not access control.

Demo: examples/pdf-demo/public/index.php; map only public directory. Test: php PdfHelper/PdfHelperTest.php (optional path argument for test PDF). CI also checks page count and repeated headers using Poppler. No terminal needed for deployment.

Upstream: https://github.com/Setasign/FPDF/tree/1.9.0. MIT license and original source hashes in vendor/fpdf/.
