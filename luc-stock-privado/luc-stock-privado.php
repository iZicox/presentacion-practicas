<?php
/**
 * Plugin Name: LUC Stock Privado
 * Description: Muestra el inventario disponible de un producto solo a usuarios con sesión iniciada. A los visitantes les muestra un aviso con enlaces para iniciar sesión o registrarse y, después de iniciar sesión desde el producto, los devuelve al producto. Se inserta en la página de producto con el shortcode [luc_stock_privado]. La estructura base del HTML se comparte en ambos casos, con clases modificadoras para aplicar CSS personalizado (por ejemplo, desde Elementor Pro).
 * Version: 1.4.0
 * Requires PHP: 7.4
 * Author: Leds Universal Components
 */

namespace LUC\StockPrivado;

defined('ABSPATH') || exit;

define('LUC_SP_PATH', plugin_dir_path(__FILE__));
define('LUC_SP_URL', plugin_dir_url(__FILE__));
define('LUC_SP_VERSION', '1.4.0');

/*
 * API del sistema de inventario. Al final se añade el SKU del producto.
 * Se puede cambiar en wp-config.php (por ejemplo, para pruebas en local).
 * El token se define allí como LUC_SP_API_TOKEN. Ver includes/fuente-api.php.
 */
defined('LUC_SP_API_URL') || define(
    'LUC_SP_API_URL',
    'https://backend-sistema-inventario.lifud-iberia.workers.dev/api/wordpress/stock/sku/'
);

/*
 * Datos del flujo de vuelta después del login:
 * - LUC_SP_COOKIE_DESTINO: cookie que guarda el producto de origen.
 * - LUC_SP_DESTINO_TTL: duración de esa cookie (15 minutos). Solo se
 *   escribe al pulsar el enlace de acceso del producto, así que una
 *   duración corta evita redirecciones en logins ajenos a ese clic.
 * - LUC_SP_DESTINO_PENDIENTE_TTL: duración del transient que usan los
 *   hooks de WordPress para redirigir después de autenticarse.
 */
define('LUC_SP_COOKIE_DESTINO', 'luc_stock_destino');
define('LUC_SP_DESTINO_TTL', 15 * MINUTE_IN_SECONDS);
define('LUC_SP_DESTINO_PENDIENTE_TTL', 5 * MINUTE_IN_SECONDS);

/*
 * Archivos del plugin:
 * - stock.php:    consulta de producto, cantidad disponible y estados.
 * - icons.php:    iconos SVG que acompañan al mensaje.
 * - frontend.php: shortcode, enlaces de acceso/registro y estilos.
 * - actualizar.php: petición que trae el stock actual sin pasar por caché.
 * - fuente-api.php: consulta del stock a la API de inventario.
 * - auth.php:     guarda el producto de origen y redirige tras el login.
 */
require_once LUC_SP_PATH . 'includes/stock.php';
require_once LUC_SP_PATH . 'includes/icons.php';
require_once LUC_SP_PATH . 'includes/frontend.php';
require_once LUC_SP_PATH . 'includes/actualizar.php';
require_once LUC_SP_PATH . 'includes/auth.php';
require_once LUC_SP_PATH . 'includes/fuente-api.php';

add_action('plugins_loaded', __NAMESPACE__ . '\\boot');

/**
 * Arranca el plugin cuando WordPress ya ha cargado el resto de plugins.
 *
 * Se engancha a plugins_loaded para poder comprobar si WooCommerce está
 * activo antes de registrar el shortcode, los assets y los hooks de
 * autenticación. Si WooCommerce no está activo, el plugin no hace nada y
 * no genera errores.
 */
function boot()
{
    if (! class_exists('WooCommerce')) {
        return;
    }

    /*
     * Carga los estilos y el JavaScript del plugin en el frontend.
     * enqueue_assets() comprueba los filtros luc_stock_cargar_css y
     * luc_stock_cargar_js.
     */
    add_action(
        'wp_enqueue_scripts',
        __NAMESPACE__ . '\\enqueue_assets'
    );

    /*
     * Registra [luc_stock_privado], el shortcode que pinta el stock
     * o el aviso con los enlaces de acceso y registro.
     */
    add_shortcode(
        'luc_stock_privado',
        __NAMESPACE__ . '\\render_shortcode'
    );

    /*
     * Petición que hace el JavaScript en cada carga para traer el stock
     * actual, con sesión y sin sesión. Ver includes/actualizar.php.
     */
    add_action('wp_ajax_' . ACCION_STOCK, __NAMESPACE__ . '\\responder_stock');
    add_action('wp_ajax_nopriv_' . ACCION_STOCK, __NAMESPACE__ . '\\responder_stock');

    // El stock sale de la API de inventario. Ver includes/fuente-api.php.
    add_filter('luc_stock_cantidad', __NAMESPACE__ . '\\cantidad_desde_api', 10, 2);
    add_filter('luc_stock_estado', __NAMESPACE__ . '\\estado_desde_api', 10, 4);

    /*
     * Flujo de vuelta al producto después de iniciar sesión:
     *
     * Solo se activa si el visitante pulsó el enlace de acceso del
     * shortcode, porque ese clic es el único que escribe la cookie con
     * el producto de origen. Los logins iniciados en otras páginas no
     * tienen cookie y no se redirigen.
     *
     * 1. set_auth_cookie guarda el destino en un transient del usuario.
     *    Cubre wp_signon() y los formularios que llaman a
     *    wp_set_auth_cookie() directamente.
     * 2. login_redirect lo usa en wp-login.php y formularios que
     *    aplican ese filtro.
     * 3. template_redirect y current_screen cubren los formularios
     *    personalizados que no aplican login_redirect.
     */
    add_action(
        'set_auth_cookie',
        __NAMESPACE__ . '\\guardar_destino_auth_cookie',
        10,
        4
    );

    /*
     * El registro no debe devolver al producto. Si el visitante había
     * pulsado antes el enlace de acceso, borramos el destino al crear
     * la cuenta para que el auto-login del registro no lo redirija.
     */
    add_action(
        'user_register',
        __NAMESPACE__ . '\\borrar_destino_registro'
    );

    add_filter(
        'login_redirect',
        __NAMESPACE__ . '\\filtrar_login_redirect',
        99,
        3
    );

    add_action(
        'template_redirect',
        __NAMESPACE__ . '\\redirigir_destino_pendiente',
        99
    );

    add_action(
        'current_screen',
        __NAMESPACE__ . '\\redirigir_destino_pendiente_admin',
        1,
        0
    );
}
