const photoForm = document.querySelector('[data-photo-form]');

if (photoForm) {
    const input = photoForm.querySelector('[data-photo-input]');
    const featured = photoForm.querySelector('[data-featured]');
    const save = photoForm.querySelector('[data-save]');
    const saving = photoForm.querySelector('[data-saving]');

    function updateFeaturing() {
        featured.disabled = photoForm.elements.published.value !== '1';
    }

    updateFeaturing();
    photoForm.querySelectorAll('[name="published"]').forEach((control) => {
        control.addEventListener('change', updateFeaturing);
    });

    photoForm.addEventListener('submit', () => {
        save.disabled = true;
        saving.textContent = input
            ? 'Preparando la fotografía. Mantén esta ventana abierta.'
            : 'Guardando los cambios.';
        saving.hidden = false;
    });

    window.addEventListener('pageshow', () => {
        save.disabled = false;
        saving.hidden = true;
    });

    if (input) {
        const dropArea = photoForm.querySelector('[data-drop-area]');
        const preview = photoForm.querySelector('[data-preview]');
        const feedback = photoForm.querySelector('[data-file-feedback]');
        let previewUrl = '';

        function showFeedback(message, isError = false) {
            input.setCustomValidity(isError ? message : '');
            feedback.classList.toggle('studio-file-error', isError);
            feedback.textContent = message;
            feedback.hidden = !message;
        }

        function updatePreview() {
            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
                previewUrl = '';
            }
            preview.hidden = true;
            preview.removeAttribute('src');

            const file = input.files[0];
            showFeedback('');
            if (!file) return;

            if (file.size > 64 * 1024 * 1024) {
                showFeedback('El archivo supera el límite de 64 MB.', true);
                return;
            }

            const allowedTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/avif'];
            if (!allowedTypes.includes(file.type) && !/\.(jpe?g|png|webp|avif)$/i.test(file.name)) {
                showFeedback('Selecciona un archivo JPG, PNG, WebP o AVIF.', true);
                return;
            }

            const size = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 1 });
            const unit = file.size >= 1024 ** 2 ? 'MB' : 'kB';
            const weight = unit === 'MB' ? file.size / (1024 ** 2) : Math.max(1, file.size / 1024);
            showFeedback(`${file.name} · ${size.format(weight)} ${unit}`);
            previewUrl = URL.createObjectURL(file);
            preview.src = previewUrl;
        }

        preview.addEventListener('load', () => { preview.hidden = false; });
        input.addEventListener('change', updatePreview);

        dropArea.addEventListener('dragover', (event) => {
            if (!event.dataTransfer.types.includes('Files')) return;
            event.preventDefault();
            event.dataTransfer.dropEffect = 'copy';
            dropArea.classList.add('studio-dragging');
        });

        dropArea.addEventListener('dragleave', (event) => {
            if (!dropArea.contains(event.relatedTarget)) dropArea.classList.remove('studio-dragging');
        });

        dropArea.addEventListener('drop', (event) => {
            event.preventDefault();
            dropArea.classList.remove('studio-dragging');

            const files = event.dataTransfer.files;
            if (files.length !== 1) {
                input.value = '';
                updatePreview();
                showFeedback('Añade una fotografía a la vez.', true);
                return;
            }

            try {
                input.files = files;
                updatePreview();
            } catch {
                showFeedback('Usa «Seleccionar fotografía» para abrir el archivo.', true);
            }
        });
    }
}
