<?php
/** External home: customer-approved projections only. No writes or new ledger. */
require_once __DIR__.'/financial.lib.php';
require_once __DIR__.'/portal.lib.php';
require_once __DIR__.'/../../chinaplanetlogistics/lib/chinaplanetlogistics.lib.php';

/** Legacy readers return [] on query failure. Fail closed before showing partial totals. */
class CpccCustomerHomeReadDatabase
{
    private $db;
    public function __construct($db) { $this->db = $db; }
    public function query($sql)
    {
        if (!preg_match('/^\s*(SELECT|SHOW)\b/i', $sql)) throw new RuntimeException('Home projections are read only');
        $result = $this->db->query($sql);
        if ($result === false) throw new RuntimeException('Customer finance projection unavailable');
        return $result;
    }
    public function escape($value) { return $this->db->escape($value); }
    public function fetch_object($result) { return $this->db->fetch_object($result); }
    public function num_rows($result) { return $this->db->num_rows($result); }
}

function cpcc_customer_home_finance($db, $conf, $customer)
{
    $db = new CpccCustomerHomeReadDatabase($db);
    $published = cpcc_customer_cash_published($conf);
    $result = ['publication_pending'=>!$published, 'mode'=>$published ? 'cash' : 'invoice_credit', 'currencies'=>[], 'rows'=>[]];
    if ($published) {
        require_once __DIR__.'/board_cash_statement.lib.php';
        $finance = new CustomerFinanceLink($db, (int)$conf->entity, $conf->currency ?: 'USD');
        $rows = $finance->rows((int)$customer);
        $totals = cpcc_board_cash_totals($rows);
        foreach ($totals['original'] as $code=>$amounts) {
            foreach ($amounts as $key=>$minor) $result['currencies'][$code][$key] = CustomerAccountAmount::money($minor);
        }
        $balances = [];
        foreach ($rows as $row) {
            $code = $row['currency'];
            $balances[$code] = ($row['direction'] === 'received' ? 'bcadd' : 'bcsub')($balances[$code] ?? '0', $row['original_minor'], 0);
            $result['rows'][] = [
                'date'=>$row['date'], 'direction'=>$row['direction'], 'currency'=>$code,
                'amount'=>CustomerAccountAmount::money($row['original_minor']),
                'balance'=>CustomerAccountAmount::money($balances[$code]),
                'label_key'=>$row['kind'] === 'refund' ? 'CPCCBoardCashRefund' : ($row['direction'] === 'received' ? 'CPCCBoardCashReceived' : 'CPCCBoardCashSpent'),
            ];
        }
    } else {
        // Preserve the existing invoice-credit history, never add it to Board cash.
        $rows = cpcc_financial_statement($db, (int)$customer, $conf->currency ?: 'USD');
        foreach (cpcc_financial_summarize_rows($rows) as $code=>$amounts) {
            $result['currencies'][$code] = ['received'=>cpcc_portal_money($amounts['received']), 'spent'=>cpcc_portal_money($amounts['spent']), 'balance'=>cpcc_portal_money($amounts['available'])];
        }
        foreach ($rows as $row) {
            $result['rows'][] = ['date'=>$row['date'], 'direction'=>$row['direction'] === 'C' ? 'received' : 'spent',
                'currency'=>$row['currency'], 'amount'=>cpcc_portal_money($row['amount']), 'balance'=>cpcc_portal_money($row['balance']),
                'label'=>cpcc_financial_type_label($row['type'])];
        }
    }
    $result['rows'] = array_reverse(array_slice($result['rows'], -5));
    return $result;
}

function cpcc_customer_home_read($db, $sql)
{
    $res = $db->query($sql);
    if (!$res) throw new RuntimeException('Customer home projection unavailable');
    $rows = [];
    while ($row = $db->fetch_object($res)) $rows[] = (array)$row;
    return $rows;
}

