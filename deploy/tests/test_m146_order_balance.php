<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/fixtures/m146_account.php';
$count=0;
function check146($ok,$name){
    global $count;
    if (!$ok) throw new RuntimeException("Failed: ".$name);
    ++$count;
}
function first146($db){
    return m146_statement($db,new M146Actor())['order_balances']['orders'][0];
}
$db=new M146Db();
$user=new M146Actor();
$s=m146_statement($db,$user);
$o=$s['order_balances']['orders'][0];
check146(count($s['order_balances']['orders'])===1 && $o['ref']==='SO-0010','entity/customer/project/status filters');
check146($o['total_minor']==='5000000' && $o['paid_minor']==='3000000' && $o['remaining_minor']==='2000000','50k less 30k');
check146($s['cash_summary']['due_minor']==='400000' && count($o['payments'])===1,'separate 4k gap and no duplicate receipt/link');
check146(count($s['drafts'])===1,'draft ignored');
$db->entry(4,'spent',16000);
check146(first146($db)['remaining_minor']==='2000000','company funding cannot change order balance');
$all=m146_statement($db,$user,0)['order_balances']['orders'];
$orders=array_column($all,null,'ref');
check146(count($orders)===2 && $orders['SO-0011']['currency']==='CNY' && $orders['SO-0011']['remaining_minor']==='900025','separate currencies, exact cents, other scopes excluded');
check146((new CustomerOrderBalance($db,$user,$GLOBALS['conf']))->forStatement(array_replace($s,['task'=>8]),'2026-12-14')===null,'card cannot inherit whole project');
foreach (['commande.lire','facture.lire','banque.lire','chinaplanetoperations.account_read','societe.lire'] as $deny) {
    $a=new M146Actor();$a->denied=[$deny];
    try {$r=(new CustomerOrderBalance($db,$a,$GLOBALS['conf']))->forStatement($s,'2026-12-14');}
    catch (RuntimeException $e) {$r=$e->getCode()===403?null:false;}
    check146($r===null,'denied '.$deny);
}
$a=new M146Actor();$a->socid=7;
check146((new CustomerOrderBalance($db,$a,$GLOBALS['conf']))->forStatement($s,'2026-12-14')===null,'external actor');
foreach ([
  'shared invoice'=>"INSERT INTO demo_element_element(fk_source,sourcetype,fk_target,targettype) VALUES(11,'commande',100,'facture')",
  'wrong entity'=>"UPDATE demo_paiement SET entity=2 WHERE rowid=71",
  'wrong customer'=>"UPDATE demo_facture SET fk_soc=8 WHERE rowid=100",
  'wrong project'=>"UPDATE demo_facture SET fk_projet=32 WHERE rowid=100",
  'bank link missing'=>"DELETE FROM demo_bank WHERE rowid=91",
  'bank entity'=>"UPDATE demo_bank_account SET entity=2",
  'invalid date'=>"UPDATE demo_paiement SET datep='2026-02-30' WHERE rowid=71",
  'future receipt'=>"UPDATE demo_paiement SET datep='2028-12-10' WHERE rowid=71",
  'pending receipt'=>"UPDATE demo_paiement SET statut=0 WHERE rowid=71",
  'mixed currency'=>"UPDATE demo_paiement_facture SET multicurrency_code='CNY' WHERE rowid=20",
  'order value unknown'=>"UPDATE demo_commande SET total_ttc=NULL WHERE rowid=10",
  'credit in use'=>"INSERT INTO demo_societe_remise_except VALUES(1,100,NULL)",
  'credit note'=>"INSERT INTO demo_facture VALUES(201,1,7,31,'CN-1',1,2,'',100,0)",
  'receipt link withdrawn'=>"DELETE FROM demo_cpo_account_finance_link",
  'repeated allocation'=>"INSERT INTO demo_paiement_facture VALUES(36,71,100,'30000',NULL,'0')"
] as $name=>$sql){
    $db->pdo->beginTransaction();$db->pdo->exec($sql);$problem=first146($db);$db->pdo->rollBack();
    check146(!empty($problem['review']) && $problem['remaining_minor']===null && !$problem['payments'],$name);
}
$db->pdo->beginTransaction();
$db->pdo->exec("INSERT INTO demo_commande VALUES (16,1,7,31,'SO-0016',1,'12000','',0);
    INSERT INTO demo_element_element(fk_source,sourcetype,fk_target,targettype) VALUES (16,'commande',102,'facture');
    INSERT INTO demo_facture VALUES (102,1,7,31,'INV-102',1,0,'',NULL,0);
    UPDATE demo_paiement_facture SET amount='25000' WHERE rowid=20;
    INSERT INTO demo_paiement_facture VALUES (27,71,102,'5000',NULL,'0')");
$split=array_column(m146_statement($db,$user)['order_balances']['orders'],null,'ref');
check146($split['SO-0010']['remaining_minor']==='2500000' && $split['SO-0016']['remaining_minor']==='700000','payment divided between orders by invoice');
$db->pdo->rollBack();
$db->pdo->beginTransaction();
$db->pdo->exec("DELETE FROM demo_cpo_account_entry;
    DELETE FROM demo_paiement_facture WHERE fk_facture=100");
check146(first146($db)['remaining_minor']==='5000000','open linked invoice, no payment');
$db->pdo->exec("DELETE FROM demo_element_element WHERE fk_source=10");
check146(first146($db)['review']==='invoice','order without verified invoice link');
$db->pdo->rollBack();
$locked=m146_statement($db,$user);
$db->pdo->exec('PRAGMA query_only=ON');
check146($locked===m146_statement($db,$user),'repeat reads are stable on read-only database');
$db->pdo->exec('PRAGMA query_only=OFF');
$db->pdo->exec("INSERT INTO demo_bank VALUES(93,51,10000);
    INSERT INTO demo_paiement VALUES(73,1,'PAY-73','2026-12-14 17:00:00',1,93);
    INSERT INTO demo_paiement_facture VALUES (22,73,100,'10000','','0')");
check146(first146($db)['remaining_minor']==='1000000','next installment');
$db->pdo->exec("UPDATE demo_paiement_facture SET amount='20000' WHERE rowid=22; UPDATE demo_bank SET amount=20000 WHERE rowid=93");
check146(first146($db)['remaining_minor']==='0','paid');
$db->pdo->exec("UPDATE demo_paiement_facture SET amount='20000.01' WHERE rowid=22; UPDATE demo_bank SET amount=20000.01 WHERE rowid=93");
check146(first146($db)['remaining_minor']==='0' && first146($db)['credit_minor']==='1','overpayment');
$db->pdo->exec('DROP TABLE demo_paiement_facture');
check146(m146_statement($db,$user)['order_balances']['state']==='unavailable','source failure is not zero');
check146(strpos(json_encode(CustomerAccountExport::matrix($s)),'20000.00')!==false,'export order amount');
$file=tempnam(sys_get_temp_dir(),'m146-');
try {
    file_put_contents($file, CustomerAccountExport::xlsx($s));
    $zip = new ZipArchive();
    check146($zip->open($file)===true,'valid export archive');
    $xml=simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
    $zip->close();
    $table=[];
    foreach ($xml->sheetData->row as $row) {
        $cells=[];
        foreach ($row->c as $cell) $cells[]=(string)$cell->is->t;
        if (isset($cells[0]) && $cells[0]==='SO-0010') $table[]=$cells;
    }
    check146(array_slice($table[0],0,5)===['SO-0010','USD','50000.00','30000.00','20000.00'],'xlsx exact order amounts');
    check146($table[1][1]==='INV-100' && $table[1][2]==='PAY-71','xlsx payment trace');
} finally {unlink($file);}
echo "M146: $count checks passed\n";
