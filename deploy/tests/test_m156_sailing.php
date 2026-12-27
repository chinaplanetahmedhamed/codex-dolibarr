<?php
if (PHP_SAPI !== 'cli') exit(1);
define('MAIN_DB_PREFIX', 'test_');
require_once dirname(__DIR__, 2).'/custom/chinaplanetshippingprices/class/PublicShippingRateService.class.php';
function verify156($ok) { if (!$ok) throw new RuntimeException('Sailing check failed'); }
class M156Prices {
    function search($filters, $internal, $limit) {
        $rows = [];
        foreach ([21,22,23] as $i) $rows[] = [
            'rate_id'=>$i, 'fingerprint'=>hash('sha256',(string)$i), 'pol'=>'Ningbo', 'pod'=>'SOKHNA',
            'country_code'=>'EG', 'shipping_line'=>'EXAMPLE', 'container_type'=>'40HQ', 'service_type'=>'direct',
            'currency'=>'USD', 'final_price'=>2000+($i===21?500:0), 'valid_from'=>'2026-12-27', 'valid_to'=>'2027-01-07',
            'notes'=>'', 'warnings'=>[], 'included'=>[], 'excluded'=>[], 'source_notes'=>'PRIVATE'
        ];
        return ['results'=>$rows];
    }
}
class M156DB {
    private $rows = [];
    function query($sql) {
        foreach (['r.entity=1','b.entity=r.entity','b.status=2','r.public_visible=1','r.is_current=1','r.source_row','r.rowid IN ('] as $s) verify156(strpos($sql,$s)!==false);
        foreach ([21=>['NOVA 201W','09 Jan (verify year)','TBC'],22=>['ORION 101W','08 Jan (verify year)','Shekou / 2026-12-30 | Nansha 2026-12-31 (extended)']] as $i=>[$v,$e,$c]) {
            $this->rows[]=(object)['rowid'=>$i,'sailing'=>json_encode(['vessel'=>$v,'etd'=>$e,'cutoff'=>$c,'source'=>'PRIVATE'])];
        }
        return true;
    }
    function fetch_object($res) { return array_shift($this->rows); }
}
$s = new PublicShippingRateService(new M156DB,1,str_repeat('x',32),null,new M156Prices);
$out = $s->search(['pol'=>'Ningbo','pod'=>'SOKHNA','country_code'=>'EG','container_type'=>'40HQ']);
verify156(strpos(json_encode($out),'PRIVATE')===false);
$rows = $out['results'];
verify156(count($rows)===3 && $rows[0]['sailing']['vessel_voyage']==='ORION 101W');
verify156(count($rows[0]['sailing']['cutoffs'])===2 && $rows[0]['sailing']['cutoffs'][1]['terminal']==='Nansha');
verify156(!isset($rows[1]['sailing']));
verify156($rows[2]['sailing']['etd']==='01-09' && $rows[2]['sailing']['cutoffs']===[]);
$m = new ReflectionMethod(PublicShippingRateService::class,'publicSailing');
$m->setAccessible(true);
$r = $m->invoke(null,['vessel'=>'PRIVATE COST 4000','etd'=>'2027-02-29','cutoff'=>'TBC | PRIVATE','source'=>'PRIVATE']);
verify156($r===['vessel_voyage'=>'','etd'=>'','cutoffs'=>[],'cutoff_status'=>'pending']);
echo "M156 SAILING PASS\n";
