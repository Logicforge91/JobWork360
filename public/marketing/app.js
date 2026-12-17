"use strict";

document.documentElement.classList.add("js");

const setupThemeToggle = () => {
    const root = document.documentElement;
    const saved = localStorage.getItem("jw-theme");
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
        localStorage.setItem("jw-theme", root.dataset.theme);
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

const setupSidebarCollapse = () => {
    const shell = document.querySelector('.shell');
    const sidebar = document.querySelector('.sidebar');
    if (!shell || !sidebar || sidebar.querySelector('.sidebar-collapse')) return;
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'sidebar-collapse';
    button.setAttribute('aria-controls', 'platform-nav');
    const apply = (collapsed) => {
        shell.classList.toggle('sidebar-collapsed', collapsed);
        button.setAttribute('aria-expanded', String(!collapsed));
        button.setAttribute('aria-label', collapsed ? 'Expand navigation' : 'Collapse navigation');
        button.innerHTML = collapsed ? '›' : '‹';
    };
    const saved = localStorage.getItem('jw-sidebar-collapsed') === '1';
    button.addEventListener('click', () => {
        const collapsed = !shell.classList.contains('sidebar-collapsed');
        localStorage.setItem('jw-sidebar-collapsed', collapsed ? '1' : '0');
        apply(collapsed);
    });
    sidebar.append(button);
    sidebar.querySelectorAll('nav a').forEach((link) => {
        link.dataset.short = (link.textContent.trim().replace(/[^a-z0-9]/gi, '')[0] || '•').toUpperCase();
        link.title = link.textContent.trim();
    });
    apply(saved);
};

const setupContextualAssistant = () => {
    if (document.body.classList.contains("auth-body")) return;
    if (document.querySelector('.jw-assistant')) return;
    const path = window.location.pathname.toLowerCase();
    const context = path.includes('inventory') ? 'inventory' : path.includes('job') ? 'job orders' : path.includes('notification') ? 'notifications' : path.includes('billing') || path.includes('gst') ? 'finance and compliance' : 'this workspace';
    const button = document.createElement('button');
    button.className = 'jw-assistant-trigger';
    button.type = 'button';
    button.setAttribute('aria-label', 'Open contextual assistant');
    button.innerHTML = '✦ <span>Assistant</span>';
    const panel = document.createElement('aside');
    panel.className = 'jw-assistant';
    panel.hidden = true;
    panel.innerHTML = `<div class="jw-assistant__head"><div><strong>JobWork360 Assistant</strong><small>Context: ${context}</small></div><button type="button" class="jw-assistant__close" aria-label="Close assistant">×</button></div><div class="jw-assistant__body"><div class="jw-assistant__notice">Preview mode · operational answers will use only your authorized workspace data.</div><div class="jw-assistant__messages"><p class="jw-assistant__welcome">What would you like help with?</p></div><div class="jw-assistant__suggestions"><button type="button">Explain this page</button><button type="button">Show pending actions</button><button type="button">Help me find a record</button></div><form class="jw-assistant__form"><input type="text" placeholder="Ask about ${context}…" aria-label="Ask the assistant"><button type="submit">Send</button></form></div>`;
    document.body.append(button, panel);
    const close = panel.querySelector('.jw-assistant__close');
    const messages = panel.querySelector('.jw-assistant__messages');
    const input = panel.querySelector('input');
    const open = () => { panel.hidden = false; input.focus(); };
    button.addEventListener('click', open);
    close.addEventListener('click', () => { panel.hidden = true; button.focus(); });
    panel.querySelectorAll('.jw-assistant__suggestions button').forEach((item) => item.addEventListener('click', () => {
        messages.insertAdjacentHTML('beforeend', `<p class="jw-assistant__user">${item.textContent}</p><p class="jw-assistant__reply">Assistant responses require the approved AI provider configuration. I can still guide you through the visible ${context} workflow.</p>`);
        messages.scrollTop = messages.scrollHeight;
    }));
    panel.querySelector('form').addEventListener('submit', (event) => {
        event.preventDefault();
        const value = input.value.trim();
        if (!value) return;
        messages.insertAdjacentHTML('beforeend', `<p class="jw-assistant__user"></p><p class="jw-assistant__reply">AI responses are not configured yet. Your question was kept in this page only; no data was sent externally.</p>`);
        messages.lastElementChild.previousElementSibling.textContent = value;
        input.value = '';
        messages.scrollTop = messages.scrollHeight;
    });
};

const setupLanguageSwitcher = () => {
    const topbar = document.querySelector('.topbar'); if (!topbar || topbar.querySelector('.jw-language')) return;
    const select = document.createElement('select'); select.className = 'jw-language'; select.setAttribute('aria-label', 'Language'); select.innerHTML = '<option value="en">EN</option><option value="kn">ಕನ್ನಡ</option><option value="hi">हिन्दी</option>';
    const current = localStorage.getItem('jw-locale') || document.documentElement.lang || 'en'; select.value = ['en','kn','hi'].includes(current) ? current : 'en';
    select.addEventListener('change', () => { localStorage.setItem('jw-locale', select.value); window.location.href = `/language/${select.value}`; });
    topbar.append(select);
};

const setupAdvancedTables = () => {
    document.querySelectorAll('.table-wrap table').forEach((table, index) => {
        if (table.dataset.enhanced === 'true' || !table.tHead || !table.tBodies.length) return;
        table.dataset.enhanced = 'true';
        const wrapper = table.closest('.table-wrap');
        const key = `jw-table:${location.pathname}:${index}`;
        const toolbar = document.createElement('div'); toolbar.className = 'jw-table-tools';
        const search = document.createElement('input'); search.type = 'search'; search.placeholder = 'Search this table…'; search.setAttribute('aria-label', 'Search table');
        const save = document.createElement('button'); save.type = 'button'; save.textContent = 'Save filter';
        const columns = document.createElement('details'); columns.className = 'jw-columns'; const summary = document.createElement('summary'); summary.textContent = 'Columns'; columns.append(summary);
        const menu = document.createElement('div'); menu.className = 'jw-columns__menu'; columns.append(menu);
        [...table.tHead.rows[0].cells].forEach((cell, column) => { const label = document.createElement('label'); const checkbox = document.createElement('input'); checkbox.type = 'checkbox'; checkbox.checked = true; checkbox.addEventListener('change', () => table.querySelectorAll(`tr > *:nth-child(${column + 1})`).forEach((item) => { item.hidden = !checkbox.checked; })); label.append(checkbox, document.createTextNode(cell.textContent.trim() || `Column ${column + 1}`)); menu.append(label); });
        const saved = document.createElement('select'); saved.setAttribute('aria-label', 'Saved table filters'); saved.innerHTML = '<option value="">Saved filters</option>';
        const stored = JSON.parse(localStorage.getItem(`${key}:filters`) || '[]'); stored.forEach((value) => saved.append(new Option(value, value)));
        const run = (value) => { const query = value.trim().toLowerCase(); [...table.tBodies[0].rows].forEach((row) => { row.hidden = query !== '' && !row.textContent.toLowerCase().includes(query); }); };
        search.addEventListener('input', () => run(search.value));
        save.addEventListener('click', () => { const value = search.value.trim(); if (!value || stored.includes(value)) return; stored.push(value); localStorage.setItem(`${key}:filters`, JSON.stringify(stored.slice(-10))); saved.append(new Option(value, value)); saved.value = value; });
        saved.addEventListener('change', () => { search.value = saved.value; run(saved.value); });
        toolbar.append(search, saved, columns, save); wrapper.parentNode.insertBefore(toolbar, wrapper);
    });
};

const setupNotificationPolling = () => {
    if (!location.pathname.includes('/notification-center')) return;
    const badge = document.createElement('span'); badge.className = 'jw-notification-badge'; badge.hidden = true; badge.setAttribute('aria-live', 'polite');
    const navLink = [...document.querySelectorAll('.sidebar nav a')].find((link) => link.textContent.trim().toLowerCase().includes('notification'));
    if (navLink) navLink.append(badge);
    const poll = async () => { try { const response = await fetch(`${location.pathname.replace(/\/$/, '')}/poll`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }); if (!response.ok) return; const data = await response.json(); badge.textContent = data.unread > 99 ? '99+' : String(data.unread); badge.hidden = !data.unread; } catch (_) {} };
    poll(); window.setInterval(poll, 30000);
};

