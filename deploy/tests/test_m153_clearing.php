<?php
/** SQLite fixture. Exercise the same statement used on the staff and customer routes. */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/fixtures/m144_portal.php';
require_once dirname(__DIR__,2).'/custom/chinaplanetcustomercenter/lib/customer_home.lib.php';
$db->pdo->exec(<<<'SQL'
INSERT INTO test_facture VALUES(25,1,9,1,'TEST-25','','2026-01-01','2026-01-03',0,'USD',1000,1000,0,0);
INSERT INTO test_bank_account VALUES (1,1,'CUST-CLEAR'),(2,1,'NORMAL');
INSERT INTO test_bank VALUES (8,1),(9,2);
INSERT INTO test_paiement VALUES(5,1,1,'2026-01-01','SET','',8),(6,1,1,'2026-01-02','IN','',9);
INSERT INTO test_paiement_facture VALUES(5,25,'USD',0,40),(6,25,'USD',0,100);
INSERT INTO test_cpcc_financial_entry(rowid,entity,fk_soc,status,customer_visible,entry_date,entry_type,direction,description,amount,currency_code,reference,bank_label,fk_project)
VALUES(8,1,9,1,1,'2026-01-01','customer_receipt','C','Prior receipt',60,'USD','','',0);
INSERT INTO test_societe_remise_except VALUES (8,1,9,'2026-01-01',NULL,NULL,NULL,20,0,'USD');
SQL);
function verifyClearing($ok) { if (!$ok) throw new RuntimeException('Clearing reconciliation failed'); }
$summary=cpcc_financial_summary($db,9,'USD')['USD'];
verifyClearing($summary['received']==160 && $summary['available']==20 && $summary['unpaid_invoices']==860 && $summary['required_funding']==840);
$binary=cpcc_financial_statement($db,9,'USD');
verifyClearing(!in_array('N',array_column($binary,'direction'),true));
$withMemo=cpcc_financial_statement($db,9,'USD',0,'',true);
verifyClearing(count($withMemo)===count($binary)+1 && count(array_filter($withMemo,static fn($r)=>$r['type']==='native_settlement'))===1);
foreach ([0,1] as $enabled) {
    $conf->global->CPCC_BOARD_CASH_CUSTOMER_ENABLED=$enabled;
    $result=cpcc_customer_home_finance($db,$conf,9);
    $view=$result[$enabled?'net_summary':'invoice_summary']['USD'];
    verifyClearing($view['net']==='840.00' && $view['received']==='160.00' && $result['currencies']['USD']['balance']==='20.00');
}
echo "M153 clearing and publication states passed\n";
