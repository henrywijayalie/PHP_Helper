# NumberHelper V1

Aritmetika desimal eksak berbasis string untuk nilai finansial tanpa float dan tanpa BCMath.

## Penggunaan

```php
require_once __DIR__ . '/PHP_Helper/helper.php';

echo NumberHelper::add('0.1', '0.2'); // 0.3
echo NumberHelper::add('9223372036854775807.99', '0.02'); // 9223372036854775808.01
echo NumberHelper::terbilang('1111.05'); // seribu seratus sebelas koma nol lima
```

## Referensi API

Metode public static; operand menerima PHP int atau decimal string. Nilai float ditolak walau parameter dideklarasikan mixed.

| Method | Return / fungsi |
|---|---|
| normalize($value) | string desimal kanonis, mempertahankan skala |
| compare($a, $b) | int -1, 0, 1 |
| add($a, $b) | string hasil penjumlahan |
| subtract($a, $b) | string hasil pengurangan |
| multiply($a, $b) | string hasil perkalian |
| round($value, $scale = 0, $mode = 'HALF_UP') | string hasil pembulatan |
| format($value, $scale = null, $decimalSeparator = ',', $groupSeparator = '.', $mode = 'HALF_UP') | string tampilan |
| terbilang($value) | string bahasa Indonesia |

## Pembulatan dan format

| Mode | Semantik |
|---|---|
| HALF_UP | Pembulatan terdekat; tepat setengah menjauh dari nol |
| HALF_EVEN | Pembulatan terdekat; tepat setengah ke digit genap |
| DOWN | Potong ke arah nol |

```php
NumberHelper::subtract('10.00', '0.25'); // '9.75'
NumberHelper::multiply('2.50', '3'); // '7.50'
NumberHelper::compare('1.00', '1'); // 0
NumberHelper::round('2.345', 2, 'HALF_EVEN'); // '2.34'
NumberHelper::round('-2.345', 2, 'HALF_UP'); // '-2.35'
NumberHelper::format('1234567.50'); // '1.234.567,50'
NumberHelper::format('1234567.50', 2, '.', ''); // '1234567.50'
```

## Kontrak dan batasan

- Input maksimal 256 digit termasuk pecahan, skala maksimal 128; hasil yang melewati batas memicu OverflowException. Input tidak valid memicu InvalidArgumentException.
- Input memakai titik sebagai pemisah desimal, tanpa pemisah ribuan, tanpa notasi eksponen. Format output bukan operand untuk aritmetika.
- Penjumlahan/pengurangan memakai skala terbesar operand; perkalian memakai jumlah skala. round dapat menambah atau mengurangi skala.
- Terbilang mendukung maksimal 24 digit bilangan bulat dan membaca digit pecahan satu per satu. Tidak otomatis menambahkan satuan rupiah.
- Pembagian belum tersedia. Tidak mengatur kebijakan pembulatan bisnis, tipe kolom database, pajak atau akuntansi. Pilih skala dan kebijakan pembulatan secara eksplisit.

[Source](../Utilities/NumberHelper.php) · [Suite test](../Utilities/UtilitiesTest.php) · [Laporan pengujian](../Utilities/TEST_REPORT.txt)
