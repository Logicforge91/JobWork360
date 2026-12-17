"use strict";

document.documentElement.classList.add("js");

const isCompactViewport = () => window.matchMedia("(max-width: 800px)").matches;

const setupWorkspaceNavigation = () => {
    const toggle = document.querySelector(".nav-toggle");
    if (!toggle) return;

    const nav = document.getElementById(
        toggle.getAttribute("aria-controls") || "platform-nav",
    );
    if (!nav) return;

    const sidebar = toggle.closest(".workspace")?.previousElementSibling || nav;
    const backdrop = document.createElement("button");
    backdrop.type = "button";
    backdrop.className = "nav-backdrop";
    backdrop.setAttribute("aria-label", "Close navigation");
    backdrop.setAttribute("aria-hidden", "true");
    backdrop.tabIndex = -1;
    document.body.appendChild(backdrop);

    const setOpen = (open, restoreFocus = false) => {
        nav.classList.toggle("expanded", open);
        document.body.classList.toggle("nav-open", open);
        toggle.setAttribute("aria-expanded", String(open));
        backdrop.setAttribute("aria-hidden", String(!open));

        if (open && isCompactViewport()) {
            nav.querySelector("a")?.focus({ preventScroll: true });
        } else if (restoreFocus) {
            toggle.focus({ preventScroll: true });
        }
    };

    toggle.addEventListener("click", () => {
        setOpen(toggle.getAttribute("aria-expanded") !== "true");
    });

    backdrop.addEventListener("click", () => setOpen(false, true));

    nav.addEventListener("click", (event) => {
        if (event.target.closest("a") && isCompactViewport()) setOpen(false);
    });

    document.addEventListener("click", (event) => {
        if (
            !isCompactViewport() ||
            toggle.getAttribute("aria-expanded") !== "true"
        )
            return;
        if (!sidebar.contains(event.target) && !toggle.contains(event.target))
            setOpen(false, true);
    });

    document.addEventListener("keydown", (event) => {
        if (
            event.key === "Escape" &&
            toggle.getAttribute("aria-expanded") === "true"
        ) {
            setOpen(false, true);
        }
    });

    window.addEventListener("resize", () => {
        if (!isCompactViewport()) setOpen(false);
    });
};

const setupPublicNavigation = () => {
    const toggle = document.querySelector(".menu-toggle");
    const nav = document.querySelector("#main-nav");
    if (!toggle || !nav) return;

    toggle.hidden = false;

    const setOpen = (open, restoreFocus = false) => {
        toggle.setAttribute("aria-expanded", String(open));
        nav.classList.toggle("is-open", open);
        if (!open && restoreFocus) toggle.focus({ preventScroll: true });
    };

    toggle.addEventListener("click", () => {
        setOpen(toggle.getAttribute("aria-expanded") !== "true");
    });

    nav.addEventListener("click", (event) => {
        if (event.target.closest("a")) setOpen(false);
    });

    document.addEventListener("keydown", (event) => {
        if (
            event.key === "Escape" &&
            toggle.getAttribute("aria-expanded") === "true"
        ) {
            setOpen(false, true);
        }
    });
};

const markFormSubmitting = (form) => {
    if (form.dataset.submitting === "true") return false;

    form.dataset.submitting = "true";
    for (const button of form.querySelectorAll(
        'button:not([type]), button[type="submit"], input[type="submit"]',
    )) {
        button.disabled = true;
        button.setAttribute("aria-disabled", "true");
        button.setAttribute("aria-busy", "true");
        button.dataset.originalLabel = button.textContent;
        if (button.tagName === "BUTTON") button.textContent = "Working…";
    }
    return true;
};

const resetForms = () => {
    for (const form of document.querySelectorAll("form[data-submitting]")) {
        delete form.dataset.submitting;
        for (const button of form.querySelectorAll(
            'button:not([type]), button[type="submit"], input[type="submit"]',
        )) {
            button.disabled = false;
            button.removeAttribute("aria-disabled");
            button.removeAttribute("aria-busy");
            if (button.dataset.originalLabel) {
                button.textContent = button.dataset.originalLabel;
                delete button.dataset.originalLabel;
            }
        }
    }
};

const setupForms = () => {
    for (const form of document.querySelectorAll("form")) {
        if (form.dataset.clientForm === "true") continue;

        form.addEventListener("submit", (event) => {
            if (form.dataset.submitting === "true") {
                event.preventDefault();
                return;
            }

            if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
                event.preventDefault();
                return;
            }

            markFormSubmitting(form);
        });
    }

    window.addEventListener("pageshow", resetForms);
};

setupWorkspaceNavigation();
setupPublicNavigation();
setupForms();
