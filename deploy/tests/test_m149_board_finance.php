<?php
if (PHP_SAPI !== 'cli') exit(1);
require_once dirname(__DIR__,2).'/custom/chinaplanetoperations/class/BoardFinance.class.php';
function verify149($value,$why){if(!$value)throw new RuntimeException($why);}
function isModEnabled($module){return !in_array($module,$GLOBALS['off']??[],true);}
$actor = new class {
    public $id=2,$admin=0,$entity=1,$statut=1,$socid=0,$fk_soc=0,$allow=[];
    public function hasRight(...$keys){return in_array(implode('.',$keys),$this->allow,true);}
};
$conf=(object)['entity'=>1,'global'=>(object)['CPO_ACCOUNT_STATEMENTS_ENABLED'=>1]];
$keys=fn()=>array_keys(BoardFinance::pages($actor,$conf,false));
verify149(!$keys(),'Task-only staff cannot see finance or payroll');
$actor->allow=['chinaplanetoperations.account_read','societe.lire'];
verify149($keys()===['overview','wallets'],'Customer account permission cannot grant company cash');
$actor->allow=['banque.lire'];
verify149(!array_diff(['treasury','receipts','payouts','results'],$keys())&&!in_array('payroll',$keys()),'Company cash permission');
$actor->allow=['salaries.read','user.user.lire'];
verify149(!in_array('payroll',$keys()),'No peer salaries');
$actor->admin=1;
verify149(count($keys())===14,'Admin sections');
foreach (['socid'=>10,'fk_soc'=>22,'entity'=>2,'statut'=>0,'id'=>0] as $key=>$bad) {
    $before=$actor->$key;$actor->$key=$bad;verify149(!$keys(),'Invalid identity '.$key);$actor->$key=$before;
}
$off=['banque','salaries'];
verify149(!array_intersect(['treasury','receipts','payouts','results','payroll'],$keys()),'Disabled modules');
$off=[];
$rows=[
 ['id'=>1,'day'=>'2026-10-01','amount'=>'30000.00','currency'=>'USD','account'=>7],
 ['id'=>2,'day'=>'2026-10-02','amount'=>'-32000.00','currency'=>'USD','account'=>7],
 ['id'=>3,'day'=>'2026-10-02','amount'=>'3400.11','currency'=>'CNY','account'=>8],
 ['id'=>4,'day'=>'2026-10-31','amount'=>'900.00','currency'=>'USD','account'=>7],
 ['id'=>5,'day'=>'2026-10-03','amount'=>'0.12','currency'=>'USD','account'=>9],
];
$book=BoardFinance::ledger($rows,'2026-10-02','2026-10-20');
verify149(count($book['rows'])===3,'Date range excludes future and opening');
verify149($book['rows'][0]['before']==='30000.00' && $book['rows'][0]['after']==='-2000.00','Carry-forward');
verify149($book['rows'][2]['before']==='0.00','Account balances independent');
verify149($book['totals']['USD']['balance']==='-1999.88'&&$book['totals']['CNY']['balance']==='3400.11','No currency mixing');
verify149(BoardFinance::period('2026-11','2026-12-16')===['2026-11-01','2026-11-30'],'Closed month');
verify149(BoardFinance::period('2026-12','2026-12-16')===['2026-12-01','2026-12-16'],'Current month cutoff');
$initial=[
    ['day'=>'2026-10-01','amount'=>'10.0001','currency'=>'USD','account'=>1,'fk_type'=>'SOLD'],
    ['day'=>'2026-10-01','amount'=>'50.00','currency'=>'USD','account'=>2],
    ['day'=>'2026-10-10','amount'=>'-10.00','currency'=>'USD','account'=>2,'transfer'=>1],
    ['day'=>'2026-10-10','amount'=>'10.00','currency'=>'USD','account'=>1,'transfer'=>1],
];
$check=BoardFinance::ledger($initial,'2026-10-01','2026-10-31');
verify149(bccomp($check['totals']['USD']['in'],'50',4)===0 && bccomp($check['totals']['USD']['out'],'0',4)===0,'Opening entries and transfers excluded from flows');
verify149(bccomp($check['totals']['USD']['balance'],'60.0001',4)===0,'Retain precision when account changes');
verify149(bccomp($check['accounts'][1]['balance'],'20.0001',4)===0,'Treasury closing by account');
$actor->admin=0;$actor->allow=['user.user.lire'];
$reader=new BoardFinance(new stdClass(),$actor,$conf);
foreach(['banks'=>[], 'salaries'=>['2026-12-01','2026-12-16'],'employees'=>[true],'customers'=>['',1]] as $fn=>$args){
    try{$reader->$fn(...$args);throw new RuntimeException('Missing server authorization');}
    catch(RuntimeException $error){verify149($error->getCode()===403,'Permission denied before fetching records');}
}
require_once dirname(__DIR__,2).'/custom/chinaplanetoperations/class/CustomerAccountExport.class.php';
$fixture=['columns'=>[],'rows'=>[],'customer'=>['nom'=>'Demo'],'project'=>0,'task'=>0,'balance_minor'=>'0','original_balances'=>[],'unallocated_minor'=>'0'];
$fixture['invoices']=[['ref'=>'DIRECT-1','currency'=>'USD','total'=>8050.25,'paid'=>3040,'remaining'=>5010.25]];
$matrix=CustomerAccountExport::matrix($fixture);
verify149(in_array(['DIRECT-1','USD','8050.25','3040.00','5010.25'],$matrix,true),'Standalone invoice with paid and remaining in spreadsheet');
$fixture['invoices_unavailable']=true;
verify149(!in_array(['DIRECT-1','USD','8050.25','3040.00','5010.25'],CustomerAccountExport::matrix($fixture),true),'Partial statement is marked unavailable');
echo "M149 PASS roles, scope, dates, currencies, account balances and opening entries\n";
