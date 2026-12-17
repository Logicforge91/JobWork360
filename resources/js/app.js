(() => {
    "use strict";

    /* ============================================================================
     Configuration
     ============================================================================ */

    const CONFIG = {
        toastDuration: 5000,
        confirmTimeout: 30000,
        debounceDelay: 300,
    };

    /* ============================================================================
     DOM helpers
     ============================================================================ */

    const $ = (selector, root = document) => root.querySelector(selector);
    const $$ = (selector, root = document) =>
        Array.from(root.querySelectorAll(selector));

    const createElement = (tag, attrs = {}, children = []) => {
        const el = document.createElement(tag);
        Object.entries(attrs).forEach(([key, value]) => {
            if (key === "className") el.className = value;
            else if (key === "innerHTML") el.innerHTML = value;
            else if (key.startsWith("on") && typeof value === "function") {
                el.addEventListener(key.slice(2).toLowerCase(), value);
            } else {
                el.setAttribute(key, value);
            }
        });
        children.forEach((child) => {
            if (typeof child === "string")
                el.appendChild(document.createTextNode(child));
            else if (child) el.appendChild(child);
        });
        return el;
    };

    const escapeHtml = (text) => {
        const div = document.createElement("div");
        div.textContent = text;
        return div.innerHTML;
    };

    /* ============================================================================
     Toast notification system
     ============================================================================ */

    let toastContainer = null;

    const ensureToastContainer = () => {
        if (toastContainer) return toastContainer;
        toastContainer = createElement("div", {
            className: "toast-container",
            "aria-label": "Notifications",
            "aria-live": "polite",
        });
        document.body.appendChild(toastContainer);
        return toastContainer;
    };

    const dismissToast = (toast) => {
        toast.classList.add("toast-dismissing");
        setTimeout(() => toast.remove(), 300);
    };

    const showToast = (
        message,
        type = "success",
        duration = CONFIG.toastDuration,
    ) => {
        const container = ensureToastContainer();
        const iconMap = {
            success:
                '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>',
            error: '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line></svg>',
            warning:
                '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12" y2="17"></line></svg>',
        };

        const toast = createElement(
            "div",
            {
                className: `toast ${type}`,
                role: "alert",
                "aria-atomic": "true",
            },
            [
                createElement("div", {
                    className: "toast-icon",
                    innerHTML: iconMap[type] || iconMap.success,
                    "aria-hidden": "true",
                }),
                createElement("div", {}, [message]),
                createElement("button", {
                    className: "toast-close",
                    "aria-label": "Dismiss notification",
                    onclick: () => dismissToast(toast),
                }),
            ],
        );

        container.appendChild(toast);

        if (duration > 0) {
            setTimeout(() => dismissToast(toast), duration);
        }

        return toast;
    };

    const showSuccess = (message, duration) =>
        showToast(message, "success", duration);
    const showError = (message, duration) =>
        showToast(message, "error", duration);
    const showWarning = (message, duration) =>
        showToast(message, "warning", duration);

    /* ============================================================================
     Confirm dialog (replaces browser confirm)
     ============================================================================ */

    const showConfirm = (message, onConfirm, onCancel) => {
        const backdrop = createElement("div", {
            className: "fixed inset-0 z-50 flex items-center justify-center",
            "aria-hidden": "true",
        });
        const dialog = createElement(
            "div",
            {
                className:
                    "bg-white border border-line rounded-lg shadow-xl p-6 max-w-md w-full mx-4 animate-[slideIn_0.3s_ease]",
            },
            [
                createElement(
                    "p",
                    { className: "mb-6 text-base text-gray-700" },
                    [message],
                ),
                createElement("div", { className: "flex justify-end gap-3" }, [
                    createElement(
                        "button",
                        {
                            className: "button button-outline",
                            onclick: () => {
                                document.body.removeChild(backdrop);
                                if (onCancel) onCancel();
                            },
                        },
                        ["Cancel"],
                    ),
                    createElement(
                        "button",
                        {
                            className: "button button-primary",
                            onclick: () => {
                                document.body.removeChild(backdrop);
                                if (onConfirm) onConfirm();
                            },
                        },
                        ["Confirm"],
                    ),
                ]),
            ],
        );

        backdrop.appendChild(dialog);
        document.body.appendChild(backdrop);

        // Focus confirm button for accessibility
        const confirmBtn = dialog.querySelector(".button-primary");
        if (confirmBtn) confirmBtn.focus();

        // ESC to cancel
        const onKey = (e) => {
            if (e.key === "Escape") {
                document.body.removeChild(backdrop);
                document.removeEventListener("keydown", onKey);
                if (onCancel) onCancel();
            }
        };
        document.addEventListener("keydown", onKey);

        // Click backdrop to cancel
        backdrop.addEventListener("click", (e) => {
            if (e.target === backdrop) {
                document.body.removeChild(backdrop);
                document.removeEventListener("keydown", onKey);
                if (onCancel) onCancel();
            }
        });
    };

    /* ============================================================================
     Copy to clipboard
     ============================================================================ */

    const initCopyToClipboard = () => {
        $$("[data-copy]").forEach((trigger) => {
            const text = trigger.getAttribute("data-copy");
            const group = trigger.closest("[data-copy-group]");
            const tooltip = group ? group.querySelector(".copy-tooltip") : null;

            const copy = async () => {
                if (!text || !navigator.clipboard) return false;
                try {
                    await navigator.clipboard.writeText(text);
                    if (tooltip) {
                        tooltip.classList.add("visible");
                        setTimeout(
                            () => tooltip.classList.remove("visible"),
                            1800,
                        );
                    }
                    const aria = trigger.getAttribute("aria-label");
                    trigger.setAttribute("aria-label", "Copied");
                    setTimeout(
                        () =>
                            trigger.setAttribute("aria-label", aria || "Copy"),
                        1800,
                    );
                    showSuccess("Copied to clipboard", 2000);
                    return true;
                } catch (err) {
                    console.error("Clipboard copy failed", err);
                    showError("Failed to copy");
                    return false;
                }
            };

            trigger.addEventListener("click", (e) => {
                e.preventDefault();
                copy();
            });

            trigger.addEventListener("keydown", (e) => {
                if (e.key === "Enter" || e.key === " ") {
                    e.preventDefault();
                    copy();
                }
            });
        });
    };

    /* ============================================================================
     Form enhancements: loading states, AJAX submit, validation UI
     ============================================================================ */

    const setButtonBusy = (button, busy) => {
        if (!button) return;
        const spinner =
            button.querySelector(".btn-spinner") ||
            button.querySelector("[data-spinner]");
        const textEl = button.querySelector("[data-btn-text]") || button;
        const originalText =
            button.getAttribute("data-original-text") || textEl.textContent;

        if (busy) {
            if (!button.getAttribute("data-original-text")) {
                button.setAttribute("data-original-text", textEl.textContent);
            }
            button.setAttribute("aria-busy", "true");
            button.disabled = true;
            if (spinner) spinner.style.display = "inline-flex";
            textEl.textContent = "Working…";
        } else {
            button.removeAttribute("aria-busy");
            button.disabled = false;
            if (spinner) spinner.style.display = "none";
            textEl.textContent = originalText;
        }
    };

    const initFormLoadingStates = () => {
        $$("form").forEach((form) => {
            const submitBtn = form.querySelector(
                'button[type="submit"], input[type="submit"]',
            );
            if (!submitBtn) return;

            form.addEventListener("submit", () => {
                // Only show loading if not a data-confirm form (confirm handles its own disabling)
                if (!form.dataset.confirm) {
                    setButtonBusy(submitBtn, true);
                }
            });

            // Restore button if page comes back from cache (failed submission)
            window.addEventListener(
                "pageshow",
                (event) => {
                    if (event.persisted) setButtonBusy(submitBtn, false);
                },
                { once: true },
            );
        });
    };

    const initConfirmForms = () => {
        $$("form[data-confirm]").forEach((form) => {
            form.addEventListener("submit", (event) => {
                if (!window.confirm(form.dataset.confirm || "Are you sure?")) {
                    event.preventDefault();
                    return;
                }
                if (form.dataset.submitting === "true") {
                    event.preventDefault();
                    return;
                }
                form.dataset.submitting = "true";
                const buttons = form.querySelectorAll('button[type="submit"]');
                buttons.forEach((btn) => (btn.disabled = true));
            });
        });

        window.addEventListener("pageshow", () => {
            $$("form[data-confirm]").forEach((form) => {
                delete form.dataset.submitting;
                form.querySelectorAll('button[type="submit"]').forEach(
                    (btn) => (btn.disabled = false),
                );
            });
        });
    };

    /* ============================================================================
     Auto-dismiss server-rendered alerts
     ============================================================================ */

    const initAutoDismissAlerts = () => {
        [
            ...$$(".auth-status"),
            ...$$(".auth-errors"),
            ...$$(".notice"),
        ].forEach((banner) => {
            setTimeout(() => {
                banner.style.opacity = "0";
                banner.style.transform = "translateY(-6px)";
                banner.style.transition =
                    "opacity 0.3s ease, transform 0.3s ease";
                setTimeout(() => {
                    if (banner.parentNode) banner.remove();
                }, 300);
            }, 6000);
        });
    };

    /* ============================================================================
     Mobile sidebar navigation
     ============================================================================ */

    const initMobileSidebar = () => {
        const toggle = $(".nav-toggle");
        const sidebar = $("#platform-nav") || $(".sidebar");
        const overlay = $(".sidebar-overlay");

        if (!toggle || !sidebar) return;

        const setOpen = (open) => {
            toggle.setAttribute("aria-expanded", String(open));
            if (sidebar.classList.contains("sidebar")) {
                sidebar.classList.toggle("open", open);
            } else {
                sidebar.classList.toggle("expanded", open);
            }
            if (overlay) overlay.classList.toggle("visible", open);
            if (open) {
                document.body.style.overflow = "hidden";
                toggle.focus();
            } else {
                document.body.style.overflow = "";
            }
        };

        toggle.addEventListener("click", () => {
            const expanded = toggle.getAttribute("aria-expanded") === "true";
            setOpen(!expanded);
        });

        if (overlay) {
            overlay.addEventListener("click", () => setOpen(false));
        }

        // Close on Escape
        document.addEventListener("keydown", (e) => {
            if (e.key === "Escape") {
                const isOpen = toggle.getAttribute("aria-expanded") === "true";
                if (isOpen) setOpen(false);
            }
        });

        // Close sidebar nav links on click (mobile)
        sidebar.querySelectorAll("a").forEach((link) => {
            link.addEventListener("click", () => {
                if (window.innerWidth <= 768) setOpen(false);
            });
        });
    };

    /* ============================================================================
     Skip link focus management
     ============================================================================ */

    const initSkipLinks = () => {
        $$(".skip-link").forEach((link) => {
            link.addEventListener("click", (e) => {
                const href = link.getAttribute("href");
                if (!href || !href.startsWith("#")) return;
                const target = document.querySelector(href);
                if (target) {
                    e.preventDefault();
                    target.setAttribute("tabindex", "-1");
                    target.focus({ preventScroll: true });
                }
            });
        });
    };

    /* ============================================================================
     Form field validation UI
     ============================================================================ */

    const initFieldValidation = () => {
        $$(
            'input[aria-invalid="true"], select[aria-invalid="true"], textarea[aria-invalid="true"]',
        ).forEach((field) => {
            const form = field.closest("form");
            if (!form) return;

            const showFieldError = () => {
                field.classList.add("error");
                field.setAttribute("aria-invalid", "true");
            };

            const clearFieldError = () => {
                field.classList.remove("error");
                field.removeAttribute("aria-invalid");
            };

            field.addEventListener("input", clearFieldError);
            field.addEventListener("change", clearFieldError);

            form.addEventListener("submit", (event) => {
                if (!field.checkValidity()) {
                    event.preventDefault();
                    showFieldError();
                    field.focus();
                    const firstError = field.form.querySelector(
                        'input[aria-invalid="true"], select[aria-invalid="true"], textarea[aria-invalid="true"]',
                    );
                    if (firstError)
                        firstError.scrollIntoView({
                            behavior: "smooth",
                            block: "center",
                        });
                }
            });
        });
    };

    /* ============================================================================
     Relative time formatting (data-timestamp)
     ============================================================================ */

    const formatRelativeTime = (date) => {
        const now = new Date();
        const diff = now - date;
        const seconds = Math.floor(diff / 1000);
        const minutes = Math.floor(seconds / 60);
        const hours = Math.floor(minutes / 60);
        const days = Math.floor(hours / 24);

        if (days > 0) return `${days}d ago`;
        if (hours > 0) return `${hours}h ago`;
        if (minutes > 0) return `${minutes}m ago`;
        if (seconds > 0) return `${seconds}s ago`;
        return "just now";
    };

    const initRelativeTimes = () => {
        $$("[data-timestamp]").forEach((el) => {
            const timestamp = el.getAttribute("data-timestamp");
            if (!timestamp) return;
            const date = new Date(timestamp);
            if (isNaN(date.getTime())) return;
            el.textContent = formatRelativeTime(date);
            el.setAttribute("title", date.toLocaleString());
        });
    };

    /* ============================================================================
     Keyboard shortcuts
     ============================================================================ */

    const initKeyboardShortcuts = () => {
        document.addEventListener("keydown", (e) => {
            // Skip to content with /
            if (
                e.key === "/" &&
                !e.target.matches("input, textarea, [contenteditable]")
            ) {
                e.preventDefault();
                const main = $("#main");
                if (main) {
                    main.setAttribute("tabindex", "-1");
                    main.focus({ preventScroll: true });
                }
            }

            // Escape closes modals/dialogs and sidebars
            if (e.key === "Escape") {
                const toggle = $(".nav-toggle");
                if (toggle && toggle.getAttribute("aria-expanded") === "true") {
                    toggle.click();
                }
            }
        });
    };

    /* ============================================================================
     Smooth scroll for anchor links
     ============================================================================ */

    const initSmoothScroll = () => {
        document.addEventListener("click", (e) => {
            const link = e.target.closest('a[href^="#"]');
            if (!link) return;
            const target = document.querySelector(link.getAttribute("href"));
            if (target) {
                e.preventDefault();
                target.scrollIntoView({ behavior: "smooth", block: "start" });
            }
        });
    };

    /* ============================================================================
     Initialize everything
     ============================================================================ */

    const init = () => {
        initCopyToClipboard();
        initFormLoadingStates();
        initConfirmForms();
        initAutoDismissAlerts();
        initMobileSidebar();
        initSkipLinks();
        initFieldValidation();
        initRelativeTimes();
        initKeyboardShortcuts();
        initSmoothScroll();

        // Mark DOM as enhanced
        document.documentElement.classList.add("js-enhanced");
    };

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", init);
    } else {
        init();
    }

    // Expose for use in Blade templates
    window.JobWork360 = {
        showToast,
        showSuccess,
        showError,
        showWarning,
        showConfirm,
        copyToClipboard: async (text) => {
            try {
                await navigator.clipboard.writeText(text);
                showSuccess("Copied to clipboard", 2000);
                return true;
            } catch (err) {
                showError("Failed to copy");
                return false;
            }
        },
    };
})();
