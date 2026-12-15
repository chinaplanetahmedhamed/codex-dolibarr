<?php
/**
 * Shared internal ChinaPlanet operations shell.
 *
 * This file deliberately contains presentation helpers only. Access control
 * remains the responsibility of each destination page.
 */

if (!function_exists('cpcc_admin_shell_url')) {
    function cpcc_admin_shell_url($path, $context = array())
    {
        $url = dol_buildpath($path, 1);
        if ($path === '/chinaplanetoperations/tasks/boards.php') {
            $customer = (int) ($context['socid'] ?? 0);
            return $url.($customer > 0 ? '?customer='.$customer : '');
        }
        $query = array();
        foreach (array('socid', 'projectid') as $key) {
            if (!empty($context[$key])) $query[$key] = (int) $context[$key];
        }
        return $url.(!empty($query) ? '?'.http_build_query($query) : '');
    }
}

if (!function_exists('cpcc_admin_shell_asset')) {
    function cpcc_admin_shell_asset($path)
    {
        $fullPath = DOL_DOCUMENT_ROOT.$path;
        // Version shared assets by their contents so deployments that preserve
        // file timestamps cannot leave every admin page on stale cached CSS.
        $version = is_file($fullPath) ? substr((string) hash_file('sha256', $fullPath), 0, 16) : '1';
        return $path.'?v='.rawurlencode($version);
    }
}