const setupEmptyStates = () => {
    document.querySelectorAll('.table-wrap tbody tr').forEach((row) => {
        const cell = row.cells.length === 1 ? row.cells[0] : null;
        if (!cell || ! /no (.*records|.*items|.*match|pending|available|yet)/i.test(cell.textContent.trim())) return;
        cell.classList.add('jw-empty-cell');
        cell.innerHTML = `<div class="jw-empty"><div><strong>${cell.textContent.trim()}</strong><span>Try adjusting the filters or create a new record when authorized.</span></div></div>`;
    });
};

const setupJobViews = () => {
    if (!location.pathname.includes('/jobs') || document.querySelector('.jw-view-switcher')) return;
    const wrap = document.querySelector('.table-wrap'); const table = wrap?.querySelector('table');
    if (!wrap || !table) return;
    const switcher = document.createElement('div'); switcher.className = 'jw-view-switcher'; switcher.setAttribute('role', 'group'); switcher.setAttribute('aria-label', 'Job views');
    ['table', 'kanban', 'timeline', 'calendar'].forEach((view) => { const button = document.createElement('button'); button.type = 'button'; button.className = 'button' + (view === 'table' ? ' primary' : ' subtle'); button.textContent = view[0].toUpperCase() + view.slice(1); button.addEventListener('click', () => show(view)); switcher.append(button); });
    const rows = [...table.tBodies[0].rows].filter((row) => row.cells.length > 1 && !row.querySelector('.muted'));
    const panels = {};
    const card = (row) => `<article class="jw-kanban__card"><strong>${row.cells[0].textContent.trim()}</strong><small>Site ${row.cells[1]?.textContent.trim() || '—'} · Vendor ${row.cells[2]?.textContent.trim() || '—'}</small><time>${row.cells[5]?.textContent.trim() || 'Updated date unavailable'}</time></article>`;
    panels.kanban = document.createElement('div'); panels.kanban.className = 'jw-view-panel'; panels.kanban.hidden = true; panels.kanban.innerHTML = `<div class="jw-kanban">${['draft','submitted','approved','accepted','in_progress','partially_received','completed','closed'].map((state) => `<section class="jw-kanban__column"><h3>${state.replaceAll('_',' ')} <span>${rows.filter((r) => r.cells[4]?.textContent.trim() === state).length}</span></h3>${rows.filter((r) => r.cells[4]?.textContent.trim() === state).map(card).join('')}</section>`).join('')}</div>`;
    panels.timeline = document.createElement('div'); panels.timeline.className = 'jw-view-panel'; panels.timeline.hidden = true; panels.timeline.innerHTML = `<div class="jw-timeline">${rows.map((row) => `<div class="jw-timeline__item"><strong>${row.cells[0].textContent.trim()} · ${row.cells[4]?.textContent.trim() || 'status unavailable'}</strong><small>${row.cells[5]?.textContent.trim() || 'Updated date unavailable'}</small></div>`).join('') || '<div class="jw-empty">No job events on this page.</div>'}</div>`;
    panels.calendar = document.createElement('div'); panels.calendar.className = 'jw-view-panel'; panels.calendar.hidden = true; panels.calendar.innerHTML = `<div class="jw-calendar">${rows.map((row) => `<article><strong>${row.cells[0].textContent.trim()}</strong><span>Due date unavailable</span><small>${row.cells[4]?.textContent.trim() || 'status unavailable'}</small></article>`).join('') || '<div class="jw-empty">No jobs to schedule.</div>'}</div>`;
    Object.values(panels).forEach((panel) => wrap.parentNode.insertBefore(panel, wrap.nextSibling)); wrap.parentNode.insertBefore(switcher, wrap);
    const show = (view) => { wrap.hidden = view !== 'table'; Object.entries(panels).forEach(([name, panel]) => { panel.hidden = name !== view; }); switcher.querySelectorAll('button').forEach((button) => button.classList.toggle('primary', button.textContent.toLowerCase() === view)); };
};

