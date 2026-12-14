<?php
$dir=dirname(__DIR__,2).'/custom/chinaplanetcustomercenter/';
$page=file_get_contents($dir.'admin/financial_portfolio.php');
$css=file_get_contents($dir.'css/finance_center.css');
$view=file_get_contents($dir.'js/finance_center.js');

// M147 replaces the legacy pair of wide tables with expandable customer rows and labelled reports.
$checks = [
    'versioned finance assets'=>str_contains($page,'finance_center.css') && str_contains($page,'finance_center.js'),
    'labelled totals'=>str_contains($view,'<dt>') && str_contains($view,'<dd>') && str_contains($view,'فرق التغطية'),
    'customer amounts carry currency'=>str_contains($view,'money(v[k]||0,code)') && str_contains($view,'data-label='),
    'mobile breakpoint'=>str_contains($css,'@container (max-width:960px)'),
    'mobile rows display labels'=>str_contains($css,'content:attr(data-label)'),
    'long amounts wrap'=>preg_match('/\.fc-money\{[^}]*overflow-wrap:anywhere/',$css),
    'desktop columns'=>str_contains($css,'repeat(3,minmax(0,1fr))'),
    'mobile actions'=>str_contains($view,'aria-expanded') && str_contains($view,'customerActions(c)'),
];
foreach ($checks as $label=>$passed) {
    if (!$passed) throw new RuntimeException('M028-C04 FAIL '.$label);
}
echo "M028_C04_FINANCIAL_PORTFOLIO_MOBILE=PASS\n";
