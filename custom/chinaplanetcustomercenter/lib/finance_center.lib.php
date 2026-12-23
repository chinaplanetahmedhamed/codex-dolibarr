<?php
/** Read-only projection of existing Dolibarr accounts. No payment or posting endpoints. */
function cpfc_allowed($user, int $entity): bool
{
    return $entity > 0 && !empty($user->id) && empty($user->socid) && empty($user->fk_soc)
        && (int) ($user->status ?? $user->statut ?? 1) === 1
        && (!isset($user->entity) || (int)$user->entity === $entity || (!empty($user->admin) && (int)$user->entity === 0))
        && (!empty($user->admin) || $user->hasRight('chinaplanetcustomercenter','write'));
}

function cpfc_bank_allowed($user, int $entity, bool $enabled): bool
{
    return $enabled && cpfc_allowed($user,$entity) && (!empty($user->admin) || $user->hasRight('banque','lire'));
}

function cpfc_date(string $value, string $today): string
{
    return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D',$value,$m) && checkdate((int)$m[2],(int)$m[3],(int)$m[1])
        && $value <= $today ? $value : $today;
}

function cpfc_rows($db, string $sql): Generator
{
    $result=$db->query($sql);
    if (!$result) throw new RuntimeException('Finance query failed');
    while ($row=$db->fetch_object($result)) yield $row;
}

/** Group by account first. Internal transfers belong to both bank statements, never company revenue. */
function cpfc_bank($db, int $entity, string $date, string $fallback): array
{
    $prefix=MAIN_DB_PREFIX;
    $end=$db->escape((new DateTimeImmutable($date))->modify('+1 day')->format('Y-m-d'));
    $start=$db->escape(substr($date,0,7).'-01');
    $source=" FROM {$prefix}bank_account a LEFT JOIN {$prefix}bank b ON b.fk_account=a.rowid AND b.dateo<'$end'
        WHERE a.entity=$entity AND a.clos=0";
    $sql="SELECT a.rowid,a.label,a.currency_code,COALESCE(SUM(b.amount),0) balance,
        SUM(CASE WHEN b.dateo>='$start' AND b.amount>0 THEN b.amount ELSE 0 END) inflow,
        SUM(CASE WHEN b.dateo>='$start' AND b.amount<0 THEN -b.amount ELSE 0 END) outflow
        $source GROUP BY a.rowid,a.label,a.currency_code ORDER BY a.label,a.rowid";
    $accounts=[];
    foreach (cpfc_rows($db,$sql) as $a) {
        $code=cpcc_financial_currency(trim((string)$a->currency_code) ?: $fallback,'');
        if (!$code) throw new RuntimeException('Invalid account currency');
        $accounts[(int)$a->rowid]=['id'=>(int)$a->rowid,'name'=>(string)$a->label,'currency'=>$code,
            'balance'=>(float)$a->balance,'in'=>(float)$a->inflow,'out'=>(float)$a->outflow,'days'=>[],'recent'=>[]];
    }
    if (!$accounts) return [];
    $daily="SELECT a.rowid,SUBSTR(b.dateo,9,2) daynum,
        SUM(CASE WHEN b.amount>0 THEN b.amount ELSE 0 END) inflow,
        SUM(CASE WHEN b.amount<0 THEN -b.amount ELSE 0 END) outflow
        $source AND b.dateo>='$start' GROUP BY a.rowid,SUBSTR(b.dateo,9,2)";
    foreach (cpfc_rows($db,$daily) as $d) {
        if (!isset($accounts[$d->rowid])) throw new RuntimeException('Account changed');
        $accounts[$d->rowid]['days'][(int)$d->daynum]=['in'=>(float)$d->inflow,'out'=>(float)$d->outflow];
    }
    foreach ($accounts as $id=>&$account) {
        $recent="SELECT b.rowid,b.dateo,b.amount $source AND a.rowid=$id AND b.rowid IS NOT NULL
            ORDER BY b.dateo DESC,b.rowid DESC".$db->plimit(8);
        foreach (cpfc_rows($db,$recent) as $b) {
            $account['recent'][]=['id'=>(int)$b->rowid,'date'=>substr((string)$b->dateo,0,10),'amount'=>(float)$b->amount];
        }
    }
    unset($account);
    return $accounts;
}

