<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/EncryptionHelper.php';
$n=0;
function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException('FAIL '.$label);++$n;echo "PASS $label\n";}
function rejects(callable $f,string $type):bool{try{$f();return false;}catch(Throwable $e){return $e instanceof $type;}}
function decodeEnvelope(string $s):string{return base64_decode(strtr(substr($s,5),'-_','+/'),true);}
function envelope(string $s):string{return 'PHE1.'.rtrim(strtr(base64_encode($s),'+/','-_'),'=');}
$key=EncryptionHelper::generateKey();
$key2=EncryptionHelper::generateKey();
check(preg_match('/\A[0-9a-f]{64}\z/',$key)===1 && $key!==$key2,'key format and randomness');
foreach(['','nasabah 001',"é\x00\xff\r\n",'3273011234567890',str_repeat('x',1024*1024)] as $i=>$s){
    $c=EncryptionHelper::encrypt($s,$key,aad:'fixture');
    check(str_starts_with($c,'PHE1.')&&EncryptionHelper::decrypt($c,$key,'fixture')===$s,'binary-safe round trip '.$i);
}
$c=EncryptionHelper::encrypt('test',$key,'license-v4:customer-1');
$d=EncryptionHelper::encrypt('test',$key,'license-v4:customer-1');
check($c!==$d && substr(decodeEnvelope($c),0,12)!==substr(decodeEnvelope($d),0,12),'fresh nonce');
check(EncryptionHelper::decrypt($c,strtoupper($key),'license-v4:customer-1')==='test','hex case interoperability');
check(rejects(fn()=>EncryptionHelper::decrypt($c,$key2,'license-v4:customer-1'),UnexpectedValueException::class),'wrong key rejected');
check(rejects(fn()=>EncryptionHelper::decrypt($c,$key,'other-context'),UnexpectedValueException::class),'wrong AAD rejected');
$raw=decodeEnvelope($c);
foreach([0,11,12,27,28,31] as $i){
    $tampered=$raw;$tampered[$i]=chr(ord($tampered[$i])^1);
    check(rejects(fn()=>EncryptionHelper::decrypt(envelope($tampered),$key,'license-v4:customer-1'),UnexpectedValueException::class),'tamper byte '.$i);
}
foreach(['','PHL3.'.$c,'PHE2.'.substr($c,5),$c.'=', $c."\n",substr($c,0,-1),envelope(substr($raw,0,27)),envelope($raw."\0"),'PHE1.a','PHE1.+/'] as $i=>$bad){
    check(rejects(fn()=>EncryptionHelper::decrypt($bad,$key,'license-v4:customer-1'),UnexpectedValueException::class),'malformed envelope '.$i);
}
foreach(['',str_repeat('a',63),str_repeat('b',65),str_repeat('z',64)] as $i=>$bad){
    check(rejects(fn()=>EncryptionHelper::encrypt('x',$bad),InvalidArgumentException::class),'invalid key '.$i);
}
check(rejects(fn()=>EncryptionHelper::encrypt('x',$key,str_repeat('a',65537)),InvalidArgumentException::class),'AAD bound');
check(rejects(fn()=>EncryptionHelper::encrypt(str_repeat('a',16*1024*1024+1),$key),InvalidArgumentException::class),'plaintext bound');
check(rejects(fn()=>EncryptionHelper::decrypt(str_repeat('a',24*1024*1024),$key),UnexpectedValueException::class),'ciphertext bound');
// Verify wire format against independent direct OpenSSL call.
check(openssl_decrypt(substr($raw,28),'aes-256-gcm',hex2bin($key),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),'PHE1.license-v4:customer-1')==='test','native decrypt interoperability');
$nonce=random_bytes(12);$tag='';
$native=openssl_encrypt('native input','aes-256-gcm',hex2bin($key),OPENSSL_RAW_DATA,$nonce,$tag,'PHE1.context',16);
check(EncryptionHelper::decrypt(envelope($nonce.$tag.$native),$key,'context')==='native input','native encrypt interoperability');
check(EncryptionHelper::hash('abc')==='ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad','SHA256 known answer');
check(EncryptionHelper::hash('abc','sha512')===hash('sha512','abc'),'SHA512');
check(rejects(fn()=>EncryptionHelper::hash('abc','md5'),InvalidArgumentException::class),'weak hash rejected');
$mac=EncryptionHelper::hmac('data',$key2);
check($mac===hash_hmac('sha256','data',hex2bin($key2))&&EncryptionHelper::verifyHmac('data',$key2,$mac),'HMAC');
check(!EncryptionHelper::verifyHmac('changed',$key2,$mac)&&!EncryptionHelper::verifyHmac('data',$key,$mac),'HMAC mismatch');
check(EncryptionHelper::verifyHmac('data',$key2,EncryptionHelper::hmac('data',$key2,'sha512'),'sha512'),'HMAC SHA512');
$pw='fixture password 123!';
$hash=EncryptionHelper::hashPassword($pw);
check(str_starts_with($hash,'$argon2id$')&&EncryptionHelper::verifyPassword($pw,$hash),'Argon2id');
check(!EncryptionHelper::verifyPassword('wrong',$hash)&&!EncryptionHelper::verifyPassword($pw,'invalid'),'password mismatch');
check(!EncryptionHelper::needsRehash($hash),'current password policy');
$legacy=password_hash($pw,PASSWORD_BCRYPT);
check(EncryptionHelper::verifyPassword($pw,$legacy)&&EncryptionHelper::needsRehash($legacy),'legacy bcrypt migration');
$legacyLong=password_hash(str_repeat('a',72),PASSWORD_BCRYPT);
check(!EncryptionHelper::verifyPassword(str_repeat('a',73),$legacyLong),'bcrypt truncation rejected');
check(rejects(fn()=>EncryptionHelper::hashPassword(''),InvalidArgumentException::class),'empty password');
check(rejects(fn()=>EncryptionHelper::hashPassword("x\0y"),InvalidArgumentException::class),'NUL password');
check(!EncryptionHelper::verifyPassword(str_repeat('a',1025),$hash),'password size limit');
check(preg_match('/\A[0-9a-f]{64}\z/',EncryptionHelper::generateToken())===1,'token format');
check(EncryptionHelper::generateToken()!==EncryptionHelper::generateToken(),'token randomness');
check(strlen(EncryptionHelper::generateToken(16))===32&&strlen(EncryptionHelper::generateToken(64))===128,'token bounds');
check(rejects(fn()=>EncryptionHelper::generateToken(15),InvalidArgumentException::class),'short token rejected');
foreach([6,10] as $digits)check(preg_match('/\A[0-9]{'.$digits.'}\z/',EncryptionHelper::generateOTP($digits))===1,'OTP format '.$digits);
check(rejects(fn()=>EncryptionHelper::generateOTP(5),InvalidArgumentException::class),'short OTP rejected');
echo "PASS $n | FAIL 0\n";
