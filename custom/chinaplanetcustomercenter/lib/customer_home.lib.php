<?php
/** External home: customer-approved projections only. No writes or new ledger. */
require_once __DIR__.'/financial.lib.php';
require_once __DIR__.'/portal.lib.php';
require_once __DIR__.'/../../chinaplanetlogistics/lib/chinaplanetlogistics.lib.php';

require_once __DIR__.'/customer_activity.lib.php';

/** Account-wide display only. A credit reduces net debt without settling an invoice. */
function cpcc_home_net_summary(array $invoices, array $unpaid, array $credits, array $activity): array
{
    $result = [];
    foreach (array_keys($invoices + $activity + $unpaid + $credits) as $code) {
        $due = (int) round(($unpaid[$code] ?? 0) * 100);
        $credit = (int) round(($credits[$code] ?? 0) * 100);
        $net = max(0, $due - $credit);
        $result[$code] = [
            'invoiced'=>cpcc_activity_money((int)round(($invoices[$code]['total'] ?? 0) * 100)),
            'received'=>$activity[$code]['received'] ?? '0.00',
            'due'=>cpcc_activity_money($due),
            'credit'=>cpcc_activity_money($credit),
            'net'=>cpcc_activity_money($net),
            'is_due'=>$net > 0,
        ];
    }
    ksort($result);
    return $result;
}

function cpcc_home_net_card(string $code, array $summary, callable $t): void
{
    $currency = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
    $bars = ['invoiced'=>['CPCCNetInvoiced','is-invoiced'], 'received'=>['CPCCNetReceived','is-in']];
    $scale = max(0.01, (float)str_replace(',', '', $summary['invoiced']), (float)str_replace(',', '', $summary['received']));
    print '<article class="cpcc-chart-card cpcc-net-summary"><h3><i class="fas fa-chart-bar" aria-hidden="true"></i> '.$t('CPCCNetSummary').' <small>'.$currency.'</small></h3>';
    print '<div class="cpcc-bar-list">';
    foreach ($bars as $key=>[$label,$class]) {
        $percent = round((float)str_replace(',', '', $summary[$key]) * 100 / $scale, 2);
        print '<div class="cpcc-bar-row"><span>'.$t($label).'</span><div class="cpcc-bar-track" aria-hidden="true"><i class="'.$class.'" style="width:'.$percent.'%"></i></div><b dir="ltr">'.htmlspecialchars($summary[$key], ENT_QUOTES, 'UTF-8').'</b></div>';
    }
    print '</div><div class="cpcc-net-amount '.($summary['is_due'] ? 'is-due' : 'is-covered').'"><span>'.$t('CPCCNetDue').'</span><strong><bdi dir="ltr">'.$summary['net'].' '.$currency.'</bdi></strong></div></article>';
}

function cpcc_customer_home_finance($db, $conf, $customer)
{
    if (cpcc_customer_cash_published($conf)) {
        $result = cpcc_activity_home(cpcc_customer_activity($db, $conf, (int)$customer));
    } else {
        $result = cpcc_home_invoice_history($db, $conf, $customer);
    }
    $reader = new CpccActivityReadDatabase($db);
    $base = $conf->currency ?: 'USD';
    $invoices = cpcc_financial_invoice_totals(cpcc_financial_customer_invoices($reader, $customer, $base));
    $result['unpaid'] = cpcc_financial_unpaid_invoices($reader, $customer, $base);
    $result['credits'] = cpcc_financial_available_credits($reader, $customer, $base);
    $open = [];
    foreach ($result['unpaid'] as $inv) {
        $code = $inv['currency'];
        $open[$code] = ($open[$code] ?? 0.0) + (float)$inv['remaining'];
    }
    $result['unpaid_totals'] = $open;
    $summaryKey = $result['publication_pending'] ? 'invoice_summary' : 'net_summary';
    $result[$summaryKey] = cpcc_home_net_summary($invoices, $open, $result['credits']['totals'], $result['currencies']);
    return $result;
}

