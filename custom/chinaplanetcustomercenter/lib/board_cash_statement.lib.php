<?php
require_once __DIR__.'/../../chinaplanetoperations/class/CustomerFinanceLink.class.php';
require_once __DIR__.'/../../chinaplanetoperations/class/CustomerAccountPolicy.class.php';
require_once __DIR__.'/customer_activity.lib.php';

function cpcc_board_cash_totals(array $rows): array
{
    $empty = ['received'=>'0','spent'=>'0','balance'=>'0'];
    $base = $empty;
    $original = [];
    foreach ($rows as $row) {
        $key = $row['direction'];
        $currency = $row['currency'];
        $base[$key] = bcadd($base[$key], $row['base_minor'], 0);
        if (!isset($original[$currency])) $original[$currency] = $empty;
        $original[$currency][$key] = bcadd($original[$currency][$key], $row['original_minor'], 0);
    }
    $base['balance'] = bcsub($base['received'], $base['spent'], 0);
    foreach ($original as &$total) $total['balance'] = bcsub($total['received'], $total['spent'], 0);
    unset($total);
    ksort($original);
    return ['base'=>$base,'original'=>$original];
}

/** Finance filters use the same reviewed rows for display, print and download. */
function cpcc_board_cash_filter(array $rows, string $from, string $to, string $currency): array
{
    return array_values(array_filter($rows, static function (array $row) use ($from, $to, $currency) {
        return ($from === '' || $row['date'] >= $from) && ($to === '' || $row['date'] <= $to)
            && ($currency === '' || $currency === $row['currency']);
    }));
}

