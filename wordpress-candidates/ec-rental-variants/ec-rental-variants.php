<?php
/**
 * Plugin Name: El Cuquet - Configurar alquiler de máquinas
 * Version: 1.0.0
 */
if (!defined('ABSPATH')) exit;
add_action('admin_menu',function(){add_management_page('Alquiler de máquinas','Alquiler de máquinas','manage_woocommerce','ec-rental-variants','ecrv_page');});
function ecrv_page(){
 if(!current_user_can('manage_woocommerce'))return;
 echo '<div class="wrap"><h1>Alquiler de máquinas: palomitas y algodón</h1>';
 if(wp_parse_url(home_url(),PHP_URL_HOST)!=='elcuquet.net'){echo '<p>Solo producción.</p></div>';return;}
 if(!class_exists('WooCommerce')){echo '<p>WooCommerce no disponible.</p></div>';return;}
 $ids=[4418=>'Alquiler de máquina de palomitas',4596=>'Alquiler de máquina de algodón de azúcar'];
 $options=['Sin personal - 24 horas','Con personal - 2 horas, antes de las 22:00','Con personal - 2 horas, desde las 22:00'];
 $prices=['150','450','495'];
 if(isset($_POST['ecrv_apply'])){
 check_admin_referer('ecrv_apply');
 if(get_option('ecrv_backup_v1')){echo '<p>Ya existe copia de seguridad; no se repetirá la operación.</p></div>';return;}
 $backup=[];
 foreach($ids as $id=>$name){
 $p=wc_get_product($id);
 if(!$p||$p->get_name()!==$name||!$p->is_type('simple')||$p->get_status()!=='publish'||get_posts(['post_type'=>'product_variation','post_parent'=>$id,'post_status'=>'any','numberposts'=>1])){
 echo '<p>Validación fallida para '.esc_html($id).'. No se ha modificado nada.</p></div>';return;}
 $backup[$id]=['data'=>$p->get_data(),'meta'=>get_post_meta($id),'terms'=>wp_get_object_terms($id,'product_type',['fields'=>'slugs'])];
 }
 if(!add_option('ecrv_backup_v1',$backup,'',false)){echo '<p>No se pudo guardar la copia.</p></div>';return;}
 $created=[];
 try{
 foreach($ids as $id=>$name){
 $old=wc_get_product($id);
 wp_set_object_terms($id,'variable','product_type');
 clean_post_cache($id);wc_delete_product_transients($id);
 $p=new WC_Product_Variable($id);
 $a=new WC_Product_Attribute();$a->set_id(0);$a->set_name('Modalidad de alquiler');$a->set_options($options);$a->set_position(0);$a->set_visible(true);$a->set_variation(true);
 $attrs=$old->get_attributes();$attrs[sanitize_title($a->get_name())]=$a;
 $p->set_attributes($attrs);$p->set_manage_stock(false);$p->set_stock_status('outofstock');$p->set_backorders('no');$p->set_default_attributes([]);
 $extra='<p><strong>Sin personal:</strong> 150 € por cada tramo de 24 horas iniciado, más 150 € de fianza reembolsable. Recogida y devolución por el cliente, máquina limpia y funcionando, consumibles por cuenta del cliente.</p><p><strong>Con personal:</strong> 450 € por 2 horas si termina antes de las 22:00, o 495 € si termina a las 22:00 o más tarde. Hora extra 60 €. Consumibles incluidos, sin fianza. Consulta disponibilidad y presupuesto.</p>';
 if($id===4418){$p->set_description($old->get_description().$extra);$p->set_short_description($old->get_short_description().'<p>Con personal: desde 450 €.</p>');}
 $p->save();
 foreach($options as $i=>$opt){
 $v=new WC_Product_Variation();$v->set_parent_id($id);$v->set_attributes(['modalidad-de-alquiler'=>$opt]);$v->set_regular_price($prices[$i]);$v->set_status('publish');$v->set_manage_stock(false);$v->set_stock_status('outofstock');$v->set_backorders('no');$v->set_description($i===0?'150 € por cada 24 horas iniciadas. Fianza reembolsable de 150 € aparte.': 'Hora extra: 60 €. Sin fianza.');$vid=$v->save();if(!$vid)throw new Exception('No se pudo crear variación');$created[]=$vid;
 }
 WC_Product_Variable::sync($id);wc_delete_product_transients($id);clean_post_cache($id);
 $check=new WC_Product_Variable($id);if(count($check->get_children())!==3)throw new Exception('Número de variaciones incorrecto');
 }
 update_option('ecrv_created_v1',$created,false);
 echo '<p>Dos productos actualizados. Seis variaciones creadas. Compras bloqueadas por falta de stock. Copia guardada.</p>';
 }catch(Throwable $e){
 foreach($created as $vid)wp_delete_post($vid,true);
 foreach($backup as $id=>$b){
 foreach(array_keys(get_post_meta($id)) as $key)delete_post_meta($id,$key);
 foreach($b['meta'] as $key=>$values)foreach($values as $value)add_post_meta($id,$key,maybe_unserialize($value));
 wp_set_object_terms($id,$b['terms'],'product_type');
 wp_update_post(['ID'=>$id,'post_content'=>$b['data']['description'],'post_excerpt'=>$b['data']['short_description']]);
 clean_post_cache($id);wc_delete_product_transients($id);
 }
 echo '<p>Error; restauración intentada: '.esc_html($e->getMessage()).'</p>';
 }
 }
 echo '<p>Productos 4418 y 4596. Tres modalidades: 150 €, 450 €, 495 €. Fianza y horas extra en descripción, no se cobran automáticamente. Ambos quedan agotados hasta validar reservas. No cambia imágenes.</p><form method="post">';
 wp_nonce_field('ecrv_apply');submit_button('Aplicar a ambos productos','primary','ecrv_apply');echo '</form></div>';
}
