<?php
declare(strict_types=1);
require_once dirname(__DIR__,3).'/CsvHelper/CsvHelper.php';
if(isset($_GET['download'])){
    CsvHelper::download('nasabah.csv',[
        ['code'=>'001','name'=>'Nasabah A','balance'=>'10000000.00'],
        ['code'=>'002','name'=>'Nasabah B','balance'=>'25000000.00'],
    ],['code'=>'Kode','name'=>'Nama','balance'=>'Saldo'],delimiter:';');
}
?>
<!doctype html><html lang="id"><meta charset="utf-8"><title>CSV Demo</title><h1>Export CSV</h1><p>Contoh data dummy; file UTF-8 BOM, delimiter titik koma.</p><a href="?download=1">Download nasabah.csv</a></html>
