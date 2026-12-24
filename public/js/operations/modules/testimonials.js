// public/js/operations/modules/testimonials.js
//
// Website testimonials: search, filter, sort, show/hide, order, add, edit and delete, one or several. The server
// owns search, filtering, sorting, paging, limits and validation; this module renders what it returns.

import {
    DANGER, HINT, IMAGE_TYPES, LABEL, PRIMARY, SECONDARY,
    accessProblemHtml, bilingualHtml, checkboxHtml, clearErrors, dateText, errorHtml, esc, handleSelection,
    localized, recordDialog, renderBulkBar, requireFilled, setAlert, setError, showFormError, submitRowHtml, translator,
} from "./shared/records.js";

const t = translator("testimonials");
const access = (error) => accessProblemHtml(t, error);
const DIALOG_ID = "testimonials-dialog";

const state = { items: [], meta: null, search: "", status: "all", sort: "order", page: 1, timer: null, request: 0, selected: new Set() };

/** item: null while adding. */
const form_ = { item: null, objectUrl: null, conflict: null };

const dialog = recordDialog(DIALOG_ID, t, {
    onClosed: (trigger) => (trigger?.id ? focusAction(trigger.id, trigger.action) : document.querySelector("[data-testimonial-add]")?.focus()),
    onClick: (event) => {
        if (event.target.closest("[data-use-theirs]")) renderForm(form_.conflict);
    },
});

export const leaveTestimonialsTab = (proceed) => dialog.leave(proceed);

// ─── List ────────────────────────────────────────────────────────────────

