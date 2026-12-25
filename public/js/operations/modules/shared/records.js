// public/js/operations/modules/shared/records.js
//
// What the panel's lists have in common: translated texts, badges, pages, the form dialog with its unsaved-changes
// guard, bilingual fields, field errors and selecting several rows.

export const INPUT = "w-full rounded-lg border border-slate-400 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-2.5 text-base outline-none focus:ring-2 focus:ring-primary-500 aria-invalid:border-rose-500";
export const LABEL = "block text-sm font-semibold mb-1";
export const SUBLABEL = "mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400";
export const HINT = "text-xs text-slate-500 dark:text-slate-400 mt-1";
export const BUTTON = "inline-flex min-h-11 items-center justify-center rounded-xl px-4 py-2 text-sm disabled:opacity-40";
export const PRIMARY = `${BUTTON} font-bold bg-primary-600 text-white hover:bg-primary-700`;
export const SECONDARY = `${BUTTON} font-semibold bg-slate-100 dark:bg-slate-800 enabled:hover:bg-slate-200 dark:enabled:hover:bg-slate-700`;
export const DANGER = `${BUTTON} font-bold text-rose-700 dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-950/40`;
export const IMAGE_TYPES = ["image/jpeg", "image/png", "image/webp"];
const LANGUAGES = [["en", "english", "ltr"], ["ar", "arabic", "rtl"]];

export const esc = (value) =>
    String(value ?? "").replace(/[&<>"']/g, (c) => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
    })[c]);

export const locale = () => (document.documentElement.lang.startsWith("ar") ? "ar" : "en");
export const localized = (texts) => texts?.[locale()] || texts?.en || texts?.ar || "";

export const dateText = (iso) =>
    iso ? new Intl.DateTimeFormat(document.documentElement.lang, { dateStyle: "medium" }).format(new Date(iso)) : "";

export const translator = (section) => (key, replace = {}) =>
    Object.entries(replace).reduce(
        (text, [name, value]) => text.replace(`:${name}`, () => value),
        window.__(`operations_ui.${section}.${key}`),
    );

/** 401, 419 and 403 need another action than "try again". Null for every other error. */
export function accessProblemHtml(t, error) {
    const link = ` <a href="/admin/login" target="_blank" rel="noopener" class="underline">${esc(t("sign_in"))}</a>`;

    return { 401: esc(t("session_expired")) + link, 419: esc(t("page_expired")), 403: esc(t("forbidden")) }[error?.status] ?? null;
}

/** The same as plain text, for a short message. */
export const problemText = (t, error, fallback) =>
    ({ 401: t("session_expired"), 419: t("page_expired"), 403: t("forbidden") })[error?.status] ?? (error?.message || fallback);

// ─── Lists ───────────────────────────────────────────────────────────────

const common = translator("records");

export const TONES = {
    success: "bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300",
    danger: "bg-rose-100 text-rose-800 dark:bg-rose-900/40 dark:text-rose-300",
    warning: "bg-amber-100 text-amber-900 dark:bg-amber-900/40 dark:text-amber-200",
    info: "bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-300",
    muted: "bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200",
};

export const badgeHtml = (text, tone) =>
    `<span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-bold ${TONES[tone] ?? TONES.muted}">${esc(text)}</span>`;

export const emptyHtml = (text) => `<p class="glass-card rounded-2xl p-8 text-center text-slate-600 dark:text-slate-300">${esc(text)}</p>`;

/** The reason and a way to try again. The button carries [data-retry]. */
export const failedHtml = (error, text = common("load_failed")) => `<div class="glass-card rounded-2xl p-8 text-center">
    <p role="alert" class="mb-4 text-rose-700 dark:text-rose-400">${accessProblemHtml(common, error) ?? esc(text)}</p>
    <button type="button" data-retry class="${SECONDARY}">${esc(common("retry"))}</button></div>`;

/**
 * Previous, next and, with `sizes`, how many rows a page has. Buttons carry [data-page], the choice [data-page-size].
 * The keyboard stays on the button that was pressed, or on the other one when that has nowhere left to go.
 */
