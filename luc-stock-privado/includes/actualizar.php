<?php

namespace LUC\StockPrivado;

defined('ABSPATH') || exit;

/*
 * Stock siempre actualizado, aunque la página esté en caché.
 *
 * El HTML de la página no lleva la cifra: el shortcode pinta un contenedor
 * y assets/stock-actualizar.js pide el stock a admin-ajax.php en cada
 * carga. Esa petición es POST y WordPress la responde con cabeceras
 * no-cache, así que no pasa por la caché de página, del CDN ni del navegador.
 *
 * La respuesta se genera para el usuario que hace la petición. Por eso
 * también se corrige si la caché sirve a un usuario con sesión la versión
 * de visitante, o al revés.
 */
const ACCION_STOCK = 'luc_stock_privado';

/**
 * Envuelve el HTML del shortcode con los datos que necesita el JavaScript.
 *
 * Los atributos viajan firmados para que nadie pueda cambiarlos (por
 * ejemplo, para ver la cifra cuando el shortcode usa cantidad="no"). No se
 * usa un nonce porque caduca y dejaría de valer en páginas cacheadas.
 *
 * @param string $html     HTML inicial, sin cifra de stock.
 * @param array  $atts     Atributos del shortcode.
 * @param bool   $cargando Si el HTML inicial es el aviso de carga.
 * @return string
 */
function envolver_actualizable($html, array $atts, $cargando)
{
    $datos = base64_encode((string) wp_json_encode($atts));

    return sprintf(
        '<div class="luc-stock-actualizable" style="display:contents" aria-live="polite" data-luc-stock-datos="%s" data-luc-stock-firma="%s"%s>%s</div>',
        esc_attr($datos),
        esc_attr(firmar_datos($datos)),
        $cargando ? ' data-luc-stock-cargando' : '',
        $html
    );
}

/**
 * Firma los atributos con las claves secretas de WordPress.
 */
function firmar_datos($datos)
{
    return wp_hash(ACCION_STOCK . '|' . $datos);
}

/**
 * Responde a la petición del JavaScript con el stock recién consultado.
 */
function responder_stock()
{
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Solo lectura y con firma propia.
    $datos = isset($_POST['datos']) && is_string($_POST['datos'])
        ? wp_unslash($_POST['datos'])
        : '';
    $firma = isset($_POST['firma']) && is_string($_POST['firma'])
        ? wp_unslash($_POST['firma'])
        : '';
    // phpcs:enable

    if ('' === $datos || ! hash_equals(firmar_datos($datos), $firma)) {
        wp_send_json_error(null, 403);
    }

    $atts = json_decode((string) base64_decode($datos), true);
    $producto = is_array($atts)
        ? producto_actual(absint($atts['id'] ?? 0))
        : null;

    if (! $producto instanceof \WC_Product) {
        wp_send_json_error(null, 404);
    }

    wp_send_json_success(['html' => html_stock($atts, $producto, true)]);
}
