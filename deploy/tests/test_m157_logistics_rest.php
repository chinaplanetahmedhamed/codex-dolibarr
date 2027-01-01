<?php
// Synthetic, in-memory integration with the real model and audit library. No Dolibarr bootstrap.
use Luracast\Restler\RestException;

if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__, 2);
$tmp = sys_get_temp_dir().'/m157-'.bin2hex(random_bytes(6));
mkdir($tmp.'/api/class', 0700, true);
mkdir($tmp.'/custom/chinaplanetcustomercenter/lib', 0700, true);
$module = '/custom/chinaplanetlogistics/class/';
mkdir($tmp.$module, 0700, true);
symlink($root.$module.'chinaplanetlogistics.class.php', $tmp.$module.'chinaplanetlogistics.class.php');
touch($tmp.$module.'ShipmentStatusEmailService.class.php');
touch($tmp.'/custom/chinaplanetcustomercenter/lib/portal.lib.php');
file_put_contents($tmp.'/api/class/api.class.php', '<?php namespace Luracast\Restler;
class RestException extends \RuntimeException {
    public function __construct($code, $message) { parent::__construct($message, $code); }
}');
register_shutdown_function(function () use ($tmp, $module) {
    unlink($tmp.$module.'chinaplanetlogistics.class.php');
    unlink($tmp.$module.'ShipmentStatusEmailService.class.php');
    rmdir($tmp.$module);
    rmdir($tmp.'/custom/chinaplanetlogistics');
    unlink($tmp.'/api/class/api.class.php');
    unlink($tmp.'/custom/chinaplanetcustomercenter/lib/portal.lib.php');
    foreach (['custom/chinaplanetcustomercenter/lib','custom/chinaplanetcustomercenter','custom','api/class','api',''] as $dir) rmdir($tmp.'/'.$dir);
});
define('DOL_DOCUMENT_ROOT', $tmp);
define('MAIN_DB_PREFIX', 'llx_');
class DolibarrApi { public $db; }
class DolibarrApiAccess { public static $user; }
class CommonObject { public $error; }
function dol_now() { return time(); }
function dol_mktime($h,$i,$s,$m,$d,$y) { return mktime($h,$i,$s,$m,$d,$y); }
function getDolGlobalString($key) { return '1'; }
function dol_syslog($message, $level) {}
class ShipmentStatusEmailService {
    public static $calls = [];
    public function __construct(private $db) {}
    public function send($shipment, $from, $to, $reason, $user) {
        self::$calls[] = [$this->db->depth, $from, $to, $reason, $user->id];
        if ($to === 2) throw new RuntimeException('synthetic mail failure');
        return ['history_recorded'=>true];
    }
}
class M157Writer {
    public $id = 91, $socid = 0, $admin = 0, $write = true, $email = false;
    public function hasRight(...$keys) {
        return ($this->write && $keys === ['chinaplanetlogistics','write'])
            || ($this->email && $keys === ['expedition','shipping_advance','send']);
    }
}
class M157Db {
    public $pdo, $depth = 0, $failAudit = false, $failCommit = false, $queries = [];
    public function __construct($root) {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->exec("CREATE TABLE llx_societe(rowid INTEGER, entity INTEGER, status INTEGER, client INTEGER);
            INSERT INTO llx_societe VALUES (10,1,1,1),(11,2,1,1),(12,1,0,1),(13,1,1,0);
            CREATE TABLE llx_projet(rowid INTEGER, entity INTEGER, fk_soc INTEGER);
            INSERT INTO llx_projet VALUES (5,1,10),(6,2,10),(7,1,11)");
        foreach (['chinaplanetlogistics','cpl_shipment_event'] as $table) {
            $sql = file_get_contents($root.'/custom/chinaplanetlogistics/sql/llx_'.$table.'.sql');
            preg_match('/CREATE TABLE .*?\((.*?)\)\s*ENGINE/is', $sql, $match);
            $columns = preg_replace('/^\s*(KEY |INDEX |UNIQUE |CONSTRAINT ).*$/mi', '', $match[1]);
            $columns = str_replace(['bigint','AUTO_INCREMENT','ON UPDATE CURRENT_TIMESTAMP'], ['integer','',''], $columns);
            $this->pdo->exec('CREATE TABLE llx_'.$table.' ('.rtrim(trim($columns), ',').')');
        }
        $this->pdo->exec('ALTER TABLE llx_chinaplanetlogistics ADD manual_ref TEXT;
            ALTER TABLE llx_chinaplanetlogistics ADD date_atd DATE;
            CREATE UNIQUE INDEX shipment_ref ON llx_chinaplanetlogistics(entity,ref)');
    }
    public function begin() { return $this->depth++ ? true : $this->pdo->beginTransaction(); }
    public function commit() {
        if ($this->depth === 1 && $this->failCommit) return false;
        return --$this->depth ? true : $this->pdo->commit();
    }
    public function rollback() { return --$this->depth ? true : $this->pdo->rollBack(); }
    public function escape($v) { return str_replace("'", "''", $v); }
    public function idate($v) { return date('Y-m-d H:i:s', $v); }
    public function jdate($v) { return $v ? strtotime($v) : null; }
    public function lasterror() { return 'private failure'; }
    public function last_insert_id($table) { return $this->pdo->lastInsertId(); }
    public function query($sql) {
        $this->queries[] = $sql;
        if ($this->failAudit && str_starts_with($sql, 'INSERT INTO llx_cpl_shipment_event')) return false;
        if (str_starts_with($sql, 'SHOW ')) $sql = 'SELECT 1';
        return $this->pdo->query(str_replace(' FOR UPDATE', '', $sql));
    }
    public function fetch_object($result) { return $result->fetchObject(); }
    public function num_rows($result) { return count($result->fetchAll()); }
}
function verify157($ok, $why) { if (!$ok) throw new RuntimeException($why); }
function error157($code, $callback) {
    global $db;
    try { $callback(); } catch (RestException $e) {
        verify157($e->getCode() === $code && !$db->depth && !str_contains($e->getMessage(), 'private failure'), $e->getMessage());
        return;
    }
    throw new RuntimeException('Expected HTTP '.$code);
}
$conf = (object) ['entity'=>1];
$db = new M157Db($root);
require $root.'/custom/chinaplanetlogistics/class/api_chinaplanetlogistics.class.php';
$api = new ChinaplanetlogisticsApi();
$staff = new M157Writer();
$external = clone $staff;
$external->socid = 10;
$external->admin = 1;
$reader = clone $staff;
$reader->write = false;
foreach ([null,$reader,$external] as $actor) {
    DolibarrApiAccess::$user = $actor;
    error157(403, fn() => $api->createShipment(['fk_soc'=>10]));
    error157(403, fn() => $api->updateShipment(1, ['status'=>2]));
}
verify157(!$db->queries, 'access before lookup');
DolibarrApiAccess::$user = $staff;
foreach ([[],['fk_soc'=>0],['fk_soc'=>11],['fk_soc'=>12],['fk_soc'=>13],['fk_soc'=>999],['fk_soc'=>10,'fk_project'=>6],['fk_soc'=>10,'fk_project'=>7]] as $bad) {
    error157(400, fn() => $api->createShipment($bad));
}
$created = $api->createShipment(['fk_soc'=>10,'fk_project'=>5,'manual_ref'=>'first','notes'=>"A's",'origin_port'=>'Ningbo']);
$id = $created['id'];
verify157(str_starts_with($created['ref'],'LOG-') && $created['status']==='0' && $created['container_type']==='40HQ' && $created['nb_containers']==='1', 'defaults');
$conf->entity = 2;
error157(404, fn() => $api->updateShipment($id, ['status'=>3]));
$conf->entity = 1;
error157(404, fn() => $api->updateShipment('absent', ['status'=>3]));
foreach ([[],['fk_soc'=>10],['fk_project'=>5],['status'=>10],['status'=>-1],['status'=>null],['status'=>false],['status'=>'8abc'],['status'=>2.5],['status'=>1,'fk_statut'=>2],['nb_containers'=>0],['nb_containers'=>10000],['date_eta'=>'2027-02-29'],['date_eta'=>'tomorrow'],['freetime_days'=>-1],['customer_visible'=>2],['audit_customer_visible'=>true],['audit_source_type'=>'unknown'],['notes'=>[]],['manual_ref'=>str_repeat('A',101)]] as $bad) {
    error157(400, fn() => $api->updateShipment($id, $bad));
}
$db->queries = [];
$r = $api->updateShipment($created['ref'], ['fk_statut'=>'8','audit_source_type'=>'carrier_update','audit_reason_public'=>'Loaded','audit_customer_visible'=>0,
    'date_ata'=>'2028-02-29','date_atd'=>1800000000,'freetime_days'=>5,'customer_visible'=>0,'destination_port'=>'Alexandria']);
verify157($r['status_changed']===['from'=>0,'to'=>8] && $r['customer_visible']===0 && $r['port_destination']==='Alexandria'
    && $r['port_loading']==='Ningbo' && $r['notes']==="A's" && $r['freetime_days']===5 && date('Y-m-d',$r['freetime_end'])==='2028-03-05', 'partial update and free time');
$queries = implode("\n", $db->queries);
verify157(strpos($queries,'FOR UPDATE') !== false && strpos($queries,'FOR UPDATE') < strpos($queries,'SELECT *'), 'lock before full read');
$event = $db->pdo->query("SELECT * FROM llx_cpl_shipment_event WHERE event_type='status_changed'")->fetchObject();
verify157($event->source_type==='carrier_update' && $event->reason_public==='Loaded' && !$event->customer_visible && $event->milestone_code==='loaded', 'audit metadata');
$row = fn() => $db->pdo->query('SELECT * FROM llx_chinaplanetlogistics WHERE rowid=1')->fetchObject();
verify157($row()->manual_ref==='first' && $row()->fk_project===5 && $row()->fk_soc===10, 'immutable links and omitted ref');
$r = $api->updateShipment($id, ['date_ata'=>'','manual_ref'=>'changed','status'=>8,'send_status_email'=>1]);
verify157(!$r['status_changed'] && !$r['date_ata'] && !$r['freetime_end'] && $row()->manual_ref==='changed', 'clear date');
foreach (['failAudit','failCommit'] as $failure) {
    $db->$failure = true;
    error157(500, fn() => $api->updateShipment($id, ['status'=>9]));
    error157(500, fn() => $api->createShipment(['fk_soc'=>10,'ref'=>'rollback']));
    $db->$failure = false;
    verify157($row()->fk_statut===8 && $db->pdo->query('SELECT COUNT(*) FROM llx_chinaplanetlogistics')->fetchColumn()===1, 'rollback');
}
verify157($r['status_email'] === 'permission_denied' && !ShipmentStatusEmailService::$calls, 'advanced mail rights');
$staff->email = true;
$r = $api->patchShipment($id, ['status'=>8,'send_status_email'=>1]);
verify157($r['status_email']==='unchanged', 'idempotent status');
$r = $api->updateShipment($id, ['status'=>1,'audit_customer_visible'=>0,'send_status_email'=>1]);
verify157($r['status_email']==='not_public' && !ShipmentStatusEmailService::$calls, 'private event');
$r = $api->updateShipment($id, ['status'=>9,'audit_reason_public'=>'Ready','send_status_email'=>1]);
verify157($r['status_email']==='sent' && ShipmentStatusEmailService::$calls===[[0,1,9,'Ready',91]], 'post-commit email only');
$r = $api->updateShipment($id, ['status'=>2,'send_status_email'=>1]);
verify157($r['status_email']==='failed' && $row()->fk_statut===2, 'mail failure preserves commit');
$reader->admin = 1;
DolibarrApiAccess::$user = $reader;
foreach ([1,8,9,2,3,4,5,6,7,0] as $status) {
    $r = $api->updateShipment($id, ['status'=>$status]);
    verify157($r['status']===(string)$status, 'admin updates');
}
verify157($api->getShipment($id)['notes']==="A's" && $db->depth===0, 'read back');
echo "M157_LOGISTICS_REST=PASS\n";
