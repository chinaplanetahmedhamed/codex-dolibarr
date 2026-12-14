<?php
// Render the staff finance endpoint against synthetic, read-only data.
if (PHP_SAPI!=='cli') exit;
if (isset($argv[1])) {
    $case=$argv[1];
    require __DIR__.'/fixtures/m146_account.php';
    $dir=dirname(__DIR__,2).'/custom/chinaplanetcustomercenter';
    $db=new class {
        public $pdo;
        function __construct(){
            $this->pdo=(new M146Db())->pdo;
            $this->pdo->exec("ALTER TABLE demo_societe ADD status DEFAULT 1;
                ALTER TABLE demo_societe ADD client DEFAULT 1;
                CREATE TABLE demo_cpcc_project_charge(rowid,label,reference,currency_code,amount,entity,fk_soc,status,fk_project);
                INSERT INTO demo_cpcc_project_charge VALUES(27,'freight','QA','USD',45,1,7,1,31);
                CREATE TABLE demo_chinaplanetlogistics(rowid,ref,fk_project,entity,fk_soc);
                CREATE TABLE demo_cpo_operation(rowid,ref,fk_project,entity,fk_soc);
                ALTER TABLE demo_facture ADD multicurrency_total_ttc DEFAULT 0;
                ALTER TABLE demo_facture ADD total_ttc DEFAULT 100;");
        }
        function query($sql){
            if(str_starts_with($sql,'SHOW TABLES'))return $this->pdo->query('SELECT 1');
            if(!str_starts_with($sql,'SELECT '))throw new Exception('Unexpected write');
            return $this->pdo->query($sql);
        }
        function fetch_object($r){return $r->fetchObject();}
        function num_rows($r){return count($r->fetchAll());}
        function escape($s){return $s;}
    };
    $user=new M146Actor();
    if($case==='external')$user->socid=7;
    if($case==='noedit')$user->denied=['chinaplanetcustomercenter.write'];
    if($case==='noread')$user->denied=['chinaplanetoperations.account_read'];
    $args=['socid'=>7,'projectid'=>$case==='wrong'?33:31,'tool'=>$case,'action'=>''];
    if(in_array($case,['legacy','stale','unscoped'],true))$args['tool']='';
    if($case==='unscoped')$args['socid']=0;
    if(in_array($case,['wrong','noedit','noread','external','badpost'],true))$args['tool']='fx';
    if($case==='unlinked')$args+=['entry_type'=>'shipping'];
    if($case==='unlinked')$args['tool']='settlement';
    $_SERVER['REQUEST_METHOD']=in_array($case,['stale','badpost','unlinked'],true)?'POST':'GET';
    if($_SERVER['REQUEST_METHOD']==='POST')$args['action']='addentry';
    function GETPOST($k,$t){global $args;return $args[$k]??'';}
    function GETPOSTINT($k){global $args;return (int)($args[$k]??0);}
    function dol_buildpath($path,$type){return $path;}
    function accessforbidden(...$a){exit('DENIED');}
    function dol_print_date(...$a){return '2026-12-14';}
    function dol_now(){return 0;}
    function dol_escape_htmltag($s){return htmlspecialchars($s,ENT_QUOTES,'UTF-8');}
    function llxHeader(...$a){}
    function llxFooter(){}
    function newToken(){return 'synthetic';}
    function cpcc_admin_shell_open(...$args){}
    function cpcc_admin_shell_close(){}
    function cpcc_admin_shell_asset($p){return $p;}
    class Form {static function selectarray($k,...$args){return '<select name="'.$k.'"></select>';}}
    $code=file_get_contents($dir.'/admin/financial.php');
    foreach(["require_once __DIR__.'/../lib/main.lib.php';","require_once __DIR__.'/../lib/admin_shell.lib.php';",
        "require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';"] as $line)$code=str_replace($line,'',$code);
    $code=str_replace(['__DIR__',"header('Location: '.\$board,true,302);"],[var_export($dir.'/admin',true),'echo $board;'],$code);
    eval(substr($code,5));
    exit;
}
function renderTool($case){
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.escapeshellarg($case),$lines,$exit);
    if($exit)throw new RuntimeException('Rendering failed '.$case);
    return implode("\n",$lines);
}
foreach(['external','wrong','noedit','noread','stale','badpost','unlinked','unknown'] as $case){
    if(renderTool($case)!=='DENIED')throw new RuntimeException('Unexpected access '.$case);
}
if(!str_ends_with(renderTool('legacy'),'/tasks/account.php?customer=7&project=31') ||
   !str_ends_with(renderTool('unscoped'),'/admin/financial_portfolio.php#clients'))throw new RuntimeException('Bookmark scope');
foreach(['fx'=>'addfx','opening'=>'addentry','settlement'=>'addentry','commitment'=>'addcharge'] as $case=>$action){
    $html=renderTool($case);
    if(substr_count($html,'<form')!==1 || !str_contains($html,'value="'.$action.'"') || !str_contains($html,'name="token"') ||
        str_contains($html,'Finance Allocation Center') || str_contains($html,'name="chargeid"')!==($case==='settlement'))throw new RuntimeException('Unexpected form '.$case);
}
echo "M147 tools passed\n";