export function renderPager(holder, { page, pages, total = null, size = null, sizes = [] }) {
    if (!holder) return;
    const pressed = holder.contains(document.activeElement) ? document.activeElement.dataset : null;
    const button = (label, target, disabled) =>
        `<button type="button" data-page="${target}" data-way="${label}" class="${SECONDARY}" ${disabled ? "disabled" : ""}>${esc(common(label))}</button>`;
    const choice = sizes.length && (total === null || total > Math.min(...sizes))
        ? `<label class="flex items-center gap-2 text-sm">${esc(common("per_page"))}
            <select data-page-size class="min-h-11 rounded-xl border border-slate-400 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-2 text-base">${sizes.map((option) =>
                `<option ${option === size ? "selected" : ""}>${option}</option>`).join("")}</select></label>` : "";

    holder.innerHTML = (pages > 1 ? button("previous", page - 1, page <= 1)
        + `<span class="text-sm tabular-nums">${esc(common("page_of", { page, total: pages }))}</span>`
        + button("next", page + 1, page >= pages) : "") + choice;

    if (!pressed) return;
    const target = "pageSize" in pressed ? holder.querySelector("[data-page-size]")
        : holder.querySelector(`[data-way="${pressed.way}"]:not(:disabled)`) ?? holder.querySelector("[data-way]:not(:disabled)");
    target?.focus({ preventScroll: true });
}

/** The pager is under the list: after turning the page, the first row is what to look at. */
export const showListTop = (list) => {
    if (list && list.getBoundingClientRect().top < 0) list.scrollIntoView({ block: "start" });
};

export const PAGE_SIZES = [10, 20, 50, 100];

/**
 * A list that the server searches and pages. Answers show(page): without a page it loads the current one again.
 *
 * load({ search, page, per_page }) asks the server; draw(rows, result) shows the answer. Only the newest request may
 * change the page, and the previous rows stay, dimmed, until its answer arrives.
 */
export function pagedList({ list, pager, search = null, summary = null, sizes = PAGE_SIZES, size = 20, load, draw, failed = null }) {
    const state = { page: 1, size, text: search?.value.trim() ?? "", request: 0, timer: null };

    async function show(page = state.page) {
        if (!list.isConnected) return;
        const request = ++state.request;
        list.setAttribute("aria-busy", "true");

        try {
            const result = await load({ search: state.text, page, per_page: state.size });
            if (request !== state.request || !list.isConnected) return;
            const pages = result.meta.pagination;
            // The last row of the last page is gone.
            if (!result.data.length && page > 1) return show(Math.max(1, Math.min(page - 1, pages.total_pages)));
            state.page = pages.current_page;
            draw(result.data, result);
            if (summary) summary.textContent = common("results", { count: pages.total });
            renderPager(pager, { page: state.page, pages: pages.total_pages, total: pages.total, size: state.size, sizes });
        } catch (error) {
            if (request !== state.request || !list.isConnected) return;
            console.error("List failed:", error);
            pager.innerHTML = "";
            if (summary) summary.textContent = "";
            failed ? failed(error) : (list.innerHTML = failedHtml(error));
            list.querySelector("[data-retry]")?.addEventListener("click", () => show());
        } finally {
            if (request === state.request) list.removeAttribute("aria-busy");
        }
    }

    const schedule = () => {
        clearTimeout(state.timer);
        state.timer = setTimeout(() => {
            if (search.value.trim() === state.text) return;
            state.text = search.value.trim();
            show(1);
        }, 300);
    };
    // While a keyboard composes a word the text is unfinished: search when the word is committed.
    search?.addEventListener("compositionstart", () => clearTimeout(state.timer));
    search?.addEventListener("compositionend", schedule);
    search?.addEventListener("input", (event) => event.isComposing || schedule());

    pager.addEventListener("click", (event) => {
        const button = event.target.closest("[data-page]");
        if (button) show(Number(button.dataset.page)).then(() => showListTop(list));
    });
    pager.addEventListener("change", (event) => {
        if (!event.target.matches("[data-page-size]")) return;
        state.size = Number(event.target.value);
        show(1);
    });

    return show;
}

