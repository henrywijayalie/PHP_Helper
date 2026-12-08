# Hasil pengujian Query Helper

Fixture dibuat pada database lokal terisolasi. Nilai pada tabel berasal dari data sintetis.

| ID | Tipe | PHP | Driver | Versi DB | Skenario | Harapan | Aktual | Status |
|---|---|---|---|---|---|---|---|---|
| V1-BA20CD5A | integration | 8.3.0 | sqlite | 3.40.0 | CRUD; SELECT without, with one, with several predicates; SELECT one and empty | `[4,[2],[4],2,[],null,1,0,1,0,true,false,3]` | `[4,[2],[4],2,[],null,1,0,1,0,true,false,3]` | PASS |
| V1-F6A81C60 | integration | 8.3.0 | sqlite | 3.40.0 | Custom query, named/zero/one-based binding, scalar NULL/absent, execute | `[1,1,12,null,true,null,false,1,"changed"]` | `[1,1,12,null,true,null,false,1,"changed"]` | PASS |
| V1-78B0E94C | integration | 8.3.0 | sqlite | 3.40.0 | WHERE comparisons, ranges, IN, NULL, nested Boolean logic | `[[1,2,3,4],[1,3],[1,2,4],[1,4],[2],[1],[3],[1,2,4],[2,3,4],[1,2,4],[1,3]]` | `[[1,2,3,4],[1,3],[1,2,4],[1,4],[2],[1],[3],[1,2,4],[2,3,4],[1,2,4],[1,3]]` | PASS |
| V1-0043F376 | integration | 8.3.0 | sqlite | 3.40.0 | Empty IN/NOT IN, explicit NULL, unsafe operators/operands/depth/parameter count | `[0,4,1,3,8]` | `[0,4,1,3,8]` | PASS |
| V1-76FBEF50 | integration | 8.3.0 | sqlite | 3.40.0 | Identifier/operator injection rejection and literal value preservation | `[10,"literal' OR 'literal",1]` | `[10,"literal' OR 'literal",1]` | PASS |
| V1-531928D6 | integration | 8.3.0 | sqlite | 3.40.0 | Allowlist, mixed/invalid custom binding, generated parameter uniqueness | `[6,"updated",9]` | `[6,"updated",9]` | PASS |
| V1-7823C6A6 | integration | 8.3.0 | sqlite | 3.40.0 | Mass-mutation guard with nested constants, empty groups, explicit opt-in | `[5,0,2,2,0]` | `[5,0,2,2,0]` | PASS |
| V1-F5D9E39F | integration | 8.3.0 | sqlite | 3.40.0 | Unknown identifier and invalid SQL fail in exception and silent PDO modes | `[2,2,true]` | `[2,2,true]` | PASS |
| V1-257B9A6D | integration | 8.3.0 | sqlite | 3.40.0 | JOIN column/value, GROUP BY, HAVING, DISTINCT, LEFT and CROSS JOIN | `[[2],[2,1],2,4,16]` | `[[2],[2,1],2,4,16]` | PASS |
| V1-87ECBF81 | integration | 8.3.0 | sqlite | 3.40.0 | Pagination DISTINCT and GROUP/HAVING, optional COUNT, bounds, offset and empties | `[2,[2],false,true,2,null,true,[3,4],[3,4],0,[],4]` | `[2,[2],false,true,2,null,true,[3,4],[3,4],0,[],4]` | PASS |
| V1-9BCD992F | integration | 8.3.0 | sqlite | 3.40.0 | Streaming is lazy, early cursor release and full iteration | `[0,1,"closed",4,4]` | `[0,1,"closed",4,4]` | PASS |
| V1-881D8F56 | integration | 8.3.0 | sqlite | 3.40.0 | Lossless strings, Unicode, NULL/default, binary and LOB streams | `["你好 é","default-value",null,"","100000000000000000000.000100","9223372036854775808","00ff22","00316f",2]` | `["你好 é","default-value",null,"","100000000000000000000.000100","9223372036854775808","00ff22","00316f",2]` | PASS |
| V1-F783F4FE | integration | 8.3.0 | sqlite | 3.40.0 | Signed integers, booleans, float, date and DateTimeInterface bind | `[-72,1,1.25,"2026-03-05","2026-03-05 14:04:03.123456"]` | `[-72,1,1.25,"2026-03-05","2026-03-05 14:04:03.123456"]` | PASS |
| V1-3F3E500A | integration | 8.3.0 | sqlite | 3.40.0 | Metadata logging excludes SQL, values, scalar data and exception text; logger failure is isolated | `[true,true,true,1]` | `[true,true,true,1]` | PASS |
| V1-F2D2A36F | integration | 8.3.0 | sqlite | 3.40.0 | Commit, callback return, Throwable rollback and invalid query rollback | `["done",true,true,[1],false]` | `["done",true,true,[1],false]` | PASS |
| V1-1A0E560E | integration | 8.3.0 | sqlite | 3.40.0 | Nested transaction/savepoint and caller ownership | `[[1,2,4],true,0]` | `[[1,2,4],true,0]` | PASS |
| V1-A45B272C | integration | 8.3.0 | sqlite | 3.40.0 | Batch validates structure, adapts to parameter caps, rolls back prior chunks | `[0,5,3,5,6]` | `[0,5,3,5,6]` | PASS |
| V1-14F3F9BD | integration | 8.3.0 | sqlite | 3.40.0 | Bulk array/generator/iterator; automatic mapping, reverse key order, PREPARED | `["BATCH",2,2,"PREPARED",3,6,[1,2,3,4,5,6]]` | `["BATCH",2,2,"PREPARED",3,6,[1,2,3,4,5,6]]` | PASS |
| V1-413C20B9 | integration | 8.3.0 | sqlite | 3.40.0 | Bulk mapping validation, inconsistent records, invalid type and maxRecords | `[2,4,0]` | `[2,4,0]` | PASS |
| V1-219CF10F | integration | 8.3.0 | sqlite | 3.40.0 | Bulk CSV generator, renamed mapping, transform, bounded batches and progress | `[5,3,[2,4,5],[0,0,0],5,"N2"]` | `[5,3,[2,4,5],[0,0,0],5,"N2"]` | PASS |
| V1-4F9A6338 | integration | 8.3.0 | sqlite | 3.40.0 | Bulk progress callback failure and cancellation boundaries ALL/BATCH/NONE | `["rolledBack","cancelled",0,"cancelled",2,"cancelled",null,4]` | `["rolledBack","cancelled",0,"cancelled",2,"cancelled",null,4]` | PASS |
| V1-16557633 | integration | 8.3.0 | sqlite | 3.40.0 | Bulk constraint failure, atomic rollback, partial completion and continue on error | `["failed",0,"partiallyCompleted",1,null,"partiallyCompleted",2,1,[1,3,4]]` | `["failed",0,"partiallyCompleted",1,null,"partiallyCompleted",2,1,[1,3,4]]` | PASS |
| V1-C7E586F2 | integration | 8.3.0 | sqlite | 3.40.0 | Bulk caller transaction, savepoint rollback, NONE pending and independent BATCH rejection | `["pendingCallerCommit",null,"rolledBackToSavepoint","pendingCallerCommit",2,0]` | `["pendingCallerCommit",null,"rolledBackToSavepoint","pendingCallerCommit",2,0]` | PASS |
| V1-F8B11B44 | integration | 8.3.0 | sqlite | 3.40.0 | Large single-pass transfer and verified count/sum | `[20000,20000,200010000,true]` | `[20000,20000,200010000,true]` | PASS |
| V1-F3FECCE7 | integration | 8.3.0 | sqlite | 3.40.0 | Bulk cross-connection PDOStatement, caller source cursor, duplicate labels and same connection guard | `[2,[1,2],"two",2,3]` | `[2,[1,2],"two",2,3]` | PASS |
| V1-BF57B8C9 | integration | 8.3.0 | sqlite | 3.40.0 | Identity/default ID and driver-native last insert ID as string | `[true,2,2]` | `[true,2,2]` | PASS |
| V1-1E421996 | integration | 8.3.0 | sqlite | 3.40.0 | Commit failure from deferred constraint, confirmed rollback and usable connection | `["commit",false,0]` | `["commit",false,0]` | PASS |
| V1-FEDAE0D4 | integration | 8.3.0 | sqlite | 3.40.0 | Rollback failure preserves original error and records cleanup error | `[true,"rollback",true,false]` | `[true,"rollback",true,false]` | PASS |
| V1-C36F312C | integration | 8.3.0 | sqlite | 3.40.0 | Fetch failure in a lazy stream is a sanitized exception | `["fetch",false,1]` | `["fetch",false,1]` | PASS |
| V1-45C195B8 | integration | 8.3.0 | sqlite | 3.40.0 | SQLite schema REPLACE policy is overridden for builder INSERT | `["existing",1]` | `["existing",1]` | PASS |
| V1-5A447143 | integration | 8.3.0 | sqlite | 3.40.0 | RIGHT and FULL OUTER JOIN support or explicit rejection | `[4,4]` | `[4,4]` | PASS |
| V1-A115598B | integration | 8.3.0 | sqlite | 3.40.0 | Native bulk strategy and fallback | `["unsupported","BATCH",1]` | `["unsupported","BATCH",1]` | PASS |
| V2-C001-1 | integration | 8.3.0 | sqlite | 3.40.0 | V2-C001-1 Commit and restart preserve replacement transaction ownership | `[true,"rollbackUnknown",["transaction ownership"],[1]]` | `[true,"rollbackUnknown",["transaction ownership"],[1]]` | PASS |
| V2-C001-2 | integration | 8.3.0 | sqlite | 3.40.0 | V2-C001-2 Rollback and restart with an original Throwable | `[true,true,0]` | `[true,true,0]` | PASS |
| V2-C001-3 | integration | 8.3.0 | sqlite | 3.40.0 | V2-C001-3 Nested scope replacement and unexpected rollback | `[true,true,[1]]` | `[true,true,[1]]` | PASS |
| V2-C003-1 | integration | 8.3.0 | sqlite | 3.40.0 | V2-C003-1 EXISTS uses constant with allowlists and preserves DISTINCT offset and grouped HAVING | `[true,false,true,true]` | `[true,false,true,true]` | PASS |
| V2-C004-1 | integration | 8.3.0 | sqlite | 3.40.0 | V2-C004-1 Custom SQL literals and comments retain tokens and PDO rejects excess parameters | `[":literal ?",14,true,true]` | `[":literal ?",14,true,true]` | PASS |
| V2-SEC-1 | integration | 8.3.0 | sqlite | 3.40.0 | V2-SEC-1 Malformed identifiers, qualification and wildcard restrictions, large payload and invalid types | `[8,6,true,1]` | `[8,6,true,1]` | PASS |
| V2-BULK-1 | integration | 8.3.0 | sqlite | 3.40.0 | V2-BULK-1 Pre-read and final cancellation and source-generator exception | `[0,"cancelled",0,"cancelled",2,2,"rolledBack",1,0]` | `[0,"cancelled",0,"cancelled",2,2,"rolledBack",1,0]` | PASS |
| V2-BULK-2 | integration | 8.3.0 | sqlite | 3.40.0 | V2-BULK-2 Case-sensitive mapping, transform failure and caller-owned LOB lifetime | `[true,"rolledBack",1,true,1]` | `[true,"rolledBack",1,true,1]` | PASS |
| V2-C004-2 | integration | 8.3.0 | sqlite | 3.40.0 | V2-C004-2 SQLite native unbound parameter and portable explicit NULL | `[null,true,null,true]` | `[null,true,null,true]` | PASS |
| V2-RES-1 | integration | 8.3.0 | sqlite | 3.40.0 | V2-RES-1 Repeated PDO, statement and abandoned generator are collectable | `[true,true]` | `[true,true]` | PASS |
| V1-BA20CD5A | integration | 8.3.0 | mysql | 8.2.0 | CRUD; SELECT without, with one, with several predicates; SELECT one and empty | `[4,[2],[4],2,[],null,1,0,1,0,true,false,3]` | `[4,[2],[4],2,[],null,1,0,1,0,true,false,3]` | PASS |
| V1-F6A81C60 | integration | 8.3.0 | mysql | 8.2.0 | Custom query, named/zero/one-based binding, scalar NULL/absent, execute | `[1,1,12,null,true,null,false,1,"changed"]` | `[1,1,12,null,true,null,false,1,"changed"]` | PASS |
| V1-78B0E94C | integration | 8.3.0 | mysql | 8.2.0 | WHERE comparisons, ranges, IN, NULL, nested Boolean logic | `[[1,2,3,4],[1,3],[1,2,4],[1,4],[2],[1],[3],[1,2,4],[2,3,4],[1,2,4],[1,3]]` | `[[1,2,3,4],[1,3],[1,2,4],[1,4],[2],[1],[3],[1,2,4],[2,3,4],[1,2,4],[1,3]]` | PASS |
| V1-0043F376 | integration | 8.3.0 | mysql | 8.2.0 | Empty IN/NOT IN, explicit NULL, unsafe operators/operands/depth/parameter count | `[0,4,1,3,8]` | `[0,4,1,3,8]` | PASS |
| V1-76FBEF50 | integration | 8.3.0 | mysql | 8.2.0 | Identifier/operator injection rejection and literal value preservation | `[10,"literal' OR 'literal",1]` | `[10,"literal' OR 'literal",1]` | PASS |
| V1-531928D6 | integration | 8.3.0 | mysql | 8.2.0 | Allowlist, mixed/invalid custom binding, generated parameter uniqueness | `[6,"updated",9]` | `[6,"updated",9]` | PASS |
| V1-7823C6A6 | integration | 8.3.0 | mysql | 8.2.0 | Mass-mutation guard with nested constants, empty groups, explicit opt-in | `[5,0,2,2,0]` | `[5,0,2,2,0]` | PASS |
| V1-F5D9E39F | integration | 8.3.0 | mysql | 8.2.0 | Unknown identifier and invalid SQL fail in exception and silent PDO modes | `[2,2,true]` | `[2,2,true]` | PASS |
| V1-257B9A6D | integration | 8.3.0 | mysql | 8.2.0 | JOIN column/value, GROUP BY, HAVING, DISTINCT, LEFT and CROSS JOIN | `[[2],[2,1],2,4,16]` | `[[2],[2,1],2,4,16]` | PASS |
| V1-87ECBF81 | integration | 8.3.0 | mysql | 8.2.0 | Pagination DISTINCT and GROUP/HAVING, optional COUNT, bounds, offset and empties | `[2,[2],false,true,2,null,true,[3,4],[3,4],0,[],4]` | `[2,[2],false,true,2,null,true,[3,4],[3,4],0,[],4]` | PASS |
| V1-9BCD992F | integration | 8.3.0 | mysql | 8.2.0 | Streaming is lazy, early cursor release and full iteration | `[0,1,"closed",4,4]` | `[0,1,"closed",4,4]` | PASS |
| V1-881D8F56 | integration | 8.3.0 | mysql | 8.2.0 | Lossless strings, Unicode, NULL/default, binary and LOB streams | `["你好 é","default-value",null,"","100000000000000000000.000100","9223372036854775808","00ff22","00316f",2]` | `["你好 é","default-value",null,"","100000000000000000000.000100","9223372036854775808","00ff22","00316f",2]` | PASS |
| V1-F783F4FE | integration | 8.3.0 | mysql | 8.2.0 | Signed integers, booleans, float, date and DateTimeInterface bind | `[-72,1,1.25,"2026-03-05","2026-03-05 14:04:03.123456"]` | `[-72,1,1.25,"2026-03-05","2026-03-05 14:04:03.123456"]` | PASS |
| V1-3F3E500A | integration | 8.3.0 | mysql | 8.2.0 | Metadata logging excludes SQL, values, scalar data and exception text; logger failure is isolated | `[true,true,true,1]` | `[true,true,true,1]` | PASS |
| V1-F2D2A36F | integration | 8.3.0 | mysql | 8.2.0 | Commit, callback return, Throwable rollback and invalid query rollback | `["done",true,true,[1],false]` | `["done",true,true,[1],false]` | PASS |
| V1-1A0E560E | integration | 8.3.0 | mysql | 8.2.0 | Nested transaction/savepoint and caller ownership | `[[1,2,4],true,0]` | `[[1,2,4],true,0]` | PASS |
| V1-A45B272C | integration | 8.3.0 | mysql | 8.2.0 | Batch validates structure, adapts to parameter caps, rolls back prior chunks | `[0,5,3,5,6]` | `[0,5,3,5,6]` | PASS |
| V1-14F3F9BD | integration | 8.3.0 | mysql | 8.2.0 | Bulk array/generator/iterator; automatic mapping, reverse key order, PREPARED | `["BATCH",2,2,"PREPARED",3,6,[1,2,3,4,5,6]]` | `["BATCH",2,2,"PREPARED",3,6,[1,2,3,4,5,6]]` | PASS |
| V1-413C20B9 | integration | 8.3.0 | mysql | 8.2.0 | Bulk mapping validation, inconsistent records, invalid type and maxRecords | `[2,4,0]` | `[2,4,0]` | PASS |
| V1-219CF10F | integration | 8.3.0 | mysql | 8.2.0 | Bulk CSV generator, renamed mapping, transform, bounded batches and progress | `[5,3,[2,4,5],[0,0,0],5,"N2"]` | `[5,3,[2,4,5],[0,0,0],5,"N2"]` | PASS |
| V1-4F9A6338 | integration | 8.3.0 | mysql | 8.2.0 | Bulk progress callback failure and cancellation boundaries ALL/BATCH/NONE | `["rolledBack","cancelled",0,"cancelled",2,"cancelled",null,4]` | `["rolledBack","cancelled",0,"cancelled",2,"cancelled",null,4]` | PASS |
| V1-16557633 | integration | 8.3.0 | mysql | 8.2.0 | Bulk constraint failure, atomic rollback, partial completion and continue on error | `["failed",0,"partiallyCompleted",1,null,"partiallyCompleted",2,1,[1,3,4]]` | `["failed",0,"partiallyCompleted",1,null,"partiallyCompleted",2,1,[1,3,4]]` | PASS |
| V1-C7E586F2 | integration | 8.3.0 | mysql | 8.2.0 | Bulk caller transaction, savepoint rollback, NONE pending and independent BATCH rejection | `["pendingCallerCommit",null,"rolledBackToSavepoint","pendingCallerCommit",2,0]` | `["pendingCallerCommit",null,"rolledBackToSavepoint","pendingCallerCommit",2,0]` | PASS |
| V1-F8B11B44 | integration | 8.3.0 | mysql | 8.2.0 | Large single-pass transfer and verified count/sum | `[20000,20000,200010000,true]` | `[20000,20000,200010000,true]` | PASS |
| V1-F3FECCE7 | integration | 8.3.0 | mysql | 8.2.0 | Bulk cross-connection PDOStatement, caller source cursor, duplicate labels and same connection guard | `[2,[1,2],"two",2,3]` | `[2,[1,2],"two",2,3]` | PASS |
| V1-BF57B8C9 | integration | 8.3.0 | mysql | 8.2.0 | Identity/default ID and driver-native last insert ID as string | `[true,2,2]` | `[true,2,2]` | PASS |
| V1-F68775E3 | integration | 8.3.0 | mysql | 8.2.0 | Native DECIMAL precision and qualified identifiers | `["9007199254740993123456789.000100",true]` | `["9007199254740993123456789.000100",true]` | PASS |
| V1-336D766A | integration | 8.3.0 | mysql | 8.2.0 | Non-strict MySQL bulk truncation warning stops and rolls back ALL | `["insert warning check","01000","rolledBack",1,2,0]` | `["insert warning check","01000","rolledBack",1,2,0]` | PASS |
| V1-5A447143 | integration | 8.3.0 | mysql | 8.2.0 | RIGHT and FULL OUTER JOIN support or explicit rejection | `[4,"unsupported"]` | `[4,"unsupported"]` | PASS |
| V1-A115598B | integration | 8.3.0 | mysql | 8.2.0 | Native bulk strategy and fallback | `["unsupported","BATCH",1]` | `["unsupported","BATCH",1]` | PASS |
| V2-C001-1 | integration | 8.3.0 | mysql | 8.2.0 | V2-C001-1 Commit and restart preserve replacement transaction ownership | `[true,"rollbackUnknown",["transaction ownership"],[1]]` | `[true,"rollbackUnknown",["transaction ownership"],[1]]` | PASS |
| V2-C001-2 | integration | 8.3.0 | mysql | 8.2.0 | V2-C001-2 Rollback and restart with an original Throwable | `[true,true,0]` | `[true,true,0]` | PASS |
| V2-C001-3 | integration | 8.3.0 | mysql | 8.2.0 | V2-C001-3 Nested scope replacement and unexpected rollback | `[true,true,[1]]` | `[true,true,[1]]` | PASS |
| V2-C003-1 | integration | 8.3.0 | mysql | 8.2.0 | V2-C003-1 EXISTS uses constant with allowlists and preserves DISTINCT offset and grouped HAVING | `[true,false,true,true]` | `[true,false,true,true]` | PASS |
| V2-C004-1 | integration | 8.3.0 | mysql | 8.2.0 | V2-C004-1 Custom SQL literals and comments retain tokens and PDO rejects excess parameters | `[":literal ?",14,true,true]` | `[":literal ?",14,true,true]` | PASS |
| V2-SEC-1 | integration | 8.3.0 | mysql | 8.2.0 | V2-SEC-1 Malformed identifiers, qualification and wildcard restrictions, large payload and invalid types | `[8,6,true,1]` | `[8,6,true,1]` | PASS |
| V2-BULK-1 | integration | 8.3.0 | mysql | 8.2.0 | V2-BULK-1 Pre-read and final cancellation and source-generator exception | `[0,"cancelled",0,"cancelled",2,2,"rolledBack",1,0]` | `[0,"cancelled",0,"cancelled",2,2,"rolledBack",1,0]` | PASS |
| V2-BULK-2 | integration | 8.3.0 | mysql | 8.2.0 | V2-BULK-2 Case-sensitive mapping, transform failure and caller-owned LOB lifetime | `[true,"rolledBack",1,true,1]` | `[true,"rolledBack",1,true,1]` | PASS |
| V2-C001-4 | integration | 8.3.0 | mysql | 8.2.0 | V2-C001-4 Implicit DDL commit and replacement scope detection | `[true,true,[1]]` | `[true,true,[1]]` | PASS |
| V2-C002-1 | integration | 8.3.0 | mysql | 8.2.0 | V2-C002-1 ERROR atomic single insert and caller savepoint UPDATE; LOG and IGNORE | `[true,true,1,"ok","to","to",3,false]` | `[true,true,1,"ok","to","to",3,false]` | PASS |
| V2-C002-2 | integration | 8.3.0 | mysql | 8.2.0 | V2-C002-2 Explicit custom warning control and statement-scoped insert ID | `["1","40",true,"ok","to",3]` | `["1","40",true,"ok","to",3]` | PASS |
| V1-2EB8AEA5 | integration | 8.3.0 | mariadb | - | Suite integrasi lengkap | `"Semua skenario PASS"` | `"driver or isolated test DSN unavailable"` | NOT TESTED |
| V1-BA20CD5A | integration | 8.3.0 | pgsql | 15.5 | CRUD; SELECT without, with one, with several predicates; SELECT one and empty | `[4,[2],[4],2,[],null,1,0,1,0,true,false,3]` | `[4,[2],[4],2,[],null,1,0,1,0,true,false,3]` | PASS |
| V1-F6A81C60 | integration | 8.3.0 | pgsql | 15.5 | Custom query, named/zero/one-based binding, scalar NULL/absent, execute | `[1,1,12,null,true,null,false,1,"changed"]` | `[1,1,12,null,true,null,false,1,"changed"]` | PASS |
| V1-78B0E94C | integration | 8.3.0 | pgsql | 15.5 | WHERE comparisons, ranges, IN, NULL, nested Boolean logic | `[[1,2,3,4],[1,3],[1,2,4],[1,4],[2],[1],[3],[1,2,4],[2,3,4],[1,2,4],[1,3]]` | `[[1,2,3,4],[1,3],[1,2,4],[1,4],[2],[1],[3],[1,2,4],[2,3,4],[1,2,4],[1,3]]` | PASS |
| V1-0043F376 | integration | 8.3.0 | pgsql | 15.5 | Empty IN/NOT IN, explicit NULL, unsafe operators/operands/depth/parameter count | `[0,4,1,3,8]` | `[0,4,1,3,8]` | PASS |
| V1-76FBEF50 | integration | 8.3.0 | pgsql | 15.5 | Identifier/operator injection rejection and literal value preservation | `[10,"literal' OR 'literal",1]` | `[10,"literal' OR 'literal",1]` | PASS |
| V1-531928D6 | integration | 8.3.0 | pgsql | 15.5 | Allowlist, mixed/invalid custom binding, generated parameter uniqueness | `[6,"updated",9]` | `[6,"updated",9]` | PASS |
| V1-7823C6A6 | integration | 8.3.0 | pgsql | 15.5 | Mass-mutation guard with nested constants, empty groups, explicit opt-in | `[5,0,2,2,0]` | `[5,0,2,2,0]` | PASS |
| V1-F5D9E39F | integration | 8.3.0 | pgsql | 15.5 | Unknown identifier and invalid SQL fail in exception and silent PDO modes | `[2,2,true]` | `[2,2,true]` | PASS |
| V1-257B9A6D | integration | 8.3.0 | pgsql | 15.5 | JOIN column/value, GROUP BY, HAVING, DISTINCT, LEFT and CROSS JOIN | `[[2],[2,1],2,4,16]` | `[[2],[2,1],2,4,16]` | PASS |
| V1-87ECBF81 | integration | 8.3.0 | pgsql | 15.5 | Pagination DISTINCT and GROUP/HAVING, optional COUNT, bounds, offset and empties | `[2,[2],false,true,2,null,true,[3,4],[3,4],0,[],4]` | `[2,[2],false,true,2,null,true,[3,4],[3,4],0,[],4]` | PASS |
| V1-9BCD992F | integration | 8.3.0 | pgsql | 15.5 | Streaming is lazy, early cursor release and full iteration | `[0,1,"closed",4,4]` | `[0,1,"closed",4,4]` | PASS |
| V1-881D8F56 | integration | 8.3.0 | pgsql | 15.5 | Lossless strings, Unicode, NULL/default, binary and LOB streams | `["你好 é","default-value",null,"","100000000000000000000.000100","9223372036854775808","00ff22","00316f",2]` | `["你好 é","default-value",null,"","100000000000000000000.000100","9223372036854775808","00ff22","00316f",2]` | PASS |
| V1-F783F4FE | integration | 8.3.0 | pgsql | 15.5 | Signed integers, booleans, float, date and DateTimeInterface bind | `[-72,1,1.25,"2026-03-05","2026-03-05 14:04:03.123456"]` | `[-72,1,1.25,"2026-03-05","2026-03-05 14:04:03.123456"]` | PASS |
| V1-3F3E500A | integration | 8.3.0 | pgsql | 15.5 | Metadata logging excludes SQL, values, scalar data and exception text; logger failure is isolated | `[true,true,true,1]` | `[true,true,true,1]` | PASS |
| V1-F2D2A36F | integration | 8.3.0 | pgsql | 15.5 | Commit, callback return, Throwable rollback and invalid query rollback | `["done",true,true,[1],false]` | `["done",true,true,[1],false]` | PASS |
| V1-1A0E560E | integration | 8.3.0 | pgsql | 15.5 | Nested transaction/savepoint and caller ownership | `[[1,2,4],true,0]` | `[[1,2,4],true,0]` | PASS |
| V1-A45B272C | integration | 8.3.0 | pgsql | 15.5 | Batch validates structure, adapts to parameter caps, rolls back prior chunks | `[0,5,3,5,6]` | `[0,5,3,5,6]` | PASS |
| V1-14F3F9BD | integration | 8.3.0 | pgsql | 15.5 | Bulk array/generator/iterator; automatic mapping, reverse key order, PREPARED | `["BATCH",2,2,"PREPARED",3,6,[1,2,3,4,5,6]]` | `["BATCH",2,2,"PREPARED",3,6,[1,2,3,4,5,6]]` | PASS |
| V1-413C20B9 | integration | 8.3.0 | pgsql | 15.5 | Bulk mapping validation, inconsistent records, invalid type and maxRecords | `[2,4,0]` | `[2,4,0]` | PASS |
| V1-219CF10F | integration | 8.3.0 | pgsql | 15.5 | Bulk CSV generator, renamed mapping, transform, bounded batches and progress | `[5,3,[2,4,5],[0,0,0],5,"N2"]` | `[5,3,[2,4,5],[0,0,0],5,"N2"]` | PASS |
| V1-4F9A6338 | integration | 8.3.0 | pgsql | 15.5 | Bulk progress callback failure and cancellation boundaries ALL/BATCH/NONE | `["rolledBack","cancelled",0,"cancelled",2,"cancelled",null,4]` | `["rolledBack","cancelled",0,"cancelled",2,"cancelled",null,4]` | PASS |
| V1-16557633 | integration | 8.3.0 | pgsql | 15.5 | Bulk constraint failure, atomic rollback, partial completion and continue on error | `["failed",0,"partiallyCompleted",1,null,"partiallyCompleted",2,1,[1,3,4]]` | `["failed",0,"partiallyCompleted",1,null,"partiallyCompleted",2,1,[1,3,4]]` | PASS |
| V1-C7E586F2 | integration | 8.3.0 | pgsql | 15.5 | Bulk caller transaction, savepoint rollback, NONE pending and independent BATCH rejection | `["pendingCallerCommit",null,"rolledBackToSavepoint","pendingCallerCommit",2,0]` | `["pendingCallerCommit",null,"rolledBackToSavepoint","pendingCallerCommit",2,0]` | PASS |
| V1-F8B11B44 | integration | 8.3.0 | pgsql | 15.5 | Large single-pass transfer and verified count/sum | `[20000,20000,200010000,true]` | `[20000,20000,200010000,true]` | PASS |
| V1-F3FECCE7 | integration | 8.3.0 | pgsql | 15.5 | Bulk cross-connection PDOStatement, caller source cursor, duplicate labels and same connection guard | `[2,[1,2],"two",2,3]` | `[2,[1,2],"two",2,3]` | PASS |
| V1-BF57B8C9 | integration | 8.3.0 | pgsql | 15.5 | Identity/default ID and driver-native last insert ID as string | `[true,2,2]` | `[true,2,2]` | PASS |
| V1-1E421996 | integration | 8.3.0 | pgsql | 15.5 | Commit failure from deferred constraint, confirmed rollback and usable connection | `["commit",false,0]` | `["commit",false,0]` | PASS |
| V1-F68775E3 | integration | 8.3.0 | pgsql | 15.5 | Native DECIMAL precision and qualified identifiers | `["9007199254740993123456789.000100",true]` | `["9007199254740993123456789.000100",true]` | PASS |
| V1-5A447143 | integration | 8.3.0 | pgsql | 15.5 | RIGHT and FULL OUTER JOIN support or explicit rejection | `[4,4]` | `[4,4]` | PASS |
| V1-A115598B | integration | 8.3.0 | pgsql | 15.5 | Native bulk strategy and fallback | `["NATIVE",null,null,true,true,true,4]` | `["NATIVE",null,null,true,true,true,4]` | PASS |
| V2-C001-1 | integration | 8.3.0 | pgsql | 15.5 | V2-C001-1 Commit and restart preserve replacement transaction ownership | `[true,"rollbackUnknown",["transaction ownership"],[1]]` | `[true,"rollbackUnknown",["transaction ownership"],[1]]` | PASS |
| V2-C001-2 | integration | 8.3.0 | pgsql | 15.5 | V2-C001-2 Rollback and restart with an original Throwable | `[true,true,0]` | `[true,true,0]` | PASS |
| V2-C001-3 | integration | 8.3.0 | pgsql | 15.5 | V2-C001-3 Nested scope replacement and unexpected rollback | `[true,true,[1]]` | `[true,true,[1]]` | PASS |
| V2-C003-1 | integration | 8.3.0 | pgsql | 15.5 | V2-C003-1 EXISTS uses constant with allowlists and preserves DISTINCT offset and grouped HAVING | `[true,false,true,true]` | `[true,false,true,true]` | PASS |
| V2-C004-1 | integration | 8.3.0 | pgsql | 15.5 | V2-C004-1 Custom SQL literals and comments retain tokens and PDO rejects excess parameters | `[":literal ?",14,true,true]` | `[":literal ?",14,true,true]` | PASS |
| V2-SEC-1 | integration | 8.3.0 | pgsql | 15.5 | V2-SEC-1 Malformed identifiers, qualification and wildcard restrictions, large payload and invalid types | `[8,6,true,1]` | `[8,6,true,1]` | PASS |
| V2-BULK-1 | integration | 8.3.0 | pgsql | 15.5 | V2-BULK-1 Pre-read and final cancellation and source-generator exception | `[0,"cancelled",0,"cancelled",2,2,"rolledBack",1,0]` | `[0,"cancelled",0,"cancelled",2,2,"rolledBack",1,0]` | PASS |
| V2-BULK-2 | integration | 8.3.0 | pgsql | 15.5 | V2-BULK-2 Case-sensitive mapping, transform failure and caller-owned LOB lifetime | `[true,"rolledBack",1,true,1]` | `[true,"rolledBack",1,true,1]` | PASS |
| V2-C004-3 | integration | 8.3.0 | pgsql | 15.5 | V2-C004-3 PostgreSQL dollar quotes, casts, JSON operator escaping and missing parameters | `["quoted text",true,1,true]` | `["quoted text",true,1,true]` | PASS |
| V2-PG-1 | integration | 8.3.0 | pgsql | 15.5 | V2-PG-1 RETURNING, explicit identity and native COPY escape and chunk paths | `[1,"NATIVE",null,2,true]` | `[1,"NATIVE",null,2,true]` | PASS |
| V1-2EB8AEA5 | integration | 8.3.0 | sqlsrv | - | Suite integrasi lengkap | `"Semua skenario PASS"` | `"driver or isolated test DSN unavailable"` | NOT TESTED |
| V1-EB47D48A | integration | 8.3.0 | mysql | 8.2.0 | SQLite → mysql mapping, exact text, binary, NULL and total | `[2,true,"00ff",true,112]` | `[2,true,"00ff",true,112]` | PASS |
| V1-508D618E | integration | 8.3.0 | pgsql | 15.5 | SQLite → pgsql mapping, exact text, binary, NULL and total | `[2,true,"00ff",true,112]` | `[2,true,"00ff",true,112]` | PASS |
| V1-5DD329AC | integration | 8.3.0 | mariadb | - | SQLite → mariadb mapping, exact text, binary, NULL and total | `[2,true,"00ff",true,112]` | `"driver or isolated test DSN unavailable"` | NOT TESTED |
| V1-D3E0FB18 | integration | 8.3.0 | sqlsrv | - | SQLite → sqlsrv mapping, exact text, binary, NULL and total | `[2,true,"00ff",true,112]` | `"driver or isolated test DSN unavailable"` | NOT TESTED |
| V2-FAULT-1 | fault injection | 8.3.0 | sqlite | fault fixture | V2-FAULT-1 Begin false and commit false without losing original scope | `["begin transaction","commit",true,0]` | `["begin transaction","commit",true,0]` | PASS |
| V2-FAULT-2 | fault injection | 8.3.0 | sqlite | fault fixture | V2-FAULT-2 Commit acknowledgement lost and rollback failure retain bulk outcomes | `["commitUnknown",null,"commit","rollbackUnknown",null,"rollback"]` | `["commitUnknown",null,"commit","rollbackUnknown",null,"rollback"]` | PASS |
| V2-FAULT-3 | fault injection | 8.3.0 | sqlite | fault fixture | V2-FAULT-3 Prepare, bind, execute, fetch and close false; preserves paired errors | `["prepare","bind","execute","fetch","close cursor","fetch","close cursor"]` | `["prepare","bind","execute","fetch","close cursor","fetch","close cursor"]` | PASS |

PASS 128 · FAIL 0 · NOT TESTED 4

## Verifikasi tambahan

- PHP lint lulus untuk enam file PHP. `Example.php`, `BulkCopyExample.php`, dan `ProofOfConcept.php` berjalan di PHP 8.3.0. Contoh bulk menguji SQLite ke PostgreSQL dan cancellation sebelum pembacaan baris pertama.
- PoC SQLite memverifikasi saldo 37.450 dan 22.550 minor units serta total debit −12.650 dan kredit 12.650 dengan empat entry pada masing-masing arsip. Referensi transaksi ganda, saldo tidak cukup, nested rollback, query dengan input sintetis, desimal eksak, dan kontensi dua koneksi terverifikasi.
- Baris `fault injection` memakai subclass PDO/PDOStatement dan tidak menambah klaim kompatibilitas engine lain. MariaDB, SQL Server, dan PHP 8.2, 8.4, serta 8.5 belum diuji langsung. [Laporan regresi](REGRESSION_REPORT.md).
