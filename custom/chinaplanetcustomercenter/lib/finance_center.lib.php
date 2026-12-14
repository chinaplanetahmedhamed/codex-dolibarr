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
