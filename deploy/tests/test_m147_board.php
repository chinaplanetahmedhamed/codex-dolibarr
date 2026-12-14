<?php
// Synthetic SQLite only. Invoke the existing Boards service for mutation, never the hosted ERP.
if (PHP_SAPI!=='cli') exit;
require __DIR__.'/fixtures/m146_account.php';
function verifyBoard($ok,$why){if(!$ok) throw new RuntimeException($why);}
function rejectBoard($fn){
    try{$fn();}catch(InvalidArgumentException|RuntimeException $e){
        if($e instanceof PDOException)throw $e;
        return;
    }
    throw new RuntimeException('Unexpected success');
}
$db=new class {
    public $pdo;
    public function __construct(){
        $this->pdo=(new M146Db())->pdo;
        $this->pdo->exec(<<<'SQL'
ALTER TABLE demo_cpo_account_entry RENAME TO seed;
CREATE TABLE demo_cpo_account_entry(rowid INTEGER PRIMARY KEY,entity,fk_soc,version,status,payload,allocation_version,reversal_of,fk_user_creat,date_creation);
INSERT INTO demo_cpo_account_entry SELECT *,47,'2026-12-10' FROM seed;
CREATE TABLE demo_cpo_account_command(entity,fk_user,request_key,request_hash,result_json,UNIQUE(entity,fk_user,request_key));
CREATE TABLE demo_cpo_account_audit(entity,fk_soc,fk_entry,fk_user,action,reason,detail_json,date_creation);
SQL);
    }
    function begin(){return $this->pdo->beginTransaction();}
    function commit(){return $this->pdo->commit();}
    function rollback(){return $this->pdo->rollBack();}
    function query($sql){return $this->pdo->query(str_replace(' FOR UPDATE','',$sql));}
    function fetch_object($r){return $r->fetchObject();}
    function last_insert_id($table){return $this->pdo->lastInsertId();}
    function escape($s){return str_replace("'", "''",$s);}
};
$user=new M146Actor();
$user->denied=['chinaplanetoperations.account_post'];
$svc=new CustomerAccountService($db,new CustomerAccountPolicy($db,$user,1),1);
$before=$svc->statement(7,31);
$data=['id'=>0,'version'=>0,'direction'=>'spent','date'=>'2026-12-14','description'=>'Local freight','amount'=>'45.50',
    'currency'=>'USD','rate'=>'1','rate_date'=>'2026-12-14','rate_source'=>'USD','reference'=>'QA','custom'=>[],
    'allocations'=>[['project'=>31,'task'=>0,'amount'=>'45.50']]];
$key='m147-unique-draft-request';
$id=$svc->mutate('save',7,$data,$key);
verifyBoard($svc->mutate('save',7,$data,$key)===$id,'Retry changed result');
$after=$svc->statement(7,31);
verifyBoard(count($after['drafts'])===count($before['drafts'])+1 && $after['balance_minor']===$before['balance_minor'],'Draft or balance mismatch');
verifyBoard(count($svc->statement(7,32)['drafts'])===0,'Unrelated project');
rejectBoard(fn()=>$svc->mutate('post',7,$id,'m147-deny-post-request'));
$bad=$data;$bad['allocations'][0]['project']=33;
rejectBoard(fn()=>$svc->mutate('save',7,$bad,'m147-cross-project-request'));
$user->denied=['chinaplanetoperations.account_edit'];
rejectBoard(fn()=>$svc->mutate('save',7,$data,'m147-deny-edit-request'));
$svc->mutate('post',7,$id,'m147-post-request');
$posted=$svc->statement(7,31);
verifyBoard((int)$posted['spent_minor']===(int)$before['spent_minor']+4550 && count($posted['drafts'])===count($before['drafts']),'Scoped posting mismatch');
verifyBoard($db->pdo->query('SELECT COUNT(*) FROM demo_cpo_account_audit')->fetchColumn()==2,'Expected one draft and one post only');
echo "M147 Board persistence passed\n";