function cpcc_customer_home_data($db, $conf, $user)
{
    cpcc_portal_require_access($user);
    $scope = cpcc_portal_user_scope($user);
    if (!$scope['is_external'] || $scope['socid'] <= 0 || (int)$conf->entity <= 0) accessforbidden();
    $customer = (int)$scope['socid'];
    $entity = (int)$conf->entity;
    $p = MAIN_DB_PREFIX;
    $where = 'entity='.$entity.' AND fk_soc='.$customer;
    $active = chinaplanetlogistics_status_sql_list('active');
    $shipmentWhere = $where.' AND customer_visible=1 AND fk_statut IN('.$active.')';
    $data = ['customer_name'=>'', 'finance'=>null, 'shipments'=>[], 'projects'=>[], 'counts'=>[], 'unavailable'=>[]];
    foreach (['shipments','projects','documents','orders','invoices','quotations','reports'] as $key) $data['counts'][$key] = null;
    $queries = [
        'shipments'=>['SELECT t.rowid,t.ref,t.container_no,t.bl_no,t.date_eta,t.date_ata,t.freetime_end,t.fk_statut,p.title project_title,p.ref project_ref'
            .' FROM '.$p.'chinaplanetlogistics t LEFT JOIN '.$p.'projet p ON p.rowid=t.fk_project AND p.entity=t.entity AND p.fk_soc=t.fk_soc'
            .' WHERE t.entity='.$entity.' AND t.fk_soc='.$customer.' AND t.customer_visible=1 AND t.fk_statut IN('.$active.')'
            .' ORDER BY CASE WHEN t.date_eta IS NULL THEN 1 ELSE 0 END,t.date_eta,t.rowid DESC LIMIT 5',
            'SELECT COUNT(*) nb FROM '.$p.'chinaplanetlogistics WHERE '.$shipmentWhere],
        'projects'=>['SELECT rowid,ref,title,fk_statut FROM '.$p.'projet WHERE '.$where.' AND fk_statut=1 ORDER BY datec DESC,rowid DESC LIMIT 6',
            'SELECT COUNT(*) nb FROM '.$p.'projet WHERE '.$where.' AND fk_statut=1'],
    ];
    foreach ($queries as $key=>$sql) {
        try {
            $data[$key] = cpcc_customer_home_read($db, $sql[0]);
            $data['counts'][$key] = (int)cpcc_customer_home_read($db, $sql[1])[0]['nb'];
        } catch (Throwable $error) {
            $data[$key] = [];
            $data['unavailable'][$key] = true;
        }
    }
    foreach (['orders'=>'commande','invoices'=>'facture','quotations'=>'propal','reports'=>'cpo_operation'] as $key=>$table) {
        $visible = $key === 'reports' ? ' AND status=1 AND customer_visible=1' : ' AND fk_statut>0';
        try { $data['counts'][$key] = (int)cpcc_customer_home_read($db, 'SELECT COUNT(*) nb FROM '.$p.$table.' WHERE '.$where.$visible)[0]['nb']; }
        catch (Throwable $error) { $data['unavailable'][$key] = true; }
    }
    try { $data['counts']['documents'] = cpcc_portal_customer_document_count($db, $user, $customer); }
    catch (Throwable $error) { $data['unavailable']['documents'] = true; }
    try { $data['finance'] = cpcc_customer_home_finance($db, $conf, $customer); }
    catch (Throwable $error) { $data['unavailable']['finance'] = true; }
    if ($data['unavailable']) dol_syslog('Customer Center: home projection unavailable ('.implode(',', array_keys($data['unavailable'])).')', DOL_LOG_ERR);
    return $data;
}

/** Calendar-day labels never infer an actual arrival from an overdue ETA. */
function cpcc_customer_home_days($value, $today = null)
{
    $value = substr((string)$value, 0, 10);
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts) || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) return null;
    $today = $today ?: date('Y-m-d');
    return (int)(new DateTimeImmutable($today))->diff(new DateTimeImmutable($value))->format('%r%a');
}

