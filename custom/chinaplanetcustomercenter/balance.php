<?php
if (!isset($_SERVER['QUERY_STRING'])) $_SERVER['QUERY_STRING'] = '';
require_once __DIR__.'/lib/main.lib.php';
require_once __DIR__.'/lib/admin_shell.lib.php';
require_once __DIR__.'/lib/portal.lib.php';
require_once __DIR__.'/lib/financial.lib.php';
$scope=cpcc_portal_user_scope($user);
$isExternal=!empty($scope['is_external']);
$cashLinkEnabled = !empty($conf->global->CPO_ACCOUNT_STATEMENTS_ENABLED) && !empty($conf->global->CPO_ACCOUNT_FINANCE_LINK_ENABLED);
$customerCashEnabled = cpcc_customer_cash_published($conf);
$requestedView = GETPOST('view', 'alpha');
if (($isExternal && $customerCashEnabled && in_array($requestedView, ['', 'board_cash'], true))
    || (!$isExternal && $cashLinkEnabled && $requestedView === 'board_cash')) {
    cpcc_portal_require_access($user, $isExternal ? [['chinaplanetcustomercenter','read']] : [['chinaplanetoperations','account_read']]);
    require_once __DIR__.'/lib/board_cash_statement.lib.php';
    cpcc_board_cash_statement($db, $conf, $user, $isExternal);
    exit;
}

