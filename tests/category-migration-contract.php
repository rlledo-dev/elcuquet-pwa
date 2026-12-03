<?php
// In-memory WordPress API double. No live database or network.
define('ABSPATH',__DIR__);
function add_action(...$a){}
function is_wp_error($x){return false;}
function wp_json_encode($x,$flags=0){return json_encode($x,$flags);}
function get_option($k){return $GLOBALS['opts'][$k]??false;}
function update_option($k,$v,$autoload=false){$GLOBALS['opts'][$k]=$v;}
function get_terms($a){$rows=array_values($GLOBALS['terms']);if(isset($a['parent']))$rows=array_filter($rows,fn($t)=>$t->parent===$a['parent']);return ($a['fields']??'')==='ids'?array_map(fn($t)=>$t->term_id,$rows):$rows;}
function wp_insert_term($name,$tax,$a){$id=++$GLOBALS['next'];$GLOBALS['terms'][$id]=(object)['term_id'=>$id,'name'=>$name,'slug'=>$a['slug'],'parent'=>$a['parent']];return ['term_id'=>$id];}
function wp_update_term($id,$tax,$a){foreach($a as $k=>$v)$GLOBALS['terms'][$id]->$k=$v;return ['term_id'=>$id];}
function get_term($id,$tax){return $GLOBALS['terms'][$id]??null;}
function get_objects_in_term($id,$tax){return $GLOBALS['assigned'][$id]??[];}
function wp_delete_term($id,$tax){unset($GLOBALS['terms'][$id]);return true;}
require __DIR__.'/../wordpress-candidates/elcuquet-category-migration/elcuquet-category-migration.php';
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
function rejected($fn,$msg){try{$fn();}catch(RuntimeException $e){return;}throw new RuntimeException($msg);}
function fixture(){
    $GLOBALS['opts']=$GLOBALS['terms']=$GLOBALS['assigned']=[];$GLOBALS['next']=0;
    $p=ECM_Category_Migration::plan();
    $new=array_column($p['creates'],'slug');
    $slugs=array_unique(array_merge(array_keys($p['renames']),array_keys($p['moves']),$p['preserve'],...array_values($p['moves'])));
    foreach($slugs as $s)if(!in_array($s,$new,true))wp_insert_term('Original '.$s,'product_cat',['slug'=>$s,'parent'=>0]);
}
fixture();
$before=ECM_Category_Migration::snapshot();
check(count(ECM_Category_Migration::preview($before))===31,'Expected 31 operations');
rejected(fn()=>ECM_Category_Migration::apply(str_repeat('0',64)),'Stale digest accepted');
check(ECM_Category_Migration::snapshot()===$before,'Stale preview wrote terms');
ECM_Category_Migration::apply(ECM_Category_Migration::digest($before));
$after=ECM_Category_Migration::snapshot();
check(count($after)===count($before)+3,'Wrong count');
foreach(ECM_Category_Migration::plan()['moves'] as $parent=>$children)foreach($children as $slug)check($after[$slug]['parent']===$after[$parent]['id'],'Wrong parent');
foreach(ECM_Category_Migration::plan()['renames'] as $slug=>$name)check($after[$slug]['name']===$name,'Wrong name');
foreach($before as $slug=>$row)check($after[$slug]['id']===$row['id'],'Existing ID changed');
$id=$after['tartas']['id'];$GLOBALS['assigned'][$id]=[123];
rejected(fn()=>ECM_Category_Migration::restore(ECM_Category_Migration::digest($after)),'Occupied category could be deleted');
check(ECM_Category_Migration::snapshot()===$after,'Rejected restore modified terms');
$GLOBALS['assigned'][$id]=[];
ECM_Category_Migration::restore(ECM_Category_Migration::digest($after));
check(ECM_Category_Migration::snapshot()===$before,'Restore mismatch');
echo "PASS: 31 operations, stale digest rejected, IDs preserved, occupied category protected, exact restoration. API double only.\n";
