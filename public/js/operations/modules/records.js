// public/js/operations/modules/records.js
//
// Draws any records screen from what the server describes: list, filters, sorting, several-at-once, details,
// the form and the confirmations. No screen has rules of its own here (app/Records/Screens does).

import {
    DANGER, HINT, IMAGE_TYPES, INPUT, LABEL, PRIMARY, SECONDARY, SUBLABEL,
    badgeHtml, checkboxHtml, clearErrors, emptyHtml, errorHtml, esc, failedHtml, filterButtonsHtml, handleSelection,
    problemText, recordDialog, renderBulkBar, renderPager, setAlert, setError, showFormError, showListTop, submitRowHtml,
    translator, wireFilters,
} from "./shared/records.js";
import { lookupHtml, wireLookup } from "./shared/lookup.js";

const t = translator("records");
const DIALOG_ID = "records-dialog";
const BASE = "/admin/operations/records";
const CONTROL = "min-h-11 rounded-xl border border-slate-400 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-2 text-base";
const BUTTONS = { primary: PRIMARY, danger: DANGER, default: SECONDARY };

const state = { key: null, meta: null, rows: [], search: "", filters: {}, sort: "", page: 1, size: null, timer: null, request: 0, markFilters: () => {}, selected: new Set() };
/** What the open dialog is about: the record as the server described it, and the action being confirmed. */
const open = { record: null, fields: [], action: null, ids: null, urls: [] };

const dialog = recordDialog(DIALOG_ID, t, {
    onClosed: (trigger) => (trigger ? focusRow(trigger) : document.querySelector("[data-record-add]")?.focus()),
    onClick: onDialogClick,
});

export const leaveRecordsScreen = (proceed) => dialog.leave(proceed);

const root = () => document.getElementById("records-root");
const url = (path = "") => `${BASE}/${state.key}${path}`;

