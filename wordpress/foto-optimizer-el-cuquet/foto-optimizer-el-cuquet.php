<?php
/**
 * Plugin Name: Foto Optimizer by El Cuquet
 * Description: Genera versiones WebP de 640 y 800 px para originales cuadrados de catálogo de 1200 px; conserva la imagen principal y expone las URLs responsivas.
 * Version: 1.0.0
 * Author: El Cuquet
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 */
if (!defined('ABSPATH')) exit;

function ecfo_register_sizes() {
    add_image_size('ecfo_catalogo', 640, 640, false);
    add_image_size('ecfo_categoria', 800, 800, false);
}
add_action('after_setup_theme', 'ecfo_register_sizes');

// No generar tamaños adicionales para imágenes ajenas al flujo de catálogo.
add_filter('intermediate_image_sizes_advanced', function($sizes, $meta, $id) {
    unset($sizes['ecfo_catalogo'], $sizes['ecfo_categoria']);
    return $sizes;
}, 10, 3);

function ecfo_generate($meta, $id) {
    if (!is_array($meta) || get_post_mime_type($id) !== 'image/webp' || (int)($meta['width'] ?? 0) !== 1200 || (int)($meta['height'] ?? 0) !== 1200) return $meta;
    $file = get_attached_file($id);
    if (!$file || !is_readable($file)) return $meta;
    foreach (array('ecfo_catalogo' => array(640,82), 'ecfo_categoria' => array(800,84)) as $key => $spec) {
        list($n,$quality) = $spec;
        if (!empty($meta['sizes'][$key]['file']) && is_readable(dirname($file).'/'.$meta['sizes'][$key]['file'])) continue;
        $editor = wp_get_image_editor($file);
        if (is_wp_error($editor)) continue;
        if (is_wp_error($editor->resize($n,$n,false)) || is_wp_error($editor->set_quality($quality))) continue;
        $dest = $editor->generate_filename('ecfo-'.$n.'x'.$n, null, 'webp');
        $saved = $editor->save($dest, 'image/webp');
        if (is_wp_error($saved) || (int)$saved['width'] !== $n || (int)$saved['height'] !== $n) continue;
        $meta['sizes'][$key] = array('file'=>wp_basename($saved['path']), 'width'=>$n, 'height'=>$n, 'mime-type'=>'image/webp', 'filesize'=>filesize($saved['path']));
    }
    return $meta;
}
add_filter('wp_generate_attachment_metadata', 'ecfo_generate', 20, 2);

function ecfo_has_size($id,$key) {
    $m = wp_get_attachment_metadata($id);
    return !empty($m['sizes'][$key]['file']);
}
// Solo sustituir la selección de imagen de productos que tengan el tamaño optimizado.
add_filter('woocommerce_product_get_image', function($html,$product,$size,$attr,$placeholder) {
    if (!in_array($size,array('woocommerce_thumbnail','shop_catalog'),true)) return $html;
    $id = $product->get_image_id();
    if (!$id || !ecfo_has_size($id,'ecfo_catalogo')) return $html;
    return wp_get_attachment_image($id,'ecfo_catalogo',false,is_array($attr)?$attr:array()) ?: $html;
},10,5);
add_filter('woocommerce_gallery_image_size', function($size) {
    global $product;
    if (is_object($product) && method_exists($product,'get_image_id') && ecfo_has_size($product->get_image_id(),'ecfo_catalogo')) return 'full';
    return $size;
});
// Campo REST de medios, de solo lectura: no crea adjuntos adicionales.
add_action('rest_api_init', function() {
    register_rest_field('attachment','elcuquet_image_sizes',array('get_callback'=>function($obj) {
        $id=(int)$obj['id']; $out=array();
        foreach(array('640'=>'ecfo_catalogo','800'=>'ecfo_categoria','1200'=>'full') as $n=>$key) {
            if ($key !== 'full' && !ecfo_has_size($id,$key)) continue;
            $img=wp_get_attachment_image_src($id,$key);
            if ($img && (int)$img[1]===(int)$n && (int)$img[2]===(int)$n) $out[$n]=array('url'=>$img[0],'width'=>$img[1],'height'=>$img[2]);
        }
        return (object)$out;
    },'schema'=>array('type'=>'object','context'=>array('view','edit'),'readonly'=>true)));
});