function cpcc_customer_home_content(array $data)
{
    global $langs;
    $t = static function ($key, ...$args) use ($langs) { return dol_escape_htmltag($langs->trans($key, ...$args)); };
    $e = 'dol_escape_htmltag';
    $language = in_array($langs->defaultlang, ['ar_SA','en_US'], true) ? ['lang'=>$langs->defaultlang] : [];
    $url = static function ($path, $params = []) use ($language) { return dol_escape_htmltag(cpcc_portal_scoped_url($path, true, 0, $params + $language)); };
    $count = static function ($key) use ($data) { return $data['counts'][$key] === null ? '—' : (int)$data['counts'][$key]; };
    $date = static function ($value) use ($t) { return cpcc_customer_home_days($value) === null ? $t('CPCCHomeDatePending') : dol_escape_htmltag(cpcc_portal_date($value)); };
    $dir = $langs->trans('DIRECTION') === 'rtl' ? 'rtl' : 'ltr';
    print '<main class="cpcc-dashboard cpcc-home" dir="'.$dir.'">';
    print '<header class="cpcc-home-heading"><div><h1>'.$t('CPCCHomeWelcome').' <bdi>'.$e($data['customer_name']).'</bdi></h1><p>'.$t('CPCCHomeIntro').'</p></div>';
    print '<div class="cpcc-home-actions"><a class="cpcc-home-primary" href="'.$url('/chinaplanetcustomercenter/balance.php').'">'.$t('CPCCHomeStatement').'</a><a href="'.$url('/chinaplanetcustomercenter/board.php').'">'.$t('CPCCHomeRefresh').'</a></div></header>';
    print '<nav class="cpcc-home-summary" aria-label="'.$t('CPCCHomeOverview').'">';
    foreach (['shipments'=>['CPCCHomeActiveShipments','/chinaplanetlogistics/list.php',['status'=>'active']],
        'projects'=>['CPCCHomeActiveProjects','/chinaplanetcustomercenter/projects.php',['status'=>'active']],
        'documents'=>['CPCCHomeDocuments','/chinaplanetcustomercenter/documents.php',[]],
        'orders'=>['CPCCHomeOrders','/chinaplanetcustomercenter/orders.php',['status'=>'all']]] as $key=>$item) {
        print '<a href="'.$url($item[1], $item[2]).'"><span>'.$t($item[0]).'</span><strong>'.$count($key).'</strong></a>';
    }
    print '</nav><div class="cpcc-home-workspace"><section class="cpcc-home-finance" aria-labelledby="cpcc-home-finance-title"><div class="cpcc-home-section-head"><h2 id="cpcc-home-finance-title">'.$t('CPCCHomeAccount').'</h2><a href="'.$url('/chinaplanetcustomercenter/balance.php').'">'.$t('CPCCHomeOpenStatement').'</a></div>';
    $finance = $data['finance'];
    if (!$finance) print '<p class="cpcc-home-message" role="status">'.$t('CPCCHomeUnavailable').'</p>';
    else {
        if ($finance['publication_pending']) print '<p class="cpcc-home-publication">'.$t('CPCCHomePublicationPending').'</p>';
        print '<p class="cpcc-home-caption">'.$t($finance['mode'] === 'cash' ? 'CPCCHomeCashCoverage' : 'CPCCHomeCreditCoverage').'</p>';
        if (!$finance['currencies']) print '<div class="cpcc-home-empty"><p>'.$t('CPCCHomeNoPublishedCash').'</p><small>'.$t('CPCCHomeNoZeroBalance').'</small></div>';
        foreach ($finance['currencies'] as $code=>$totals) {
            print '<div class="cpcc-home-currency"><div><h3><bdi>'.$e($code).'</bdi></h3><a href="'.$url('/chinaplanetcustomercenter/balance.php', ['currency'=>$code]).'">'.$t('CPCCHomeDetails').'</a></div><dl>';
            $labels = $finance['mode'] === 'cash'
                ? ['balance'=>'CPCCBoardCashBalance','received'=>'CPCCBoardCashReceived','spent'=>'CPCCBoardCashSpent']
                : ['balance'=>'CPCCHomeCreditBalance','received'=>'CPCCHomeCreditReceived','spent'=>'CPCCHomeCreditApplied'];
            foreach ($labels as $key=>$label) {
                print '<div><dt>'.$t($label).'</dt><dd><bdi>'.$e($totals[$key]).' <small>'.$e($code).'</small></bdi></dd></div>';
            }
            print '</dl></div>';
        }
        print '<p class="cpcc-home-caption">'.$t('CPCCHomeCurrencyNote').'</p>';
    }
    print '</section><section class="cpcc-home-shipments" aria-labelledby="cpcc-home-shipments-title"><div class="cpcc-home-section-head"><h2 id="cpcc-home-shipments-title">'.$t('CPCCHomeShipmentStatus').'</h2><a href="'.$url('/chinaplanetlogistics/list.php', ['status'=>'active']).'">'.$t('CPCCHomeViewAll').'</a></div>';
    if (!empty($data['unavailable']['shipments'])) print '<p class="cpcc-home-message" role="status">'.$t('CPCCHomeUnavailable').'</p>';
    elseif (!$data['shipments']) print '<p class="cpcc-home-empty">'.$t('CPCCHomeNoShipments').'</p>';
    foreach ($data['shipments'] as $shipment) {
        $days = cpcc_customer_home_days($shipment['date_eta']);
        print '<article class="cpcc-home-shipment"><header><div><a href="'.$url('/chinaplanetlogistics/card.php', ['id'=>(int)$shipment['rowid']]).'"><bdi>'.$e($shipment['project_title'] ?: ($shipment['container_no'] ?: $shipment['ref'])).'</bdi></a><small><bdi>'.$e($shipment['container_no'] ?: $shipment['ref']).'</bdi></small></div><span class="cpcc-home-status">'.$t('CPCCHomeStatus'.(int)$shipment['fk_statut']).'</span></header><dl>';
        print '<div><dt>'.$t('CPCCHomeETA').'</dt><dd>'.$date($shipment['date_eta']).'</dd>';
        if ($days !== null && empty($shipment['date_ata'])) print '<small>'.($days < 0 ? $t('CPCCHomeEtaOverdue', abs($days)) : $t('CPCCHomeEtaDays', $days)).'</small>';
        print '</div><div><dt>'.$t('CPCCHomeArrival').'</dt><dd>'.$date($shipment['date_ata']).'</dd></div><div><dt>'.$t('CPCCHomeFreeTime').'</dt><dd>'.$date($shipment['freetime_end']).'</dd></div></dl>';
        print '<footer><span>'.$t('CPCCHomeBL').' <bdi>'.$e($shipment['bl_no'] ?: '—').'</bdi></span><a href="'.$url('/chinaplanetlogistics/card.php', ['id'=>(int)$shipment['rowid']]).'">'.$t('CPCCHomeTrackShipment').'</a></footer></article>';
    }
    print '</section></div><section class="cpcc-home-projects" aria-labelledby="cpcc-home-projects-title"><div class="cpcc-home-section-head"><div><h2 id="cpcc-home-projects-title">'.$t('CPCCHomeProjects').'</h2><p>'.$t('CPCCHomeProjectIntro').'</p></div><a href="'.$url('/chinaplanetcustomercenter/projects.php').'">'.$t('CPCCHomeViewAll').'</a></div>';
    if (!empty($data['unavailable']['projects'])) print '<p class="cpcc-home-message">'.$t('CPCCHomeUnavailable').'</p>';
    elseif (!$data['projects']) print '<p class="cpcc-home-empty">'.$t('CPCCHomeNoProjects').'</p>';
    foreach ($data['projects'] as $project) {
        print '<article class="cpcc-home-project"><div><h3><bdi>'.$e($project['title']).'</bdi></h3><small><bdi>'.$e($project['ref']).'</bdi></small></div><div class="cpcc-home-project-actions"><a href="'.$url('/chinaplanetcustomercenter/projects.php', ['project'=>(int)$project['rowid']]).'">'.$t('CPCCHomeOpenBoard').'</a><a class="cpcc-home-project-statement" href="'.$url('/chinaplanetcustomercenter/balance.php', ['projectid'=>(int)$project['rowid']]).'">'.$t('CPCCOpenProjectStatement').'</a></div></article>';
    }
    print '</section>';
    if ($finance && $finance['rows']) {
        print '<section class="cpcc-home-transactions"><div class="cpcc-home-section-head"><h2>'.$t('CPCCHomeLatestMovements').'</h2><a href="'.$url('/chinaplanetcustomercenter/balance.php').'">'.$t('CPCCHomeViewAll').'</a></div><div class="cpcc-table-wrap"><table class="cpcc-table"><thead><tr><th scope="col">'.$t('CPCCBoardCashDate').'</th><th scope="col">'.$t('CPCCBoardCashMovement').'</th><th scope="col">'.$t('CPCCBoardCashAmount').'</th><th scope="col">'.$t('CPCCHomeRunningBalance').'</th></tr></thead><tbody>';
        foreach ($finance['rows'] as $row) print '<tr><td>'.$date($row['date']).'</td><td>'.(isset($row['label_key']) ? $t($row['label_key']) : $e($row['label'])).'</td><td><bdi>'.$e($row['amount'].' '.$row['currency']).'</bdi></td><td><bdi>'.$e($row['balance'].' '.$row['currency']).'</bdi></td></tr>';
        print '</tbody></table></div></section>';
    }
    print '<nav class="cpcc-home-more" aria-label="'.$t('CPCCHomeMore').'">';
    foreach (['invoices'=>['CPCCHomeInvoices','invoices.php'],'quotations'=>['CPCCHomeQuotations','quotations.php'],'reports'=>['CPCCHomeReports','operation_reports.php'],'documents'=>['CPCCHomeDocuments','documents.php']] as $key=>$item) print '<a href="'.$url('/chinaplanetcustomercenter/'.$item[1]).'">'.$t($item[0]).' <span>'.$count($key).'</span></a>';
    print '<a href="'.$url('/chinaplanetcustomercenter/orders.php').'">'.$t('CPCCHomeSupport').'</a></nav></main>';
}

function cpcc_render_customer_home($db, $conf, $user, $customerName)
{
    global $langs;
    $langs->load('chinaplanetcustomercenter@chinaplanetcustomercenter');
    header('Cache-Control: private, no-store');
    $data = cpcc_customer_home_data($db, $conf, $user);
    $data['customer_name'] = $customerName;
    llxHeader('', $langs->trans('CPCCHomeTitle'), '', '', 0, 0, [], [cpcc_portal_asset('/custom/chinaplanetcustomercenter/css/customer_dashboard.css'), cpcc_portal_asset('/custom/chinaplanetcustomercenter/css/customer_home.css')]);
    cpcc_portal_navigation($user, 'dashboard');
    cpcc_customer_home_content($data);
    llxFooter();
}