cpcc_portal_require_access($user);
$socid=$scope['is_external']?(int)$scope['socid']:GETPOSTINT('socid');
$projectValue = GETPOST('projectid', 'none');
if (!is_string($projectValue) || !preg_match('/^(?:0|[1-9][0-9]{0,9})?$/D', $projectValue)) cpcc_portal_access_denied($user, 'balance');
$projectId = (int)$projectValue;
$statementProject = $projectId > 0 ? cpcc_financial_statement_project($db, $socid, $projectId) : null;
if ($projectId > 0 && !$statementProject) cpcc_portal_access_denied($user, 'balance');
header('Cache-Control: private, no-store');
$langs->load('chinaplanetcustomercenter@chinaplanetcustomercenter');
$statementScope = $projectId > 0 ? ['projectid'=>$projectId] : [];
$statementLanguage = GETPOST('lang', 'aZ09');
if (in_array($statementLanguage, ['ar_SA','en_US'], true)) $statementScope['lang'] = $statementLanguage;
$statementUrl = static function ($params = []) use ($isExternal, $socid, $statementScope) {
    return dol_escape_htmltag(cpcc_portal_scoped_url('/chinaplanetcustomercenter/balance.php', $isExternal, $socid, $params + $statementScope));
};
$currencyFallback=cpcc_financial_currency(!empty($conf->currency)?$conf->currency:'USD');
$currency=cpcc_financial_currency(GETPOST('currency','alpha'), '');
$view=GETPOST('view','alpha');
$rows=$socid>0?cpcc_financial_statement($db,$socid,$currencyFallback,$projectId,'',true):array();
if ($currency!=='') $rows=array_values(array_filter($rows,function($row)use($currency){return $row['currency']===$currency;}));
if ($view==='received') $rows=array_values(array_filter($rows,function($row){return $row['direction']==='C'&&$row['type']!=='fx_in';}));
if ($view==='spent') $rows=array_values(array_filter($rows,function($row){return $row['direction']==='D'&&$row['type']!=='fx_out';}));
$summary=$socid>0?cpcc_financial_summary($db,$socid,$currencyFallback,$projectId):array();
$invoiceTotals=$socid>0?cpcc_financial_invoice_totals(cpcc_financial_customer_invoices($db,$socid,$currencyFallback,$projectId)):array();
$usdTotal=cpcc_financial_total_usd($summary);
$usdRateDate=function_exists('getDolGlobalString')?getDolGlobalString('CHINAPLANETCUSTOMERCENTER_USD_RATE_DATE'):'';
llxHeader('', 'Customer Statement / كشف الحساب', '', '', 0, 0, array(), $isExternal?array('/custom/chinaplanetcustomercenter/css/customer_dashboard.css','/custom/chinaplanetcustomercenter/css/funding.css'):array('/custom/chinaplanetcustomercenter/css/customer_dashboard.css','/custom/chinaplanetcustomercenter/css/funding.css',cpcc_admin_shell_asset('/custom/chinaplanetcustomercenter/css/admin_dashboard.css'),cpcc_admin_shell_asset('/custom/chinaplanetcustomercenter/css/ux_fixes.css')));
if($isExternal) cpcc_portal_navigation($user,'balance'); else cpcc_admin_shell_open('portal','Customer Statement / كشف حساب العميل','كل الإيداعات والمصروفات والأرصدة حسب العملة','fa-file-invoice-dollar',array('socid'=>$socid));
?>
<main class="cpcc-dashboard" dir="rtl"><header class="cpcc-page-head"><div><h1><?php echo $statementProject ? dol_escape_htmltag($langs->trans('CPCCProjectStatementTitle')) : 'كشف حساب العميل'; ?></h1><?php if ($statementProject) { ?><p><bdi><?php echo dol_escape_htmltag($statementProject->title).' · '.dol_escape_htmltag($statementProject->ref); ?></bdi></p><?php } ?><p>كل رصيد محسوب داخل عملته الأصلية.</p></div><?php if($isExternal){ ?><a class="cpcc-profile-shortcut" href="<?php echo dol_escape_htmltag(dol_buildpath('/chinaplanetcustomercenter/profile.php',1)); ?>"><span class="fas fa-user-circle" aria-hidden="true"></span><span>الملف الشخصي<small lang="en" dir="ltr">Profile</small></span></a><?php }elseif($socid>0&&($user->admin||$user->hasRight('chinaplanetcustomercenter','email_write'))){ ?><a class="button cpcc-section-email-action" href="<?php echo dol_escape_htmltag(dol_buildpath('/chinaplanetcustomercenter/section_email.php',1).'?section=financial&socid='.(int)$socid); ?>"><span class="fas fa-envelope" aria-hidden="true"></span> إرسال الكشف / Send statement</a><?php } ?></header>
<?php if ($socid<=0) { ?><div class="warning">لا يوجد عميل محدد.</div><?php } else { ?>
<?php if ($statementProject) { ?><p><a href="<?php echo dol_escape_htmltag(cpcc_portal_scoped_url('/chinaplanetcustomercenter/projects.php', $isExternal, $socid, ['project'=>$projectId] + array_intersect_key($statementScope, ['lang'=>true]))); ?>"><?php echo dol_escape_htmltag($langs->trans('CPCCStatementBackToProject')); ?></a></p><?php } ?>
<?php if ($isExternal && !$customerCashEnabled && $view !== 'invoice_credit') { ?><p class="cpcc-note" role="status"><?php echo dol_escape_htmltag($langs->trans('CPCCHomePublicationPending')).' '.dol_escape_htmltag($langs->trans('CPCCHomeCreditCoverage')); ?></p><?php } ?>
<?php if (empty($summary)) { ?><p class="cpcc-empty"><?php echo dol_escape_htmltag($langs->trans('CPCCStatementNoPublishedBalance')); ?></p><?php } else { ?>
<section class="cpcc-usd-total" aria-label="إجمالي الرصيد بالدولار">
<div><span>Total Balance in USD</span><h2><?php echo cpcc_portal_money($usdTotal['total']); ?> <small>USD</small></h2><p>إجمالي الرصيد بالدولار الأمريكي</p></div>
<div class="cpcc-usd-breakdown">
<?php foreach($usdTotal['converted'] as $code=>$usdValue){ $available=$summary[$code]['available']; $rate=$usdTotal['rates'][$code]; ?>
<span><b><?php echo dol_escape_htmltag($code); ?></b> <?php echo cpcc_portal_money($available); ?> <em>→</em> <?php echo cpcc_portal_money($usdValue); ?> USD<?php if($code!=='USD'){ ?><small>1 USD = <?php echo dol_escape_htmltag((string)$rate).' '.dol_escape_htmltag($code); ?></small><?php } ?></span>
<?php } ?>
<?php if(!empty($usdTotal['missing'])){ ?><span class="cpcc-rate-warning">غير مشمول لعدم وجود سعر تقييم: <?php echo dol_escape_htmltag(implode(', ',$usdTotal['missing'])); ?></span><?php } ?>
<?php if($usdRateDate!==''){ ?><span class="cpcc-rate-date">تاريخ أسعار التقييم: <?php echo dol_escape_htmltag(cpcc_portal_date($usdRateDate)); ?></span><?php } ?>
</div>
</section>
<?php } ?>
<div class="cpcc-balance-pills"><?php foreach($summary as $code=>$totals){ ?><a class="<?php echo $currency===$code?'active':''; ?>" href="<?php echo $statementUrl(['currency'=>$code, 'view'=>$view]); ?>"><b><?php echo dol_escape_htmltag($code); ?></b><span><?php echo cpcc_portal_money($totals['available']); ?></span></a><?php } ?><a href="<?php echo $statementUrl(['view'=>$view]); ?>">كل العملات</a></div>
<section class="cpcc-section-head"><div><h2>ملخص الفواتير / Invoice Summary</h2><p>إجمالي الفواتير المعتمدة، الممول، ثم المتبقي — كل عملة بصورة مستقلة.</p></div><?php if (!$statementProject) { ?><a href="<?php echo dol_escape_htmltag(cpcc_portal_scoped_url('/chinaplanetcustomercenter/invoices.php',!empty($scope['is_external']),(int)$socid)); ?>">عرض الفواتير / View invoices ←</a><?php } ?></section>
<?php if(empty($invoiceTotals)){ ?><div class="cpcc-empty">لا توجد فواتير معتمدة / No validated invoices.</div><?php } ?>
<?php foreach($invoiceTotals as $code=>$totals){ if($currency!==''&&$currency!==$code)continue; ?>
<section class="cpcc-currency-block cpcc-invoice-summary"><h3><?php echo dol_escape_htmltag($code); ?></h3><div class="cpcc-financial-cards">
<div class="cpcc-card invoices"><span>إجمالي الفواتير / Total invoiced</span><strong><?php echo cpcc_portal_money($totals['total']); ?> <em><?php echo dol_escape_htmltag($code); ?></em></strong></div>
<div class="cpcc-card received"><span>المدفوع أو الممول / Paid or funded</span><strong><?php echo cpcc_portal_money($totals['paid']); ?> <em><?php echo dol_escape_htmltag($code); ?></em></strong><small><?php echo cpcc_portal_money($totals['direct_paid']); ?> direct + <?php echo cpcc_portal_money($totals['applied_credit']); ?> credit</small></div>
<div class="cpcc-card required"><span>المتبقي / Outstanding</span><strong><?php echo cpcc_portal_money($totals['remaining']); ?> <em><?php echo dol_escape_htmltag($code); ?></em></strong></div>
</div></section>
<?php } ?>
<?php if (!$statementProject) { ?><section class="cpcc-section-head"><div><h2>التمويل المطلوب حسب العملة</h2><p>المتبقي للموردين + الخدمات المعتمدة + الفواتير غير المدفوعة − الرصيد المتاح.</p></div><a href="<?php echo dol_escape_htmltag(cpcc_portal_scoped_url('/chinaplanetcustomercenter/funding.php',!empty($scope['is_external']),(int)$socid)); ?>">عرض التفاصيل ←</a></section>
<?php foreach($summary as $code=>$totals){ if($currency!==''&&$currency!==$code)continue; ?>
<section class="cpcc-currency-block"><h3><?php echo dol_escape_htmltag($code); ?></h3><div class="cpcc-financial-cards cpcc-funding-cards">
<div class="cpcc-card obligations"><span>الموردون</span><strong><?php echo cpcc_portal_money($totals['supplier_remaining']); ?> <em><?php echo dol_escape_htmltag($code); ?></em></strong><small>Supplier balances</small></div>
<div class="cpcc-card services"><span>الخدمات المتوقعة</span><strong><?php echo cpcc_portal_money($totals['future_services']); ?> <em><?php echo dol_escape_htmltag($code); ?></em></strong><small>Approved future services</small></div>
<div class="cpcc-card invoices"><span>فواتير غير مدفوعة</span><strong><?php echo cpcc_portal_money($totals['unpaid_invoices']); ?> <em><?php echo dol_escape_htmltag($code); ?></em></strong><small>Unpaid Vision invoices</small></div>
<div class="cpcc-card required"><span>المبلغ الإضافي المطلوب</span><strong><?php echo cpcc_portal_money($totals['required_funding']); ?> <em><?php echo dol_escape_htmltag($code); ?></em></strong><small>Additional funds required</small></div>
</div></section>
<?php } } ?>
<div class="cpcc-table-wrap"><table class="cpcc-table statement"><thead><tr><th>التاريخ</th><th>نوع الحركة</th><th>الوصف / المرجع</th><th>مدين</th><th>دائن</th><th>الرصيد</th><th>العملة/التحويل</th></tr></thead><tbody>
<?php if(empty($rows)){ ?><tr><td colspan="7">لا توجد حركات مطابقة.</td></tr><?php } ?>
<?php foreach($rows as $row){ ?><tr><td><?php echo dol_escape_htmltag(cpcc_portal_date($row['date'])); ?></td><td><?php echo dol_escape_htmltag(cpcc_financial_type_label($row['type'])); ?></td><td><?php echo dol_escape_htmltag($row['description']); ?><?php if($row['direction']==='N'){ ?><small><bdi><?php echo cpcc_portal_money($row['amount']).' '.dol_escape_htmltag($row['currency']); ?></bdi></small><?php } ?><?php if($row['reference']!==''){ ?><small><?php echo dol_escape_htmltag($row['reference']); ?></small><?php } ?><?php if(!empty($row['public_note'])){ ?><small class="cpcc-public-note"><b>ملاحظة الدفع / Payment note:</b> <?php echo nl2br(dol_escape_htmltag($row['public_note'])); ?></small><?php } ?></td><td class="money debit"><?php echo $row['direction']==='D'?cpcc_portal_money($row['amount']):'—'; ?></td><td class="money credit"><?php echo $row['direction']==='C'?cpcc_portal_money($row['amount']):'—'; ?></td><td class="money"><b><?php echo cpcc_portal_money($row['balance']); ?></b></td><td><b><?php echo dol_escape_htmltag($row['currency']); ?></b><?php if(!empty($row['exchange_rate'])){ ?><small>Rate: <?php echo dol_escape_htmltag((string)$row['exchange_rate']); ?></small><?php } ?><?php if(!empty($row['allocated_currency'])){ ?><small>Allocated: <?php echo cpcc_portal_money($row['allocated_amount']).' '.dol_escape_htmltag($row['allocated_currency']); ?></small><?php } ?></td></tr><?php } ?>
</tbody></table></div>
<p class="cpcc-note">إجمالي USD هو قيمة عرض فقط حسب أسعار التقييم الموضحة أعلاه؛ ولا يغيّر أرصدة العملات الأصلية أو حركات التحويل المسجلة.</p>
<?php } ?></main><?php if(!$isExternal)cpcc_admin_shell_close();llxFooter();
