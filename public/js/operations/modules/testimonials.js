// public/js/operations/modules/testimonials.js
//
// Website testimonials: search, show/hide, order, add, edit and delete. The server owns search, filtering,
// paging, limits and validation; this module renders what it returns.
//
// One native <dialog> holds the form and the delete confirmation. It asks before unsaved changes are lost,
// also when the browser's Back button leaves the tab.

const t = (key, replace = {}) =>
    Object.entries(replace).reduce(
        (text, [name, value]) => text.replace(`:${name}`, () => value),
        window.__(`operations_ui.testimonials.${key}`),
    );

const esc = (value) =>
    String(value ?? "").replace(/[&<>"']/g, (c) => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
    })[c]);

const DIALOG_ID = "testimonials-dialog";
const IMAGE_TYPES = ["image/jpeg", "image/png", "image/webp"];
const LANGUAGES = [["en", "english", "ltr"], ["ar", "arabic", "rtl"]];

const INPUT = "w-full rounded-lg border border-slate-400 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-2.5 text-base outline-none focus:ring-2 focus:ring-primary-500 aria-invalid:border-rose-500";
const LABEL = "block text-sm font-semibold mb-1";
const HINT = "text-xs text-slate-500 dark:text-slate-400 mt-1";
const BUTTON = "inline-flex min-h-11 items-center justify-center rounded-xl px-4 py-2 text-sm disabled:opacity-40";
const PRIMARY = `${BUTTON} font-bold bg-primary-600 text-white hover:bg-primary-700`;
const SECONDARY = `${BUTTON} font-semibold bg-slate-100 dark:bg-slate-800 enabled:hover:bg-slate-200 dark:enabled:hover:bg-slate-700`;
const DANGER = `${BUTTON} font-bold text-rose-700 dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-950/40`;

const state = { items: [], meta: null, search: "", status: "all", page: 1, timer: null, request: 0 };

/** item: null while adding. initial: the form as first shown. afterClose: leave the tab instead of restoring focus. */
const editor = { item: null, initial: "", trigger: null, afterClose: null, saving: false, objectUrl: null, conflict: null };

const locale = () => (document.documentElement.lang.startsWith("ar") ? "ar" : "en");
const localized = (texts) => texts[locale()] || texts.en || texts.ar || "";

// ─── List ────────────────────────────────────────────────────────────────

export async function initTestimonialsTab() {
    const search = document.getElementById("testimonials-search");
    const list = document.getElementById("testimonials-list");
    const root = list?.parentElement;
    if (!search || !root) return;

    Object.assign(state, { items: [], meta: null, search: "", status: "all", page: 1 });
    clearTimeout(state.timer);

    const scheduleSearch = () => {
        clearTimeout(state.timer);
        state.timer = setTimeout(() => {
            const text = search.value.trim();
            if (text === state.search) return;
            Object.assign(state, { search: text, page: 1 });
            load();
        }, 300);
    };
    // While a keyboard composes a word the text is unfinished: search when the word is committed.
    search.addEventListener("compositionstart", () => clearTimeout(state.timer));
    search.addEventListener("compositionend", scheduleSearch);
    search.addEventListener("input", (event) => {
        if (!event.isComposing) scheduleSearch();
    });

    root.addEventListener("click", (event) => {
        const button = event.target.closest("button");
        if (!button || button.disabled) return;
        const data = button.dataset;
        const item = state.items.find((candidate) => candidate.id === Number(data.id));

        if ("testimonialAdd" in data) openForm(null, button);
        else if (data.testimonialStatus) {
            Object.assign(state, { status: data.testimonialStatus, page: 1 });
            root.querySelectorAll("[data-testimonial-status]").forEach((el) => el.setAttribute("aria-pressed", String(el === button)));
            load();
        } else if (data.testimonialPage) {
            state.page = Number(data.testimonialPage);
            load();
        } else if ("testimonialRetry" in data) load();
        else if (data.testimonialAction === "edit") editItem(item.id, button);
        else if (data.testimonialAction === "delete") openDelete(item, button);
        else if (data.testimonialAction === "toggle") setVisibility(item, !item.is_active);
        else if (data.testimonialAction) move(item, data.testimonialAction);
    });

    await load();
}