if (!function_exists('cpcc_admin_shell_navigation')) {
    function cpcc_admin_shell_navigation($active = '', $context = array(), $pageTitle = '')
    {
        global $user;
        global $db, $conf, $langs;
        // Reuse the Boards sidebar on internal pages. Portal navigation stays separate.
        if (isset($db, $conf, $langs) && empty($user->socid) && empty($user->fk_soc)
            && function_exists('isModEnabled') && isModEnabled('chinaplanetoperations')
            && in_array($active, ['shipping','tracking','shipments','shippingprices','portal','documents','reports','website_requests','workspace','sop','dashboard'], true)) {
            require_once __DIR__.'/../../chinaplanetoperations/lib/workspace_navigation.lib.php';
            $nav = cpo_workspace_navigation($db, $user, $conf, strpos($langs->defaultlang, 'ar') === 0);
            $page = ['portal'=>'customers','tracking'=>'shipping'][$active] ?? $active;
            if (basename($_SERVER['SCRIPT_NAME'] ?? '') === 'shipping_orders.php') $page = 'shippingorders';
            cpo_workspace_assets($nav, $page, (int) ($context['socid'] ?? 0));
        }
        $taskOnly = empty($user->admin) && empty($user->socid) && $user->hasRight('chinaplanetoperations', 'task_read_own') && !$user->hasRight('chinaplanetoperations', 'read');
        $items = array(
            'workspace'=>array('/chinaplanetoperations/workspace.php', 'fa-compass', 'Workspace / مساحة العمل', 'Today / اليوم'),
            'dashboard'=>array('/chinaplanetcustomercenter/admin_dashboard.php', 'fa-chart-line', 'Dashboard / الرئيسية', 'Home / الرئيسية'),
            'website_requests'=>array('/chinaplanetoperations/operations/public_requests.php', 'fa-inbox', 'Website Requests / طلبات الموقع', 'Requests / الطلبات'),
            'shipping'=>array('/chinaplanetlogistics/index.php', 'fa-ship', 'Shipping Center / مركز الشحن', 'Shipping / الشحن'),
            'documents'=>array('/chinaplanetcustomercenter/documents.php', 'fa-folder-open', 'Documents / المستندات'),
            'reports'=>array('/chinaplanetcustomercenter/operation_reports.php', 'fa-clipboard-check', 'Reports / التقارير'),
            'sop'=>array('/chinaplanetoperations/sop/index.php', 'fa-book-open', 'SOP Library / مكتبة الإجراءات'),
            'tasks'=>array('/chinaplanetoperations/tasks/board.php', 'fa-tasks', 'Team Tasks / مهام الفريق'),
        );

        $primaryKeys = array('workspace', 'website_requests', 'tasks', 'shipping');
        $groups = array(
            'records'=>array('fa-folder-open', 'More / المزيد', array('dashboard', 'documents', 'reports', 'sop')),
        );

        if ($taskOnly) {
            $primaryKeys = array('workspace', 'tasks');
            $groups = array();
            $items['tasks'][2] = 'My tasks / مهامي';
            $items['workspace'][2] = $items['workspace'][3] = 'My day / يومي';
        }

        if (function_exists('getDolGlobalInt') && getDolGlobalInt('CPO_BOARDS_ENABLED')) {
            $items['tasks'][0] = '/chinaplanetoperations/tasks/boards.php';
            $items['tasks'][2] = 'Boards / اللوحات';
        }

        // Older shipping pages still pass their former section key. Keep those
        // calls compatible while presenting one clear Shipping Center entry.
        $activeAliases = array('portal'=>'tasks', 'tracking'=>'shipping', 'shippingprices'=>'shipping', 'shipments'=>'shipping');
        $activeKey = isset($activeAliases[$active]) ? $activeAliases[$active] : $active;
        $currentItem = isset($items[$activeKey]) ? $items[$activeKey] : array('', 'fa-bars', $pageTitle !== '' ? $pageTitle : 'Navigation / القائمة');
        $navId = 'cpad-nav-links-'.substr(md5((string) $activeKey.'|'.serialize($context)), 0, 8);

        print '<nav class="cpad-nav" data-cpad-mobile-nav aria-label="Workspace navigation">';
        print '<button type="button" class="cpad-nav-toggle" aria-expanded="false" aria-controls="'.dol_escape_htmltag($navId).'">';
        print '<span class="cpad-nav-current"><span class="fas '.dol_escape_htmltag($currentItem[1]).'"></span>';
        print '<span><small>Current section / القسم الحالي</small><strong>'.dol_escape_htmltag($currentItem[2]).'</strong></span></span>';
        print '<span class="cpad-nav-toggle-icon fas fa-chevron-down" aria-hidden="true"></span>';
        print '</button>';
        print '<div class="cpad-nav-links" id="'.dol_escape_htmltag($navId).'">';
        foreach ($primaryKeys as $key) {
            $item = $items[$key];
            $class = $key === $activeKey ? ' class="active"' : '';
            $ariaCurrent = $key === $activeKey ? ' aria-current="page"' : '';
            print '<a'.$class.$ariaCurrent.' href="'.dol_escape_htmltag(cpcc_admin_shell_url($item[0], $context)).'">';
            print '<span class="fas '.$item[1].'"></span> '.dol_escape_htmltag(isset($item[3]) ? $item[3] : $item[2]).'</a>';
        }
        foreach ($groups as $groupKey=>$group) {
            $groupActive = in_array($activeKey, $group[2], true);
            $groupId = $navId.'-'.$groupKey;
            print '<div class="cpad-nav-group'.($groupActive ? ' active' : '').'" data-cpad-nav-group>';
            print '<button type="button" class="cpad-nav-group-toggle" aria-expanded="false" aria-controls="'.dol_escape_htmltag($groupId).'">';
            print '<span class="fas '.dol_escape_htmltag($group[0]).'"></span> '.dol_escape_htmltag($group[1]);
            print '<span class="fas fa-chevron-down cpad-nav-group-chevron" aria-hidden="true"></span></button>';
            print '<div class="cpad-nav-dropdown" id="'.dol_escape_htmltag($groupId).'">';
            foreach ($group[2] as $key) {
                $item = $items[$key];
                $class = $key === $activeKey ? ' class="active"' : '';
                $ariaCurrent = $key === $activeKey ? ' aria-current="page"' : '';
                print '<a'.$class.$ariaCurrent.' href="'.dol_escape_htmltag(cpcc_admin_shell_url($item[0], $context)).'">';
                print '<span class="fas '.$item[1].'"></span><span><strong>'.dol_escape_htmltag($item[2]).'</strong></span></a>';
            }
            print '</div></div>';
        }
        $newShipmentUrl = cpcc_admin_shell_url('/chinaplanetlogistics/card.php', $context);
        $newShipmentUrl .= (strpos($newShipmentUrl, '?') === false ? '?' : '&').'action=create';
        if (!empty($user->admin) || $user->hasRight('chinaplanetlogistics', 'write')) {
        print '<a class="new" href="'.dol_escape_htmltag($newShipmentUrl).'">';
        print '<span class="fas fa-plus-circle"></span> New shipment / شحنة</a>';
        }
        print '</div>';
        print '</nav>';
        print '<script>(function(){var nav=document.currentScript.previousElementSibling;if(!nav||!nav.matches("[data-cpad-mobile-nav]"))return;var button=nav.querySelector(".cpad-nav-toggle");if(!button)return;var groups=Array.prototype.slice.call(nav.querySelectorAll("[data-cpad-nav-group]"));function closeGroups(except){groups.forEach(function(group){if(group===except)return;group.classList.remove("is-open");var toggle=group.querySelector(".cpad-nav-group-toggle");if(toggle)toggle.setAttribute("aria-expanded","false");});}function closeNav(focus){nav.classList.remove("is-open");button.setAttribute("aria-expanded","false");closeGroups();if(focus)button.focus();}button.addEventListener("click",function(){var open=!nav.classList.contains("is-open");nav.classList.toggle("is-open",open);button.setAttribute("aria-expanded",open?"true":"false");});groups.forEach(function(group){var toggle=group.querySelector(".cpad-nav-group-toggle");if(!toggle)return;toggle.addEventListener("click",function(event){event.stopPropagation();var open=!group.classList.contains("is-open");closeGroups(group);group.classList.toggle("is-open",open);toggle.setAttribute("aria-expanded",open?"true":"false");});});nav.addEventListener("keydown",function(event){if(event.key==="Escape"){closeGroups();closeNav(true);}});nav.querySelectorAll(".cpad-nav-links a").forEach(function(link){link.addEventListener("click",function(){closeNav(false);});});document.addEventListener("click",function(event){if(!nav.contains(event.target))closeNav(false);else if(!event.target.closest("[data-cpad-nav-group]"))closeGroups();});})();</script>';
    }
}