/**
 * Filters that are not needed every time sit in a panel that a button unfolds. The button says how many are on.
 * Markup: [data-filters-toggle] (aria-controls = the panel's id) and [data-filters-reset], both inside `root`.
 *
 * Answers a function to call when the filters changed: (how many of the folded ones are on, is any filter on).
 */
export const filterButtonsHtml = (panelId) => `
    <button type="button" data-filters-toggle aria-expanded="false" aria-controls="${panelId}" class="${SECONDARY}">${esc(common("filters"))}</button>
    <button type="button" data-filters-reset hidden class="${BUTTON} font-semibold underline">${esc(common("reset"))}</button>`;

export function wireFilters(root, onReset) {
    const toggle = root.querySelector("[data-filters-toggle]");
    const reset = root.querySelector("[data-filters-reset]");
    if (!toggle) return () => {};
    const panel = document.getElementById(toggle.getAttribute("aria-controls"));

    toggle.addEventListener("click", () => {
        panel.hidden = !panel.hidden;
        toggle.setAttribute("aria-expanded", String(!panel.hidden));
    });
    reset.addEventListener("click", () => {
        onReset();
        toggle.focus();
    });

    return (folded, any = folded > 0) => {
        toggle.textContent = folded ? common("filters_on", { count: folded }) : common("filters");
        reset.hidden = !any;
    };
}

// ─── Form fields ─────────────────────────────────────────────────────────

export const errorHtml = (prefix, name) =>
    `<p id="${prefix}-error-${name}" data-error-for="${name}" class="mt-1 text-sm text-rose-700 dark:text-rose-400"></p>`;

/** One box per language, side by side when there is room. */
export function bilingualHtml(prefix, t, field, values, { max, rows = 1, required = true, hint = "" }) {
    const optional = required ? "" : ` <span class="font-normal text-slate-500 dark:text-slate-400">(${esc(t("optional"))})</span>`;

    return `<fieldset>
        <legend class="${LABEL}">${esc(t(field))}${optional}</legend>
        <div class="grid gap-3 sm:grid-cols-2">${LANGUAGES.map(([code, language, dir]) => {
            const name = `${field}.${code}`;
            const value = esc(values?.[code]);
            const attributes = `id="${prefix}-${name}" name="${field}[${code}]" data-name="${name}" lang="${code}" dir="${dir}" maxlength="${max}" ${required ? "required" : ""} aria-describedby="${prefix}-error-${name}" class="${INPUT}"`;

            return `<div><label for="${prefix}-${name}" class="${SUBLABEL}">${esc(t(language))}</label>
                ${rows > 1 ? `<textarea ${attributes} rows="${rows}">\n${value}</textarea>` : `<input type="text" ${attributes} value="${value}">`}
                ${errorHtml(prefix, name)}</div>`;
        }).join("")}</div>
        ${hint ? `<p class="${HINT}">${esc(hint)}</p>` : ""}
    </fieldset>`;
}

export function setError(form, name, message) {
    const holder = [...form.querySelectorAll("[data-error-for]")].find((el) => el.dataset.errorFor === name);
    if (!holder) return false;
    holder.textContent = message;
    const control = form.querySelector(`[data-name="${name}"]`);
    message ? control?.setAttribute("aria-invalid", "true") : control?.removeAttribute("aria-invalid");

    return true;
}

export const clearErrors = (form) => {
    form.querySelectorAll("[data-error-for]").forEach((el) => setError(form, el.dataset.errorFor, ""));
    setAlert(form, "");
};

/** `html` is trusted markup built by the caller; `message` is escaped. */
export function setAlert(form, message, html = "") {
    form.querySelector("[data-alert]").innerHTML = message || html
        ? `<div class="rounded-xl bg-rose-50 dark:bg-rose-950/40 px-4 py-3 text-sm font-semibold text-rose-800 dark:text-rose-200"><p>${esc(message)}</p>${html}</div>`
        : "";
}

