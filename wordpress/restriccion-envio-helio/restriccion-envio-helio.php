
<?php
/**
 * Plugin Name: Restricción Envío Productos Hinchados con Helio
 * Description: Restringe el envío de productos que requieren recogida en tienda.
 * Version: 2.0
 * Author: El Cuquet
 */

if (!defined('ABSPATH')) {
    exit;
}

class RestriccionEnvioHelio {

    public function __construct() {
        add_action('plugins_loaded', array($this, 'init'));
    }

    public function init() {
        if (class_exists('WooCommerce')) {
            add_filter(
                'woocommerce_package_rates',
                array($this, 'restringir_envio'),
                9999,
                2
            );
        }
    }

    public function restringir_envio($rates, $package) {

        $carrito = WC()->cart;

        if (!$carrito) {
            return $rates;
        }

        $recogida_obligatoria = false;

        foreach ($carrito->get_cart() as $item) {

            if (empty($item['data'])) {
                continue;
            }

            $producto = $item['data'];

            // Detectar clase de envío.
            $clase = $producto->get_shipping_class();

            // Mantener compatibilidad con la categoría original.
            $es_helio = has_term(
                'hinchado-con-helio',
                'product_cat',
                $item['product_id']
            );

            if (
                $clase === 'productos-recogida-en-tienda'
                || $es_helio
            ) {
                $recogida_obligatoria = true;
                break;
            }
        }

        // Un producto restringido obliga a recoger
        // todo el pedido, incluso en carritos mixtos.
        if ($recogida_obligatoria) {

            return array_filter(
                $rates,
                function($rate) {
                    return $rate->method_id === 'local_pickup';
                }
            );
        }

        // Conservar las reglas comerciales originales.
        $zona = WC_Shipping_Zones::get_zone_matching_package($package);
        $zona_id = $zona->get_id();

        $total_carrito = $carrito->get_cart_contents_total();

        // Zona 5: Sant Cugat.
        if ($zona_id == 5) {

            if ($total_carrito >= 100) {
                return array_filter(
                    $rates,
                    function($rate) {
                        return in_array(
                            $rate->method_id,
                            array('local_pickup', 'free_shipping'),
                            true
                        );
                    }
                );
            }

            return array_filter(
                $rates,
                function($rate) {
                    return in_array(
                        $rate->method_id,
                        array('local_pickup', 'flat_rate'),
                        true
                    );
                }
            );
        }

        // Zona 4: Península Ibérica.
        if ($zona_id == 4 && $total_carrito >= 100) {

            return array_filter(
                $rates,
                function($rate) {
                    return in_array(
                        $rate->method_id,
                        array('local_pickup', 'free_shipping'),
                        true
                    );
                }
            );
        }

        return $rates;
    }
}

new RestriccionEnvioHelio();
