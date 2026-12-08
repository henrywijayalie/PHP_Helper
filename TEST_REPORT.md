# Hasil pengujian Query Helper

Fixture dibuat pada database lokal terisolasi. Nilai pada tabel berasal dari data sintetis.

| PHP | Driver | Versi DB | Skenario | Harapan | Aktual | Status |
|---|---|---|---|---|---|---|
| 8.3.0 | sqlite | 3.40.0 | CRUD; SELECT without, with one, with several predicates; SELECT one and empty | `[4,[2],[4],2,[],null,1,0,1,0,true,false,3]` | `[4,[2],[4],2,[],null,1,0,1,0,true,false,3]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Custom query, named/zero/one-based binding, scalar NULL/absent, execute | `[1,1,12,null,true,null,false,1,"changed"]` | `[1,1,12,null,true,null,false,1,"changed"]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | WHERE comparisons, ranges, IN, NULL, nested Boolean logic | `[[1,2,3,4],[1,3],[1,2,4],[1,4],[2],[1],[3],[1,2,4],[2,3,4],[1,2,4],[1,3]]` | `[[1,2,3,4],[1,3],[1,2,4],[1,4],[2],[1],[3],[1,2,4],[2,3,4],[1,2,4],[1,3]]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Empty IN/NOT IN, explicit NULL, unsafe operators/operands/depth/parameter count | `[0,4,1,3,8]` | `[0,4,1,3,8]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Identifier/operator injection rejection and literal value preservation | `[10,"literal' OR 'literal",1]` | `[10,"literal' OR 'literal",1]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Allowlist, mixed/invalid custom binding, generated parameter uniqueness | `[6,"updated",9]` | `[6,"updated",9]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Mass-mutation guard with nested constants, empty groups, explicit opt-in | `[5,0,2,2,0]` | `[5,0,2,2,0]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Unknown identifier and invalid SQL fail in exception and silent PDO modes | `[2,2,true]` | `[2,2,true]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | JOIN column/value, GROUP BY, HAVING, DISTINCT, LEFT and CROSS JOIN | `[[2],[2,1],2,4,16]` | `[[2],[2,1],2,4,16]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Pagination DISTINCT and GROUP/HAVING, optional COUNT, bounds, offset and empties | `[2,[2],false,true,2,null,true,[3,4],[3,4],0,[],4]` | `[2,[2],false,true,2,null,true,[3,4],[3,4],0,[],4]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Streaming is lazy, early cursor release and full iteration | `[0,1,"closed",4,4]` | `[0,1,"closed",4,4]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Lossless strings, Unicode, NULL/default, binary and LOB streams | `["你好 é","default-value",null,"","100000000000000000000.000100","9223372036854775808","00ff22","00316f",2]` | `["你好 é","default-value",null,"","100000000000000000000.000100","9223372036854775808","00ff22","00316f",2]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Signed integers, booleans, float, date and DateTimeInterface bind | `[-72,1,1.25,"2026-03-05","2026-03-05 14:04:03.123456"]` | `[-72,1,1.25,"2026-03-05","2026-03-05 14:04:03.123456"]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Metadata logging excludes SQL, values, scalar data and exception text; logger failure is isolated | `[true,true,true,1]` | `[true,true,true,1]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Commit, callback return, Throwable rollback and invalid query rollback | `["done",true,true,[1],false]` | `["done",true,true,[1],false]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Nested transaction/savepoint and caller ownership | `[[1,2,4],true,0]` | `[[1,2,4],true,0]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Batch validates structure, adapts to parameter caps, rolls back prior chunks | `[0,5,3,5,6]` | `[0,5,3,5,6]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Bulk array/generator/iterator; automatic mapping, reverse key order, PREPARED | `["BATCH",2,2,"PREPARED",3,6,[1,2,3,4,5,6]]` | `["BATCH",2,2,"PREPARED",3,6,[1,2,3,4,5,6]]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Bulk mapping validation, inconsistent records, invalid type and maxRecords | `[2,4,0]` | `[2,4,0]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Bulk CSV generator, renamed mapping, transform, bounded batches and progress | `[5,3,[2,4,5],[0,0,0],5,"N2"]` | `[5,3,[2,4,5],[0,0,0],5,"N2"]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Bulk progress callback failure and cancellation boundaries ALL/BATCH/NONE | `["rolledBack","cancelled",0,"cancelled",2,"cancelled",null,4]` | `["rolledBack","cancelled",0,"cancelled",2,"cancelled",null,4]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Bulk constraint failure, atomic rollback, partial completion and continue on error | `["failed",0,"partiallyCompleted",1,null,"partiallyCompleted",2,1,[1,3,4]]` | `["failed",0,"partiallyCompleted",1,null,"partiallyCompleted",2,1,[1,3,4]]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Bulk caller transaction, savepoint rollback, NONE pending and independent BATCH rejection | `["pendingCallerCommit",null,"rolledBackToSavepoint","pendingCallerCommit",2,0]` | `["pendingCallerCommit",null,"rolledBackToSavepoint","pendingCallerCommit",2,0]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Large single-pass transfer and verified count/sum | `[20000,20000,200010000,true]` | `[20000,20000,200010000,true]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Bulk cross-connection PDOStatement, caller source cursor, duplicate labels and same connection guard | `[2,[1,2],"two",2,3]` | `[2,[1,2],"two",2,3]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Identity/default ID and driver-native last insert ID as string | `[true,2,2]` | `[true,2,2]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Commit failure from deferred constraint, confirmed rollback and usable connection | `["commit",false,0]` | `["commit",false,0]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Rollback failure preserves original error and records cleanup error | `[true,"rollback",true,false]` | `[true,"rollback",true,false]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Fetch failure in a lazy stream is a sanitized exception | `["fetch",false,1]` | `["fetch",false,1]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | SQLite schema REPLACE policy is overridden for builder INSERT | `["existing",1]` | `["existing",1]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | RIGHT and FULL OUTER JOIN support or explicit rejection | `[4,4]` | `[4,4]` | PASS |
| 8.3.0 | sqlite | 3.40.0 | Native bulk strategy and fallback | `["unsupported","BATCH",1]` | `["unsupported","BATCH",1]` | PASS |
| 8.3.0 | mysql | 8.2.0 | CRUD; SELECT without, with one, with several predicates; SELECT one and empty | `[4,[2],[4],2,[],null,1,0,1,0,true,false,3]` | `[4,[2],[4],2,[],null,1,0,1,0,true,false,3]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Custom query, named/zero/one-based binding, scalar NULL/absent, execute | `[1,1,12,null,true,null,false,1,"changed"]` | `[1,1,12,null,true,null,false,1,"changed"]` | PASS |
| 8.3.0 | mysql | 8.2.0 | WHERE comparisons, ranges, IN, NULL, nested Boolean logic | `[[1,2,3,4],[1,3],[1,2,4],[1,4],[2],[1],[3],[1,2,4],[2,3,4],[1,2,4],[1,3]]` | `[[1,2,3,4],[1,3],[1,2,4],[1,4],[2],[1],[3],[1,2,4],[2,3,4],[1,2,4],[1,3]]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Empty IN/NOT IN, explicit NULL, unsafe operators/operands/depth/parameter count | `[0,4,1,3,8]` | `[0,4,1,3,8]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Identifier/operator injection rejection and literal value preservation | `[10,"literal' OR 'literal",1]` | `[10,"literal' OR 'literal",1]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Allowlist, mixed/invalid custom binding, generated parameter uniqueness | `[6,"updated",9]` | `[6,"updated",9]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Mass-mutation guard with nested constants, empty groups, explicit opt-in | `[5,0,2,2,0]` | `[5,0,2,2,0]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Unknown identifier and invalid SQL fail in exception and silent PDO modes | `[2,2,true]` | `[2,2,true]` | PASS |
| 8.3.0 | mysql | 8.2.0 | JOIN column/value, GROUP BY, HAVING, DISTINCT, LEFT and CROSS JOIN | `[[2],[2,1],2,4,16]` | `[[2],[2,1],2,4,16]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Pagination DISTINCT and GROUP/HAVING, optional COUNT, bounds, offset and empties | `[2,[2],false,true,2,null,true,[3,4],[3,4],0,[],4]` | `[2,[2],false,true,2,null,true,[3,4],[3,4],0,[],4]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Streaming is lazy, early cursor release and full iteration | `[0,1,"closed",4,4]` | `[0,1,"closed",4,4]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Lossless strings, Unicode, NULL/default, binary and LOB streams | `["你好 é","default-value",null,"","100000000000000000000.000100","9223372036854775808","00ff22","00316f",2]` | `["你好 é","default-value",null,"","100000000000000000000.000100","9223372036854775808","00ff22","00316f",2]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Signed integers, booleans, float, date and DateTimeInterface bind | `[-72,1,1.25,"2026-03-05","2026-03-05 14:04:03.123456"]` | `[-72,1,1.25,"2026-03-05","2026-03-05 14:04:03.123456"]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Metadata logging excludes SQL, values, scalar data and exception text; logger failure is isolated | `[true,true,true,1]` | `[true,true,true,1]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Commit, callback return, Throwable rollback and invalid query rollback | `["done",true,true,[1],false]` | `["done",true,true,[1],false]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Nested transaction/savepoint and caller ownership | `[[1,2,4],true,0]` | `[[1,2,4],true,0]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Batch validates structure, adapts to parameter caps, rolls back prior chunks | `[0,5,3,5,6]` | `[0,5,3,5,6]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Bulk array/generator/iterator; automatic mapping, reverse key order, PREPARED | `["BATCH",2,2,"PREPARED",3,6,[1,2,3,4,5,6]]` | `["BATCH",2,2,"PREPARED",3,6,[1,2,3,4,5,6]]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Bulk mapping validation, inconsistent records, invalid type and maxRecords | `[2,4,0]` | `[2,4,0]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Bulk CSV generator, renamed mapping, transform, bounded batches and progress | `[5,3,[2,4,5],[0,0,0],5,"N2"]` | `[5,3,[2,4,5],[0,0,0],5,"N2"]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Bulk progress callback failure and cancellation boundaries ALL/BATCH/NONE | `["rolledBack","cancelled",0,"cancelled",2,"cancelled",null,4]` | `["rolledBack","cancelled",0,"cancelled",2,"cancelled",null,4]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Bulk constraint failure, atomic rollback, partial completion and continue on error | `["failed",0,"partiallyCompleted",1,null,"partiallyCompleted",2,1,[1,3,4]]` | `["failed",0,"partiallyCompleted",1,null,"partiallyCompleted",2,1,[1,3,4]]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Bulk caller transaction, savepoint rollback, NONE pending and independent BATCH rejection | `["pendingCallerCommit",null,"rolledBackToSavepoint","pendingCallerCommit",2,0]` | `["pendingCallerCommit",null,"rolledBackToSavepoint","pendingCallerCommit",2,0]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Large single-pass transfer and verified count/sum | `[20000,20000,200010000,true]` | `[20000,20000,200010000,true]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Bulk cross-connection PDOStatement, caller source cursor, duplicate labels and same connection guard | `[2,[1,2],"two",2,3]` | `[2,[1,2],"two",2,3]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Identity/default ID and driver-native last insert ID as string | `[true,2,2]` | `[true,2,2]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Native DECIMAL precision and qualified identifiers | `["9007199254740993123456789.000100",true]` | `["9007199254740993123456789.000100",true]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Non-strict MySQL bulk truncation warning stops and rolls back ALL | `["insert warning check","01000","rolledBack",1,2,0]` | `["insert warning check","01000","rolledBack",1,2,0]` | PASS |
| 8.3.0 | mysql | 8.2.0 | RIGHT and FULL OUTER JOIN support or explicit rejection | `[4,"unsupported"]` | `[4,"unsupported"]` | PASS |
| 8.3.0 | mysql | 8.2.0 | Native bulk strategy and fallback | `["unsupported","BATCH",1]` | `["unsupported","BATCH",1]` | PASS |
| 8.3.0 | mariadb | - | Suite integrasi lengkap | `"Semua skenario PASS"` | `"driver or isolated test DSN unavailable"` | NOT TESTED |
| 8.3.0 | pgsql | 15.5 | CRUD; SELECT without, with one, with several predicates; SELECT one and empty | `[4,[2],[4],2,[],null,1,0,1,0,true,false,3]` | `[4,[2],[4],2,[],null,1,0,1,0,true,false,3]` | PASS |
| 8.3.0 | pgsql | 15.5 | Custom query, named/zero/one-based binding, scalar NULL/absent, execute | `[1,1,12,null,true,null,false,1,"changed"]` | `[1,1,12,null,true,null,false,1,"changed"]` | PASS |
| 8.3.0 | pgsql | 15.5 | WHERE comparisons, ranges, IN, NULL, nested Boolean logic | `[[1,2,3,4],[1,3],[1,2,4],[1,4],[2],[1],[3],[1,2,4],[2,3,4],[1,2,4],[1,3]]` | `[[1,2,3,4],[1,3],[1,2,4],[1,4],[2],[1],[3],[1,2,4],[2,3,4],[1,2,4],[1,3]]` | PASS |
| 8.3.0 | pgsql | 15.5 | Empty IN/NOT IN, explicit NULL, unsafe operators/operands/depth/parameter count | `[0,4,1,3,8]` | `[0,4,1,3,8]` | PASS |
| 8.3.0 | pgsql | 15.5 | Identifier/operator injection rejection and literal value preservation | `[10,"literal' OR 'literal",1]` | `[10,"literal' OR 'literal",1]` | PASS |
| 8.3.0 | pgsql | 15.5 | Allowlist, mixed/invalid custom binding, generated parameter uniqueness | `[6,"updated",9]` | `[6,"updated",9]` | PASS |
| 8.3.0 | pgsql | 15.5 | Mass-mutation guard with nested constants, empty groups, explicit opt-in | `[5,0,2,2,0]` | `[5,0,2,2,0]` | PASS |
| 8.3.0 | pgsql | 15.5 | Unknown identifier and invalid SQL fail in exception and silent PDO modes | `[2,2,true]` | `[2,2,true]` | PASS |
| 8.3.0 | pgsql | 15.5 | JOIN column/value, GROUP BY, HAVING, DISTINCT, LEFT and CROSS JOIN | `[[2],[2,1],2,4,16]` | `[[2],[2,1],2,4,16]` | PASS |
| 8.3.0 | pgsql | 15.5 | Pagination DISTINCT and GROUP/HAVING, optional COUNT, bounds, offset and empties | `[2,[2],false,true,2,null,true,[3,4],[3,4],0,[],4]` | `[2,[2],false,true,2,null,true,[3,4],[3,4],0,[],4]` | PASS |
| 8.3.0 | pgsql | 15.5 | Streaming is lazy, early cursor release and full iteration | `[0,1,"closed",4,4]` | `[0,1,"closed",4,4]` | PASS |
| 8.3.0 | pgsql | 15.5 | Lossless strings, Unicode, NULL/default, binary and LOB streams | `["你好 é","default-value",null,"","100000000000000000000.000100","9223372036854775808","00ff22","00316f",2]` | `["你好 é","default-value",null,"","100000000000000000000.000100","9223372036854775808","00ff22","00316f",2]` | PASS |
| 8.3.0 | pgsql | 15.5 | Signed integers, booleans, float, date and DateTimeInterface bind | `[-72,1,1.25,"2026-03-05","2026-03-05 14:04:03.123456"]` | `[-72,1,1.25,"2026-03-05","2026-03-05 14:04:03.123456"]` | PASS |
| 8.3.0 | pgsql | 15.5 | Metadata logging excludes SQL, values, scalar data and exception text; logger failure is isolated | `[true,true,true,1]` | `[true,true,true,1]` | PASS |
| 8.3.0 | pgsql | 15.5 | Commit, callback return, Throwable rollback and invalid query rollback | `["done",true,true,[1],false]` | `["done",true,true,[1],false]` | PASS |
| 8.3.0 | pgsql | 15.5 | Nested transaction/savepoint and caller ownership | `[[1,2,4],true,0]` | `[[1,2,4],true,0]` | PASS |
| 8.3.0 | pgsql | 15.5 | Batch validates structure, adapts to parameter caps, rolls back prior chunks | `[0,5,3,5,6]` | `[0,5,3,5,6]` | PASS |
| 8.3.0 | pgsql | 15.5 | Bulk array/generator/iterator; automatic mapping, reverse key order, PREPARED | `["BATCH",2,2,"PREPARED",3,6,[1,2,3,4,5,6]]` | `["BATCH",2,2,"PREPARED",3,6,[1,2,3,4,5,6]]` | PASS |
| 8.3.0 | pgsql | 15.5 | Bulk mapping validation, inconsistent records, invalid type and maxRecords | `[2,4,0]` | `[2,4,0]` | PASS |
| 8.3.0 | pgsql | 15.5 | Bulk CSV generator, renamed mapping, transform, bounded batches and progress | `[5,3,[2,4,5],[0,0,0],5,"N2"]` | `[5,3,[2,4,5],[0,0,0],5,"N2"]` | PASS |
| 8.3.0 | pgsql | 15.5 | Bulk progress callback failure and cancellation boundaries ALL/BATCH/NONE | `["rolledBack","cancelled",0,"cancelled",2,"cancelled",null,4]` | `["rolledBack","cancelled",0,"cancelled",2,"cancelled",null,4]` | PASS |
| 8.3.0 | pgsql | 15.5 | Bulk constraint failure, atomic rollback, partial completion and continue on error | `["failed",0,"partiallyCompleted",1,null,"partiallyCompleted",2,1,[1,3,4]]` | `["failed",0,"partiallyCompleted",1,null,"partiallyCompleted",2,1,[1,3,4]]` | PASS |
| 8.3.0 | pgsql | 15.5 | Bulk caller transaction, savepoint rollback, NONE pending and independent BATCH rejection | `["pendingCallerCommit",null,"rolledBackToSavepoint","pendingCallerCommit",2,0]` | `["pendingCallerCommit",null,"rolledBackToSavepoint","pendingCallerCommit",2,0]` | PASS |
| 8.3.0 | pgsql | 15.5 | Large single-pass transfer and verified count/sum | `[20000,20000,200010000,true]` | `[20000,20000,200010000,true]` | PASS |
| 8.3.0 | pgsql | 15.5 | Bulk cross-connection PDOStatement, caller source cursor, duplicate labels and same connection guard | `[2,[1,2],"two",2,3]` | `[2,[1,2],"two",2,3]` | PASS |
| 8.3.0 | pgsql | 15.5 | Identity/default ID and driver-native last insert ID as string | `[true,2,2]` | `[true,2,2]` | PASS |
| 8.3.0 | pgsql | 15.5 | Commit failure from deferred constraint, confirmed rollback and usable connection | `["commit",false,0]` | `["commit",false,0]` | PASS |
| 8.3.0 | pgsql | 15.5 | Native DECIMAL precision and qualified identifiers | `["9007199254740993123456789.000100",true]` | `["9007199254740993123456789.000100",true]` | PASS |
| 8.3.0 | pgsql | 15.5 | RIGHT and FULL OUTER JOIN support or explicit rejection | `[4,4]` | `[4,4]` | PASS |
| 8.3.0 | pgsql | 15.5 | Native bulk strategy and fallback | `["NATIVE",null,null,true,true,true,4]` | `["NATIVE",null,null,true,true,true,4]` | PASS |
| 8.3.0 | sqlsrv | - | Suite integrasi lengkap | `"Semua skenario PASS"` | `"driver or isolated test DSN unavailable"` | NOT TESTED |
| 8.3.0 | mysql | 8.2.0 | SQLite → mysql mapping, exact text, binary, NULL and total | `[2,true,"00ff",true,112]` | `[2,true,"00ff",true,112]` | PASS |
| 8.3.0 | pgsql | 15.5 | SQLite → pgsql mapping, exact text, binary, NULL and total | `[2,true,"00ff",true,112]` | `[2,true,"00ff",true,112]` | PASS |
| 8.3.0 | mariadb | - | SQLite → mariadb mapping, exact text, binary, NULL and total | `[2,true,"00ff",true,112]` | `"driver or isolated test DSN unavailable"` | NOT TESTED |
| 8.3.0 | sqlsrv | - | SQLite → sqlsrv mapping, exact text, binary, NULL and total | `[2,true,"00ff",true,112]` | `"driver or isolated test DSN unavailable"` | NOT TESTED |

PASS 94 · FAIL 0 · NOT TESTED 4

## Verifikasi contoh dan runtime

| Skenario | Driver dan PHP | Hasil aktual | Status |
|---|---|---|---|
| PHP lint untuk enam file PHP | PHP 8.3.0 CLI | Enam file lolos sintaks. | PASS |
| Memuat runtime dan mengecek 16 fungsi publik | PHP 8.3.0 CLI | Semua fungsi tersedia tanpa output saat `require_once`. | PASS |
| `Example.php` menunjukkan seluruh API | SQLite 3.40.0, PHP 8.3.0 | Tiga baris dibaca dan diarsipkan. Satu UPDATE dan satu DELETE terverifikasi. | PASS |
| `BulkCopyExample.php` membaca CSV dan memetakan data lintas dua koneksi | SQLite 3.40.0 → SQLite 3.40.0 dan SQLite 3.40.0 → PostgreSQL 15.5, PHP 8.3.0 | Dua baris per tujuan, nama Unicode dan nilai desimal teks cocok. | PASS |
| PoC finansial | Dua database SQLite 3.40.0, PHP 8.3.0 | Saldo 37.450 dan 22.550 minor units, empat baris pada tiap arsip, debit −12.650 dan kredit 12.650. Rollback dan penolakan identifier terverifikasi. | PASS |

SQL Server tidak dijalankan karena PDO CLI tidak memiliki `pdo_sqlsrv`. MariaDB tidak dijalankan karena instance uji yang dapat diakses tidak tersedia. Runtime PHP 8.2 belum tersedia untuk pengujian langsung.