/** With Board publication off, only the pre-existing public invoice ledger is visible. */
function cpcc_home_invoice_history($db, $conf, $customer)
{
    $db = new CpccActivityReadDatabase($db);
    $result = ['publication_pending'=>true, 'mode'=>'invoice_credit', 'currencies'=>[], 'rows'=>[]];
    // Legacy history is independent of Board publishing.
    $rows = cpcc_financial_statement($db, (int)$customer, $conf->currency ?: 'USD', 0, '', true);
    $result['count'] = count($rows);
    foreach (cpcc_financial_summarize_rows($rows) as $code=>$amounts) {
        $result['currencies'][$code] = ['received'=>cpcc_portal_money($amounts['received']), 'spent'=>cpcc_portal_money($amounts['spent']), 'balance'=>cpcc_portal_money($amounts['available'])];
    }
    foreach ($rows as $row) {
        $day = substr($row['date'], 0, 10);
        $result['trend'][$row['currency']][$day] = ['date'=>$day,'bal'=>(float)$row['balance']];
        $result['rows'][] = ['date'=>$row['date'], 'direction'=>['C'=>'received','D'=>'spent','N'=>'memo'][$row['direction']],
            'currency'=>$row['currency'], 'amount'=>cpcc_portal_money($row['amount']), 'balance'=>cpcc_portal_money($row['balance']),
            'label'=>cpcc_financial_type_label($row['type'])];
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
    print '</nav>';
    $finance = $data['finance'];
    $summary = $finance['net_summary'] ?? $finance['invoice_summary'] ?? [];
    $isArHome = $langs->trans('DIRECTION') === 'rtl';
    $homeSocId = !empty($data['customer_id']) ? (int) $data['customer_id'] : (!empty($GLOBALS['user']->socid) ? (int) $GLOBALS['user']->socid : 0);

    // Live Smart Alerts strip (zero new tables — driven by actual invoices, shipments, and documents)
    $smartAlerts = array();
    $unpaidCheck = $finance['unpaid'] ?? [];
    if (!empty($unpaidCheck)) {
        $uSums = $finance['unpaid_totals'] ?? [];
        if (!$uSums) {
            foreach ($unpaidCheck as $u) {
                $c = $u['currency'] ?: 'USD';
                $uSums[$c] = ($uSums[$c] ?? 0.0) + (float)$u['remaining'];
            }
        }
        $hasCredit = (bool)array_intersect_key($finance['credits']['totals'] ?? [], $uSums);
        $uParts = array();
        foreach ($uSums as $c => $v) $uParts[] = number_format($v, 2, '.', ',').' '.$c;
        $smartAlerts[] = array(
            'level' => 'amber',
            'icon' => 'fa-file-invoice-dollar',
            'title' => $hasCredit ? $t('CPCCNetBeforeCredit')
                : ($isArHome ? (count($unpaidCheck) === 1 ? 'فاتورة مستحقة الدفع' : count($unpaidCheck).' فواتير مستحقة الدفع') : count($unpaidCheck).' unpaid invoice(s)'),
            'meta' => implode(' · ', $uParts),
            'cta' => $isArHome ? 'عرض الفواتير' : 'View invoices',
            'href' => $url('/chinaplanetcustomercenter/invoices.php'),
        );
    }
    $overdueShipCount = 0; $firstOverdueId = 0;
    foreach (($data['shipments'] ?? array()) as $sh) {
        $sd = cpcc_customer_home_days($sh['date_eta'] ?? '');
        if ($sd !== null && $sd < 0 && empty($sh['date_ata']) && (int) ($sh['fk_statut'] ?? 0) < 7) {
            $overdueShipCount++;
            if ($firstOverdueId === 0) $firstOverdueId = (int) $sh['rowid'];
        }
    }
    if ($overdueShipCount > 0) {
        $smartAlerts[] = array(
            'level' => 'amber',
            'icon' => 'fa-ship',
            'title' => $isArHome ? $overdueShipCount.' شحنة تجاوزت موعد الوصول المتوقع' : $overdueShipCount.' shipment(s) past ETA',
            'meta' => $isArHome ? 'وصول فعلي غير مؤكد بعد' : 'Arrival confirmation pending',
            'cta' => $isArHome ? 'متابعة الشحنة' : 'Track shipment',
            'href' => $firstOverdueId > 0 ? $url('/chinaplanetlogistics/card.php', ['id' => $firstOverdueId]) : $url('/chinaplanetlogistics/list.php', ['status' => 'active']),
        );
    }
    if ($homeSocId > 0 && function_exists('cpcc_portal_gallery_schema_ready') && cpcc_portal_gallery_schema_ready($GLOBALS['db'])) {
        $resConf = $GLOBALS['db']->query("SELECT COUNT(*) AS c FROM ".MAIN_DB_PREFIX."cpl_shipment_public_document WHERE entity=".(int)$GLOBALS['conf']->entity." AND fk_soc=".$homeSocId." AND status=1 AND customer_visible=1 AND source_origin='staff' AND item_kind='document' AND response_status='awaiting_confirmation'");
        $confCount = ($resConf && ($o = $GLOBALS['db']->fetch_object($resConf))) ? (int) $o->c : 0;
        if ($confCount > 0) {
            $smartAlerts[] = array(
                'level' => 'teal',
                'icon' => 'fa-file-signature',
                'title' => $isArHome ? $confCount.' مستندات بانتظار تأكيدك' : $confCount.' document(s) awaiting your confirmation',
                'meta' => $isArHome ? 'يرجى المراجعة والتأكيد أو طلب تعديل' : 'Review to confirm or request amendment',
                'cta' => $isArHome ? 'فتح المستندات' : 'Open documents',
                'href' => $url('/chinaplanetcustomercenter/documents.php', ['docfilter' => 'needs_confirmation']),
            );
        }
        $resUp = $GLOBALS['db']->query("SELECT COUNT(*) AS c FROM ".MAIN_DB_PREFIX."cpl_shipment_public_document WHERE entity=".(int)$GLOBALS['conf']->entity." AND fk_soc=".$homeSocId." AND status=1 AND customer_visible=1 AND source_origin='customer' AND (customer_upload_status IS NULL OR customer_upload_status='waiting_receive')");
        $upCount = ($resUp && ($o = $GLOBALS['db']->fetch_object($resUp))) ? (int) $o->c : 0;
        if ($upCount > 0) {
            $smartAlerts[] = array(
                'level' => 'blue',
                'icon' => 'fa-folder-open',
                'title' => $isArHome ? $upCount.' ملفات مرفوعة قيد المراجعة' : $upCount.' uploaded file(s) awaiting review',
                'meta' => $isArHome ? 'فريقنا يتابع استلام ومراجعة ملفاتك' : 'Our team is reviewing your uploads',
                'cta' => $isArHome ? 'عرض الملفات' : 'View files',
                'href' => $url('/chinaplanetcustomercenter/documents.php', ['docfilter' => 'with_docs']),
            );
        }
    }
    print '<section class="cpcc-home-alerts" aria-label="'.($isArHome ? 'التنبيهات والإجراءات المطلوبة' : 'Smart alerts and actions').'">';
    if (empty($smartAlerts)) {
        print '<div class="cpcc-alert-item is-ok"><span class="cpcc-alert-icon"><i class="fas fa-check-circle" aria-hidden="true"></i></span><div class="cpcc-alert-body"><strong>'.($isArHome ? 'كل شيء على ما يرام' : 'All caught up').'</strong><small>'.($isArHome ? 'لا توجد تنبيهات أو إجراءات مطلوبة حالياً.' : 'No pending alerts or actions right now.').'</small></div></div>';
    } else {
        print '<div class="cpcc-alerts-head"><i class="fas fa-bell" aria-hidden="true"></i> <strong>'.($isArHome ? 'تنبيهات تحتاج انتباهك' : 'Alerts needing attention').'</strong> <span class="cpcc-alerts-badge">'.count($smartAlerts).'</span></div>';
        print '<div class="cpcc-alerts-grid">';
        foreach ($smartAlerts as $al) {
            print '<article class="cpcc-alert-item is-'.$al['level'].'"><span class="cpcc-alert-icon"><i class="fas '.$al['icon'].'" aria-hidden="true"></i></span><div class="cpcc-alert-body"><strong>'.$e($al['title']).'</strong><small><bdi>'.$e($al['meta']).'</bdi></small></div><a class="cpcc-alert-cta" href="'.$al['href'].'">'.$e($al['cta']).'</a></article>';
        }
        print '</div>';
    }
    print '</section>';

    // SECTION 1: Finance Hub (Charts + Account Summary + Unpaid Invoices + Latest Movements)
    if ($finance && (!empty($finance['rows']) || !empty($summary))) {
        print '<div class="cpcc-home-charts">';
        $charts = $summary;
        foreach ($charts as $chartCur=>$amounts) {
            $balPoints = array_values($finance['trend'][$chartCur] ?? []);
            cpcc_home_net_card($chartCur, $amounts, $t);
            if (count($balPoints) >= 2) {
                $svgW = 460; $svgH = 150; $padX = 28; $padY = 20;
                $vals = array_column($balPoints, 'bal');
                $minV = min(0.0, min($vals));
                $maxV = max(1.0, max($vals));
                $span = max(1.0, $maxV - $minV);
                $n = count($balPoints);
                $coords = array();
                $dots = '';
                foreach ($balPoints as $i => $pt) {
                    $x = $padX + ($i / ($n - 1)) * ($svgW - 2 * $padX);
                    $y = $svgH - $padY - (($pt['bal'] - $minV) / $span) * ($svgH - 2 * $padY);
                    $coords[] = round($x, 1).','.round($y, 1);
                    $dots .= '<circle cx="'.round($x, 1).'" cy="'.round($y, 1).'" r="4.5" fill="#0e6277" stroke="#fff" stroke-width="2"><title>'.$e($pt['date']).': '.number_format($pt['bal'], 2).' '.$e($chartCur).'</title></circle>';
                }
                $linePts = implode(' ', $coords);
                $firstX = $padX; $lastX = $padX + ($svgW - 2 * $padX); $baseY = $svgH - $padY;
                $areaPts = $firstX.','.$baseY.' '.$linePts.' '.$lastX.','.$baseY;
                print '<article class="cpcc-chart-card"><h3><i class="fas fa-chart-line" aria-hidden="true"></i> '.($isArHome ? 'تطور الرصيد' : 'Balance Trend').' <small>'.$e($chartCur).'</small></h3>';
                print '<svg class="cpcc-spark-svg" viewBox="0 0 '.$svgW.' '.$svgH.'" role="img" aria-label="Balance trend">';
                print '<defs><linearGradient id="cpccBalGrad" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#0e6277" stop-opacity="0.28"/><stop offset="100%" stop-color="#0e6277" stop-opacity="0.02"/></linearGradient></defs>';
                print '<line x1="'.$padX.'" y1="'.$baseY.'" x2="'.$lastX.'" y2="'.$baseY.'" stroke="#dbe7ec" stroke-width="1"/>';
                print '<polygon points="'.$areaPts.'" fill="url(#cpccBalGrad)"/>';
                print '<polyline points="'.$linePts.'" fill="none" stroke="#0e6277" stroke-width="2.75" stroke-linejoin="round" stroke-linecap="round"/>';
                print $dots;
                print '</svg></article>';
            }
        }
        $stPrep = 0; $stTransit = 0; $stArrived = 0;
        foreach (($data['shipments'] ?? array()) as $sh) {
            $stCode = (int) ($sh['fk_statut'] ?? 0);
            if ($stCode >= 7) $stArrived++;
            elseif ($stCode >= 4) $stTransit++;
            else $stPrep++;
        }
        $stTotal = max(1, $stPrep + $stTransit + $stArrived);
        $circ = 2 * M_PI * 42;
        $segPrep = ($stPrep / $stTotal) * $circ;
        $segTransit = ($stTransit / $stTotal) * $circ;
        $segArrived = ($stArrived / $stTotal) * $circ;
        print '<article class="cpcc-chart-card"><h3><i class="fas fa-ship" aria-hidden="true"></i> '.($isArHome ? 'توزيع حالة الشحنات' : 'Shipment Status').' <small>'.($stPrep + $stTransit + $stArrived).'</small></h3>';
        print '<div class="cpcc-donut-wrap"><svg class="cpcc-donut-svg" viewBox="0 0 110 110" role="img" aria-label="Shipment status breakdown">';
        print '<circle cx="55" cy="55" r="42" fill="none" stroke="#edf2f5" stroke-width="14"/>';
        if ($stPrep > 0) print '<circle class="cpcc-donut-seg" cx="55" cy="55" r="42" fill="none" stroke="#d49a27" stroke-width="14" stroke-dasharray="'.round($segPrep, 1).' '.round($circ, 1).'" stroke-dashoffset="0" transform="rotate(-90 55 55)"><title>'.($isArHome ? 'قيد التجهيز' : 'Preparing').': '.$stPrep.'</title></circle>';
        if ($stTransit > 0) print '<circle class="cpcc-donut-seg" cx="55" cy="55" r="42" fill="none" stroke="#0e6277" stroke-width="14" stroke-dasharray="'.round($segTransit, 1).' '.round($circ, 1).'" stroke-dashoffset="'.round(-$segPrep, 1).'" transform="rotate(-90 55 55)"><title>'.($isArHome ? 'في الطريق' : 'In transit').': '.$stTransit.'</title></circle>';
        if ($stArrived > 0) print '<circle class="cpcc-donut-seg" cx="55" cy="55" r="42" fill="none" stroke="#157a49" stroke-width="14" stroke-dasharray="'.round($segArrived, 1).' '.round($circ, 1).'" stroke-dashoffset="'.round(-($segPrep + $segTransit), 1).'" transform="rotate(-90 55 55)"><title>'.($isArHome ? 'وصلت' : 'Arrived').': '.$stArrived.'</title></circle>';
        print '<text x="55" y="59" text-anchor="middle" font-size="22" font-weight="800" fill="#102f49">'.($stPrep + $stTransit + $stArrived).'</text></svg>';
        print '<ul class="cpcc-donut-legend"><li><i style="background:#d49a27"></i><span>'.($isArHome ? 'قيد التجهيز / جمارك' : 'Preparing').'</span><b>'.$stPrep.'</b></li><li><i style="background:#0e6277"></i><span>'.($isArHome ? 'في الطريق' : 'In transit').'</span><b>'.$stTransit.'</b></li><li><i style="background:#157a49"></i><span>'.($isArHome ? 'وصلت' : 'Arrived').'</span><b>'.$stArrived.'</b></li></ul></div></article>';
        print '</div>';
    }

    print '<div class="cpcc-home-finance-grid">';
    print '<section class="cpcc-home-finance" aria-labelledby="cpcc-home-finance-title"><div class="cpcc-home-section-head"><h2 id="cpcc-home-finance-title"><span class="cpcc-home-icon is-green" aria-hidden="true"><i class="fas fa-wallet"></i></span>'.$t('CPCCHomeAccount').'</h2><a href="'.$url('/chinaplanetcustomercenter/balance.php').'">'.$t('CPCCHomeOpenStatement').'</a></div>';
    if (!$finance) print '<p class="cpcc-home-message" role="status">'.$t('CPCCHomeUnavailable').'</p>';
    else {
        if ($finance['publication_pending']) print '<p class="cpcc-home-publication">'.$t('CPCCHomePublicationPending').'</p>';
        print '<p class="cpcc-home-caption">'.$t($finance['mode'] === 'cash' ? 'CPCCActivityIntro' : 'CPCCHomeCreditCoverage').'</p>';
        if (!$finance['currencies']) print '<div class="cpcc-home-empty"><p>'.$t('CPCCHomeNoPublishedCash').'</p><small>'.$t('CPCCHomeNoZeroBalance').'</small></div>';
        foreach ($finance['currencies'] as $code=>$totals) {
            print '<div class="cpcc-home-currency"><div><h3><bdi>'.$e($code).'</bdi></h3><a href="'.$url('/chinaplanetcustomercenter/balance.php', ['currency'=>$code]).'">'.$t('CPCCHomeDetails').'</a></div><dl>';
            $labels = $finance['mode'] === 'cash'
                ? ['balance'=>'CPCCActivityBalance','received'=>'CPCCActivityIn','allocated'=>'CPCCActivityAllocated','spent'=>'CPCCActivityOut']
                : ['balance'=>'CPCCHomeCreditBalance','received'=>'CPCCHomeCreditReceived','spent'=>'CPCCHomeCreditApplied'];
            foreach ($labels as $key=>$label) {
                print '<div><dt>'.$t($label).'</dt><dd><bdi>'.$e($totals[$key]).' <small>'.$e($code).'</small></bdi></dd></div>';
            }
            print '</dl></div>';
        }
        print '<p class="cpcc-home-caption">'.$t('CPCCHomeCurrencyNote').'</p>';
    }
    print '</section>';

    if ($finance) {
        $availCredits = $finance['credits'];
        print '<section class="cpcc-home-finance cpcc-home-credit-card">';
        print '<div class="cpcc-home-section-head"><h2><span class="cpcc-home-icon is-teal" aria-hidden="true"><i class="fas fa-piggy-bank"></i></span>'.($isArHome ? 'كاش متاح (غير مخصص)' : 'Available Advance Credit').'</h2><a href="'.$url('/chinaplanetcustomercenter/balance.php').'">'.$t('CPCCHomeDetails').'</a></div>';
        print '<p class="cpcc-home-caption">'.($isArHome ? 'دفعات مقدمة وأرصدة دائنة جاهزة للاستخدام في الفواتير القادمة، غير مربوطة بمشاريع محددة.' : 'Unallocated down payments and credits ready for future invoices (not tied to a specific project).').'</p>';
        if (empty($availCredits['rows'])) {
            print '<p class="cpcc-home-unpaid-empty">'.($isArHome ? 'لا يوجد رصيد مقدم غير مخصص حالياً.' : 'No unallocated advance credit right now.').'</p>';
        } else {
            print '<div class="cpcc-home-credit-totals">';
            foreach ($availCredits['totals'] as $ccur => $camt) {
                print '<strong class="cpcc-home-credit-sum"><bdi dir="ltr">'.number_format($camt, 2, '.', ',').' '.$e($ccur).'</bdi></strong>';
            }
            print '</div><ul class="cpcc-home-credit-list">';
            foreach (array_slice($availCredits['rows'], 0, 5) as $crow) {
                $cRef = trim((string) ($crow['source_ref'] ?? ''));
                $cLabel = $cRef !== '' ? $cRef : ($isArHome ? 'رصيد مقدم' : 'Advance credit');
                $cDate = !empty($crow['date']) ? substr((string) $crow['date'], 0, 10) : '';
                print '<li><span class="cpcc-credit-src"><bdi>'.$e($cLabel).'</bdi>'.($cDate !== '' ? '<small>'.$e($cDate).'</small>' : '').'</span><strong><bdi dir="ltr">'.number_format((float) $crow['amount'], 2, '.', ',').' '.$e($crow['currency']).'</bdi></strong></li>';
            }
            print '</ul>';
        }
        print '</section>';

        $unpaidRows = $unpaidCheck;
        $unpaidTotals = $uSums ?? [];
        print '<section class="cpcc-home-finance cpcc-home-unpaid-card">';
        print '<div class="cpcc-home-section-head"><h2><span class="cpcc-home-icon is-amber" aria-hidden="true"><i class="fas fa-file-invoice-dollar"></i></span>'.($isArHome ? 'فواتير مستحقة' : 'Unpaid Invoices').'</h2><a href="'.$url('/chinaplanetcustomercenter/invoices.php').'">'.$t('CPCCHomeViewAll').'</a></div>';
        if (empty($unpaidRows)) {
            print '<p class="cpcc-home-unpaid-empty">'.($isArHome ? 'لا توجد فواتير مستحقة حالياً.' : 'No unpaid invoices right now.').'</p>';
        } else {
            print '<div class="cpcc-home-unpaid-totals">';
            foreach ($unpaidTotals as $ucur => $uamt) {
                print '<strong class="cpcc-home-unpaid-sum"><bdi dir="ltr">'.number_format($uamt, 2, '.', ',').' '.$e($ucur).'</bdi></strong>';
            }
            print '</div><ul class="cpcc-home-unpaid-list">';
            foreach (array_slice($unpaidRows, 0, 5) as $uinv) {
                $uRef = $uinv['ref'] ?? '';
                $uRem = (float) ($uinv['remaining'] ?? 0);
                $uCur = !empty($uinv['currency']) ? $uinv['currency'] : 'USD';
                $uUrl = $url('/chinaplanetcustomercenter/invoice.php', ['id' => (int) ($uinv['id'] ?? 0)]);
                print '<li><a href="'.$uUrl.'"><bdi>'.$e($uRef).'</bdi></a><span class="cpcc-home-unpaid-amt"><bdi dir="ltr">'.number_format($uRem, 2, '.', ',').' '.$e($uCur).'</bdi></span></li>';
            }
            print '</ul>';
            foreach ($unpaidTotals as $code=>$amount) {
                $net = $summary[$code] ?? null;
                if (!$net || $net['credit'] === '0.00') continue;
                print '<div class="cpcc-net-breakdown"><div><span>'.$t('CPCCNetCredit').'</span><bdi dir="ltr">'.$net['credit'].' '.$e($code).'</bdi></div>';
                print '<div class="'.($net['is_due'] ? 'is-due' : 'is-covered').'"><span>'.$t('CPCCNetDue').'</span><bdi dir="ltr">'.$net['net'].' '.$e($code).'</bdi></div></div>';
            }
        }
        print '</section>';
    }
    print '</div>';

    if ($finance && $finance['rows']) {
        $refColLabel = $isArHome ? 'المشروع / المرجع' : 'Project / Reference';
        print '<section class="cpcc-home-transactions"><div class="cpcc-home-section-head"><h2><span class="cpcc-home-icon" aria-hidden="true"><i class="fas fa-exchange-alt"></i></span>'.$t('CPCCActivityRecent').' <small>('.count($finance['rows']).' / '.(int)$finance['count'].')</small>'.'</h2><a href="'.$url('/chinaplanetcustomercenter/balance.php').'">'.$t('CPCCHomeViewAll').'</a></div><div class="cpcc-table-wrap"><table class="cpcc-table"><thead><tr><th scope="col">'.$t('CPCCBoardCashDate').'</th><th scope="col">'.$t('CPCCBoardCashMovement').'</th><th scope="col">'.$e($refColLabel).'</th><th scope="col">'.$t('CPCCBoardCashAmount').'</th><th scope="col">'.$t('CPCCHomeRunningBalance').'</th></tr></thead><tbody>';
        foreach ($finance['rows'] as $row) {
            $isRecv = ($row['direction'] ?? '') === 'received';
            $sign = $row['direction'] === 'memo' ? '' : ($isRecv ? '+' : '−');
            $cls = ['received'=>'cpcc-tx-in','spent'=>'cpcc-tx-out','memo'=>'cpcc-tx-memo','allocated'=>'cpcc-tx-allocated'][$row['direction']];
            $refParts = [];
            foreach (($row['projects'] ?? []) as $pid => $plabel) {
                $cleanP = preg_replace('/^(.+)\s*·\s*\1$/u', '$1', trim((string) $plabel));
                $refParts[] = '<a class="cpcc-tx-ref-proj" href="'.$url('/chinaplanetcustomercenter/balance.php', ['projectid' => (int) $pid]).'"><bdi>'.$e($cleanP).'</bdi></a>';
            }
            foreach (($row['invoices'] ?? []) as $inv) {
                if (isset($inv['link']) && !$inv['link']) {
                    $refParts[] = '<span class="cpcc-tx-ref-inv"><bdi>'.$e($inv['ref']).'</bdi></span>';
                    continue;
                }
                $refParts[] = '<a class="cpcc-tx-ref-inv" href="'.$url('/chinaplanetcustomercenter/invoice.php', ['id' => (int) $inv['id']]).'"><bdi>'.$e($inv['ref']).'</bdi></a>';
            }
            if (!empty($row['source_ref'])) $refParts[] = '<span class="cpcc-tx-ref-proof"><bdi>'.$e($row['source_ref']).'</bdi></span>';
            $refHtml = $refParts ? implode(' ', $refParts) : '—';
            print '<tr><td>'.$date($row['date']).'</td><td><span class="cpcc-tx-badge '.$cls.'">'.(isset($row['label_key']) ? $t($row['label_key']) : $e($row['label'])).'</span></td><td class="cpcc-tx-refs">'.$refHtml.'</td><td class="'.$cls.'"><strong><bdi dir="ltr">'.$sign.$e($row['amount'].' '.$row['currency']).'</bdi></strong></td><td><strong><bdi dir="ltr">'.$e($row['balance'].' '.$row['currency']).'</bdi></strong></td></tr>';
        }
        print '</tbody></table></div></section>';
    }

    // SECTION 2: Projects
    print '<section class="cpcc-home-projects" aria-labelledby="cpcc-home-projects-title"><div class="cpcc-home-section-head"><div><h2 id="cpcc-home-projects-title"><span class="cpcc-home-icon is-green" aria-hidden="true"><i class="fas fa-project-diagram"></i></span>'.$t('CPCCHomeProjects').'</h2><p>'.$t('CPCCHomeProjectIntro').'</p></div><a href="'.$url('/chinaplanetcustomercenter/projects.php').'">'.$t('CPCCHomeViewAll').'</a></div>';
    if (!empty($data['unavailable']['projects'])) print '<p class="cpcc-home-message">'.$t('CPCCHomeUnavailable').'</p>';
    elseif (!$data['projects']) print '<p class="cpcc-home-empty">'.$t('CPCCHomeNoProjects').'</p>';
    foreach ($data['projects'] as $project) {
        print '<article class="cpcc-home-project"><div><h3><bdi>'.$e($project['title']).'</bdi></h3><small><bdi>'.$e($project['ref']).'</bdi></small></div><div class="cpcc-home-project-actions"><a href="'.$url('/chinaplanetcustomercenter/projects.php', ['project'=>(int)$project['rowid']]).'">'.$t('CPCCHomeOpenBoard').'</a><a class="cpcc-home-project-statement" href="'.$url('/chinaplanetcustomercenter/balance.php', ['projectid'=>(int)$project['rowid']]).'">'.$t('CPCCOpenProjectStatement').'</a></div></article>';
    }
    print '</section>';

    // SECTION 3: Shipments
    print '<section class="cpcc-home-shipments" aria-labelledby="cpcc-home-shipments-title"><div class="cpcc-home-section-head"><h2 id="cpcc-home-shipments-title"><span class="cpcc-home-icon" aria-hidden="true"><i class="fas fa-ship"></i></span>'.$t('CPCCHomeShipmentStatus').'</h2><a href="'.$url('/chinaplanetlogistics/list.php', ['status'=>'active']).'">'.$t('CPCCHomeViewAll').'</a></div>';
    if (!empty($data['unavailable']['shipments'])) print '<p class="cpcc-home-message" role="status">'.$t('CPCCHomeUnavailable').'</p>';
    elseif (!$data['shipments']) print '<p class="cpcc-home-empty">'.$t('CPCCHomeNoShipments').'</p>';
    else print '<div class="cpcc-home-shipments-grid">';
    foreach ($data['shipments'] as $shipment) {
        $days = cpcc_customer_home_days($shipment['date_eta']);
        $shipmentTitle = $shipment['project_title'] ?: ($shipment['container_no'] ?: $shipment['ref']);
        $shipmentSub = $shipment['container_no'] ?: $shipment['ref'];
        $showSub = (trim((string) $shipmentSub) !== '' && trim((string) $shipmentSub) !== trim((string) $shipmentTitle));
        print '<article class="cpcc-home-shipment"><header><div><a href="'.$url('/chinaplanetlogistics/card.php', ['id'=>(int)$shipment['rowid']]).'"><bdi>'.$e($shipmentTitle).'</bdi></a>'.($showSub ? '<small><bdi>'.$e($shipmentSub).'</bdi></small>' : '').'</div><span class="cpcc-home-status">'.$t('CPCCHomeStatus'.(int)$shipment['fk_statut']).'</span></header><dl>';
        print '<div><dt>'.$t('CPCCHomeETA').'</dt><dd>'.$date($shipment['date_eta']).'</dd>';
        if ($days !== null && empty($shipment['date_ata'])) print '<small class="cpcc-home-eta-pill'.($days < 0 ? ' is-overdue' : '').'">'.($days < 0 ? $t('CPCCHomeEtaOverdue', abs($days)) : $t('CPCCHomeEtaDays', $days)).'</small>';
        print '</div><div><dt>'.$t('CPCCHomeArrival').'</dt><dd>'.$date($shipment['date_ata']).'</dd></div><div><dt>'.$t('CPCCHomeFreeTime').'</dt><dd>'.$date($shipment['freetime_end']).'</dd></div></dl>';
        print '<footer><span>'.$t('CPCCHomeBL').' <bdi>'.$e($shipment['bl_no'] ?: '—').'</bdi></span><a class="cpcc-home-track-link" href="'.$url('/chinaplanetlogistics/card.php', ['id'=>(int)$shipment['rowid']]).'">'.$t('CPCCHomeTrackShipment').'</a></footer></article>';
    }
    if ($data['shipments']) print '</div>';
    print '</section>';
    print '<nav class="cpcc-home-more" aria-label="'.$t('CPCCHomeMore').'">';
    $moreIcons = ['invoices'=>'fa-file-invoice-dollar','quotations'=>'fa-file-signature','reports'=>'fa-clipboard-check','documents'=>'fa-folder-open'];
    foreach (['invoices'=>['CPCCHomeInvoices','invoices.php'],'quotations'=>['CPCCHomeQuotations','quotations.php'],'reports'=>['CPCCHomeReports','operation_reports.php'],'documents'=>['CPCCHomeDocuments','documents.php']] as $key=>$item) print '<a href="'.$url('/chinaplanetcustomercenter/'.$item[1]).'"><i class="fas '.$moreIcons[$key].'" aria-hidden="true"></i> '.$t($item[0]).' <span>'.$count($key).'</span></a>';
    print '<a href="'.$url('/chinaplanetcustomercenter/orders.php').'"><i class="fas fa-headset" aria-hidden="true"></i> '.$t('CPCCHomeSupport').'</a></nav></main>';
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
