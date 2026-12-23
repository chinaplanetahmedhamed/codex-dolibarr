<?php
$_SERVER['QUERY_STRING'] ??= '';
require $_SERVER['DOCUMENT_ROOT'].'/main.inc.php';
require_once __DIR__.'/../lib/main.lib.php';
require_once __DIR__.'/../class/InternalTaskBoardsService.class.php';
require_once DOL_DOCUMENT_ROOT.'/custom/chinaplanetcustomercenter/lib/admin_shell.lib.php';
cpo_task_require($db,$user);try{$svc=new InternalTaskBoardsService($db,$user);}catch(Throwable $e){accessforbidden();}
$langs->load('chinaplanetoperations@chinaplanetoperations');$ar=strpos($langs->defaultlang,'ar')===0;
require_once __DIR__.'/../class/BoardFinance.class.php';
$financeView=GETPOST('view','aZ09');
$financePages=BoardFinance::pages($user,$conf,$ar);
if (isset($financePages[$financeView])) {
    require __DIR__.'/../lib/board_finance_view.lib.php';
    return;
}
if (in_array($financeView,['overview','wallets','treasury','receipts','payouts','billing','expenses','categories','results','employees','payroll','company','users','backup'],true)) {
    accessforbidden();
    exit;
}
$conf->dol_hide_leftmenu=1; // Request-local presentation; no preference or permission changes.
llxHeader('',$ar?'لوحات العمل':'Boards','','',0,0,[],[cpo_asset('/custom/chinaplanetoperations/css/boards.css')],'','cpo-board-canvas');
$accountStatements=!empty($conf->global->CPO_ACCOUNT_STATEMENTS_ENABLED)&&empty($user->socid)&&empty($user->fk_soc)&&(!empty($user->admin)||$user->hasRight('chinaplanetoperations','account_read'));
$supplierWorkspace=new SupplierWorkspaceService($db,$user,(int)$conf->entity);
$config=['supplierLinksLabels'=>array_combine(['Title','Private','Link','Remove','Empty','Search','More','Loading','None','Board','Close','Retry','Error','UnlinkConfirm','LinkHelp','Linked','Cards','Orders','Draft','DraftConfirm','NoCards','NoOrders','Projects','NewDraft','ExistingOrder','Restore'],array_map(fn($key)=>$langs->transnoentities('CPOSupplierLinks'.$key),['Title','Private','Link','Remove','Empty','Search','More','Loading','None','Board','Close','Retry','Error','UnlinkConfirm','LinkHelp','Linked','Cards','Orders','Draft','DraftConfirm','NoCards','NoOrders','Projects','NewDraft','ExistingOrder','Restore'])), 'supplierPickerLabels'=>array_map(fn($key)=>$langs->trans($key),['search'=>'CPOSupplierPickerSearch','hint'=>'CPOSupplierPickerHint','loading'=>'CPOSupplierPickerLoading','empty'=>'CPOSupplierPickerEmpty','more'=>'CPOSupplierPickerMore','selected'=>'CPOSupplierPickerSelected','choose'=>'CPOSupplierPickerChoose','retry'=>'CPOSupplierPickerRetry','shown'=>'CPOSupplierPickerShown']),'staffLabels'=>['member'=>$langs->trans('CPOBoardStaffMember'),'select'=>$langs->trans('CPOBoardSelectStaff'),'hint'=>$langs->trans('CPOBoardStaffOnlyHint'),'remove'=>$langs->trans('CPOBoardRemoveMember')],'supplierWorkspaces'=>$supplierWorkspace->canBrowse(),'supplier'=>GETPOSTINT('supplier'),'accountStatements'=>$accountStatements,'accountExpenses'=>$accountStatements&&(!empty($user->admin)||$user->hasRight('chinaplanetoperations','account_edit')),'request'=>bin2hex(random_bytes(24)),'token'=>newToken(),'board'=>GETPOSTINT('id'),'lang'=>$ar?'ar':'en','mode'=>GETPOST('view','aZ09')==='suppliers'?'suppliers':(GETPOST('view','aZ09')==='my'?'my':(GETPOST('view','aZ09')==='deleted'?'deleted':(GETPOST('view','aZ09')==='general'?'general':'boards'))),'entity'=>(int)$conf->entity,'user'=>(int)$user->id,'customer'=>GETPOSTINT('customer'),'workspaces'=>InternalTaskWorkspaceService::enabled(),'boardDelete'=>InternalTaskBoardLifecycle::enabled(),'completion'=>InternalTaskCompletionService::enabled()];

