<?php
// Run the actual invoice route against synthetic records only. Never load a configured ERP.
if (PHP_SAPI !== 'cli') exit(1);
function invoiceCheck($ok, $label) {
    if (!$ok) throw new RuntimeException('M147 invoice: '.$label);
}
if ($argc === 1) {
    foreach (['staff','external','no-field','foreign','other-entity','draft','denied','currency','deposit'] as $case) {
        $lines = [];
        exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.$case, $lines, $status);
        $html = implode("\n", $lines);
        invoiceCheck(!$status, $case.' route failed');
        invoiceCheck(!str_contains($html, 'PRIVATE') && !str_contains($html, 'OTHER-REF'), $case.' nonpublic data');
        if (in_array($case, ['foreign','other-entity','draft','denied'], true)) {
            invoiceCheck(!str_contains($html,'Invoice Details') && (str_contains($html,'DENIED') || str_contains($html,'cannot access')), $case.' access');
            continue;
        }
        if ($case === 'deposit') {
            foreach (['50,000.00 USD','28,675.00 USD','21,325.00 USD','13,675.00 USD','5,000.00 USD','10,000.00 USD','Partially paid','cpcc-portal-shell'] as $value) {
                invoiceCheck(str_contains($html,$value), 'missing deposit value '.$value);
            }
            invoiceCheck(!str_contains($html,'78,675.00') && !str_contains($html,'TEST-PAY'), 'duplicate deposit');
            continue;
        }
        foreach (['TEST-INV','TEST-PROJECT','TEST-PAY','Partially paid','TEST-LINE','1,000.00 USD','240.00 USD','760.00 USD'] as $expected) {
            invoiceCheck(str_contains($html,$expected), $case.' missing '.$expected);
        }
        invoiceCheck(str_contains($html, 'public &lt;tag&gt;') === ($case !== 'no-field'), $case.' public comment');
        invoiceCheck(!str_contains($html,'public <tag>'), $case.' escaping');
        if ($case === 'external') invoiceCheck(!str_contains($html,'section_email') && str_contains($html,'cpcc-portal-shell'), 'customer controls');
        if ($case === 'currency') invoiceCheck(!str_contains($html, '7,100.00') && !str_contains($html, '1,704.00'), 'currency on lines and receipts');
    }
    echo "M147 invoice route: 9 passed\n";
    exit;
}

