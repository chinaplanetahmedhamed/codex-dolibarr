<?php
if (PHP_SAPI !== 'cli') exit;
define('MAIN_DB_PREFIX','t_');
require dirname(__DIR__,2).'/custom/chinaplanetcustomercenter/lib/financial.lib.php';
require dirname(__DIR__,2).'/custom/chinaplanetcustomercenter/lib/finance_center.lib.php';
function check147($c,$name){global $n; if(!$c)throw new Exception($name);$n++;}
$n=0;
class Test147Db {
    public $p;
    function __construct(){$this->p=new PDO('sqlite::memory:');}
    function query($s){return $this->p->query($s);}
    function fetch_object($r){return $r->fetchObject();}
    function escape($s){return str_replace("'","''",$s);}
    function plimit($limit,$offset=0){return ' LIMIT '.(int)$limit;}
}
$db = new Test147Db();
$user=new class {
    public $id=5,$entity=1,$socid=0,$admin=0,$status=1,$fk_soc=0,$rights=[];
    function hasRight(...$r){return in_array(implode('.',$r),$this->rights,true);}
};
check147(!cpfc_allowed($user,1),'denied without portfolio');
$user->rights[]='chinaplanetcustomercenter.write';
check147(cpfc_allowed($user,1),'staff');
foreach(['socid','fk_soc','entity','status'] as $f){
    $u=clone $user;$u->$f=$f==='status'?0:99;check147(!cpfc_allowed($u,1),'denied '.$f);
}
check147(!cpfc_bank_allowed($user,1,true),'no bank');
$user->rights[]='banque.lire';
check147(!cpfc_bank_allowed($user,1,false),'disabled');
check147(cpfc_bank_allowed($user,1,true),'bank');
check147(cpfc_date('2026-02-30','2026-12-14')==='2026-12-14','invalid date');
check147(cpfc_date('2026-12-15','2026-12-14')==='2026-12-14','future');
check147(cpfc_date('2026-11-05','2026-12-14')==='2026-11-05','past');
$db->p->exec("CREATE TABLE t_bank_account(rowid INT,entity INT,clos INT,label TEXT,currency_code TEXT);
CREATE TABLE t_bank(rowid INT,fk_account INT,dateo DATETIME,amount DECIMAL(24,8));
INSERT INTO t_bank_account VALUES (1,1,0,'Local','USD'),(2,1,0,'CN','CNY'),(3,2,0,'Other','USD'),(4,1,1,'Closed','USD'),(5,1,0,'Empty',''),(6,1,0,'Second','USD');
INSERT INTO t_bank VALUES (1,1,'2026-11-30',100),(2,1,'2026-12-01',500),(3,1,'2026-12-14 23:59:59',-50),(4,2,'2026-12-01',9000),(5,3,'2026-12-09',9999),(6,4,'2026-12-08',3000),(7,1,'2026-12-15',7000),(8,6,'2026-12-13',-20)");
$b=cpfc_bank($db,1,'2026-12-14','USD');
check147(count($b)===4,'active entity only');
check147($b[1]['balance']==550 && $b[1]['in']==500 && $b[1]['out']==50,'opening and month');
check147($b[2]['currency']==='RMB'&&$b[2]['balance']==9000,'CNY normalization');
check147($b[5]['currency']==='USD'&&$b[5]['balance']==0,'empty');
check147($b[6]['balance']==-20,'negative');
check147(count($b[1]['days'])===2&&$b[1]['days'][14]['out']==50,'daily');
check147(count($b[1]['recent'])===3&&$b[1]['recent'][0]['id']===3,'recent');
check147(cpfc_bank($db,1,'2026-11-30','USD')[1]['balance']==100,'cutoff');
check147(cpfc_bank($db,3,'2026-12-14','USD')===[],'empty entity');
$db->p->exec('DROP TABLE t_bank');
try{cpfc_bank($db,1,'2026-12-14','USD');throw new LogicException('failure hidden');}catch(RuntimeException $e){check147(true,'source unavailable');}
echo "M147 finance cases: $n passed\n";
