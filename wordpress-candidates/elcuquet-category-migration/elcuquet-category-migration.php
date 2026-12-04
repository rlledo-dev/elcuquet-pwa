<?php
/**
 * Plugin Name: El Cuquet - Migración temporal de categorías
 * Description: Vista previa y migración controlada de nombres y jerarquía. No modifica productos.
 * Version: 0.1.0
 * Requires PHP: 7.4
 */
if (!defined('ABSPATH')) exit;
final class ECM_Category_Migration {
    const BACKUP='ecm_category_migration_backup_v1';
    const LOCK='ecm_category_migration_lock_v1';
    static function plan() {
        return json_decode(file_get_contents(__DIR__.'/plan.json'),true,512,JSON_THROW_ON_ERROR);
    }
    static function snapshot() {
        $terms=get_terms(array('taxonomy'=>'product_cat','hide_empty'=>false));
        if(is_wp_error($terms)) throw new RuntimeException($terms->get_error_message());
        $rows=array();
        foreach($terms as $t) {
            if(isset($rows[$t->slug])) throw new RuntimeException('Slug duplicado: '.$t->slug);
            $rows[$t->slug]=array('id'=>(int)$t->term_id,'name'=>$t->name,'slug'=>$t->slug,'parent'=>(int)$t->parent);
        }
        ksort($rows);
        return $rows;
    }
    static function preview($rows) {
        $p=self::plan(); $changes=array(); $ids=array();
        foreach($rows as $slug=>$r) $ids[$r['id']]=$slug;
        foreach($p['creates'] as $r) {
            if(isset($rows[$r['slug']])) throw new RuntimeException('Categoría nueva ya existe: '.$r['slug']);
            $changes[]=array('op'=>'create','slug'=>$r['slug'],'name'=>$r['name'],'parent'=>$r['parent']);
        }
        foreach($p['renames'] as $slug=>$name) {
            if(!isset($rows[$slug])) throw new RuntimeException('Falta '.$slug);
            if($rows[$slug]['name']!==$name) $changes[]=array('op'=>'rename','slug'=>$slug,'name'=>$name);
        }
        foreach($p['moves'] as $parent=>$children) {
            if(!isset($rows[$parent])&&!in_array($parent,array_column($p['creates'],'slug'),true)) throw new RuntimeException('Falta padre '.$parent);
            foreach($children as $slug) {
                if(!isset($rows[$slug])||in_array($slug,$p['preserve'],true)) throw new RuntimeException('Categoría ausente o protegida: '.$slug);
                if(($ids[$rows[$slug]['parent']]??null)!==$parent) $changes[]=array('op'=>'move','slug'=>$slug,'parent'=>$parent);
            }
        }
        // Validate resulting hierarchy including existing terms not in public catalog.
        $parents=array();
        foreach($rows as $slug=>$r) {
            if($r['parent']&&!isset($ids[$r['parent']])) throw new RuntimeException('Padre desconocido: '.$slug);
            $parents[$slug]=$ids[$r['parent']]??null;
        }
        foreach($changes as $c) if($c['op']!=='rename') $parents[$c['slug']]=$c['parent'];
        foreach($parents as $slug=>$parent) {
            $seen=array($slug=>true);
            while($parent!==null) {
                if(isset($seen[$parent])||!array_key_exists($parent,$parents)) throw new RuntimeException('Jerarquía inválida: '.$slug);
                $seen[$parent]=true; $parent=$parents[$parent];
            }
        }
        return $changes;
    }
    static function checked($r) {
        if(is_wp_error($r)) throw new RuntimeException($r->get_error_message());
        return $r;
    }
    static function digest($rows) {return hash('sha256',wp_json_encode($rows));}
    static function save($b) {
        update_option(self::BACKUP,$b,false);
        if(get_option(self::BACKUP)!==$b) throw new RuntimeException('No se pudo persistir el respaldo.');
    }
    static function apply($expected) {
        if(get_option(self::BACKUP)) throw new RuntimeException('Ya existe una migración registrada. No repetir.');
        $rows=self::snapshot();
        if(!hash_equals(self::digest($rows),$expected)) throw new RuntimeException('Las categorías cambiaron. Revisar vista previa.');
        $changes=self::preview($rows);
        $b=array('before'=>$rows,'created'=>array(),'status'=>'running','at'=>gmdate('c'));
        self::save($b);
        try {
            foreach($changes as $c) {
                $slug=$c['slug'];
                $now=self::snapshot();
                if($c['op']==='create') {
                    if(isset($now[$slug])) throw new RuntimeException('Colisión: '.$slug);
                    $parent=$c['parent']===null?0:($now[$c['parent']]['id']??null);
                    if($parent===null) throw new RuntimeException('Padre ausente.');
                    // Persist intent before creating; restoration never deletes untracked terms.
                    $b['pending_create']=$slug; self::save($b);
                    $r=self::checked(wp_insert_term($c['name'],'product_cat',array('slug'=>$slug,'parent'=>$parent)));
                    $b['created'][$slug]=(int)$r['term_id']; unset($b['pending_create']); self::save($b);
                    $actual=self::snapshot();
                    if(($actual[$slug]['id']??0)!==(int)$r['term_id']) throw new RuntimeException('Slug generado inesperado.');
                } else {
                    if(!isset($now[$slug])||$now[$slug]['id']!==$rows[$slug]['id']) throw new RuntimeException('Identidad modificada: '.$slug);
                    $args=array('slug'=>$slug);
                    if($c['op']==='rename') $args['name']=$c['name'];
                    else {
                        if(!isset($now[$c['parent']])) throw new RuntimeException('Padre ausente.');
                        $args['parent']=$now[$c['parent']]['id'];
                    }
                    self::checked(wp_update_term($rows[$slug]['id'],'product_cat',$args));
                }
            }
            $b['after']=self::snapshot(); $b['status']='complete'; self::save($b);
        } catch(Throwable $e) {
            $b['status']='partial'; $b['error']=$e->getMessage(); self::save($b); throw $e;
        }
    }
    static function restore($expected) {
        $b=get_option(self::BACKUP);
        if(!$b||!in_array($b['status'],array('complete','partial','running','restore_partial'),true)) throw new RuntimeException('No hay respaldo restaurable.');
        $now=self::snapshot();
        if(!hash_equals(self::digest($now),$expected)) throw new RuntimeException('La estructura cambió. Revisar nuevamente.');
        if(isset($b['pending_create'])) throw new RuntimeException('Creación interrumpida: revisar manualmente '.$b['pending_create']);
        if($b['status']==='complete'&&$now!==$b['after']) throw new RuntimeException('Cambios posteriores a la migración. No sobrescribir.');
        foreach($b['before'] as $slug=>$old) if(!isset($now[$slug])||$now[$slug]['id']!==$old['id']) throw new RuntimeException('Identidad original ausente: '.$slug);
        foreach($b['created'] as $slug=>$id) {
            if(!isset($now[$slug])) continue;
            if($now[$slug]['id']!==$id) throw new RuntimeException('Identidad nueva modificada: '.$slug);
            $objects=get_objects_in_term($id,'product_cat');
            if(is_wp_error($objects)||count($objects)) throw new RuntimeException('Categoría nueva contiene productos: '.$slug);
            foreach($now as $child=>$row) if($row['parent']===$id&&!isset($b['before'][$child])&&!isset($b['created'][$child])) throw new RuntimeException('Categoría nueva contiene subcategorías ajenas.');
        }
        $b['status']='restore_partial'; self::save($b);
        // Detach changed existing nodes before restoring original hierarchy.
        foreach($b['before'] as $slug=>$old) if($now[$slug]['parent']!==$old['parent']) self::checked(wp_update_term($old['id'],'product_cat',array('parent'=>0,'slug'=>$slug)));
        foreach($b['before'] as $slug=>$old) {
            if($now[$slug]['name']!==$old['name']||$now[$slug]['parent']!==$old['parent'])
                self::checked(wp_update_term($old['id'],'product_cat',array('name'=>$old['name'],'parent'=>$old['parent'],'slug'=>$slug)));
        }
        foreach($b['created'] as $slug=>$id) {
            $term=get_term($id,'product_cat');
            if(!$term||is_wp_error($term)) continue;
            $objects=get_objects_in_term($id,'product_cat');
            $children=get_terms(array('taxonomy'=>'product_cat','hide_empty'=>false,'parent'=>$id,'fields'=>'ids'));
            if(is_wp_error($objects)||is_wp_error($children)||count($objects)||count($children)) throw new RuntimeException('No se puede borrar una categoría con contenido: '.$slug);
            self::checked(wp_delete_term($id,'product_cat'));
        }
        if(self::snapshot()!==$b['before']) throw new RuntimeException('La restauración requiere revisión.');
        $b['status']='restored'; self::save($b);
    }
    static function page() {
        if(!current_user_can('manage_woocommerce')||!current_user_can('manage_product_terms')) wp_die('Acceso denegado.');
        echo '<div class="wrap"><h1>Migración temporal de categorías</h1><p>No modifica productos. Requiere copia de seguridad externa previa. Los enlaces jerárquicos pueden cambiar.</p>';
        try {
            if(isset($_POST['ecm_action'])) {
                check_admin_referer('ecm_migration');
                if(!add_option(self::LOCK,time(),'','no')) throw new RuntimeException('Operación bloqueada. Revisar antes de desbloquear.');
                try {
                    $action=sanitize_text_field(wp_unslash($_POST['ecm_action']));
                    $hash=sanitize_text_field(wp_unslash($_POST['ecm_hash']??''));
                    if($action==='apply'&&($_POST['ecm_confirm']??'')==='MIGRAR CATEGORIAS') self::apply($hash);
                    elseif($action==='restore'&&($_POST['ecm_confirm']??'')==='RESTAURAR CATEGORIAS') self::restore($hash);
                    else throw new RuntimeException('Confirmación incorrecta.');
                    echo '<p>Operación finalizada.</p>';
                } finally {delete_option(self::LOCK);}
            }
            $rows=self::snapshot(); $b=get_option(self::BACKUP);
            $report=$b?:self::preview($rows);
            echo '<pre style="white-space:pre-wrap">'.esc_html(wp_json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre>';
            if(!$b||in_array($b['status'],array('complete','partial','running','restore_partial'),true)) {
                $action=$b?'restore':'apply'; $phrase=$b?'RESTAURAR CATEGORIAS':'MIGRAR CATEGORIAS';
                echo '<form method="post">'; wp_nonce_field('ecm_migration');
                echo '<input type="hidden" name="ecm_action" value="'.esc_attr($action).'"><input type="hidden" name="ecm_hash" value="'.esc_attr(self::digest($rows)).'"><p>Escribe '.esc_html($phrase).' para confirmar: <input name="ecm_confirm" autocomplete="off"></p>';
                submit_button($b?'Restaurar estructura anterior':'Ejecutar migración');
                echo '</form>';
            }
        } catch(Throwable $e) {echo '<p style="color:#b32d2e">'.esc_html($e->getMessage()).'</p><p>Si hubo una ejecución parcial, recarga para revisar el respaldo. No repetir a ciegas.</p>';}
        echo '</div>';
    }
}
add_action('admin_menu',function(){add_submenu_page('woocommerce','Migración de categorías','Migración de categorías','manage_woocommerce','ecm-category-migration',array('ECM_Category_Migration','page'));});
