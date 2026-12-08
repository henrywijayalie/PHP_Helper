# DateHelper V1

Helper tanggal kalender, format Indonesia, dan konversi tanggal core banking. PHP 8.2+, tanpa dependency eksternal.

## Penggunaan

Dari direktori aplikasi yang menyimpan folder PHP_Helper:

```php
require_once __DIR__ . '/PHP_Helper/helper.php';

echo DateHelper::toCore('20/12/2026'); // 20261220
echo DateHelper::indonesia('2026-12-20', true); // Minggu, 20 Desember 2026
echo DateHelper::terbilang('20-12-2026'); // dua puluh desember dua ribu dua puluh enam
```

Alternatif standalone: muat Utilities/DateHelper.php saja.

## Referensi API

Semua metode public static. Parameter tanggal bertipe string|DateTimeInterface, kecuali isValid menerima string.

| Method | Parameter tambahan/default | Return / fungsi |
|---|---|---|
| parse($value, $timezone = null) | ?DateTimeZone | DateTimeImmutable, tanggal kalender |
| isValid($value) | — | bool |
| format($value, $format = 'Y-m-d') | Format PHP DateTime | string |
| toCore($value) | — | string yyyyMMdd |
| day($value) | — | int tanggal |
| month($value) | — | int bulan |
| year($value) | — | int tahun |
| monthName($value) | — | string nama bulan Indonesia |
| dayName($value) | — | string nama hari Indonesia |
| indonesia($value, $withDay = false) | bool | string tanggal Indonesia |
| terbilang($value) | — | string huruf kecil |
| addDays($value, $days) | int bertanda | DateTimeImmutable |
| addMonths($value, $months) | int bertanda | DateTimeImmutable, clamp ke akhir bulan |
| daysBetween($from, $to) | dua tanggal | int selisih hari bertanda |
| startOfMonth($value) | — | DateTimeImmutable |
| endOfMonth($value) | — | DateTimeImmutable |

## Contoh

```php
DateHelper::isValid('29/02/2024'); // true
DateHelper::isValid('29/02/2025'); // false
DateHelper::day('20261220'); // 20
DateHelper::monthName('20261220'); // Desember
DateHelper::addMonths('2024-01-31', 1)->format('Y-m-d'); // 2024-02-29
DateHelper::daysBetween('2026-12-01', '2026-12-08'); // 7
DateHelper::endOfMonth('2024-02-01')->format('Y-m-d'); // 2024-02-29
```

## Kontrak dan batasan

- Format input: YYYY-MM-DD, YYYYMMDD, DD-MM-YYYY, DD/MM/YYYY. Selalu gunakan string bertanda kutip; jangan menuliskan tanggal sebagai ekspresi aritmetika.
- Rentang tahun 0001–9999. Tanggal tidak valid ditolak; isValid mengembalikan false.
- Input string memakai Asia/Jakarta kecuali timezone dipilih pada parse. DateTimeInterface mempertahankan timezone-nya kecuali dikonversi secara eksplisit. Jam dibuang: helper ini menangani tanggal kalender, bukan timestamp.
- Selisih hari tidak menghitung jam DST. Tidak mengubah timezone global PHP.
- Bukan kalender hari libur, jadwal kerja, atau engine perhitungan bunga.

[Source](../Utilities/DateHelper.php) · [Suite test](../Utilities/UtilitiesTest.php) · [Laporan pengujian](../Utilities/TEST_REPORT.txt)
