<?php

namespace LUC\StockPrivado;

defined('ABSPATH') || exit;

/*
 * Fuente del stock: el campo "total" de la API del sistema de inventario,
 * consultada con el SKU del producto en WooCommerce.
 *
 * El token NO se escribe en el plugin. Se define en wp-config.php:
 *     define('LUC_SP_API_TOKEN', '...');
 *
 * La consulta se hace desde el servidor, así que el token nunca llega al
 * navegador. No se cachea: cada consulta trae el stock actual.
 */

/**
 * Sustituye la cantidad de WooCommerce por la de la API.
 *
 * En productos variables se suman las variaciones, cada una con su SKU.
 * Si falla alguna consulta se devuelve null (estado «sin datos»): es mejor
 * no dar cifra que dar una incompleta o confundir un error con «agotado».
 *
 * @param int|null    $cantidad Cantidad de WooCommerce (no se usa).
 * @param \WC_Product $producto Producto consultado.
 * @return int|null
 */
function cantidad_desde_api($cantidad, $producto)
{
    $skus = skus_producto($producto);

    if (! $skus) {
        registrar_error_api('El producto ' . $producto->get_id() . ' no tiene SKU.');

        return null;
    }

    $total = 0;

    foreach ($skus as $sku) {
        $stock = consultar_stock_sku($sku);

        if (null === $stock) {
            return null;
        }

        $total += $stock;
    }

    return $total;
}

/**
 * SKU que hay que consultar para un producto, sin repetidos.
 *
 * @return string[]
 */
function skus_producto(\WC_Product $producto)
{
    $skus = [];

    if ($producto->is_type('variable')) {
        foreach ($producto->get_children() as $variacion_id) {
            $variacion = wc_get_product($variacion_id);

            // Una variación sin SKU propio hereda el del producto padre.
            if ($variacion instanceof \WC_Product) {
                $skus[] = trim((string) $variacion->get_sku());
            }
        }
    } else {
        $skus[] = trim((string) $producto->get_sku());
    }

    return array_values(array_unique(array_filter($skus, 'strlen')));
}

/**
 * Pide a la API el stock total de un SKU.
 *
 * @param string $sku SKU del producto.
 * @return int|null Stock, o null si la API no da un dato válido.
 */
function consultar_stock_sku($sku)
{
    if (! defined('LUC_SP_API_TOKEN') || '' === trim((string) LUC_SP_API_TOKEN)) {
        registrar_error_api('Falta definir LUC_SP_API_TOKEN en wp-config.php.');

        return null;
    }

    $respuesta = wp_remote_get(
        LUC_SP_API_URL . rawurlencode($sku),
        [
            'timeout'     => 5,
            // Sin redirecciones, para no enviar el token a otra dirección.
            'redirection' => 0,
            'headers'     => [
                'Authorization' => 'Bearer ' . trim((string) LUC_SP_API_TOKEN),
                'Accept'        => 'application/json',
            ],
        ]
    );

    if (is_wp_error($respuesta)) {
        registrar_error_api("SKU {$sku}: " . $respuesta->get_error_message());

        return null;
    }

    $codigo = (int) wp_remote_retrieve_response_code($respuesta);

    if (200 !== $codigo) {
        registrar_error_api("SKU {$sku}: la API respondió HTTP {$codigo}.");

        return null;
    }

    $datos = json_decode(wp_remote_retrieve_body($respuesta), true);

    if (! is_array($datos) || ! is_numeric($datos['total'] ?? null)) {
        registrar_error_api("SKU {$sku}: la respuesta no trae un \"total\" numérico.");

        return null;
    }

    return (int) $datos['total'];
}

/**
 * Decide el estado solo a partir de la cantidad de la API:
 * más de 0 → «con-cantidad»; 0 o menos → «agotado»; sin dato → «sin-datos».
 *
 * @param string      $estado   Estado calculado con WooCommerce.
 * @param bool        $logueado Si el usuario puede ver el stock.
 * @param \WC_Product $producto Producto consultado.
 * @param int|null    $cantidad Cantidad devuelta por la API, o null.
 * @return string
 */
function estado_desde_api($estado, $logueado, $producto, $cantidad)
{
    if (! $logueado) {
        return $estado;
    }

    if (null === $cantidad) {
        return 'sin-datos';
    }

    return (int) $cantidad > 0 ? 'con-cantidad' : 'agotado';
}

/**
 * Anota el fallo en WooCommerce → Estado → Registros. Nunca incluye el token.
 */
function registrar_error_api($mensaje)
{
    wc_get_logger()->error($mensaje, ['source' => 'luc-stock-privado']);
}
