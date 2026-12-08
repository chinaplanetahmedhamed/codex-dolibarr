<?php
/** Run only with php -S 127.0.0.1:<port> deploy/tests/fixtures/m144_router.php. */
if (PHP_SAPI !== 'cli-server' || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true)) { http_response_code(403); exit; }
$repo = dirname(__DIR__, 3);
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('~^/custom/chinaplanetcustomercenter/(css|js)/[a-z_]+\.(css|js)$~D', $path)) {
    $file = $repo.$path;
    if (!is_file($file)) { http_response_code(404); exit; }
    header('Content-Type: '.(substr($path, -4) === '.css' ? 'text/css' : 'application/javascript'));
    readfile($file); exit;
}
require __DIR__.'/m144_portal.php';
if (isset($_GET['empty'])) {
    $db->pdo->exec('DELETE FROM test_cpcc_financial_entry; DELETE FROM test_cpo_account_finance_link; DELETE FROM test_chinaplanetlogistics; DELETE FROM test_projet; DELETE FROM test_facture');
}
if (isset($_GET['failed'])) $db->fail = 'test_chinaplanetlogistics';
header('X-M144-Fixture: synthetic-only');
if ($path === '/custom/chinaplanetcustomercenter/balance.php') {
    $_SERVER['DOCUMENT_ROOT'] = __DIR__.'/m144';
    require $repo.'/custom/chinaplanetcustomercenter/balance.php';
    exit;
}
require $repo.'/custom/chinaplanetcustomercenter/lib/customer_home.lib.php';
$data = cpcc_customer_home_data($db, $conf, $user);
$data['customer_name'] = $langs->defaultlang === 'ar_SA' ? 'حساب تجريبي' : 'Demo customer';
llxHeader();
echo '<p style="text-align:center;color:#4d6470;font:14px system-ui">Synthetic development preview / معاينة تطوير ببيانات تجريبية</p>';
cpcc_portal_navigation($user, 'dashboard');
cpcc_customer_home_content($data);
llxFooter();
