<?php
/** Customer projection only. Board approvals and invoice publication remain independent. */
require_once __DIR__.'/financial.lib.php';
require_once __DIR__.'/../../chinaplanetoperations/class/CustomerFinanceLink.class.php';

class CpccActivityReadDatabase
{
    private $db;
    public function __construct($db) { $this->db = $db; }
    public function query($sql)
    {
        if (!preg_match('/^\s*(SELECT|SHOW)\b/i', $sql)) throw new RuntimeException('Read only');
        $result = $this->db->query($sql);
        if ($result === false) throw new RuntimeException('Customer finance unavailable');
        return $result;
    }
    public function escape($value) { return $this->db->escape($value); }
    public function fetch_object($result) { return $this->db->fetch_object($result); }
    public function num_rows($result) { return $this->db->num_rows($result); }
}

function cpcc_customer_activity($db, $conf, int $customer, int $project = 0): array
{
    $entity = (int) $conf->entity;
    if ($customer <= 0 || $project < 0 || $entity <= 0 || $entity !== (int) $GLOBALS['conf']->entity
        || !cpcc_customer_cash_published($conf)) return [];
    $db = new CpccActivityReadDatabase($db);
    $base = cpcc_financial_currency($conf->currency ?: 'USD');
    $finance = new CustomerFinanceLink($db, $entity, $conf->currency ?: 'USD');
    $board = $finance->rows($customer, $project);
    $approved = $project ? $finance->rows($customer) : $board;

    // Remember *all* linked payments. An invalid or withdrawn link must never
    // fall through as a fresh cash receipt on the combined statement.
    $prefix = MAIN_DB_PREFIX;
    $links = $paymentByEntry = [];
    $res = $db->query("SELECT fk_entry,source_key,active_key FROM ".$prefix."cpo_account_finance_link
        WHERE entity=".$entity." AND fk_soc=".$customer." AND source_key LIKE 'payment:%'");
    while ($obj = $db->fetch_object($res)) {
        if (!preg_match('/^payment:([1-9][0-9]*)$/D', $obj->source_key, $m)) continue;
        $links[(int)$m[1]] = false;
        if ($obj->active_key === $obj->source_key) $paymentByEntry[(int)$obj->fk_entry] = (int)$m[1];
    }
    foreach ($approved as $row) {
        $payment = $paymentByEntry[(int)$row['id']] ?? 0;
        if ($payment) $links[$payment] = true;
    }
    // Older Board readers intentionally omit source keys. Use only IDs already
    // returned by the reviewed reader, never publish a link or proof identifier.
    foreach ($board as &$row) {
        $payment = $paymentByEntry[(int)$row['id']] ?? 0;
        $row['source_key'] = $payment ? 'payment:'.$payment : '';
        $row['invoices'] = [];
    }
    unset($row);

    $projects = [];
    $res = $db->query("SELECT rowid,ref,title FROM ".$prefix."projet WHERE entity=".$entity." AND fk_soc=".$customer);
    while ($obj = $db->fetch_object($res)) $projects[(int)$obj->rowid] = $obj->ref.' · '.$obj->title;
    if ($project && !isset($projects[$project])) return [];
    $ledger = cpcc_financial_statement($db, $customer, $base, 0, '', true);
    $refs = [];
    foreach ($ledger as $r) {
        if (!empty($r['payment_id']) && !empty($r['invoice_id']) && (!$project || $project === (int)$r['project_id'])) {
            $refs[$r['payment_id']][$r['invoice_id']] = ['id'=>(int)$r['invoice_id'], 'ref'=>$r['invoice_ref']];
        }
    }
    foreach ($board as &$row) {
        $payment = $paymentByEntry[(int)$row['id']] ?? 0;
        if ($payment) $row['invoices'] = array_values($refs[$payment] ?? []);
    }
    unset($row);
    return cpcc_activity_merge($board, $ledger, $links, $projects, $base, $project);
}

/** No private notes, bank labels, proof identifiers or raw accounting payloads. */
function cpcc_activity_merge(array $board, array $ledger, array $links, array $projects, string $base, int $project): array
{
    $result = [];
    $clearing = [];
    $unlinkedInvoices = [];
    foreach ($ledger as $r) {
        if ($r['type'] === 'native_settlement') $clearing[$r['payment_id']] = true;
        if (isset($r['invoice_type']) && !in_array($r['invoice_type'], [0,1,5], true)) {
            $unlinkedInvoices[$r['invoice_id']] = true;
        }
    }
    foreach ($board as $r) {
        if (preg_match('/^payment:(\d+)$/D', $r['source_key'], $m)) {
            $links[(int)$m[1]] = true;
            if (isset($clearing[(int)$m[1]])) continue;
        }
        $r['label_key'] = $r['kind'] === 'refund' ? 'CPCCBoardCashRefund'
            : ($r['direction'] === 'received' ? 'CPCCActivityReviewed' : 'CPCCBoardCashSpent');
        $r['id'] = 'board-'.$r['id'];
        $r['currency'] = cpcc_financial_currency($r['currency'], $base);
        foreach ($r['invoices'] as $i=>$invoice) {
            if (isset($unlinkedInvoices[$invoice['id']])) $r['invoices'][$i]['link'] = false;
        }
        unset($r['source_key']);
        $result[] = $r;
    }

    foreach ($ledger as $r) {
        $pid = (int) $r['project_id'];
        if ($project && $pid !== $project) continue;
        $payment = (int) ($r['payment_id'] ?? 0);
        $kind = $r['type'];
        if ($payment && isset($links[$payment])) {
            if (!$links[$payment] || $r['direction'] === 'C') continue;
        }
        $direction = $r['direction'] === 'C' ? 'received' : 'spent';
        $label = $direction === 'received' ? 'CPCCActivityReceipt' : 'CPCCActivityExpense';
        if ($kind === 'native_settlement') {
            $direction = 'memo';
            $label = 'CPCCActivityClearing';
        } elseif (in_array($kind, ['native_invoice_allocation','native_credit_allocation','native_settlement_allocation','invoice_allocation'], true)) {
            $direction = 'allocated';
            $label = $kind === 'native_settlement_allocation' ? 'CPCCActivityAppliedSettlement'
                : ($kind === 'native_credit_allocation' ? 'CPCCActivityCredit' : 'CPCCActivityDirect');
        } elseif ($kind === 'native_deposit_receipt') {
            $label = 'CPCCActivityDeposit';
        } elseif ($kind === 'fx_in' || $kind === 'fx_out') {
            $label = $kind === 'fx_in' ? 'CPCCActivityFxIn' : 'CPCCActivityFxOut';
        }
        $minor = (string)(int)round(abs($r['amount']) * 100);
        if ($minor === '0') continue;
        if ($r['amount'] < 0 && $direction !== 'memo') {
            $direction = $direction === 'received' ? 'spent' : 'received';
            $label = 'CPCCActivityReversal';
        }
        $currency = cpcc_financial_currency($r['currency'], $base);
        $isUsd = $currency === 'USD';
        $invoices = [];
        if (!empty($r['invoice_id'])) {
            $invoices[] = ['id'=>(int)$r['invoice_id'], 'ref'=>$r['invoice_ref'],
                'link'=>in_array((int)($r['invoice_type'] ?? 0), [0,1,5], true)];
        }
        $result[] = [
            'id'=>$r['id'], 'date'=>substr($r['date'], 0, 10), 'kind'=>$kind, 'label_key'=>$label,
            'direction'=>$direction, 'currency'=>$currency, 'original_minor'=>$minor,
            'base_minor'=>$isUsd ? $minor : null, 'rate'=>$isUsd ? '1' : null,
            'rate_date'=>null, 'projects'=>isset($projects[$pid]) ? [$pid=>$projects[$pid]] : [],
            'invoices'=>$invoices, 'source_ref'=>$r['source_ref'] ?? '',
        ];
    }
    $order = ['received'=>0, 'memo'=>1, 'allocated'=>2, 'spent'=>3];
    usort($result, static function ($a,$b) use ($order) {
        return strcmp($a['date'], $b['date']) ?: ($order[$a['direction']] <=> $order[$b['direction']])
            ?: strnatcmp($a['id'], $b['id']);
    });
    return $result;
}

function cpcc_activity_delta(array $row): string
{
    if ($row['direction'] === 'memo') return '0';
    return $row['direction'] === 'received' ? $row['original_minor'] : '-'.$row['original_minor'];
}

function cpcc_activity_totals(array $rows): array
{
    $out = [];
    foreach ($rows as $r) {
        $code = $r['currency'];
        $out[$code] ??= ['received'=>'0','allocated'=>'0','spent'=>'0','balance'=>'0'];
        $key = $r['direction'];
        if ($key === 'memo') continue;
        $out[$code][$key] = bcadd($out[$code][$key], $r['original_minor'], 0);
        $out[$code]['balance'] = bcadd($out[$code]['balance'], cpcc_activity_delta($r), 0);
    }
    ksort($out);
    return $out;
}

function cpcc_activity_money($minor): string
{
    $value = CustomerAccountAmount::money($minor);
    return preg_replace('/\B(?=(\d{3})+\.)/', ',', $value);
}

function cpcc_activity_home(array $rows): array
{
    $result = ['publication_pending'=>false, 'mode'=>'cash', 'currencies'=>[], 'rows'=>[],
        'trend'=>[], 'count'=>count($rows)];
    foreach (cpcc_activity_totals($rows) as $currency=>$totals) {
        foreach ($totals as $key=>$minor) $result['currencies'][$currency][$key] = cpcc_activity_money($minor);
    }
    $balances = [];
    foreach ($rows as $i=>$r) {
        $code = $r['currency'];
        $balances[$code] = bcadd($balances[$code] ?? '0', cpcc_activity_delta($r), 0);
        $result['trend'][$code][$r['date']] = ['date'=>$r['date'], 'bal'=>(float)CustomerAccountAmount::money($balances[$code])];
        if ($i >= count($rows) - 5) {
            $r['balance'] = cpcc_activity_money($balances[$code]);
            $r['amount'] = cpcc_activity_money($r['original_minor']);
            $result['rows'][] = $r;
        }
    }
    foreach ($result['trend'] as $code=>$values) $result['trend'][$code] = array_values($values);
    $result['rows'] = array_reverse($result['rows']);
    return $result;
}
