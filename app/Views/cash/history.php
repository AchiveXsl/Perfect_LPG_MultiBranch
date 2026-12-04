<?= $this->extend('layouts/app') ?><?= $this->section('content') ?>
<div class="d-flex justify-content-between align-items-center mb-3"><h4>Counter Cash History</h4><a class="btn btn-sm btn-outline-secondary" href="<?=site_url('cash')?>">Back to Counter Cash</a></div>
<div class="card mb-3"><div class="card-body"><form class="row g-2 align-items-end"><div class="col-md-4"><label class="form-label">From</label><input type="date" name="from" class="form-control" value="<?=esc($from)?>"></div><div class="col-md-4"><label class="form-label">To</label><input type="date" name="to" class="form-control" value="<?=esc($to)?>"></div><div class="col-md-3"><label class="form-label">Counter</label><select name="register_id" class="form-select"><option value="">All Counters</option><?php foreach($registers as $reg): ?><option value="<?=esc($reg["id"])?>" <?=((string)$registerId===(string)$reg["id"]?"selected":"")?>><?=esc($reg["code"]." — ".$reg["name"])?></option><?php endforeach; ?></select></div><div class="col-md-1"><button class="btn btn-primary w-100">Go</button></div></form></div></div>
<?php
// Dr/Cr ledger for the exports: oldest first, IN = Dr, OUT = Cr, running cash balance.
$ledger=[];$bal=(float)$openingBalance;$totDr=0.0;$totCr=0.0;
foreach(array_reverse($rows) as $r){
  $amt=(float)$r['amount'];$counts=(int)($r['in_balance']??1)===1;$isIn=($r['direction']??'')==='in';
  $dr=$counts&&$isIn?$amt:0.0;$cr=$counts&&!$isIn?$amt:0.0;$bal+=$dr-$cr;$totDr+=$dr;$totCr+=$cr;
  $ref=trim(($r['reference_type']??'').' '.(($r['reference_id']??'')!==''&&(string)($r['reference_id']??'')!=='0'?$r['reference_id']:''));
  $details='['.($r['register_code']??'').'] '.ucwords(str_replace('_',' ',$r['transaction_type']??'')).($ref!==''?' ('.$ref.')':'').(trim((string)($r['notes']??''))!==''?' - '.trim((string)$r['notes']):'');
  if(!$counts) $details.=' [carried from previous session, not added]';
  $ledger[]=['date'=>date('d-M-Y H:i',strtotime((string)$r['transaction_at'])),'details'=>$details,'dr'=>$dr,'cr'=>$cr,'balance'=>round($bal,2)];
}
$regLabel='All Counters';foreach($registers as $reg){if((string)$registerId===(string)$reg['id'])$regLabel=$reg['code'].' — '.$reg['name'];}
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
  <div class="small">Opening balance before <?=esc(date('d-M-Y',strtotime($from)))?>: <strong>Rs. <?=number_format(abs((float)$openingBalance),2)?> <?=(float)$openingBalance<0?'CR':'DR'?></strong> · Closing balance: <strong>Rs. <?=number_format(abs($bal),2)?> <?=$bal<0?'CR':'DR'?></strong></div>
  <div class="d-flex gap-2"><button type="button" class="btn btn-sm btn-outline-success" id="cashExportExcel"><i class="bi bi-file-earmark-excel me-1"></i>Export Excel</button><button type="button" class="btn btn-sm btn-outline-danger" id="cashExportPdf" title="Opens the print dialog. Choose Save as PDF as the destination."><i class="bi bi-file-earmark-pdf me-1"></i>Export PDF</button></div>