const setupWizards = () => {
    document.querySelectorAll('[data-jw-wizard]').forEach((wizard) => {
        const steps = [...wizard.querySelectorAll('[data-wizard-step]')]; const markers = [...wizard.querySelectorAll('.jw-wizard__steps li')]; const previous = wizard.querySelector('[data-wizard-prev]'); const next = wizard.querySelector('[data-wizard-next]'); const submit = wizard.querySelector('[data-wizard-submit]'); let current = 0;
        const render = () => { steps.forEach((step, index) => { step.classList.toggle('is-active', index === current); }); markers.forEach((marker, index) => { marker.classList.toggle('is-active', index === current); marker.classList.toggle('is-complete', index < current); }); previous.disabled = current === 0; next.hidden = current === steps.length - 1; submit.hidden = current !== steps.length - 1; };
        const valid = () => [...steps[current].querySelectorAll('input,select,textarea')].every((field) => field.reportValidity());
        previous.addEventListener('click', () => { if (current > 0) { current -= 1; render(); } });
        next.addEventListener('click', () => { if (valid() && current < steps.length - 1) { current += 1; render(); wizard.scrollIntoView({ behavior: 'smooth', block: 'start' }); } });
        render();
    });
};

const setupQuickCreateDrawers = () => {
    document.querySelectorAll('a[href*="/jobs/create"]').forEach((link) => {
        if (link.dataset.quickCreate === 'true') return;
        link.dataset.quickCreate = 'true';
        link.addEventListener('click', async (event) => {
            if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            const drawer = document.createElement('aside'); drawer.className = 'jw-drawer'; drawer.innerHTML = '<div class="jw-drawer__head"><strong>Quick create job order</strong><button type="button" aria-label="Close drawer">×</button></div><div class="jw-drawer__body"><div class="jw-empty">Loading form…</div></div>';
            document.body.append(drawer); requestAnimationFrame(() => drawer.classList.add('is-open'));
            const close = () => { drawer.classList.remove('is-open'); setTimeout(() => drawer.remove(), 180); };
            drawer.querySelector('button').addEventListener('click', close);
            try {
                const response = await fetch(link.href, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' } });
                const html = await response.text(); const parsed = new DOMParser().parseFromString(html, 'text/html'); const form = parsed.querySelector('[data-jw-wizard]') || parsed.querySelector('form.job-form');
                if (!form) throw new Error('Form unavailable');
                drawer.querySelector('.jw-drawer__body').replaceChildren(form);
                setupWizards();
            } catch (error) { drawer.querySelector('.jw-drawer__body').innerHTML = '<p class="notice error">The quick-create form could not be loaded. Use the full create page.</p><a class="button primary" href="' + link.href + '">Open full page</a>'; }
        });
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
    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'command-trigger';
    trigger.setAttribute('aria-keyshortcuts', 'Control+K Meta+K');
    trigger.innerHTML = '<span>Search pages</span><kbd>Ctrl K</kbd>';
    document.querySelector('.topbar')?.append(trigger);
    let returnFocus = trigger;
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

    const close = () => { shell.hidden = true; document.body.classList.remove("nav-open"); returnFocus?.focus({ preventScroll: true }); };
    const open = (source = trigger) => { returnFocus = source; shell.hidden = false; input.value = ""; selected = 0; render(); input.focus(); };
    trigger.addEventListener('click', () => open(trigger));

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
setupSidebarCollapse();
setupContextualAssistant();
setupLanguageSwitcher();
setupAdvancedTables();
setupNotificationPolling();
setupEmptyStates();
setupJobViews();
setupWizards();
setupQuickCreateDrawers();
setupPublicNavigation();
setupForms();
setupFeedback();
setupCommandPalette();
setupUserMenus();
document.addEventListener("click", (event) => {
    const link = event.target.closest("a[href]");
    if (!link || event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if (link.target === "_blank" || link.origin !== window.location.origin || link.hash) return;
    document.body.classList.add("is-navigating");
});
window.addEventListener("pageshow", () => document.body.classList.remove("is-navigating"));
