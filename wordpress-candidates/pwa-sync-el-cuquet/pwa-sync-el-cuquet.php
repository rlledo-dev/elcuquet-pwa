<?php
/**
 * Plugin Name: PWA Sync by El Cuquet
 * Description: Public WooCommerce catalog snapshot for El Cuquet PWA. Event-driven invalidation, five-minute safety refresh and manual sync.
 * Version: 1.0.3
 * Author: El Cuquet
 * Requires PHP: 7.4
 */
if (!defined('ABSPATH')) exit;
function ecps_pages($route,$extra=array()) {
    $all=array();
    for($page=1;$page<=100;$page++) {
        $req=new WP_REST_Request('GET',$route);
        $req->set_query_params(array_merge($extra,array('per_page'=>100,'page'=>$page)));
        $res=rest_do_request($req);
        if(is_wp_error($res)||$res->get_status()>=400) throw new RuntimeException('Store API: '.$route.' page '.$page);
        // REST responses can contain nested stdClass objects; normalize recursively.
        $encoded=wp_json_encode($res->get_data());
        if($encoded===false) throw new RuntimeException('Store API encoding failed: '.$route);
        $rows=json_decode($encoded,true,512,JSON_THROW_ON_ERROR);
        if(!is_array($rows)||array_values($rows)!==$rows) throw new RuntimeException('Invalid Store API response');
        $all=array_merge($all,$rows);
        if(count($rows)<100) return $all;
    }
    throw new RuntimeException('Catalog pagination limit');
}
// Keep only the public fields needed by the storefront. Do not copy extension payloads.
function ecps_public_row($row, $kind) {
    $fields = $kind === 'category'
        ? array('id','name','slug','parent','count','image','menu_order')
        : array('id','name','slug','parent','type','sku','short_description','description','prices','images','categories','attributes','variations','is_purchasable','is_in_stock','is_on_backorder','sold_individually','variantDetails');
    $row = array_intersect_key($row, array_flip($fields));
    if (isset($row['variantDetails']) && is_array($row['variantDetails'])) {
        $row['variantDetails'] = array_map(function($v){return ecps_public_row($v,'product');}, $row['variantDetails']);
    }
    return $row;
}
function ecps_sync(){
    if(!add_option('ecps_lock',time(),'','no')) {
        if(time()-(int)get_option('ecps_lock')<600) return false;
        delete_option('ecps_lock');
        if(!add_option('ecps_lock',time(),'','no')) return false;
    }
    try {
        $products=ecps_pages('/wc/store/v1/products');
        $categories=ecps_pages('/wc/store/v1/products/categories');
        $variations=ecps_pages('/wc/store/v1/products',array('type'=>'variation'));
        $by=array(); foreach($variations as $v) $by[$v['parent']][]=$v;
        foreach($products as &$p){
            if($p['type']==='variable'){
                $attrs=array(); foreach($p['variations']??array() as $v) $attrs[$v['id']]=$v['attributes']??array();
                $p['variantDetails']=$by[$p['id']]??array();
                foreach($p['variantDetails'] as &$v) $v['attributes']=$attrs[$v['id']]??($v['attributes']??array()); unset($v);
            }
            // Only public catalog image URLs from this site.
            foreach($p['images']??array() as $i=>$im) if(wp_parse_url($im['src']??'',PHP_URL_HOST)!==wp_parse_url(home_url(),PHP_URL_HOST)) $p['images'][$i]['src']='';
            if(isset($p['variantDetails'])) foreach($p['variantDetails'] as &$v){foreach($v['images']??array() as $i=>$im) if(wp_parse_url($im['src']??'',PHP_URL_HOST)!==wp_parse_url(home_url(),PHP_URL_HOST)) $v['images'][$i]['src']='';} unset($v);
        } unset($p);
        $products=array_map(function($p){return ecps_public_row($p,'product');},$products);
        $categories=array_map(function($p){return ecps_public_row($p,'category');},$categories);
        $catalog=array('source'=>untrailingslashit(home_url()),'updatedAt'=>gmdate('c'),'products'=>$products,'categories'=>$categories);
        $json=wp_json_encode($catalog,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if(!$json) throw new RuntimeException('JSON encoding failed');
        if(!update_option('ecps_snapshot',$json,false)&&get_option('ecps_snapshot')!==$json) throw new RuntimeException('Snapshot save failed');
        update_option('ecps_status',array('ok'=>true,'at'=>gmdate('c'),'products'=>count($products),'categories'=>count($categories),'variations'=>count($variations)),false);
        return true;
    } catch(Throwable $e){update_option('ecps_status',array('ok'=>false,'at'=>gmdate('c'),'error'=>$e->getMessage()),false); return false;}
    finally{delete_option('ecps_lock');}
}
add_filter('cron_schedules',function($s){$s['ecps_5min']=array('interval'=>300,'display'=>'El Cuquet: 5 minutos');return $s;});
function ecps_ensure_schedule(){
    if(!wp_next_scheduled('ecps_periodic')) {
        $r=wp_schedule_event(time()+10,'ecps_5min','ecps_periodic',array(),true);
        update_option('ecps_schedule_status',array('at'=>gmdate('c'),'ok'=>!is_wp_error($r)&&$r===true,'error'=>is_wp_error($r)?$r->get_error_message():null),false);
    }
}
register_activation_hook(__FILE__,'ecps_ensure_schedule');
add_action('init','ecps_ensure_schedule',20);
add_action('init',function(){if(wp_doing_cron())update_option('ecps_cron_heartbeat',gmdate('c'),false);},21);
register_deactivation_hook(__FILE__,function(){wp_clear_scheduled_hook('ecps_periodic');wp_clear_scheduled_hook('ecps_pending');delete_option('ecps_lock');});
function ecps_cron_sync($trigger){
    update_option('ecps_cron_attempt',array('at'=>gmdate('c'),'trigger'=>$trigger,'state'=>'running'),false);
    $ok=ecps_sync();
    update_option('ecps_cron_attempt',array('at'=>gmdate('c'),'trigger'=>$trigger,'state'=>$ok?'ok':'failed_or_locked'),false);
}
add_action('ecps_periodic',function(){ecps_cron_sync('periodic');});
add_action('ecps_pending',function(){ecps_cron_sync('pending');});
function ecps_queue(){if(!wp_next_scheduled('ecps_pending'))wp_schedule_single_event(time()+5,'ecps_pending');}
foreach(array('woocommerce_new_product','woocommerce_update_product','woocommerce_delete_product','woocommerce_new_product_variation','woocommerce_update_product_variation','woocommerce_delete_product_variation','woocommerce_product_set_stock','woocommerce_variation_set_stock','created_product_cat','edited_product_cat','delete_product_cat') as $hook) add_action($hook,'ecps_queue',10,0);
function ecps_meta($mid,$id,$key){if(in_array(get_post_type($id),array('product','product_variation'),true)&&in_array($key,array('ecm_gallery','ecm_catalog','_product_image_gallery','_thumbnail_id','_price','_regular_price','_sale_price','_stock','_stock_status'),true))ecps_queue();}
foreach(array('added_post_meta','updated_post_meta','deleted_post_meta') as $hook)add_action($hook,'ecps_meta',10,3);
add_action('transition_post_status',function($new,$old,$post){if(in_array($post->post_type,array('product','product_variation'),true)&&$new!==$old)ecps_queue();},10,3);
add_action('rest_api_init',function(){register_rest_route('elcuquet-pwa/v1','/catalog',array('methods'=>'GET','permission_callback'=>'__return_true','callback'=>function(){
    $json=get_option('ecps_snapshot','');if(!$json)return new WP_Error('ecps_unavailable','Catalog not generated yet',array('status'=>503));
    $r=new WP_REST_Response(json_decode($json,true),200);$r->header('Cache-Control','no-store, max-age=0');return $r;
}));});
// Public read-only endpoint, restricted cross-origin access for the deployed PWA.
add_filter('rest_pre_serve_request',function($served,$result,$request){if($request->get_route()==='/elcuquet-pwa/v1/catalog'){header_remove('Access-Control-Allow-Origin');header_remove('Access-Control-Allow-Credentials');if(wp_parse_url(home_url(),PHP_URL_HOST)==='pruebas-app.elcuquet.net'&&($_SERVER['HTTP_ORIGIN']??'')==='https://rlledo-dev.github.io')header('Access-Control-Allow-Origin: https://rlledo-dev.github.io');header('Vary: Origin',false);}return $served;},20,3);
add_action('admin_menu',function(){add_submenu_page('woocommerce','PWA Sync','PWA Sync','manage_woocommerce','ecps-sync','ecps_admin');});
function ecps_admin(){if(!current_user_can('manage_woocommerce'))return;if(isset($_POST['ecps_run'])){check_admin_referer('ecps_run');ecps_sync();}$next=wp_next_scheduled('ecps_periodic');$pending=wp_next_scheduled('ecps_pending');$diag=array('next_periodic_utc'=>$next?gmdate('c',$next):null,'next_pending_utc'=>$pending?gmdate('c',$pending):null,'last_wp_cron_utc'=>get_option('ecps_cron_heartbeat',null),'last_automatic_attempt'=>get_option('ecps_cron_attempt',null),'schedule_registration'=>get_option('ecps_schedule_status',null),'disable_wp_cron'=>defined('DISABLE_WP_CRON')&&DISABLE_WP_CRON,'lock_since_utc'=>get_option('ecps_lock')?gmdate('c',(int)get_option('ecps_lock')):null);echo '<div class="wrap"><h1>PWA Sync by El Cuquet</h1><p>Catálogo público: <a href="'.esc_url(rest_url('elcuquet-pwa/v1/catalog')).'">JSON</a></p><pre>'.esc_html(wp_json_encode(get_option('ecps_status',array()),JSON_PRETTY_PRINT)).'</pre><h2>Diagnóstico de sincronización automática (UTC)</h2><pre>'.esc_html(wp_json_encode($diag,JSON_PRETTY_PRINT)).'</pre><form method="post">';wp_nonce_field('ecps_run');submit_button('Sincronizar ahora','primary','ecps_run');echo '</form></div>';}
