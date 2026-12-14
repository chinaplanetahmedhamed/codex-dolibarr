<?php
if (!isset($_SERVER['QUERY_STRING'])) $_SERVER['QUERY_STRING']='';
require_once __DIR__.'/../lib/main.lib.php';
require_once __DIR__.'/../lib/admin_shell.lib.php';
require_once __DIR__.'/../lib/financial.lib.php';
require_once __DIR__.'/../lib/finance_center.lib.php';

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
$entity=(int)$conf->entity;
if (!cpfc_allowed($user,$entity)) accessforbidden();
if (!cpcc_financial_schema_ready($db)) accessforbidden('Financial tables are not installed.');

$today=dol_print_date(dol_now(),'%Y-%m-%d');
$asOf=cpfc_date((string)GETPOST('asof','alphanohtml'),$today);
$currency=cpcc_financial_currency($conf->currency ?? 'USD');
$arabic=strpos((string)$langs->defaultlang,'ar')===0;
$base=DOL_DOCUMENT_ROOT.'/custom/';
$right=static function (...$keys) use ($user) { return !empty($user->admin) || $user->hasRight(...$keys); };
$links=['balance'=>'/chinaplanetcustomercenter/balance.php','customers'=>'/chinaplanetcustomercenter/board.php'];
if ($right('chinaplanetcustomercenter','financial_read') || $right('chinaplanetcustomercenter','financial_write')) {
    if (cpcc_managed_funds_schema_ready($db)) $links['funds']='/chinaplanetcustomercenter/admin/managed_funds.php';
}
if (isModEnabled('invoice') && $right('facture','lire')) {
    $links['receipts']='/compta/paiement/list.php';
    $links['invoices']='/compta/facture/list.php';
    if (cpfc_account_allowed($user,$entity)) {
        $links['account']='/chinaplanetcustomercenter/admin/financial_portfolio.php';
        $links['invoice']='/chinaplanetcustomercenter/invoice.php';
        if ($right('facture','paiement') && $right('chinaplanetcustomercenter','financial_write')) {
            $links['collect']='/compta/facture/card.php';
        }
    }
}
if ((isModEnabled('supplier_invoice') || isModEnabled('supplier')) &&
    (getDolGlobalString('MAIN_USE_NEW_SUPPLIERMOD') ? $right('supplier_invoice','lire') : $right('fournisseur','facture','lire'))) {
    $links['bills']='/fourn/facture/list.php';
}
if (isModEnabled('chinaplanetlogistics') && ($right('chinaplanetlogistics','read') || $right('chinaplanetcustomercenter','read'))) {
    $links['shipping']='/chinaplanetlogistics/list.php';
}
if (isModEnabled('chinaplanetofficeexpenses') && is_file($base.'chinaplanetofficeexpenses/class/OfficeExpenseModuleAccess.php')) {
    require_once $base.'chinaplanetofficeexpenses/class/OfficeExpenseModuleAccess.php';
    if (OfficeExpenseModuleAccess::allows($user,$conf)) $links['office']='/chinaplanetofficeexpenses/index.php';
}

// Limit customer data to the active entity and the native third-party scope.
$scope='1=0';
if ($right('societe','lire')) {
    $scope='s.entity='.$entity;
    if (!$right('societe','client','voir')) {
        $scope.=' AND EXISTS (SELECT 1 FROM '.MAIN_DB_PREFIX.'societe_commerciaux sc WHERE sc.fk_soc=s.rowid AND sc.fk_user='.(int)$user->id.')';
    }
}
$workspaces=[];
if (isModEnabled('chinaplanetoperations')) {
    require_once $base.'chinaplanetoperations/class/InternalTaskAuthorizationService.class.php';
    $workspaceService=new InternalTaskWorkspaceService($db,$user,$entity);
    $scope=$workspaceService->customerSql('s');
    if (InternalTaskBoardPolicy::enabled() && (new InternalTaskAuthorizationService($db,$user,$entity))->canOpenBoard()) {
        $links['boards']='/chinaplanetoperations/tasks/boards.php';
        if (InternalTaskWorkspaceService::enabled()) {
            try {
                $workspaces=array_map('intval',array_column($workspaceService->customers()['customers'],'rowid'));
            } catch (Throwable $e) { dol_syslog('Finance Center workspace links unavailable',LOG_ERR); }
        }
        if (!empty($conf->global->CPO_SUPPLIER_WORKSPACES_ENABLED)) {
            require_once $base.'chinaplanetoperations/class/SupplierWorkspaceService.class.php';
            if ((new SupplierWorkspaceService($db,$user,$entity))->canBrowse()) $links['suppliers']=$links['boards'];
        }
    }
    if (!empty($conf->global->CPO_ACCOUNT_STATEMENTS_ENABLED) && $right('chinaplanetoperations','account_read')) {
        $links['statement']='/chinaplanetoperations/tasks/account.php';
        if ($right('chinaplanetoperations','account_edit')) $links['expense']=$links['statement'];
        if (!empty($conf->global->CPO_ACCOUNT_FINANCE_LINK_ENABLED)) $links['review']=$links['balance'];
    }
}

