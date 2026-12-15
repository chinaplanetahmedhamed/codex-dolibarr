<?php
declare(strict_types=1);

require_once __DIR__.'/CustomerAccountPolicy.class.php';
require_once __DIR__.'/CustomerFinanceLink.class.php';

/** Staff-only sales order projection. A Board expense never changes an order price. */
final class CustomerOrderBalance
{
    private int $entity;
    private string $base;
    private CustomerAccountPolicy $policy;

    public function __construct(private $db, private $user, private $conf)
    {
        $this->entity = (int) $conf->entity;
        $this->base = self::currency((string) ($conf->currency ?? ''));
        $this->policy = new CustomerAccountPolicy($db, $user, $this->entity);
    }

    /** Called only with the statement produced for this session, never a submitted balance. */
    public function forStatement(array $statement, string $today): ?array
    {
        if (!empty($statement['task']) || !$this->policy->allowed('read')
            || empty($this->conf->global->CPO_ACCOUNT_STATEMENTS_ENABLED)) return null;
        foreach (['order'=>'commande', 'invoice'=>'facture', 'bank'=>'banque'] as $module=>$permission) {
            if (!isModEnabled($module) || (empty($this->user->admin) && !$this->user->hasRight($permission, 'lire'))) return null;
        }
        $customer = (int) $statement['customer']['rowid'];
        $project = (int) $statement['project'];
        $this->policy->scope($customer, $project);
        try {
            $orders = [];
            foreach ($this->sourceRows($customer, $project) as $row) {
                $orders[(int) $row->order_id][] = $row;
            }
            $result = [];
            $native = [];
            foreach ($orders as $rows) {
                $order = $this->position($rows, $today);
                foreach ($order['payments'] as $payment) {
                    $key = $order['project'].'/'.$payment['id'].'/'.$payment['date'].'/'.$order['currency'];
                    $native[$key] = bcadd($native[$key] ?? '0', $payment['minor'], 0);
                }
                $result[] = $order;
            }
            if ($result) {
                $unmatched = $this->unmatchedReceipts($customer, $statement['rows'], $native);
                foreach ($result as $i=>$order) {
                    if (isset($unmatched[$order['project']])) $result[$i] = self::review($order, 'allocation');
                }
            }
            return ['state'=>'ready', 'orders'=>$result];
        } catch (RuntimeException $e) {
            // A secondary source failure must never turn into a zero balance or erase the cash statement.
            return ['state'=>'unavailable', 'orders'=>[]];
        }
    }

    private function query(string $sql)
    {
        $r = $this->db->query($sql);
        if (!$r) throw new RuntimeException('Order balance source unavailable.');
        return $r;
    }