</div>
<div class="card"><div class="card-body"><div class="table-responsive"><table class="table table-sm table-striped datatable"><thead><tr><th>Date/Time</th><th>Counter</th><th>Type</th><th>Direction</th><th>Amount</th><th>Reference</th><th>Notes</th></tr></thead><tbody><?php foreach($rows as $r): ?><tr><td><?=esc($r['transaction_at']??'')?></td><td><?=esc($r['register_code']??'')?></td><td><?=esc(ucwords(str_replace('_',' ',$r['transaction_type']??'')))?></td><td><?=esc(strtoupper($r['direction']??''))?></td><td>Rs. <?=number_format((float)$r['amount'],2)?></td><td><?=esc(($r['reference_type']??'').' '.($r['reference_id']??''))?></td><td><?=esc($r['notes']??'')?></td></tr><?php endforeach; ?></tbody></table></div></div></div>
<script>
(()=>{
const ledger=<?=json_encode($ledger,JSON_HEX_TAG|JSON_HEX_AMP|JSON_UNESCAPED_UNICODE)?>;
const opening=<?=json_encode(round((float)$openingBalance,2))?>,totDr=<?=json_encode(round($totDr,2))?>,totCr=<?=json_encode(round($totCr,2))?>,closing=<?=json_encode(round($bal,2))?>;
const meta={branch:<?=json_encode($branchName)?>,counter:<?=json_encode($regLabel)?>,from:<?=json_encode($from)?>,to:<?=json_encode($to)?>,fromLabel:<?=json_encode(date('d-M-Y',strtotime($from)))?>,toLabel:<?=json_encode(date('d-M-Y',strtotime($to)))?>};
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
const money=v=>Number(v||0).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
const amt=v=>Number(v)?money(v):'';
const balTxt=v=>money(Math.abs(v))+(Number(v)<0?' CR':' DR');
const fileBase='counter-cash-'+meta.from+'-to-'+meta.to;
const rows=()=>[['','','Opening Balance','','',balTxt(opening)],...ledger.map((r,i)=>[i+1,r.date,r.details,amt(r.dr),amt(r.cr),balTxt(r.balance)])];
document.getElementById('cashExportExcel').onclick=()=>{
  const cell=v=>'"'+String(v??'').replace(/"/g,'""')+'"';
  const num=v=>Number(v)?Number(v).toFixed(2):'';
  const bal=v=>cell(Math.abs(v).toFixed(2)+(v<0?' CR':' DR'));
  const lines=[
    [cell('Counter Cash History'),cell(meta.branch),cell(meta.counter),cell(meta.fromLabel+' to '+meta.toLabel)].join(','),
    '',
    ['Sr.','Date','Details','Dr.','Cr.','Balance'].map(cell).join(','),
    ['','',cell('Opening Balance'),'','',bal(opening)].join(','),
    ...ledger.map((r,i)=>[i+1,cell(r.date),cell(r.details),num(r.dr),num(r.cr),bal(r.balance)].join(',')),
    ['','',cell('Total'),totDr.toFixed(2),totCr.toFixed(2),bal(closing)].join(',')
  ];
  const blob=new Blob(['﻿'+lines.join('\r\n')],{type:'text/csv;charset=utf-8;'});
  const url=URL.createObjectURL(blob),a=document.createElement('a');a.href=url;a.download=fileBase+'.csv';document.body.appendChild(a);a.click();a.remove();URL.revokeObjectURL(url);
};
document.getElementById('cashExportPdf').onclick=()=>{
  const body=rows().map((r,i)=>'<tr'+(i===0?' class="ob"':'')+'><td class="c">'+esc(r[0])+'</td><td class="c">'+esc(r[1])+'</td><td>'+esc(r[2])+'</td><td class="n">'+esc(r[3])+'</td><td class="n">'+esc(r[4])+'</td><td class="n">'+esc(r[5])+'</td></tr>').join('');
  const foot='<tr class="tot"><td></td><td></td><td>Total</td><td class="n">'+money(totDr)+'</td><td class="n">'+money(totCr)+'</td><td class="n">'+balTxt(closing)+'</td></tr>';
  const title='Counter Cash History - '+meta.branch;
  const w=window.open('','_blank');
  if(!w){alert('Allow pop-ups for this site to export the PDF.');return;}
  w.document.write('<!doctype html><html><head><meta charset="utf-8"><title>'+esc(title)+'</title><style>@page{size:A4;margin:10mm}body{font-family:Arial,sans-serif;font-size:10px;color:#111}h2{margin:0 0 2px;font-size:15px}.sub{margin:0 0 8px;color:#555}table{width:100%;border-collapse:collapse}th,td{border:1px solid #cfd6dd;padding:4px 5px;text-align:left;vertical-align:top}thead th{background:#1f6f9f;color:#fff;text-align:center;-webkit-print-color-adjust:exact;print-color-adjust:exact}td.n{text-align:right;white-space:nowrap}td.c{text-align:center;white-space:nowrap}tr.ob td,tr.tot td{font-weight:700}tr.tot td{background:#eef2f6;-webkit-print-color-adjust:exact;print-color-adjust:exact}</style></head><body><h2>'+esc(title)+'</h2><p class="sub">'+esc(meta.counter+' · '+meta.fromLabel+' to '+meta.toLabel+' · Printed '+new Date().toLocaleString())+'</p><table><thead><tr><th style="width:4%">Sr.</th><th style="width:13%">Date</th><th>Details</th><th style="width:12%">Dr.</th><th style="width:12%">Cr.</th><th style="width:14%">Balance</th></tr></thead><tbody>'+body+foot+'</tbody></table></body></html>');
  w.document.close();w.focus();setTimeout(()=>w.print(),250);
};
})();
</script>
<?= $this->endSection() ?>