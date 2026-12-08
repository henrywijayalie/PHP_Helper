<?php
declare(strict_types=1);
require_once dirname(__DIR__,3).'/PdfHelper/PdfHelper.php';
if(isset($_GET['output'])&&is_string($_GET['output'])&&in_array($_GET['output'],['preview','download'],true)){
    $pdf=PdfHelper::create();
    $pdf->addHeader('PT CONTOH')->addFooter('Internal report')->addWatermark('CONFIDENTIAL');
    $pdf->addText('Laporan Data Nasabah',size:18,bold:true);
    $pdf->addText('Data dummy untuk demonstrasi PdfHelper.');
    $rows=(function(){for($i=1;$i<=80;$i++)yield [$i,'Nasabah '.$i,number_format($i*100000,2,',','.')];})();
    $pdf->addTable(['No','Nama Nasabah','Saldo (Rp)'],$rows,[15,100,65],['R','L','R']);
    if($_GET['output']==='preview')$pdf->preview('laporan.pdf');
    $pdf->download('laporan.pdf');
}
?>
<!doctype html><html lang="id"><meta charset="utf-8"><title>PDF Demo</title><h1>Export PDF</h1><p>Laporan dummy 80 baris, header berulang dan footer per halaman.</p><a href="?output=preview">Preview PDF</a> · <a href="?output=download">Download PDF</a></html>
