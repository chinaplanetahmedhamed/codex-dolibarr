<?php
/** Internal-only view reached through the existing Boards entry point. */
if (!defined('DOL_DOCUMENT_ROOT') || !isset($financePages[$financeView])) exit;
require_once __DIR__.'/workspace_navigation.lib.php';
require_once __DIR__.'/account_bootstrap.lib.php';

$book=new BoardFinance($db,$user,$conf);
$tr=static fn($en,$arabic)=>$ar?$arabic:$en;
$h=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$can=static fn(...$keys)=>!empty($user->admin)||$user->hasRight(...$keys);
$base=$conf->currency ?: 'USD';
$today=dol_print_date(dol_now(),'%Y-%m-%d','tzuser');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/',$today)) $today=date('Y-m-d');
[$first,$last]=BoardFinance::period((string)GETPOST('month','alphanohtml'),$today);
$month=substr($first,0,7);
$account=max(0,GETPOSTINT('bank'));
$search=trim((string)GETPOST('q','alphanohtml'));
$number=max(1,min(100000,GETPOSTINT('page')));
$pageUrl=static function ($section,$args=[]) use ($ar) {
    return 'boards.php?'.http_build_query(['view'=>$section,'lang'=>$ar?'ar_SA':'en_US']+$args);
};
$native=static fn($path)=>DOL_URL_ROOT.$path;
$person=static fn($r)=>trim(($r['firstname']??'').' '.($r['lastname']??'')) ?: '—';
$money=static function ($amount,$currency) use ($h) {
    $amount=(string)$amount;
    if (!is_numeric($amount)) return '—';
    $digits=explode('.',ltrim($amount,'-'));
    $decimal=str_pad(rtrim($digits[1]??'','0'),2,'0');
    $n=($amount[0]==='-'?'−':'').preg_replace('/\B(?=(\d{3})+(?!\d))/',',',$digits[0]).'.'.$decimal;
    return '<bdi class="mb-amount">'.$h($n).' <small>'.$h($currency).'</small></bdi>';
};
$link=static function($url,$label,$glyph='',$primary=false)use($h){
    return '<a class="mb-link'.($primary?' mb-primary':'').'" href="'.$h($url).'">'.($glyph?'<i aria-hidden="true" class="fas fa-'.$h($glyph).'"></i> ':'').$h($label).'</a>';
};
$metric=static function($name,$value,$class='')use($h){
    return '<div class="mb-metric '.$h($class).'"><span>'.$h($name).'</span><strong>'.$value.'</strong></div>';
};
$table=static function($names,$rows,$empty='')use($h,$tr) {
    echo '<div class="mb-scroll" tabindex="0"><table><thead><tr>';
    foreach ($names as $name) echo '<th scope="col">'.$h($name).'</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $cells) {
        echo '<tr>';
        foreach ($cells as $i=>$cell) echo '<td data-label="'.$h($names[$i]).'">'.$cell.'</td>';
        echo '</tr>';
    }
    if (!$rows) echo '<tr><td class="mb-empty" colspan="'.count($names).'">'.$h($empty?:$tr('No records for this period.','لا توجد سجلات في الفترة المختارة.')).'</td></tr>';
    echo '</tbody></table></div>';
};
$section=$financePages[$financeView];
$companyName=$mysoc->name ?? '';
$bankView=in_array($financeView,['treasury','receipts','payouts','results'],true);
$monthView=$bankView || in_array($financeView,['overview','expenses','categories','billing','payroll'],true);
$conf->dol_hide_leftmenu=1;
header('Cache-Control: private, no-store');
llxHeader('',$section[2],'','',0,0,[],[cpo_asset('/custom/chinaplanetoperations/css/board_finance.css'),cpo_asset('/custom/chinaplanetoperations/css/board_voucher.css')],'','cp-board-books');
cpo_workspace_assets(cpo_workspace_navigation($db,$user,$conf,$ar),$financeView);
?>
<nav data-cpad-mobile-nav><a href="boards.php">Boards</a></nav>
<main id="cp-books" data-view="<?= $h($financeView) ?>" dir="<?= $ar?'rtl':'ltr' ?>">
<header class="mb-head">
 <div class="mb-heading"><i aria-hidden="true" class="fas fa-<?= $h($section[1]) ?>"></i>
 <div><h1><?= $h($section[2]) ?></h1><span><?= $h($companyName) ?> · <?= $h($monthView?$month:$today) ?></span></div></div>
 <div class="mb-buttons">
 <?php if ($financeView==='overview') { ?>
  <form class="mb-period" method="get" action="boards.php">
   <input type="hidden" name="view" value="overview">
   <input type="hidden" name="lang" value="<?= $ar?'ar_SA':'en_US' ?>">
   <label><?= $tr('Month','الشهر') ?><input type="month" name="month" max="<?= $h(substr($today,0,7)) ?>" value="<?= $h($month) ?>"></label>
   <button class="mb-link mb-primary"><?= $tr('Apply','عرض') ?></button>
  </form>
 <?php }
 if ($financeView!=='overview') echo $link($pageUrl('overview',['month'=>$month]),$tr('Overview','نظرة عامة'),'chart-pie');
 if ($financeView==='wallets' && $can('societe','creer')) echo $link($native('/societe/card.php?action=create&type=c'),$tr('New customer','عميل جديد'),'user-plus',true);
 if ($bankView && $can('banque','modifier') && $financeView!=='results') {
     $path='/compta/bank/various_payment/card.php?action=create'.($account?'&accountid='.$account:'');
     if ($financeView!=='payouts') echo $link($native($path.'&sens=1'),$tr('Deposit','إيداع نقدية'),'plus-circle',true);
     if ($financeView!=='receipts') echo $link($native($path.'&sens=0'),$tr('Payment','صرف نقدية'),'minus-circle',$financeView==='payouts');
 }
 if ($financeView==='treasury' && $can('banque','transfer')) echo $link($native('/compta/bank/transfer.php'),$tr('Transfer','تحويل بين الحسابات'),'exchange-alt');
 if ($financeView==='billing' && $can('facture','creer')) echo $link($native('/compta/facture/card.php?action=create'),$tr('New invoice','فاتورة جديدة'),'plus',true);
 if ($financeView==='expenses' && $can('expensereport','creer')) echo $link($native('/expensereport/card.php?action=create'),$tr('New expense report','تقرير مصروفات جديد'),'plus',true);
 if ($financeView==='categories' && !empty($user->admin)) echo $link($native('/admin/dict.php?id=17'),$tr('Manage categories','إدارة البنود'),'edit',true);
 if (in_array($financeView,['employees','users'],true) && $can('user','user','creer')) echo $link($native('/user/card.php?action=create'.($financeView==='employees'?'&employee=1':'')),$financeView==='employees'?$tr('New employee','موظف جديد'):$tr('New user','مستخدم جديد'),'user-plus',true);
 if ($monthView) echo '<button type="button" class="mb-link" data-print><i class="fas fa-print" aria-hidden="true"></i>'.$tr('Print','طباعة').'</button>';
 ?>
 </div>