/** Only the newest request may change the page. The previous rows stay, dimmed, until the answer arrives. */
async function load() {
    const request = ++state.request;
    const list = document.getElementById("testimonials-list");
    if (!list) return;
    list.setAttribute("aria-busy", "true");

    try {
        const params = { status: state.status, page: state.page };
        if (state.search) params.search = state.search;
        const { data, meta } = await OperationsAPI.getTestimonials(params);
        if (request !== state.request) return;
        Object.assign(state, { items: data, meta, page: meta.current_page });
        renderList();
    } catch (error) {
        if (request !== state.request) return;
        list.innerHTML = `<div class="glass-card rounded-2xl p-8 text-center">
            <p role="alert" class="mb-4 text-rose-600 dark:text-rose-400">${accessProblemHtml(error) ?? esc(t("load_failed"))}</p>
            <button type="button" data-testimonial-retry class="${SECONDARY}">${esc(t("retry"))}</button></div>`;
    } finally {
        if (request === state.request) list.removeAttribute("aria-busy");
    }
}

/** 401, 419 and 403 need another action than "try again". Null for every other error. */
function accessProblemHtml(error) {
    const link = ` <a href="/admin/login" target="_blank" rel="noopener" class="underline">${esc(t("sign_in"))}</a>`;

    return { 401: esc(t("session_expired")) + link, 419: esc(t("page_expired")), 403: esc(t("forbidden")) }[error?.status] ?? null;
}

function renderList() {
    const list = document.getElementById("testimonials-list");
    const pages = document.getElementById("testimonials-pages");
    const summary = document.getElementById("testimonials-summary");
    if (!list || !pages || !summary) return;
    const { meta, items } = state;
    const filtered = state.search !== "" || state.status !== "all";

    summary.textContent = [
        filtered ? t("results", { count: meta.found }) : t("summary", { shown: meta.shown, total: meta.total }),
        filtered && meta.total > 1 ? t("order_hint") : "",
    ].filter(Boolean).join(" · ");

    list.innerHTML = items.length
        ? `<ul class="space-y-3">${items.map((item) => cardHtml(item, filtered)).join("")}</ul>`
        : `<p class="glass-card rounded-2xl p-8 text-center text-slate-500">${esc(t(meta.total ? "no_results" : "empty"))}</p>`;

    const pageButton = (label, page, disabled) =>
        `<button type="button" data-testimonial-page="${page}" class="${SECONDARY}" ${disabled ? "disabled" : ""}>${esc(t(label))}</button>`;
    pages.innerHTML = meta.total_pages > 1
        ? pageButton("previous", meta.current_page - 1, meta.current_page <= 1)
            + `<span class="text-sm">${esc(t("page_of", { page: meta.current_page, total: meta.total_pages }))}</span>`
            + pageButton("next", meta.current_page + 1, meta.current_page >= meta.total_pages)
        : "";
}

const photoHtml = (item, size) =>
    item.photo_url
        ? `<img src="${esc(item.photo_url)}" alt="" loading="lazy" class="${size} shrink-0 rounded-full object-cover bg-slate-200 dark:bg-slate-700">`
        : `<span aria-hidden="true" class="${size} flex shrink-0 items-center justify-center rounded-full bg-primary-100 dark:bg-primary-900/40 text-lg font-bold text-primary-700 dark:text-primary-300">${esc([...localized(item.name)][0] ?? "")}</span>`;

