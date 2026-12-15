<?php
if (!isset($_SERVER['QUERY_STRING'])) $_SERVER['QUERY_STRING'] = '';
require_once __DIR__.'/lib/main.lib.php';
require_once __DIR__.'/lib/admin_shell.lib.php';
require_once __DIR__.'/lib/portal.lib.php';
require_once __DIR__.'/lib/export.lib.php';
require_once __DIR__.'/lib/financial.lib.php';
require_once __DIR__.'/lib/operation_reports.lib.php';
require_once __DIR__.'/../chinaplanetlogistics/lib/chinaplanetlogistics.lib.php';
require_once __DIR__.'/../chinaplanetoperations/lib/main.lib.php';
require_once __DIR__.'/../chinaplanetoperations/class/OperationsService.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.form.class.php';

cpcc_portal_require_access($user);
$scope = cpcc_portal_user_scope($user);
$is_external = !empty($scope['is_external']);
$socid = cpcc_portal_customer_scope_id($db, $user, GETPOSTINT('socid'));
if ($is_external) {
    $customerName = $socid > 0 ? cpcc_portal_customer_name($db, $socid) : '';
    require_once __DIR__.'/lib/customer_home.lib.php';
    cpcc_render_customer_home($db, $conf, $user, $customerName);
    return;
}

// Staff bookmarks retain the selected customer. Never forward portal actions or tokens.
cpo_task_require($db, $user);
$boards = getDolGlobalInt('CPO_BOARDS_ENABLED');
$path = $boards ? '/chinaplanetoperations/tasks/boards.php' : '/chinaplanetoperations/tasks/board.php';
$params = array();
if ($boards && $socid > 0) $params['customer'] = $socid;
$lang = GETPOST('lang', 'aZ09');
if (in_array($lang, array('ar_SA', 'en_US', 'zh_CN'), true)) $params['lang'] = $lang;
header('Location: '.dol_buildpath($path, 1).($params ? '?'.http_build_query($params) : ''), true, 302);
exit;
