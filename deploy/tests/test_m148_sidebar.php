<?php
if (PHP_SAPI !== 'cli') exit(1);
$root=dirname(__DIR__,2).'/custom';
function verifyNav($ok,$label){if(!$ok) throw new RuntimeException($label);}
$invoice=file_get_contents($root.'/chinaplanetcustomercenter/invoice.php');
verifyNav(!str_contains($invoice,'cpcc_financial_payment_public_note_sql('),'Missing payment note helper causes invoice 500');
foreach (['cpcc_public_note','AS public_note','p.entity=','cpcc_financial_payment_status_sql','pf.fk_facture='] as $part) verifyNav(str_contains($invoice,$part),'Invoice guard '.$part);
verifyNav(!preg_match('/p\.(?:note|note_private|note_public)\b/',$invoice),'Unexpected native payment note');
$shipping=file_get_contents($root.'/chinaplanetoperations/operations/shipping_orders.php');
verifyNav(preg_match('/cpcc_admin_shell_open\(.*socid.*\$socid/',$shipping),'Shipping return loses customer');
require_once $root.'/chinaplanetoperations/lib/workspace_navigation.lib.php';
function isModEnabled($name){return $name!==($GLOBALS['disabled']??'');}
function dol_buildpath($route,$type){return '/custom'.$route;}
function getDolGlobalString($flag){return !empty($GLOBALS['configured']) ? str_repeat('x',32) : '';}
function getDolGlobalInt($flag){return 1;}
$user=new class {
    public $id=5,$entity=1,$admin=0,$socid=0,$fk_soc=0,$statut=1,$allowed=['chinaplanetoperations.task_read_own'];
    public function hasRight(...$names){return in_array(implode('.',$names),$this->allowed,true);}
};
$conf=(object)['entity'=>1,'global'=>(object)['CPO_CUSTOMER_WORKSPACES_ENABLED'=>1,'CPO_SUPPLIER_WORKSPACES_ENABLED'=>1]];
define('MAIN_DB_PREFIX','llx_');
$db=new class {
    public function query($sql){return true;}
    public function fetch_object($res){return (object)['rowid'=>5,'entity'=>1,'admin'=>$GLOBALS['user']->admin];}
};
$nav=function()use($db,$user,$conf){return cpo_workspace_navigation($db,$user,$conf,false);};
$keys=function()use($nav){return array_column($nav()['links']??[],'key');};
verifyNav(in_array('my',$keys())&&!array_intersect($keys(),['shipments','shipping','shippingorders','shippingprices','sop','website_requests','suppliers','documents']),'Task-only navigation');
foreach(['socid'=>12,'fk_soc'=>12,'statut'=>0,'entity'=>2,'id'=>0] as $prop=>$value){
    $before=$user->$prop;$user->$prop=$value;
    verifyNav(!$nav(),'Ineligible actor '.$prop);
    $user->$prop=$before;
}
$user->allowed[]='chinaplanetlogistics.read';
verifyNav(in_array('shipments',$keys())&&!array_intersect(['newshipment','shippingprices','shippingorders'],$keys()),'Read-only logistics');
$user->allowed=['chinaplanetoperations.task_read_own','chinaplanetlogistics.write'];
verifyNav(!in_array('newshipment',$keys()),'Shipment form also requires read permission');
$user->admin=1;
$configured=false;
verifyNav(!in_array('website_requests',$keys()),'Unconfigured website intake must not be linked');
$configured=true;
verifyNav(!array_diff(['shipping','shippingprices','shippingorders','shipments','newshipment','sop','suppliers','website_requests','documents'],$keys()),'Admin destinations');
verifyNav(count(array_unique($keys()))===count($keys()),'Duplicate items');
$disabled='chinaplanetlogistics';
verifyNav(!array_intersect(['shipping','shipments','newshipment'],$keys()),'Module disabled');
verifyNav(!preg_match('~financial_portfolio|officeexpenses|managed_funds|chinaplanetcustomercenter/(board|index)\.php~',json_encode($nav(),JSON_UNESCAPED_SLASHES)),'Retired destinations');
echo "M148 PASS role-aware navigation, modules, shipping and invoice guards\n";
