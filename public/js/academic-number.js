/**
 * Proyecto: acs-exam-web | Organización: A-Code Solutions
 * Módulo: academic-number.js (MPW-V3 §7.3, §8.3.4, §8.5) - Limita la captura de puntajes y ponderaciones a números académicos válidos en los campos del UI Kit (x-form.input)
 */
(function () {
    function permitsInsertion(input, text) {
        const { value, selectionStart, selectionEnd } = input;
        const next = value.slice(0, selectionStart) + text + value.slice(selectionEnd);
        const partial = input.dataset.numeric === 'integer'
            ? /^-?[0-9]*$/
            : /^-?(?:[0-9]+(?:[.,][0-9]{0,2})?)?$/;

        return partial.test(next);
    }

    window.academicNumber = {
        guard(event) {
            if (!event.cancelable || event.isComposing || !event.inputType?.startsWith('insert')) return;
            if (typeof event.data === 'string' && !permitsInsertion(event.target, event.data)) event.preventDefault();
        },

        guardPaste(event) {
            const text = event.clipboardData?.getData('text');
            if (text && !permitsInsertion(event.target, text)) event.preventDefault();
        },

        validate(input) {
            const { value } = input;
            let message = '';
            if (value !== '') {
                const integer = input.dataset.numeric === 'integer';
                const format = integer ? /^[0-9]+$/ : /^[0-9]+(?:[.,][0-9]{1,2})?$/;
                const number = Number(value.replace(',', '.'));
                const min = input.getAttribute('min') ?? '0';
                const max = input.getAttribute('max');

                if (number < Number(min)) {
                    message = 'El valor debe ser mayor o igual que ' + min;
                } else if (!format.test(value)) {
                    message = integer ? 'El valor debe ser un número entero' : 'El valor debe tener como máximo dos decimales';
                } else if (max !== null && number > Number(max)) {
                    message = 'El valor debe ser menor o igual que ' + max;
                }
            }

            input.setCustomValidity(message);
        },
    };
})();