function cardHtml(item, filtered) {
    const name = localized(item.name);
    const action = (kind, label, named, css = SECONDARY, disabled = false) =>
        `<button type="button" data-testimonial-action="${kind}" data-id="${item.id}" aria-label="${esc(t(named, { name }))}" class="${css}" ${disabled ? "disabled" : ""}>${label}</button>`;
    const order = filtered || state.meta.total < 2 ? "" : `<div class="flex gap-2">
        ${action("up", '<span aria-hidden="true">↑</span>', "move_up_named", `${SECONDARY} min-w-11`, item.id === state.meta.first_id)}
        ${action("down", '<span aria-hidden="true">↓</span>', "move_down_named", `${SECONDARY} min-w-11`, item.id === state.meta.last_id)}
    </div>`;

    return `
        <li class="glass-card rounded-2xl p-4 @lg:p-5">
            <div class="flex items-start gap-4">
                ${photoHtml(item, "h-12 w-12")}
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h3 class="font-bold break-words"><bdi>${esc(name)}</bdi></h3>
                        <span class="rounded-full px-2.5 py-0.5 text-xs font-bold ${item.is_active
                            ? "bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300"
                            : "bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200"}">${esc(t(item.is_active ? "shown" : "hidden"))}</span>
                    </div>
                    ${localized(item.role) ? `<p class="text-sm text-slate-500 dark:text-slate-400 break-words"><bdi>${esc(localized(item.role))}</bdi></p>` : ""}
                    <p role="img" aria-label="${esc(t("stars", { count: item.rating }))}" class="text-amber-500"><bdi dir="ltr">${"★".repeat(item.rating)}<span class="text-slate-300 dark:text-slate-600">${"★".repeat(Math.max(0, 5 - item.rating))}</span></bdi></p>
                    <p class="mt-1 text-sm line-clamp-3 break-words" dir="auto">${esc(localized(item.quote))}</p>
                </div>
            </div>
            <div class="mt-4 flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap gap-2">
                    ${action("edit", esc(t("edit")), "edit_named")}
                    ${action("toggle", esc(t(item.is_active ? "hide" : "show")), item.is_active ? "hide_named" : "show_named")}
                    ${action("delete", esc(t("delete")), "delete_named", DANGER)}
                </div>
                ${order}
            </div>
        </li>`;
}

/** Rows are rendered again after a change, so buttons are looked up, not remembered. */
function focusAction(id, action) {
    const button = document.querySelector(`[data-testimonial-action="${action}"][data-id="${id}"]:not(:disabled)`)
        ?? document.querySelector(`[data-testimonial-action="edit"][data-id="${id}"]`)
        ?? document.querySelector("[data-testimonial-add]");
    button?.focus();
}

async function rowRequest(item, action, request, message) {
    const list = document.getElementById("testimonials-list");
    if (list.hasAttribute("aria-busy")) return;
    list.setAttribute("aria-busy", "true");
    try {
        await request();
        OperationsUI.toast(esc(t(message)), "success");
    } catch (error) {
        OperationsUI.toast(accessProblemHtml(error) ?? esc(error.message || t("errors.failed")), "error");
    }
    await load();
    focusAction(item.id, action);
}

const move = (item, direction) => rowRequest(item, direction, () => OperationsAPI.moveTestimonial(item.id, direction), "moved");

const setVisibility = (item, visible) =>
    rowRequest(item, "toggle", () => OperationsAPI.setTestimonialVisibility(item.id, visible), "saved");

// ─── Dialog ──────────────────────────────────────────────────────────────