function cpcc_board_cash_statement($db, $conf, $user, bool $external): void
{
    global $langs;
    $langs->load('chinaplanetcustomercenter@chinaplanetcustomercenter');
    $t = static function ($key) use ($langs) { return dol_escape_htmltag($langs->trans($key)); };
    $escape = 'dol_escape_htmltag';
    $customer = $external ? (int)$user->socid : GETPOSTINT('socid');
    $projectValue = GETPOST('projectid', 'none');
    $format = GETPOST('format', 'none');
    $project = null;
    $policy = null;
    header('Cache-Control: private, no-store');
    if ($customer <= 0 || !is_string($projectValue) || !preg_match('/^(?:0|[1-9][0-9]{0,9})?$/D', $projectValue)
        || !in_array($format, ['', 'csv', 'print'], true)) cpcc_portal_access_denied($user, 'balance');
    $projectId = (int)$projectValue;

    try {
        if (!$external) {
            $policy = new CustomerAccountPolicy($db, $user, (int)$conf->entity);
            $policy->scope($customer, $projectId);
            if ($format !== '') $policy->requireRight('export');
        }
        if ($projectId > 0) {
            $project = cpcc_financial_statement_project($db, $customer, $projectId);
            if (!$project) cpcc_portal_access_denied($user, 'balance');
        }
    } catch (Throwable $error) {
        cpcc_portal_access_denied($user, 'balance');
    }

    $from = GETPOST('from', 'none');
    $to = GETPOST('to', 'none');
    foreach ([$from,$to] as $date) {
        if (!is_string($date) || ($date !== '' && (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $parts)
            || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])))) {
            http_response_code(400);
            print $t('CPCCBoardCashInvalidDates');
            return;
        }
    }
    if ($from !== '' && $to !== '' && $from > $to) {
        http_response_code(400);
        print $t('CPCCBoardCashInvalidDates');
        return;
    }
    $currency = GETPOST('currency', 'none');
    if (!is_string($currency) || ($currency !== '' && !preg_match('/^[A-Za-z]{3}$/D', $currency))) {
        http_response_code(400);
        print $t('CPCCBoardCashUnavailable');
        return;
    }
    $currency = $external ? cpcc_financial_currency($currency, '') : strtoupper($currency);
    $finance = new CustomerFinanceLink($db, (int)$conf->entity, $conf->currency ?? 'USD');
    try {
        // Staff reports retain their separate project/task policy and reviewed-only source.
        $load = static function ($id) use ($external,$finance,$policy,$customer,$db,$conf) {
            return $external ? cpcc_customer_activity($db, $conf, $customer, $id)
                : $finance->rows($customer, $id, $policy);
        };
        $allForProjects = $projectId > 0 ? $load(0) : null;
        $all = $load($projectId);
    } catch (InternalTaskAccessException $error) {
        cpcc_portal_access_denied($user, 'balance');
    } catch (Throwable $error) {
        if ((int)$error->getCode() === 403) cpcc_portal_access_denied($user, 'balance');
        http_response_code(503);
        print $t('CPCCBoardCashUnavailable');
        return;
    }
    $projects = [];
    foreach ($all as $movement) $projects += $movement['projects'];
    asort($projects, SORT_NATURAL | SORT_FLAG_CASE);
    $rows = cpcc_board_cash_filter($all, $from, $to, $currency);
    $totals = $external ? ['original'=>cpcc_activity_totals($rows)] : cpcc_board_cash_totals($rows);
    $money = static function ($minor) {
        return $minor === null ? '—' : cpcc_activity_money($minor);
    };
    $rateFmt = static function ($rate) {
        if ($rate === null) return '—';
        $s = str_contains((string)$rate, '.') ? rtrim(rtrim((string)$rate, '0'), '.') : (string)$rate;
        return $s === '' ? '0' : (strpos($s, '.') === false ? $s.'.00' : $s);
    };
    $rowLabel = static function ($row) use ($langs) {
        if (isset($row['label_key'])) return $langs->trans($row['label_key']);
        if ($row['kind'] === 'refund') return $langs->trans('CPCCBoardCashRefund');
        return $langs->trans($row['direction'] === 'received' ? 'CPCCBoardCashReceived' : 'CPCCBoardCashSpent');
    };
    $columns = ['CPCCBoardCashDate','CPCCBoardCashMovement','CPCCBoardCashAmount','CPCCBoardCashCurrency','CPCCBoardCashFx','CPCCBoardCashFxDate','CPCCBoardCashUsd'];

    $showRates = !$external || (bool)array_diff(array_column($rows, 'currency'), ['USD']);
    if (!$showRates) $columns = array_slice($columns, 0, 4);
    if ($external) {
        $columns[] = 'CPCCActivityImpact';
        $columns[] = 'CPCCActivityRunning';
    }
    $running = [];
    $values = static function ($row) use ($external,$money,$rowLabel,$rateFmt,$showRates,&$running) {
        $code = $row['currency'];
        $cells = [$row['date'],$rowLabel($row),$money($row['original_minor']),$code];
        if ($showRates) {
            $cells[] = $rateFmt($row['rate']);
            $cells[] = $row['rate_date'] ?? '—';
            $cells[] = $money($row['base_minor']);
        }
        if ($external) {
            $impact = cpcc_activity_delta($row);
            $running[$code] = bcadd($running[$code] ?? '0', $impact, 0);
            $cells[] = $money($impact);
            $cells[] = $money($running[$code]);
        }
        return $cells;
    };

    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="customer-cash-statement.csv"');
        $output = fopen('php://output', 'w');
        fwrite($output, "\xEF\xBB\xBF");
        $headers = array_map([$langs, 'trans'], $columns);
        if ($external) $headers[] = $langs->trans('CPCCActivityReference');
        fputcsv($output, $headers, ',', '"', '');
        foreach ($rows as $row) {
            $cells = $values($row);
            if ($external) {
                $refs = array_merge(array_values($row['projects']),array_column($row['invoices'],'ref'),[$row['source_ref'] ?? '']);
                $ref = implode(' / ', array_filter($refs));
                $cells[] = preg_match('/^[\\s\\x00-\\x1f]*[=+@-]/u',$ref) ? "'".$ref : $ref;
            }
            fputcsv($output, $cells, ',', '"', '');
        }
        fclose($output);
        return;
    }

    $params = ['view'=>'board_cash'];
    $language = function_exists('cpcc_ui_language_parameter') ? cpcc_ui_language_parameter() : GETPOST('lang', 'aZ09');
    if (in_array($language, ['ar_SA','en_US'], true)) $params['lang'] = $language;
    if ($project) $params['projectid'] = $projectId;
    $filters = array_filter(['from'=>$from,'to'=>$to,'currency'=>$currency], static function ($v) { return $v !== ''; });
    $url = static function ($query) use ($external, $customer) {
        return dol_escape_htmltag(cpcc_portal_scoped_url('/chinaplanetcustomercenter/balance.php', $external, $customer, $query));
    };
    $assets = [cpcc_portal_asset('/custom/chinaplanetcustomercenter/css/customer_dashboard.css'),'/custom/chinaplanetcustomercenter/css/funding.css'];
    $pageTitle = $external ? 'CPCCActivityTitle' : 'CPCCBoardCashTitle';
    llxHeader('', $langs->trans($pageTitle), '', '', 0, 0, [], $assets);
    if ($external && $format !== 'print') cpcc_portal_navigation($user, 'balance');
    $dir = $langs->trans('DIRECTION') === 'rtl' ? 'rtl' : 'ltr';
    print '<main class="cpcc-dashboard" dir="'.$dir.'"><header class="cpcc-page-head"><div><h1>'.$t($pageTitle).'</h1>';
    if ($project) print '<p>'.$escape($project->title).' · '.$escape($project->ref).'</p>';
    print '<p>'.$t($external ? 'CPCCActivityIntro' : 'CPCCBoardCashCoverage').'</p></div></header>';
    if (!$external && $format !== 'print') {
        $ledger = dol_buildpath('/chinaplanetoperations/tasks/account.php',1).'?customer='.$customer
            .($projectId ? '&project='.$projectId : '').'&view=ledger';
        print '<p>'.($dir==='rtl'?'يعرض هذا الكشف الحركات المعتمدة فقط. راجع الحركات المعلقة في السجل الداخلي.':'This statement shows approved movements only. Pending movements remain in the internal ledger.').'</p>';
        print '<a class="button" href="'.$escape($ledger).'">'.($dir==='rtl'?'فتح السجل الداخلي':'Open internal ledger').'</a>';
    }
    if ($format !== 'print') {
        print '<div class="cpcc-balance-pills">';
        if ($project) print '<a href="'.$url(['view'=>'board_cash']).'">'.$t('CPCCAllProjectStatements').'</a>';
        if ($external || cpcc_portal_has_any_right($user, [['chinaplanetcustomercenter','read']])) {
            print '<a href="'.$url(['view'=>'invoice_credit']).'">'.$t('CPCCFundsHistory').'</a>';
        }
        print '</div>';
        print '<form method="get" action="'.$url([]).'" class="cpcc-stmt-filters">';
        if (!in_array($language, ['ar_SA','en_US'], true)) $language = '';
        foreach (['view'=>'board_cash'] + (!$external ? ['socid'=>$customer] : []) + ($language !== '' ? ['lang'=>$language] : []) as $key=>$value) {
            print '<input type="hidden" name="'.$escape($key).'" value="'.$escape((string)$value).'">';
        }
        if ($allForProjects !== null) {
            foreach ($allForProjects as $pRow) {
                if (!empty($pRow['projects'])) {
                    foreach ($pRow['projects'] as $pid => $plabel) {
                        $projects[(int) $pid] = $plabel;
                    }
                }
            }
        }
        if ($project || $projects) {
            print '<label><span>'.$t('CPCCBoardCashProject').'</span><select name="projectid"><option value="0">'.$t('CPCCBoardCashAllProjects').'</option>';
            if ($project) {
                $pRef = trim((string) $project->ref);
                $pTitle = trim((string) $project->title);
                $projects[$projectId] = ($pTitle !== '' && $pTitle !== $pRef) ? $pRef.' · '.$pTitle : $pRef;
            }
            foreach ($projects as $id=>$label) {
                $cleanLabel = preg_replace('/^(.+)\s*·\s*\1$/u', '$1', trim((string) $label));
                print '<option value="'.(int)$id.'"'.((int)$id === $projectId ? ' selected' : '').'>'.$escape($cleanLabel).'</option>';
            }
            print '</select></label>';
        }
        print '<label><span>'.$t('CPCCBoardCashFrom').'</span><input type="date" name="from" value="'.$escape($from).'"></label>';
        print '<label><span>'.$t('CPCCBoardCashTo').'</span><input type="date" name="to" value="'.$escape($to).'"></label>';
        print '<label><span>'.$t('CPCCBoardCashCurrency').'</span><select name="currency"><option value="">'.$t('CPCCStatementAllCurrencies').'</option>';
        foreach (array_unique(array_column($allForProjects !== null ? $allForProjects : $all, 'currency')) as $code) {
            print '<option value="'.$escape($code).'"'.($code === $currency ? ' selected' : '').'>'.$escape($code).'</option>';
        }
        print '</select></label><button type="submit" class="cpcc-stmt-apply">'.$t('CPCCBoardCashFilter').'</button></form>';
        print '<div class="cpcc-balance-pills"><a href="'.$url($params + $filters + ['format'=>'print']).'">'.$t('CPCCBoardCashPrint').'</a>';
        print '<a href="'.$url($params + $filters + ['format'=>'csv']).'">'.$t('CPCCBoardCashDownload').'</a></div>';
    }
    if ($external && $rows) {
        $labels = ['received'=>'CPCCActivityIn','allocated'=>'CPCCActivityAllocated','spent'=>'CPCCActivityOut','balance'=>'CPCCActivityNet'];
        foreach ($totals['original'] as $code=>$total) {
            print '<section class="cpcc-currency-block cpcc-activity-totals"><h2><bdi>'.$escape($code).'</bdi> · '.$t('CPCCActivitySummary').'</h2><dl>';
            foreach ($labels as $key=>$label) {
                print '<div><dt>'.$t($label).'</dt><dd dir="ltr">'.$money($total[$key]).'</dd></div>';
            }
            print '</dl></section>';
        }
    } elseif ($rows) {
        $onlyUsd = count($totals['original']) === 1 && isset($totals['original']['USD']);
        $sections = $onlyUsd ? [] : [['USD · '.$t('CPCCBoardCashUsd'), $totals['base']]];
        foreach ($totals['original'] as $code=>$total) $sections[] = [$escape($code).' · '.$t('CPCCBoardCashOriginal'), $total];
        foreach ($sections as [$title,$total]) {
            print '<section class="cpcc-currency-block"><h2>'.$title.'</h2><dl>';
            foreach (['received'=>'CPCCBoardCashReceived','spent'=>'CPCCBoardCashSpent','balance'=>'CPCCBoardCashBalance'] as $key=>$label) {
                print '<dt>'.$t($label).'</dt><dd>'.$escape($money($total[$key])).'</dd>';
            }
            print '</dl></section>';
        }
    }
    if ($format === '' && ($external && !$projectId && !$filters) && function_exists('cpcc_financial_available_credits')) {
        $availCredits = cpcc_financial_available_credits($db, $customer, $conf->currency ?: 'USD');
        $isArStmt = function_exists('cpcc_portal_is_arabic') ? cpcc_portal_is_arabic() : (strpos($langs->defaultlang, 'ar') === 0);
        print '<section class="cpcc-credit-stmt-card"><div class="cpcc-credit-stmt-head"><div><h2>'.($isArStmt ? 'كاش متاح / رصيد مقدم غير مخصص (غير مربوط بمشاريع)' : 'Available Advance Credit (unallocated)').'</h2><p>'.($isArStmt ? 'دفعات مقدمة وأرصدة دائنة متاحة في دوليبار وجاهزة لتغطية الفواتير القادمة.' : 'Unconsumed deposits and credits in Dolibarr ready for future invoices.').'</p></div></div>';
        if (empty($availCredits['rows'])) {
            print '<p class="cpcc-unpaid-stmt-empty">'.($isArStmt ? 'لا يوجد رصيد مقدم غير مخصص حالياً.' : 'No unallocated advance credit right now.').'</p>';
        } else {
            print '<div class="cpcc-credit-stmt-totals">';
            foreach ($availCredits['totals'] as $ccur => $camt) {
                print '<strong><bdi dir="ltr">'.number_format($camt, 2, '.', ',').' '.$escape($ccur).'</bdi></strong>';
            }
            print '</div><ul class="cpcc-credit-stmt-list">';
            foreach ($availCredits['rows'] as $crow) {
                $cRef = trim((string) ($crow['source_ref'] ?? ''));
                $cLabel = $cRef !== '' ? $cRef : ($isArStmt ? 'رصيد مقدم' : 'Advance credit');
                $cDate = !empty($crow['date']) ? substr((string) $crow['date'], 0, 10) : '';
                print '<li><span><bdi>'.$escape($cLabel).'</bdi>'.($cDate !== '' ? ' <small>'.$escape($cDate).'</small>' : '').'</span><strong><bdi dir="ltr">'.number_format((float) $crow['amount'], 2, '.', ',').' '.$escape($crow['currency']).'</bdi></strong></li>';
            }
            print '</ul>';
        }
        print '</section>';
    }
    if ($format === '' && ($external && !$filters) && function_exists('cpcc_financial_unpaid_invoices')) {
        $unpaidInvoices = cpcc_financial_unpaid_invoices($db, $customer, $conf->currency ?: 'USD');
        if ($projectId > 0) {
            $unpaidInvoices = array_values(array_filter($unpaidInvoices, function ($r) use ($projectId) {
                return (int) ($r['project_id'] ?? 0) === $projectId;
            }));
        }
        $unpaidSums = array();
        foreach ($unpaidInvoices as $uinv) {
            $ucur = !empty($uinv['currency']) ? $uinv['currency'] : 'USD';
            $unpaidSums[$ucur] = ($unpaidSums[$ucur] ?? 0.0) + (float) ($uinv['remaining'] ?? 0);
        }
        $isArStmt = function_exists('cpcc_portal_is_arabic') ? cpcc_portal_is_arabic() : (strpos($langs->defaultlang, 'ar') === 0);
        $invoicesUrl = dol_buildpath('/chinaplanetcustomercenter/invoices.php', 1).(!$external ? '?socid='.$customer : '');
        print '<section class="cpcc-unpaid-stmt-card"><div class="cpcc-unpaid-stmt-head"><div><h2>'.($isArStmt ? 'فواتير مستحقة (غير مخصومة من النقدية)' : 'Unpaid Invoices (separate from cash)').'</h2><p>'.($isArStmt ? 'الفواتير المعتمدة التي لم يُسجّل سدادها بعد.' : 'Validated invoices awaiting payment.').'</p></div><a class="cpcc-unpaid-stmt-link" href="'.$escape($invoicesUrl).'">'.($isArStmt ? 'عرض كل الفواتير' : 'View all invoices').'</a></div>';
        if (empty($unpaidInvoices)) {
            print '<p class="cpcc-unpaid-stmt-empty">'.($isArStmt ? 'لا توجد فواتير مستحقة حالياً.' : 'No unpaid invoices right now.').'</p>';
        } else {
            print '<div class="cpcc-unpaid-stmt-totals">';
            foreach ($unpaidSums as $ucur => $uamt) {
                print '<strong><bdi dir="ltr">'.number_format($uamt, 2, '.', ',').' '.$escape($ucur).'</bdi></strong>';
            }
            print '</div><ul class="cpcc-unpaid-stmt-list">';
            foreach ($unpaidInvoices as $uinv) {
                $uRef = $uinv['ref'] ?? '';
                $uRem = (float) ($uinv['remaining'] ?? 0);
                $uCur = !empty($uinv['currency']) ? $uinv['currency'] : 'USD';
                $uUrl = dol_buildpath('/chinaplanetcustomercenter/invoice.php', 1).'?id='.(int) ($uinv['id'] ?? 0).(!$external ? '&socid='.$customer : '');
                print '<li><a href="'.$escape($uUrl).'"><bdi>'.$escape($uRef).'</bdi></a>'.(!empty($uinv['project_ref']) ? '<small><bdi>'.$escape($uinv['project_ref']).'</bdi></small>' : '').'<span><bdi dir="ltr">'.number_format($uRem, 2, '.', ',').' '.$escape($uCur).'</bdi></span></li>';
            }
            print '</ul>';
        }
        print '</section>';
    }
    $isArTbl = function_exists('cpcc_portal_is_arabic') ? cpcc_portal_is_arabic() : (strpos($langs->defaultlang, 'ar') === 0);
    $refHdr = $isArTbl ? 'المشروع / المرجع' : 'Project / Reference';
    $movTitle = $isArTbl ? 'الحركات المالية المراجعة' : 'Reviewed Cash Movements';
    $movSub = $isArTbl
        ? 'يعرض جميع الحركات المنشورة والمراجعة للعميل ('.count($rows).' حركة مطابقة للفلتر الحالي).'
        : 'Showing all published reviewed cash movements ('.count($rows).' matching current filters).';
    if ($external) {
        $movTitle = $langs->trans('CPCCActivityRows');
        $movSub = $langs->trans('CPCCActivityHint');
    }
    print '<section class="cpcc-stmt-movements-head"><div><h2><i class="fas fa-exchange-alt" aria-hidden="true"></i> '.$escape($movTitle).' <span class="cpcc-stmt-count">'.count($rows).'</span></h2><p>'.$escape($movSub).'</p></div></section>';
    print '<div class="cpcc-table-wrap"><table class="cpcc-table statement"><thead><tr>';
    foreach ($columns as $column) print '<th scope="col">'.$t($column).'</th>';
    print '<th scope="col">'.$escape($refHdr).'</th>';
    print '</tr></thead><tbody>';
    if (!$rows) print '<tr><td colspan="'.(count($columns)+1).'">'.$t('CPCCStatementNoMovements').'</td></tr>';
    foreach ($rows as $row) {
        print '<tr>';
        foreach ($values($row) as $index=>$value) {
            $class = $external && $index === 1 ? ' class="cpcc-flow-'.$escape($row['direction']).'"' : '';
            print '<td'.$class.'><bdi>'.$escape($value).'</bdi></td>';
        }
        $refParts = [];
        foreach (($row['projects'] ?? []) as $pid => $plabel) {
            $cleanP = preg_replace('/^(.+)\s*·\s*\1$/u', '$1', trim((string) $plabel));
            $refParts[] = '<a class="cpcc-tx-ref-proj" href="'.$url(['view'=>'board_cash','projectid'=>(int)$pid]).'"><bdi>'.$escape($cleanP).'</bdi></a>';
        }
        foreach (($row['invoices'] ?? []) as $inv) {
            if (isset($inv['link']) && !$inv['link']) {
                $refParts[] = '<span class="cpcc-tx-ref-inv"><bdi>'.$escape($inv['ref']).'</bdi></span>';
                continue;
            }
            $invUrl = dol_buildpath('/chinaplanetcustomercenter/invoice.php', 1).'?id='.(int)$inv['id'].(!$external ? '&socid='.$customer : '');
            $refParts[] = '<a class="cpcc-tx-ref-inv" href="'.$escape($invUrl).'"><bdi>'.$escape($inv['ref']).'</bdi></a>';
        }
        if (!empty($row['source_ref'])) $refParts[] = '<span class="cpcc-tx-ref-proof"><bdi>'.$escape($row['source_ref']).'</bdi></span>';
        if (empty($row['invoices']) && strpos((string) ($row['source_key'] ?? ''), 'proof:') === 0) {
            $refParts[] = '<span class="cpcc-tx-ref-proof"><bdi>'.$escape(substr((string) $row['source_key'], 6)).'</bdi></span>';
        }
        print '<td class="cpcc-tx-refs">'.($refParts ? implode(' ', $refParts) : '—').'</td>';
        print '</tr>';
    }
    print '</tbody></table></div></main>';
    llxFooter();
}
