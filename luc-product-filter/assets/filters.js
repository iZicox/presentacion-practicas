jQuery(function ($) {
    $('.luc-range').each(function () {
        const $control = $(this);
        const $slider = $control.find('.luc-range__slider');

        const $minInput = $control.find('.luc-range__min');
        const $maxInput = $control.find('.luc-range__max');

        const rangeMin = Number($control.attr('data-min'));
        const rangeMax = Number($control.attr('data-max'));
        const step = Number($control.attr('data-step'));

        const currentMin = Number(
            $control.attr('data-current-min')
        );

        const currentMax = Number(
            $control.attr('data-current-max')
        );

        if (
            typeof $.fn.slider !== 'function'
            || rangeMin === rangeMax
        ) {
            return;
        }

        function setInput(index, value) {
            const $input = index === 0 ? $minInput : $maxInput;

            $input.val(value);
        }

        /*
         * Ajusta un valor a los límites del slider y evita
         * que los dos handles se crucen.
         */
        function clampValue(index, value) {
            const values = $slider.slider('values');

            let result = Math.min(Math.max(value, rangeMin), rangeMax);

            if (index === 0) {
                result = Math.min(result, values[1]);
            } else {
                result = Math.max(result, values[0]);
            }

            return result;
        }

        function moveHandle(index, value) {
            // El evento change programático se ignora más abajo.
            $slider.slider('values', index, value);
        }

        $slider.slider({
            range: true,
            min: rangeMin,
            max: rangeMax,
            step: step,
            values: [currentMin, currentMax],

            slide: function (event, ui) {
                setInput(
                    ui.handleIndex,
                    ui.values[ui.handleIndex]
                );
            },

            change: function (event, ui) {
                // Solo interesa el movimiento real del usuario.
                if (!event.originalEvent) {
                    return;
                }

                setInput(
                    ui.handleIndex,
                    ui.values[ui.handleIndex]
                );
            }
        });

        /*
         * Al escribir se mueve el slider, pero no se reescribe
         * el campo para no interrumpir la escritura.
         */
        $control.on('input', '.luc-range__input', function () {
            const index = this === $minInput[0] ? 0 : 1;
            const raw = this.value.trim();

            if (!/^\d+$/.test(raw)) {
                return;
            }

            moveHandle(index, clampValue(index, parseInt(raw, 10)));
        });

        /*
         * Al confirmar el campo se normaliza el valor dentro
         * de los límites. Un campo vacío quita ese límite.
         */
        $control.on('change', '.luc-range__input', function () {
            const index = this === $minInput[0] ? 0 : 1;
            const raw = this.value.trim();

            if (raw === '') {
                moveHandle(
                    index,
                    index === 0 ? rangeMin : rangeMax
                );
                return;
            }

            const number = parseInt(raw, 10);

            if (isNaN(number)) {
                $(this).val('');
                moveHandle(
                    index,
                    index === 0 ? rangeMin : rangeMax
                );
                return;
            }

            const value = clampValue(index, number);

            $(this).val(value);
            moveHandle(index, value);
        });
    });

    /*
     * Contenedor con botón para abrir y cerrar el panel de filtros.
     * Cada instancia se maneja de forma independiente.
     */
    $('[data-luc-filters-container]').each(function () {
        const $container = $(this);
        const $button = $container.find('.luc-filters-toggle');
        const $panel = $container.find('.luc-filters-panel');
        const $label = $button.find('.luc-filters-toggle__label');

        const duration = 200;

        $button.on('click', function () {
            const isOpen = $button.attr('aria-expanded') === 'true';

            $button.attr('aria-expanded', String(!isOpen));
            $label.text(isOpen ? 'Mostrar filtros' : 'Ocultar filtros');

            // Corta la animación anterior si se hace clic rápido.
            $panel.stop(true, true);

            if (isOpen) {
                $panel.slideUp(duration);
            } else {
                $panel.slideDown(duration);
            }
        });
    });

    /*
     * Desplegable con casillas: actualiza el resumen y se
     * cierra al hacer clic fuera o pulsar Escape.
     */
    $('[data-luc-dropdown]').each(function () {
        const $dropdown = $(this);
        const $details = $dropdown.find('details');
        const $value = $dropdown.find('.luc-dropdown__value');

        function updateSummary() {
            const count = $dropdown
                .find('input[type="checkbox"]:checked')
                .length;

            if (count === 0) {
                $value.text('Todas');
            } else if (count === 1) {
                $value.text('1 seleccionada');
            } else {
                $value.text(count + ' seleccionadas');
            }
        }

        $dropdown.on('change', 'input[type="checkbox"]', updateSummary);

        $details.on('keydown', function (event) {
            if (event.key !== 'Escape' || !this.open) {
                return;
            }

            this.open = false;
            $dropdown.find('summary').trigger('focus');
        });
    });

    $(document).on('click', function (event) {
        $('[data-luc-dropdown] details[open]').each(function () {
            if (!$.contains(this, event.target)) {
                this.open = false;
            }
        });
    });

    $('.luc-filters').on('submit', function () {
        /*
         * No enviar límites vacíos si el usuario
         * todavía no ha utilizado el slider.
         */
        $(this)
            .find('.luc-range__min, .luc-range__max')
            .each(function () {
                this.disabled = this.value.trim() === '';
            });
    });
});