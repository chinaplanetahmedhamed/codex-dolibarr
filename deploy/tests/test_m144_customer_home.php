<?php
/** Synthetic tests: production services, isolated SQLite, no customer records. */
require_once __DIR__.'/fixtures/m144_portal.php';
require_once dirname(__DIR__, 2).'/custom/chinaplanetcustomercenter/lib/customer_home.lib.php';

$checks = 0;
function m144_check($ok, $message) {
    global $checks;
    if (!$ok) throw new RuntimeException($message);
    $checks++;
}

foreach (range(0, 7) as $mask) {
    $conf->global->CPO_ACCOUNT_STATEMENTS_ENABLED = $mask & 1;
    $conf->global->CPO_ACCOUNT_FINANCE_LINK_ENABLED = $mask & 2;
    $conf->global->CPCC_BOARD_CASH_CUSTOMER_ENABLED = $mask & 4;
    m144_check(cpcc_customer_cash_published($conf) === ($mask === 7), 'Cash needs all existing publication gates');
}
$conf->global->CPCC_BOARD_CASH_CUSTOMER_ENABLED = 0;
$pending = cpcc_customer_home_finance($db, $conf, 7);
m144_check($pending['publication_pending'] && $pending['currencies']['USD']['balance'] === '75.00', 'Unpublished cash stays separate from approved invoice-credit history');
m144_check(!cpcc_customer_home_finance($db, $conf, 8)['currencies'], 'An empty unpublished statement has no zero totals');
$conf->global->CPCC_BOARD_CASH_CUSTOMER_ENABLED = 1;
$cash = cpcc_customer_home_finance($db, $conf, 7);
m144_check(!$cash['publication_pending'] && count($cash['rows']) === 4, 'Two posted Board entries and two published ledger entries');
m144_check($cash['currencies']['USD']['balance'] === '475.00', 'One Board receipt and net published ledger');
m144_check($cash['currencies']['RMB']['balance'] === '-70.00', 'Currencies stay separate');
m144_check(strpos(json_encode($cash), 'PRIVATE') === false, 'Do not expose staff descriptions or evidence keys');
$db->pdo->exec('UPDATE test_cpo_account_finance_link SET active_key=NULL');
$withdrawn=cpcc_customer_home_finance($db, $conf, 7);
m144_check($withdrawn['currencies']['USD']['balance']==='75.00' && count($withdrawn['rows'])===2 && !isset($withdrawn['currencies']['RMB']), 'Withdrawn reviews disappear and leave the published ledger intact');
$db->pdo->exec('UPDATE test_cpo_account_finance_link SET active_key=source_key');

m144_check(!isset($pending['net_summary']) && $pending['invoice_summary']['USD']['received']==='100.00', 'No Board data in native invoice summary');
m144_check(!str_contains(json_encode($pending),'proof:') && !str_contains(json_encode($pending),'400.00'), 'No unpublished Board amounts or proof keys');
m144_check($cash['net_summary']['USD']['received']==='500.00' && $cash['net_summary']['RMB']['due']==='8,000.00', 'Separate USD activity and RMB liability');
$home = cpcc_customer_home_data($db, $conf, $user);
m144_check(array_column($home['shipments'], 'rowid') === [1], 'Filter hidden, foreign and terminal shipments');
m144_check(array_column($home['projects'], 'rowid') === [10], 'Filter foreign and inactive projects');
m144_check($home['counts']['shipments'] === 1 && $home['counts']['projects'] === 1, 'Counts and preview share the same ownership');
m144_check(cpcc_financial_statement_project($db, 7, 10)->ref === 'DEMO-10', 'Own native project resolves');
foreach ([11, 12, 99] as $foreign) m144_check(!cpcc_financial_statement_project($db, 7, $foreign), 'Foreign project denied');
$internal = clone $user; $internal->admin = 1;
$unlinked = clone $user; $unlinked->socid = 0;
foreach ([$internal, $unlinked] as $notCustomer) {
    try { cpcc_customer_home_data($db, $conf, $notCustomer); throw new LogicException('Scope accepted'); }
    catch (RuntimeException $error) { m144_check($error->getCode() === 403, 'External view rejects internal/missing customer'); }
}
$db->fail = 'test_chinaplanetlogistics';
$failed = cpcc_customer_home_data($db, $conf, $user);
m144_check($failed['unavailable']['shipments'] && $failed['counts']['shipments'] === null, 'Query failure is unavailable, not zero');
$db->fail = '';
$conf->global->CPCC_BOARD_CASH_CUSTOMER_ENABLED = 0;
$db->fail = 'test_cpcc_financial_entry';
$failed = cpcc_customer_home_data($db, $conf, $user);
m144_check($failed['unavailable']['finance'] && $failed['finance'] === null, 'Legacy finance read failure must not publish partial or empty totals');
$db->fail = '';
$projectSummary = cpcc_financial_summary($db, 7, 'USD', 10);
m144_check(!isset($projectSummary['RMB']), 'Other-project unpaid invoice must not enter project totals');
$conf->global->CPCC_BOARD_CASH_CUSTOMER_ENABLED = 1;
$home['customer_name'] = '<script>PRIVATE</script>';
ob_start(); cpcc_customer_home_content($home); $html = ob_get_clean();
m144_check(strpos($html, '<script>PRIVATE') === false && strpos($html, '&lt;script&gt;') !== false, 'Escape customer names');
m144_check(strpos($html, 'projectid=10') !== false, 'Home links to project statements');
m144_check(strpos($html, 'card.php?id=1') !== false, 'Home links to shipment tracking');
m144_check(strpos($html, 'PRIVATE source') === false, 'No private source in HTML');
// Use the real Dolibarr translator as well as the isolated fixture facade.
require_once dirname(__DIR__, 2).'/htdocs/core/class/translate.class.php';
foreach (['en_US','ar_SA'] as $locale) {
    $nativeLang = new Translate('/', $conf);
    $nativeLang->defaultlang = $locale;
    foreach (file(dirname(__DIR__, 2).'/custom/chinaplanetcustomercenter/langs/'.$locale.'/chinaplanetcustomercenter.lang', FILE_IGNORE_NEW_LINES) as $line) {
        if (strpos($line, '=') !== false && substr(ltrim($line),0,1) !== '#') {
            [$key,$value] = explode('=', $line, 2); $nativeLang->tab_translate[trim($key)] = trim($value);
        }
    }
    foreach (['CPCCHomeEtaDays','CPCCHomeEtaOverdue'] as $key) {
        $label = $nativeLang->trans($key, 3);
        m144_check(strpos($label, '3') !== false && strpos($label, '%') === false, 'Native ETA interpolation must render '.$locale);
    }
    $nativeLang->tab_translate['DIRECTION'] = $locale === 'ar_SA' ? 'rtl' : 'ltr';
    $langs = $nativeLang;
    ob_start(); cpcc_customer_home_content($home); $nativeHtml = ob_get_clean();
    m144_check(strpos($nativeHtml, 'cpcc-home-projects') !== false && substr($nativeHtml, -7) === '</main>', 'Native translated home completes after ETA '.$locale);
}
echo "M153 publication PASS $checks checks\n";
