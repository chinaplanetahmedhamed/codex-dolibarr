<?php
if(PHP_SAPI!=='cli')exit;
function render147($mode){
    $cmd=escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/fixtures/m147_center.php').' '.escapeshellarg($mode);
    exec($cmd,$lines,$code);
    if($code!==0)throw new RuntimeException('Rendering failed');
    return implode("\n",$lines);
}
foreach(['external','entity','blocked','unknown'] as $mode)if(render147($mode)!=='DENIED')throw new RuntimeException('Boundary failed');
$customer=json_decode(render147('account'),true,512,JSON_THROW_ON_ERROR);
if($customer['account']['id']!==7 || $customer['portfolio']!==null || $customer['bank']!==null)throw new RuntimeException('Statement scope');
$staff=json_decode(render147('snapshot'),true,512,JSON_THROW_ON_ERROR);
if(isset($staff['links']['entry']) || ($staff['links']['expense']??null)!==$staff['links']['statement']) throw new RuntimeException('Board expense destination');
foreach(['statement','collect','shipping','office','bank','suppliers','boards','receipts','bills','funds'] as $key){
    if(empty($staff['links'][$key]))throw new RuntimeException('Missing authorized destination '.$key);
}
if(count($staff['portfolio']['customers'])!==1)throw new RuntimeException('Staff scope');
$html=render147('staff');
if(str_contains($html,'<img>')||!str_contains($html,'dir="rtl"')||!str_contains($html,'finance_center.js?v='))throw new RuntimeException('Render error');
preg_match('~id="cpfc-data">([^<]+)</script>~',render147('limited'),$m);
$limited=json_decode($m[1],true,512,JSON_THROW_ON_ERROR);
if($limited['bank']!==null||$limited['portfolio']['customers']!==[]||array_intersect(['bank','office','suppliers','boards','statement','expense','collect','invoices','funds','bills','lines','line'],array_keys($limited['links'])))throw new RuntimeException('Limited scope');
echo "M147 route and data scopes passed\n";
