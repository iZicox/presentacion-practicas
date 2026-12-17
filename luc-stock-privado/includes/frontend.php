<?php

namespace LUC\StockPrivado;

defined('ABSPATH') || exit;

/**
 * Carga los estilos base del plugin y el JavaScript que recuerda el
 * producto de origen antes de ir a la página de acceso.
 *
 * Los estilos se pueden desactivar con el filtro luc_stock_cargar_css.
 * El JavaScript se puede desactivar con luc_stock_cargar_js.
 */
function enqueue_assets()
{
    if (apply_filters('luc_stock_cargar_css', true)) {
        wp_enqueue_style(
            'luc-stock-privado',
            LUC_SP_URL . 'assets/stock-privado.css',
            [],
            LUC_SP_VERSION
        );
    }

    /*
     * Script que pide el stock actual en cada carga. En las páginas de
     * producto se carga siempre; en el resto, lo encola el shortcode.
     */
    wp_register_script(
        'luc-stock-actualizar',
        LUC_SP_URL . 'assets/stock-actualizar.js',
        [],
        LUC_SP_VERSION,
        true
    );

    wp_localize_script(
        'luc-stock-actualizar',
        'lucStockActualizar',
        [
            'url'        => admin_url('admin-ajax.php'),
            'accion'     => ACCION_STOCK,
            'textoError' => 'Stock no disponible ahora',
        ]
    );

    if (is_product()) {
        wp_enqueue_script('luc-stock-actualizar');
    }

    if (! apply_filters('luc_stock_cargar_js', true)) {
        return;
    }

    /*
     * Este script se carga en todo el frontend porque también debe
     * ejecutarse en la página de login personalizada, no solo en la
     * página del producto.
     */
    wp_enqueue_script(
        'luc-stock-privado-js',
        LUC_SP_URL . 'assets/stock-privado.js',
        [],
        LUC_SP_VERSION,
        true
    );

    /*
     * Pasamos el nombre y la duración de la cookie para no duplicar
     * valores entre PHP y JavaScript.
     */
    wp_localize_script(
        'luc-stock-privado-js',
        'lucStockPrivado',
        [
            'cookieName'   => LUC_SP_COOKIE_DESTINO,
            'cookieMaxAge' => LUC_SP_DESTINO_TTL,
        ]
    );
}

/**
 * Renderiza el shortcode [luc_stock_privado].
 *
 * Atributos:
 * - id:              ID del producto. Por defecto, el producto actual.
 * - etiqueta:        Texto sobre el valor. Vacío para ocultarla.
 * - texto_invitado:  Mensaje mostrado a los visitantes sin sesión.
 * - enlace_login:    "si" muestra el enlace "Iniciar sesión".
 * - enlace_registro: "si" muestra el enlace "Registrarse".
 * - url_login:       URL personalizada para el enlace de inicio de sesión.
 * - url_registro:    URL personalizada para el enlace de registro.
 * - texto_login:     Texto del enlace de inicio de sesión.
 * - texto_registro:  Texto del enlace de registro.
 * - cantidad:        "si" muestra la cifra exacta; "no" solo el estado.
 * - icono:           Vacío (automático), "oculto" o HTML propio.
 */
function render_shortcode($atts = [])
{
    $atts = shortcode_atts(
        [
            'id'              => 0,
            'etiqueta'        => 'Disponibilidad',
            'texto_invitado'  => 'Inicia sesión o regístrate para ver stock disponible',
            'enlace_login'    => 'si',
            'enlace_registro' => 'si',
            'url_login'       => '',
            'url_registro'    => '',
            'texto_login'     => 'Iniciar sesión',
            'texto_registro'  => 'Registrarse',
            'cantidad'        => 'si',
            'icono'           => '',
        ],
        $atts,
        'luc_stock_privado'
    );

    $producto = producto_actual(absint($atts['id']));

    if (! $producto instanceof \WC_Product) {
        return '';
    }

    /*
     * El ID viaja en la petición del JavaScript, que no tiene el contexto
     * de la página para saber cuál es el producto actual.
     */
    $atts['id'] = $producto->get_id();

    wp_enqueue_script('luc-stock-actualizar');

    return envolver_actualizable(
        html_stock($atts, $producto, false),
        $atts,
        usuario_puede_ver($producto)
    );
}

/**
 * Indica si el usuario actual puede ver el stock del producto.
 */
function usuario_puede_ver(\WC_Product $producto)
{
    /*
     * Permite decidir quién puede ver el stock
     * (por ejemplo, limitarlo a un rol de cliente B2B).
     */
    return (bool) apply_filters(
        'luc_stock_usuario_puede_ver',
        is_user_logged_in(),
        $producto
    );
}

