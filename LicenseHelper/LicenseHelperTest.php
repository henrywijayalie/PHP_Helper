<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
require_once __DIR__.'/LicenseHelper.php';
require_once dirname(__DIR__).'/examples/license-server/LicenseIssuer.php';
require_once dirname(__DIR__).'/examples/license-server/LicenseRegistry.php';
$pass=0; $fail=0;
function checkLicense(bool $ok,string $name): void {
    global $pass,$fail;
    if ($ok) { ++$pass; echo "PASS $name\n"; } else { ++$fail; echo "FAIL $name\n"; }
}
function rejects(callable $fn): bool { try { $fn(); } catch (InvalidArgumentException) { return true; } return false; }
$key=bin2hex(random_bytes(32));
$zone=new DateTimeZone('Asia/Jakarta');
$now=new DateTimeImmutable('2026-12-08 12:00:00',$zone);
$token=LicenseIssuer::issue('COMP001','2026-12-01','2026-12-31',$key);
$raw=base64_decode($token,true);
checkLicense(LicenseHelper::token($token."\r\n")===$token,'canonical license file');
checkLicense(!str_contains($token,'COMP001'),'opaque file');
$plain=openssl_decrypt(substr($raw,32),'aes-256-gcm',hex2bin($key),OPENSSL_RAW_DATA,substr($raw,4,12),substr($raw,16,16),'PHL3');
checkLicense($plain==='COMP001|2026-12-01|2026-12-31','exact encrypted payload');
checkLicense(LicenseIssuer::issue('COMP001','2026-12-01','2026-12-31',$key)!==$token,'random nonce');
checkLicense(rejects(fn()=>LicenseIssuer::issue('a|b','2026-12-01','2026-12-31',$key)),'delimiter rejected');
checkLicense(rejects(fn()=>LicenseIssuer::issue('a','2026-02-29','2026-12-31',$key)),'invalid date rejected');
checkLicense(rejects(fn()=>LicenseIssuer::issue('a','2026-12-31','2026-12-01',$key)),'reversed period rejected');
checkLicense(rejects(fn()=>LicenseIssuer::issue('a','2026-12-01','2026-12-31','invalid')),'invalid encryption key');
checkLicense(LicenseHelper::token('garbage')===null,'malformed token');
checkLicense(LicenseHelper::token(str_repeat('A',1025))===null,'oversized token');
$row=['starts_on'=>'2026-12-01','expires_on'=>'2026-12-31','revoked_at'=>null];
$r=LicenseRegistry::decision($row,$now);
checkLicense($r['valid'] && $r['expiresAt']===(new DateTimeImmutable('2027-01-01',$zone))->getTimestamp(),'registry valid and end exclusive timestamp');
checkLicense(LicenseRegistry::decision(null,$now)['status']==='UNREGISTERED','unregistered');
checkLicense(LicenseRegistry::decision(array_replace($row,['revoked_at'=>'2026-12-08']),$now)['status']==='REVOKED','revoked');
checkLicense(LicenseRegistry::decision($row,new DateTimeImmutable('2026-11-30 23:59:59',$zone))['status']==='NOT_YET_VALID','before start');
checkLicense(LicenseRegistry::decision($row,new DateTimeImmutable('2026-12-31 23:59:59',$zone))['valid'],'inclusive last day');
checkLicense(LicenseRegistry::decision($row,new DateTimeImmutable('2027-01-01 00:00:00',$zone))['status']==='EXPIRED','first expired second');
checkLicense(LicenseHelper::sessionStatus($r,$r['expiresAt']-1)['valid'],'cached valid before expiry');
checkLicense(LicenseHelper::sessionStatus($r,$r['expiresAt'])['status']==='EXPIRED','cached expires without network');
checkLicense(!LicenseHelper::sessionStatus(null)['valid'],'missing cached decision');
checkLicense(!LicenseHelper::sessionStatus(['valid'=>true,'status'=>'VALID'])['valid'],'incomplete cached decision');
checkLicense(!LicenseHelper::sessionStatus(array_replace($r,['expiresAt'=>$r['expiresAt']+1]),$now->getTimestamp())['valid'],'inconsistent expiry rejected');
checkLicense(LicenseHelper::acceptResponse('not json')['status']==='SERVER_UNAVAILABLE','malformed server response');
checkLicense(LicenseHelper::acceptResponse('{"valid":true,"status":"REVOKED"}')['status']==='SERVER_UNAVAILABLE','contradictory response');
checkLicense(LicenseHelper::acceptResponse('{"valid":false,"status":"REVOKED"}')['status']==='REVOKED','negative response');
$path=tempnam(sys_get_temp_dir(),'license-test-');
if ($path===false) throw new RuntimeException('Cannot create fixture.');
try {
    file_put_contents($path,$token);
    checkLicense(LicenseHelper::validateAtLogin($path,'http://localhost/validate.php')['status']==='CONFIG_ERROR','insecure HTTP rejected');
    file_put_contents($path,'bad');
    checkLicense(LicenseHelper::validateAtLogin($path,'https://example.invalid/validate.php')['status']==='INVALID','invalid file no HTTP');
    checkLicense(LicenseHelper::validateAtLogin($path.'.missing','https://example.invalid/validate.php')['status']==='MISSING','missing file no HTTP');
} finally { unlink($path); }
echo "PASS $pass | FAIL $fail\n";
exit($fail?1:0);
