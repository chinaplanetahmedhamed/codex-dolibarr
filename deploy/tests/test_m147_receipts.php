<?php
// CLI-only read model. Never load Dolibarr or write a financial transaction.
if (PHP_SAPI!=='cli') exit;
if(isset($argv[1])){
    $case=$argv[1];
    require __DIR__.'/fixtures/m146_account.php';
    $user=new M146Actor();
    if($case==='external')$user->socid=7;
    if($case==='limited')$user->denied=['facture.paiement'];
    if($case==='denied')$user->denied=['chinaplanetcustomercenter.financial_write','chinaplanetcustomercenter.financial_read'];
    if($case==='readonly')$user->denied=['chinaplanetcustomercenter.financial_write','chinaplanetcustomercenter.write'];
    $_SERVER['REQUEST_METHOD']='GET';
    $langs=(object)['defaultlang'=>'en_US'];
    function GETPOST($key,$type){global $case;return $key==='view'&&$case==='tools'?'tools':'';}
    function GETPOSTINT($key){global $case;return $key==='socid'&&$case!=='list'?7:0;}
    function accessforbidden(...$args){exit('DENIED');}
    function dol_buildpath($path,$type){return $path;}
    function dol_escape_htmltag($s){return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
    function llxHeader(...$args){}
    function llxFooter(){}
    function newToken(){return 'fixture';}
    function cpcc_admin_shell_open(...$args){}
    function cpcc_admin_shell_close(){}
    function cpcc_admin_shell_asset($p){return $p;}
    function getDolGlobalString($key){return '';}
    $db=new class {
        function query($sql){
            if(!preg_match('/^(SELECT|SHOW) /i',trim($sql)))throw new Exception('Unexpected mutation');
            if(str_starts_with($sql,'SHOW'))return new ArrayIterator([true]);
            if(str_contains($sql,'SELECT rowid,nom FROM demo_societe'))return new ArrayIterator([(object)['rowid'=>7,'nom'=>'Sample']]);
            return new ArrayIterator([]);
        }
        function escape($val){return $val;}
        function fetch_object($r){$v=$r->current();$r->next();return $v;}
        function num_rows($r){return count($r);}
        function close(){}
    };
    $dir=dirname(__DIR__,2).'/custom/chinaplanetcustomercenter/admin';
    $code=file_get_contents($dir.'/managed_funds.php');
    $code=str_replace(["require_once __DIR__.'/../lib/main.lib.php';","require_once __DIR__.'/../lib/admin_shell.lib.php';"],'',$code);
    $code=str_replace(['__DIR__',"header('Location: '.\$destination,true,302);"],[var_export($dir,true),'echo $destination;'],$code);
    eval(substr($code,5));
    exit;
}
function receiptView($case){
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($case),$lines,$code);
    if($code)throw new RuntimeException('Render failed '.$case);
    return implode("\n",$lines);
}
foreach(['denied','external'] as $case)if(receiptView($case)!=='DENIED')throw new RuntimeException($case);
foreach(['list'=>'#clients','staff'=>'?view=account&socid=7#receive','limited'=>'?view=account&socid=7'] as $case=>$suffix){
    if(receiptView($case)!=='/chinaplanetcustomercenter/admin/financial_portfolio.php'.$suffix)throw new RuntimeException($case);
}
$html=receiptView('tools');
foreach(['create_native_deposit','post_native_receipt','create_pending','confirm_receipt','reserve','settle'] as $action){
    if(substr_count($html,'value="'.$action.'"')!==1)throw new RuntimeException('Task missing '.$action);
}
if(substr_count($html,'<details')<4 || str_contains(receiptView('readonly'),'method="post"'))throw new RuntimeException('Read scope');
echo "M147 receipt navigation passed\n";
