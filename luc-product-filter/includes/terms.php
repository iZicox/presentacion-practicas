<?php

namespace LUC\ProductFilters;

defined('ABSPATH') || exit;

/**
 * Cache local a esta petición.
 */
function attribute_terms($taxonomy, $hide_empty = true)
{
    static $cache = [];

    $key = $taxonomy . ':' . (int) $hide_empty;

    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    if (! taxonomy_exists($taxonomy)) {
        $cache[$key] = [];
        return [];
    }

    $terms = get_terms([
        'taxonomy'   => $taxonomy,
        'hide_empty' => $hide_empty,
        'orderby'    => 'name',
        'order'      => 'ASC',
    ]);

    $cache[$key] = is_wp_error($terms) ? [] : $terms;

    return $cache[$key];
}

/**
 * Convierte un texto de entero no negativo.
 */
function nonnegative_integer($value)
{
    if (! is_scalar($value)) {
        return null;
    }

    $value = trim((string) $value);

    if ('' === $value || ! ctype_digit($value)) {
        return null;
    }

    // Normalizar ceros iniciales antes de validar el rango de PHP.
    $value = ltrim($value, '0');
    $value = '' === $value ? '0' : $value;

    $number = filter_var(
        $value,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 0]]
    );

    return false === $number ? null : $number;
}

/**
 * Se usan todos los términos para que los límites y la consulta
 * compartan el mismo conjunto de valores.
 */
function numeric_terms($taxonomy)
{
    $result = [];

    foreach (attribute_terms($taxonomy, false) as $term) {
        $number = nonnegative_integer($term->name);

        if (null === $number) {
            continue;
        }

        $result[] = [
            'term_id' => (int) $term->term_id,
            'value'   => $number,
        ];
    }

    return $result;
}

/**
 * Alcance de la página actual cuando es una taxonomía de producto
 * (categoría, etiqueta o atributo). En la tienda completa devuelve null.
 */
function current_archive_scope()
{
    if (! is_product_taxonomy()) {
        return null;
    }

    $term = get_queried_object();

    if (! $term instanceof \WP_Term) {
        return null;
    }

    return [
        'taxonomy' => $term->taxonomy,
        'term_id'  => (int) $term->term_id,
    ];
}

/**
 * IDs de los productos publicados y visibles en el catálogo que
 * pertenecen al alcance, incluidas sus subcategorías.
 */
function product_ids_in_scope(array $scope)
{
    static $cache = [];

    $key = $scope['taxonomy'] . ':' . $scope['term_id'];

    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }

    $query = new \WP_Query([
        'post_type'      => 'product',
        'post_status'    => 'publish',
        'fields'         => 'ids',
        'posts_per_page' => -1,
        'no_found_rows'  => true,
        'tax_query'      => [
            [
                'taxonomy'         => $scope['taxonomy'],
                'field'            => 'term_id',
                'terms'            => [$scope['term_id']],
                'include_children' => true,
            ],
            [
                'taxonomy' => 'product_visibility',
                'field'    => 'slug',
                'terms'    => ['exclude-from-catalog'],
                'operator' => 'NOT IN',
            ],
        ],
    ]);

    $cache[$key] = array_map('intval', $query->posts);

    return $cache[$key];
}

/**
 * Deja solo los términos numéricos asignados a algún producto del alcance.
 */
function terms_used_in_scope(array $terms, $taxonomy, array $scope)
{
    $product_ids = product_ids_in_scope($scope);

    if (empty($product_ids)) {
        return [];
    }

    $used = wp_get_object_terms(
        $product_ids,
        $taxonomy,
        ['fields' => 'ids']
    );

    if (is_wp_error($used)) {
        return [];
    }

    $used = array_flip(array_map('intval', $used));
    $result = [];

    foreach ($terms as $term) {
        if (isset($used[$term['term_id']])) {
            $result[] = $term;
        }
    }

    return $result;
}

/**
 * Mínimo y máximo del rango. Con alcance (una categoría), solo cuentan
 * los valores que tienen productos dentro de esa categoría; así el
 * filtro no ofrece potencias que la página no puede mostrar.
 */
function range_bounds($taxonomy, $scope = null)
{
    $terms = numeric_terms($taxonomy);

    if (null !== $scope) {
        $terms = terms_used_in_scope($terms, $taxonomy, $scope);
    }

    if (empty($terms)) {
        return null;
    }

    $values = array_column($terms, 'value');

    return [
        'min' => min($values),
        'max' => max($values),
    ];
}