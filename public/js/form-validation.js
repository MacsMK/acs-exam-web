/**
 * Proyecto: acs-exam-web | Organización: A-Code Solutions
 * Módulo: form-validation.js (MPW-V3 §8.11, Tabla 18) - Mensajes de validación HTML5 en español para los formularios marcados con data-validation-es;
 *         omite los formularios y campos marcados con data-validation-propia
 */
(() => {
    const messages = new WeakMap();
    let nextId = 0;
    let firstInvalid = null;

    // Misma regla que App\Support\SpanishFieldSubject: «El título», «La contraseña», «El campo apellidos».
    const singularEndingInS = ['mes', 'país', 'interés', 'análisis', 'tesis', 'cvv', 'estatus', 'énfasis', 'virus'];
    const feminine = [
        'clave', 'llave', 'imagen', 'parte', 'fuente', 'frase', 'base', 'red', 'clase', 'sede', 'calle',
        'noche', 'tarde', 'nube', 'ley', 'vez', 'voz', 'luz', 'serie', 'especie', 'señal',
    ];
    const masculineEndingInA = ['tema', 'sistema', 'problema', 'programa', 'día', 'mapa', 'idioma', 'esquema', 'clima', 'diagrama', 'planeta', 'poema'];

    function fieldSubject(name) {
        const head = name.split(' ')[0];
        if (head.endsWith('s') && !singularEndingInS.includes(head)) return 'El campo ' + name;
        const isFeminine = feminine.includes(head)
            || (head.endsWith('a') && !masculineEndingInA.includes(head))
            || /(ión|dad|tad|tud|umbre)$/u.test(head);
        return (isFeminine ? 'La ' : 'El ') + name;
    }

    function fieldName(field) {
        const label = field.labels?.[0]?.textContent || field.getAttribute('aria-label') || 'valor';
        return label.replace(/\s*\([^)]*\)|\*/g, '').replace(/\s+/g, ' ').trim()
            .split(' ').map(word => /^[A-ZÁÉÍÓÚÑ]{2,}$/.test(word) ? word : word.toLocaleLowerCase('es')).join(' ');
    }

    function subjectFor(field) {
        return field.dataset.validationSubject || fieldSubject(fieldName(field));
    }

    // Disponible para los scripts con validación propia (academic-number.js).
    window.acodeFieldSubject = subjectFor;

    function validationText(field) {
        const validity = field.validity;
        if (validity.customError) return field.validationMessage;

        const name = fieldName(field);
        const subject = subjectFor(field);
        if (validity.badInput || validity.typeMismatch || validity.patternMismatch) {
            return subject + ' no tiene un formato válido';
        }
        if (validity.valueMissing) return 'El campo ' + name + ' es obligatorio';
        if (validity.rangeUnderflow) return subject + ' debe ser mayor o igual que ' + field.min;
        if (validity.rangeOverflow) return subject + ' debe ser menor o igual que ' + field.max;
        if (validity.tooShort) return subject + ' debe tener al menos ' + field.minLength + ' caracteres';
        if (validity.tooLong) return subject + ' no debe exceder los ' + field.maxLength + ' caracteres';
        if (validity.stepMismatch && field.step === '1') return subject + ' debe ser un número entero';
        return subject + ' no tiene un formato válido';
    }

    function clearMessage(field) {
        const state = messages.get(field);
        if (!state) return;
        const ids = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id && id !== state.node.id);
        if (ids.length) field.setAttribute('aria-describedby', ids.join(' '));
        else field.removeAttribute('aria-describedby');
        if (state.previousInvalid === null) field.removeAttribute('aria-invalid');
        else field.setAttribute('aria-invalid', state.previousInvalid);
        field.classList.remove(...state.addedClasses);
        state.node.remove();
        messages.delete(field);
    }

    for (const form of document.querySelectorAll('form[data-validation-es]')) {
        form.addEventListener('invalid', event => {
            const field = event.target;
            // Los formularios y campos con validación propia muestran sus propios mensajes.
            if (field.closest('[data-validation-propia]')) return;
            event.preventDefault();
            if (!messages.has(field)) {
                const node = document.createElement('p');
                node.id = 'native-error-' + (++nextId);
                node.className = 'mt-1 text-xs font-medium text-acode-danger';
                const anchor = field.parentElement.classList.contains('relative') ? field.parentElement : field;
                anchor.after(node);
                const addedClasses = ['!border-acode-danger', 'focus:!ring-acode-danger'].filter(name => !field.classList.contains(name));
                messages.set(field, { node, addedClasses, previousInvalid: field.getAttribute('aria-invalid') });
                field.classList.add(...addedClasses);
                const ids = [field.getAttribute('aria-describedby'), node.id].filter(Boolean);
                field.setAttribute('aria-describedby', ids.join(' '));
                field.setAttribute('aria-invalid', 'true');
            }
            messages.get(field).node.textContent = validationText(field);
            if (!firstInvalid) {
                firstInvalid = field;
                requestAnimationFrame(() => {
                    firstInvalid.focus();
                    firstInvalid = null;
                });
            }
        }, true);

        form.addEventListener('input', event => clearMessage(event.target));
        form.addEventListener('change', () => queueMicrotask(() => {
            for (const field of form.elements) {
                if (!field.willValidate || field.validity.valid) clearMessage(field);
            }
        }));
        form.addEventListener('reset', () => Array.from(form.elements).forEach(clearMessage));
    }
})();
