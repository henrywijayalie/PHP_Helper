<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/EnvHelper/EnvHelper.php';
function registryConfig(): EnvHelper { static $cfg=null; return $cfg??=EnvHelper::load(__DIR__.'/.env'); }
function registryDb(): PDO {
    $cfg=registryConfig();
    $host=$cfg->required('DB_HOST'); $port=$cfg->getInt('DB_PORT',3306); $db=$cfg->required('DB_NAME');
    if (!preg_match('/\A[A-Za-z0-9_.-]+\z/',$host) || !preg_match('/\A[A-Za-z0-9_]+\z/',$db) || $port<1 || $port>65535) throw new RuntimeException('Invalid DB configuration.');
    return new PDO("mysql:host=$host;port=$port;dbname=$db;charset=utf8mb4",$cfg->required('DB_USER'),$cfg->required('DB_PASSWORD'),[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
}