/**
 * Genera el HTML del stock para el usuario actual.
 *
 * Flujo:
 * 1. Decidir si el usuario tiene permiso para ver el stock.
 * 2. Calcular la cantidad y el estado (solo si $consultar es true).
 * 3. Preparar los textos y los enlaces del estado invitado.
 * 4. Renderizar templates/stock-privado.php.
 *
 * @param array       $atts      Atributos del shortcode.
 * @param \WC_Product $producto  Producto a consultar.
 * @param bool        $consultar true en la petición AJAX. Con false no se
 *                               consulta el stock y se pinta el estado
 *                               «cargando»: es el HTML que puede acabar
 *                               en la caché de página.
 * @return string
 */
function html_stock(array $atts, \WC_Product $producto, $consultar)
{
    $logueado = usuario_puede_ver($producto);

    /*
     * La cantidad solo se calcula para usuarios con permiso:
     * los visitantes nunca reciben el dato en el HTML.
     */
    $cantidad = null;

    if ($logueado && ! $consultar) {
        $estado = 'cargando';
    } else {
        if ($logueado) {
            $cantidad = cantidad_disponible($producto);
        }

        $estado = estado_stock($logueado, $producto, $cantidad);

        // Con cantidad="no" se muestra el estado, pero no la cifra.
        if ('con-cantidad' === $estado && ! atributo_es_si($atts['cantidad'])) {
            $estado = 'disponible';
        }
    }

    $clases = array_unique(
        apply_filters(
            'luc_stock_clases',
            [
                'luc-stock',
                'luc-stock--' . ($logueado ? 'logueado' : 'invitado'),
                'luc-stock--' . $estado,
            ],
            $logueado,
            $producto
        )
    );

    $etiqueta = trim(
        (string) apply_filters('luc_stock_etiqueta', $atts['etiqueta'], $producto)
    );

    $icono = icono_shortcode($atts['icono'], $logueado);

    /*
     * Variables que consume templates/stock-privado.php.
     *
     * Se inicializan siempre, tanto para visitantes como para usuarios
     * con sesión, para que la plantilla nunca reciba variables sin
     * definir y pueda comprobar los enlaces con null.
     */
    $producto_id = $producto->get_id();
    $destino = '';
    $texto_invitado = '';
    $texto_login = '';
    $texto_registro = '';
    $url_login = null;
    $url_registro = null;
    $unidad_texto = '';
    $texto_estado = '';

    if ($logueado) {
        if ('con-cantidad' === $estado) {
            $unidad_texto = 1 === (int) $cantidad
                ? 'unidad disponible'
                : 'unidades disponibles';
        } else {
            $texto_estado = texto_por_estado($estado, $producto);
        }
    } else {
        /*
         * Mensaje principal que ve el visitante antes de los enlaces.
         */
        $texto_invitado = (string) apply_filters(
            'luc_stock_texto_invitado',
            $atts['texto_invitado'],
            $producto
        );

        /*
         * URL de vuelta después de iniciar sesión. Solo el enlace de
         * acceso conserva este destino; el enlace de registro sigue su
         * flujo normal.
         * Si el producto no tiene permalink, usamos la portada.
         */
        $destino = get_permalink($producto_id);
        $destino = $destino ? $destino : home_url('/');

        /*
         * Enlace de inicio de sesión.
         *
         * obtener_url_login() usa wp_login_url() o la URL personalizada
         * indicada en url_login. En ambos casos añade el producto actual
         * como destino. Además del redirect_to estándar, el plugin guarda
         * el destino en una cookie para que funcione también con páginas
         * de login personalizadas que no lean ese parámetro.
         */
        if (atributo_es_si($atts['enlace_login'])) {
            $url_login_personalizada = trim((string) $atts['url_login']);

            $url_login = obtener_url_login(
                $destino,
                $url_login_personalizada,
                $producto
            );

            $texto_login = (string) apply_filters(
                'luc_stock_texto_login',
                $atts['texto_login'],
                $producto
            );
        }

        /*
         * Enlace de registro.
         *
         * Se genera si el atributo enlace_registro está activo o si se
         * ha indicado una URL personalizada en url_registro. La función
         * obtener_url_registro() decide entre la página Mi cuenta de
         * WooCommerce, el registro nativo de WordPress o la URL
         * personalizada.
         */
        $url_registro_personalizada = trim((string) $atts['url_registro']);

        if (
            atributo_es_si($atts['enlace_registro'])
            || '' !== $url_registro_personalizada
        ) {
            $url_registro = obtener_url_registro(
                $url_registro_personalizada
            );

            /*
             * Solo preparamos el texto si hay una URL válida. Si el
             * registro está desactivado, la plantilla ocultará el enlace.
             */
            if (null !== $url_registro) {
                $texto_registro = (string) apply_filters(
                    'luc_stock_texto_registro',
                    $atts['texto_registro'],
                    $producto
                );
            }
        }
    }

    ob_start();

    include LUC_SP_PATH . 'templates/stock-privado.php';

    /**
     * Permite reemplazar por completo el HTML generado.
     */
    return apply_filters(
        'luc_stock_html',
        ob_get_clean(),
        $atts,
        $producto,
        $logueado,
        $estado
    );
}

