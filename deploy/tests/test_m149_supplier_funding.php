<?php
// Database-free arithmetic and in-memory SQL projection tests; no real records.
define('MAIN_DB_PREFIX','demo_');
require_once __DIR__.'/../../custom/chinaplanetoperations/class/SupplierFundingAllocation.class.php';
function check149($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
class Db149 {
 public PDO $pdo;
 public function __construct(){
  $this->pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
  $this->pdo->exec("CREATE TABLE demo_cpo_account_entry(rowid INTEGER,entity INTEGER,fk_soc INTEGER,payload TEXT,status TEXT,allocation_version INTEGER,reversal_of INTEGER);
  CREATE TABLE demo_cpo_account_allocation(rowid INTEGER,entity INTEGER,fk_entry INTEGER,batch INTEGER,position INTEGER,fk_project INTEGER,fk_task INTEGER,original_minor TEXT);
  CREATE TABLE demo_element_element(fk_source INTEGER,sourcetype TEXT,fk_target INTEGER,targettype TEXT,relationtype TEXT);");
 }
 public function query($sql){return $this->pdo->query($sql);}
 public function fetch_object($r){return $r->fetchObject();}
 public function entry($id,$status='posted',$currency='USD',$direction='spent',$customer=7,$project=31,$batch=1,$reversal=null,$kind='movement'){
  $this->pdo->prepare('INSERT INTO demo_cpo_account_entry VALUES (?,1,?,?,?,?,?)')->execute([$id,$customer,json_encode(['currency'=>$currency,'direction'=>$direction,'date'=>'2026-12-18','kind'=>$kind,'amount'=>'1000']),$status,$batch,$reversal]);
  $this->pdo->prepare('INSERT INTO demo_cpo_account_allocation VALUES (?,1,?,1,0,?,15,?)')->execute([$id,$id,$project,'100000']);
  $this->pdo->prepare("INSERT INTO demo_element_element VALUES (?,'cpo_account_allocation',5,'order_supplier','cpo_supplier_payment')")->execute([$id]);
 }
}
class Policy149 extends CustomerAccountPolicy{
 public function __construct(){}
 public function scope($customer,$project=0,$task=0,$historical=false){if($task===99)throw new RuntimeException('Denied');}
}
$db=new Db149();$policy=new Policy149();$svc=new SupplierFundingAllocation($db,1,'USD');
$order=['rowid'=>5,'customer_id'=>7,'fk_projet'=>31,'currency'=>'USD'];
$db->entry(1);
$read=fn()=>$svc->position($order,$policy);
$p=$read();check149($p['paid']==='100000'&&count($p['payments'])===1&&!$p['review'],'explicit posted customer-funded payment');
$r=SupplierFundingAllocation::combine('1000000','0',false,$p,true);
check149($r['paid']==='100000'&&$r['remaining']==='900000'&&!$r['review'],'10,000 - 1,000 = 9,000 USD');
$r=SupplierFundingAllocation::combine('1000000','100000',false,$p,true);
check149($r['paid']==='100000'&&$r['remaining']===null&&$r['review'],'mixed evidence never added or guessed');
$db->entry(2,'draft');$db->entry(3,'cancelled');$db->entry(4,'posted','USD','spent',7,31,2);$db->entry(5,'posted','USD','received',7,31,1,1);
check149($read()['paid']==='0','draft cancelled old batches and reversed movements excluded');
$db->entry(6,'posted','CNY');check149($read()['review']&&$read()['paid']==='0','foreign currency requires review');
$db->entry(7,'posted','USD','spent',8);check149($read()['review']&&$read()['paid']==='0','wrong customer never counted');
$db->entry(8);$db->pdo->exec("INSERT INTO demo_element_element VALUES (8,'cpo_account_allocation',6,'order_supplier','cpo_supplier_payment')");
check149($read()['review']&&$read()['paid']==='0','ambiguous relation never counted twice');
$db->entry(9,'posted','USD','spent',7,31,1,null,'refund');check149($read()['paid']==='0','refund is not a supplier payment');
$db->entry(10);$db->pdo->exec("UPDATE demo_cpo_account_allocation SET original_minor='999999' WHERE rowid=10");
check149($read()['review']&&$read()['paid']==='0','inconsistent allocation total is not treated as cash');

echo "M149 supplier funding checks passed\n";
