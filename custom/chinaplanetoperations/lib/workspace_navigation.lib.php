<?php
/** Staff navigation only. Each destination still authorizes its own data and actions. */
require_once __DIR__.'/main.lib.php';
require_once __DIR__.'/../class/SupplierWorkspaceService.class.php';

function cpo_workspace_navigation($db, $user, $conf, $ar)
{
    if (empty($user->id) || !empty($user->socid) || !empty($user->fk_soc)
        || !isModEnabled('chinaplanetoperations') || !getDolGlobalInt('CPO_BOARDS_ENABLED')
        || !cpo_task_can_open($db, $user)) return [];

    $allowed = static function ($module, $right) use ($user) {
        return isModEnabled($module) && (!empty($user->admin) || $user->hasRight($module, $right));
    };
    $links = [];
    $add = static function ($section, $key, $icon, $en, $arabic, $path, $scope = '') use (&$links, $ar) {
        $label = $ar ? $arabic : $en;
        $url = dol_buildpath($path, 1);
        $links[] = compact('section','key','icon','label','url','scope');
    };
    $boards = '/chinaplanetoperations/tasks/boards.php';
    $op = '/chinaplanetoperations/';
    $shipping = '/chinaplanetlogistics/';
    $records = '/chinaplanetcustomercenter/';
    $add('work','workspace','calendar-day','Today','اليوم',$op.'workspace.php');
    if (!empty($conf->global->CPO_CUSTOMER_WORKSPACES_ENABLED)) {
        $add('work','customers','users','Customer boards','لوحات العملاء',$boards);
    }
    if ((new SupplierWorkspaceService($db, $user, (int) $conf->entity))->canBrowse()) {
        $add('work','suppliers','industry','Supplier boards','لوحات الموردين',$boards.'?view=suppliers');
    }
    $add('work','general','columns','General boards','اللوحات العامة',$boards.'?view=general');
    $add('work','my','check-square','My work','مهامي',$boards.'?view=my');
    $add('work','inbox','bell','Notifications','التنبيهات',$op.'tasks/inbox.php');
    if ($allowed('chinaplanetlogistics','read')) {
        $add('shipping','shipping','ship','Shipping','الشحن والتتبع',$shipping.'index.php');
    }
    $canReadRecords = $allowed('chinaplanetcustomercenter','read');
    $canReadShipments = isModEnabled('chinaplanetlogistics')
        && ($allowed('chinaplanetlogistics','read') || $canReadRecords);
    if ($canReadShipments) {
        $add('shipping','shipments','boxes','Shipments','الشحنات',$shipping.'list.php','socid');
    }
    if (cpo_can($user)) {
        $add('shipping','shippingorders','clipboard-list','Shipping orders','طلبات الشحن',$op.'operations/shipping_orders.php','socid');
    }
    if ($allowed('chinaplanetshippingprices','read')) {
        $add('shipping','shippingprices','tags','Shipping rates','أسعار الشحن','/chinaplanetshippingprices/index.php');
    }
    if ($canReadShipments && $allowed('chinaplanetlogistics','write')) {
        $add('shipping','newshipment','plus-circle','New shipment','شحنة جديدة',$shipping.'card.php?action=create','socid');
    }
    // Match PublicWebsiteRequestService's configuration guard. No key leaves the server.
    if (cpo_can($user,'publicrequest_read')
        && (strlen((string) getenv('CHINAPLANET_PUBLIC_REQUEST_HMAC_KEY')) >= 32
            || strlen((string) getDolGlobalString('CHINAPLANET_PUBLIC_REQUEST_HMAC_KEY')) >= 32)) {
        $add('tools','website_requests','inbox','Website requests','طلبات الموقع',$op.'operations/public_requests.php');
    }
    if ($canReadRecords) {
        $add('tools','documents','folder-open','Documents','المستندات',$records.'documents.php','socid');
        $add('tools','reports','chart-bar','Reports','التقارير',$records.'operation_reports.php','socid');
    }
    if (cpo_can($user)) $add('tools','sop','book-open','Procedures','مكتبة الإجراءات',$op.'sop/index.php');
    if ($canReadRecords && !empty($user->admin)) {
        $add('tools','dashboard','chart-pie','Dashboard','لوحة المعلومات',$records.'admin_dashboard.php');
    }
    require_once __DIR__.'/../class/BoardFinance.class.php';
    foreach (BoardFinance::pages($user,$conf,$ar) as $view=>[$section,$icon,$label]) {
        $add($section,$view,$icon,$label,$label,$boards.'?view='.$view);
    }
    return ['links'=>$links,'rtl'=>(bool)$ar,'user'=>(int)$user->id,'entity'=>(int)$conf->entity];
}

/** Only emit a staff sidebar on authorized pages. Keep native navigation as a no-script fallback. */
function cpo_workspace_assets($nav, $page, $customer = 0)
{
    if (!$nav) return;
    $nav['page'] = $page;
    $nav['customer'] = max(0, (int) $customer);
    $base = '/custom/chinaplanetoperations/';
    $data = json_encode($nav, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE);
    print '<link rel="stylesheet" href="'.dol_escape_htmltag(cpo_asset($base.'css/workspace_navigation.css')).'">';
    print '<script type="application/json" id="cp-workspace-menu">'.$data.'</script>';
    print '<script src="'.dol_escape_htmltag(cpo_asset($base.'js/workspace_navigation.js')).'"></script>';
}
