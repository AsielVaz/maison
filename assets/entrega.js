const deliveryViewer = document.querySelector(".delivery-viewer");
const deliveryLinks = Array.from(document.querySelectorAll(".delivery-photo-open"));

if (deliveryViewer && typeof deliveryViewer.showModal === "function" && deliveryLinks.length) {
    const photoOffset = Number(deliveryViewer.dataset.photoOffset) || 0;
    const photoTotal = Number(deliveryViewer.dataset.photoTotal) || deliveryLinks.length;
    const image = deliveryViewer.querySelector(".delivery-viewer-image");
    const stage = deliveryViewer.querySelector(".delivery-viewer-stage");
    const title = deliveryViewer.querySelector("#delivery-viewer-title");
    const previous = deliveryViewer.querySelector(".delivery-viewer-previous");
    const next = deliveryViewer.querySelector(".delivery-viewer-next");
    const controls = deliveryViewer.querySelector(".delivery-viewer-controls");
    const count = deliveryViewer.querySelector(".delivery-viewer-count");
    const status = deliveryViewer.querySelector(".delivery-viewer-status");
    const download = deliveryViewer.querySelector(".delivery-viewer-download");
    const close = deliveryViewer.querySelector(".delivery-viewer-close");
    let current = 0;
    let opener;
    let swipe;

    function revealPhoto() {
        if (!image.hasAttribute("src")) return;
        status.textContent = "";
        deliveryViewer.classList.add("has-photo");
    }

    function show(index) {
        current = (index + deliveryLinks.length) % deliveryLinks.length;
        const work = deliveryLinks[current];
        const { title: name, filename, width, height, download: url } = work.dataset;
        const ratio = Number(width) / Number(height);
        const position = (photoOffset + current + 1) + " / " + photoTotal;
        deliveryViewer.style.setProperty("--delivery-photo-ratio", Number.isFinite(ratio) && ratio > 0 ? ratio : 1.5);
        deliveryViewer.classList.remove("has-photo");
        title.textContent = name;
        count.textContent = position;
        download.href = url;
        image.alt = filename ? name + " · " + filename : name;
        status.textContent = "Cargando fotografía…";
        image.src = work.href;
        if (image.complete && image.naturalWidth) revealPhoto();
        deliveryViewer.scrollTop = 0;
    }

    for (const work of deliveryLinks) {
        work.setAttribute("aria-haspopup", "dialog");
        work.addEventListener("click", (event) => {
            if (event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            opener = work;
            show(deliveryLinks.indexOf(work));
            deliveryViewer.showModal();
            close.focus({ preventScroll: true });
        });
    }

    controls.hidden = deliveryLinks.length < 2;
    previous.addEventListener("click", () => show(current - 1));
    next.addEventListener("click", () => show(current + 1));
    close.addEventListener("click", () => deliveryViewer.close());
    image.addEventListener("load", revealPhoto);
    image.addEventListener("error", () => {
        if (image.hasAttribute("src")) status.textContent = "No se pudo cargar la fotografía.";
    });
    deliveryViewer.addEventListener("click", (event) => {
        if (event.target === deliveryViewer) deliveryViewer.close();
    });
    deliveryViewer.addEventListener("keydown", (event) => {
        if (deliveryLinks.length < 2 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        if (event.key !== "ArrowLeft" && event.key !== "ArrowRight") return;
        event.preventDefault();
        show(current + (event.key === "ArrowRight" ? 1 : -1));
    });
    stage.addEventListener("pointerdown", (event) => {
        if (deliveryLinks.length > 1 && event.isPrimary && event.pointerType === "touch") {
            swipe = { id: event.pointerId, x: event.clientX, y: event.clientY };
        }
    });
    stage.addEventListener("pointercancel", () => { swipe = null; });
    stage.addEventListener("pointerup", (event) => {
        if (event.pointerId !== swipe?.id) return;
        const x = event.clientX - swipe.x;
        const y = event.clientY - swipe.y;
        swipe = null;
        if (Math.abs(x) > 52 && Math.abs(x) > Math.abs(y) * 1.4) show(current + (x < 0 ? 1 : -1));
    });
    deliveryViewer.addEventListener("close", () => {
        image.removeAttribute("src");
        status.textContent = "";
        deliveryViewer.classList.remove("has-photo");
        swipe = null;
        opener?.focus({ preventScroll: true });
    });
}

for (const video of document.querySelectorAll(".delivery-video[data-preview-url]")) {
    const toggle = video.querySelector(".delivery-video-toggle");
    const player = video.querySelector(".delivery-video-player");
    const title = video.querySelector("h3").textContent;
    toggle.hidden = false;

    toggle.addEventListener("click", () => {
        const shouldOpen = player.hidden;
        if (shouldOpen) {
            const frame = document.createElement("iframe");
            frame.className = "delivery-video-frame";
            frame.title = "Video: " + title;
            frame.loading = "lazy";
            frame.referrerPolicy = "no-referrer";
            frame.allow = "fullscreen; picture-in-picture";
            frame.src = video.dataset.previewUrl;
            player.replaceChildren(frame);
        } else {
            player.replaceChildren();
        }
        player.hidden = !shouldOpen;
        toggle.setAttribute("aria-expanded", String(shouldOpen));
        toggle.textContent = shouldOpen ? "Cerrar reproductor" : "Reproducir aquí";
    });
}
