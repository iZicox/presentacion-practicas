/**
 * LUC Stock Privado
 *
 * Guarda en una cookie el producto desde el que el visitante pulsó
 * "Iniciar sesión". El servidor la lee después de autenticarse para
 * devolverlo al producto.
 *
 * Solo se ocupa del enlace de acceso. El enlace "Registrarse" no guarda
 * destino ni añade redirecciones.
 *
 * También lee el parámetro luc_stock_destino de la página de login,
 * pero solo cuando la URL incluye luc_stock_login=1. Así el destino se
 * conserva si el enlace se abre en otra pestaña y no se activa en
 * páginas ajenas al flujo.
 */
(function () {
    'use strict';

    var config = window.lucStockPrivado || {};
    var cookieName = config.cookieName || 'luc_stock_destino';
    var cookieMaxAge = parseInt(config.cookieMaxAge, 10) || 900;

    /**
     * Guarda una URL de destino en la cookie.
     *
     * Solo acepta URLs del mismo origen para evitar que la cookie
     * pueda llevar a un dominio externo.
     *
     * @param {string} destino URL de destino.
     */
    function guardarDestino(destino) {
        if (!destino) {
            return;
        }

        var url;

        try {
            url = new URL(destino, window.location.origin);
        } catch (error) {
            return;
        }

        if (url.origin !== window.location.origin) {
            return;
        }

        var cookie = cookieName + '=' + encodeURIComponent(url.href) +
            '; path=/; max-age=' + cookieMaxAge + '; SameSite=Lax';

        if ('https:' === window.location.protocol) {
            cookie += '; Secure';
        }

        document.cookie = cookie;
    }

    /**
     * Guarda el destino cuando se pulsa el enlace de inicio de sesión.
     *
     * @param {MouseEvent} event Evento de clic.
     */
    function guardarDesdeEnlace(event) {
        var objetivo = event.target;

        if (!objetivo || !objetivo.closest) {
            return;
        }

        var enlace = objetivo.closest('.luc-stock__enlace--login');

        if (!enlace) {
            return;
        }

        guardarDestino(enlace.getAttribute('data-luc-stock-destino'));
    }

    document.addEventListener('click', guardarDesdeEnlace);
    document.addEventListener('auxclick', guardarDesdeEnlace);

    /*
     * Al cargar la página de login, el enlace generado por el plugin
     * incluye luc_stock_destino y luc_stock_login=1. Leemos el destino
     * solo si está esa marca, para cubrir el caso de abrir el enlace en
     * otra pestaña sin afectar a otras páginas.
     */
    try {
        var parametros = new URLSearchParams(window.location.search);
        var destino = parametros.get('luc_stock_destino');

        if (destino && '1' === parametros.get('luc_stock_login')) {
            guardarDestino(destino);
        }
    } catch (error) {
        // Navegadores antiguos sin URLSearchParams: el clic ya guardó
        // la cookie en el caso normal.
    }
})();
