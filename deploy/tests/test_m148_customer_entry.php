<?php
/** CLI regression for the two roles that share the old customer landing page. */
if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__, 2).'/custom';
$cc = $root.'/chinaplanetcustomercenter';
$ops = $root.'/chinaplanetoperations';
function expectEntry($ok, $msg) { if (!$ok) throw new RuntimeException($msg); }
$entry = file_get_contents($cc.'/board.php');
expectEntry(strpos($entry, 'cpcc_admin_shell_open') === false, 'Retired staff page is still rendered');
expectEntry(strpos($entry, 'cpcc_portal_require_access($user)') < strpos($entry, 'cpcc_render_customer_home(')
    && strpos($entry, 'cpcc_render_customer_home(') < strpos($entry, 'cpo_task_require(')
    && strpos($entry, 'cpo_task_require(') < strpos($entry, "header('Location: "), 'Role guard or home order changed');
expectEntry(strpos(file_get_contents($cc.'/index.php'), "__DIR__.'/board.php'") !== false, 'Alias bypasses shared guard');
$desc = file_get_contents($cc.'/core/modules/modChinaPlanetCustomerCenter.class.php');
foreach (['Customer Center', 'Portal Home'] as $label) {
    $item = explode(');', explode("'titre' => '".$label."'", $desc, 2)[1] ?? '', 2)[0];
    expectEntry(strpos($item, "'user' => 1") !== false, 'Expected external-only '.$label);
}
foreach ([$cc.'/admin_dashboard.php', $cc.'/lib/admin_shell.lib.php', $cc.'/admin/setup.php', $ops.'/operations/shipping_orders.php'] as $page) {
    expectEntry(!preg_match('~chinaplanetcustomercenter/(board|index)\.php~', file_get_contents($page)), 'Stale shortcut '.$page);
}
define('MAIN_DB_PREFIX', 'llx_');
require_once $ops.'/class/InternalTaskWorkspaceService.class.php';
$conf = (object)['global'=>(object)['CPO_CUSTOMER_WORKSPACES_ENABLED'=>1]];
$db = new class {
    public $queries = [];
    public function query($sql) { $this->queries[] = $sql; return true; }
    public function fetch_object($result) { return false; }
};
$actor = new class {
    public $id=8, $admin=1, $entity=1, $socid=0, $fk_soc=0, $statut=1, $read=false;
    public function hasRight(...$args) { return $this->read && $args === ['chinaplanetcustomercenter','read']; }
};
$service = new InternalTaskWorkspaceService($db, $actor, 1);
foreach (['socid'=>8,'fk_soc'=>8,'admin'=>0,'statut'=>0,'entity'=>2] as $field=>$value) {
    $before = $actor->$field;
    $actor->$field = $value;
    expectEntry(!$service->canReadCustomerRecords() && !$service->customersWithoutWorkspace(0) && !$db->queries, 'Unscoped records for '.$field);
    $actor->$field = $before;
}
$actor->admin=0;
$actor->read=true;
expectEntry($service->canReadCustomerRecords() && !$service->customersWithoutWorkspace(0) && !$db->queries, 'Staff received admin directory');
$actor->admin=1;
$service->customersWithoutWorkspace(42);
expectEntry(count($db->queries) === 1, 'Expected one read');
foreach (['SELECT s.rowid,s.nom', 's.entity=1','s.status=1','s.client IN (1,3)','NOT EXISTS','cpo_board_workspace=1','s.rowid=42'] as $filter) {
    expectEntry(strpos($db->queries[0], $filter) !== false, 'Missing '.$filter);
}
$conf->global->CPO_CUSTOMER_WORKSPACES_ENABLED=0;
expectEntry(!$service->customersWithoutWorkspace(0) && count($db->queries)===1, 'Disabled workspace query');
echo "M148 PASS staff routing, external menus, scoped read-only customer records\n";
