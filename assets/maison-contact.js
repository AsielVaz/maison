const maisonContact = document.querySelector("[data-maison-contact]");

if (maisonContact) {
    const experienceField = maisonContact.querySelector("#ml-experience");
    const contactStatus = maisonContact.querySelector("[data-contact-status]");
    const emailDate = new Intl.DateTimeFormat("es-MX", { dateStyle: "long", timeZone: "UTC" });
    const nameField = maisonContact.querySelector("#ml-name");
    const placeField = maisonContact.querySelector("#ml-place");
    const messageField = maisonContact.querySelector("#ml-message");

    [nameField, placeField, messageField].forEach((field) => {
        field.addEventListener("input", () => {
            field.setCustomValidity(field.value && !field.value.trim() ? "Escribe texto en este campo." : "");
        });
    });

    document.querySelectorAll("[data-experience]").forEach((link) => {
        link.addEventListener("click", () => {
            experienceField.value = link.dataset.experience;
        });
    });

    maisonContact.addEventListener("submit", (event) => {
        event.preventDefault();
        const name = nameField.value.trim();
        const email = maisonContact.querySelector("#ml-email").value.trim();
        const experience = experienceField.selectedOptions[0].textContent.trim();
        const rawDate = maisonContact.querySelector("#ml-date").value;
        const place = placeField.value.trim();
        const message = messageField.value.trim().replace(/\r?\n/g, "\r\n");
        const lines = [
            `Nombre: ${name}`,
            `Correo electrónico: ${email}`,
            `Tipo de experiencia: ${experience}`,
        ];

        if (rawDate) {
            const date = new Date(rawDate + "T00:00:00Z");
            const formattedDate = Number.isNaN(date.getTime()) ? rawDate : emailDate.format(date);
            lines.push(`Fecha aproximada: ${formattedDate}`);
        }

        lines.push(`Ubicación del proyecto: ${place}`, "", message);
        const subject = encodeURIComponent(`Consulta Maison Lapin · ${experience}`);
        const body = encodeURIComponent(lines.join("\r\n"));
        contactStatus.hidden = false;
        window.location.href = `${maisonContact.getAttribute("action")}?subject=${subject}&body=${body}`;
    });
}
