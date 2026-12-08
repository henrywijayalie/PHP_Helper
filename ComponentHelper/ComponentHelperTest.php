<?php
declare(strict_types=1);
require_once __DIR__.'/ComponentHelper.php';
$pass=0;$fail=0;
function check(bool $ok,string $label):void {global $pass,$fail; if($ok){++$pass;echo "PASS $label\n";}else{++$fail;echo "FAIL $label\n";}}
function rejects(callable $fn):bool {try{$fn();}catch(InvalidArgumentException){return true;}return false;}
$items=[['value'=>'0','label'=>'<script>'],['value'=>'a"b','label'=>'Quote']];
$html=ComponentHelper::dropdown('x','<img>',$items,'0',required:true);
check(str_contains($html,'value="0" selected'),'string zero selected');
check(!str_contains($html,'<script>')&&!str_contains($html,'<img>')&&str_contains($html,'&quot;'),'HTML escaping');
check(str_contains($html,'for="x--input"')&&str_contains($html,'id="x--input"'),'label association');
check(str_contains($html,' required'),'required dropdown');
check(str_contains(ComponentHelper::dropdown('x','x',$items),'value="" selected'),'placeholder null');
check(rejects(fn()=>ComponentHelper::dropdown('bad id','x',$items)),'invalid ID');
check(rejects(fn()=>ComponentHelper::dropdown('x','x',$items,'missing')),'unknown selected value');
check(rejects(fn()=>ComponentHelper::dropdown('x','x',[$items[0],$items[0]])),'duplicate option');
check(rejects(fn()=>ComponentHelper::dropdown('x','x',[['value'=>0,'label'=>'X']])),'nonstring option');
check(str_contains(ComponentHelper::datePicker('d','Date','2024-02-29'),'value="2024-02-29"'),'leap date');
check(rejects(fn()=>ComponentHelper::datePicker('d','Date','2025-02-29')),'reject invalid date');
check(str_contains(ComponentHelper::dateTimePicker('t','Time','2026-12-08T15:30'),'type="datetime-local"'),'datetime local');
check(rejects(fn()=>ComponentHelper::dateTimePicker('t','Time','2026-12-08T25:30')),'reject invalid time');
check(rejects(fn()=>ComponentHelper::dateTimePicker('t','Time','2026-12-08T15:30Z')),'reject timezone suffix');
check(str_contains(ComponentHelper::radio('r','Radio',$items,'0'),'value="0" checked'),'radio selected');
check(str_contains(ComponentHelper::radio('r','Radio',$items),'fieldset'),'accessible group');
check(rejects(fn()=>ComponentHelper::radio('r','Radio',[])),'empty radio group');
check(str_contains(ComponentHelper::checkbox('c','Check',true),'checked'),'checkbox true');
check(!str_contains(ComponentHelper::checkbox('c','Check',false),' checked'),'checkbox false');
check(str_contains(ComponentHelper::checkbox('c','Check',disabled:true),' disabled'),'disabled checkbox');
check(substr_count(ComponentHelper::checkboxGroup('g','Group',$items,['0','a"b']),' checked')===2,'multi choice');
check(str_contains(ComponentHelper::checkboxGroup('g','Group',$items),'name="g[]"'),'native multi name');
check(rejects(fn()=>ComponentHelper::checkboxGroup('g','Group',$items,['0','0'])),'duplicate selected choice');
echo "PASS $pass | FAIL $fail\n";exit($fail?1:0);
