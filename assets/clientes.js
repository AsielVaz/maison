const copyCode = document.querySelector("[data-copy-code]");
const deliveryCode = document.querySelector("#delivery-code");
const copyStatus = document.querySelector("[data-copy-status]");

if (copyCode && deliveryCode && copyStatus) {
    copyCode.hidden = false;
    copyCode.addEventListener("click", async () => {
        try {
            await navigator.clipboard.writeText(deliveryCode.textContent.trim());
            copyStatus.textContent = "Código copiado.";
        } catch {
            const selection = window.getSelection();
            const range = document.createRange();
            range.selectNodeContents(deliveryCode);
            selection?.removeAllRanges();
            selection?.addRange(range);
            copyStatus.textContent = "Código seleccionado. Cópialo para compartirlo.";
        }
    });
}

const uploadForm = document.querySelector("[data-delivery-upload]");
const filesInput = uploadForm?.querySelector("input[type=file]");
const uploadStatus = uploadForm?.querySelector("[data-upload-status]");
const uploadButton = uploadForm?.querySelector("button[type=submit]");

if (uploadForm && filesInput && uploadStatus && uploadButton) {
    filesInput.addEventListener("change", () => {
        const limit = Number(uploadForm.dataset.limit);
        const files = filesInput.files.length;
        filesInput.setCustomValidity(files > limit ? `Selecciona hasta ${limit} fotografías por subida.` : "");
        uploadStatus.textContent = files === 1 ? "1 fotografía seleccionada." : files > 1 ? `${files} fotografías seleccionadas.` : "";
    });
    uploadForm.addEventListener("submit", () => {
        uploadButton.disabled = true;
        uploadStatus.textContent = "Subiendo y preparando las fotografías…";
    });
    window.addEventListener("pageshow", (event) => {
        if (event.persisted) {
            uploadButton.disabled = false;
            filesInput.dispatchEvent(new Event("change"));
        }
    });
}
