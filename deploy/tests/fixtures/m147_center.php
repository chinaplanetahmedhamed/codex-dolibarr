<?php
// Synthetic controller render. Never bootstrap a real Dolibarr installation or connect to a database.
if (PHP_SAPI!=='cli') exit;
$dir=dirname(__DIR__,3);
$_SERVER['DOCUMENT_ROOT']=__DIR__;
define('DOL_DOCUMENT_ROOT',$dir);
define('MAIN_DB_PREFIX','fixture_');
$mode=$argv[1]??'staff';
$conf=(object)['entity'=>1,'currency'=>'USD','global'=>(object)['CPO_ACCOUNT_STATEMENTS_ENABLED'=>1,'CPO_BOARDS_ENABLED'=>1,
    'CPO_CUSTOMER_WORKSPACES_ENABLED'=>1,'CPO_SUPPLIER_WORKSPACES_ENABLED'=>1,'CPO_ACCOUNT_FINANCE_LINK_ENABLED'=>1],
    'chinaplanetofficeexpenses'=>(object)['enabled'=>true]];
$langs=(object)['defaultlang'=>'ar_SA'];
$user=new class {
    public $id=5,$status=1,$statut=1,$admin=1,$entity=1,$socid=0;
    function hasRight(...$keys){return implode('.',$keys)==='chinaplanetcustomercenter.write';}
};
if ($mode==='external')$user->socid=66;
if ($mode==='limited'||$mode==='blocked')$user->admin=0;
if ($mode==='entity')$user->entity=3;
$db=new class {
    function query($sql){return new ArrayIterator($this->rows($sql));}
    function rows($sql){
        if(!preg_match('/^(SELECT|SHOW) /i',$sql))throw new Exception('Unexpected write');
        if(str_contains($sql,'fixture_user WHERE'))return [(object)['rowid'=>5,'entity'=>1,'admin'=>1]];
        if(str_starts_with($sql,'SHOW'))return [true];
        if(preg_match('/FROM fixture_societe s\s+WHERE /',$sql) && str_contains($sql,'s.entity=1') && !str_contains($sql,'s.rowid=999'))return [(object)['rowid'=>7,'nom'=>'QA </script><img>','status'=>1,'client'=>1]];
        return [];
    }
    function escape($s){return $s;}
    function num_rows($r){return count($r);}
    function fetch_object($r){$row=$r->current();$r->next();return $row;}
    function plimit($n){return ' LIMIT '.$n;}
    function close(){}
};
function dol_syslog(...$args){throw new RuntimeException($args[0]);}
function accessforbidden(...$args){exit('DENIED');}
function dol_print_date(...$args){return '2026-12-14';}
function dol_now(){return time();}
function GETPOSTINT($key){global $mode;return $mode==='unknown'?999:7;}
function GETPOST($key,$type){
    global $mode;
    if($key==='view' && in_array($mode,['account','blocked','unknown'],true))return 'account';
    return in_array($mode,['snapshot','account','blocked','unknown'],true)&&$key==='format'?'snapshot':'';
}
function getDolGlobalString($key){return '';}
function getDolGlobalInt($key){return 0;}
function isModEnabled($key){return true;}
function dol_buildpath($path,$type){return $path;}
function dol_escape_htmltag($s){return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
function llxHeader(...$args){}
function llxFooter(){}
$module=$dir.'/custom/chinaplanetcustomercenter/';
$code=file_get_contents($module.'admin/financial_portfolio.php');
$stub="require_once __DIR__.'/../lib/main.lib.php';";
if(substr_count($code,$stub)!==1)throw new RuntimeException('Unexpected bootstrap');
$code=str_replace([$stub,'__DIR__'],['',var_export($module.'admin',true)],$code);
eval(substr($code,5));
