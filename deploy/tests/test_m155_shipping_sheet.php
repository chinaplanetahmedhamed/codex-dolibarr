<?php
// CLI, isolated fixtures. No database, session or HTTP calls.
if (PHP_SAPI !== 'cli') exit(1);
$root = getenv('DOL_DOCUMENT_ROOT') ?: dirname(__DIR__, 2).'/htdocs';
require_once $root.'/includes/phpoffice/phpspreadsheet/src/autoloader.php';
require_once $root.'/includes/Psr/autoloader.php';
require_once dirname(__DIR__, 2).'/custom/chinaplanetshippingprices/class/ShippingPriceImporter.class.php';

function checkRateSheet($ok, $message) {
    if (!$ok) throw new LogicException($message);
}
$conf = (object) array('global'=>(object) array('CHINAPLANETSP_MARGIN_20GP'=>300, 'CHINAPLANETSP_MARGIN_40GP'=>400, 'CHINAPLANETSP_MARGIN_40HQ'=>400));
$import = new ShippingPriceImporter(null, null, 1);
$inspect = new ReflectionMethod($import, 'inspectSheet');
$parse = new ReflectionMethod($import, 'parseSheet');
$inspect->setAccessible(true);
$parse->setAccessible(true);
$testSheet = function ($rows, $currency='USD') use ($import, $inspect, $parse) {
    $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $sheet = $book->getActiveSheet();
    $sheet->fromArray($rows, null, 'A1', true);
    $meta = $inspect->invoke($import, $sheet);
    checkRateSheet($meta !== null, 'Sheet not recognized');
    return $parse->invoke($import, $sheet, $meta, 1000, $currency);
};
$header = array('POL','Shipping Line','POD','Route','20GP USD','40GP USD','40HQ USD','Cut-off','ETD','Vessel / Voyage','Region','Source row','Internal notes','Effective date');
$ports = array('Shanghai','Ningbo','Tianjin','Qingdao','Lianyungang','Guangzhou','Shenzhen');
$rows = array($header);
foreach ($ports as $pol) {
    $rows[] = array($pol,'GGL','SOKHNA','Direct',999,1000,1500,'TBC','03 Jan','Vessel','Red Sea','r1','internal','2026-12-21');
}
$parsed = $testSheet($rows);
checkRateSheet(count($parsed['rows'])===14 && count($parsed['ignored'])===7, 'Threshold or missing price');
foreach ($parsed['rows'] as $row) {
    checkRateSheet($row['pol']===$ports[$row['source_row']-2] && $row['line']==='GGL', 'Wrong port or line');
    checkRateSheet($row['sale']==$row['cost']+400 && $row['public_notes']==='', 'Margin or private data');
    checkRateSheet($parsed['schedule'][$row['source_row']]['cutoff']==='TBC' && $parsed['schedule'][$row['source_row']]['etd']==='03 Jan', 'ETD used as cut-off');
}
foreach (array(array(0,''),array(0,'Atlantis'),array(1,''),array(1,'<script>'),array(1,'UNKNOWN'),array(13,'2026-12-22')) as $invalid) {
    $copy = $rows;
    $copy[2][$invalid[0]] = $invalid[1];
    try { $testSheet($copy); } catch (RuntimeException $e) { continue; }
    throw new LogicException('Invalid row was accepted');
}
try { $testSheet($rows,'CNY'); throw new LogicException('USD accepted as CNY'); } catch (RuntimeException $e) {}
$legacy = $testSheet(array(array('2026-12-21'),array('Origin','POD','Route','TARIFF','','','Notes'),array('','','','20GP','40GP','40HQ'),array('南沙 PIL','ADEN','Direct',1200,null,null,'internal')));
checkRateSheet(count($legacy['rows'])===1 && $legacy['rows'][0]['pol']==='Guangzhou' && $legacy['rows'][0]['sale']==1500, 'Legacy regression');
echo "PASS multi-port and legacy fixtures\n";
