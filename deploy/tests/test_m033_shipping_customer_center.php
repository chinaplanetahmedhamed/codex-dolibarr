<?php
$root = dirname(__DIR__, 2);

function m033_source($relative)
{
    global $root;
    $source = file_get_contents($root.'/'.$relative);
    if ($source === false) throw new RuntimeException('Unable to read '.$relative);
    return $source;
}

function m033_assert($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, 'FAIL '.$message.PHP_EOL);
        exit(1);
    }
    print 'PASS '.$message.PHP_EOL;
}

$shell = m033_source('custom/chinaplanetcustomercenter/lib/admin_shell.lib.php');
m033_assert(substr_count($shell, "'shipping'=>array(") === 1, 'shared navigation exposes one Shipping Center item');
m033_assert(strpos($shell, 'Shipping Center / مركز الشحن') !== false, 'shipping navigation uses the approved bilingual label');
m033_assert(strpos($shell, 'Boards / اللوحات') !== false && strpos($shell, 'Customer Center / مركز العملاء') === false, 'staff use Boards for customers');
m033_assert(strpos($shell, "'tracking'=>'shipping'") !== false && strpos($shell, "'shipments'=>'shipping'") !== false, 'legacy page keys keep Shipping Center active');

$shipping = m033_source('custom/chinaplanetlogistics/index.php');
foreach (array('Tracking Dashboard / لوحة التتبع', 'Shipments / الشحنات', 'Shipping Prices / أسعار الشحن') as $label) {
    m033_assert(strpos($shipping, $label) !== false, 'shipping center contains '.$label);
}
m033_assert(strpos($shipping, 'repeat(auto-fit,minmax(min(220px,100%),1fr))') !== false, 'shipping actions use a fluid responsive grid');

$board = m033_source('custom/chinaplanetcustomercenter/board.php');
$home = m033_source('custom/chinaplanetcustomercenter/lib/customer_home.lib.php');
m033_assert(strpos($board, 'if ($is_external)') !== false && strpos($board, 'cpcc_render_customer_home(') !== false, 'customer home is external');
m033_assert(strpos($board, 'cpcc_portal_customer_scope_id(') !== false && strpos($board, 'cpo_task_require(') !== false, 'customer and workspace guards retained');
m033_assert(strpos($home, "foreach (\$totals['original'] as \$code=>\$amounts)") !== false && strpos($home, '$balances[$code]') !== false, 'customer home keeps original currencies separate');
m033_assert(strpos($home, 'cpcc_portal_navigation(') !== false, 'external customer portal navigation remains unchanged');
m033_assert(strpos($home, 'cpcc_portal_customer_document_count($db, $user, $customer)') !== false, 'portal reuses the role-aware document counter');
m033_assert(strpos($board, "function cpcc_board_customer_document_count") === false, 'customer center does not retain a duplicate document counter');

$css = m033_source('custom/chinaplanetcustomercenter/css/admin_dashboard.css');
m033_assert(strpos($css, '.cpad-nav') !== false, 'staff navigation has shared styling');
m033_assert(strpos($css, '@media(max-width:390px)') !== false, 'customer center has a 390px layout safeguard');

print 'M033 shipping and customer center tests passed'.PHP_EOL;