/** The existing summary helpers treat a failed SELECT as an empty result. Fail the panel instead. */
final class CpfcReadSource
{
    private $db;
    public function __construct($db) { $this->db=$db; }
    public function query($sql) {
        if (!preg_match('/^\s*(SELECT|SHOW)\b/i',$sql)) throw new LogicException('Read only');
        $r=$this->db->query($sql);
        if (!$r) throw new RuntimeException('Statement unavailable');
        return $r;
    }
    public function __call($method,$args) { return $this->db->$method(...$args); }
}

function cpfc_customers($db, string $scope, string $fallback, string $date): array
{
    $source=new CpfcReadSource($db);
    $customers=[];
    $totals=[];
    $sql="SELECT s.rowid,s.nom,s.status,s.client FROM ".MAIN_DB_PREFIX."societe s WHERE ($scope) AND s.client IN (1,2,3) ORDER BY s.nom,s.rowid";
    foreach (cpfc_rows($source,$sql) as $customer) {
        $id=(int)$customer->rowid;
        $summary=cpcc_financial_summary($source,$id,$fallback,0,$date);
        $invoices=cpcc_financial_unpaid_invoices($source,$id,$fallback,0,$date);
        $late=0;
        foreach ($invoices as $invoice) {
            $code=$invoice['currency'];
            $summary[$code]['openCount']=($summary[$code]['openCount'] ?? 0)+1;
            if (empty($invoice['due_date']) || $invoice['due_date']==='0000-00-00' || $invoice['due_date']>=$date) continue;
            $late++;
            $summary[$code]['lateCount']=($summary[$code]['lateCount'] ?? 0)+1;
            $summary[$code]['overdue']=($summary[$code]['overdue'] ?? 0)+(float)$invoice['remaining'];
        }
        foreach ($summary as $code=>$values) {
            foreach ($values as $field=>$value) $totals[$code][$field]=($totals[$code][$field] ?? 0)+$value;
        }
        $usd=cpcc_financial_total_usd($summary);
        $customers[]=['id'=>$id,'name'=>(string)$customer->nom,'balances'=>$summary,'late'=>$late,
            'active'=>(int)$customer->status===1 && in_array((int)$customer->client,[1,3],true),
            'usd'=>empty($usd['missing'])?$usd['total']:null];
    }
    ksort($totals);
    $usd=cpcc_financial_total_usd($totals);
    return ['customers'=>$customers,'totals'=>$totals,'usd'=>empty($usd['missing'])?$usd['total']:null];
}

function cpfc_account_allowed($user, int $entity): bool
{
    return cpfc_allowed($user,$entity) && isModEnabled('invoice')
        && (!empty($user->admin) || ($user->hasRight('facture','lire')
            && $user->hasRight('societe','lire') && $user->hasRight('chinaplanetcustomercenter','read')));
}

