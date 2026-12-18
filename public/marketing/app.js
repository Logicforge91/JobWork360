"use strict";

document.documentElement.classList.add("js");

const setupThemeToggle = () => {
    const root = document.documentElement;
    let saved = null;
    try {
        saved = localStorage.getItem("jw-theme");
    } catch {
        // Storage can be disabled by privacy settings; the default theme still works.
    }
    if (saved === "light" || saved === "dark") root.dataset.theme = saved;

    const topbar = document.querySelector(".topbar");
    if (!topbar || topbar.querySelector(".theme-toggle")) return;

    const button = document.createElement("button");
    button.type = "button";
    button.className = "theme-toggle";
    button.setAttribute("aria-label", "Toggle colour theme");

    const update = () => {
        const dark = root.dataset.theme === "dark";
        button.innerHTML = `${dark ? "☀" : "◐"}<span>${dark ? "Light" : "Dark"}</span>`;
        button.setAttribute("aria-pressed", String(dark));
    };

    button.addEventListener("click", () => {
        root.dataset.theme = root.dataset.theme === "dark" ? "light" : "dark";
        try {
            localStorage.setItem("jw-theme", root.dataset.theme);
        } catch {
            // Keep the current page usable even when persistence is unavailable.
        }
        update();
    });
    topbar.prepend(button);
    update();
};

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
        toggle.setAttribute(
            "aria-label",
            open ? "Close workspace navigation" : "Open workspace navigation",
        );
        backdrop.setAttribute("aria-hidden", String(!open));
        const drawerHidden = isCompactViewport() && !open;
        sidebar.inert = drawerHidden;
        sidebar.setAttribute("aria-hidden", String(drawerHidden));
        nav.setAttribute(
            "aria-hidden",
            String(drawerHidden),
        );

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
        if (!isCompactViewport() || toggle.getAttribute("aria-expanded") !== "true") {
            setOpen(false);
        }
    });

    setOpen(false);
};

const setupPublicNavigation = () => {
    const toggle = document.querySelector(".menu-toggle");
    const nav = document.querySelector("#main-nav");
    if (!toggle || !nav) return;

    toggle.hidden = false;

    const setOpen = (open, restoreFocus = false) => {
        toggle.setAttribute("aria-expanded", String(open));
        toggle.setAttribute(
            "aria-label",
            open ? "Close navigation" : "Open navigation",
        );
        nav.classList.toggle("is-open", open);
        nav.setAttribute(
            "aria-hidden",
            String(window.matchMedia("(max-width: 800px)").matches && !open),
        );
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

    document.addEventListener("click", (event) => {
        if (!nav.classList.contains("is-open")) return;
        if (!nav.contains(event.target) && !toggle.contains(event.target)) {
            setOpen(false);
        }
    });

    window.addEventListener("resize", () => {
        if (window.matchMedia("(min-width: 801px)").matches) {
            setOpen(false);
        }
    });

    setOpen(false);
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

const setupFeedback = () => {
    const firstInvalid = document.querySelector("input:invalid, select:invalid, textarea:invalid");
    if (firstInvalid && document.querySelector(".notice.error")) {
        firstInvalid.focus({ preventScroll: true });
    }

    for (const notice of document.querySelectorAll(".notice.success")) {
        window.setTimeout(() => {
            notice.style.opacity = "0";
            notice.style.transition = "opacity 180ms ease";
            window.setTimeout(() => notice.remove(), 200);
        }, 6500);
    }
};

const setupCommandPalette = () => {
    const links = [...document.querySelectorAll(".sidebar nav a")]
        .filter((link) => link.href && link.textContent.trim())
        .map((link) => ({ href: link.href, label: link.textContent.trim() }));
    if (!links.length) return;

    const shell = document.createElement("div");
    shell.className = "command-palette";
    shell.hidden = true;
    shell.innerHTML = `<div class="command-dialog" role="dialog" aria-modal="true" aria-label="Quick navigation">
        <input class="command-search" type="search" placeholder="Jump to a page…" autocomplete="off" aria-label="Search pages">
        <div class="command-results" role="listbox"></div>
    </div>`;
    document.body.append(shell);

    const input = shell.querySelector(".command-search");
    const results = shell.querySelector(".command-results");
    let selected = 0;

    const render = () => {
        const query = input.value.trim().toLowerCase();
        const filtered = links.filter((item) => item.label.toLowerCase().includes(query)).slice(0, 12);
        selected = Math.min(selected, Math.max(0, filtered.length - 1));
        results.innerHTML = filtered.length
            ? filtered.map((item, index) => `<button class="command-result" type="button" role="option" aria-selected="${index === selected}" data-href="${item.href}"><span>${item.label}</span><small>Open</small></button>`).join("")
            : '<div class="command-empty">No matching pages</div>';
        results.querySelectorAll(".command-result").forEach((button) => button.addEventListener("click", () => { window.location.href = button.dataset.href; }));
    };

    const close = () => { shell.hidden = true; document.body.classList.remove("nav-open"); };
    const open = () => { shell.hidden = false; input.value = ""; selected = 0; render(); input.focus(); };

    document.addEventListener("keydown", (event) => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "k") { event.preventDefault(); open(); }
        if (shell.hidden) return;
        if (event.key === "Escape") close();
        if (event.key === "ArrowDown" || event.key === "ArrowUp") { event.preventDefault(); selected += event.key === "ArrowDown" ? 1 : -1; const count = results.querySelectorAll(".command-result").length; if (count) selected = (selected + count) % count; render(); }
        if (event.key === "Enter") results.querySelector(`[aria-selected="true"]`)?.click();
    });
    input.addEventListener("input", render);
    shell.addEventListener("click", (event) => { if (event.target === shell) close(); });
};

