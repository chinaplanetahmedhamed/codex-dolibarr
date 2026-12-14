<?php
$root = dirname(__DIR__, 2);
$page = file_get_contents($root.'/custom/chinaplanetcustomercenter/admin/managed_funds.php');
$css = file_get_contents($root.'/custom/chinaplanetcustomercenter/css/ux_fixes.css');

$checks = array(
    'old portfolio retired' => !file_exists($root.'/custom/chinaplanetcustomercenter/admin/financial_portfolio.php'),
    'retained tables scroll' => substr_count($page, 'cpad-table-scroll') >= 2,
    'shared theme still used' => strpos($page, 'cpad-finance-portfolio-theme') !== false,
    'mobile card breakpoint' => strpos($css, '@media (max-width: 768px)') !== false,
    'mobile rows become cards' => strpos($css, '.cpad-responsive-table tbody tr{display:block') !== false,
    'mobile values do not truncate' => strpos($css, 'text-overflow:clip;white-space:normal') !== false,
    'desktop minimum remains' => strpos($css, '.cpad-finance-portfolio-theme .cpad-table{min-width:680px}') !== false,
);

foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "M028-C04 FAIL: {$label}\n");
        exit(1);
    }
}

echo "M028_C04_FINANCIAL_PORTFOLIO_MOBILE=PASS\n";