export async function initTestimonialsTab() {
    const search = document.getElementById("testimonials-search");
    const list = document.getElementById("testimonials-list");
    const root = list?.parentElement;
    if (!search || !root) return;

    Object.assign(state, { items: [], meta: null, search: "", status: "all", sort: "order", page: 1 });
    state.selected.clear();
    clearTimeout(state.timer);

    const scheduleSearch = () => {
        clearTimeout(state.timer);
        state.timer = setTimeout(() => {
            const text = search.value.trim();
            if (text === state.search) return;
            Object.assign(state, { search: text, page: 1 });
            state.selected.clear();
            load();
        }, 300);
    };
    // While a keyboard composes a word the text is unfinished: search when the word is committed.
    search.addEventListener("compositionstart", () => clearTimeout(state.timer));
    search.addEventListener("compositionend", scheduleSearch);
    search.addEventListener("input", (event) => {
        if (!event.isComposing) scheduleSearch();
    });

    root.addEventListener("change", (event) => {
        if (event.target.matches("#testimonials-sort")) {
            Object.assign(state, { sort: event.target.value, page: 1 });
            state.selected.clear();
            load();
        } else if (handleSelection(event, state.items, state.selected)) {
            const { select } = event.target.dataset;
            renderList();
            document.querySelector(select ? `#testimonials-list [data-select="${select}"]` : "[data-select-all]")?.focus();
        }
    });
    root.addEventListener("click", (event) => {
        const button = event.target.closest("button");
        if (!button || button.disabled) return;
        const data = button.dataset;
        const item = state.items.find((candidate) => candidate.id === Number(data.id));

        if (data.bulk) openBulkDelete();
        else if ("testimonialAdd" in data) openForm(null);
        else if (data.testimonialStatus) {
            Object.assign(state, { status: data.testimonialStatus, page: 1 });
            state.selected.clear();
            root.querySelectorAll("[data-testimonial-status]").forEach((el) => el.setAttribute("aria-pressed", String(el === button)));
            load();
        } else if (data.testimonialPage) {
            state.page = Number(data.testimonialPage);
            state.selected.clear();
            load();
        } else if ("testimonialRetry" in data) load();
        else if (data.testimonialAction === "edit") editItem(item.id, button);
        else if (data.testimonialAction === "delete") openDelete(item);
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
        const params = { status: state.status, sort: state.sort, page: state.page };
        if (state.search) params.search = state.search;
        const { data, meta } = await OperationsAPI.getTestimonials(params);
        if (request !== state.request) return;
        Object.assign(state, { items: data, meta, page: meta.current_page });
        renderList();
    } catch (error) {
        if (request !== state.request) return;
        list.innerHTML = `<div class="glass-card rounded-2xl p-8 text-center">
            <p role="alert" class="mb-4 text-rose-600 dark:text-rose-400">${access(error) ?? esc(t("load_failed"))}</p>
            <button type="button" data-testimonial-retry class="${SECONDARY}">${esc(t("retry"))}</button></div>`;
    } finally {
        if (request === state.request) list.removeAttribute("aria-busy");
    }
}

function renderList() {
    const list = document.getElementById("testimonials-list");
    const pages = document.getElementById("testimonials-pages");
    const summary = document.getElementById("testimonials-summary");
    if (!list || !pages || !summary) return;
    const { meta, items } = state;
    const filtered = state.search !== "" || state.status !== "all";
    const ordered = !filtered && state.sort === "order";
    [...state.selected].forEach((id) => items.some((item) => item.id === id) || state.selected.delete(id));
    renderBulkBar(document.getElementById("testimonials-bulk"), t, items, state.selected,
        [{ action: "delete", label: t("delete_selected"), css: DANGER }]);

    summary.textContent = [
        filtered ? t("results", { count: meta.found }) : t("summary", { shown: meta.shown, total: meta.total }),
        !ordered && meta.total > 1 ? t("order_hint") : "",
    ].filter(Boolean).join(" · ");

    list.innerHTML = items.length
        ? `<ul class="space-y-3">${items.map((item) => cardHtml(item, ordered)).join("")}</ul>`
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

function cardHtml(item, ordered) {
    const name = localized(item.name);
    const action = (kind, label, named, css = SECONDARY, disabled = false) =>
        `<button type="button" data-testimonial-action="${kind}" data-id="${item.id}" aria-label="${esc(t(named, { name }))}" class="${css}" ${disabled ? "disabled" : ""}>${label}</button>`;
    const order = !ordered || state.meta.total < 2 ? "" : `<div class="flex gap-2">
        ${action("up", '<span aria-hidden="true">↑</span>', "move_up_named", `${SECONDARY} min-w-11`, item.id === state.meta.first_id)}
        ${action("down", '<span aria-hidden="true">↓</span>', "move_down_named", `${SECONDARY} min-w-11`, item.id === state.meta.last_id)}
    </div>`;

    return `
        <li class="glass-card rounded-2xl p-4 @lg:p-5">
            <div class="flex items-start gap-4">
                ${checkboxHtml(item.id, t("select_named", { name }), state.selected.has(item.id))}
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
                    <p class="${HINT}">${esc(t("added_on", { date: dateText(item.created_at) }))}${item.updated_at !== item.created_at ? ` · ${esc(t("updated_on", { date: dateText(item.updated_at) }))}` : ""}</p>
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
        OperationsUI.toast(access(error) ?? esc(error.message || t("errors.failed")), "error");
    }
    await load();
    focusAction(item.id, action);
}

const move = (item, direction) => rowRequest(item, direction, () => OperationsAPI.moveTestimonial(item.id, direction), "moved");

const setVisibility = (item, visible) =>
    rowRequest(item, "toggle", () => OperationsAPI.setTestimonialVisibility(item.id, visible), "saved");

// ─── Dialog ──────────────────────────────────────────────────────────────

/** The form is filled with what is stored now, not with what the list showed a while ago. */
async function editItem(id, button) {
    if (button.getAttribute("aria-busy")) return;
    button.setAttribute("aria-busy", "true");
    try {
        const { data } = await OperationsAPI.getTestimonial(id);
        if (button.isConnected) openForm(data, button);
    } catch (error) {
        OperationsUI.toast(access(error) ?? esc(error.message || t("load_failed")), "error");
        load();
    } finally {
        button.removeAttribute("aria-busy");
    }
}

function openForm(item) {
    renderForm(item);
}

function renderForm(item) {
    const { limits } = state.meta;
    releaseObjectUrl();
    Object.assign(form_, { item, conflict: null });
    const rating = item?.rating ?? 5;

    const el = dialog.show(t(item ? "edit_title" : "add_title"), `
        <form class="p-4 sm:p-6 space-y-5" novalidate>
            <div data-alert role="alert"></div>
            ${bilingualHtml(DIALOG_ID, t, "name", item?.name, { max: limits.name })}
            ${bilingualHtml(DIALOG_ID, t, "quote", item?.quote, { max: limits.quote, rows: 4 })}
            ${bilingualHtml(DIALOG_ID, t, "role", item?.role, { max: limits.role, required: false, hint: t("role_hint") })}
            <fieldset>
                <legend class="${LABEL}">${esc(t("rating"))}</legend>
                <div class="flex flex-wrap gap-2" dir="ltr">${[1, 2, 3, 4, 5].map((value) => `
                    <label class="cursor-pointer">
                        <input type="radio" name="rating" value="${value}" class="peer sr-only" ${value === rating ? "checked" : ""}>
                        <span class="${SECONDARY} min-w-14 gap-1 peer-checked:bg-primary-600 peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-primary-500">${value} <span aria-hidden="true">★</span></span>
                    </label>`).join("")}</div>
                ${errorHtml(DIALOG_ID, "rating")}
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
                ${errorHtml(DIALOG_ID, "photo")}
            </div>
            <label class="flex min-h-11 items-center gap-3 font-semibold">
                <input type="checkbox" role="switch" name="is_active" value="1" class="ops-switch" ${item?.is_active === false ? "" : "checked"}>
                <span>${esc(t("visible"))}</span>
            </label>
            ${submitRowHtml(DIALOG_ID, t)}
        </form>`);

    const form = el.querySelector("form");
    form.addEventListener("submit", save);
    form.elements.photo.addEventListener("change", () => choosePhoto(form));
    form.elements.remove_photo?.addEventListener("change", () => {
        if (form.elements.remove_photo.checked) form.elements.photo.value = "";
        preview(form);
    });
    dialog.editor.trigger = item ? { id: item.id, action: "edit" } : null;
    dialog.editor.cleanup = releaseObjectUrl;
    dialog.watch(form);
    form.querySelector("input")?.focus();
}

function releaseObjectUrl() {
    if (form_.objectUrl) URL.revokeObjectURL(form_.objectUrl);
    form_.objectUrl = null;
}

function preview(form) {
    releaseObjectUrl();
    const file = form.elements.photo.files[0];
    if (file) form_.objectUrl = URL.createObjectURL(file);
    const source = form_.objectUrl ?? (form.elements.remove_photo?.checked ? null : form_.item?.photo_url);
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

async function save(event) {
    event.preventDefault();
    const { editor } = dialog;
    if (editor.saving) return;
    const form = event.currentTarget;
    const { item } = form_;

    if (item && !dialog.isDirty()) {
        dialog.close();
        OperationsUI.toast(esc(t("no_changes")), "info");
        return;
    }

    clearErrors(form);
    dialog.showUnsaved(false);

    // The same checks the server makes, so both languages are pointed out at once without a round trip.
    if (!requireFilled(form, t)) return;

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
        // A new one goes last in the website order: show the page it is on.
        if (!item) {
            const search = document.getElementById("testimonials-search");
            clearTimeout(state.timer);
            Object.assign(state, { search: "", status: "all", sort: "order", page: Math.ceil((state.meta.total + 1) / state.meta.per_page) });
            if (search) search.value = "";
            document.getElementById("testimonials-sort").value = "order";
            document.querySelectorAll("[data-testimonial-status]").forEach((el) => el.setAttribute("aria-pressed", String(el.dataset.testimonialStatus === "all")));
        }
        await load();
        editor.saving = false;
        dialog.close();
        OperationsUI.toast(esc(t("saved")), "success");
    } catch (error) {
        editor.saving = false;
        submit.disabled = false;
        submit.textContent = t("save");

        if (error.code === "TESTIMONIAL_CONFLICT") {
            form_.conflict = error.data.errors.current;
            setAlert(form, error.message, `<button type="button" data-use-theirs class="mt-3 ${SECONDARY} text-slate-900 dark:text-slate-100">${esc(t("use_theirs"))}</button>`);
        } else if (error.status === 413) {
            setError(form, "photo", t("errors.image_size", { size: state.meta.limits.photo_megabytes }));
        } else {
            showFormError(form, t, error);
        }
    }
}

/** A confirmation dialog: Cancel has the focus, and it stays open with the reason if the request fails. */
function confirmDialog(title, body, buttons, requests) {
    const el = dialog.show(title, `
        <div class="p-4 sm:p-6 space-y-4">
            <div data-alert role="alert"></div>
            ${body}
            <div class="flex flex-wrap justify-end gap-2">
                ${buttons}
            </div>
        </div>`);
    el.querySelector("[autofocus]").focus();

    el.querySelectorAll("[data-confirm]").forEach((button) => button.addEventListener("click", async () => {
        const { editor } = dialog;
        if (editor.saving) return;
        editor.saving = true;
        const [request, message] = requests[button.dataset.confirm];
        try {
            await request();
            state.selected.clear();
            await load();
            editor.saving = false;
            el.close();
            OperationsUI.toast(esc(t(message)), "success");
        } catch (error) {
            editor.saving = false;
            el.querySelector("[data-alert]").innerHTML = `<p class="text-sm font-semibold text-rose-700 dark:text-rose-300">${access(error) ?? esc(error.message || t("errors.failed"))}</p>`;
        }
    }));
}

function openDelete(item) {
    dialog.editor.trigger = { id: item.id, action: "delete" };
    confirmDialog(t("delete_title"),
        `<p>${esc(t("delete_warning", { name: localized(item.name) }))}</p>
            ${item.is_active ? `<p class="text-sm text-slate-500 dark:text-slate-400">${esc(t("delete_hint"))}</p>` : ""}`,
        `<button type="button" data-confirm="delete" class="${DANGER} me-auto">${esc(t("delete_confirm"))}</button>
                <button type="button" data-close autofocus class="${SECONDARY}">${esc(t("cancel"))}</button>
                ${item.is_active ? `<button type="button" data-confirm="hide" class="${PRIMARY}">${esc(t("hide_instead"))}</button>` : ""}`,
        {
            delete: [() => OperationsAPI.deleteTestimonial(item.id), "deleted"],
            hide: [() => OperationsAPI.setTestimonialVisibility(item.id, false), "saved"],
        });
}

function openBulkDelete() {
    const ids = [...state.selected];
    dialog.editor.trigger = null;
    confirmDialog(t("bulk_delete_title"),
        `<p>${esc(t("bulk_delete_warning", { count: ids.length }))}</p>`,
        `<button type="button" data-confirm="delete" class="${DANGER} me-auto">${esc(t("delete_confirm"))}</button>
                <button type="button" data-close autofocus class="${SECONDARY}">${esc(t("cancel"))}</button>`,
        { delete: [() => OperationsAPI.deleteTestimonials(ids), "bulk_deleted"] });
}
