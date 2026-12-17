<?php

namespace LUC\ProductFilters;

defined('ABSPATH') || exit;
?>

<fieldset
    class="luc-filter luc-range"
    data-min="<?php echo esc_attr($control['min']); ?>"
    data-max="<?php echo esc_attr($control['max']); ?>"
    data-step="<?php echo esc_attr($control['step']); ?>"
    data-current-min="<?php echo esc_attr($control['current_min']); ?>"
    data-current-max="<?php echo esc_attr($control['current_max']); ?>"
>
    <legend>
        <?php echo esc_html($control['label']); ?>
    </legend>

    <div class="luc-range__slider"></div>

    <div class="luc-range__fields">

        <label class="luc-range__field">
            <span class="luc-range__field-label">
                Mínimo
            </span>

            <input
                type="number"
                class="luc-range__input luc-range__min"
                name="<?php echo esc_attr($control['params']['min']); ?>"
                value="<?php echo esc_attr($control['value']['min'] ?? ''); ?>"
                min="0"
                step="<?php echo esc_attr($control['step']); ?>"
                inputmode="numeric"
                placeholder="<?php echo esc_attr($control['min']); ?>"
            >
        </label>

        <span
            class="luc-range__field-separator"
            aria-hidden="true"
        >–</span>

        <label class="luc-range__field">
            <span class="luc-range__field-label">
                Máximo
            </span>

            <input
                type="number"
                class="luc-range__input luc-range__max"
                name="<?php echo esc_attr($control['params']['max']); ?>"
                value="<?php echo esc_attr($control['value']['max'] ?? ''); ?>"
                min="0"
                step="<?php echo esc_attr($control['step']); ?>"
                inputmode="numeric"
                placeholder="<?php echo esc_attr($control['max']); ?>"
            >
        </label>

    </div>
</fieldset>