async function send(path, body) {
    const response = await fetch(url(path), {
        method: "POST",
        headers: { Accept: "application/json", "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').content },
        body,
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        const error = new Error(data.message || "");
        Object.assign(error, { errors: data.errors ?? null, code: data.code ?? null, status: response.status });
        throw error;
    }

    return data;
}

// ─── List ────────────────────────────────────────────────────────────────

export async function initRecordsScreen(key, openId = null) {
    if (!root()) return;
    const filters = openId?.includes("=") ? Object.fromEntries(new URLSearchParams(openId)) : {};
    Object.assign(state, { key, meta: null, rows: [], search: "", filters: { ...filters }, sort: "", page: 1, size: null });
    state.selected.clear();
    clearTimeout(state.timer);

    const element = root();
    element.addEventListener("click", onListClick);
    element.addEventListener("change", onListChange);
    // While a keyboard composes a word the text is unfinished: search when the word is committed.
    element.addEventListener("compositionstart", () => clearTimeout(state.timer));
    element.addEventListener("compositionend", scheduleSearch);
    element.addEventListener("input", (event) => {
        if (!event.isComposing) scheduleSearch(event);
    });

    await load();
    if (openId && state.key === key) {
        // The address goes back to the plain screen, so closing the details leaves no trace.
        history.replaceState(history.state, "", `#${key}`);
        if (/^\d+$/.test(openId)) openDetail(Number(openId));
    }
}

function scheduleSearch(event) {
    if (!event.target.matches("#records-search")) return;
    clearTimeout(state.timer);
    state.timer = setTimeout(() => {
        const text = event.target.value.trim();
        if (text === state.search) return;
        state.search = text;
        reload();
    }, 300);
}

function reload() {
    state.page = 1;
    state.selected.clear();
    load();
}

/** Only the newest request may change the page. The previous rows stay, dimmed, until the answer arrives. */
async function load() {
    const request = ++state.request;
    const key = state.key;
    const element = root();
    element?.querySelector("#records-list")?.setAttribute("aria-busy", "true");

    const params = new URLSearchParams({ page: state.page });
    if (state.search) params.set("search", state.search);
    if (state.sort) params.set("sort", state.sort);
    if (state.size) params.set("per_page", state.size);
    Object.entries(state.filters).forEach(([name, value]) => params.set(`filters[${name}]`, value));

    try {
        const { data, meta } = await OperationsAPI.request(`${BASE}/${key}?${params}`, "GET", null, 20_000);
        if (request !== state.request || !root()) return;
        const first = !state.meta;
        Object.assign(state, { rows: data, meta, page: meta.current_page, size: meta.per_page });
        if (first) renderShell();
        renderList();
    } catch (error) {
        if (request !== state.request || !root()) return;
        const target = root().querySelector("#records-list") ?? root();
        target.innerHTML = failedHtml(error);
    } finally {
        if (request === state.request) root()?.querySelector("#records-list")?.removeAttribute("aria-busy");
    }
}

const lookupSource = (name) => async (search, page) => {
    const { data, meta } = await OperationsAPI.request(url(`/lookup/${name}?${new URLSearchParams({ search, page })}`));

    return { items: data, more: meta.has_more };
};

function wireLookups(element, onPick) {
    element.querySelectorAll("[data-lookup-name]:not([data-wired])").forEach((holder) => {
        holder.dataset.wired = "";
        wireLookup(holder.querySelector("[data-lookup]"), lookupSource(holder.dataset.lookupName), { onPick: (item) => onPick?.(holder, item) });
    });
}

const chosen = (filter) => state.filters[filter.key] ?? filter.default;

function filterHtml(filter) {
    const name = `filter:${filter.key}`;
    const label = (control) => `<label class="grid gap-1 text-sm font-semibold">${esc(filter.label)}${control}</label>`;

    if (filter.lookup) {
        const id = `records-filter-${filter.key}`;
        return `<div class="grid gap-1 text-sm font-semibold" data-lookup-name="${esc(filter.lookup)}" data-filter="${esc(filter.key)}"><label for="${id}">${esc(filter.label)}</label>
            ${lookupHtml({ id, value: filter.selected?.value ?? "", text: filter.selected?.label ?? "", placeholder: t("all"), hiddenAttributes: `data-record-control="${esc(name)}"` })}</div>`;
    }
    if (filter.type === "date") return label(`<input type="date" dir="ltr" value="${esc(chosen(filter))}" data-record-control="${esc(name)}" class="${CONTROL} w-full">`);

    return label(selectHtml(name, filter.default === "" ? [{ value: "", label: t("all") }, ...filter.options] : filter.options, chosen(filter)));
}

const selectHtml = (name, options, value) => `
    <select data-record-control="${esc(name)}" class="${CONTROL} w-full">${options.map((option) =>
        `<option value="${esc(option.value)}" ${option.value === value ? "selected" : ""}>${esc(option.label)}</option>`).join("")}</select>`;

/** One or two filters are simply there. Of more, the first stays and the others fold away. */
const foldedFilters = () => (state.meta.filters.length > 2 ? state.meta.filters.slice(1) : []);

function markFilters() {
    const on = (filter) => chosen(filter) !== filter.default;
    state.markFilters(foldedFilters().filter(on).length, state.meta.filters.some(on));
}

function renderShell() {
    const { meta } = state;
    const folded = foldedFilters();
    const visible = meta.filters.slice(0, meta.filters.length - folded.length);

    root().innerHTML = `
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0 space-y-1">
                <h2 class="text-2xl font-bold tracking-tight">${esc(meta.title)}</h2>
                <p class="text-slate-500 dark:text-slate-400">${esc(meta.description)}</p>
            </div>
            ${meta.can_create ? `<button type="button" data-record-add class="w-full @md:w-auto ${PRIMARY}"><span aria-hidden="true">+</span>&nbsp;${esc(meta.add_label)}</button>` : ""}
        </div>
        <search data-record-filters class="block space-y-3">
            <div class="flex flex-wrap items-end gap-3">
                <div class="min-w-0 flex-1 basis-60 @xl:max-w-sm">
                    <label for="records-search" class="mb-1 block text-sm font-semibold">${esc(t("search"))}</label>
                    <input id="records-search" type="search" enterkeyhint="search" autocomplete="off" maxlength="100" dir="auto" class="w-full ${CONTROL}">
                </div>
                ${visible.map((filter) => `<div class="w-48 max-w-full max-@sm:w-full">${filterHtml(filter)}</div>`).join("")}
                ${meta.sorts.length > 1 ? `<label class="grid w-48 max-w-full gap-1 text-sm font-semibold max-@sm:w-full">${esc(t("sort"))}${selectHtml("sort", meta.sorts, state.sort || meta.sorts[0].value)}</label>` : ""}
                ${folded.length ? filterButtonsHtml("records-filters") : ""}
            </div>
            <div id="records-filters" hidden class="glass-card grid gap-4 rounded-2xl p-4 @md:grid-cols-2 @3xl:grid-cols-3">${folded.map(filterHtml).join("")}</div>
        </search>
        <p id="records-summary" role="status" class="text-sm text-slate-500 dark:text-slate-400"></p>
        <div id="records-bulk"></div>
        <div id="records-list" class="space-y-3 aria-busy:opacity-60"></div>
        <nav id="records-pages" aria-label="${esc(t("pages"))}" class="flex flex-wrap items-center justify-center gap-3"></nav>`;

    const filters = root().querySelector("[data-record-filters]");
    state.markFilters = wireFilters(filters, () => {
        state.filters = {};
        // Drawn again from the defaults; what was typed in the search stays.
        state.meta.filters.forEach((filter) => { filter.selected = null; });
        const typed = filters.querySelector("#records-search").value;
        renderShell();
        root().querySelector("#records-search").value = typed;
        root().querySelector("[data-filters-toggle]").click();
        root().querySelector("[data-filters-toggle]").focus();
        reload();
    });
    wireLookups(filters, (holder, item) => {
        state.filters[holder.dataset.filter] = item ? String(item.value) : "";
        reload();
    });
}

function renderList() {
    const { meta, rows } = state;
    const element = root();
    element.querySelector("#records-summary").textContent = t("results", { count: meta.found });
    [...state.selected].forEach((id) => rows.some((row) => row.id === id) || state.selected.delete(id));
    renderBulkBar(element.querySelector("#records-bulk"), t, meta.bulk.length ? rows : [], state.selected,
        meta.bulk.map((action) => ({ action: action.key, label: action.label, css: BUTTONS[action.tone] })));

    element.querySelector("#records-list").innerHTML = rows.length
        ? `<ul class="space-y-3">${rows.map(cardHtml).join("")}</ul>`
        : emptyHtml(t("empty"));

    renderPager(element.querySelector("#records-pages"), { page: meta.current_page, pages: meta.total_pages, total: meta.found, size: meta.per_page, sizes: meta.page_sizes });
    markFilters();
}

const badgesHtml = (badges = []) => badges.map(([text, tone]) => badgeHtml(text, tone)).join("");

function cardHtml(row) {
    const button = (kind, label) =>
        `<button type="button" data-record-${kind}="${row.id}" aria-label="${esc(`${label}: ${row.title}`)}" class="${SECONDARY}">${esc(label)}</button>`;

    return `
        <li class="glass-card rounded-2xl p-4 @lg:p-5">
            <div class="flex items-start gap-3">
                ${state.meta.bulk.length ? checkboxHtml(row.id, `${t("select")}: ${row.title}`, state.selected.has(row.id)) : ""}
                ${row.image ? `<img src="${esc(row.image)}" alt="" loading="lazy" class="h-12 w-12 shrink-0 rounded-xl object-cover bg-slate-200 dark:bg-slate-700">` : ""}
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h3 class="font-bold break-words"><bdi>${esc(row.title)}</bdi></h3>
                        ${badgesHtml(row.badges)}
                    </div>
                    ${row.subtitle ? `<p class="text-sm text-slate-500 dark:text-slate-400 break-words"><bdi>${esc(row.subtitle)}</bdi></p>` : ""}
                    ${row.lines?.length ? `<dl class="mt-2 grid gap-x-4 gap-y-1 text-sm @md:grid-cols-2">${row.lines.map(([label, value]) =>
                        `<div class="flex gap-1"><dt class="shrink-0 text-slate-500 dark:text-slate-400">${esc(label)}:</dt><dd class="break-words min-w-0"><bdi>${esc(value)}</bdi></dd></div>`).join("")}</dl>` : ""}
                </div>
            </div>
            <div class="mt-3 flex flex-wrap gap-2">
                ${button("view", t("view"))}
                ${row.can_edit ? button("edit", t("edit")) : ""}
            </div>
        </li>`;
}

const focusRow = ({ id, kind }) =>
    (root()?.querySelector(`[data-record-${kind}="${id}"]`) ?? root()?.querySelector("[data-record-add]"))?.focus();

function onListChange(event) {
    const control = event.target.closest("[data-record-control]");
    if (event.target.matches("[data-page-size]")) {
        state.size = Number(event.target.value);
        reload();
    } else if (control) {
        const [type, name] = control.dataset.recordControl.split(":");
        type === "sort" ? (state.sort = control.value) : (state.filters[name] = control.value);
        reload();
    } else if (handleSelection(event, state.rows, state.selected)) {
        const { select } = event.target.dataset;
        renderList();
        root().querySelector(select ? `[data-select="${select}"]` : "[data-select-all]")?.focus();
    }
}

function onListClick(event) {
    const button = event.target.closest("button");
    if (!button || button.disabled) return;
    const data = button.dataset;

    if ("recordAdd" in data) openForm(null);
    else if ("retry" in data) load();
    else if (data.page) {
        state.page = Number(data.page);
        state.selected.clear();
        load().then(() => showListTop(root()?.querySelector("#records-list")));
    } else if (data.recordView) openDetail(Number(data.recordView));
    else if (data.recordEdit) openForm(Number(data.recordEdit));
    else if (data.bulk) {
        open.record = null;
        dialog.editor.trigger = null;
        openAction(state.meta.bulk.find((action) => action.key === data.bulk), [...state.selected]);
    }
}

// ─── Dialog ──────────────────────────────────────────────────────────────

async function fetchRecord(id) {
    try {
        const { data } = await OperationsAPI.request(url(id === null ? "/new" : `/${id}`), "GET", null, 20_000);
        return data;
    } catch (error) {
        OperationsUI.toast(problemText(t, error, t("load_failed")), "error");
        load();
        return null;
    }
}

let fetching = false;
async function withRecord(id, then) {
    if (fetching) return;
    fetching = true;
    const record = await fetchRecord(id);
    fetching = false;
    if (record && root()) then(record);
}

const openForm = (id) => withRecord(id, (record) => {
    dialog.editor.trigger = id === null ? null : { id, kind: "edit" };
    renderForm(record);
});

const openDetail = (id) => withRecord(id, (record) => {
    dialog.editor.trigger = { id, kind: "view" };
    renderDetail(record);
});

function releaseUrls() {
    open.urls.splice(0).forEach((objectUrl) => URL.revokeObjectURL(objectUrl));
}

function valueHtml(value, type) {
    if (type === "html") return `<div class="ops-prose break-words" dir="auto">${value}</div>`; // sanitised by the server
    if (type === "image") return value ? `<img src="${esc(value)}" alt="" class="max-h-48 rounded-xl">` : "—";
    if (type === "images") return value?.length ? `<div class="flex flex-wrap gap-2">${value.map((src) => `<img src="${esc(src)}" alt="" class="h-24 w-24 rounded-xl object-cover">`).join("")}</div>` : "—";
    if (type === "link") return value ? `<a href="${esc(value[1])}" target="_blank" rel="noopener" class="underline break-all">${esc(value[0])}</a>` : "—";
    if (type === "color") return value ? `<span class="inline-flex items-center gap-2"><span class="h-4 w-4 rounded border" style="background:${esc(value)}"></span><bdi dir="ltr">${esc(value)}</bdi></span>` : "—";

    return `<bdi class="whitespace-pre-line">${esc(value === null || value === "" ? "—" : value)}</bdi>`;
}

function tableHtml(table) {
    const cell = (row, value, index) => `<td class="px-3 py-2 align-top">${index === 0 && row.url
        ? `<a href="${esc(row.url)}" class="underline" data-record-link><bdi>${esc(value)}</bdi></a>`
        : `<bdi>${esc(value)}</bdi>`}</td>`;

    return `<section>
        <h2 class="mb-2 font-bold">${esc(table.title)}</h2>
        ${table.rows.length ? `<div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800" tabindex="0">
            <table class="w-full text-sm">
                <thead class="bg-slate-100 dark:bg-slate-800"><tr>${table.columns.map((column) => `<th scope="col" class="px-3 py-2 text-start font-semibold">${esc(column)}</th>`).join("")}</tr></thead>
                <tbody>${table.rows.map((row) => `<tr class="border-t border-slate-200 dark:border-slate-800">${row.cells.map((value, index) => cell(row, value, index)).join("")}</tr>`).join("")}</tbody>
            </table></div>
            ${table.more ? `<p class="${HINT}">${esc(t("more_rows", { count: table.more }))}</p>` : ""}`
        : `<p class="text-sm text-slate-500">${esc(t("no_rows"))}</p>`}
    </section>`;
}

function renderDetail(record) {
    open.record = record;
    const { sections = [], tables = [] } = record.detail;
    const el = dialog.show(record.title, `
        <div class="p-4 sm:p-6 space-y-6">
            ${record.image ? `<img src="${esc(record.image)}" alt="" class="h-32 w-32 rounded-2xl object-cover">` : ""}
            ${sections.map((section) => `<section>
                <h2 class="mb-2 font-bold">${esc(section.title)}</h2>
                <dl class="grid gap-3 text-sm sm:grid-cols-2">${section.items.map(([label, value, type]) =>
                    `<div class="min-w-0 ${["html", "images"].includes(type) ? "sm:col-span-2" : ""}"><dt class="text-xs font-semibold text-slate-500 dark:text-slate-400">${esc(label)}</dt><dd class="break-words">${valueHtml(value, type)}</dd></div>`).join("")}</dl>
            </section>`).join("")}
            ${tables.map(tableHtml).join("")}
            ${record.blocked ? `<p class="rounded-xl bg-amber-50 dark:bg-amber-950/40 px-4 py-3 text-sm text-amber-900 dark:text-amber-200">${esc(record.blocked)}</p>` : ""}
            <div class="flex flex-wrap justify-end gap-2">
                ${record.actions.map((action) => `<button type="button" data-record-action="${esc(action.key)}" class="${BUTTONS[action.tone]} ${action.tone === "danger" ? "me-auto" : ""}">${esc(action.label)}</button>`).join("")}
                <button type="button" data-close autofocus class="${SECONDARY}">${esc(t("close"))}</button>
                ${record.fields.length ? `<button type="button" data-record-start-edit class="${PRIMARY}">${esc(t("edit"))}</button>` : ""}
            </div>
        </div>`);
    el.scrollTop = 0;
    el.querySelector("[autofocus]").focus();
}

// ─── Fields ──────────────────────────────────────────────────────────────

const fieldId = (name) => `${DIALOG_ID}-${name}`;

const optionsHtml = (options, value) => `<option value="">${esc(t("choose"))}</option>${options.map((option) =>
    `<option value="${esc(option.value)}" ${String(value ?? "") === option.value ? "selected" : ""}>${esc(option.label)}</option>`).join("")}`;

/** name: the form name (`name[en]`), key: the name the server reports errors under (`name.en`). */
function controlHtml(field, name, key, value, dir = "auto") {
    const id = fieldId(key);
    const common = `id="${id}" name="${name}" data-name="${key}" aria-describedby="${DIALOG_ID}-error-${key}" ${field.required ? "required" : ""} ${field.disabled ? "disabled" : ""}`;

    if (field.type === "select") {
        return `<select ${common} class="${INPUT}">${optionsHtml(field.options, value)}</select>`;
    }
    if (field.type === "lookup") {
        return `<div data-lookup-name="${esc(field.lookup)}">${lookupHtml({
            id, name, key, value: value ?? "", text: value ? field.selected?.label ?? "" : "", required: field.required, disabled: field.disabled,
            describedBy: `${DIALOG_ID}-error-${key}`,
        })}</div>`;
    }
    if (field.type === "textarea") {
        return `<textarea ${common} dir="${dir}" rows="4" ${field.max ? `maxlength="${field.max}"` : ""} class="${INPUT}">\n${esc(value)}</textarea>`;
    }
    if (field.type === "richtext") {
        const tool = (command, label, argument = "") =>
            `<button type="button" data-command="${command}" data-argument="${argument}" class="${SECONDARY} !min-h-9 !px-3 !py-1" ${field.disabled ? "disabled" : ""}>${label}</button>`;
        return `<div data-rich class="space-y-2">
            <div class="flex flex-wrap gap-1" role="toolbar" aria-label="${esc(t("formatting"))}">
                ${tool("bold", "<b>B</b>")}${tool("italic", "<i>I</i>")}${tool("underline", "<u>U</u>")}
                ${tool("formatBlock", esc(t("heading")), "h2")}${tool("formatBlock", esc(t("subheading")), "h3")}${tool("formatBlock", esc(t("paragraph")), "p")}
                ${tool("insertUnorderedList", esc(t("bullets")))}${tool("insertOrderedList", esc(t("numbers")))}
                ${tool("createLink", esc(t("link")))}${tool("removeFormat", esc(t("clear_format")))}
            </div>
            <div id="${id}" contenteditable="${field.disabled ? "false" : "true"}" role="textbox" aria-multiline="true" aria-label="${esc(field.label)}" dir="${dir}" class="${INPUT} ops-prose min-h-40 max-h-96 overflow-y-auto">${value ?? ""}</div>
            <textarea name="${name}" data-name="${key}" hidden>${esc(value)}</textarea>
        </div>`;
    }

    const types = { number: "number", email: "email", password: "password", color: "color", date: "date", datetime: "datetime-local", time: "time" };
    const type = types[field.type] ?? "text";
    const extra = [
        type === "number" ? 'step="any" inputmode="decimal"' : "",
        type === "password" ? 'autocomplete="new-password"' : 'autocomplete="off"',
        field.max && type === "text" ? `maxlength="${field.max}"` : "",
    ].join(" ");

    return `<input type="${type}" ${common} ${extra} dir="${["number", "email", "password", "date", "datetime-local", "time"].includes(type) ? "ltr" : dir}" value="${esc(value ?? (type === "color" ? "#000000" : ""))}" class="${INPUT} ${type === "color" ? "!h-11 !p-1" : ""}">`;
}

const optionalHtml = (field) => field.required || field.disabled ? "" : ` <span class="font-normal text-slate-500 dark:text-slate-400">(${esc(t("optional"))})</span>`;
const hintHtml = (field) => field.hint ? `<p class="${HINT}">${esc(field.hint)}</p>` : "";

function fieldHtml(field, value) {
    const { name } = field;

    if (field.type === "toggle") {
        return `<div><label class="flex min-h-11 items-center gap-3 font-semibold">
            <input type="checkbox" role="switch" name="${name}" data-name="${name}" data-toggle ${value ? "checked" : ""} ${field.disabled ? "disabled" : ""} class="ops-switch">
            <span>${esc(field.label)}</span></label>${hintHtml(field)}${errorHtml(DIALOG_ID, name)}</div>`;
    }

    if (field.type === "checklist") {
        const chosen = new Set((value ?? []).map(String));
        return `<fieldset><legend class="${LABEL}">${esc(field.label)}${optionalHtml(field)}</legend>
            <div class="grid max-h-56 gap-1 overflow-y-auto sm:grid-cols-2">${field.options.map((option) =>
                `<label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="${name}[]" value="${esc(option.value)}" ${chosen.has(option.value) ? "checked" : ""} ${field.disabled ? "disabled" : ""} class="h-5 w-5 accent-primary-600"> <bdi>${esc(option.label)}</bdi></label>`).join("")}</div>
            ${hintHtml(field)}${errorHtml(DIALOG_ID, name)}</fieldset>`;
    }

    if (field.type === "gallery") {
        const photos = (value ?? []).map((photo) => `<div class="w-28 space-y-1 text-sm">
            <img src="${esc(photo.url)}" alt="" class="h-24 w-28 rounded-xl object-cover bg-slate-200 dark:bg-slate-700">
            <label class="flex min-h-9 items-center gap-2"><input type="radio" name="${name}_primary" value="${photo.id}" ${photo.primary ? "checked" : ""} class="h-5 w-5 accent-primary-600"> ${esc(t("main_photo"))}</label>
            <label class="flex min-h-9 items-center gap-2"><input type="checkbox" name="${name}_remove[]" value="${photo.id}" class="h-5 w-5 accent-primary-600"> ${esc(t("remove_photo"))}</label>
        </div>`).join("");
        return `<fieldset><legend class="${LABEL}">${esc(field.label)}${optionalHtml(field)}</legend>
            ${photos ? `<div class="mb-3 flex flex-wrap gap-3">${photos}</div>` : ""}
            <div data-preview="${name}" class="mb-2 flex flex-wrap gap-2"></div>
            <input id="${fieldId(name)}" name="${name}[]" data-name="${name}" data-file="${name}" type="file" multiple accept="${IMAGE_TYPES.join(",")}" aria-describedby="${DIALOG_ID}-error-${name}" class="peer sr-only">
            <label for="${fieldId(name)}" class="${SECONDARY} cursor-pointer peer-focus-visible:ring-2 peer-focus-visible:ring-primary-500">${esc(t("add_photos"))}</label>
            <p class="${HINT}">${esc(t("photo_hint", { size: state.meta.limits.photo_megabytes }))}</p>${hintHtml(field)}${errorHtml(DIALOG_ID, name)}</fieldset>`;
    }

    if (field.type === "image" || field.type === "images") {
        const many = field.type === "images";
        return `<div><p class="${LABEL}">${esc(field.label)}${optionalHtml(field)}</p>
            <div class="flex flex-wrap items-center gap-3">
                <div data-preview="${name}" class="flex flex-wrap gap-2">${!many && value ? `<img src="${esc(value)}" alt="" class="h-16 w-16 rounded-xl object-cover">` : ""}</div>
                <input id="${fieldId(name)}" name="${name}${many ? "[]" : ""}" data-name="${name}" data-file="${name}" type="file" ${many ? "multiple" : ""} accept="${IMAGE_TYPES.join(",")}" aria-describedby="${DIALOG_ID}-error-${name}" class="peer sr-only">
                <label for="${fieldId(name)}" class="${SECONDARY} cursor-pointer peer-focus-visible:ring-2 peer-focus-visible:ring-primary-500">${esc(t(many ? "add_photos" : value ? "replace_photo" : "upload_photo"))}</label>
                ${!many && value ? `<label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="remove_${name}" data-remove="${name}" value="1" class="h-5 w-5 accent-primary-600"> ${esc(t("remove_photo"))}</label>` : ""}
            </div>
            <p class="${HINT}">${esc(t("photo_hint", { size: state.meta.limits.photo_megabytes }))}</p>${hintHtml(field)}${errorHtml(DIALOG_ID, name)}</div>`;
    }

    if (field.type === "repeater") {
        return `<fieldset data-repeater="${name}"><legend class="${LABEL}">${esc(field.label)}${optionalHtml(field)}</legend>
            <div data-rows class="space-y-3">${(value ?? []).map((row, index) => repeaterRowHtml(field, index, row)).join("")}</div>
            <button type="button" data-row-add="${name}" class="${SECONDARY} mt-2">+ ${esc(t("add_row"))}</button>
            ${hintHtml(field)}${errorHtml(DIALOG_ID, name)}</fieldset>`;
    }

    if (field.localized) {
        return `<fieldset><legend class="${LABEL}">${esc(field.label)}${optionalHtml(field)}</legend>
            <div class="grid gap-3 ${field.type === "richtext" ? "" : "sm:grid-cols-2"}">${[["en", "english", "ltr"], ["ar", "arabic", "rtl"]].map(([code, language, dir]) =>
                `<div class="min-w-0"><label for="${fieldId(`${name}.${code}`)}" class="${SUBLABEL}">${esc(t(language))}</label>
                    ${controlHtml(field, `${name}[${code}]`, `${name}.${code}`, value?.[code], dir)}${errorHtml(DIALOG_ID, `${name}.${code}`)}</div>`).join("")}</div>
            ${hintHtml(field)}${errorHtml(DIALOG_ID, name)}</fieldset>`;
    }

    return `<div><label for="${fieldId(name)}" class="${LABEL}">${esc(field.label)}${optionalHtml(field)}</label>
        ${controlHtml(field, name, name, value)}${hintHtml(field)}${errorHtml(DIALOG_ID, name)}</div>`;
}

function repeaterRowHtml(field, index, row = {}) {
    return `<div data-row class="rounded-xl border border-slate-200 dark:border-slate-700 p-3">
        <div class="grid gap-3 sm:grid-cols-2">${field.fields.map((sub) => {
            const name = `${field.name}[${index}][${sub.name}]`;
            const key = `${field.name}.${index}.${sub.name}`;
            const value = row[sub.name] ?? sub.default;
            const label = `<label for="${fieldId(key)}" class="${SUBLABEL}">${esc(sub.label)}</label>`;
            return `<div class="min-w-0">${label}${controlHtml(sub, name, key, value)}${errorHtml(DIALOG_ID, key)}</div>`;
        }).join("")}</div>
        <button type="button" data-row-remove class="${DANGER} mt-2">${esc(t("remove_row"))}</button>
    </div>`;
}

/** Everything a form sends. Toggles say 0 or 1; empty file inputs say nothing. */
function formData(form) {
    const body = new FormData(form);
    form.querySelectorAll("[data-toggle]:not(:disabled)").forEach((box) => body.set(box.name, box.checked ? "1" : "0"));
    form.querySelectorAll("[data-file]").forEach((input) => input.files.length || body.delete(input.name));

    return body;
}

function wireForm(form) {
    wireLookups(form);
    // A toolbar press must not take the focus: the selected words would be forgotten.
    form.addEventListener("mousedown", (event) => {
        if (event.target.closest("[data-command]")) event.preventDefault();
    });
    form.addEventListener("input", (event) => {
        const rich = event.target.closest("[data-rich]");
        if (rich) {
            const editor = rich.querySelector("[contenteditable]");
            rich.querySelector("textarea").value = editor.textContent.trim() || editor.querySelector("img,li") ? editor.innerHTML : "";
        }
    });
    form.addEventListener("change", (event) => {
        const { file, remove } = event.target.dataset;
        if (file) previewFiles(form, event.target);
        if (remove) {
            const input = form.querySelector(`[data-file="${remove}"]`);
            if (event.target.checked) input.value = "";
            form.querySelector(`[data-preview="${remove}"]`).classList.toggle("opacity-30", event.target.checked);
        }
    });
}

function previewFiles(form, input) {
    const { photo_bytes, photo_megabytes } = state.meta.limits;
    const files = [...input.files];
    const problem = files.some((file) => !IMAGE_TYPES.includes(file.type)) ? t("errors.image_type")
        : files.some((file) => file.size > photo_bytes) ? t("errors.image_size", { size: photo_megabytes }) : "";
    if (problem) input.value = "";
    setError(form, input.dataset.file, problem);

    const holder = form.querySelector(`[data-preview="${input.dataset.file}"]`);
    if (!input.files.length) return;
    holder.innerHTML = [...input.files].map((file) => {
        const objectUrl = URL.createObjectURL(file);
        open.urls.push(objectUrl);
        return `<img src="${objectUrl}" alt="" class="h-16 w-16 rounded-xl object-cover">`;
    }).join("");
    const removeBox = form.querySelector(`[data-remove="${input.dataset.file}"]`);
    if (removeBox) removeBox.checked = false;
    holder.classList.remove("opacity-30");
}

function onDialogClick(event) {
    const button = event.target.closest("button");
    const link = event.target.closest("[data-record-link]");
    if (link) return dialog.close();
    if (!button) return;
    const data = button.dataset;
    const form = button.closest("form");

    if (data.command) {
        const editor = button.closest("[data-rich]").querySelector("[contenteditable]");
        editor.focus();
        let argument = data.argument || null;
        if (data.command === "createLink") {
            argument = window.prompt(t("link_address"), "https://");
            if (!argument || !/^(https?:|mailto:|tel:)/i.test(argument)) return;
        }
        document.execCommand(data.command, false, argument);
        editor.dispatchEvent(new Event("input", { bubbles: true }));
    } else if (data.rowAdd) {
        const field = open.fields.find((candidate) => candidate.name === data.rowAdd);
        const rows = button.closest("[data-repeater]").querySelector("[data-rows]");
        open.rowIndex += 1;
        rows.insertAdjacentHTML("beforeend", repeaterRowHtml(field, open.rowIndex));
        wireLookups(rows.lastElementChild);
        rows.lastElementChild.querySelector("input,select,textarea")?.focus();
        form.dispatchEvent(new Event("input"));
    } else if ("rowRemove" in data) {
        const fieldset = button.closest("[data-repeater]");
        button.closest("[data-row]").remove();
        fieldset.querySelector("[data-row-add]").focus();
    } else if ("recordStartEdit" in data) {
        renderForm(open.record);
    } else if (data.recordAction) {
        openAction(open.record.actions.find((action) => action.key === data.recordAction), null);
    }
}

function showForm(title, body, fields, onSubmit) {
    releaseUrls();
    open.fields = fields;
    open.rowIndex = 1000;
    const el = dialog.show(title, `<form class="p-4 sm:p-6 space-y-5" novalidate>
        <div data-alert role="alert"></div>
        ${body}
    </form>`);
    el.scrollTop = 0;
    const form = el.querySelector("form");
    wireForm(form);
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        if (!dialog.editor.saving) onSubmit(form);
    });
    dialog.editor.cleanup = releaseUrls;

    return form;
}