function dialog() {
    let el = document.getElementById(DIALOG_ID);
    if (el) return el;

    el = document.createElement("dialog");
    el.id = DIALOG_ID;
    el.setAttribute("aria-labelledby", `${DIALOG_ID}-title`);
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
        const { trigger, afterClose } = editor;
        Object.assign(editor, { item: null, initial: "", trigger: null, afterClose: null, conflict: null });
        releaseObjectUrl();
        removeEventListener("beforeunload", warnBeforeUnload);
        el.innerHTML = "";
        if (afterClose) afterClose();
        else if (trigger) trigger.id ? focusAction(trigger.id, trigger.action) : document.querySelector("[data-testimonial-add]")?.focus();
    });
    el.addEventListener("click", (event) => {
        if (event.target.closest("[data-close]")) {
            if (editor.saving) return;
            editor.afterClose = null;
            isDirty() ? askToDiscard() : el.close();
        } else if (event.target.closest("[data-discard]")) {
            el.close();
        } else if (event.target.closest("[data-use-theirs]")) {
            renderForm(editor.conflict);
        }
    });
    document.body.append(el);

    return el;
}

function show(title, body) {
    const el = dialog();
    el.innerHTML = `
        <div class="sticky top-0 z-10 flex items-center justify-between gap-4 border-b border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-4 sm:px-6 py-3">
            <h1 id="${DIALOG_ID}-title" class="text-lg font-bold">${esc(title)}</h1>
            <button type="button" data-close aria-label="${esc(t("close"))}" class="h-11 w-11 shrink-0 rounded-lg text-2xl leading-none hover:bg-slate-100 dark:hover:bg-slate-800">&times;</button>
        </div>${body}`;
    if (!el.open) el.showModal();

    return el;
}

/** The form is filled with what is stored now, not with what the list showed a while ago. */
async function editItem(id, button) {
    if (button.getAttribute("aria-busy")) return;
    button.setAttribute("aria-busy", "true");
    try {
        const { data } = await OperationsAPI.getTestimonial(id);
        if (button.isConnected) openForm(data, button);
    } catch (error) {
        OperationsUI.toast(accessProblemHtml(error) ?? esc(error.message || t("load_failed")), "error");
        load();
    } finally {
        button.removeAttribute("aria-busy");
    }
}

function openForm(item) {
    editor.trigger = item ? { id: item.id, action: "edit" } : {};
    editor.afterClose = null;
    addEventListener("beforeunload", warnBeforeUnload);
    renderForm(item);
}

const errorHtml = (name) => `<p id="${DIALOG_ID}-error-${name}" data-error-for="${name}" class="mt-1 text-sm text-rose-700 dark:text-rose-400"></p>`;

function bilingualHtml(field, item, { max, rows = 1, required = true, hint = "" }) {
    const optional = required ? "" : ` <span class="font-normal text-slate-500 dark:text-slate-400">(${esc(t("optional"))})</span>`;

    return `<fieldset>
        <legend class="${LABEL}">${esc(t(field))}${optional}</legend>
        <div class="grid gap-3 sm:grid-cols-2">${LANGUAGES.map(([code, language, dir]) => {
            const name = `${field}.${code}`;
            const value = esc(item?.[field][code]);
            const attributes = `id="${DIALOG_ID}-${name}" name="${field}[${code}]" data-name="${name}" lang="${code}" dir="${dir}" maxlength="${max}" ${required ? "required" : ""} aria-describedby="${DIALOG_ID}-error-${name}" class="${INPUT}"`;

            return `<div><label for="${DIALOG_ID}-${name}" class="mb-1 block text-xs font-semibold text-slate-500 dark:text-slate-400">${esc(t(language))}</label>
                ${rows > 1 ? `<textarea ${attributes} rows="${rows}">\n${value}</textarea>` : `<input type="text" ${attributes} value="${value}">`}
                ${errorHtml(name)}</div>`;
        }).join("")}</div>
        ${hint ? `<p class="${HINT}">${esc(hint)}</p>` : ""}
    </fieldset>`;
}

