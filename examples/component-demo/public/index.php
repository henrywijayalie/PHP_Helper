<?php
declare(strict_types=1);
require_once dirname(__DIR__,3).'/ComponentHelper/ComponentHelper.php';
$branches=[['value'=>'001','label'=>'Jakarta'],['value'=>'002','label'=>'Tangerang']];
$statuses=[['value'=>'A','label'=>'Aktif'],['value'=>'I','label'=>'Nonaktif']];
$permissions=[['value'=>'READ','label'=>'Read'],['value'=>'WRITE','label'=>'Write'],['value'=>'DELETE','label'=>'Delete']];
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>ComponentHelper Demo</title>
<link rel="stylesheet" href="assets/component-helper.css"><link rel="stylesheet" href="assets/demo.css"></head><body><main><p class="eyebrow">PHP HELPER / COMPONENTS</p><h1>Form Master User</h1><p>Demo standarisasi komponen dan pembacaan nilai menggunakan jQuery.</p>
<form id="userForm" novalidate><div class="fields">
<?= ComponentHelper::dropdown('branch','Cabang',$branches,'001',required:true) ?>
<?= ComponentHelper::datePicker('birthDate','Tanggal lahir','1995-05-21') ?>
<?= ComponentHelper::dateTimePicker('meeting','Jadwal meeting','2026-12-08T15:30') ?>
<?= ComponentHelper::radio('status','Status',$statuses,'A',required:true) ?>
<?= ComponentHelper::checkbox('isAdmin','Administrator') ?>
<?= ComponentHelper::checkboxGroup('permissions','Hak akses',$permissions,['READ'],required:true) ?>
</div><div class="actions"><button type="submit">Get Data</button><button type="button" id="fill">Set Data</button><button type="button" id="replace">Ganti opsi cabang</button><button type="reset">Reset</button></div></form>
<h2>JSON output</h2><pre id="output" aria-live="polite"></pre></main>
<script src="https://code.jquery.com/jquery-4.1.0.min.js" integrity="sha256-hjRvPkFLO1JGZFMXGrzdpG6TlsHDyjp4PQeqLWRcMzk=" crossorigin="anonymous"></script><script src="assets/component-helper.js"></script><script src="assets/demo.js"></script></body></html>
