<?php
define('MAIN_DB_PREFIX', 'llx_');
require_once __DIR__.'/../../custom/chinaplanetcustomercenter/lib/financial.lib.php';
$GLOBALS['conf'] = (object) ['entity'=>1];

class M152Fixture extends PDO {
    public function fetch_object($result) { return $result->fetchObject(); }
}
$db = new M152Fixture('sqlite::memory:');
$db->exec("CREATE TABLE llx_facture(rowid,ref,ref_client,datef,date_lim_reglement,fk_projet,fk_statut,paye,multicurrency_code,total_ttc,multicurrency_total_ttc,entity,fk_soc,type);
CREATE TABLE llx_paiement(rowid,statut);
CREATE TABLE llx_paiement_facture(fk_paiement,fk_facture,amount,multicurrency_amount);
CREATE TABLE llx_projet(rowid,ref,title,entity,fk_soc);
CREATE TABLE llx_facturedet(rowid,fk_facture);
CREATE TABLE llx_societe_remise_except(fk_facture,fk_facture_line,amount_ttc,multicurrency_amount_ttc);
INSERT INTO llx_facture VALUES (17,'TEST','','2026-12-23','2026-12-24',NULL,1,0,'USD',50000,50000,1,45,0);
INSERT INTO llx_societe_remise_except VALUES (17,NULL,5000,0),(17,NULL,10000,0),(17,NULL,13675,0);");
function checkInvoice($db, $total, $paid, $due) {
    foreach (['cpcc_financial_customer_invoices','cpcc_financial_unpaid_invoices'] as $fn) {
        $rows = $fn($db,45,'USD');
        if (!$due && $fn === 'cpcc_financial_unpaid_invoices' && !$rows) continue;
        $r = $rows[0] ?? [];
        if (count($rows)!==1 || [$r['total'],$r['paid'],$r['remaining']] != [$total,$paid,$due]) {
            throw new Exception($fn.json_encode($rows));
        }
    }
}
checkInvoice($db,50000,28675,21325);
$db->exec("INSERT INTO llx_facturedet VALUES (9,17);
INSERT INTO llx_societe_remise_except VALUES (NULL,9,1000,1000);
UPDATE llx_facture SET total_ttc=49000,multicurrency_total_ttc=49000;
INSERT INTO llx_paiement VALUES(7,0);
INSERT INTO llx_paiement_facture VALUES(7,17,2000,2000);");
checkInvoice($db,50000,31675,18325);
$db->exec("INSERT INTO llx_societe_remise_except VALUES(17,NULL,18325,0)");
checkInvoice($db,50000,50000,0);
$db->exec("DELETE FROM llx_paiement_facture; DELETE FROM llx_societe_remise_except WHERE fk_facture=17;
UPDATE llx_facture SET total_ttc=0,multicurrency_total_ttc=0,multicurrency_code=''");
checkInvoice($db,1000,1000,0);
$db->exec("UPDATE llx_facture SET total_ttc=4000,multicurrency_total_ttc=28000,multicurrency_code='CNY';
UPDATE llx_societe_remise_except SET multicurrency_amount_ttc=7000;
INSERT INTO llx_societe_remise_except VALUES (17,NULL,500,3500)");
checkInvoice($db,35000,10500,24500);
echo "M152 invoice credit tests passed\n";
