<?php
// Isolated contract test: no WordPress server, database, network or orders.
define('ABSPATH', __DIR__);
function add_filter(...$args){}
function add_action(...$args){}
function register_activation_hook(...$args){}
function register_deactivation_hook(...$args){}
require __DIR__.'/../wordpress-candidates/pwa-sync-el-cuquet/pwa-sync-el-cuquet.php';
function check($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
$variant=['id'=>102,'parent'=>101,'type'=>'variation','attributes'=>[['name'=>'Color','value'=>'Rosa']],'prices'=>['price'=>'2850','currency_code'=>'EUR','currency_minor_unit'=>2],'images'=>[['src'=>'https://elcuquet.net/image.webp']],'is_in_stock'=>true,'is_purchasable'=>true,'extensions'=>['private_example'=>'excluded']];
$product=['id'=>101,'type'=>'variable','name'=>'Fixture','sku'=>'FIXTURE','description'=>'Description','short_description'=>'Short','categories'=>[['id'=>26,'name'=>'Globos']],'attributes'=>[['name'=>'Color','has_variations'=>true,'terms'=>[['name'=>'Rosa']]]],'variations'=>[['id'=>102,'attributes'=>$variant['attributes']]],'variantDetails'=>[$variant],'prices'=>['price'=>'2850','price_range'=>['min_amount'=>'2850','max_amount'=>'3000']],'images'=>$variant['images'],'is_in_stock'=>true,'extensions'=>['private_example'=>'excluded']];
$result=ecps_public_row($product,'product');
unset($product['extensions'],$product['variantDetails'][0]['extensions']);
check($result===$product,'Public product or variation fields changed');
$cat=['id'=>26,'name'=>'Globos','parent'=>0,'slug'=>'globos','count'=>1,'image'=>null,'menu_order'=>0,'extensions'=>['example'=>1]];
$res=ecps_public_row($cat,'category');unset($cat['extensions']);
check($res===$cat,'Category fields changed');
$simple=$variant;$simple['type']='simple';unset($simple['parent'],$simple['extensions']);
check(ecps_public_row($simple,'product')===$simple,'Simple product fields changed');
echo "Contract checks passed: simple, variable, variation, category; top-level extensions excluded.\n";