function renderForm(record) {
    open.record = record;
    const values = record.values;
    const form = showForm(record.id ? t("edit_title", { name: record.title }) : state.meta.add_label,
        record.fields.map((field) => fieldHtml(field, values ? values[field.name] : field.default)).join("") + submitRowHtml(DIALOG_ID, t),
        record.fields, saveForm);
    dialog.watch(form);
    form.querySelector("input:not([type=file],[type=hidden]):not(:disabled),select,textarea:not([hidden])")?.focus();
}

/** Runs a request from inside the dialog; it stays open with the reason when the server says no. */
async function submit(form, request) {
    const button = form.querySelector("[type=submit]");
    const label = button.textContent;
    clearErrors(form);
    dialog.editor.saving = true;
    button.disabled = true;
    button.textContent = t("saving");

    try {
        const result = await request();
        state.selected.clear();
        await load();
        dialog.editor.saving = false;
        dialog.close();
        OperationsUI.toast(result.message, "success");
    } catch (error) {
        dialog.editor.saving = false;
        button.disabled = false;
        button.textContent = label;
        if (error.status === 413) setAlert(form, t("errors.image_size", { size: state.meta.limits.photo_megabytes }));
        else if (error.status === 422 && !error.errors) setAlert(form, error.message);
        else if (error.status === 422 && !Object.keys(error.errors).some((name) => name.includes(".") || form.querySelector(`[data-error-for="${name}"]`))) setAlert(form, error.message);
        else showFormError(form, t, error);
    }
}

