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
ALTER TABLE demo_cpo_account_finance_link ADD COLUMN fk_user INTEGER;
ALTER TABLE demo_cpo_account_finance_link ADD COLUMN date_creation TEXT;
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
$svc=new CustomerAccountService($db,new CustomerAccountPolicy($db,$user,1),1);
$finance=new CustomerFinanceLink($db,1,'USD');
$before=$svc->statement(7,31);
$data=['id'=>0,'version'=>0,'direction'=>'received','date'=>'2026-12-14','description'=>'Synthetic receipt','amount'=>'5000',
    'currency'=>'USD','rate'=>'1','rate_date'=>'2026-12-14','rate_source'=>'USD','reference'=>'QA','custom'=>[],
    'allocations'=>[['project'=>31,'task'=>0,'amount'=>'5000']]];
$id=$svc->mutate('save',7,$data,'m150-draft-unique-request');
$posted=$svc->mutate('post',7,$id,'m150-post-unique-request');
$statement=$svc->statement(7,31);
$row=array_values(array_filter($statement['rows'],fn($r)=>$r['id']===$id['id']))[0];
verifyBoard($finance->reviewStates(7,$statement['rows'])[$id['id']]==='pending','unproven pending');
verifyBoard((int)$statement['received_minor']===(int)$before['received_minor']+500000,'single cash posting');
$review=$posted+['source'=>'payment:TEST','reason'=>'Synthetic QA'];
rejectBoard(fn()=>$svc->mutate('publish_finance',7,$review,'m150-bad-source-request'));
$review['source']='';
rejectBoard(fn()=>$svc->mutate('publish_finance',7,$review,'m150-empty-source-request'));
verifyBoard($finance->paymentCandidates(7,$row)===[],'no invented candidate');
$db->pdo->exec("INSERT INTO demo_paiement VALUES (80,1,'QA-NATIVE','2026-12-14',1,98);
INSERT INTO demo_bank VALUES (98,51,5000);
INSERT INTO demo_paiement_facture VALUES (30,80,100,5000,NULL,0)");
verifyBoard(array_column($finance->paymentCandidates(7,$row),'id')===[80],'exact matching existing native payment');
$review['source']='payment:80';
$user->denied=['chinaplanetoperations.account_post'];
rejectBoard(fn()=>$svc->mutate('publish_finance',7,$review,'m150-denied-request'));
$user->denied=[];
$approved=$svc->mutate('publish_finance',7,$review,'m150-approve-request');
verifyBoard($svc->mutate('publish_finance',7,$review,'m150-approve-request')===$approved,'idempotent');
verifyBoard($finance->reviewStates(7,$statement['rows'])[$id['id']]==='approved','published projection');
$other=$row;$other['id']=999;
verifyBoard($finance->paymentCandidates(7,$other)===[],'already linked payment excluded from candidates');
require_once __DIR__.'/../../custom/chinaplanetcustomercenter/lib/financial.lib.php';
require_once __DIR__.'/../../custom/chinaplanetcustomercenter/lib/finance_center.lib.php';
function dol_syslog(...$args){}
$cash=cpfc_account_orders($db,$user,$conf,7,'2026-12-14',true)['cash'];
verifyBoard(array_column($cash,'review_state','entry_id')[$id['id']]==='approved','staff financial center status');
verifyBoard(!str_contains(json_encode($cash),'payment:80'),'native link reference not exposed');
verifyBoard($svc->statement(7,31)['balance_minor']===$statement['balance_minor'],'approval does not move cash');
verifyBoard(count(array_filter($finance->rows(7,31),fn($r)=>$r['id']===$id['id']))===1,'one published receipt');
$db->pdo->exec("UPDATE demo_bank SET amount=0 WHERE rowid=98");
verifyBoard($finance->reviewStates(7,$statement['rows'])[$id['id']]==='recheck','invalidated evidence');
$db->pdo->exec("UPDATE demo_bank SET amount=5000 WHERE rowid=98");
$svc->mutate('withdraw_finance',7,$review,'m150-withdraw-request');
verifyBoard($finance->reviewStates(7,$statement['rows'])[$id['id']]==='pending','withdrawn pending');
verifyBoard($svc->statement(7,31)['balance_minor']===$statement['balance_minor'],'withdrawal does not move cash');
echo "M150 isolated receipt cycle passed\n";
