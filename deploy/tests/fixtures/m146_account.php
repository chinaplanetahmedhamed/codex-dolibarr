<?php
// Synthetic schema for the staff projection. Never load a Dolibarr installation here.
if (PHP_SAPI !== 'cli') exit;
define('MAIN_DB_PREFIX', 'demo_');
require_once __DIR__.'/../../../custom/chinaplanetoperations/class/CustomerAccountService.class.php';
require_once __DIR__.'/../../../custom/chinaplanetoperations/class/CustomerAccountSummary.class.php';
require_once __DIR__.'/../../../custom/chinaplanetoperations/class/CustomerAccountExport.class.php';
require_once __DIR__.'/../../../custom/chinaplanetoperations/class/CustomerAccountView.class.php';
require_once __DIR__.'/../../../custom/chinaplanetoperations/class/CustomerOrderBalance.class.php';

final class M146Db
{
    public PDO $pdo;
    public function __construct()
    {
        $this->pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec(<<<'SQL'
CREATE TABLE demo_societe(rowid INTEGER,entity INTEGER,nom TEXT,fournisseur INTEGER DEFAULT 0);
CREATE TABLE demo_projet(rowid INTEGER,entity INTEGER,fk_soc INTEGER,ref TEXT,title TEXT);
CREATE TABLE demo_commande(rowid INTEGER,entity INTEGER,fk_soc INTEGER,fk_projet INTEGER,ref TEXT,fk_statut INTEGER,total_ttc TEXT,multicurrency_code TEXT,multicurrency_total_ttc TEXT);
CREATE TABLE demo_element_element(fk_source INTEGER,sourcetype TEXT,fk_target INTEGER,targettype TEXT,relationtype TEXT);
CREATE TABLE demo_commande_fournisseur(rowid INTEGER,entity INTEGER,fk_soc INTEGER,fk_projet INTEGER,ref TEXT,fk_statut INTEGER,multicurrency_code TEXT);
CREATE TABLE demo_facture(rowid INTEGER,entity INTEGER,fk_soc INTEGER,fk_projet INTEGER,ref TEXT,fk_statut INTEGER,type INTEGER,multicurrency_code TEXT,fk_facture_source INTEGER,paye INTEGER DEFAULT 0);
CREATE TABLE demo_paiement_facture(rowid INTEGER,fk_paiement INTEGER,fk_facture INTEGER,amount TEXT,multicurrency_code TEXT,multicurrency_amount TEXT);
CREATE TABLE demo_paiement(rowid INTEGER,entity INTEGER,ref TEXT,datep TEXT,statut INTEGER,fk_bank INTEGER);
CREATE TABLE demo_bank(rowid INTEGER,fk_account INTEGER,amount NUMERIC);
CREATE TABLE demo_bank_account(rowid INTEGER,entity INTEGER,ref TEXT);
CREATE TABLE demo_societe_remise_except(entity INTEGER,fk_facture INTEGER,fk_facture_line INTEGER);
CREATE TABLE demo_facturedet(rowid INTEGER,fk_facture INTEGER);
CREATE TABLE demo_cpo_account_entry(rowid INTEGER,entity INTEGER,fk_soc INTEGER,version INTEGER,status TEXT,payload TEXT,allocation_version INTEGER,reversal_of INTEGER);
CREATE TABLE demo_cpo_account_allocation(fk_entry INTEGER,entity INTEGER,batch INTEGER,position INTEGER,fk_project INTEGER,fk_task INTEGER,original_minor TEXT,base_minor TEXT,rounding_minor TEXT);
CREATE TABLE demo_cpo_account_column(rowid INTEGER,entity INTEGER,fk_soc INTEGER,label TEXT,position INTEGER);
CREATE TABLE demo_cpo_task(rowid INTEGER,entity INTEGER,ref TEXT,title TEXT,status TEXT);
CREATE TABLE demo_cpo_board_card(entity INTEGER,fk_board INTEGER,fk_task INTEGER);
CREATE TABLE demo_cpo_project_board(entity INTEGER,fk_project INTEGER,fk_board INTEGER);
CREATE TABLE demo_cpo_account_finance_link(entity INTEGER,fk_soc INTEGER,fk_entry INTEGER,entry_version INTEGER,active_key TEXT,source_key TEXT);
INSERT INTO demo_societe(rowid,entity,nom) VALUES (7,1,'Sample Trading'),(8,1,'Other');
INSERT INTO demo_societe VALUES (9,1,'Synthetic supplier',1);
INSERT INTO demo_commande_fournisseur VALUES (5,1,9,31,'PO-DEMO',1,'USD');
INSERT INTO demo_projet VALUES (31,1,7,'P31','Sea freight'),(32,1,7,'P32','Air freight'),(33,1,8,'P33','Other');
INSERT INTO demo_commande VALUES (10,1,7,31,'SO-0010',1,'50000.00000000','',0),
(11,1,7,32,'SO-0011',3,'1500','CNY','10000.50'),(12,1,8,33,'Other',1,'50','',0),
(13,2,7,31,'Other entity',1,'50','',0),(14,1,7,31,'Draft',0,'50','',0),(15,1,7,31,'Cancelled',-1,'50','',0);
INSERT INTO demo_element_element(fk_source,sourcetype,fk_target,targettype) VALUES (10,'commande',100,'facture'),(10,'commande',100,'facture'),(11,'commande',101,'facture');
INSERT INTO demo_facture VALUES (100,1,7,31,'INV-100',1,0,'',NULL,0),(101,1,7,32,'INV-101',1,0,'CNY',NULL,0);
INSERT INTO demo_paiement_facture VALUES (20,71,100,'30000',NULL,'0'),(21,72,101,'150','CNY','1000.25');
INSERT INTO demo_paiement VALUES (71,1,'PAY-71','2026-12-10 12:00:00',1,91),(72,1,'PAY-72','2026-12-10 12:00:00',1,92);
INSERT INTO demo_bank VALUES (91,51,30000),(92,51,150);
INSERT INTO demo_bank_account(rowid,entity) VALUES (51,1);
INSERT INTO demo_cpo_account_finance_link VALUES (1,7,1,1,'payment:71','payment:71');
SQL);
        $this->entry(1, 'received', 30000);
        $this->entry(2, 'spent', 34000);
        $this->entry(3, 'received', 900, 'draft');
    }

