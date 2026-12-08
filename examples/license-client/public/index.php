<?php
declare(strict_types=1);
require_once dirname(__DIR__,3).'/helper.php';
ini_set('display_errors','0');
ini_set('zend.exception_ignore_args','1');
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=utf-8');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
try {
    $cfg=EnvHelper::load(dirname(__DIR__).'/.env');
    $secure=$cfg->getBool('SESSION_SECURE',true);
    if (!$secure && !in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)) { http_response_code(403); exit; }
    if (!SessionHelper::start(secure:$secure,name:'LICENSECLIENTDEMO')) { header('Location: index.php',true,303); exit; }
    if (!SessionHelper::has('csrf')) SessionHelper::set('csrf',bin2hex(random_bytes(32)));
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        $csrf=$_POST['csrf']??null;
        if (!is_string($csrf) || !hash_equals(SessionHelper::get('csrf'),$csrf)) { http_response_code(403); exit('Invalid CSRF'); }
        if (($_POST['action']??'')==='logout') { SessionHelper::destroy(); header('Location: index.php',true,303); exit; }
        if (($_POST['action']??'')==='login' && !SessionHelper::isAuthenticated()) {
            // DEMO ONLY: simulates completed credential verification. Never use as actual login.
            SessionHelper::regenerate();
            SessionHelper::set('user_id',1);
            $file=$cfg->get('LICENSE_PATH','license.lic');
            if (!preg_match('/\A[A-Za-z0-9_-][A-Za-z0-9_.-]{0,127}\.lic\z/',$file)) throw new RuntimeException('Invalid file name.');
            SessionHelper::set('app_license',LicenseHelper::validateAtLogin(dirname(__DIR__).'/'.$file,$cfg->required('LICENSE_SERVER_URL')));
        }
        SessionHelper::close(); header('Location: index.php',true,303); exit;
    }
    $signedIn=SessionHelper::isAuthenticated();
    $result=$signedIn?LicenseHelper::sessionStatus(SessionHelper::get('app_license')):null;
    $csrf=htmlspecialchars(SessionHelper::get('csrf'),ENT_QUOTES,'UTF-8');
    if ($signedIn && !$result['valid']) http_response_code(403);
    SessionHelper::close();
} catch (Throwable $e) { http_response_code(503); exit('Check demo configuration.'); }
?>
<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>License Client Demo</title>
<style>body{max-width:600px;margin:3rem auto;padding:1rem;font:16px system-ui}button{padding:10px 18px}section{padding:20px;border:1px solid #ddd;border-radius:8px}</style>
<h1>License Client Demo</h1><p>Simulasi login, bukan autentikasi sungguhan. Tidak memiliki data bisnis.</p>
<?php if (!$signedIn): ?>
<form method="post"><input type="hidden" name="csrf" value="<?= $csrf ?>"><button name="action" value="login">Simulate successful login</button></form>
<?php else: ?>
<?php if ($result['valid']): ?>
<nav><a href="index.php?menu=dashboard">Dashboard</a> · <a href="index.php?menu=sample">Sample menu</a></nav>
<section><h2>Application Active</h2><p>License valid. Refresh tidak menghubungi server lisensi.</p></section>
<?php else: ?>
<section><h2>Application Locked</h2><p>Status: <?= htmlspecialchars($result['status'],ENT_QUOTES,'UTF-8') ?></p><p>Hubungi vendor, lalu logout dan login ulang.</p></section>
<?php endif; ?>
<form method="post"><input type="hidden" name="csrf" value="<?= $csrf ?>"><button name="action" value="logout">Logout</button></form>
<?php endif; ?></html>