function renderForm(item) {
    const { limits } = state.meta;
    releaseObjectUrl();
    editor.item = item;
    editor.conflict = null;
    const rating = item?.rating ?? 5;

    const el = show(t(item ? "edit_title" : "add_title"), `
        <form class="p-4 sm:p-6 space-y-5" novalidate>
            <div data-alert role="alert"></div>
            ${bilingualHtml("name", item, { max: limits.name })}
            ${bilingualHtml("quote", item, { max: limits.quote, rows: 4 })}
            ${bilingualHtml("role", item, { max: limits.role, required: false, hint: t("role_hint") })}
            <fieldset>
                <legend class="${LABEL}">${esc(t("rating"))}</legend>
                <div class="flex flex-wrap gap-2" dir="ltr">${[1, 2, 3, 4, 5].map((value) => `
                    <label class="cursor-pointer">
                        <input type="radio" name="rating" value="${value}" class="peer sr-only" ${value === rating ? "checked" : ""}>
                        <span class="${SECONDARY} min-w-14 gap-1 peer-checked:bg-primary-600 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-primary-500">${value} <span aria-hidden="true">★</span></span>
                    </label>`).join("")}</div>
                ${errorHtml("rating")}
            </fieldset>
            <div>
                <p class="${LABEL}">${esc(t("photo"))} <span class="font-normal text-slate-500 dark:text-slate-400">(${esc(t("optional"))})</span></p>
                <div class="flex flex-wrap items-center gap-3">
                    <img data-preview ${item?.photo_url ? `src="${esc(item.photo_url)}"` : "hidden"} alt="" class="h-16 w-16 rounded-full object-cover bg-slate-200 dark:bg-slate-700">
                    <input id="${DIALOG_ID}-photo" name="photo" data-name="photo" type="file" accept="${IMAGE_TYPES.join(",")}" aria-describedby="${DIALOG_ID}-photo-hint ${DIALOG_ID}-error-photo" class="peer sr-only">
                    <label for="${DIALOG_ID}-photo" class="${SECONDARY} cursor-pointer peer-focus-visible:ring-2 peer-focus-visible:ring-primary-500">${esc(t(item?.photo_url ? "replace" : "upload"))}</label>
                    ${item?.photo_url ? `<label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="remove_photo" value="1" class="h-5 w-5 accent-primary-600"> ${esc(t("remove_photo"))}</label>` : ""}
                </div>
                <p id="${DIALOG_ID}-photo-hint" class="${HINT}">${esc(t("photo_hint", { size: limits.photo_megabytes }))}</p>
                ${errorHtml("photo")}
            </div>
            <label class="flex min-h-11 items-center gap-3 font-semibold">
                <input type="checkbox" role="switch" name="is_active" value="1" class="ops-switch" ${item?.is_active === false ? "" : "checked"}>
                <span>${esc(t("visible"))}</span>
            </label>
            <div>
                <div data-unsaved class="invisible mb-3 flex flex-wrap items-center justify-between gap-2">
                    <p id="${DIALOG_ID}-unsaved" class="text-sm font-semibold text-amber-800 dark:text-amber-300">${esc(t("unsaved"))}</p>
                    <button type="button" data-discard aria-describedby="${DIALOG_ID}-unsaved" class="${DANGER}">${esc(t("discard"))}</button>
                </div>
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" data-close class="${SECONDARY}">${esc(t("cancel"))}</button>
                    <button type="submit" class="${PRIMARY}">${esc(t("save"))}</button>
                </div>
            </div>
        </form>`);

    const form = el.querySelector("form");
    form.addEventListener("submit", save);
    form.addEventListener("input", (event) => {
        editor.afterClose = null; // Typing again means staying.
        setError(form, event.target.dataset.name ?? event.target.name, "");
        showUnsaved(false);
    });
    form.elements.photo.addEventListener("change", () => choosePhoto(form));
    form.elements.remove_photo?.addEventListener("change", () => {
        if (form.elements.remove_photo.checked) form.elements.photo.value = "";
        preview(form);
    });
    editor.initial = snapshot(form);
    form.querySelector("input")?.focus();
}