    public function entry(int $id,string $direction,int $amount,string $status='posted'): void
    {
        $payload=['date'=>'2026-12-10','currency'=>'USD','amount'=>(string)$amount,'direction'=>$direction,
            'description'=>$direction==='received'?'Customer receipt':'Factory and shipping','reference'=>'REF-'.$id,
            'rate'=>'1','rate_date'=>'2026-12-10','rate_source'=>'USD','base_minor'=>(string)($amount*100),'kind'=>'movement'];
        $this->pdo->prepare('INSERT INTO demo_cpo_account_entry VALUES (?,1,7,1,?,?,1,NULL)')->execute([$id,$status,json_encode($payload)]);
        $this->pdo->prepare('INSERT INTO demo_cpo_account_allocation VALUES (?,1,1,1,31,NULL,?,?,0)')->execute([$id,$amount*100,$amount*100]);
    }
    public function close() {}
    public function query($sql){return $this->pdo->query($sql);}
    public function fetch_object($result){return $result->fetchObject();}
    public function escape($value){return str_replace("'", "''", $value);}
}

final class M146Actor
{
    public $id=47,$entity=1,$socid=0,$statut=1,$admin=0;
    public $denied=[];
    public function hasRight(...$keys){return !in_array(implode('.', $keys),$this->denied,true);}
}
function getDolGlobalInt($key){return $key==='BILL_ADD_PAYMENT_VALIDATION'?1:0;}
function isModEnabled($module){return true;}
$GLOBALS['conf']=(object)['entity'=>1,'currency'=>'USD','global'=>(object)['CPO_CUSTOMER_WORKSPACES_ENABLED'=>1,'CPO_ACCOUNT_STATEMENTS_ENABLED'=>1,'CPO_ACCOUNT_FINANCE_LINK_ENABLED'=>1]];
function m146_statement(M146Db $db,M146Actor $user,int $project=31): array
{
    $policy=new CustomerAccountPolicy($db,$user,1);
    $s=(new CustomerAccountService($db,$policy,1))->statement(7,$project);
    $s['cash_summary']=CustomerAccountSummary::fromStatement($s);
    $s['order_balances']=(new CustomerOrderBalance($db,$user,$GLOBALS['conf']))->forStatement($s,'2026-12-14');
    return $s;
}
