<?php
// Synthetic SQLite only. Invoke the existing Boards service for mutation, never the hosted ERP.
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/fixtures/m146_account.php';
function verifyBoard($ok,$why){if(!$ok) throw new RuntimeException($why);}
function rejectBoard($fn){
    try{$fn();}catch(InvalidArgumentException|RuntimeException $e){
        if($e instanceof PDOException)throw $e;
        return;
    }
    throw new RuntimeException('Unexpected success');
}
$db=new class {
    public $pdo;
    public function __construct(){
        $this->pdo=(new M146Db())->pdo;
        $this->pdo->exec(<<<'SQL'
ALTER TABLE demo_cpo_account_entry RENAME TO seed;
CREATE TABLE demo_cpo_account_entry(rowid INTEGER PRIMARY KEY,entity,fk_soc,version,status,payload,allocation_version,reversal_of,fk_user_creat,date_creation);
INSERT INTO demo_cpo_account_entry SELECT *,47,'2026-12-10' FROM seed;
CREATE TABLE demo_cpo_account_command(entity,fk_user,request_key,request_hash,result_json,UNIQUE(entity,fk_user,request_key));
CREATE TABLE demo_cpo_account_audit(entity,fk_soc,fk_entry,fk_user,action,reason,detail_json,date_creation);
SQL);
    }
    function begin(){return $this->pdo->beginTransaction();}
    function commit(){return $this->pdo->commit();}
    function rollback(){return $this->pdo->rollBack();}
    function query($sql){return $this->pdo->query(str_replace(' FOR UPDATE','',$sql));}
    function fetch_object($r){return $r->fetchObject();}
    function last_insert_id($table){return $this->pdo->lastInsertId();}
    function escape($s){return str_replace("'", "''",$s);}
};
$user=new M146Actor();
$user->denied=['chinaplanetoperations.account_post'];
$svc=new CustomerAccountService($db,new CustomerAccountPolicy($db,$user,1),1);
$before=$svc->statement(7,31);
$data=['id'=>0,'version'=>0,'direction'=>'spent','date'=>'2026-12-14','description'=>'Local freight','amount'=>'45.50',
    'currency'=>'USD','rate'=>'1','rate_date'=>'2026-12-14','rate_source'=>'USD','reference'=>'QA','custom'=>[],
    'allocations'=>[['project'=>31,'task'=>0,'amount'=>'45.50']]];
