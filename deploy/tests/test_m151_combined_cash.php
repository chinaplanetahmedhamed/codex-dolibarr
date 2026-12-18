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
DELETE FROM demo_cpo_account_entry;
DELETE FROM demo_cpo_account_allocation;
DELETE FROM demo_cpo_account_finance_link;
UPDATE demo_societe SET nom='Skydive synthetic fixture' WHERE rowid=7;
UPDATE demo_projet SET ref='PJ2612-0030-QA' WHERE rowid=31;
UPDATE demo_commande_fournisseur SET ref='PO2612-0005-QA' WHERE rowid=5;
ALTER TABLE demo_commande_fournisseur ADD COLUMN total_ttc TEXT DEFAULT '10000';
ALTER TABLE demo_commande_fournisseur ADD COLUMN multicurrency_total_ttc TEXT DEFAULT '10000';
CREATE TABLE demo_facture_fourn(rowid INTEGER,entity INTEGER,fk_soc INTEGER,fk_projet INTEGER,fk_statut INTEGER,type INTEGER,multicurrency_code TEXT,ref TEXT);
CREATE TABLE demo_paiementfourn_facturefourn(rowid INTEGER,fk_facturefourn INTEGER,fk_paiementfourn INTEGER,amount TEXT,multicurrency_amount TEXT,multicurrency_code TEXT);
CREATE TABLE demo_paiementfourn(rowid INTEGER,entity INTEGER,ref TEXT,datep TEXT,fk_bank INTEGER);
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
require_once __DIR__.'/../../custom/chinaplanetoperations/class/SupplierAccountService.class.php';
require_once __DIR__.'/../../custom/chinaplanetcustomercenter/lib/financial.lib.php';
require_once __DIR__.'/../../custom/chinaplanetcustomercenter/lib/finance_center.lib.php';
function dol_syslog(...$args){}
$user=new M146Actor();
$policy=new CustomerAccountPolicy($db,$user,1);
$svc=new CustomerAccountService($db,$policy,1);
$finance=new CustomerFinanceLink($db,1,'USD');
$supplier=new SupplierAccountService($db,1,'USD');
$data=['id'=>0,'version'=>0,'direction'=>'received','date'=>'2026-12-19','description'=>'Synthetic receipt','amount'=>'5000',
    'currency'=>'USD','rate'=>'1','rate_date'=>'2026-12-19','rate_source'=>'USD','reference'=>'QA ONLY','custom'=>[],
    'allocations'=>[['project'=>31,'task'=>0,'amount'=>'5000']]];
$id=$svc->mutate('save',7,$data,'m151-receipt-draft');
$receipt=$svc->mutate('post',7,$id,'m151-receipt-post');
$expense=$data;
$expense['amount']='1000';$expense['direction']='spent';$expense['description']='Synthetic supplier transfer';$expense['allocations'][0]['amount']='1000';
$eid=$svc->mutate('save',7,$expense,'m151-expense-draft');
$spent=$svc->mutate('post',7,$eid,'m151-expense-post');
$statement=$svc->statement(7,31);
verifyBoard($statement['received_minor']==='500000'&&$statement['spent_minor']==='100000'&&$statement['balance_minor']==='400000','Ledger 5000 received - 1000 spent = 4000 USD');
verifyBoard(count($statement['rows'])===2,'Exactly two posted entries');
verifyBoard($finance->reviewStates(7,$statement['rows'])[$id['id']]==='pending','Receipt without evidence stays pending');
verifyBoard($finance->rows(7,31)===[],'No unproven movements published');
rejectBoard(fn()=>$svc->mutate('publish_finance',7,$receipt+['source'=>'payment:TEST','reason'=>'QA only'],'m151-receipt-invalid'));
verifyBoard($supplier->orders($user,7,31,0,9,5)[0]['paid']==='0','Unlinked expense does not count as supplier payment');
$change=$spent+['reason'=>'Synthetic reviewed attribution','allocations'=>[['project'=>31,'task'=>0,'amount'=>'1000','supplier_order'=>5]]];
$linked=$svc->mutate('reallocate',7,$change,'m151-attribute-expense');
verifyBoard($svc->mutate('reallocate',7,$change,'m151-attribute-expense')===$linked,'Attribution retry returns original command result');
$verify=function(string $state) use($svc,$finance,$supplier,$user,$id,$eid,$db,$conf){
    $s=$svc->statement(7,31);
    verifyBoard($s['balance_minor']==='400000'&&$s['received_minor']==='500000'&&$s['spent_minor']==='100000'&&count($s['rows'])===2,'No new cash or balance change');
    $p=$supplier->orders($user,7,31,0,9,5)[0];
    verifyBoard($p['ordered']==='1000000'&&$p['paid']==='100000'&&$p['remaining']==='900000','Supplier 10000/1000/9000 USD');
    $states=$finance->reviewStates(7,$s['rows']);
    verifyBoard($states[$id['id']]===$state&&$states[$eid['id']]==='pending','Receipt approval independent of expense attribution');
    $cash=cpfc_account_orders($db,$user,$conf,7,'2026-12-19',true)['cash'];
    verifyBoard(array_column($cash,'review_state','entry_id')[$id['id']]===$state,'Financial Center receipt status');
};
$verify('pending');
// Existing synthetic native matching payment for positive test only; never a hosted ERP entry.
$db->pdo->exec("INSERT INTO demo_paiement VALUES (80,1,'QA-NATIVE','2026-12-19',1,98);
INSERT INTO demo_bank VALUES (98,51,5000);
INSERT INTO demo_paiement_facture VALUES (30,80,100,5000,NULL,0)");
$review=$receipt+['source'=>'payment:80','reason'=>'Synthetic matched native evidence'];
$result=$svc->mutate('publish_finance',7,$review,'m151-approve-receipt');
verifyBoard($svc->mutate('publish_finance',7,$review,'m151-approve-receipt')===$result,'Approval retry idempotent');
$verify('approved');
verifyBoard(count($finance->rows(7,31))===1,'Only receipt with synthetic native evidence is approved');
$svc->mutate('withdraw_finance',7,$review,'m151-withdraw-receipt');
$verify('pending');
verifyBoard($finance->rows(7,31)===[],'Withdrawal does not publish expense');
echo "M151 combined synthetic Skydive QA: receipt 5000, expense 1000, balance 4000, supplier 10000/1000/9000; pending/approved/withdrawn, no duplicate cash passed\n";