const snapshot = (form) =>
    JSON.stringify([...form.elements].filter((el) => el.name).map((el) =>
        el.type === "checkbox" || el.type === "radio" ? el.checked : el.type === "file" ? el.files.length : el.value));

const currentForm = () => document.querySelector(`#${DIALOG_ID} form[novalidate]`);
const isDirty = () => Boolean(currentForm()) && snapshot(currentForm()) !== editor.initial;

function warnBeforeUnload(event) {
    if (isDirty()) event.preventDefault();
}

/** Its space is reserved, so showing it never moves Cancel or Save under the pointer. */
const showUnsaved = (visible) => currentForm()?.querySelector("[data-unsaved]")?.classList.toggle("invisible", !visible);

function askToDiscard() {
    showUnsaved(true);
    currentForm()?.querySelector("[data-discard]")?.focus();
}

/** Called before another tab replaces this one. False: stay, and run `proceed` if the changes are discarded. */
export function leaveTestimonialsTab(proceed) {
    const el = document.getElementById(DIALOG_ID);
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
}

function releaseObjectUrl() {
    if (editor.objectUrl) URL.revokeObjectURL(editor.objectUrl);
    editor.objectUrl = null;
}

function preview(form) {
    releaseObjectUrl();
    const file = form.elements.photo.files[0];
    if (file) editor.objectUrl = URL.createObjectURL(file);
    const source = editor.objectUrl ?? (form.elements.remove_photo?.checked ? null : editor.item?.photo_url);
    const image = form.querySelector("[data-preview]");
    image.hidden = !source;
    if (source) image.src = source;
}

function choosePhoto(form) {
    const input = form.elements.photo;
    const file = input.files[0];
    const { photo_bytes, photo_megabytes } = state.meta.limits;
    const problem = !file ? "" : !IMAGE_TYPES.includes(file.type) ? t("errors.image_type") : file.size > photo_bytes ? t("errors.image_size", { size: photo_megabytes }) : "";

    if (problem) input.value = "";
    else if (file && form.elements.remove_photo) form.elements.remove_photo.checked = false;
    preview(form);
    setError(form, "photo", problem);
}

function setError(form, name, message) {
    const holder = [...form.querySelectorAll("[data-error-for]")].find((el) => el.dataset.errorFor === name);
    if (!holder) return false;
    holder.textContent = message;
    const control = form.querySelector(`[data-name="${name}"]`);
    message ? control?.setAttribute("aria-invalid", "true") : control?.removeAttribute("aria-invalid");

    return true;
}

/** `html` is trusted markup built in this file; `message` is escaped. */
function setAlert(form, message, html = "") {
    form.querySelector("[data-alert]").innerHTML = message || html
        ? `<div class="rounded-xl bg-rose-50 dark:bg-rose-950/40 px-4 py-3 text-sm font-semibold text-rose-800 dark:text-rose-200"><p>${esc(message)}</p>${html}</div>`
        : "";
}