$key='m147-unique-draft-request';
$id=$svc->mutate('save',7,$data,$key);
verifyBoard($svc->mutate('save',7,$data,$key)===$id,'Retry changed result');
$after=$svc->statement(7,31);
verifyBoard(count($after['drafts'])===count($before['drafts'])+1 && $after['balance_minor']===$before['balance_minor'],'Draft or balance mismatch');
verifyBoard(count($svc->statement(7,32)['drafts'])===0,'Unrelated project');
rejectBoard(fn()=>$svc->mutate('post',7,$id,'m147-deny-post-request'));
$bad=$data;$bad['allocations'][0]['project']=33;
rejectBoard(fn()=>$svc->mutate('save',7,$bad,'m147-cross-project-request'));
$user->denied=['chinaplanetoperations.account_edit'];
rejectBoard(fn()=>$svc->mutate('save',7,$data,'m147-deny-edit-request'));
$svc->mutate('post',7,$id,'m147-post-request');
$posted=$svc->statement(7,31);
verifyBoard((int)$posted['spent_minor']===(int)$before['spent_minor']+4550 && count($posted['drafts'])===count($before['drafts']),'Scoped posting mismatch');
verifyBoard($db->pdo->query('SELECT COUNT(*) FROM demo_cpo_account_audit')->fetchColumn()==2,'Expected one draft and one post only');
// M149: a posted movement can be attributed without changing the cash total.
$user->denied=[];
$funded=$data;$funded['amount']='1000';$funded['description']='Synthetic supplier transfer';$funded['allocations'][0]['amount']='1000';
$fundedId=$svc->mutate('save',7,$funded,'m149-funding-draft-001');
$svc->mutate('post',7,$fundedId,'m149-funding-post-001');
$beforeLink=$svc->statement(7,31);
$change=['id'=>$fundedId['id'],'version'=>2,'reason'=>'Reviewed purchase order source','allocations'=>[['project'=>31,'task'=>0,'amount'=>'1000','supplier_order'=>5]]];
$policy=new CustomerAccountPolicy($db,$user,1);
$funding=new SupplierFundingAllocation($db,1,'USD');
$order=['rowid'=>5,'customer_id'=>7,'fk_projet'=>31,'currency'=>'USD'];
verifyBoard($funding->position($order,$policy)['paid']==='0','Unlinked expense must not become payment');
$wrong=$change;$wrong['allocations'][0]['supplier_order']=999;
rejectBoard(fn()=>$svc->mutate('reallocate',7,$wrong,'m149-funding-bad-order'));
$user->denied=['chinaplanetoperations.account_post'];
rejectBoard(fn()=>$svc->mutate('reallocate',7,$change,'m149-funding-denied'));
$user->denied=[];
$linked=$svc->mutate('reallocate',7,$change,'m149-funding-link-001');
verifyBoard($svc->mutate('reallocate',7,$change,'m149-funding-link-001')===$linked,'Supplier attribution replay must be idempotent');
$afterLink=$svc->statement(7,31);
verifyBoard($afterLink['balance_minor']===$beforeLink['balance_minor']&&$afterLink['spent_minor']===$beforeLink['spent_minor'],'Attribution changed customer cash');
$boardPayment=$funding->position($order,$policy);
verifyBoard($boardPayment['paid']==='100000'&&count($boardPayment['payments'])===1,'Posted supplier attribution not projected once');
// Exercise the real supplier-order reader with existing native tables and no bank payment.
$db->pdo->exec("ALTER TABLE demo_commande_fournisseur ADD COLUMN total_ttc TEXT DEFAULT '10000';
ALTER TABLE demo_commande_fournisseur ADD COLUMN multicurrency_total_ttc TEXT DEFAULT '10000';
CREATE TABLE demo_facture_fourn(rowid INTEGER,entity INTEGER,fk_soc INTEGER,fk_projet INTEGER,fk_statut INTEGER,type INTEGER,multicurrency_code TEXT,ref TEXT);
CREATE TABLE demo_paiementfourn_facturefourn(rowid INTEGER,fk_facturefourn INTEGER,fk_paiementfourn INTEGER,amount TEXT,multicurrency_amount TEXT,multicurrency_code TEXT);
CREATE TABLE demo_paiementfourn(rowid INTEGER,entity INTEGER,ref TEXT,datep TEXT,fk_bank INTEGER);");
require_once __DIR__.'/../../custom/chinaplanetoperations/class/SupplierAccountService.class.php';
$reader=new SupplierAccountService($db,1,'USD');
$position=$reader->orders($user,7,31,0,9,5)[0];
verifyBoard($position['ordered']==='1000000'&&$position['paid']==='100000'&&$position['remaining']==='900000','Supplier statement must show 1,000 paid and 9,000 remaining');
$db->pdo->exec("INSERT INTO demo_element_element VALUES (5,'order_supplier',90,'invoice_supplier',NULL);
INSERT INTO demo_facture_fourn VALUES (90,1,9,31,1,0,'USD','INV-SUPPLIER');
INSERT INTO demo_paiementfourn_facturefourn VALUES (91,90,92,'1000','0','USD');
INSERT INTO demo_paiementfourn VALUES(92,1,'PAY-SUPPLIER','2026-12-18',93);
INSERT INTO demo_bank VALUES(93,51,-1000)");
$position=$reader->orders($user,7,31,0,9,5)[0];
verifyBoard($position['paid']==='100000'&&$position['remaining']===null&&$position['mixed'],'Mixed native and Boards evidence cannot double count');
$user->denied=['banque.lire'];
rejectBoard(fn()=>$reader->orders($user,7,31,0,9,5));
$restricted=$svc->statement(7,31);
$restrictedRow=array_values(array_filter($restricted['rows'],fn($r)=>$r['id']===$fundedId['id']))[0];
verifyBoard(!isset($restrictedRow['allocations'][0]['supplier_order'])&&!empty($restrictedRow['allocations'][0]['supplier_restricted']),'Supplier attribution must not leak without rights');
$user->denied=[];

$unlinked=$change;$unlinked['version']=$linked['version'];$unlinked['allocations'][0]['supplier_order']=0;
$svc->mutate('reallocate',7,$unlinked,'m149-funding-unlink-001');
verifyBoard($funding->position($order,$policy)['paid']==='0','Historic allocation must not remain counted');
verifyBoard($db->pdo->query("SELECT COUNT(*) FROM demo_element_element WHERE relationtype='cpo_supplier_payment'")->fetchColumn()==1,'Historical attribution should remain for audit');
echo "M147 Board persistence and M149 funding attribution passed\n";