/** Marks what the browser can already tell is empty. False when something is. */
export function requireFilled(form, t) {
    const empty = [...form.querySelectorAll("[data-name][required]")].filter((el) => !el.value.trim());
    if (!empty.length) return true;
    empty.forEach((el) => setError(form, el.dataset.name, t("errors.required")));
    setAlert(form, t("errors.fix"));
    empty[0].focus();

    return false;
}

/** 422, access problems and everything else. What was typed always stays in the form. */
export function showFormError(form, t, error) {
    const access = accessProblemHtml(t, error);
    if (access) return setAlert(form, "", access);

    if (error.status === 422 && error.errors) {
        const unplaced = Object.entries(error.errors).filter(([name, messages]) => !setError(form, name, messages[0])).map(([, messages]) => messages[0]);
        setAlert(form, [t("errors.fix"), ...unplaced].join(" "));
        form.querySelector("[aria-invalid=true]")?.focus();
        return;
    }

    setAlert(form, error.status === 404 || error.status === 409 ? error.message : t("errors.failed"));
}

export const submitRowHtml = (prefix, t) => `
    <div>
        <div data-unsaved class="invisible mb-3 flex flex-wrap items-center justify-between gap-2">
            <p id="${prefix}-unsaved" class="text-sm font-semibold text-amber-800 dark:text-amber-300">${esc(t("unsaved"))}</p>
            <button type="button" data-discard aria-describedby="${prefix}-unsaved" class="${DANGER}">${esc(t("discard"))}</button>
        </div>
        <div class="flex flex-wrap justify-end gap-2">
            <button type="button" data-close class="${SECONDARY}">${esc(t("cancel"))}</button>
            <button type="submit" class="${PRIMARY}">${esc(t("save"))}</button>
        </div>
    </div>`;

// ─── Dialog ──────────────────────────────────────────────────────────────

/**
 * One native <dialog> per tab. A form inside it that was `watch`ed is not lost without asking: Esc, the close
 * button, another tab, Back and reload all go through here.
 *
 * `editor.afterClose` runs instead of `onClosed` (leaving the tab). `editor.saving` keeps the dialog open.
 */