</header>
<?php
try {
    if ($bankView) {
        $banks=$book->banks();
        if ($account && !in_array($account,array_map('intval',array_column($banks,'id')),true)) {
            throw new RuntimeException('Bank outside entity',403);
        }
    }
    if (($monthView && $financeView!=='overview') || $financeView==='wallets') {
        echo '<form class="mb-filter" method="get" action="boards.php"><input type="hidden" name="view" value="'.$h($financeView).'"><input type="hidden" name="lang" value="'.($ar?'ar_SA':'en_US').'">';
        if ($monthView) echo '<label>'.$tr('Month','الشهر').'<input type="month" name="month" max="'.substr($today,0,7).'" value="'.$month.'"></label>';
        else echo '<label>'.$tr('Customer','العميل').'<input type="search" name="q" value="'.$h($search).'" placeholder="'.$tr('Name or customer number','الاسم أو رقم العميل').'"></label>';
        if ($bankView) {
            echo '<label>'.$tr('Account','الخزنة').'<select name="bank"><option value="0">'.$tr('All accounts','كل الخزائن').'</option>';
            foreach ($banks as $b) echo '<option value="'.(int)$b['id'].'"'.($account===(int)$b['id']?' selected':'').'>'.$h($b['ref'].' · '.$b['label'].' · '.($b['currency_code']?:$base)).'</option>';
            echo '</select></label>';
        }
        echo '<button class="mb-link mb-primary">'.$tr('Apply','عرض').'</button></form>';
    }
    $rows=[];
    if ($bankView || ($financeView==='overview' && isset($financePages['treasury']))) {
        $ledger=$book->book($first,$last,$bankView?$account:0,$base);
        if ($financeView==='overview' && $ledger['totals']) {
            // Each currency retains its own amount. Only the presentation is grouped.
            echo '<div class="mb-metrics mb-overview">';
            foreach ([
                ['balance',$tr('Closing balance','رصيد نهاية الفترة'),'wallet','mb-balance'],
                ['in',$tr('Incoming','المقبوضات'),'arrow-down','mb-in'],
                ['out',$tr('Outgoing','المدفوعات'),'arrow-up','mb-out'],
            ] as [$field,$caption,$icon,$style]) {
                echo '<section class="mb-metric '.$style.'"><h2><i aria-hidden="true" class="fas fa-'.$icon.'"></i>'.$caption.'</h2>';
                foreach ($ledger['totals'] as $currency=>$totals) echo '<strong>'.$money($totals[$field],$currency).'</strong>';
                echo '</section>';
            }
            echo '</div>';
        } else foreach ($ledger['totals'] as $currency=>$totals) {
            echo '<div class="mb-metrics">'.$metric($tr('Closing balance','رصيد نهاية الفترة'),$money($totals['balance'],$currency))
                .$metric($tr('Incoming','المقبوضات'),$money($totals['in'],$currency),'mb-in')
                .$metric($tr('Outgoing','المدفوعات'),$money($totals['out'],$currency),'mb-out').'</div>';
        }
        if (!$ledger['totals']) echo '<p class="mb-muted">'.$tr('No posted bank lines for this scope.','لا توجد حركات خزينة مسجلة لهذا الاختيار.').'</p>';
        echo '<p class="mb-muted">'.$tr('Opening entries and internal transfers affect balances only. Company cash is shown separately from customer funds.','الأرصدة الافتتاحية والتحويلات الداخلية تؤثر في الرصيد فقط. أرصدة العملاء معروضة منفصلة عن خزينة الشركة.').'</p>';
    }
    switch ($financeView) {
    case 'overview':
        $groups=[];
        foreach ($financePages as $key=>[$area,$icon,$title]) {
            if ($key==='overview') continue;
            $groups[$area][]='<a class="mb-destination" href="'.$h($pageUrl($key,['month'=>$month])).'"><i class="fas fa-'.$h($icon).'" aria-hidden="true"></i><strong>'.$h($title).'</strong><span aria-hidden="true">'.($ar?'←':'→').'</span></a>';
        }
        echo '<div class="mb-sections">';
        foreach (['finance'=>$tr('Finance & accounts','المالية والحسابات'),'people'=>$tr('People & payroll','الموظفون والرواتب'),'company'=>$tr('Company','إدارة الشركة')] as $area=>$title) {
            if (empty($groups[$area])) continue;
            echo '<section class="mb-section mb-'.$area.'"><h2>'.$h($title).'</h2><div>'.implode('',$groups[$area]).'</div></section>';
        }
        echo '</div>';
        if (isset($ledger)) {
            echo '<h2>'.$tr('Latest treasury entries','آخر حركات الخزينة').'</h2>';
            foreach (array_slice(array_reverse($ledger['rows']),0,8) as $r) $rows[]=[$h($r['day']),$h($r['ref']),$h($r['label']),$money($r['amount'],$r['currency'])];
            $table([$tr('Date','التاريخ'),$tr('Account','الخزنة'),$tr('Description','البيان'),$tr('Amount','المبلغ')],$rows);
        }
        break;
    case 'wallets':
        $service=cpo_account_service($db,$user,$conf);
        $customers=$book->customers($search,$number);
        echo '<p class="mb-muted">'.$tr('Posted movements in their original currencies. Receive and Pay prepare drafts. Settle invoices from the statement.','الرصيد النقدي من الحركات المرحّلة بعملة كل عملية. القبض والصرف يفتحان مسودة. لتسديد فاتورة افتح كشف الحساب.').'</p>';
        foreach (array_slice($customers,0,20) as $customer) {
            $id=(int)$customer['id'];
            $url='account.php?customer='.$id.'&lang='.($ar?'ar_SA':'en_US');
            $actions=$link($url,$tr('Statement','كشف الحساب'),'list');
            $funds=[];
            try {
                $statement=$service->statement($id);
                foreach ($statement['original_balances'] as $code=>$minor) $funds[]=$money(CustomerAccountAmount::money($minor),$code);
                if ($statement['permissions']['edit']) {
                    $actions.=$link($url.'&movement=received',$tr('Receive','قبض'),'arrow-down',true);
                    $actions.=$link($url.'&movement=spent',$tr('Pay','صرف'),'arrow-up');
                }
            } catch (RuntimeException $e) {
                if ($e->getCode()!==403) throw $e;
                $actions='—';
                $funds[]=$tr('Restricted','مقيّد');
            }
            $rows[]=[$link('boards.php?customer='.$id.'&lang='.($ar?'ar_SA':'en_US'),$customer['nom'],'user'),$h($customer['code_client']),implode('<br>',$funds)?:'—','<div class="mb-buttons">'.$actions.'</div>'];
        }
        $table([$tr('Customer boards','لوحات العملاء'),$tr('Code','الكود'),$tr('Cash balance','الرصيد النقدي'),$tr('Actions','الإجراءات')],$rows,$tr('No matching customers.','لا يوجد عملاء بهذا الاسم.'));
        echo '<div class="mb-buttons">';
        if ($number>1) echo $link($pageUrl('wallets',['q'=>$search,'page'=>$number-1]),$tr('Previous','السابق'));
        if (count($customers)>20) echo $link($pageUrl('wallets',['q'=>$search,'page'=>$number+1]),$tr('Next','التالي'));
        echo '</div>';
        break;
    case 'treasury':
    case 'receipts':
    case 'payouts':
        if ($financeView==='treasury') {
            echo '<section class="mb-grid">';
            foreach ($banks as $b) {
                $id=(int)$b['id'];
                if (($account && $id!==$account) || ($b['clos'] && !isset($ledger['accounts'][$id]))) continue;
                $position=$ledger['accounts'][$id]??['balance'=>'0.00','currency'=>$b['currency_code']?:$base];
                $caption=$b['ref'].' · '.$b['label'].($b['clos']?$tr(' · Closed',' · مغلق'):'');
                echo '<a class="mb-bank" href="'.$h($pageUrl('treasury',['bank'=>$id,'month'=>$month])).'">'
                    .$metric($caption,$money($position['balance'],$position['currency'])).'</a>';
            }
            echo '</section>';
        }
        if ($financeView==='treasury') echo '<div class="mb-buttons">'.$link($native('/compta/bank/list.php'),$tr('Bank & cash accounts','الحسابات البنكية والنقدية'),'landmark').'</div>';
        echo '<input class="mb-search" type="search" data-filter placeholder="'.$tr('Search by amount, reference or description','بحث بالمبلغ أو الرقم أو البيان').'">';
        foreach (array_reverse($ledger['rows']) as $r) {
            $incoming=bccomp($r['amount'],'0',8)>0;
            if ($financeView!=='treasury' && ($r['opening'] || !empty($r['transfer']) || $incoming!==($financeView==='receipts') || !bccomp($r['amount'],'0',8))) continue;
            $id=(int)$r['id'];
            $type=!empty($r['transfer'])?$tr('Transfer','تحويل'):($incoming?$tr('Receipt','سند قبض'):$tr('Payment','سند صرف'));
            $buttons=$link($native('/compta/bank/line.php?rowid='.$id.'&account='.(int)$r['account']),'#'.$id,'external-link-alt');
            if (!empty($r['document_id'])) {
                $buttons.=$link($native('/compta/bank/various_payment/document.php?id='.(int)$r['document_id']),
                    $tr('Attachments','المرفقات'),'paperclip');
            }
            if ($r['opening']) $type=$tr('Opening balance','رصيد افتتاحي');
            if (!$r['opening'] && !$r['transfer'] && bccomp($r['amount'],'0',8)) {
                $doc=['title'=>$type.' #'.$id,'company'=>$companyName,'day'=>$r['day'],'account'=>$r['ref'],'label'=>$r['label'],'amount'=>strip_tags($money(ltrim($r['amount'],'-'),$r['currency']))];
                $buttons.='<button type="button" class="mb-link" data-voucher="'.$h(json_encode($doc,JSON_UNESCAPED_UNICODE)).'"><i class="fas fa-print" aria-hidden="true"></i> A4</button>';
            }
            $rows[]=[$buttons,$h($r['day']),$h($r['ref']),$type,$h($r['label']),$money($r['before'],$r['currency']),'<span class="'.($incoming?'mb-in':'mb-out').'">'.$money($r['amount'],$r['currency']).'</span>',$money($r['after'],$r['currency'])];
        }
        $table([$tr('Record','الحركة'),$tr('Date','التاريخ'),$tr('Account','الحساب'),$tr('Type','النوع'),$tr('Description','البيان'),$tr('Before','قبل'),$tr('Amount','المبلغ'),$tr('After','بعد')],$rows);
        break;
    case 'results':
        echo '<h2>'.$tr('Six months of company cash flow','حركة خزينة الشركة خلال ستة أشهر').'</h2>';
        $history=[];
        for ($i=5;$i>=0;$i--) {
            $m=(new DateTimeImmutable($first))->modify('-'.$i.' months')->format('Y-m');
            [$from,$until]=BoardFinance::period($m,$today);
            $monthBook=$i?$book->book($from,$until,$account,$base):$ledger;
            foreach ($monthBook['totals'] as $cur=>$values) $history[$cur][$m]=$values;
        }
        foreach ($history as $cur=>$months) {
            echo '<h3>'.$h($cur).'</h3>';
            $rows=[];
            foreach ($months as $m=>$v) $rows[]=[$h($m),$money($v['in'],$cur),$money($v['out'],$cur),$money(bcsub($v['in'],$v['out'],8),$cur),$money($v['balance'],$cur)];
            $table([$tr('Month','الشهر'),$tr('Incoming','القبض'),$tr('Outgoing','الصرف'),$tr('Net flow','صافي الحركة'),$tr('Closing balance','الرصيد')],$rows);
        }
        if (isset($financePages['categories'])) echo $link($pageUrl('categories',['month'=>$month]),$tr('Expenses by category','المصروفات حسب البند'),'chart-bar');
        break;
    case 'billing':
        $statuses=[$tr('Draft','مسودة'),$tr('Open','مفتوحة'),$tr('Closed','مغلقة'),$tr('Cancelled','ملغاة')];
        foreach ($book->invoices($first,$last) as $r) {
            $currency=$r['multicurrency_code']?:$base;
            $prefix=$currency===$base?'total_':'multicurrency_total_';
            $rows[]=[$link($native('/compta/facture/card.php?facid='.(int)$r['id']),$r['ref'],'file-invoice'),
                $h(substr($r['datef'],0,10)),$h($r['nom']),$money($r[$prefix.'ht'],$currency),$money($r[$prefix.'tva'],$currency),
                $money($r[$prefix.'ttc'],$currency),$statuses[$r['fk_statut']]??'—'];
        }
        $table([$tr('Invoice','الفاتورة'),$tr('Date','التاريخ'),$tr('Customer','العميل'),$tr('Before tax','قبل الضريبة'),$tr('Tax','الضريبة'),$tr('Total','الإجمالي'),$tr('Status','الحالة')],$rows);
        break;
    case 'expenses':
        $states=[0=>$tr('Draft','مسودة'),2=>$tr('Submitted','قيد المراجعة'),4=>$tr('Cancelled','ملغى'),
            5=>$tr('Approved','معتمد'),6=>$tr('Paid','مدفوع'),99=>$tr('Refused','مرفوض')];
        foreach ($book->expenseRows($first,$last,false) as $r) {
            $rows[]=[$link($native('/expensereport/card.php?id='.(int)$r['id']),$r['ref'],'receipt'),
                $h($person($r)),$h($r['date_debut']),$h($r['date_fin']),$money($r['total_ttc'],$base),$states[$r['fk_statut']]??'—'];
        }
        $table([$tr('Report','التقرير'),$tr('Employee','الموظف'),$tr('From','من'),$tr('To','إلى'),$tr('Total','الإجمالي'),$tr('Status','الحالة')],$rows);
        echo $link($pageUrl('categories',['month'=>$month]),$tr('By category','حسب البند'),'tags');
        break;
    case 'categories':
        $langs->load('trips');
        echo '<p class="mb-muted">'.$tr('Approved and paid expense reports starting in the selected month.','تقارير المصروفات المعتمدة والمدفوعة التي تبدأ في الشهر المختار.').'</p>';
        foreach ($book->expenseRows($first,$last,true) as $r) {
            if (!$r['active'] && !$r['n']) continue;
            $rows[]=[$h($langs->trans($r['label'])),$h($r['code']),(int)$r['n'],$money($r['total'],$base)];
        }
        $table([$tr('Category','البند'),$tr('Code','الرمز'),$tr('Entries','عدد الحركات'),$tr('Total','الإجمالي')],$rows);
        break;
    case 'employees':
    case 'users':
        $users=$financeView==='users';
        $showPay=!$users && isset($financePages['payroll']);
        echo '<input type="search" class="mb-search" data-filter placeholder="'.$tr('Search by name','البحث بالاسم').'">';
        if ($users) echo $link($native('/user/group/list.php'),$tr('Groups & roles','المجموعات والصلاحيات'),'users');
        foreach ($book->employees($users) as $r) {
            $id=(int)$r['id'];
            $row=[$link($native('/user/card.php?id='.$id),$person($r),'user'),
                $r['statut']?$tr('Active','نشط'):$tr('Inactive','غير نشط')];
            if ($users) {
                $row[]=$h($r['login']);
                $row[]=$r['admin']?$tr('Administrator','مدير'):$tr('Staff','موظف');
                $row[]=$link($native('/user/perms.php?id='.$id),$tr('Permissions','الصلاحيات'),'key');
            } else {
                $row[]=$h($r['job']);
                $row[]=$h($r['office_phone']);
                $row[]=$h(substr((string)$r['dateemployment'],0,10));
                if ($showPay) $row[]=$money($r['salary'],$base);
            }
            $rows[]=$row;
        }
        $columns=[$tr('Name','الاسم'),$tr('Status','الحالة')];
        $columns=array_merge($columns,$users?[$tr('Login','المستخدم'),$tr('Role','الدور'),$tr('Access','الصلاحيات')]
            :[$tr('Job','الوظيفة'),$tr('Phone','هاتف العمل'),$tr('Start date','تاريخ التعيين')]);
        if ($showPay) $columns[]=$tr('Basic salary','الراتب الأساسي');
        $table($columns,$rows,$tr('No matching staff records.','لا توجد سجلات موظفين مطابقة.'));
        if ($showPay) echo $link($pageUrl('payroll'),$tr('Prepare payroll','تجهيز الرواتب'),'money-check-alt',true);
        break;
    case 'payroll':
        $monthEnd=(new DateTimeImmutable($first))->format('Y-m-t');
        $salaries=$book->salaries($first,$monthEnd);
        $prepared=[];
        $total=$paid='0.00';
        foreach ($salaries as $r) {
            $prepared[(int)$r['fk_user']]=true;
            $total=bcadd($total,$r['amount'],2);
            $paid=bcadd($paid,$r['paid'],2);
            $rows[]=[$link($native('/salaries/card.php?id='.(int)$r['id']),$r['ref']?:'#'.$r['id'],'file-alt'),
                $h($person($r)),$h($r['label']),$h(substr((string)$r['datesp'],0,10)),$h(substr((string)$r['dateep'],0,10)),
                $money($r['amount'],$base),$money($r['paid'],$base),$money(bcsub($r['amount'],$r['paid'],2),$base)];
        }
        echo '<div class="mb-metrics">'.$metric($tr('Salary records','الرواتب المسجلة'),$money($total,$base))
            .$metric($tr('Paid to date','المدفوع حتى اليوم'),$money($paid,$base),'mb-in')
            .$metric($tr('Remaining','المتبقي'),$money(bcsub($total,$paid,2),$base),'mb-out').'</div>';
        if ($can('salaries','write')) {
            $options='';
            foreach ($book->employees() as $r) {
                if (!$r['statut'] || ($r['dateemployment'] && substr($r['dateemployment'],0,10)>$last)
                    || ($r['dateemploymentend'] && substr($r['dateemploymentend'],0,10)<$first)) continue;
                $existing=isset($prepared[(int)$r['id']]);
                $salary=$r['salary']??'0.00';
                $options.='<option value="'.(int)$r['id'].'" data-base="'.$h($salary).'"'.($existing?' disabled':'').'>'.$h($person($r)).($existing?$tr(' · already recorded',' · مسجّل بالفعل'):'').'</option>';
            }
            echo '<h2>'.$tr('Prepare salary','تجهيز راتب').'</h2>';
            if (!$options) {
                echo '<p class="mb-muted">'.$tr('No active employees for this month.','لا يوجد موظفون نشطون لهذا الشهر.').'</p>'.$link($pageUrl('employees'),$tr('Employee directory','دليل الموظفين'),'users');
            } else {
                // Only hand off to the unsaved native create screen. No record or payment is made here.
                echo '<form method="post" action="'.$h($native('/salaries/card.php')).'" class="mb-filter mb-payroll" data-payroll autocomplete="off">'
                    .'<input type="hidden" name="token" value="'.$h(newToken()).'"><input type="hidden" name="action" value="create">'
                    .'<input type="hidden" name="label" value="'.$tr('Salary','راتب').' '.$month.'">';
                foreach (['datesp'=>$first,'dateep'=>$monthEnd] as $prefix=>$day) {
                    foreach (array_combine(['year','month','day'],explode('-',$day)) as $k=>$value) echo '<input type="hidden" name="'.$prefix.$k.'" value="'.(int)$value.'">';
                }
                echo '<label>'.$tr('Employee','الموظف').'<select required name="fk_user"><option value="">'.$tr('Choose employee','اختر الموظف').'</option>'.$options.'</select></label>';
                foreach (['basic'=>$tr('Basic salary','الأساسي'),'bonus'=>$tr('Bonus','المكافآت'),'deductions'=>$tr('Deductions','الخصومات')] as $key=>$caption) {
                    echo '<label>'.$caption.'<input type="number" data-pay="'.$key.'" value="0.00" required step="0.01" min="0" inputmode="decimal"></label>';
                }
                echo '<label>'.$tr('Net','الصافي').' · '.$h($base).'<input name="amount" readonly dir="ltr"></label>'
                    .'<button type="submit" disabled class="mb-link mb-primary">'.$tr('Review salary','مراجعة الراتب').'</button></form>'
                    .'<p class="mb-muted">'.$tr('Review the period and net salary before saving. Payment is a separate step.','راجع الفترة وصافي الراتب قبل الحفظ. يتم الصرف في خطوة منفصلة.').'</p>';
            }
        }
        $table([$tr('Reference','الرقم'),$tr('Employee','الموظف'),$tr('Description','البيان'),$tr('From','من'),$tr('To','إلى'),
            $tr('Net','الصافي'),$tr('Paid','المدفوع'),$tr('Remaining','المتبقي')],$rows);
        break;
    case 'company':
        echo '<div class="mb-metrics">'.$metric($tr('Company','الشركة'),$h($companyName)).$metric($tr('City','المدينة'),$h($mysoc->town??'—'))
            .$metric($tr('Base currency','العملة الأساسية'),$h($base)).'</div>';
        echo $link($native('/admin/company.php'),$tr('Company details and logo','بيانات الشركة والشعار'),'edit',true);
        break;
    case 'backup':
        echo '<p class="mb-muted">'.$tr('Choose the data and format in the ERP backup wizard. Opening this page does not create a copy.','اختر البيانات والصيغة من أداة النسخ الاحتياطي. فتح هذه الصفحة لا ينشئ نسخة.').'</p>';
        echo $link($native('/admin/tools/dolibarr_export.php'),$tr('Open backup options','خيارات النسخ الاحتياطي'),'database',true);
        break;
    }
} catch (Throwable $error) {
    dol_syslog('Boards '.$financeView.' unavailable ('.get_class($error).')',LOG_ERR);
    if (!headers_sent()) http_response_code(500);
    echo '<p role="alert" data-source-error>'.$tr('Records unavailable. Please retry or contact the administrator.','تعذر تحميل السجلات. أعد المحاولة أو راجع المسؤول.').'</p>';
}
?>
</main>
<script src="<?= $h(cpo_asset('/custom/chinaplanetoperations/js/board_voucher.js')) ?>" defer></script>
<script src="<?= $h(cpo_asset('/custom/chinaplanetoperations/js/board_finance.js')) ?>" defer></script>
<?php
llxFooter();
$db->close();
