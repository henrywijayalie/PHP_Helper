<?php
declare(strict_types=1);
ini_set('display_errors','0'); ini_set('zend.exception_ignore_args','1');
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
function rejectLicenseRequest(int $status): never { http_response_code($status); echo '{"error":"request_failed"}'; exit; }
if (($_SERVER['REQUEST_METHOD']??'')!=='POST') rejectLicenseRequest(405);
if (strtolower(trim(explode(';',$_SERVER['CONTENT_TYPE']??'')[0]))!=='application/json') rejectLicenseRequest(415);
try {
    require_once dirname(__DIR__).'/db.php';
    require_once dirname(__DIR__).'/LicenseRegistry.php';
    $body=file_get_contents('php://input',false,null,0,2049);
    if (!is_string($body) || strlen($body)>2048) rejectLicenseRequest(413);
    $data=json_decode($body,true,4,JSON_THROW_ON_ERROR);
    $token=is_array($data)?($data['token']??null):null;
    if (!is_array($data) || count($data)!==1 || !is_string($token) || strlen($token)>1024) rejectLicenseRequest(400);
    $raw=base64_decode($token,true);
    if ($raw===false || base64_encode($raw)!==$token || !str_starts_with($raw,'PHL3') || strlen($raw)<=32) {
        echo '{"valid":false,"status":"INVALID","expiresAt":null,"expiresOn":null}'; exit;
    }
    echo json_encode(LicenseRegistry::check(registryDb(),$token),JSON_THROW_ON_ERROR);
} catch (JsonException) { rejectLicenseRequest(400); }
catch (Throwable $e) { error_log('License server failure: '.$e::class); rejectLicenseRequest(503); }