async function save(event) {
    event.preventDefault();
    if (editor.saving) return;
    const form = event.currentTarget;
    const item = editor.item;

    if (item && !isDirty()) {
        dialog().close();
        OperationsUI.toast(esc(t("no_changes")), "info");
        return;
    }

    form.querySelectorAll("[data-error-for]").forEach((el) => setError(form, el.dataset.errorFor, ""));
    setAlert(form, "");
    showUnsaved(false);

    // The same checks the server makes, so both languages are pointed out at once without a round trip.
    const empty = [...form.querySelectorAll("[data-name][required]")].filter((el) => !el.value.trim());
    if (empty.length) {
        empty.forEach((el) => setError(form, el.dataset.name, t("errors.required")));
        setAlert(form, t("errors.fix"));
        empty[0].focus();
        return;
    }

    const body = new FormData(form);
    if (!form.elements.photo.files.length) body.delete("photo");
    body.set("is_active", form.elements.is_active.checked ? "1" : "0");
    if (item) body.set("version", item.version);

    const submit = form.querySelector("[type=submit]");
    editor.saving = true;
    submit.disabled = true;
    submit.textContent = t("saving");

    try {
        const { data } = await OperationsAPI.saveTestimonial(item?.id, body);
        editor.trigger = { id: data.id, action: "edit" };
        // A new one goes last: show the page it is on.
        if (!item) {
            const search = document.getElementById("testimonials-search");
            clearTimeout(state.timer);
            Object.assign(state, { search: "", status: "all", page: Math.ceil((state.meta.total + 1) / state.meta.per_page) });
            if (search) search.value = "";
            document.querySelectorAll("[data-testimonial-status]").forEach((el) => el.setAttribute("aria-pressed", String(el.dataset.testimonialStatus === "all")));
        }
        await load();
        editor.saving = false;
        dialog().close();
        OperationsUI.toast(esc(t("saved")), "success");
    } catch (error) {
        editor.saving = false;
        submit.disabled = false;
        submit.textContent = t("save");
        showSaveError(form, error);
    }
}

/** What was typed always stays in the form. */
function showSaveError(form, error) {
    if (error.code === "TESTIMONIAL_CONFLICT") {
        editor.conflict = error.data.errors.current;
        setAlert(form, error.message, `<button type="button" data-use-theirs class="mt-3 ${SECONDARY} text-slate-900 dark:text-slate-100">${esc(t("use_theirs"))}</button>`);
        return;
    }

    const access = accessProblemHtml(error);
    if (access) return setAlert(form, "", access);

    if (error.status === 422 && error.errors) {
        const unplaced = Object.entries(error.errors).filter(([name, messages]) => !setError(form, name, messages[0])).map(([, messages]) => messages[0]);
        setAlert(form, [t("errors.fix"), ...unplaced].join(" "));
        form.querySelector("[aria-invalid=true]")?.focus();
        return;
    }

    if (error.status === 413) return setError(form, "photo", t("errors.image_size", { size: state.meta.limits.photo_megabytes }));

    setAlert(form, error.status === 404 ? error.message : t("errors.failed"));
}

function openDelete(item) {
    const name = localized(item.name);
    editor.trigger = { id: item.id, action: "delete" };
    editor.afterClose = null;
    const el = show(t("delete_title"), `
        <div class="p-4 sm:p-6 space-y-4">
            <div data-alert role="alert"></div>
            <p>${esc(t("delete_warning", { name }))}</p>
            ${item.is_active ? `<p class="text-sm text-slate-500 dark:text-slate-400">${esc(t("delete_hint"))}</p>` : ""}
            <div class="flex flex-wrap justify-end gap-2">
                <button type="button" data-confirm="delete" class="${DANGER} me-auto">${esc(t("delete_confirm"))}</button>
                <button type="button" data-close autofocus class="${SECONDARY}">${esc(t("cancel"))}</button>
                ${item.is_active ? `<button type="button" data-confirm="hide" class="${PRIMARY}">${esc(t("hide_instead"))}</button>` : ""}
            </div>
        </div>`);
    el.querySelector("[autofocus]").focus();

    el.querySelectorAll("[data-confirm]").forEach((button) => button.addEventListener("click", async () => {
        if (editor.saving) return;
        editor.saving = true;
        const hide = button.dataset.confirm === "hide";
        try {
            await (hide ? OperationsAPI.setTestimonialVisibility(item.id, false) : OperationsAPI.deleteTestimonial(item.id));
            await load();
            editor.saving = false;
            el.close();
            OperationsUI.toast(esc(t(hide ? "saved" : "deleted")), "success");
        } catch (error) {
            editor.saving = false;
            el.querySelector("[data-alert]").innerHTML = `<p class="text-sm font-semibold text-rose-700 dark:text-rose-300">${accessProblemHtml(error) ?? esc(error.message || t("errors.failed"))}</p>`;
        }
    }));
}
