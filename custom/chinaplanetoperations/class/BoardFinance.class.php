<?php
/** Read-only staff projections over native Dolibarr records. No posting or storage here. */
final class BoardFinance
{
    public static function pages($user, $conf, bool $ar): array
    {
        if (empty($user->id) || !empty($user->socid) || !empty($user->fk_soc)
            || (int) ($user->statut ?? 1) !== 1
            || ((int) $user->entity !== (int) $conf->entity && (empty($user->admin) || (int) $user->entity !== 0))) return [];
        $admin = !empty($user->admin);
        $can = static fn(...$right) => $admin || $user->hasRight(...$right);
        $bank = isModEnabled('banque') && $can('banque','lire');
        $staff = isModEnabled('user') && $can('user','user','lire');
        $cash = !empty($conf->global->CPO_ACCOUNT_STATEMENTS_ENABLED)
            && $can('chinaplanetoperations','account_read') && $can('societe','lire');
        $expenses = isModEnabled('expensereport') && $can('expensereport','lire');
        $items = [];
        $add = static function ($enabled,$area,$key,$icon,$en,$arabic) use (&$items,$ar) {
            if ($enabled) $items[$key] = [$area,$icon,$ar ? $arabic : $en];
        };
        $add($cash,'finance','wallets','wallet','Customer funds','خزائن العملاء');
        $add($bank,'finance','treasury','landmark','Treasury & deposits','الخزينة والإيداعات');
        $add($bank,'finance','receipts','hand-holding-usd','Receipts','سندات القبض');
        $add($bank,'finance','payouts','file-invoice-dollar','Payment vouchers','سندات الصرف');
        $add(isModEnabled('facture') && $can('facture','lire') && $can('societe','lire'),'finance','billing','file-invoice','Sales invoices','فواتير المبيعات');
        $add($expenses,'finance','expenses','receipt','Expenses','سجل المصروفات');
        $add($expenses,'finance','categories','tags','Expense categories','بنود المصروفات');
        $add($bank,'finance','results','chart-bar','Financial reports','التقارير المالية');
        $add($staff,'people','employees','id-badge','Employees','دليل الموظفين');
        $add($staff && isModEnabled('salaries') && $can('salaries','read') && $can('salaries','readall'),'people','payroll','money-check-alt','Payroll','مسيرات الرواتب');
        $add($admin,'company','company','building','Company settings','إعدادات الشركة');
        $add($admin,'company','users','user-shield','Users & permissions','المستخدمون والصلاحيات');
        $add($admin,'company','backup','database','Backup','النسخ الاحتياطي');
        if (!$items) return [];
        return ['overview'=>['finance','chart-pie',$ar?'نظرة عامة':'Overview']] + $items;
    }