/**
 * Devuelve la URL del formulario de inicio de sesión.
 *
 * Por defecto usa wp_login_url(), que respeta el filtro login_url y,
 * por tanto, también funciona con plugins que sustituyen la página de
 * acceso. Si se indica url_login, se usa esa URL personalizada.
 *
 * En ambos casos se añaden tres parámetros:
 * 1. redirect_to:      parámetro estándar que entiende wp-login.php y
 *                      muchos formularios de acceso personalizados.
 * 2. luc_stock_destino: lo lee assets/stock-privado.js en la página de
 *                      login para guardar el producto de origen en una
 *                      cookie, incluso si el formulario ignora
 *                      redirect_to.
 * 3. luc_stock_login:  marca que la visita viene del enlace de acceso
 *                      del producto. El JavaScript solo guarda el
 *                      destino si encuentra esta marca, para no
 *                      reaccionar a otros enlaces ni a páginas que
 *                      reciban luc_stock_destino por casualidad.
 *
 * @param string          $destino       URL a la que volver tras el login.
 * @param string          $personalizada URL indicada en el shortcode.
 * @param \WC_Product|null $producto      Producto actual.
 * @return string
 */
function obtener_url_login($destino, $personalizada = '', $producto = null)
{
    $personalizada = trim((string) $personalizada);

    $url = '' !== $personalizada ? $personalizada : wp_login_url($destino);

    if ('' !== $destino) {
        $url = add_query_arg(
            [
                'redirect_to'       => $destino,
                'luc_stock_destino' => $destino,
                'luc_stock_login'   => '1',
            ],
            $url
        );
    }

    /**
     * Permite cambiar la URL final del enlace de acceso.
     *
     * @param string          $url       URL final.
     * @param string          $destino   URL de vuelta.
     * @param \WC_Product|null $producto Producto actual.
     */
    return (string) apply_filters(
        'luc_stock_url_login',
        $url,
        $destino,
        $producto
    );
}

/**
 * Devuelve la URL del formulario de registro.
 *
 * Orden de prioridad:
 * 1. URL personalizada indicada en el atributo url_registro.
 * 2. Página "Mi cuenta" de WooCommerce, si el registro está activado
 *    en WooCommerce → Ajustes → Cuentas y privacidad.
 * 3. Registro nativo de WordPress, si "Cualquiera puede registrarse"
 *    está activo en Ajustes → Generales.
 * 4. null: no hay un registro disponible. En ese caso la plantilla
 *    oculta el enlace para no enviar al visitante a una página sin
 *    formulario de registro.
 *
 * El enlace de registro no guarda el producto de origen ni añade
 * parámetros de vuelta: solo el enlace de inicio de sesión conserva el
 * destino. El registro sigue el flujo normal de WooCommerce o de
 * WordPress.
 *
 * @param string $personalizada URL indicada en el shortcode.
 * @return string|null
 */
function obtener_url_registro($personalizada = '')
{
    $personalizada = trim((string) $personalizada);
    $url = null;

    if ('' !== $personalizada) {
        $url = $personalizada;
    }

    /*
     * WooCommerce muestra el formulario de registro dentro de la página
     * "Mi cuenta" cuando esta opción está activada. No existe una URL
     * de registro separada, así que enlazamos a esa página.
     */
    if (
        null === $url
        && 'yes' === get_option('woocommerce_enable_myaccount_registration')
    ) {
        $cuenta = wc_get_page_permalink('myaccount');

        if ($cuenta) {
            $url = $cuenta;
        }
    }

    /*
     * Registro nativo de WordPress. No añadimos redirect_to: el enlace
     * de registro no forma parte del flujo de vuelta al producto.
     */
    if (null === $url && get_option('users_can_register')) {
        $url = wp_registration_url();
    }

    return $url;
}

/**
 * Resuelve el atributo icono: automático, oculto o HTML propio.
 */
function icono_shortcode($icono, $logueado)
{
    $icono = trim((string) $icono);

    if ('oculto' === strtolower($icono)) {
        return '';
    }

    if ('' === $icono) {
        return icono_por_defecto($logueado);
    }

    return wp_kses_post($icono);
}

/**
 * Comprueba si un valor de atributo equivale a "sí".
 */
function atributo_es_si($valor)
{
    return in_array(
        strtolower(trim((string) $valor)),
        ['si', 'sí', 'yes', 'true', '1', 'on'],
        true
    );
}
