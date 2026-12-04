<?php
/**
 * Plugin Name: El Cuquet PWA Cart Bridge
 * Version: 0.1.0
 * Description: Staging-only cart handoff to WooCommerce.
 */
if (!defined('ABSPATH')) exit;
add_action('template_redirect', function () {
 if (!isset($_GET['elcuquet_cart_bridge'])) return;
 nocache_headers();
 if (wp_parse_url(home_url(), PHP_URL_HOST) !== 'pruebas-app.elcuquet.net') wp_die('Solo pruebas', '', ['response'=>403]);
 if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_ORIGIN'] ?? '') !== 'https://rlledo-dev.github.io') wp_die('Origen no autorizado', '', ['response'=>403]);
 if (!function_exists('WC')) wp_die('WooCommerce no disponible');
 $raw = isset($_POST['items']) && is_string($_POST['items']) ? wp_unslash($_POST['items']) : '';
 $items = strlen($raw) <= 20000 ? json_decode($raw,true) : null;
 if (!is_array($items) || !count($items) || count($items)>100) wp_die('Carrito incorrecto');
 wc_load_cart();
 $cart=WC()->cart;
 $old=$cart->get_cart_contents();
 $validated=[];
 foreach ($items as $i) {
  if (!is_array($i) || !isset($i['id'],$i['qty']) || !is_int($i['id']) || !is_int($i['qty']) || $i['qty']<1 || $i['qty']>99) wp_die('Cantidad o producto incorrecto');
  $p=wc_get_product($i['id']);
  if (!$p || !$p->is_purchasable() || !$p->is_in_stock()) wp_die('Producto no disponible');
  if ($p->is_type('variation')) $validated[]=[$p->get_parent_id(),$i['qty'],$p->get_id(),$p->get_variation_attributes()];
  elseif ($p->is_type('simple')) $validated[]=[$p->get_id(),$i['qty'],0,[]];
  else wp_die('Tipo de producto no compatible');
 }
 try {
  $cart->set_cart_contents([]);
  foreach ($validated as $v) {
   if (!apply_filters('woocommerce_add_to_cart_validation',true,$v[0],$v[1],$v[2],$v[3]) || !$cart->add_to_cart(...$v)) throw new Exception('Producto no disponible');
  }
  $cart->calculate_totals();
  WC()->session->set_customer_session_cookie(true);
  WC()->session->save_data();
 } catch (Throwable $e) {
  $cart->set_cart_contents($old);
  $cart->calculate_totals();
  wp_die('No se pudo transferir el carrito. Vuelve a la PWA y revisa los productos.');
 }
 wp_safe_redirect(wc_get_checkout_url(),303); exit;
});