/** A single customer's current position. Restrict the customer before reading any money. */
function cpfc_account($db, $user, $conf, string $scope, int $id, string $today): ?array
{
    $entity=(int)$conf->entity;
    if ($id<=0 || !cpfc_account_allowed($user,$entity)) return null;
    $source=new CpfcReadSource($db);
    $prefix=MAIN_DB_PREFIX;
    $customer=null;
    foreach (cpfc_rows($source,"SELECT s.rowid,s.nom,s.status,s.client FROM {$prefix}societe s
        WHERE ($scope) AND s.entity=$entity AND s.rowid=$id AND s.client IN (1,2,3)") as $row) {
        if ((int)$row->rowid===$id) $customer=$row;
    }
    if (!$customer) return null;
    $fallback=cpcc_financial_currency($conf->currency ?? 'USD');
    $operations=isModEnabled('chinaplanetoperations');
    $projectScope=$operations ? (new InternalTaskWorkspaceService($db,$user,$entity))->projectSql('p') : '1=0';
    $orderData=cpfc_account_orders($source,$user,$conf,$id,$today,$operations);

    // Read allocations independently of order links. A split receipt has one row per allocation.
    // A deposit is visible as a receipt but never a second sale.
    $sql="SELECT f.rowid invoice_id,f.ref invoice_ref,f.type,f.fk_statut,f.paye,f.multicurrency_code,p.ref project_ref,
            a.rowid allocation_id,a.amount,a.multicurrency_amount,pay.ref payment_ref,pay.datep
        FROM {$prefix}facture f
        LEFT JOIN {$prefix}projet p ON p.rowid=f.fk_projet AND p.entity=f.entity AND p.fk_soc=f.fk_soc AND ($projectScope)
        LEFT JOIN {$prefix}paiement_facture a ON a.fk_facture=f.rowid
        LEFT JOIN {$prefix}paiement pay ON pay.rowid=a.fk_paiement AND pay.entity=f.entity
            AND ".cpcc_financial_payment_status_sql('pay')."
        WHERE f.entity=$entity AND f.fk_soc=$id AND f.fk_statut IN (1,2) AND f.type IN (0,1,3,5)
        ORDER BY pay.datep DESC,a.rowid DESC";
    $visible=$payments=$allocated=[];
    foreach (cpfc_rows($source,$sql) as $row) {
        $invoice=(int)$row->invoice_id;
        $deposit=(int)$row->type===3;
        if (!$deposit) $visible[$invoice]=['project'=>(string)$row->project_ref,
            'open'=>(int)$row->fk_statut===1 && (int)$row->paye===0];
        if ($row->payment_ref===null) continue;
        $multi=trim((string)$row->multicurrency_code)!=='';
        $amount=(float)($multi?$row->multicurrency_amount:$row->amount);
        $allocated[$invoice]=($allocated[$invoice]??0)+$amount;
        $payments[]=['ref'=>(string)$row->payment_ref,'date'=>substr((string)$row->datep,0,10),
            'invoice'=>$deposit?null:$invoice,'document'=>(string)$row->invoice_ref,'deposit'=>$deposit,
            'amount'=>$amount,'currency'=>cpcc_financial_currency($row->multicurrency_code,$fallback)];
    }
    $invoices=[];
    foreach (cpcc_financial_customer_invoices($source,$id,$fallback) as $invoice) {
        $key=$invoice['id'];
        if (!isset($visible[$key])) continue;
        // Refuse an inconsistent read (including a cross-entity allocation) instead of reporting a false zero.
        if (abs(($allocated[$key]??0)-$invoice['direct_paid'])>=0.005) throw new RuntimeException('Payment reconciliation required');
        $doc=array_intersect_key($invoice,array_flip(['id','ref','date','due_date','currency','total','paid',
            'direct_paid','applied_credit','remaining','status']));
        $doc['project']=$visible[$key]['project'];
        // A closed invoice can have a settlement difference. Do not turn it into debt or an imaginary receipt.
        $doc['review']=!$visible[$key]['open'] && $doc['remaining']>0.005;
        if ($doc['review']) $doc['remaining']=null;
        $doc['orders']=array_values($orderData['links'][$key]??[]);
        $invoices[]=$doc;
    }
    return ['id'=>$id,'name'=>(string)$customer->nom,'active'=>(int)$customer->status===1 && in_array((int)$customer->client,[1,3],true),
        'invoices'=>$invoices,'totals'=>cpcc_financial_invoice_totals($invoices),'payments'=>$payments,
        'orders'=>$orderData['orders'],'cash'=>$orderData['cash']];
}

/** Keep posted Boards movements and order balances informational. Never sum them into invoices. */
function cpfc_account_orders($db,$user,$conf,int $id,string $today,bool $enabled): array
{
    $result=['orders'=>null,'cash'=>null,'links'=>[]];
    if (!$enabled || empty($conf->global->CPO_ACCOUNT_STATEMENTS_ENABLED)
        || (empty($user->admin) && !$user->hasRight('chinaplanetoperations','account_read'))) return $result;
    try {
        require_once __DIR__.'/../../chinaplanetoperations/lib/account_bootstrap.lib.php';
        require_once __DIR__.'/../../chinaplanetoperations/class/CustomerOrderBalance.class.php';
        $statement=cpo_account_service($db,$user,$conf)->statement($id);
        $states=[];
        $enabledReview=CustomerFinanceLink::enabled($conf);
        if ($enabledReview) {
            try {
                $states=(new CustomerFinanceLink($db,(int)$conf->entity,$conf->currency ?? 'USD'))->reviewStates($id,$statement['rows']);
            } catch (Throwable $e) { dol_syslog('Finance review status unavailable',LOG_ERR); }
        }
        $result['cash']=[];
        foreach (array_reverse($statement['rows']) as $row) {
            $data=$row['payload'];
            $result['cash'][]=['ref'=>(string)(($data['reference']??'')?:'#'.$row['id']),'date'=>$data['date'],
                'direction'=>$data['direction'],'amount'=>CustomerAccountAmount::money($row['scoped_original_minor']),
                'currency'=>cpcc_financial_currency($data['currency']),'review_state'=>$states[$row['id']]??($enabledReview?'unavailable':'disabled'),'entry_id'=>$row['id'],'reversal'=>!!$row['reversal_of'],'reversed'=>$row['reversed']];
        }
        $positions=(new CustomerOrderBalance($db,$user,$conf))->forStatement($statement,$today);
        if ($positions===null) return $result;
        if ($positions['state']!=='ready') throw new RuntimeException('Orders unavailable');
        $allowed=[];
        foreach ($positions['orders'] as $order) {
            $item=['id'=>$order['id'],'ref'=>$order['ref'],'currency'=>cpcc_financial_currency($order['currency']),
                'review'=>!empty($order['review'])];
            foreach (['total','paid','remaining','credit'] as $key) {
                $item[$key]=isset($order[$key.'_minor'])?CustomerAccountAmount::money($order[$key.'_minor']):null;
            }
            $allowed[$order['id']]=$item;
        }
        // Intersect real document links with the orders authorized by the Operations service.
        $p=MAIN_DB_PREFIX;
        $entity=(int)$conf->entity;
        if ($allowed) foreach (cpfc_rows($db,"SELECT DISTINCT e.fk_source,e.fk_target FROM {$p}element_element e
            JOIN {$p}facture f ON f.rowid=e.fk_target AND f.entity=$entity AND f.fk_soc=$id
            JOIN {$p}commande c ON c.rowid=e.fk_source AND c.entity=f.entity AND c.fk_soc=f.fk_soc
            WHERE e.sourcetype='commande' AND e.targettype='facture'
            AND (COALESCE(f.fk_projet,0)=0 OR f.fk_projet=c.fk_projet) ORDER BY e.fk_source") as $link) {
            if (isset($allowed[$link->fk_source])) $result['links'][$link->fk_target][]=$allowed[$link->fk_source]['ref'];
        }
        $result['orders']=array_values($allowed);
    } catch (Throwable $e) {
        $result['orders']=false;
        $result['links']=[];
        if ($result['cash']===null) $result['cash']=false;
        dol_syslog('Financial Center order statement unavailable',LOG_ERR);
    }
    return $result;
}

/** A legacy installation may still provide the portfolio. Boards-only installations keep their scoped links. */
function cpfc_statement_path(int $customer = 0, bool $arabic = false, bool $collect = false): string
{
    $lang = $arabic ? '&lang=ar_SA' : '';
    if (is_file(__DIR__.'/../admin/financial_portfolio.php')) {
        $url = dol_buildpath('/chinaplanetcustomercenter/admin/financial_portfolio.php', 1);
        if ($customer > 0) return $url.'?view=account&socid='.$customer.$lang.($collect ? '#receive' : '');
        return $url.($arabic ? '?lang=ar_SA' : '').'#clients';
    }
    if ($customer > 0) return dol_buildpath('/chinaplanetoperations/tasks/account.php', 1).'?customer='.$customer.$lang;
    return dol_buildpath('/chinaplanetoperations/tasks/boards.php', 1).'?view=wallets'.$lang;
}
