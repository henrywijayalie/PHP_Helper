<?php
declare(strict_types=1);
ini_set('display_errors','0'); ini_set('zend.exception_ignore_args','1');
header('Cache-Control: no-store'); header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
try {
    require_once dirname(__DIR__).'/db.php';
    require_once dirname(__DIR__).'/LicenseIssuer.php';
    require_once dirname(__DIR__).'/LicenseRegistry.php';
    $cfg=registryConfig();
    $local=$cfg->getBool('VENDOR_LOCAL_HTTP',false);
    if ($local && !in_array($_SERVER['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true)) { http_response_code(403); exit; }
    if (!$local && !in_array(strtolower((string)($_SERVER['HTTPS']??'')),['on','1'],true)) { http_response_code(403); exit('HTTPS required.'); }
    $secret=$cfg->required('VENDOR_ACCESS_TOKEN');
    if (strlen($secret)<32) throw new RuntimeException('Vendor access token must contain at least 32 characters.');
    $error='';
    if (($_SERVER['REQUEST_METHOD']??'')==='POST') {
        // Secret submitted for every generation, no persistent browser auth; do not enable CORS.
        $submitted=$_POST['access_token']??null;
        if (!is_string($submitted) || !hash_equals($secret,$submitted)) { http_response_code(403); exit('Access denied.'); }
        $id=$_POST['user_id']??null; $start=$_POST['starts_on']??null; $end=$_POST['expires_on']??null;
        if (!is_string($id)||!is_string($start)||!is_string($end)) throw new InvalidArgumentException('Invalid fields.');
        try {
            $token=LicenseIssuer::issue($id,$start,$end,$cfg->required('LICENSE_ENCRYPTION_KEY'));
            LicenseRegistry::register(registryDb(),$token,$id,$start,$end);
            header('Content-Type: application/octet-stream'); header('Content-Disposition: attachment; filename="license.lic"');
            echo $token."\n"; exit;
        } catch (InvalidArgumentException) { $error='Invalid customer ID, date range or encryption configuration.'; }
    } elseif (($_SERVER['REQUEST_METHOD']??'')!=='GET') { http_response_code(405); exit; }
} catch (Throwable $e) { error_log('License generator failure: '.$e::class); http_response_code(503); exit('Generator unavailable.'); }
?>
<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>License Generator</title>
<style>body{font:16px system-ui;background:#f4f6fa;color:#19263a;margin:3rem auto;padding:0 1rem;max-width:560px}form{background:white;border:1px solid #dbe2eb;padding:24px;border-radius:10px}label{display:block;margin:14px 0}input{display:block;width:100%;box-sizing:border-box;padding:9px;margin-top:5px;font:inherit}button{background:#2257a5;color:white;border:0;padding:12px 20px;border-radius:6px;font:inherit}</style>
<h1>License Generator</h1><p>Vendor only — register and download license.lic.</p>
<?php if ($error!==''): ?><p><?= htmlspecialchars($error,ENT_QUOTES,'UTF-8') ?></p><?php endif; ?>
<form method="post" autocomplete="off">
<label>Vendor access token<input type="password" name="access_token" required></label>
<label>User ID / Company ID<input name="user_id" maxlength="128" required></label>
<label>Masa berlaku start<input type="date" name="starts_on" required></label>
<label>Masa berlaku end<input type="date" name="expires_on" required></label>
<button>Generate license.lic</button>
</form></html>
