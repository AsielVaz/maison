const menu = document.querySelector(".site-menu");
const menuTrigger = document.querySelector(".menu-trigger");
const header = document.querySelector(".site-header");
const opening = document.querySelector(".opening");

if (menu && menuTrigger && typeof menu.showModal === "function") {
    document.documentElement.classList.add("has-menu");
    menuTrigger.hidden = false;
    let anchorTarget;

    menuTrigger.addEventListener("click", () => {
        anchorTarget = null;
        menu.showModal();
        menuTrigger.setAttribute("aria-expanded", "true");
    });
    menu.querySelector(".menu-close").addEventListener("click", () => menu.close());
    menu.addEventListener("click", (event) => {
        const link = event.target.closest('a[href^="#"]');
        if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        anchorTarget = document.getElementById(link.hash.slice(1));
        menu.close();
    });
    menu.addEventListener("close", () => {
        menuTrigger.setAttribute("aria-expanded", "false");
        if (anchorTarget) {
            if (!anchorTarget.hasAttribute("tabindex")) anchorTarget.tabIndex = -1;
            anchorTarget.focus({ preventScroll: true });
        } else if (menuTrigger.getClientRects().length) {
            menuTrigger.focus({ preventScroll: true });
        }
    });
    window.matchMedia("(width > 1080px)").addEventListener("change", (event) => {
        if (event.matches && menu.open) menu.close();
    });
}

if (header && opening) {
    const syncHeader = () => header.classList.toggle("is-solid", window.scrollY > 30);
    window.addEventListener("scroll", syncHeader, { passive: true });
    syncHeader();
}

const portfolio = document.querySelector(".portfolio");
const filters = portfolio?.querySelector(".filters");
const galleryStatus = portfolio?.querySelector(".gallery-status");
const viewer = document.querySelector(".viewer");
const supportsViewer = viewer && typeof viewer.showModal === "function";

function enableViewerLinks() {
    if (!supportsViewer) return;
    portfolio.querySelectorAll(".work-link").forEach((work) => work.setAttribute("aria-haspopup", "dialog"));
}

if (filters && typeof fetch === "function" && "AbortController" in window) {
    let categorySearch = window.location.search;
    let pending;

    async function switchFilter(url, addHistory) {
        pending?.abort();
        const controller = new AbortController();
        pending = controller;
        const grid = portfolio.querySelector(".works");
        grid.classList.add("is-changing");
        grid.setAttribute("aria-busy", "true");

        try {
            const response = await fetch(url, { signal: controller.signal });
            if (!response.ok) throw new Error("Portafolio no disponible");
            const nextPage = new DOMParser().parseFromString(await response.text(), "text/html");
            const nextGrid = nextPage.querySelector(".portfolio .works");
            if (!nextGrid) throw new Error("Selección no disponible");
            if (controller.signal.aborted) return;

            const selected = url.searchParams.get("categoria") ?? "";
            filters.querySelectorAll("[data-filter]").forEach((link) => {
                if (link.dataset.filter === selected) link.setAttribute("aria-current", "true");
                else link.removeAttribute("aria-current");
            });

            grid.replaceWith(nextGrid);
            enableViewerLinks();
            const total = Number(nextGrid.dataset.count);
            galleryStatus.textContent = total === 1 ? "1 obra en esta selección." : total + " obras en esta selección.";
            if (addHistory) window.history.pushState(null, "", url);
            categorySearch = url.search;
        } catch (error) {
            if (error.name !== "AbortError") {
                if (addHistory) window.location.assign(url);
                else window.location.reload();
            }
        } finally {
            if (pending === controller) {
                grid.classList.remove("is-changing");
                grid.removeAttribute("aria-busy");
                pending = null;
            }
        }
    }

    filters.addEventListener("click", (event) => {
        const link = event.target.closest("[data-filter]");
        if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        const url = new URL(link.href);
        if (url.search !== categorySearch || (pending && !pending.signal.aborted)) switchFilter(url, url.search !== categorySearch);
    });
    window.addEventListener("popstate", () => {
        const url = new URL(window.location.href);
        if (url.search !== categorySearch) switchFilter(url, false);
        else if (pending && !pending.signal.aborted) {
            pending.abort();
        }
    });
}

