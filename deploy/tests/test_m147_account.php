<?php
// Exercise the same Operations, invoice and payment projections on isolated SQLite data.
if (PHP_SAPI !== 'cli') exit;
function dol_syslog(...$args) {}
require __DIR__.'/fixtures/m146_account.php';
require_once __DIR__.'/../../custom/chinaplanetcustomercenter/lib/financial.lib.php';
require_once __DIR__.'/../../custom/chinaplanetcustomercenter/lib/finance_center.lib.php';
function checkAccount($ok, $label) {
    if (!$ok) throw new RuntimeException('M147 statement: '.$label);
}
$db = new M146Db();
$actor = new M146Actor();
$db->pdo->exec(<<<'SQL'
ALTER TABLE demo_societe ADD COLUMN client INTEGER DEFAULT 1;
ALTER TABLE demo_societe ADD COLUMN status INTEGER DEFAULT 1;
ALTER TABLE demo_facture ADD COLUMN ref_client TEXT;
ALTER TABLE demo_facture ADD COLUMN datef TEXT DEFAULT '2026-12-01';
ALTER TABLE demo_facture ADD COLUMN date_lim_reglement TEXT DEFAULT '2026-12-11';
ALTER TABLE demo_facture ADD COLUMN total_ttc NUMERIC DEFAULT 50000;
ALTER TABLE demo_facture ADD COLUMN multicurrency_total_ttc NUMERIC DEFAULT 10000.50;
ALTER TABLE demo_societe_remise_except ADD COLUMN amount_ttc NUMERIC;
ALTER TABLE demo_societe_remise_except ADD COLUMN multicurrency_amount_ttc NUMERIC;
UPDATE demo_projet SET title='PRIVATE';
INSERT INTO demo_facture(rowid,entity,fk_soc,ref,fk_statut,type,total_ttc) VALUES
 (102,1,7,'DIRECT',1,0,1200),(103,1,7,'DRAFT',0,0,99),(104,1,8,'OTHER',1,0,99),
 (105,2,7,'ENTITY',1,0,99),(106,1,7,'VOID',3,0,99),(107,1,7,'DEPOSIT',2,3,50);
INSERT INTO demo_paiement VALUES (73,1,'PAY-DIRECT','2026-12-12',1,93),(74,1,'PENDING','2026-12-12',0,94);
INSERT INTO demo_paiement_facture VALUES (22,73,102,200,NULL,0),(23,74,102,150,NULL,0),(24,73,107,50,NULL,0);
INSERT INTO demo_societe_remise_except VALUES (1,102,NULL,100,0);
SQL);
$read = function($id=7) use ($actor,$db,$conf) {
    $ws=new InternalTaskWorkspaceService($db,$actor,1);
    return cpfc_account($db,$actor,$conf,$ws->customerSql('s'),$id,'2026-12-14');
};
$a=$read();
checkAccount(count($a['invoices'])===3 && count($a['orders'])===2,'document scope');
$docs=array_column($a['invoices'],null,'ref');
// Header credit of 100 and direct payment of 200 both settle the original 1200.
checkAccount($docs['DIRECT']['total']==1200 && $docs['DIRECT']['paid']==300, 'credit as payment');
checkAccount($docs['DIRECT']['orders']===[] && $docs['DIRECT']['remaining']==900,'standalone invoice');
checkAccount($docs['INV-100']['orders']===['SO-0010'] && $docs['INV-100']['remaining']==20000,'duplicate order link');
checkAccount($a['totals']['USD']['remaining']==20900 && $a['totals']['USD']['applied_credit']==100,'invoice basis only');
checkAccount($a['totals']['RMB']['remaining']==9000.25,'currency isolation');
checkAccount(count($a['payments'])===4 && count(array_filter($a['payments'],fn($p)=>$p['ref']==='PAY-DIRECT'))===2,'split allocations and validation');
checkAccount(count($a['cash'])===2 && !str_contains(json_encode($a),'PRIVATE'),'posted only and field allowlist');
checkAccount(array_column($a['orders'],null,'ref')['SO-0010']['remaining']==20000,'order service balance');
$db->entry(4,'spent',16000);
checkAccount($read()['totals']===$a['totals'],'supplier payment cannot increase customer debt');
$db->pdo->exec("UPDATE demo_facture SET fk_statut=2,paye=1 WHERE rowid=100");
$closed=$read();
checkAccount($closed['totals']['USD']['remaining']==900 && array_column($closed['invoices'],null,'ref')['INV-100']['review'],'closed short settlement');
$db->pdo->exec("UPDATE demo_facture SET fk_statut=1,paye=0 WHERE rowid=100");
$db->pdo->exec("UPDATE demo_paiement SET entity=2 WHERE rowid=73");
try {$read();throw new LogicException('Cross-entity payment included');} catch (RuntimeException $expected) {}
$db->pdo->exec("UPDATE demo_paiement SET entity=1 WHERE rowid=73");
$actor->denied=['projet.lire','projet.all.lire'];
checkAccount(!str_contains(json_encode($read()),'P31'),'project references restricted');
$actor->denied=['chinaplanetoperations.account_read'];
$b=$read();
checkAccount($b['orders']===null && $b['cash']===null && !str_contains(json_encode($b),'SO-0010'),'order scope');
foreach (['facture.lire','societe.lire','chinaplanetcustomercenter.read','chinaplanetcustomercenter.write'] as $right) {
    $actor->denied=[$right];
    checkAccount($read()===null,'denied '.$right);
}
$actor->denied=[];
$actor->socid=7;
checkAccount($read()===null,'external access');
$actor->socid=0;
checkAccount($read(0)===null && $read(999)===null,'bad customer');
$db->pdo->exec("DELETE FROM demo_facture WHERE rowid IN (100,101); DELETE FROM demo_commande WHERE fk_soc=7");
$c=$read();
checkAccount($c['orders']===[] && $c['totals']['USD']['remaining']==900 && count($c['invoices'])===1,'no orders');
$db->pdo->exec("DROP TABLE demo_commande");
$partial=$read();
checkAccount($partial['orders']===false && $partial['totals']['USD']['remaining']==900,'independent order error');
$db->pdo->exec("DROP TABLE demo_paiement_facture");
try {$read();throw new LogicException('Failure presented as zero');} catch (RuntimeException $expected) {}
echo "M147 unified statement passed\n";
