<?php
require $_SERVER['DOCUMENT_ROOT'].'/main.inc.php';
require_once __DIR__.'/../lib/account_bootstrap.lib.php';
require_once __DIR__.'/../class/CustomerAccountExport.class.php';
require_once __DIR__.'/../class/CustomerAccountView.class.php';
require_once __DIR__.'/../class/CustomerAccountSummary.class.php';
require_once __DIR__.'/../class/CustomerOrderBalance.class.php';
try {
    $service=cpo_account_service($db,$user,$conf);$customer=GETPOSTINT('customer');$project=GETPOSTINT('project');$task=GETPOSTINT('task');
    header('Cache-Control: private, no-store');
    $statement=$service->statement($customer,$project,$task);
    if (GETPOSTINT('finance_candidates') > 0) {
        header('Content-Type: application/json; charset=utf-8');
        try {
            if (!CustomerFinanceLink::enabled($conf) || !$statement['permissions']['post']
                || (empty($user->admin) && (!$user->hasRight('facture','lire') || !$user->hasRight('banque','lire')))) {
                throw new RuntimeException('Payment lookup unavailable.',403);
            }
            $entry = null;
            foreach ($statement['rows'] as $row) if ($row['id'] === GETPOSTINT('finance_candidates')) $entry = $row;
            if (!$entry || $entry['partial']) throw new RuntimeException('Choose the complete posted entry.',403);
            $finance = new CustomerFinanceLink($db, (int)$conf->entity, $conf->currency ?? 'USD');
            echo json_encode(['ok'=>true,'payments'=>$finance->paymentCandidates($customer,$entry)], JSON_THROW_ON_ERROR);
        } catch (Throwable $error) {
            http_response_code($error->getCode()===403?403:503);
            echo json_encode(['ok'=>false]);
        }
        $db->close();exit;
    }
    if(GETPOSTINT('audit')===1){$events=$service->auditTrail($customer,$project,$task);echo '<!doctype html><meta charset="utf-8"><title>Account audit</title><h1>Account audit history — latest 200 events</h1>';foreach($events as $event){echo '<details><summary>'.htmlspecialchars($event['date_creation'].' · '.$event['action'].' · User #'.$event['fk_user'].' · Entry #'.$event['fk_entry'].' · '.$event['reason'],ENT_QUOTES,'UTF-8').'</summary><pre>'.htmlspecialchars(json_encode(json_decode($event['detail_json'],true),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE),ENT_QUOTES,'UTF-8').'</pre></details>';}$db->close();exit;}
    $format=GETPOST('format','alpha');
    if($format){if(!$statement['permissions']['export'])throw new RuntimeException('Finance export access denied.',403);}
    if ($format && !in_array($format, ['xlsx','print'], true)) throw new InvalidArgumentException('Unknown export format.');
    $statement['order_balances'] = (new CustomerOrderBalance($db, $user, $conf))
        ->forStatement($statement, dol_print_date(dol_now(), '%Y-%m-%d','tzuser'));
    if (!$task && isModEnabled('chinaplanetcustomercenter') && isModEnabled('facture')
        && (!empty($user->admin) || ($user->hasRight('chinaplanetcustomercenter','read') && $user->hasRight('facture','lire')))) {
        try {
            require_once __DIR__.'/../../chinaplanetcustomercenter/lib/financial.lib.php';
            $invoiceRows=cpcc_financial_customer_invoices($db,$customer,$conf->currency,$project);
            require_once __DIR__.'/../class/BoardFinance.class.php';
            $book=new BoardFinance($db,$user,$conf);
            $invoiceStates=$book->invoiceStates($customer,$project);
            $invoiceRows=array_values(array_filter($invoiceRows,static fn($r)=>isset($invoiceStates[$r['id']])));
            if (count($invoiceRows)!==count($invoiceStates)) {
                throw new RuntimeException('Invoice projection incomplete');
            }
            $canPay=!$format && (!empty($user->admin)||$user->hasRight('facture','paiement'));
            foreach ($invoiceRows as $n=>$invoice) {
                $invoiceRows[$n]['canPay']=$canPay && (int)$invoiceStates[$invoice['id']]===1
                    && $invoice['status']!=='paid' && $invoice['remaining']>0;
            }
            $statement['invoices']=array_map(static fn($row)=>array_intersect_key($row,array_flip(['id','ref','currency','total','paid','remaining','canPay'])), $invoiceRows);
        } catch (Throwable $invoiceError) {
            dol_syslog('Customer invoice summary unavailable ('.get_class($invoiceError).')',LOG_ERR);
            $statement['invoices_unavailable']=true;
        }
    }
    if($format==='xlsx'){header('Cache-Control: no-store');header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');header('Content-Disposition: attachment; filename="customer-account.xlsx"');echo CustomerAccountExport::xlsx($statement);$db->close();exit;}
    $options=$format==='print'?['projects'=>[],'tasks'=>[]]:$service->options($customer);
    $financeLink = [];
    if ($format === '' && CustomerFinanceLink::enabled($conf)) {
        try {
            $finance = new CustomerFinanceLink($db, (int)$conf->entity, $conf->currency ?? 'USD');
            $financeLink = [
                'reviewed'=>$finance->reviewedVersions($customer),
                'states'=>$finance->reviewStates($customer,$statement['rows']),
                'customer_enabled'=>!empty($conf->global->CPCC_BOARD_CASH_CUSTOMER_ENABLED),
                'payment_lookup'=>!empty($user->admin) || ($user->hasRight('facture','lire') && $user->hasRight('banque','lire')),
                'url'=>dol_buildpath('/chinaplanetcustomercenter/balance.php', 1).'?view=board_cash&socid='.$customer.($project ? '&projectid='.$project : ''),
            ];
        } catch (RuntimeException $error) {
            setEventMessages($langs->trans('Error'), null, 'warnings');
        }
    }
    $config=['token'=>newToken(),'customer'=>$customer,'project'=>$project,'task'=>$task,'user'=>(int)$user->id,'entity'=>(int)$conf->entity,'lang'=>strpos($langs->defaultlang,'ar')===0?'ar':'en','print'=>$format==='print','api'=>'account_api.php','options'=>$options];
    $config['finance_link']=$financeLink;
    $config['companyName']=$mysoc->name??'';
    $config['today']=dol_print_date(dol_now(),'%Y-%m-%d','tzuser');
    if ($format==='' && isModEnabled('chinaplanetcustomercenter')) {
        $can=static function (...$keys) use ($user) {return !empty($user->admin) || $user->hasRight(...$keys);};
        $adminPath='/chinaplanetcustomercenter/admin/';
        $tools=[];
        $langQuery=$config['lang']==='ar'?'&lang=ar_SA':'';
        if ($can('chinaplanetcustomercenter','financial_write') || $can('chinaplanetcustomercenter','financial_read')) {
            $tools['funds']=dol_buildpath($adminPath.'managed_funds.php',1).'?view=tools&socid='.$customer.$langQuery;
        }
        if ($can('chinaplanetcustomercenter','write')) {
            if (is_file(__DIR__.'/../../chinaplanetcustomercenter/admin/financial_portfolio.php') && isModEnabled('invoice') && $can('chinaplanetcustomercenter','read') && $can('facture','lire') && $can('societe','lire')) {
                $tools['statement']=dol_buildpath($adminPath.'financial_portfolio.php',1).'?view=account&socid='.$customer.$langQuery;
                if ($can('facture','paiement') && $can('chinaplanetcustomercenter','financial_write')) {
                    $tools['receive']=$tools['statement'].'#receive';
                }
            }
            foreach (['fx','commitment','settlement','opening'] as $tool) {
                $tools[$tool]=dol_buildpath($adminPath.'financial.php',1).'?tool='.$tool.'&socid='.$customer.'&projectid='.$project.$langQuery;
            }
        }
        $config['customer_tools']=$tools;
    }
    if (isset($statement['order_balances'])) {
        $langs->load('order_balances@chinaplanetoperations');
        foreach (['Title','Rule','Order','Total','Paid','Remaining','Credit','Payments','Review','Invoice','Payment','Allocation','Amount','Unavailable','Empty','Cash','Shortfall','Note'] as $key) {
            $config['order_labels'][$key] = $langs->transnoentitiesnoconv('CpoOrderBalance'.$key);
        }
    }
    $config['dol_root'] = defined('DOL_URL_ROOT') ? DOL_URL_ROOT : '';
    $cashAction=GETPOST('movement','aZ09');
    if (!$format && !empty($statement['permissions']['edit']) && in_array($cashAction,['received','spent'],true)) {
        $config['movement']=$cashAction;
    }
    header('Cache-Control: private, no-store');header("Content-Security-Policy: frame-ancestors 'self'");
    $statement['cash_summary']=CustomerAccountSummary::fromStatement($statement);
    $view=GETPOST('view','alpha');$config['view']=in_array($view,['ledger','statement','spending','feed','workspace'],true)?$view:'statement';
    $config['asset_base']=(defined('DOL_URL_ROOT')?DOL_URL_ROOT.'/custom/chinaplanetoperations':'..');
    if($format==='print'){echo CustomerAccountView::render($statement,$config);}else{
        $conf->dol_hide_leftmenu=1; // Request-local; native top menu stays permission-aware.
        llxHeader('',($config['lang']==='ar'?'كشف الحساب':'Customer account statement'));
        require_once __DIR__.'/../lib/workspace_navigation.lib.php';
        cpo_workspace_assets(cpo_workspace_navigation($db, $user, $conf, $config['lang'] === 'ar'), 'account', $customer);
        echo CustomerAccountView::fragment($statement,$config);llxFooter();
    }
} catch(Throwable $e){http_response_code(403);echo '<p>'.htmlspecialchars('Account statement unavailable: '.$e->getMessage(),ENT_QUOTES,'UTF-8').'</p>';}
$db->close();
