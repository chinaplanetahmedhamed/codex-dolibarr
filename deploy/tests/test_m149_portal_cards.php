<?php
// Synthetic publication projection; never connects to an ERP instance.
define('MAIN_DB_PREFIX','demo_');
function dol_escape_htmltag($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
require_once __DIR__.'/../../custom/chinaplanetcustomercenter/lib/project_boards.lib.php';
$conf=(object)['global'=>(object)['CPO_BOARDS_ENABLED'=>1,'CPO_CUSTOMER_WORKSPACES_ENABLED'=>1]];
$db=new class {
 public $sql=[];
 function query($sql){$this->sql[]=$sql;return (object)['rows'=>str_starts_with($sql,'SHOW TABLES')?[(object)['table'=>'demo_cpo_board_customer_card']]:[(object)['title'=>'Price inquiry <unsafe>','status'=>'todo','progress'=>25,'board_list_title'=>'To do','private_note'=>'PRIVATE INTERNAL NOTE']]];}
 function fetch_object($r){return array_shift($r->rows);}
 function escape($s){return addslashes($s);}
};
$project=(object)['entity'=>1,'rowid'=>31,'fk_soc'=>7];
ob_start();cpcc_render_customer_board($db,$project);$html=ob_get_clean();
foreach(['<details class="cpcc-published-card"><summary>','Price inquiry &lt;unsafe&gt;','Task status:','25%'] as $expected)if(!str_contains($html,$expected))throw new RuntimeException('Missing '.$expected);
foreach(['PRIVATE INTERNAL NOTE','<unsafe>','/tasks/card.php'] as $forbidden)if(str_contains($html,$forbidden))throw new RuntimeException('Exposed '.$forbidden);
$sql=$db->sql[1];foreach(['pub.fk_project=pr.rowid','pub.fk_soc=pr.fk_soc','pr.entity=1','pr.rowid=31','pr.fk_soc=7'] as $scope)if(!str_contains($sql,$scope))throw new RuntimeException('Scope lost '.$scope);
echo "M149 published card disclosure, escaping and scoped projection passed\n";
