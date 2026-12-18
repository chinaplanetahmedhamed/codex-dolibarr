<?php
declare(strict_types=1);
require_once __DIR__.'/CustomerAccountPolicy.class.php';
require_once __DIR__.'/CustomerAccountAmount.class.php';

/** Operational allocation attribution only; never creates a second cash or bank entry. */
final class SupplierFundingAllocation
{
    public function __construct(private $db, private int $entity, private string $baseCurrency) {}
    private function currency($value): string
    {
        $code=strtoupper(trim((string)$value)) ?: strtoupper($this->baseCurrency);
        return $code==='RMB'?'CNY':$code;
    }
    private function rows(string $sql): array
    {
        $r=$this->db->query($sql);if(!$r)throw new RuntimeException('Supplier funding data unavailable.');
        $rows=[];while($row=$this->db->fetch_object($r))$rows[]=(array)$row;return $rows;
    }
    public static function relation(string $alias): string
    {
        if(!preg_match('/^[a-z][a-z0-9_]*$/D',$alias))throw new InvalidArgumentException('Invalid relation alias.');
        return "$alias.sourcetype='cpo_account_allocation' AND $alias.targettype='order_supplier' AND $alias.relationtype='cpo_supplier_payment'";
    }
    public function options(CustomerAccountPolicy $policy, int $customer, int $order=0, bool $historical=false): array
    {
        if(!$policy->supplierFundingAllowed())return [];
        $policy->customer($customer);
        $p=MAIN_DB_PREFIX;
        $sql="SELECT o.rowid,o.ref,o.fk_projet AS project,o.multicurrency_code AS currency,s.nom AS supplier
          FROM {$p}commande_fournisseur o JOIN {$p}projet p ON p.entity=o.entity AND p.rowid=o.fk_projet
          JOIN {$p}societe s ON s.entity=o.entity AND s.rowid=o.fk_soc
          WHERE o.entity={$this->entity} AND p.fk_soc=$customer AND s.fournisseur=1 ".($historical?'':' AND o.fk_statut IN (1,2,3,4,5)').' AND '.$policy->projectSql().' AND '.$policy->supplierSql('s').($order?" AND o.rowid=$order":'').' ORDER BY o.rowid DESC LIMIT 500';
        $items=$this->rows($sql);
        foreach($items as &$item)$item['currency']=$this->currency($item['currency']);
        return $items;
    }
    public function validate(CustomerAccountPolicy $policy,int $customer,array $payload,array $line,int $order): void
    {
        if(!$order)return;
        if(!$policy->supplierFundingAllowed()||!$policy->allowed('post'))throw new RuntimeException('Supplier funding access denied.',403);
        if(($payload['direction']??'')!=='spent'||($payload['kind']??'movement')!=='movement'||empty($line['project']))throw new RuntimeException('Only supplier expenses assigned to a project can be linked.',422);
        $items=$this->options($policy,$customer,$order);
        if(count($items)!==1||(int)$items[0]['project']!==(int)$line['project']||$items[0]['currency']!==$this->currency($payload['currency']))throw new RuntimeException('Supplier order must match this customer, project and original currency.',422);
    }
    public function bind(int $allocation,int $order): void
    {
        if(!$order)return;
        // Native element_element identifiers are signed INT; reject overflow, never truncate.
        if($allocation<=0||$allocation>2147483647||$order<=0||$order>2147483647)throw new RuntimeException('Supplier payment relation ID out of range.');
        if(!$this->db->query('INSERT INTO '.MAIN_DB_PREFIX."element_element(fk_source,sourcetype,fk_target,targettype,relationtype) VALUES ($allocation,'cpo_account_allocation',$order,'order_supplier','cpo_supplier_payment')"))throw new RuntimeException('Supplier payment link could not be saved.');
    }
    public function position(array $order,CustomerAccountPolicy $policy): array
    {
        $p=MAIN_DB_PREFIX;$id=(int)$order['rowid'];$customer=(int)$order['customer_id'];$project=(int)$order['fk_projet'];
        $relation=self::relation('l');$allRelations=self::relation('all_l');
        $rows=$this->rows("SELECT DISTINCT a.rowid AS allocation_id,a.fk_project,a.fk_task,a.original_minor,e.rowid AS entry_id,e.fk_soc,e.payload,
        (SELECT COUNT(*) FROM {$p}element_element all_l WHERE all_l.fk_source=a.rowid AND $allRelations) AS link_count,
        (SELECT SUM(full_a.original_minor) FROM {$p}cpo_account_allocation full_a WHERE full_a.entity=e.entity AND full_a.fk_entry=e.rowid AND full_a.batch=e.allocation_version) AS original_total
        FROM {$p}element_element l JOIN {$p}cpo_account_allocation a ON a.rowid=l.fk_source AND a.entity={$this->entity}
        JOIN {$p}cpo_account_entry e ON e.entity=a.entity AND e.rowid=a.fk_entry AND e.allocation_version=a.batch
        WHERE $relation AND l.fk_target=$id AND e.status='posted' AND e.reversal_of IS NULL
        AND NOT EXISTS (SELECT 1 FROM {$p}cpo_account_entry r WHERE r.entity=e.entity AND r.fk_soc=e.fk_soc AND r.reversal_of=e.rowid AND r.status='posted')
        ORDER BY e.rowid,a.rowid");
        $paid='0';$payments=[];$review=false;
        foreach($rows as $row){
            $payload=json_decode($row['payload'],true,512,JSON_THROW_ON_ERROR);
            try{$sourceAmount=CustomerAccountAmount::minor($payload['amount']??'');}
            catch(InvalidArgumentException $error){$review=true;continue;}
            if(bccomp((string)$row['original_total'],$sourceAmount,0)!==0){$review=true;continue;}
            if((int)$row['fk_soc']!==$customer||(int)$row['fk_project']!==$project||(int)$row['link_count']!==1
              ||($payload['direction']??'')!=='spent'||($payload['kind']??'movement')!=='movement'
              ||empty($payload['currency'])||$this->currency($payload['currency'])!==$this->currency($order['currency'])
              ||!preg_match('/^[1-9][0-9]*$/D',(string)$row['original_minor'])){
                $review=true;continue;
            }
            $policy->scope($customer,$project,(int)$row['fk_task'],true);
            $amount=(string)$row['original_minor'];
            $paid=bcadd($paid,$amount,0);
            $payments[]=['entry_id'=>(int)$row['entry_id'],'allocation_id'=>(int)$row['allocation_id'],'amount'=>$amount,'date'=>$payload['date']??''];
        }
        return compact('paid','payments','review');
    }
    public static function combine(?string $ordered,string $nativePaid,bool $nativeReview,array $board,bool $committed): array
    {
        $mixed=bccomp($nativePaid,'0',0)>0 && bccomp($board['paid'],'0',0)>0;
        $review=$nativeReview||$board['review']||$mixed;
        // Two independent representations may be the same money. Never sum them.
        $paid=($nativeReview||$mixed||bccomp($nativePaid,'0',0)>0)?$nativePaid:$board['paid'];
        $remaining=$committed&&!$review&&$ordered!==null?bcsub($ordered,$paid,0):null;
        return compact('paid','remaining','review','mixed');
    }
}