if ($config['workspaces'] && !$config['board'] && $config['mode'] === 'boards' && isModEnabled('chinaplanetcustomercenter')) {
    $workspaces = new InternalTaskWorkspaceService($db, $user, (int) $conf->entity);
    if ($workspaces->canReadCustomerRecords()) {
        $config['customerRecords'] = true;
        $config['shippingOrders'] = cpo_can($user);
        $withoutWorkspace = $workspaces->customersWithoutWorkspace($config['customer']);
        if ($config['customer'] > 0 && $withoutWorkspace) {
            // A bookmarked customer has records but no workspace. Skip the project request.
            $config['recordsOnly'] = $withoutWorkspace[0];
            $config['customer'] = 0;
        } elseif (!$config['customer']) {
            $config['withoutWorkspace'] = $withoutWorkspace;
        }
    }
}
require_once __DIR__.'/../lib/workspace_navigation.lib.php';
cpo_workspace_assets(cpo_workspace_navigation($db, $user, $conf, $ar), 'boards');
?>
<main id="cp-boards" dir="<?php echo $ar?'rtl':'ltr'; ?>"><header class="cb-top"><a href="boards.php" class="cb-brand">▦ China Planet</a><input type="search" id="cb-search" placeholder="<?php echo $ar?'بحث في اللوحات والبطاقات':'Search boards and cards'; ?>" aria-label="<?php echo $ar?'بحث':'Search'; ?>"><a href="boards.php?view=my"><?php echo $ar?'مهامي':'My Work'; ?></a><button id="cb-shared"><?php echo $ar?'مشترك معي':'Shared with me'; ?></button><a href="inbox.php"><?php echo $ar?'التنبيهات':'Notifications'; ?></a><button id="cb-theme" aria-label="<?php echo $ar?'المظهر':'Theme'; ?>">◐</button></header><?php require_once __DIR__.'/../lib/customer_readiness.lib.php'; echo cpo_customer_readiness_strip_html($db,$conf,$user,GETPOSTINT('id'),GETPOSTINT('customer'),$ar); ?><div id="cb-content" aria-live="polite"></div><output id="cb-status" role="status"></output></main>
<dialog id="cb-dialog"><header><h2></h2><button type="button" data-dialog-close aria-label="<?php echo $ar?'إغلاق':'Close'; ?>">×</button></header><div class="cb-dialog-body"></div></dialog>
<dialog id="cb-card-dialog" dir="<?php echo $ar?'rtl':'ltr'; ?>"><header><strong><?php echo $ar?'تفاصيل البطاقة':'Card details'; ?></strong><button type="button" data-card-close aria-label="<?php echo $ar?'إغلاق':'Close'; ?>">×</button></header><div class="cb-card-feedback" role="status" hidden></div><iframe hidden title="<?php echo $ar?'تفاصيل البطاقة':'Card details'; ?>"></iframe></dialog>
<script type="application/json" id="cb-config"><?php echo json_encode($config,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?></script>
<link rel="stylesheet" href="<?php echo cpo_asset('/custom/chinaplanetoperations/css/supplier_links.css'); ?>"><script src="<?php echo cpo_asset('/custom/chinaplanetoperations/js/supplier_links.js'); ?>"></script><script src="<?php echo cpo_asset('/custom/chinaplanetcustomercenter/js/kanban_pointer.js'); ?>"></script><script src="<?php echo cpo_asset('/custom/chinaplanetoperations/js/boards_live_runtime.js'); ?>"></script><script src="<?php echo cpo_asset('/custom/chinaplanetoperations/js/boards_sounds.js'); ?>"></script><script src="<?php echo cpo_asset('/custom/chinaplanetoperations/js/boards.js'); ?>"></script>
<?php llxFooter();$db->close(); ?>
