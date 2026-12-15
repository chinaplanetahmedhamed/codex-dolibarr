<?php
/** Local, database-free regression for the two retired staff destinations. */
if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__, 2).'/custom';
$cc = $root.'/chinaplanetcustomercenter';
$ops = $root.'/chinaplanetoperations';
require_once $cc.'/lib/admin_shell.lib.php';

function checkM148($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
}
function dol_buildpath($path, $type) { return '/custom'.$path; }
function dol_escape_htmltag($s) { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function getDolGlobalInt($key) { return $key === 'CPO_BOARDS_ENABLED' && $GLOBALS['boards']; }
$user = new class {
    public $admin = true;
    public $socid = 0;
    public function hasRight($module, $right) {
        return $module === 'chinaplanetoperations' && $right === 'task_read_own';
    }
};
foreach (['financial_portfolio.php', 'operations.php'] as $page) {
    checkM148(!file_exists($cc.'/admin/'.$page), 'Retired endpoint still present: '.$page);
    foreach (['lib/admin_shell.lib.php','admin_dashboard.php','board.php','admin/setup.php',
              'admin/financial.php','admin/managed_funds.php','core/modules/modChinaPlanetCustomerCenter.class.php'] as $source) {
        checkM148(strpos(file_get_contents($cc.'/'.$source), '/admin/'.$page) === false, 'Stale link in '.$source);
    }
}
foreach ([true, false] as $boards) {
    foreach ([true, false] as $admin) {
        $user->admin = $admin;
        ob_start();
        cpcc_admin_shell_navigation('tasks', ['socid'=>42,'projectid'=>7]);
        $nav = ob_get_clean();
        $path = $boards ? 'boards.php' : 'board.php';
        checkM148(substr_count($nav, '/tasks/'.$path.($boards ? '?customer=42' : '?socid=42&amp;projectid=7')) === 1, 'Task route or context lost');
        checkM148(strpos($nav, 'aria-current="page"') !== false, 'Current task section missing');
        checkM148(strpos($nav, '/chinaplanetcustomercenter/board.php') === false, 'Retired staff home');
        foreach (['/chinaplanetcustomercenter/admin_dashboard.php','/chinaplanetlogistics/index.php'] as $link) {
            checkM148((strpos($nav, $link) !== false) === $admin, 'Incorrect navigation visibility: '.$link);
        }
        checkM148((strpos($nav, 'action=create') !== false) === $admin, 'Shipment shortcut leaked or missing');
        checkM148(!preg_match('~operations\.php|financial_portfolio|Financial Center|Operations Center|المركز المالي|مركز العمليات~i', $nav), 'Retired section in navigation');
    }
}
$account = file_get_contents($ops.'/js/customer_account.js');
checkM148(!preg_match('~Financial Center|المركز المالي|للمركز المالي~i', $account), 'Misleading statement shortcut');
checkM148(strpos($account, 'data-review-finance') !== false && strpos($account, 'c.finance_link.url') !== false, 'Statement review or link lost');
checkM148(strpos(file_get_contents($ops.'/tasks/account.php'), 'view=board_cash&socid=') !== false, 'Customer scope lost');
echo "M148 PASS retired routes, menus, account links, staff and limited task navigation\n";
