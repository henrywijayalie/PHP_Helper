# StringHelper V1

Manipulasi string UTF-8, masking, escaping HTML dan perhitungan kemiripan nama tanpa mbstring.

## Penggunaan

```php
require_once __DIR__ . '/PHP_Helper/helper.php';

echo StringHelper::mask('1234567890'); // ******7890
echo StringHelper::length('王小明'); // 3
```

## Referensi API

Semua metode public static. Input string kecuali parameter posisi/panjang.

| Method | Return / fungsi |
|---|---|
| length($value) | int jumlah code point |
| substring($value, $offset, $length = null) | string, semantik array_slice |
| normalizeWhitespace($value) | string, whitespace menjadi satu spasi |
| normalizeName($value) | string, normalisasi whitespace dan lowercase ASCII |
| mask($value, $visibleStart = 0, $visibleEnd = 4) | string, menyembunyikan minimal satu karakter pada nilai nonkosong |
| slug($value) | string slug ASCII |
| escapeHtml($value) | string aman untuk teks HTML/atribut yang dikutip |
| distance($a, $b) | int Levenshtein distance |
| similarity($a, $b) | float 0–100 |

## Contoh

```php
StringHelper::substring('王小明', 0, 2); // 王小
StringHelper::normalizeName('  HENRY   WIJAYA  '); // henry wijaya
StringHelper::mask('1234567890', 2, 2); // 12******90
StringHelper::slug('PHP Native Helper'); // php-native-helper
StringHelper::escapeHtml('<script>'); // &lt;script&gt;
StringHelper::distance('Henry', 'Henri'); // 1
StringHelper::similarity('Henry', 'Henri'); // 80.0
```

Untuk membandingkan nama, normalisasi kedua operand secara eksplisit sebelum memanggil similarity. Fungsi similarity sendiri bersifat case-sensitive dan tidak melakukan normalisasi otomatis.

## Kontrak dan batasan

- Operasi UTF-8 menghitung code point, bukan grapheme cluster. Normalisasi Unicode dan case folding penuh belum tersedia.
- Slug menghapus huruf non-ASCII, bukan transliterasi.
- Input tervalidasi dibatasi 1 MiB; distance maksimal 2048 code point per operand, waktu O(m*n). escapeHtml memakai ENT_QUOTES, ENT_SUBSTITUTE, ENT_HTML5 dan UTF-8.
- Masking bukan enkripsi; tidak menyembunyikan panjang nilai. Jika tidak ada ruang menyembunyikan sebagian karakter, seluruh nilai dimasking.
- Similarity bukan bukti identitas, bukan verifikasi biometrik dan bukan keputusan otomatis terkait daftar nasabah. Validasi hasil dengan atribut lain.
- HTML escaping tidak berlaku untuk konteks JavaScript, CSS, URL atau SQL.

[Source](../Utilities/StringHelper.php) · [Suite test](../Utilities/UtilitiesTest.php) · [Laporan pengujian](../Utilities/TEST_REPORT.txt)