$bank=$portfolio=$account=null;
$accountView=GETPOST('view','alpha')==='account';
if ($accountView) {
    $requestedId=GETPOSTINT('socid');
    if (empty($links['account']) || $requestedId<=0) accessforbidden();
    $asOf=$today;
    try { $account=cpfc_account($db,$user,$conf,$scope,$requestedId,$today); }
    catch (Throwable $e) { $account=false; dol_syslog('Finance Center statement unavailable',LOG_ERR); }
    if ($account===null) accessforbidden();
    $workspaces=array_values(array_intersect($workspaces,[$requestedId]));
} else {
    try { $portfolio=cpfc_customers($db,$scope,$currency,$asOf); }
    catch (Throwable $e) { dol_syslog('Finance Center customer data unavailable',LOG_ERR); }
}
if (cpfc_bank_allowed($user,$entity,isModEnabled('bank'))) {
    $links['bank']='/compta/bank/list.php';
    $links['lines']='/compta/bank/bankentries_list.php';
    $links['line']='/compta/bank/line.php';
    try { if (!$accountView) $bank=array_values(cpfc_bank($db,$entity,$asOf,$currency)); }
    catch (Throwable $e) { $bank=false; dol_syslog('Finance Center bank data unavailable',LOG_ERR); }
}

foreach ($links as $key=>$path) $links[$key]=dol_buildpath($path,1);
$model=['ar'=>$arabic,'today'=>$today,'asof'=>$asOf,'currency'=>$currency,'links'=>$links,
    'bank'=>$bank,'portfolio'=>$portfolio,'account'=>$account,'workspaces'=>$workspaces,
    'actor'=>(int)$user->id,'entity'=>$entity];
$json=json_encode($model,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
if (GETPOST('format','alpha')==='snapshot') {
    header('Content-Type: application/json; charset=utf-8');
    echo $json;
    $db->close();
    exit;
}
$conf->dol_hide_leftmenu=1;
$asset='/custom/chinaplanetcustomercenter/';
llxHeader('',$arabic?'المركز المالي':'Financial Center','','',0,0,[],[cpcc_admin_shell_asset($asset.'css/finance_center.css')]);
?>
<div class="cpad-finance-portfolio-theme">
<main id="cpfc" lang="<?= $arabic?'ar':'en' ?>" dir="<?= $arabic?'rtl':'ltr' ?>">
    <div class="fc-loading" role="status"><?= $arabic?'جارٍ تحميل المركز المالي…':'Loading Financial Center…' ?></div>
    <noscript><a class="cpad-primary-action" href="<?= dol_escape_htmltag($links['boards'] ?? $links['customers']) ?>"><?= $arabic?'العملاء والمشروعات':'Customers & projects' ?></a></noscript>
</main>
</div>
<script type="application/json" id="cpfc-data"><?= $json ?></script>
<script defer src="<?= dol_escape_htmltag(dol_buildpath('/chinaplanetcustomercenter/js/finance_center.js',1).'?v='.substr(hash_file('sha256',__DIR__.'/../js/finance_center.js'),0,16)) ?>"></script>
<?php
llxFooter();
$db->close();
