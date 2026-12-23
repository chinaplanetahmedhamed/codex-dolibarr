<?php
/** CLI-only fixture for exercising the real staff route with no ERP database or web login. */
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/m146_account.php';

$root = dirname(__DIR__, 3);
$module = $root.'/custom/chinaplanetoperations';
$locale = ($argv[1] ?? 'en') === 'ar' ? 'ar_SA' : 'en_US';
$case = $argv[2] ?? 'default';
$format = $argv[3] ?? '';
$db = new M146Db();
$user = new M146Actor();
$user->denied = ['chinaplanetoperations.account_edit','chinaplanetoperations.account_post','chinaplanetoperations.account_reallocate'];
if (in_array($case,['expense','unassigned'],true)) $user->denied = ['chinaplanetoperations.account_post'];
if (in_array($case,['finance','finance-approved'],true)) {
    $user->denied=[];
    $db->entry(4,'received',5000);
    $conf->global->CPCC_BOARD_CASH_CUSTOMER_ENABLED=1;
    if ($case==='finance-approved') {
        $db->pdo->exec("INSERT INTO demo_bank VALUES(98,51,5000);
            INSERT INTO demo_paiement VALUES(80,1,'QA-NATIVE','2026-12-10',1,98);
            INSERT INTO demo_paiement_facture VALUES(30,80,100,5000,NULL,0);
            INSERT INTO demo_cpo_account_finance_link VALUES(1,7,4,1,'payment:80','payment:80')");
    }
}
if ($case === 'denied') $user->denied[] = 'banque.lire';
if ($case === 'noexport') $user->denied[] = 'chinaplanetoperations.account_export';
if ($case === 'external') $user->socid = 7;
if ($case === 'review') $db->pdo->exec('DELETE FROM demo_cpo_account_finance_link');
if ($case === 'empty') $db->pdo->exec('DELETE FROM demo_commande');
if ($case === 'error') $db->pdo->exec('DROP TABLE demo_paiement_facture');
if ($case === 'paid') $db->entry(4, 'spent', 16000);
if ($case === 'next') {
    $db->entry(4, 'spent', 16000);
    $db->entry(5, 'received', 10000);
    $db->pdo->exec("INSERT INTO demo_bank VALUES(93,51,10000);
        INSERT INTO demo_paiement VALUES(73,1,'PAY-73','2026-12-10 12:00:00',1,93);
        INSERT INTO demo_paiement_facture VALUES (22,73,100,'10000','','0');
        INSERT INTO demo_cpo_account_finance_link VALUES(1,7,5,1,'payment:73','payment:73')");
}
$_GET = ['customer'=>7, 'project'=>in_array($case,['all','unassigned'],true)?0:31, 'format'=>$format];
function GETPOST($key,$type){return $_GET[$key] ?? '';}
function GETPOSTINT($key){return (int) ($_GET[$key] ?? 0);}
// This minimal ledger fixture intentionally omits the full invoice projection schema.
function dol_syslog($message,$level){
    if ($level !== LOG_ERR || !str_starts_with($message, 'Customer invoice summary unavailable (')) {
        throw new RuntimeException($message);
    }
}
function dol_now(){return 0;}
function dol_print_date($time,$format){return '2026-12-14';}
function newToken(){return '';}
function setEventMessages(...$args){}
function dol_buildpath($path,$type){return '/custom'.$path;}
function llxHeader($unused,$title){
    global $locale;
    $ar=$locale==='ar_SA';
    echo '<!doctype html><html lang="'.($ar?'ar':'en').'" dir="'.($ar?'rtl':'ltr').'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$title.'</title></head><body style="margin:0">';
}
function llxFooter(){echo '</body></html>';}
$langs = new class {
    public $defaultlang;
    public $strings = [];
    public function load($file){
        global $module;
        foreach (file($module.'/langs/'.$this->defaultlang.'/'.explode('@',$file)[0].'.lang',FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES) as $line){
            [$key,$value]=explode('=',$line,2);
            $this->strings[$key]=$value;
        }
    }
    public function transnoentitiesnoconv($key){return $this->strings[$key];}
};
$langs->defaultlang=$locale;
define('DOL_URL_ROOT','');
$tmp=sys_get_temp_dir().'/m146-'.bin2hex(random_bytes(10));
if (!mkdir($tmp,0700)) throw new RuntimeException('Cannot create isolated bootstrap');
file_put_contents($tmp.'/main.inc.php','<?php // Test session already initialized.');
register_shutdown_function(static function () use ($tmp) {unlink($tmp.'/main.inc.php');rmdir($tmp);});
$_SERVER['DOCUMENT_ROOT']=$tmp;
require $module.'/tasks/account.php';