const setupCopyToClipboard = () => {
    for (const trigger of document.querySelectorAll("[data-copy]")) {
        trigger.addEventListener("click", async () => {
            const text = trigger.getAttribute("data-copy");
            if (!text) return;

            try {
                if (navigator.clipboard?.writeText) {
                    await navigator.clipboard.writeText(text);
                } else {
                    const helper = document.createElement("textarea");
                    helper.value = text;
                    helper.setAttribute("readonly", "");
                    helper.style.position = "fixed";
                    helper.style.opacity = "0";
                    document.body.appendChild(helper);
                    helper.select();
                    document.execCommand("copy");
                    helper.remove();
                }
            } catch {
                return;
            }

            const tooltip = trigger.closest("[data-copy-group]")?.querySelector(".copy-tooltip");
            tooltip?.classList.add("visible");
            window.setTimeout(() => tooltip?.classList.remove("visible"), 1800);
            trigger.setAttribute("aria-label", "Copied");
            window.setTimeout(() => trigger.setAttribute("aria-label", "Copy email"), 1800);
        });
    }
};

const setupUserMenus = () => {
    // Some workspace layouts expose the logout form directly in the topbar.
    // Normalize those headers so every signed-in dashboard gets the same account menu.
    document.querySelectorAll('.topbar').forEach((topbar) => {
        if (topbar.querySelector('.user')) return;
        const form = topbar.querySelector(':scope > form[action*="logout"]');
        if (!form) return;
        const user = document.createElement('div');
        user.className = 'user';
        user.innerHTML = '<span class="avatar">A</span><span class="user-name">Account<small>Signed in</small></span>';
        topbar.insertBefore(user, form);
        user.append(form);
    });
    document.querySelectorAll(".topbar .user").forEach((user) => {
        const form = user.querySelector(":scope > form");
        if (!form || user.querySelector(".user-menu")) return;
        const menu = document.createElement("details");
        menu.className = "user-menu";
        const summary = document.createElement("summary");
        const name = user.querySelector(".user-name")?.cloneNode(true);
        summary.append(user.querySelector(".avatar")?.cloneNode(true) || document.createTextNode("Account"));
        if (name) summary.append(name);
        summary.append(document.createTextNode("⌄"));
        const panel = document.createElement("div");
        panel.className = "user-menu-panel";
        form.classList.add("user-menu-form");
        panel.append(form);
        menu.append(summary, panel);
        user.querySelector(".avatar")?.remove();
        user.querySelector(".user-name")?.remove();
        user.append(menu);
    });
};

setupThemeToggle();
setupWorkspaceNavigation();
setupPublicNavigation();
setupForms();
setupFeedback();
setupCommandPalette();
setupCopyToClipboard();
setupUserMenus();
document.addEventListener("click", (event) => {
    const link = event.target.closest("a[href]");
    if (!link || event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if (link.target === "_blank" || link.origin !== window.location.origin || link.hash) return;
    document.body.classList.add("is-navigating");
});
window.addEventListener("pageshow", () => document.body.classList.remove("is-navigating"));
