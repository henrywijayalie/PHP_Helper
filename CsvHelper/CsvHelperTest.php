<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/CsvHelper.php';
$n=0;
function check(bool $ok,string $label):void{global $n;if(!$ok)throw new RuntimeException('FAIL '.$label);++$n;echo "PASS $label\n";}
function rejects(callable $f):bool{try{$f();return false;}catch(Throwable){return true;}}
$dir=sys_get_temp_dir().'/csv-helper-'.bin2hex(random_bytes(8));mkdir($dir,0700);
try{
    $cols=['code'=>'Kode','name'=>'Nama','amount'=>'Saldo'];
    $rows=[['code'=>'001','name'=>"A; \"B\"\nC",'amount'=>'123.45'],['code'=>'002','name'=>'Éka','amount'=>null]];
    foreach([',',';','|',"\t"] as $i=>$d){
        $path=$dir.'/'.$i.'.csv';
        check(CsvHelper::save($path,$rows,$cols,$d,bom:true,spreadsheetSafe:false)===2,'save delimiter '.$i);
        check(str_starts_with(file_get_contents($path),"\xEF\xBB\xBF"),'BOM '.$i);
        check(CsvHelper::read($path,$d)===[['Kode'=>'001','Nama'=>"A; \"B\"\nC",'Saldo'=>'123.45'],['Kode'=>'002','Nama'=>'Éka','Saldo'=>'']],'round trip '.$i);
        check(CsvHelper::validate($path,$d,expectedColumns:array_values($cols))['valid'],'validate header '.$i);
    }
    check(CsvHelper::generate([['x'=>'=SUM(1,2)']],['x'=>'X'])==="X\r\n\"'=SUM(1,2)\"\r\n",'formula mitigation');
    check(CsvHelper::generate([['x'=>'001']],['x'=>'X'],header:false)==="001\r\n",'leading zero bytes');
    check(CsvHelper::generate([['x'=>-1]],['x'=>'X'])==="X\r\n-1\r\n",'numeric negative unchanged');
    check(rejects(fn()=>CsvHelper::generate([['y'=>1]],['x'=>'X'])),'missing mapped field');
    check(rejects(fn()=>CsvHelper::generate([],['x'=>'X','y'=>'X'])),'duplicate header');
    check(rejects(fn()=>CsvHelper::generate([['x'=>[]]],['x'=>'X'])),'nested cell rejected');
    check(rejects(fn()=>CsvHelper::generate([['x'=>INF]],['x'=>'X'])),'nonfinite rejected');
    check(rejects(fn()=>CsvHelper::generate([['x'=>"\xff"]],['x'=>'X'])),'invalid UTF8');
    check(rejects(fn()=>CsvHelper::generate([],['x'=>'X'],':')),'bad delimiter');
    check(rejects(fn()=>CsvHelper::save($dir.'/0.csv',[],$cols)),'no overwrite');
    check(rejects(fn()=>CsvHelper::save($dir.'/bad.csv',[['y'=>1]],['x'=>'X']))&&!file_exists($dir.'/bad.csv'),'failed save cleanup');
    file_put_contents($dir.'/bad.csv',"A,B\r\n1\r\n");
    check(!CsvHelper::validate($dir.'/bad.csv')['valid'],'width mismatch');
    file_put_contents($dir.'/dup.csv',"A,A\r\n1,2\r\n");
    check(!CsvHelper::validate($dir.'/dup.csv')['valid'],'duplicate imported header');
    file_put_contents($dir.'/blank.csv',"\xEF\xBB\xBF\"A\",\"B\"\r\n\r\n001,2\r\n");
    check(CsvHelper::read($dir.'/blank.csv')===[['A'=>'001','B'=>'2']],'quoted header BOM blank line');
    check(!CsvHelper::validate($dir.'/blank.csv',expectedColumns:['B','A'])['valid'],'header order');
    check(!CsvHelper::validate($dir.'/missing.csv')['valid'],'missing file');
    check(rejects(fn()=>CsvHelper::read('https://example.com/test.csv')),'remote path rejected');
    $f=fopen('php://temp/maxmemory:1048576','w+b');
    $iter=(function(){for($i=0;$i<100000;$i++)yield ['i'=>$i,'s'=>str_repeat('x',64)];})();
    memory_reset_peak_usage();$base=memory_get_usage();
    check(CsvHelper::export($f,$iter,['i'=>'ID','s'=>'Text'])===100000,'100k streaming rows');
    check(memory_get_peak_usage()-$base<8*1024*1024,'bounded streaming memory fixture');
    fclose($f);
    echo "PASS $n | FAIL 0\n";
}finally{foreach(glob($dir.'/*')?:[] as $p)unlink($p);rmdir($dir);}
