<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/PdfHelper.php';
$n=0;
function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException('FAIL '.$label);++$n;echo "PASS $label\n";}
function rejects(callable $f):bool{try{$f();return false;}catch(Throwable){return true;}}
check(!class_exists('FPDF',false),'lazy vendor loading');
check(rejects(fn()=>PdfHelper::create('X')),'invalid orientation');
check(rejects(fn()=>PdfHelper::create(paper:[100,NAN])),'invalid paper');
$pdf=PdfHelper::create();
check(class_exists('FPDF',false)&&FPDF::VERSION==='1.9','bundled engine');
$pdf->addHeader('PT Contoh')->addFooter('Internal use')->addWatermark('CONFIDENTIAL');
$pdf->addText('Laporan Nasabah',size:18,bold:true);
$pdf->addText('Café & saldo (Rp) \ test');
check(rejects(fn()=>$pdf->addText('中文')),'unsupported text rejected');
check(rejects(fn()=>$pdf->addHeader('Late header')),'late header rejected');
check(rejects(fn()=>$pdf->addTable(['A','B'],[[1]],widths:[20,20])),'row width');
check(rejects(fn()=>$pdf->addTable(['A'],[[1]],widths:[1000])),'table width');
check(rejects(fn()=>$pdf->addImage('https://example.com/logo.png')),'remote image rejected');
$dir=sys_get_temp_dir().'/pdf-helper-'.bin2hex(random_bytes(8));mkdir($dir,0700);
try{
    // Generate valid, tiny RGB PNG without GD.
    $chunk=static fn($type,$value)=>pack('N',strlen($value)).$type.$value.pack('N',crc32($type.$value));
    $png="\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',1,1,8,2,0,0,0)).$chunk('IDAT',gzcompress("\0\x19\x64\xaa")).$chunk('IEND','');
    file_put_contents($dir.'/logo.png',$png);
    $pdf->addImage($dir.'/logo.png',width:8);
    $data=(function(){for($i=1;$i<=100;$i++)yield [$i,'Nasabah '.$i.' dengan nama cukup panjang untuk wrap',number_format($i*1000,2,'.',',')];})();
    $pdf->addTable(['No','Nama Nasabah','Saldo'],$data,[15,115,50],['R','L','R']);
    $binary=$pdf->generate();
    check(str_starts_with($binary,'%PDF-')&&str_ends_with(rtrim($binary),'%%EOF'),'PDF binary');
    check($pdf->generate()===$binary,'idempotent output');
    check(preg_match_all('~/Type /Page\b~',$binary)>1,'multiple pages');
    check(str_contains($binary,'/Subtype /Image'),'PNG embedded');
    check(rejects(fn()=>$pdf->addPage()),'sealed document');
    check($pdf->save($dir.'/report.pdf')===strlen($binary),'save bytes');
    check(file_get_contents($dir.'/report.pdf')===$binary,'saved identical');
    check(rejects(fn()=>$pdf->save($dir.'/report.pdf')),'no overwrite');
    $land=PdfHelper::create('L','A4');
    check(str_starts_with($land->addText('Landscape')->generate(),'%PDF-'),'landscape');
    $custom=PdfHelper::create(paper:[150,200]);
    check(str_starts_with($custom->generate(),'%PDF-'),'custom paper');
    if(isset($argv[1])){if(file_exists($argv[1]))throw new RuntimeException('Fixture path exists.');$pdf->save($argv[1]);}
    echo "PASS $n | FAIL 0\n";
}finally{foreach(glob($dir.'/*')?:[] as $p)unlink($p);rmdir($dir);}