$case = $argv[1];
define('MAIN_DB_PREFIX','qa_');
define('DOL_DOCUMENT_ROOT',dirname(__DIR__,2));
define('DOL_URL_ROOT','');
$conf = (object)['entity'=>1, 'currency'=>$case === 'currency'?'CNY':'USD'];
$user = new class {
    public $id=12, $socid=0, $admin=0;
    public function hasRight(...$keys) {return $GLOBALS['case']!=='denied' && $keys===['chinaplanetcustomercenter','read'];}
};
if (in_array($case,['external','foreign','draft','other-entity','deposit'],true)) $user->socid=5;
function GETPOSTINT($key) {
    global $case;
    if ($key==='socid') return $GLOBALS['user']->socid ? 6 : 5;
    return ['foreign'=>9, 'other-entity'=>10, 'draft'=>11][$case] ?? 8;
}
function getEntity($key){return '1';}
function accessforbidden(){exit('DENIED');}
function dol_buildpath($path,$type){return $path;}
function dol_escape_htmltag($s){return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
function dol_print_date($time,$format){return gmdate('Y-m-d',$time);}
function newToken(){return "test-only";}
function llxHeader(...$args){}
function llxFooter(){}
function cpcc_admin_shell_open(...$args){}
function cpcc_admin_shell_close(){}
$db = new class {
    public $pdo;
    function __construct() {$this->pdo = new PDO('sqlite::memory:');}
    function escape($v){return str_replace("'", "''", $v);}
    function jdate($s){return strtotime($s);}
    function query($sql) {
        invoiceCheck(str_starts_with($sql,'SELECT '), 'expected read');
        return new ArrayIterator($this->pdo->query($sql)->fetchAll(PDO::FETCH_OBJ));
    }
    function num_rows($r){return count($r);}
    function fetch_object($r){$v=$r->current();$r->next();return $v;}
};
$db->pdo->sqliteCreateFunction('DATABASE',fn()=>'qa');
$db->pdo->exec(<<<'SQL'
ATTACH DATABASE ':memory:' AS information_schema;
CREATE TABLE information_schema.COLUMNS (TABLE_SCHEMA,TABLE_NAME,COLUMN_NAME);
CREATE TABLE qa_societe(rowid,entity,status,client);
INSERT INTO qa_societe VALUES(5,1,1,1);
CREATE TABLE qa_projet(rowid,entity,fk_soc,ref,title);
INSERT INTO qa_projet VALUES(3,1,5,'TEST-PROJECT','QA');
CREATE TABLE qa_facture(rowid,ref,entity,fk_soc,fk_statut,type,paye,ref_client,datef,date_lim_reglement,fk_projet,multicurrency_code,total_ttc,multicurrency_total_ttc,total_ht,total_tva,multicurrency_total_ht,multicurrency_total_tva,note_public);
INSERT INTO qa_facture VALUES(8,'TEST-INV',1,5,1,0,0,'','2026-01-01','2026-01-02',3,'',1000,1000,1000,0,1000,0,'');
INSERT INTO qa_facture(rowid,ref,entity,fk_soc,fk_statut,type) VALUES(9,'OTHER-REF',1,6,1,0),(10,'OTHER-REF',2,5,1,0),(11,'OTHER-REF',1,5,0,0);
CREATE TABLE qa_paiement(rowid,ref,datep,num_paiement,entity,statut,note);
INSERT INTO qa_paiement VALUES(4,'TEST-PAY','2026-01-01','',1,1,'PRIVATE');
CREATE TABLE qa_paiement_facture(fk_paiement,fk_facture,amount,multicurrency_amount);
INSERT INTO qa_paiement_facture VALUES(4,8,240,240);
CREATE TABLE qa_societe_remise_except(rowid,entity,fk_soc,fk_facture,fk_facture_line,fk_facture_source,amount_ttc,multicurrency_amount_ttc,multicurrency_code);
CREATE TABLE qa_c_units(rowid,short_label,label,code);
CREATE TABLE qa_facturedet(rowid,fk_facture,description,label,product_type,qty,subprice,remise_percent,tva_tx,total_ht,total_tva,multicurrency_subprice,multicurrency_total_ht,multicurrency_total_tva,fk_unit,rang);
INSERT INTO qa_facturedet VALUES(15,8,'TEST-LINE','',0,1,1000,0,0,1000,0,1000,1000,0,NULL,1);
CREATE TABLE qa_element_element(fk_source,sourcetype,targettype,fk_target);
CREATE TABLE qa_commande(rowid,ref,entity,fk_soc);
SQL);
if ($case!=='no-field') {
    $db->pdo->exec("INSERT INTO information_schema.COLUMNS VALUES('qa','qa_paiement_extrafields','cpcc_public_note');
        CREATE TABLE qa_paiement_extrafields(fk_object,cpcc_public_note);
        INSERT INTO qa_paiement_extrafields VALUES(4,'public <tag>');");
}
if ($case==='currency') {
    $db->pdo->exec("UPDATE qa_facture SET multicurrency_code='USD',total_ttc=7100,total_ht=7100 WHERE rowid=8;
        UPDATE qa_facturedet SET subprice=7100,total_ht=7100;
        UPDATE qa_paiement_facture SET amount=1704;");
}
if ($case === 'deposit') {
    $db->pdo->exec("DELETE FROM qa_paiement_facture;
        UPDATE qa_facture SET total_ttc=50000,total_ht=50000,multicurrency_code='USD',
            multicurrency_total_ttc=50000,multicurrency_total_ht=50000 WHERE rowid=8;
        UPDATE qa_facturedet SET subprice=50000,total_ht=50000,multicurrency_subprice=50000,multicurrency_total_ht=50000;
        INSERT INTO qa_facture(rowid,ref,entity,fk_soc,fk_statut,type) VALUES (12,'TEST-DEPOSIT',1,5,2,3);
        INSERT INTO qa_societe_remise_except VALUES (1,1,5,8,NULL,12,5000,0,'USD'),
            (2,1,5,8,NULL,12,10000,0,'USD'),(3,1,5,8,NULL,12,13675,0,'USD');");
}
$db->pdo->exec('PRAGMA query_only=ON');
// Use Dolibarr's document-root lookup with a private, inert CLI bootstrap.
$module=DOL_DOCUMENT_ROOT.'/custom/chinaplanetcustomercenter';
$sandbox = sys_get_temp_dir().'/m147-invoice-'.bin2hex(random_bytes(12));
invoiceCheck(mkdir($sandbox,0700), 'test bootstrap directory');
register_shutdown_function(static function () use ($sandbox) {
    if (is_file($sandbox.'/main.inc.php')) unlink($sandbox.'/main.inc.php');
    rmdir($sandbox);
});
invoiceCheck(file_put_contents($sandbox.'/main.inc.php','<?php return 1;') !== false, 'test bootstrap');
$_SERVER['DOCUMENT_ROOT']=$sandbox;
require $module.'/invoice.php';
