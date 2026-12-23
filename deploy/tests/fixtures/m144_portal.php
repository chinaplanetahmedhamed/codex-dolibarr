<?php
/** Isolated browser/SQL fixture. Never bootstrap a real ERP or read configuration. */
if (PHP_SAPI !== 'cli' && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) { http_response_code(403); exit; }
$m144Repo = dirname(__DIR__, 3);
if (!defined('MAIN_DB_PREFIX')) define('MAIN_DB_PREFIX', 'test_');
if (!defined('DOL_DOCUMENT_ROOT')) define('DOL_DOCUMENT_ROOT', $m144Repo.'/htdocs');
if (!defined('DOL_LOG_ERR')) define('DOL_LOG_ERR', 3);
if (!defined('DOL_URL_ROOT')) define('DOL_URL_ROOT', '');
function newToken() { return 'synthetic-only'; }
function dol_buildpath($path, $type = 1) { return strpos($path, '/custom/') === 0 ? $path : '/custom'.$path; }
function dol_escape_htmltag($text) { return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8'); }
function dol_syslog($message, $level = 0) {}
function accessforbidden() { throw new RuntimeException('Access denied', 403); }
function GETPOST($key, $filter = '') { return $_GET[$key] ?? ''; }
function GETPOSTINT($key) { return (int)($_GET[$key] ?? 0); }
function getDolGlobalInt($key) { return 0; }
function getDolGlobalString($key) { return ''; }
function getEntity($name) { return '1'; }
function dol_print_date($value, $format = '') { return is_numeric($value) ? date('Y-m-d', (int)$value) : substr((string)$value, 0, 10); }
function llxHeader(...$args) { echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><style>body{font:15px Arial,Tahoma,sans-serif;margin:0;background:#fff}a{color:#12657b}</style><link rel="stylesheet" href="/custom/chinaplanetcustomercenter/css/customer_dashboard.css"><link rel="stylesheet" href="/custom/chinaplanetcustomercenter/css/customer_home.css"></head><body>'; }
function llxFooter() { echo '</body></html>'; }
class M144Lang {
    public $defaultlang;
    private $labels;
    public function __construct($repo) {
        $this->defaultlang = in_array($_GET['lang'] ?? '', ['ar','ar_SA'], true) ? 'ar_SA' : 'en_US';
        $this->labels = parse_ini_file($repo.'/custom/chinaplanetcustomercenter/langs/'.$this->defaultlang.'/chinaplanetcustomercenter.lang', false, INI_SCANNER_RAW);
    }
    public function load($key) {}
    public function trans($key, ...$args) {
        if ($key === 'DIRECTION') return $this->defaultlang === 'ar_SA' ? 'rtl' : 'ltr';
        $text = $this->labels[$key] ?? $key;
        return sprintf($text, ...array_pad($args, 4, '')); // Dolibarr uses printf placeholders.
    }
}
class M144DB {
    public $pdo;
    public $fail = '';
    public function __construct() {
        $this->pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec("CREATE TABLE test_projet(rowid INT,entity INT,fk_soc INT,ref TEXT,title TEXT,fk_statut INT,datec TEXT);
          INSERT INTO test_projet VALUES(10,1,7,'DEMO-10','40HQ project',1,'2026-12-01'),(11,1,8,'PRIVATE','Other customer',1,'2026-12-01'),(12,2,7,'PRIVATE','Other entity',1,'2026-12-01'),(13,1,7,'OLD','Completed project',2,'2026-12-01');
          INSERT INTO test_projet VALUES(14,1,7,'EMPTY','Empty own project',0,'2026-12-01');
          CREATE TABLE test_chinaplanetlogistics(rowid INT,entity INT,fk_soc INT,fk_project INT,ref TEXT,container_no TEXT,bl_no TEXT,date_eta TEXT,date_ata TEXT,freetime_end TEXT,fk_statut INT,customer_visible INT);
          INSERT INTO test_chinaplanetlogistics VALUES(1,1,7,10,'DEMO-SHIP','DEMO1234567','DEMO-BL','2026-12-22',NULL,NULL,2,1),(2,1,7,10,'PRIVATE','HIDDEN','X','2026-12-22',NULL,NULL,2,0),(3,1,8,11,'PRIVATE','FOREIGN','X','2026-12-22',NULL,NULL,2,1),(4,2,7,12,'PRIVATE','ENTITY','X','2026-12-22',NULL,NULL,2,1),(5,1,7,10,'CLOSED','OLD','X','2026-12-22',NULL,NULL,7,1);
          CREATE TABLE test_commande(entity INT,fk_soc INT,fk_statut INT);
          CREATE TABLE test_facture(rowid INT,entity INT,fk_soc INT,fk_statut INT,ref TEXT,ref_client TEXT,datef TEXT,date_lim_reglement TEXT,fk_projet INT,multicurrency_code TEXT,total_ttc REAL,multicurrency_total_ttc REAL,type INT,paye INT);
          INSERT INTO test_facture VALUES(1,1,7,1,'OTHER-INVOICE','','2026-12-01','2026-12-10',13,'CNY',8000,8000,0,0);
          CREATE TABLE test_paiement(rowid INT,entity INT,statut INT,datep TEXT,ref TEXT,num_paiement TEXT,fk_bank INT);
          CREATE TABLE test_cpcc_project_charge(rowid INT,entity INT,fk_soc INT,status INT,customer_visible INT,fk_project INT,charge_date TEXT,category TEXT,label TEXT,supplier_label TEXT,amount REAL,currency_code TEXT,reference TEXT,source_type TEXT,source_id INT);
          CREATE TABLE test_bank(rowid INT,fk_account INT);
          CREATE TABLE test_bank_account(rowid INT,entity INT,ref TEXT);
          CREATE TABLE test_paiement_facture(fk_paiement INT,fk_facture INT,multicurrency_code TEXT,multicurrency_amount REAL,amount REAL);
          CREATE TABLE test_societe_remise_except(rowid INT,entity INT,fk_soc INT,datec TEXT,fk_facture INT,fk_facture_line INT,fk_facture_source INT,amount_ttc REAL,multicurrency_amount_ttc REAL,multicurrency_code TEXT);
          CREATE TABLE test_facturedet(rowid INT,fk_facture INT);
          CREATE TABLE test_propal(entity INT,fk_soc INT,fk_statut INT);
          CREATE TABLE test_cpo_operation(entity INT,fk_soc INT,status INT,customer_visible INT);
          CREATE TABLE test_cpcc_financial_entry(rowid INT,entity INT,fk_soc INT,status INT,customer_visible INT,entry_date TEXT,entry_type TEXT,direction TEXT,description TEXT,amount REAL,currency_code TEXT,reference TEXT,bank_label TEXT,fk_project INT,fk_charge INT,allocated_amount REAL,allocated_currency TEXT,exchange_rate REAL,transfer_group TEXT,proof_ecm_id INT);
          INSERT INTO test_cpcc_financial_entry VALUES(1,1,7,1,1,'2026-12-02','customer_receipt','C','Published project receipt',100,'USD','DEMO','','10',0,NULL,'',NULL,'',0),(2,1,7,1,1,'2026-12-03','shipping','D','Published other-project cost',25,'USD','OTHER','',13,0,NULL,'',NULL,'',0),(3,1,7,1,0,'2026-12-03','shipping','D','PRIVATE HIDDEN',999,'USD','SECRET','',10,0,NULL,'',NULL,'',0);
          ALTER TABLE test_cpcc_financial_entry ADD COLUMN source_type TEXT;
          ALTER TABLE test_cpcc_financial_entry ADD COLUMN source_id INT;
          CREATE TABLE test_cpo_account_entry(rowid INT,entity INT,fk_soc INT,payload TEXT,status TEXT,version INT,allocation_version INT,reversal_of INT);
          CREATE TABLE test_cpo_account_allocation(entity INT,fk_entry INT,batch INT,fk_project INT,fk_task INT,original_minor TEXT,base_minor TEXT,position INT);
          CREATE TABLE test_cpo_account_finance_link(entity INT,fk_soc INT,fk_entry INT,source_key TEXT,active_key TEXT,entry_version INT);");
        foreach ([1=>['received','USD','400.00','40000'], 2=>['spent','CNY','70.00','1000'], 3=>['spent','USD','200.00','20000']] as $id=>$data) {
            [$direction,$currency,$amount,$base] = $data;
            $payload = json_encode(['direction'=>$direction,'kind'=>'movement','currency'=>$currency,'amount'=>$amount,'date'=>'2026-12-03','base_minor'=>$base,'rate'=>'0.14285714','rate_date'=>'2026-12-03','description'=>'PRIVATE source']);
            $this->pdo->prepare('INSERT INTO test_cpo_account_entry VALUES (?,1,7,?,\'posted\',1,1,NULL)')->execute([$id,$payload]);
            $this->pdo->prepare('INSERT INTO test_cpo_account_allocation VALUES (1,?,1,10,0,?,?,1)')->execute([$id,(string)(int)round((float)$amount*100),$base]);
            if ($id < 3) $this->pdo->exec("INSERT INTO test_cpo_account_finance_link VALUES(1,7,$id,'proof:DEMO-$id','proof:DEMO-$id',1)");
        }
    }
    public function query($sql) {
        if ($this->fail && strpos($sql, $this->fail) !== false) return false;
        if (preg_match("/SHOW TABLES LIKE '([^']+)'/i", $sql, $match)) return $this->pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='".$this->escape($match[1])."'");
        if (!preg_match('/^\s*SELECT\b/i', $sql)) throw new LogicException('Read-only fixture rejected write');
        try { return $this->pdo->query($sql); } catch (PDOException $error) { throw $error; }
    }
    public function fetch_object($result) { return $result->fetch(PDO::FETCH_OBJ); }
    public function num_rows($result) { return count($result->fetchAll()); }
    public function escape($value) { return str_replace("'", "''", $value); }
    public function jdate($value) { return strtotime($value); }
}
require_once $m144Repo.'/custom/chinaplanetcustomercenter/lib/portal.lib.php';
require_once $m144Repo.'/custom/chinaplanetcustomercenter/lib/financial.lib.php';
require_once $m144Repo.'/custom/chinaplanetlogistics/lib/chinaplanetlogistics.lib.php';
$conf = (object)['entity'=>1,'currency'=>'USD','global'=>(object)['CPO_ACCOUNT_STATEMENTS_ENABLED'=>1,'CPO_ACCOUNT_FINANCE_LINK_ENABLED'=>1,'CPCC_BOARD_CASH_CUSTOMER_ENABLED'=>($_GET['published'] ?? '') === '1' ? 1 : 0]];
$user = new class { public $id=70; public $socid=7; public $admin=0; public function hasRight(...$keys) { return true; } };
$db = new M144DB();
$langs = new M144Lang($m144Repo);
