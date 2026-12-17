/**
 * LUC Stock Privado: pide el stock actual en cada carga de página.
 *
 * El HTML de la página puede venir de una caché, así que no incluye la
 * cifra. Aquí se consulta a admin-ajax.php, que no se cachea, y se
 * sustituye el contenido por la respuesta.
 */
(function () {
    'use strict';

    var config = window.lucStockActualizar;

    if (!config || !window.fetch) {
        return;
    }

    /**
     * Si la consulta falla, cambia «Consultando stock…» por un aviso.
     * Nunca se deja una cifra que pueda no ser la actual.
     */
    function mostrarError(contenedor) {
        var estado = contenedor.querySelector('.luc-stock__estado');

        if (contenedor.hasAttribute('data-luc-stock-cargando') && estado) {
            estado.textContent = config.textoError;
        }
    }

    function actualizar(contenedor) {
        var cuerpo = new URLSearchParams();

        cuerpo.set('action', config.accion);
        cuerpo.set('datos', contenedor.getAttribute('data-luc-stock-datos'));
        cuerpo.set('firma', contenedor.getAttribute('data-luc-stock-firma'));

        fetch(config.url, {
            method: 'POST',
            body: cuerpo,
            credentials: 'same-origin',
            cache: 'no-store'
        }).then(function (respuesta) {
            if (!respuesta.ok) {
                throw new Error('HTTP ' + respuesta.status);
            }

            return respuesta.json();
        }).then(function (respuesta) {
            contenedor.innerHTML = respuesta.data.html;
            contenedor.removeAttribute('data-luc-stock-cargando');
        }).catch(function () {
            mostrarError(contenedor);
        });
    }

    function actualizarTodos() {
        document
            .querySelectorAll('[data-luc-stock-datos]')
            .forEach(actualizar);
    }

    if ('loading' === document.readyState) {
        document.addEventListener('DOMContentLoaded', actualizarTodos);
    } else {
        actualizarTodos();
    }

    // Al volver con el botón Atrás, el navegador restaura la página sin
    // recargarla: se vuelve a consultar.
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) {
            actualizarTodos();
        }
    });
})();
