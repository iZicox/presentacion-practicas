<?php

namespace LUC\StockPrivado;

defined('ABSPATH') || exit;

/**
 * Guarda el destino cuando WordPress crea la cookie de autenticación.
 *
 * La cookie del producto la escribe assets/stock-privado.js únicamente
 * al pulsar el enlace de acceso del shortcode. Aquí la convertimos en
 * un transient asociado al usuario para que el destino esté disponible
 * justo después de autenticarse, incluso si la página de login
 * personalizada no usa el parámetro redirect_to.
 *
 * Engancharse a set_auth_cookie cubre tanto wp_signon() como los
 * formularios de login que llaman a wp_set_auth_cookie() directamente.
 * No se activa en logins iniciados fuera del enlace del producto,
 * porque en esos casos no existe la cookie de destino.
 *
 * @param string $auth_cookie Cookie de autenticación.
 * @param int    $expire      Marca de tiempo de expiración.
 * @param int    $expiration  Duración de la cookie.
 * @param int    $user_id     ID del usuario autenticado.
 */
function guardar_destino_auth_cookie($auth_cookie, $expire, $expiration, $user_id)
{
    $user_id = absint($user_id);
    $destino = obtener_destino_cookie();

    if (! $user_id || '' === $destino) {
        return;
    }

    set_transient(
        clave_destino_pendiente($user_id),
        $destino,
        LUC_SP_DESTINO_PENDIENTE_TTL
    );

    borrar_cookie_destino();
}

/**
 * Elimina el destino pendiente cuando se crea una cuenta.
 *
 * El registro no forma parte del flujo de vuelta al producto: solo el
 * enlace de inicio de sesión lo activa. Si el visitante había pulsado
 * antes el enlace de acceso y luego se registra, este hook evita que el
 * auto-login del registro lo devuelva al producto.
 *
 * @param int $user_id ID del usuario recién creado.
 */
function borrar_destino_registro($user_id)
{
    $user_id = absint($user_id);

    borrar_cookie_destino();

    if ($user_id) {
        delete_transient(clave_destino_pendiente($user_id));
    }
}

/**
 * Recupera y elimina el destino pendiente de un usuario.
 *
 * @param int $user_id ID del usuario.
 * @return string URL de destino o cadena vacía.
 */
function obtener_y_borrar_destino_pendiente($user_id)
{
    $clave = clave_destino_pendiente($user_id);
    $destino = get_transient($clave);

    if (! is_string($destino) || '' === $destino) {
        return '';
    }

    delete_transient($clave);
    borrar_cookie_destino();

    $destino = wp_validate_redirect($destino, '');

    return $destino ? $destino : '';
}

/**
 * Clave del transient que guarda el destino pendiente.
 *
 * @param int $user_id ID del usuario.
 * @return string
 */
function clave_destino_pendiente($user_id)
{
    return 'luc_stock_destino_' . absint($user_id);
}

/**
 * Lee y valida la cookie con el producto de origen.
 *
 * @return string URL de destino o cadena vacía.
 */
function obtener_destino_cookie()
{
    if (
        empty($_COOKIE[LUC_SP_COOKIE_DESTINO])
        || ! is_string($_COOKIE[LUC_SP_COOKIE_DESTINO])
    ) {
        return '';
    }

    $destino = wp_unslash($_COOKIE[LUC_SP_COOKIE_DESTINO]);
    $destino = esc_url_raw($destino);
    $destino = wp_validate_redirect($destino, '');

    return $destino ? $destino : '';
}

/**
 * Borra la cookie de destino.
 *
 * El JavaScript la crea con path=/. Por eso aquí usamos el mismo path
 * y dejamos el dominio vacío, que corresponde a una cookie de host.
 */
function borrar_cookie_destino()
{
    if (headers_sent()) {
        return;
    }

    setcookie(
        LUC_SP_COOKIE_DESTINO,
        '',
        [
            'expires'  => time() - HOUR_IN_SECONDS,
            'path'     => '/',
            'domain'   => '',
            'secure'   => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]
    );
}

/**
 * Redirige al producto después del login.
 *
 * wp-login.php y los formularios que aplican el filtro login_redirect
 * usan esta vía. Si el formulario personalizado no aplica el filtro,
 * template_redirect o current_screen recogen el destino pendiente.
 *
 * @param string         $redirect_to           Destino calculado por WordPress.
 * @param string         $requested_redirect_to Destino solicitado.
 * @param \WP_User|mixed $user                  Usuario autenticado.
 * @return string
 */
function filtrar_login_redirect($redirect_to, $requested_redirect_to, $user)
{
    if (! $user instanceof \WP_User) {
        return $redirect_to;
    }

    $destino = obtener_y_borrar_destino_pendiente($user->ID);

    if ('' === $destino) {
        return $redirect_to;
    }

    return $destino;
}

/**
 * Redirige al producto en la primera carga de página después del login.
 *
 * Cubre los formularios personalizados que no aplican login_redirect
 * (por ejemplo, el formulario de Mi cuenta de WooCommerce).
 */
function redirigir_destino_pendiente()
{
    /*
     * No interferimos con peticiones AJAX o REST: el formulario de
     * login puede usarlas y necesita recibir su respuesta normal.
     */
    if (
        wp_doing_ajax()
        || (defined('REST_REQUEST') && REST_REQUEST)
        || is_favicon()
        || is_feed()
        || is_robots()
    ) {
        return;
    }

    if (! is_user_logged_in()) {
        return;
    }

    $destino = obtener_y_borrar_destino_pendiente(get_current_user_id());

    if ('' === $destino) {
        return;
    }

    /*
     * Si el formulario ya nos dejó en el producto, no hacemos una
     * segunda redirección a la misma URL.
     */
    $actual = home_url(
        isset($GLOBALS['wp']->request) ? $GLOBALS['wp']->request : ''
    );

    if (untrailingslashit($actual) === untrailingslashit($destino)) {
        return;
    }

    wp_safe_redirect($destino);
    exit;
}

/**
 * Redirige al producto si un formulario personalizado manda al usuario
 * al escritorio después de iniciar sesión.
 *
 * current_screen solo se ejecuta en pantallas de administración reales,
 * no en admin-ajax.php ni en admin-post.php.
 */
function redirigir_destino_pendiente_admin()
{
    /*
     * current_screen no debería ejecutarse en AJAX ni en REST, pero
     * lo comprobamos por si otro plugin fuerza la pantalla actual.
     */
    if (
        wp_doing_ajax()
        || (defined('REST_REQUEST') && REST_REQUEST)
    ) {
        return;
    }

    if (! is_user_logged_in()) {
        return;
    }

    $destino = obtener_y_borrar_destino_pendiente(get_current_user_id());

    if ('' === $destino) {
        return;
    }

    wp_safe_redirect($destino);
    exit;
}
