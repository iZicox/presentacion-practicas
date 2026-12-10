<?php

namespace LUC\ProductFilters;

defined('ABSPATH') || exit;

$selected_count = count($control['value']);

if (0 === $selected_count) {
    $summary_text = 'Todas';
} elseif (1 === $selected_count) {
    $summary_text = '1 seleccionada';
} else {
    $summary_text = $selected_count . ' seleccionadas';
}
?>

<fieldset
    class="luc-filter luc-dropdown"
    data-luc-dropdown
>

    <legend>
        <?php echo esc_html($control['label']); ?>
    </legend>

    <details class="luc-dropdown__details">

        <summary class="luc-dropdown__toggle">

            <span class="luc-dropdown__value">
                <?php echo esc_html($summary_text); ?>
            </span>

            <span
                class="luc-dropdown__icon"
                aria-hidden="true"
            ></span>

        </summary>

        <div class="luc-dropdown__options">

            <?php foreach ($control['options'] as $term) : ?>

                <label class="luc-checkbox__option">

                    <input
                        type="checkbox"
                        name="<?php echo esc_attr($control['param']); ?>[]"
                        value="<?php echo esc_attr($term->slug); ?>"
                        <?php
                        checked(
                            in_array(
                                $term->slug,
                                $control['value'],
                                true
                            )
                        );
                        ?>
                    >

                    <span>
                        <?php echo esc_html($term->name); ?>
                    </span>

                </label>

            <?php endforeach; ?>

        </div>

    </details>
</fieldset>