function saveForm(form) {
    dialog.showUnsaved(false);
    const { record } = open;
    const empty = [...form.querySelectorAll("[data-name][required]:not(:disabled)")].filter((el) => !el.value.trim());
    if (empty.length) {
        empty.forEach((el) => setError(form, el.dataset.name, t("errors.required")));
        setAlert(form, t("errors.fix"));
        empty[0].focus();
        return;
    }

    const body = formData(form);
    if (record.id) body.set("version", record.version);
    submit(form, () => send(record.id ? `/${record.id}` : "", body));
}

/** ids: the selected rows, or null for the record whose details are open. */
function openAction(action, ids) {
    const { record } = open;
    const title = ids ? `${action.label} (${ids.length})` : `${action.label}: ${record.title}`;
    const form = showForm(title, `
        ${action.confirm ? `<p>${esc(action.confirm)}</p>` : ""}
        ${action.fields.map((field) => fieldHtml(field, field.default)).join("")}
        <div class="flex flex-wrap justify-end gap-2">
            <button type="button" data-close class="${SECONDARY}">${esc(t("cancel"))}</button>
            <button type="submit" class="${action.tone === "danger" ? `${PRIMARY} !bg-rose-600 hover:!bg-rose-700` : PRIMARY}">${esc(action.label)}</button>
        </div>`, action.fields, (node) => {
        const body = formData(node);
        ids?.forEach((id) => body.append("ids[]", id));
        submit(node, () => send(ids ? `/bulk/${action.key}` : `/${record.id}/${action.key}`, body));
    });
    if (action.fields.length) dialog.watch(form);
    form.querySelector(action.fields.length ? "input:not([type=hidden]),select,textarea" : "[data-close].min-h-11")?.focus();
}