export function recordDialog(id, t, { onClosed, onClick }) {
    const editor = { initial: null, saving: false, afterClose: null, trigger: null, cleanup: null };

    const element = () => {
        let el = document.getElementById(id);
        if (el) return el;

        el = document.createElement("dialog");
        el.id = id;
        el.setAttribute("aria-labelledby", `${id}-title`);
        el.className = "rate-dialog glass-card rounded-2xl shadow-2xl w-[calc(100%-1rem)] max-w-2xl p-0 text-slate-900 dark:text-slate-100";

        // Esc and the back gesture. While saving, the result must stay visible.
        el.addEventListener("cancel", (event) => {
            if (event.target !== el) return; // A closed file picker also fires `cancel`.
            if (editor.saving || isDirty()) {
                event.preventDefault();
                if (!editor.saving) askToDiscard();
            }
        });
        el.addEventListener("close", () => {
            const { trigger, afterClose, cleanup } = editor;
            Object.assign(editor, { initial: null, trigger: null, afterClose: null, cleanup: null });
            cleanup?.();
            removeEventListener("beforeunload", warnBeforeUnload);
            el.innerHTML = "";
            afterClose ? afterClose() : onClosed(trigger);
        });
        el.addEventListener("click", (event) => {
            if (event.target.closest("[data-close]")) {
                if (editor.saving) return;
                editor.afterClose = null;
                isDirty() ? askToDiscard() : el.close();
            } else if (event.target.closest("[data-discard]")) {
                el.close();
            } else {
                onClick?.(event);
            }
        });
        document.body.append(el);

        return el;
    };

    const form = () => document.querySelector(`#${id} form[data-watched]`);
    const snapshot = (node) =>
        JSON.stringify([...node.elements].filter((el) => el.name).map((el) =>
            [el.name, el.type === "checkbox" || el.type === "radio" ? el.checked : el.type === "file" ? el.files.length : el.value]));
    const isDirty = () => Boolean(form()) && snapshot(form()) !== editor.initial;
    const warnBeforeUnload = (event) => {
        if (isDirty()) event.preventDefault();
    };
    /** Its space is reserved, so showing it never moves Cancel or Save under the pointer. */
    const showUnsaved = (visible) => form()?.querySelector("[data-unsaved]")?.classList.toggle("invisible", !visible);
    const askToDiscard = () => {
        showUnsaved(true);
        form()?.querySelector("[data-discard]")?.focus();
    };

    return {
        editor,
        element,
        isDirty,
        showUnsaved,

        show(title, body) {
            const el = element();
            el.innerHTML = `
                <div class="sticky top-0 z-10 flex items-center justify-between gap-4 border-b border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-4 sm:px-6 py-3">
                    <h1 id="${id}-title" class="text-lg font-bold">${esc(title)}</h1>
                    <button type="button" data-close aria-label="${esc(t("close"))}" class="h-11 w-11 shrink-0 rounded-lg text-2xl leading-none hover:bg-slate-100 dark:hover:bg-slate-800">&times;</button>
                </div>${body}`;
            if (!el.open) el.showModal();

            return el;
        },

        /** Call once the form is filled: from here on, changes are protected. */
        watch(node) {
            node.dataset.watched = "";
            editor.initial = snapshot(node);
            addEventListener("beforeunload", warnBeforeUnload);
            node.addEventListener("input", (event) => {
                editor.afterClose = null; // Typing again means staying.
                setError(node, event.target.dataset.name ?? event.target.name, "");
                showUnsaved(false);
            });
        },

        close() {
            element().close();
        },

        /** Before another tab replaces this one. False: stay, and run `proceed` if the changes are discarded. */
        leave(proceed) {
            const el = document.getElementById(id);
            if (!el?.open) return true;
            if (editor.saving) return false;

            if (isDirty()) {
                editor.afterClose = proceed;
                askToDiscard();
                return false;
            }

            editor.afterClose = () => {};
            el.close();

            return true;
        },
    };
}

// ─── Selecting several rows ──────────────────────────────────────────────

export const checkboxHtml = (id, label, checked) => `
    <label class="flex h-11 w-8 shrink-0 cursor-pointer items-center justify-center">
        <input type="checkbox" data-select="${id}" ${checked ? "checked" : ""} aria-label="${esc(label)}" class="h-5 w-5 accent-primary-600">
    </label>`;

/** "Select all" above the list and, once something is selected, what can be done with it. */
export function renderBulkBar(holder, t, items, selected, actions) {
    if (!items.length) {
        holder.innerHTML = "";
        return;
    }
    const all = items.every((item) => selected.has(item.id));

    holder.innerHTML = `
        <div class="flex flex-wrap items-center gap-2 px-4 @lg:px-5">
            <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-semibold">
                <span class="flex w-8 justify-center"><input type="checkbox" data-select-all ${all ? "checked" : ""} class="h-5 w-5 accent-primary-600"></span>
                ${esc(t("select_all"))}
            </label>
            ${selected.size ? `<span role="status" class="text-sm">${esc(t("selected", { count: selected.size }))}</span>
                ${actions.map(({ action, label, css }) => `<button type="button" data-bulk="${action}" class="${css}">${esc(label)}</button>`).join("")}` : ""}
        </div>`;
    const box = holder.querySelector("[data-select-all]");
    box.indeterminate = !all && selected.size > 0;
}

/** Keeps `selected` and the checkboxes in step. True when the event was about selecting. */
export function handleSelection(event, items, selected) {
    const box = event.target.closest("[data-select], [data-select-all]");
    if (!box) return false;

    if ("selectAll" in box.dataset) items.forEach((item) => (box.checked ? selected.add(item.id) : selected.delete(item.id)));
    else box.checked ? selected.add(Number(box.dataset.select)) : selected.delete(Number(box.dataset.select));

    return true;
}
