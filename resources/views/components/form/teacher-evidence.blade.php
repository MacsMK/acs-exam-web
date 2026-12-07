{{-- Proyecto: acs-exam-web | Organización: A-Code Solutions | Acreditación documental docente (MPW-V3 §8.10.6, Tabla 18) --}}
@props(['institution' => null, 'documentLabel', 'documentPrompt', 'documentHelp'])
@php($institutionName = old('institution_name', $institution))

<x-form.group name="institution_name" label="Institución o plantel donde impartes clases" required>
    <x-form.input
        type="text"
        name="institution_name"
        :maxlength="\App\Http\Requests\TeacherEvidenceRequest::INSTITUTION_MAX_LENGTH"
        :pattern="\App\Http\Requests\TeacherEvidenceRequest::INSTITUTION_PATTERN"
        :title="\App\Http\Requests\TeacherEvidenceRequest::INSTITUTION_FORMAT_MESSAGE"
        :value="is_string($institutionName) ? $institutionName : ''"
        placeholder="Ej. CBTis 122, UNAM o Docente independiente"
        data-teacher-evidence
        data-validation-propia
        data-character-filter="institution"
        aria-describedby="institution-name-error"
        x-init="validateInstitution($el)"
        x-on:input="validateInstitution($el)"
        x-on:invalid.prevent="showEvidenceError($el)"
        {{ $attributes }}
    />
    <p id="institution-name-error" x-show="institutionError" x-cloak role="alert" class="mt-1 text-xs font-medium text-acode-danger" x-text="institutionError"></p>
</x-form.group>

<x-form.group name="verification_document" :label="$documentLabel" required>
    <div class="relative">
        <label
            for="verification_document"
            class="flex flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed px-4 py-5 text-center cursor-pointer transition-colors"
            x-bind:class="documentError
                ? 'border-acode-danger bg-acode-danger/5'
                : (selectedFileName ? 'border-acode-accent bg-acode-accent/5' : 'border-acode-tech/35 bg-slate-50/70 hover:border-acode-tech hover:bg-acode-surface/40')"
        >
            <input
                type="file"
                id="verification_document"
                name="verification_document"
                accept=".{{ implode(',.', \App\Rules\TeacherVerificationDocument::acceptedExtensions()) }}"
                class="sr-only"
                data-teacher-evidence
                data-validation-propia
                aria-describedby="verification-document-help verification-document-error"
                @change="selectDocument($el)"
                @invalid.prevent="showEvidenceError($el)"
                {{ $attributes }}
            >

            <div
                class="flex h-10 w-10 items-center justify-center rounded-full"
                x-bind:class="documentError
                    ? 'bg-acode-danger/15 text-acode-danger'
                    : (selectedFileName ? 'bg-acode-accent/15 text-acode-accent' : 'bg-acode-tech/10 text-acode-tech')"
            >
                <x-icon name="upload" class="w-5 h-5" />
            </div>

            <div class="space-y-0.5">
                <p class="text-xs font-semibold text-acode-primary" x-show="!selectedFileName">
                    {{ $documentPrompt }}
                </p>
                <p class="text-xs font-semibold text-acode-primary break-all" x-show="selectedFileName" x-cloak>
                    <span x-text="selectedFileName"></span>
                    <span class="ml-1 font-normal text-slate-500" x-text="`(${selectedFileSize})`"></span>
                </p>
                <p id="verification-document-help" class="text-[11px] text-slate-500 leading-relaxed">
                    {{ $documentHelp }} Al enviarlo, se analiza en privado para detectar malware y contenido sexual explícito.
                </p>
            </div>
        </label>
    </div>

    <p id="verification-document-error" x-show="documentError" x-cloak role="alert" class="mt-1 flex items-center gap-1 text-xs font-medium text-acode-danger">
        <x-icon name="warning" class="h-3.5 w-3.5 shrink-0" />
        <span x-text="documentError"></span>
    </p>
</x-form.group>

@pushOnce('scripts', 'teacher-evidence-fields')
<script>
    function teacherEvidenceFields() {
        let waitTimer;
        const idleLabel = 'Enviar solicitud';

        return {
            submitting: false,
            submitLabel: idleLabel,
            startSubmission(event, withDocument) {
                if (this.submitting) {
                    event.preventDefault();
                    return;
                }
                if (event.defaultPrevented) return;

                this.submitting = true;
                this.submitLabel = withDocument ? 'Analizando comprobante…' : 'Enviando solicitud…';
                waitTimer = window.setTimeout(() => {
                    this.submitLabel = withDocument ? 'Seguimos revisando tu comprobante…' : 'Seguimos procesando tu registro…';
                }, 8000);
            },
            resetSubmission() {
                window.clearTimeout(waitTimer);
                this.submitting = false;
                this.submitLabel = idleLabel;
            },
            selectedFileName: '',
            selectedFileSize: '',
            documentError: '',
            institutionError: '',
            validateInstitution(input) {
                const message = input.validity.patternMismatch ? input.title : '';
                input.setCustomValidity(message);
                if (this.institutionError) {
                    this.institutionError = message;
                }
            },
            showEvidenceError(input) {
                if (input.type === 'file') {
                    this.documentError = input.validity.valueMissing
                        ? @js(\App\Http\Requests\TeacherEvidenceRequest::DOCUMENT_REQUIRED_MESSAGE)
                        : input.validationMessage;
                } else {
                    this.institutionError = input.validity.valueMissing
                        ? @js(\App\Http\Requests\TeacherEvidenceRequest::INSTITUTION_REQUIRED_MESSAGE)
                        : input.title;
                }
                if (input.form.querySelector(':invalid') === input) {
                    input.focus();
                }
            },
            selectDocument(input) {
                const file = input.files[0];
                this.documentError = '';
                this.selectedFileName = file?.name ?? '';
                this.selectedFileSize = '';

                if (file) {
                    const sizeKiB = file.size / 1024;
                    this.selectedFileSize = sizeKiB >= 1024
                        ? `${(sizeKiB / 1024).toFixed(2)} MB`
                        : `${Math.max(1, Math.round(sizeKiB))} KB`;

                    const extension = file.name.toLowerCase().match(/\.[^.]+$/)?.[0];
                    if (!input.accept.split(',').includes(extension)) {
                        this.documentError = @js(\App\Rules\TeacherVerificationDocument::FORMAT_MESSAGE);
                    } else if (sizeKiB > {{ \App\Rules\TeacherVerificationDocument::MAX_KIB }}) {
                        this.documentError = @js(\App\Rules\TeacherVerificationDocument::SIZE_MESSAGE);
                    }
                }

                input.setCustomValidity(this.documentError);
            },
        };
    }
</script>
@endPushOnce