if (!function_exists('cpcc_admin_shell_header')) {
    function cpcc_admin_shell_header($compact = false)
    {
        $environmentLabel = function_exists('getDolGlobalString') ? trim((string) getDolGlobalString('CPCC_ENVIRONMENT_LABEL')) : '';
        if ($environmentLabel === '') $environmentLabel = 'ENVIRONMENT NOT SET';
        print '<header class="cpad-head'.($compact ? ' compact' : '').'">';
        print '<h1>VISION TRADE OPERATIONS</h1>';
        print '<p>China Planet · Vision System Command Center</p>';
        print '<div class="cpad-environment"><i aria-hidden="true"></i><span><strong>'.dol_escape_htmltag($environmentLabel).'</strong><small>Generated '.dol_escape_htmltag(date('Y-m-d H:i')).'</small></span></div>';
        print '</header>';
    }
}

if (!function_exists('cpcc_admin_shell_open')) {
    function cpcc_admin_shell_open($active, $title, $subtitle = '', $icon = 'fa-layer-group', $context = array())
    {
        $flat=!empty($context['flat']);
        print '<div class="cpad-shell cpad-section-shell'.($flat?' cpad-flat-page':'').'">';
        cpcc_admin_shell_navigation($active, $context, $title);
        if (!$flat) cpcc_admin_shell_header(true);
        if (!$flat) { print '<section class="cpad-section-heading">';
        print '<div class="cpad-section-icon"><span class="fas '.dol_escape_htmltag($icon).'"></span></div>';
        print '<div><h2>'.dol_escape_htmltag($title).'</h2>';
        if ($subtitle !== '') print '<p>'.dol_escape_htmltag($subtitle).'</p>';
        print '</div></section>'; }
        print '<div class="cpad-section-content">';
    }
}

if (!function_exists('cpcc_admin_shell_close')) {
    function cpcc_admin_shell_close()
    {
        print '</div></div>';
    }
}
