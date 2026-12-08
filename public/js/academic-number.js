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
            // Sujeto con artículo según la Tabla 18 del MPW-V3 §8.11 («La cantidad a sortear…»).
            const subject = typeof window.acodeFieldSubject === 'function' ? window.acodeFieldSubject(input) : 'El valor';
            if (value !== '') {
                const integer = input.dataset.numeric === 'integer';
                const format = integer ? /^[0-9]+$/ : /^[0-9]+(?:[.,][0-9]{1,2})?$/;
                const number = Number(value.replace(',', '.'));
                const min = input.getAttribute('min') ?? '0';
                const max = input.getAttribute('max');

                if (number < Number(min)) {
                    message = subject + ' debe ser mayor o igual que ' + min;
                } else if (!format.test(value)) {
                    message = subject + (integer ? ' debe ser un número entero' : ' debe tener como máximo dos decimales');
                } else if (max !== null && number > Number(max)) {
                    message = subject + ' debe ser menor o igual que ' + max;
                }
            }

            input.setCustomValidity(message);
        },
    };
})();