if (supportsViewer && portfolio) {
    const image = viewer.querySelector(".viewer-image");
    const stage = viewer.querySelector(".viewer-stage");
    const title = viewer.querySelector("#viewer-title");
    const categoryLabel = viewer.querySelector(".viewer-category");
    const meta = viewer.querySelector(".viewer-meta");
    const description = viewer.querySelector(".viewer-description");
    const story = viewer.querySelector(".viewer-story");
    const status = viewer.querySelector(".viewer-status");
    const close = viewer.querySelector(".viewer-close");
    const previous = viewer.querySelector(".viewer-previous");
    const next = viewer.querySelector(".viewer-next");
    const controls = viewer.querySelector(".viewer-controls");
    const count = viewer.querySelector(".viewer-count");
    const fullscreen = viewer.querySelector(".viewer-fullscreen");
    const sizeLabel = fullscreen.querySelector(".viewer-size-label");
    const dateFormat = new Intl.DateTimeFormat("es-MX", { dateStyle: "long", timeZone: "UTC" });
    const galleryMotion = document.body.classList.contains("gallery-page") && typeof image.animate === "function"
        ? window.matchMedia("(prefers-reduced-motion: no-preference)") : null;
    let imageEntrance;
    let works = [];
    let current = 0;
    let opener;
    let touch;

    function setStatus(message) {
        status.textContent = message;
        status.hidden = message === "";
    }

    function revealPhoto() {
        if (!image.complete || !image.naturalWidth || viewer.classList.contains("is-photo-ready")) return;
        setStatus("");
        viewer.classList.add("is-photo-ready");
        if (galleryMotion?.matches) {
            imageEntrance = image.animate([
                { opacity: .35, transform: "scale(.988)" },
                { opacity: 1, transform: "none" }
            ], { duration: 240, easing: "ease-out" });
        }
    }

    function show(index) {
        current = (index + works.length) % works.length;
        const work = works[current];
        const { alt, category, date, location, camera, width, height } = work.dataset;
        const takenOn = date ? new Date(date + "T00:00:00Z") : null;
        const dateText = takenOn && !Number.isNaN(takenOn.getTime()) ? dateFormat.format(takenOn) : "";
        const ratio = Number(width) / Number(height);
        viewer.style.setProperty("--photo-ratio", Number.isFinite(ratio) && ratio > 0 ? ratio : 1.5);
        imageEntrance?.cancel();
        viewer.classList.remove("is-photo-ready");
        image.alt = alt;
        setStatus("Cargando fotografía…");
        image.src = work.href;
        if (image.complete && image.naturalWidth) revealPhoto();

        categoryLabel.textContent = category;
        categoryLabel.hidden = !category;
        title.textContent = work.dataset.title;
        meta.textContent = [location, dateText, camera].filter(Boolean).join(" · ");
        meta.hidden = !meta.textContent;
        description.textContent = work.dataset.description;
        description.hidden = !description.textContent;
        story.href = work.dataset.story;
        const total = String(works.length).padStart(2, "0");
        count.textContent = String(current + 1).padStart(2, "0") + " / " + total;
        viewer.scrollTop = 0;
    }

    function syncFullscreen() {
        const expanded = document.fullscreenElement === viewer || viewer.classList.contains("is-expanded");
        fullscreen.setAttribute("aria-pressed", String(expanded));
        sizeLabel.textContent = expanded ? "Salir de pantalla completa" : "Pantalla completa";
    }

    fullscreen.addEventListener("click", async () => {
        if (document.fullscreenElement === viewer) {
            await document.exitFullscreen().catch(() => {});
        } else if (viewer.classList.contains("is-expanded")) {
            viewer.classList.remove("is-expanded");
        } else if (document.fullscreenEnabled && viewer.requestFullscreen) {
            try {
                await viewer.requestFullscreen();
            } catch {
                if (viewer.open) viewer.classList.add("is-expanded");
            }
        } else {
            viewer.classList.add("is-expanded");
        }
        syncFullscreen();
    });
    document.addEventListener("fullscreenchange", syncFullscreen);

    enableViewerLinks();
    portfolio.addEventListener("click", (event) => {
        const work = event.target.closest(".work-link");
        if (!work || event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        works = Array.from(portfolio.querySelectorAll(".work-link"));
        opener = work;
        controls.hidden = works.length === 1;
        show(works.indexOf(work));
        viewer.showModal();
        close.focus({ preventScroll: true });
    });

    image.addEventListener("load", revealPhoto);
    image.addEventListener("error", () => {
        if (image.hasAttribute("src")) setStatus("No se pudo cargar la fotografía.");
    });
    previous.addEventListener("click", () => show(current - 1));
    next.addEventListener("click", () => show(current + 1));
    close.addEventListener("click", () => viewer.close());
    viewer.addEventListener("click", (event) => {
        if (event.target === viewer) viewer.close();
    });
    viewer.addEventListener("keydown", (event) => {
        if (works.length < 2 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        if (event.key === "ArrowLeft" || event.key === "ArrowRight") {
            event.preventDefault();
            show(current + (event.key === "ArrowLeft" ? -1 : 1));
        }
    });
    stage.addEventListener("pointerdown", (event) => {
        if (event.pointerType === "touch" && event.isPrimary && works.length > 1) {
            touch = { id: event.pointerId, x: event.clientX, y: event.clientY };
        }
    });
    stage.addEventListener("pointercancel", () => { touch = null; });
    stage.addEventListener("pointerup", (event) => {
        if (event.pointerId !== touch?.id) return;
        const horizontal = event.clientX - touch.x;
        const vertical = event.clientY - touch.y;
        touch = null;
        if (Math.abs(horizontal) > 50 && Math.abs(horizontal) > Math.abs(vertical) * 1.4) {
            show(current + (horizontal < 0 ? 1 : -1));
        }
    });
    viewer.addEventListener("close", () => {
        if (document.fullscreenElement === viewer) document.exitFullscreen().catch(() => {});
        imageEntrance?.cancel();
        viewer.classList.remove("is-expanded", "is-photo-ready");
        syncFullscreen();
        image.removeAttribute("src");
        setStatus("");
        touch = null;
        if (opener?.isConnected) opener.focus({ preventScroll: true });
    });
}