    public static function period(string $month,string $today): array
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[012])$/D',$month) || $month>substr($today,0,7)) $month=substr($today,0,7);
        $first=$month.'-01';
        return [$first,min($today,(new DateTimeImmutable($first))->format('Y-m-t'))];
    }

    /** Input ordered by book date and id. Opening balances are never monthly cash flows. */
    public static function ledger(iterable $entries,string $start,string $end): array
    {
        $accounts=$totals=$lines=[];
        foreach ($entries as $row) {
            if ($row['day']>$end) continue;
            $code=$row['currency'];
            $key=(int)$row['account'];
            $v=$row['amount'];
            $row['before']=$accounts[$key]['balance']??'0.00';
            $scale=max(2,strlen(explode('.',$v)[1]??''),strlen(explode('.',$totals[$code]['balance']??'0')[1]??''),strlen(explode('.',$row['before'])[1]??''));
            $row['after']=bcadd($row['before'],$v,$scale);
            $accounts[$key]=['currency'=>$code,'balance'=>$row['after']];
            $totals[$code]??=['balance'=>'0.00','in'=>'0.00','out'=>'0.00','transfer'=>'0.00'];
            $totals[$code]['balance']=bcadd($totals[$code]['balance'],$v,$scale);
            if ($row['day']<$start) continue;
            $row['opening']=($row['fk_type']??'')==='SOLD';
            $lines[]=$row;
            if ($row['opening']) continue;
            $k=!empty($row['transfer'])?'transfer':(bccomp($v,'0',$scale)>=0?'in':'out');
            $totals[$code][$k]=bcadd($totals[$code][$k],$k==='out'?bcsub('0',$v,$scale):$v,$scale);
        }
        return ['rows'=>$lines,'totals'=>$totals,'accounts'=>$accounts];
    }

    private $db;
    private $actor;
    private int $entity;
    private array $pages;
    public function __construct($db,$actor,$conf)
    {
        $this->db=$db;
        $this->actor=$actor;
        $this->entity=(int)$conf->entity;
        $this->pages=self::pages($actor,$conf,false);
    }
    private function guard(string $page): void
    {
        if (!isset($this->pages[$page])) throw new RuntimeException('Not authorized',403);
    }
    private function rows(string $sql): array
    {
        $result=$this->db->query(str_replace('{p}',MAIN_DB_PREFIX,$sql));
        if (!$result) throw new RuntimeException('Source unavailable');
        $rows=[];
        while ($obj=$this->db->fetch_object($result)) $rows[]=(array)$obj;
        $this->db->free($result);
        return $rows;
    }
    public function banks(): array
    {
        $this->guard('treasury');
        return $this->rows("SELECT rowid id,ref,label,currency_code,clos FROM {p}bank_account WHERE entity=".$this->entity." ORDER BY clos,ref");
    }
    public function book(string $first,string $last,int $account,string $base): array
    {
        $this->guard('treasury');
        $where=" FROM {p}bank b JOIN {p}bank_account a ON a.rowid=b.fk_account WHERE a.entity=".$this->entity;
        if ($account>0) $where.=" AND a.rowid=".$account;
        $code="COALESCE(NULLIF(a.currency_code,''),'".$this->db->escape($base)."')";
        $from=$this->db->escape($first);
        $until=$this->db->escape($last);
        $opening=$this->rows("SELECT a.rowid account,".$code." currency,CAST(SUM(CAST(b.amount AS DECIMAL(32,8))) AS DECIMAL(32,8)) amount,'0000-00-00' day"
            .$where." AND b.dateo < '".$from."' GROUP BY a.rowid,a.currency_code");
        $rows=$this->rows("SELECT b.rowid id,DATE(b.dateo) day,b.label,b.fk_type,a.rowid account,a.ref,".$code." currency,"
            // A voucher with ambiguous source links must never duplicate a cash line.
            ." (SELECT CASE WHEN COUNT(*)=1 THEN MAX(v.rowid) END FROM {p}payment_various v"
            ." WHERE v.fk_bank=b.rowid AND v.entity=a.entity) document_id,"
            ."CAST(b.amount AS DECIMAL(32,8)) amount,EXISTS(SELECT 1 FROM {p}bank_url bu WHERE bu.fk_bank=b.rowid AND bu.type='banktransfert') transfer"
            .$where." AND b.dateo >= '".$from."' AND b.dateo < DATE_ADD('".$until."', INTERVAL 1 DAY) ORDER BY b.dateo,b.rowid");
        return self::ledger(array_merge($opening,$rows),$first,$last);
    }
    public function employees(bool $allUsers=false): array
    {
        $this->guard($allUsers?'users':'employees');
        $fields=$allUsers?',u.login,u.admin':',u.job,u.office_phone,u.dateemployment,u.dateemploymentend';
        if (!$allUsers && isset($this->pages['payroll'])) $fields.=',CAST(u.salary AS DECIMAL(24,2)) salary';
        return $this->rows("SELECT u.rowid id,u.firstname,u.lastname,u.statut".$fields." FROM {p}user u"
            ." WHERE u.entity=".$this->entity." AND COALESCE(u.fk_soc,0)=0".($allUsers?'':' AND u.employee=1')
            ." ORDER BY u.statut DESC,u.lastname,u.firstname,u.rowid");
    }
    public function salaries(string $first,string $last): array
    {
        $this->guard('payroll');
        return $this->rows("SELECT s.rowid id,s.ref,s.fk_user,s.label,s.datesp,s.dateep,CAST(s.amount AS DECIMAL(24,2)) amount,s.paye,"
            ."u.firstname,u.lastname,COALESCE((SELECT SUM(p.amount) FROM {p}payment_salary p WHERE p.fk_salary=s.rowid AND p.entity=s.entity AND p.datep<CURRENT_DATE+INTERVAL 1 DAY),0) paid"
            ." FROM {p}salary s JOIN {p}user u ON u.rowid=s.fk_user AND u.entity=s.entity WHERE s.entity=".$this->entity
            ." AND COALESCE(s.datesp,s.datep,s.datec) BETWEEN '".$this->db->escape($first)."' AND '".$this->db->escape($last)." 23:59:59' ORDER BY s.rowid DESC");
    }
    public function expenseRows(string $first,string $last,bool $byCategory): array
    {
        $this->guard('expenses');
        $all=!empty($this->actor->admin) || $this->actor->hasRight('expensereport','readall');
        $where="e.entity=".$this->entity." AND e.date_debut BETWEEN '".$this->db->escape($first)."' AND '".$this->db->escape($last)." 23:59:59'";
        if (!$all) $where.=' AND e.fk_user_author='.(int)$this->actor->id;
        if ($byCategory) return $this->rows("SELECT c.id,c.label,c.code,c.active,COALESCE(x.n,0) n,COALESCE(x.total,0) total"
            ." FROM {p}c_type_fees c LEFT JOIN (SELECT d.fk_c_type_fees cat,COUNT(*) n,SUM(d.total_ttc) total"
            ." FROM {p}expensereport_det d JOIN {p}expensereport e ON e.rowid=d.fk_expensereport WHERE ".$where
            ." AND e.fk_statut IN (5,6) GROUP BY d.fk_c_type_fees) x ON x.cat=c.id ORDER BY c.active DESC,c.label");
        return $this->rows("SELECT e.rowid id,e.ref,e.date_debut,e.date_fin,e.fk_statut,e.total_ttc,u.firstname,u.lastname"
            ." FROM {p}expensereport e LEFT JOIN {p}user u ON u.rowid=e.fk_user_author AND u.entity=e.entity WHERE ".$where." ORDER BY e.date_debut DESC,e.rowid DESC");
    }
    public function invoiceStates(int $customer,int $project): array
    {
        $this->guard('wallets');
        if (!isModEnabled('facture') || (empty($this->actor->admin) && !$this->actor->hasRight('facture','lire'))) return [];
        $ws=new InternalTaskWorkspaceService($this->db,$this->actor,$this->entity);
        return array_column($this->rows("SELECT f.rowid,f.fk_statut FROM {p}facture f"
            ." JOIN {p}societe s ON s.rowid=f.fk_soc AND s.entity=f.entity"
            ." WHERE ".$ws->customerSql('s')." AND f.fk_soc=".$customer." AND f.fk_statut IN (1,2) AND f.type IN (0,1,5)"
            .($project>0?" AND f.fk_projet=".$project:"")),'fk_statut','rowid');
    }
    public function customers(string $query,int $page): array
    {
        $this->guard('wallets');
        $ws=new InternalTaskWorkspaceService($this->db,$this->actor,$this->entity);
        $where=$ws->customerSql('s')." AND s.status=1 AND s.client IN (1,3)";
        if ($query!=='') $where.=" AND (s.nom LIKE '%".$this->db->escape($query)."%' OR s.code_client LIKE '%".$this->db->escape($query)."%')";
        return $this->rows("SELECT s.rowid id,s.nom,s.code_client FROM {p}societe s WHERE ".$where." ORDER BY s.nom,s.rowid LIMIT 21 OFFSET ".(max(0,$page-1)*20));
    }
    public function invoices(string $first,string $last): array
    {
        $this->guard('billing');
        $ws=new InternalTaskWorkspaceService($this->db,$this->actor,$this->entity);
        return $this->rows("SELECT f.rowid id,f.ref,f.fk_soc,f.type,f.datef,f.fk_statut,f.paye,s.nom,f.total_ht,f.total_tva,f.total_ttc,"
            ."f.multicurrency_code,f.multicurrency_total_ht,f.multicurrency_total_tva,f.multicurrency_total_ttc FROM {p}facture f"
            ." JOIN {p}societe s ON s.entity=f.entity AND s.rowid=f.fk_soc WHERE f.entity=".$this->entity." AND ".$ws->customerSql('s')
            ." AND f.datef BETWEEN '".$this->db->escape($first)."' AND '".$this->db->escape($last)." 23:59:59' ORDER BY f.datef DESC,f.rowid DESC");
    }
}