    /** Join each native allocation once, including a payment split across different invoices.
     * Keep a missing/mismatched target visible as a conflict without returning its identifiers. */
    private function sourceRows(int $customer, int $project): Generator
    {
        $p = MAIN_DB_PREFIX;
        $scope = $this->policy->projectSql();
        $where = $project ? 'o.fk_projet='.$project : '1=1';
        $r = $this->query("SELECT o.rowid order_id, o.ref order_ref, o.fk_projet project_id,
            o.multicurrency_code order_currency, o.total_ttc, o.multicurrency_total_ttc,
            link.fk_target target_id, f.rowid invoice_id, f.ref invoice_ref, f.fk_statut invoice_status,
            f.type invoice_type, f.multicurrency_code invoice_currency, f.paye invoice_paid,
            EXISTS (SELECT 1 FROM {$p}element_element otherlink
                WHERE otherlink.sourcetype='commande' AND otherlink.targettype='facture'
                AND otherlink.fk_target=f.rowid AND otherlink.fk_source<>o.rowid) shared_invoice,
            EXISTS (SELECT 1 FROM {$p}facture adjustment WHERE adjustment.entity=o.entity
                AND adjustment.fk_facture_source=f.rowid AND adjustment.fk_statut IN (1,2)) adjusted,
            EXISTS (SELECT 1 FROM {$p}societe_remise_except cr
                LEFT JOIN {$p}facturedet fd ON fd.rowid=cr.fk_facture_line
                WHERE cr.entity=o.entity AND (cr.fk_facture=f.rowid OR fd.fk_facture=f.rowid)) credit_used,
            a.rowid allocation_id,a.amount,a.multicurrency_code allocation_currency,a.multicurrency_amount,
            pay.rowid payment_id,pay.ref payment_ref,pay.datep,pay.statut payment_status,ba.rowid bank_account
            FROM {$p}commande o
            LEFT JOIN {$p}projet p ON p.rowid=o.fk_projet AND p.entity=o.entity AND p.fk_soc=o.fk_soc
            LEFT JOIN {$p}element_element link ON link.sourcetype='commande'
                AND link.targettype='facture' AND link.fk_source=o.rowid
            LEFT JOIN {$p}facture f ON f.rowid=link.fk_target AND f.entity=o.entity AND f.fk_soc=o.fk_soc
                AND (COALESCE(f.fk_projet,0)=0 OR f.fk_projet=o.fk_projet)
            LEFT JOIN {$p}paiement_facture a ON a.fk_facture=f.rowid
            LEFT JOIN {$p}paiement pay ON pay.rowid=a.fk_paiement AND pay.entity=o.entity
            LEFT JOIN {$p}bank b ON b.rowid=pay.fk_bank AND b.amount>0
            LEFT JOIN {$p}bank_account ba ON ba.rowid=b.fk_account AND ba.entity=o.entity
            WHERE o.entity=".$this->entity." AND o.fk_soc=".$customer." AND o.fk_statut IN (1,2,3)
                AND (COALESCE(o.fk_projet,0)=0 OR (".$scope.")) AND ".$where."
            ORDER BY o.rowid DESC, f.rowid, a.rowid");
        while ($row = $this->db->fetch_object($r)) yield $row;
    }

    private static function currency(string $code): string
    {
        $code = strtoupper(trim($code));
        return $code === 'RMB' ? 'CNY' : $code;
    }

    // The existing account supports cents. Do not round unknown precision or malformed native amounts.
    private static function cents($amount): ?string
    {
        $value = (string) $amount;
        if (!preg_match('/^[0-9]{1,16}(?:[.][0-9]{1,2}0*)?$/D', $value) || bccomp($value, '0', 2) <= 0) return null;
        return bcmul($value, '100', 0);
    }

    private static function review(array $order, string $reason): array
    {
        $order['review'] = $reason;
        $order['paid_minor'] = $order['remaining_minor'] = $order['credit_minor'] = null;
        $order['payments'] = [];
        return $order;
    }

    private function position(array $rows, string $today): array
    {
        $first = $rows[0];
        $currency = self::currency((string) $first->order_currency) ?: $this->base;
        $foreign = $currency !== $this->base;
        $total = self::cents($foreign ? $first->multicurrency_total_ttc : $first->total_ttc);
        $order = ['id'=>(int) $first->order_id, 'ref'=>(string) $first->order_ref, 'project'=>(int) $first->project_id,
            'currency'=>$currency, 'total_minor'=>$total, 'paid_minor'=>'0', 'payments'=>[], 'review'=>null];
        if ($total === null || !preg_match('/^[A-Z]{3}$/D', $currency) || !preg_match('/^[A-Z]{3}$/D', $this->base)) {
            return self::review($order, 'amount');
        }
        $validation = getDolGlobalInt('BILL_ADD_PAYMENT_VALIDATION');
        $seen = [];
        $allocations = [];
        $hasInvoice = false;
        foreach ($rows as $row) {
            if (!$row->target_id) continue;
            if (!$row->invoice_id) return self::review($order, 'invoice');
            if ((int) $row->invoice_status === 0 && !$row->allocation_id) continue;
            if (!in_array((int) $row->invoice_status, [1,2], true)
                || !in_array((int) $row->invoice_type, [0,3], true)
                || $row->shared_invoice || $row->adjusted || $row->credit_used
                || (self::currency((string) $row->invoice_currency) ?: $this->base) !== $currency) {
                return self::review($order, 'invoice');
            }
            $hasInvoice = true;
            if (!$row->allocation_id) {
                if ($row->invoice_paid) return self::review($order, 'payment');
                continue;
            }
            if (isset($seen[$row->allocation_id])) continue;
            $seen[$row->allocation_id] = true;
            $key = $row->invoice_id.'/'.$row->payment_id;
            $date = substr((string) $row->datep, 0, 10);
            $amount = self::cents($foreign ? $row->multicurrency_amount : $row->amount);
            $code = self::currency((string) $row->allocation_currency);
            if (!$row->payment_id || !$row->bank_account || isset($allocations[$key])
                || ($code !== '' && $code !== $currency) || $amount === null
                || !in_array((string) $row->payment_status, $validation ? ['1'] : ['0','1'], true)
                || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $parts)
                || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) || $date > $today) {
                return self::review($order, 'payment');
            }
            $allocations[$key] = true;
            $order['paid_minor'] = bcadd($order['paid_minor'], $amount, 0);
            $order['payments'][] = ['id'=>(int) $row->payment_id, 'ref'=>(string) $row->payment_ref,
                'invoice'=>(string) $row->invoice_ref, 'invoice_id'=>(int) $row->invoice_id,
                'date'=>$date, 'minor'=>$amount];
        }
        if (!$hasInvoice) return self::review($order, 'invoice');
        $diff = bcsub($total, $order['paid_minor'], 0);
        $over = bccomp($diff, '0', 0) < 0;
        $order['remaining_minor'] = $over ? '0' : $diff;
        $order['credit_minor'] = $over ? bcsub('0', $diff, 0) : '0';
        return $order;
    }

    /** Manual receipts are never additional native cash. Require explicit matching proof
     * before showing a definitive amount for a project containing a Board receipt. */
    private function unmatchedReceipts(int $customer, array $rows, array $native): array
    {
        $incoming = [];
        foreach ($rows as $row) {
            if ($row['reversed'] || $row['reversal_of']) continue;
            $payload = $row['payload'];
            if ($payload['direction'] !== 'received' && ($payload['kind'] ?? '') !== 'refund') continue;
            foreach ($row['allocations'] as $line) {
                $project = (int) $line['project'];
                if (!$project) continue; // Unallocated customer cash never pays an order automatically.
                $id = $row['id'];
                $incoming[$id][$project] = bcadd($incoming[$id][$project] ?? '0', (string) $line['original_minor'], 0);
            }
        }
        if (!$incoming) return [];
        $links = [];
        if (CustomerFinanceLink::enabled($this->conf)) {
            $r = $this->query('SELECT fk_entry,entry_version,source_key FROM '.MAIN_DB_PREFIX.'cpo_account_finance_link'
                .' WHERE entity='.$this->entity.' AND fk_soc='.$customer.' AND active_key=source_key');
            while ($link = $this->db->fetch_object($r)) $links[$link->fk_entry][$link->entry_version] = $link->source_key;
        }
        $review = [];
        foreach ($rows as $row) {
            $payload = $row['payload'];
            $source = $links[$row['id']][$row['version']] ?? '';
            foreach ($incoming[$row['id']] ?? [] as $project=>$amount) {
                $key = $project.'/'.substr($source, 8).'/'.$payload['date'].'/'.self::currency($payload['currency']);
                if ($payload['direction'] !== 'received' || !preg_match('/^payment:[1-9][0-9]*$/D', $source)
                    || !isset($native[$key]) || $native[$key] !== $amount) {
                    $review[$project] = true;
                }
                unset($native[$key]);
            }
        }
        return $review;
    }
}
