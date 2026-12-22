<?php
if (PHP_SAPI !== 'cli') exit(2);
$module=$argv[1]??dirname(__DIR__,2).'/custom/chinaplanetcustomercenter';
require_once $module.'/lib/customer_home.lib.php';
function expect_summary($actual,$expected,$message){
    if ($actual !== $expected) {fwrite(STDERR,'FAIL '.$message.' '.json_encode($actual)."\n");exit(1);}
}
expect_summary(function_exists('cpcc_home_net_summary'),true,'missing dashboard net due summary');
$items=cpcc_home_net_summary(
   ['USD'=>['total'=>91200],'EUR'=>['total'=>100],'RMB'=>['total'=>300],'JPY'=>['total'=>80]],
   ['USD'=>21325,'EUR'=>90,'RMB'=>300,'JPY'=>80],
   ['USD'=>1325,'EUR'=>150,'JPY'=>80,'EGP'=>200],
   ['USD'=>['received'=>'71,200.00','allocated'=>'69,875.00','balance'=>'1,325.00'],'GBP'=>['received'=>'13.99']]
);
expect_summary($items['USD']['invoiced'],'91,200.00','gross invoiced');
expect_summary($items['USD']['received'],'71,200.00','actual receipts come from activity');
expect_summary($items['USD']['net'],'20,000.00','net after credit');
expect_summary($items['USD']['is_due'],true,'red for positive debt');
expect_summary($items['EUR']['net'],'0.00','credit surplus is not negative debt');
expect_summary($items['EUR']['is_due'],false,'no red with surplus');
expect_summary($items['RMB']['net'],'300.00','currency isolation');
expect_summary($items['RMB']['received'],'0.00','invoice with no receipts');
expect_summary($items['GBP']['net'],'0.00','receipt without invoice');
expect_summary($items['JPY']['is_due'],false,'no red at exact coverage');
expect_summary(cpcc_home_net_summary([],[],[],[]),[],'no invented currency');
$zero=cpcc_home_net_summary(['USD'=>['total'=>12.3]],['USD'=>0.3],['USD'=>0.1+0.2],[]);
expect_summary($zero['USD']['net'],'0.00','no residual fraction');
$diff=cpcc_home_net_summary(['USD'=>['total'=>100]],['USD'=>60],['USD'=>7.53],['USD'=>['received'=>'40.00','balance'=>'-9.00']]);
expect_summary($diff['USD']['net'],'52.47','deduct only unallocated credit from the open amount');
foreach(['ar_SA','en_US'] as $locale){
    $strings=[];
    foreach(file($module.'/langs/'.$locale.'/chinaplanetcustomercenter.lang',FILE_IGNORE_NEW_LINES) as $line) {
        if(str_contains($line,'=')){[$key,$value]=explode('=',$line,2);$strings[$key]=$value;}
    }
    $t=static function($key)use($strings){if(!isset($strings[$key])) throw new RuntimeException($key);return $strings[$key];};
    foreach(['USD','EUR'] as $code) {
        ob_start();cpcc_home_net_card($code,$items[$code],$t);$html=ob_get_clean();
        expect_summary(str_contains($html,'is-due'),$code==='USD','red state '.$code);
        if ($code==='USD') foreach(['91,200.00','71,200.00','20,000.00',$locale==='ar_SA'?'صافي المديونية':'Net amount due'] as $needle) expect_summary(str_contains($html,$needle),true,$locale.' chart '.$needle);
    }
}
echo "PASS bilingual net summary, rounding, currency isolation, credit-only, covered and outstanding balances.\n";
