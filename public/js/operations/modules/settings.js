// public/js/operations/modules/settings.js
//
// App settings in business language: groups, search, details and one editor per kind of value.
// The server owns names, texts, limits, validation, search and group filtering; this module only
// renders what it returns. Settings are predefined: there is no create or delete.
//
// Details and editing use one native <dialog>. It does not close on an outside click, and it asks
// before throwing away unsaved changes, also when the browser's Back button leaves the tab.
//
// Saving sends only the fields that were changed, each with the version that was on screen. The server
// keeps everything else and answers 409 with the names of the fields another admin changed meanwhile.

const t = (key, replace = {}) =>
    Object.entries(replace).reduce(
        (text, [name, value]) => text.replace(`:${name}`, () => value),
        window.__(`operations_ui.settings.${key}`),
    );

const esc = (value) =>
    String(value ?? "").replace(/[&<>"']/g, (c) => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
    })[c]);

const DIALOG_ID = "settings-dialog";
const SEARCH_DELAY_MS = 300;
const LOGIN_URL = "/admin/login";
const IMAGE_TYPES = ["image/jpeg", "image/png", "image/webp"];

const INPUT = "w-full rounded-lg border border-slate-400 dark:border-slate-600 bg-white dark:bg-slate-900 px-3 py-2.5 text-base outline-none focus:ring-2 focus:ring-primary-500 aria-invalid:border-rose-500";
const LABEL = "block text-sm font-semibold mb-1";
const HINT = "text-xs text-slate-500 dark:text-slate-400 mt-1";
const PRIMARY = "px-4 py-2.5 rounded-xl text-sm font-bold bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50";
const SECONDARY = "px-4 py-2.5 rounded-xl text-sm font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700";

/** `items` and `groups` are exactly what the last list response returned. */
const state = { items: [], groups: [], group: null, search: "", timer: null, listRequest: 0, openRequest: 0 };

/**
 * item: the setting in the dialog. initial: control name -> its state when rendered. trigger: the list button that
 * gets the focus back. afterClose: what to do instead of that (leave the tab). objectUrl: a chosen picture.
 */
const editor = { item: null, initial: new Map(), trigger: null, afterClose: null, saving: false, objectUrl: null, conflict: null };

const locale = () => (document.documentElement.lang.startsWith("ar") ? "ar" : "en");

// ─── List ────────────────────────────────────────────────────────────────

export async function initSettingsTab() {
    const search = document.getElementById("settings-search");
    const list = document.getElementById("settings-list");
    const groups = document.getElementById("settings-groups");
    if (!search || !list || !groups) return;

    Object.assign(state, { items: [], search: "" });
    clearTimeout(state.timer);

    const scheduleSearch = () => {
        clearTimeout(state.timer);
        state.timer = setTimeout(() => {
            const text = search.value.trim();
            if (text === state.search) return;
            state.search = text;
            load();
        }, SEARCH_DELAY_MS);
    };

    // While a keyboard composes a word the text is unfinished: search when the word is committed. Some browsers send
    // one more `input` around `compositionend`, others none; the timer and the comparison above make it one request.
    search.addEventListener("compositionstart", () => clearTimeout(state.timer));
    search.addEventListener("compositionend", scheduleSearch);
    search.addEventListener("input", (event) => {
        if (!event.isComposing) scheduleSearch();
    });

    groups.addEventListener("click", async (event) => {
        const button = event.target.closest("[data-settings-group]");
        if (!button) return;
        clearTimeout(state.timer);
        state.group = button.dataset.settingsGroup;
        state.search = search.value = "";
        await load();
        groups.querySelector("[aria-current]")?.focus();
    });

    list.addEventListener("click", (event) => {
        const button = event.target.closest("[data-setting-edit], [data-setting-view]");
        if (button) {
            openSetting(Number(button.dataset.settingEdit ?? button.dataset.settingView), "settingEdit" in button.dataset);
        } else if (event.target.closest("[data-settings-retry]")) {
            load();
        }
    });

    await load();
}

/** Ask the server for the current group or search. Only the newest request may change the page. */
async function load() {
    const request = ++state.listRequest;
    const list = document.getElementById("settings-list");
    if (!list) return;

    const message = (html) => {
        list.innerHTML = `<div class="glass-card rounded-2xl p-8 text-center text-slate-500">${html}</div>`;
    };

    // The previous rows stay, dimmed, until the answer arrives: no flicker on every search.
    list.setAttribute("aria-busy", "true");
    if (state.items.length === 0) message(esc(t("loading")));

    try {
        const params = state.search ? { search: state.search } : state.group ? { group: state.group } : {};
        const { data, meta } = await OperationsAPI.getSettings(params);
        if (request !== state.listRequest) return;
        state.items = data;
        state.groups = meta.groups;
        state.group = meta.group ?? state.group;
        renderList();
        renderMissing(meta.missing);
        document.getElementById("settings-status").textContent = state.search ? t("results", { count: meta.total }) : "";
    } catch (error) {
        if (request !== state.listRequest) return;
        state.items = [];
        message(`<p role="alert" class="mb-4 text-rose-600 dark:text-rose-400">${accessProblemHtml(error) ?? esc(t("load_failed"))}</p>
            <button type="button" data-settings-retry class="${SECONDARY}">${esc(t("retry"))}</button>`);
    } finally {
        if (request === state.listRequest) list.removeAttribute("aria-busy");
    }
}

/** Known settings without a database row: they would otherwise just not be there. */
function renderMissing(names) {
    const holder = document.getElementById("settings-missing");
    if (holder) holder.innerHTML = names.length ? noticeHtml(t("missing", { names: names.join(locale() === "ar" ? "، " : ", ") })) : "";
}

/** 401, 419 and 403 need another action than "try again". Null for every other error. */
function accessProblemHtml(error) {
    const link = ` <a href="${LOGIN_URL}" target="_blank" rel="noopener" class="underline">${esc(t("sign_in"))}</a>`;

    return { 401: esc(t("session_expired")) + link, 419: esc(t("page_expired")), 403: esc(t("forbidden")) }[error?.status] ?? null;
}

function renderList() {
    const list = document.getElementById("settings-list");
    const nav = document.getElementById("settings-groups");
    if (!list || !nav) return;

    nav.innerHTML = state.groups.map((group) => {
        const active = !state.search && group.key === state.group;

        return `<button type="button" data-settings-group="${esc(group.key)}" ${active ? 'aria-current="true"' : ""}
            class="rounded-xl px-4 py-2.5 text-sm font-semibold text-start transition-colors ${active
                ? "bg-primary-600 text-white"
                : "bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700"}">${esc(group.label)}</button>`;
    }).join("");

    if (state.items.length === 0) {
        list.innerHTML = `<p class="glass-card rounded-2xl p-8 text-center text-slate-500">${esc(t("no_results"))}</p>`;
        return;
    }

    // One card per group, in the order the server sent the rows.
    const rows = new Map();
    state.items.forEach((item) => rows.set(item.group, [...(rows.get(item.group) ?? []), item]));
    list.innerHTML = [...rows].map(([key, items]) => `
        <section aria-labelledby="settings-group-${esc(key)}" class="glass-card rounded-2xl overflow-hidden">
            <h3 id="settings-group-${esc(key)}" class="px-5 py-4 font-bold border-b border-slate-200 dark:border-slate-800">${esc(state.groups.find((group) => group.key === key)?.label ?? "")}</h3>
            <ul class="divide-y divide-slate-100 dark:divide-slate-800">${items.map(rowHtml).join("")}</ul>
        </section>`).join("");
}

/** Left out when it only repeats the name ("Studio Name" / "Studio name"). */
const descriptionHtml = (item) =>
    item.description && item.description.toLowerCase() !== item.name.toLowerCase()
        ? `<p class="text-sm text-slate-500 dark:text-slate-400">${esc(item.description)}</p>`
        : "";

function rowHtml(item) {
    return `
        <li class="px-5 py-4 grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] sm:items-center">
            <div class="min-w-0">
                <button type="button" data-setting-view="${item.id}" title="${esc(t("view_named", { name: item.name }))}"
                    class="font-semibold text-start hover:text-primary-600 hover:underline">${esc(item.name)}</button>
                ${item.in_use === false ? `<span class="ms-2 inline-block rounded-full bg-slate-200 dark:bg-slate-700 px-2.5 py-0.5 text-xs font-bold text-slate-700 dark:text-slate-200">${esc(t("not_in_use"))}</span>` : ""}
                ${descriptionHtml(item)}
            </div>
            <div class="min-w-0 text-sm">${previewHtml(item)}</div>
            ${item.editable ? `<button type="button" data-setting-edit="${item.id}" aria-label="${esc(t("edit_named", { name: item.name }))}"
                class="${SECONDARY} justify-self-start">${esc(t("edit"))}</button>` : ""}
        </li>`;
}

/** The current value in words: never JSON, a file path or true/false. `full` is the details view. */
function previewHtml(item, full = false) {
    const clamp = full ? "whitespace-pre-line break-words" : "line-clamp-2 break-words";
    const notSet = `<span class="text-slate-500">${esc(t("not_set"))}</span>`;

    if (isInvalid(item)) {
        return `<p class="font-semibold text-amber-800 dark:text-amber-300">${esc(full ? invalidText(item) : t("invalid_short"))}</p>`;
    }

    switch (item.kind) {
        case null:
            return `<span class="text-slate-500">${esc(t("read_only"))}</span>`;
        case "localized_text": {
            if (full) {
                return ["en", "ar"].map((code) => `
                    <p class="text-xs font-semibold text-slate-500 mt-2 first:mt-0">${esc(t(code === "en" ? "english" : "arabic"))}</p>
                    <p lang="${code}" dir="${code === "ar" ? "rtl" : "ltr"}" class="${clamp}">${item.value[code] ? esc(item.value[code]) : notSet}</p>`).join("");
            }
            const text = item.value[locale()] || item.value.en;
            return text ? `<p class="${clamp}"><bdi>${esc(text)}</bdi></p>` : notSet;
        }
        case "toggle":
            return `<p><span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-bold ${item.value
                ? "bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300"
                : "bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200"}">${esc(t(item.value ? "on" : "off"))}</span></p>
                <p class="mt-1 text-slate-500 dark:text-slate-400">${esc((item.value ? item.on_text : item.off_text) ?? "")}</p>`;
        case "number":
            return item.value === null ? notSet : `<span class="font-semibold tabular-nums">${esc(item.value)}</span> ${esc(item.unit ?? "")}`;
        case "image":
            return item.image_url
                ? `<img src="${esc(item.image_url)}" alt="${esc(t("image_current"))}" loading="lazy" class="${full ? "max-h-56" : "h-16"} max-w-full rounded-lg object-contain bg-slate-100 dark:bg-slate-800">`
                : notSet;
        case "color":
            return `<span class="inline-flex items-center gap-2"><span aria-hidden="true" class="h-8 w-14 rounded-lg border border-slate-300 dark:border-slate-600" style="background-color:${esc(safeColor(item.value))}"></span>
                <span dir="ltr" class="text-xs text-slate-500">${esc(item.value)}</span></span>`;
        default:
            return item.value ? `<p class="${clamp}"><bdi>${esc(item.display ?? item.value)}</bdi></p>` : notSet;
    }
}

/** The stored text is not a value of this kind. It can be an empty text, so compare with null. */
const isInvalid = (item) => item.invalid_value != null;
const invalidText = (item) => t("invalid_value", { value: item.invalid_value || t("not_set") });

/** Only for showing: what is saved is the value the admin picks, or nothing. */
const safeColor = (value) => (/^#[0-9a-f]{6}$/i.test(value ?? "") ? value : "#000000");

// ─── Dialog ──────────────────────────────────────────────────────────────

function dialog() {
    let el = document.getElementById(DIALOG_ID);
    if (el) return el;

    el = document.createElement("dialog");
    el.id = DIALOG_ID;
    el.setAttribute("aria-labelledby", `${DIALOG_ID}-title`);
    el.className = "rate-dialog glass-card rounded-2xl shadow-2xl w-[calc(100%-2rem)] max-w-xl p-0 text-slate-900 dark:text-slate-100";

    // Esc and the back gesture. While saving, the result must stay visible.
    el.addEventListener("cancel", (event) => {
        // A file picker closed without a choice also fires `cancel`, and it bubbles.
        if (event.target !== el) return;
        if (editor.saving || isDirty()) {
            event.preventDefault();
            if (!editor.saving) askToDiscard();
        }
    });
    el.addEventListener("close", () => {
        const { trigger, afterClose } = editor;
        state.openRequest++;
        Object.assign(editor, { item: null, trigger: null, afterClose: null });
        releaseObjectUrl();
        removeEventListener("beforeunload", warnBeforeUnload);
        el.innerHTML = "";
        // However it was closed. The browser's own focus return fails: the row was rendered again meanwhile.
        afterClose ? afterClose() : restoreFocus(trigger);
    });
    el.addEventListener("click", (event) => {
        if (event.target.closest("[data-setting-close]")) {
            if (editor.saving) return;
            editor.afterClose = null;
            isDirty() ? askToDiscard() : el.close();
        } else if (event.target.closest("[data-setting-discard]")) {
            el.close();
        } else if (event.target.closest("[data-setting-start-edit]")) {
            renderEdit(editor.item);
        } else if (event.target.closest("[data-setting-use-theirs]")) {
            useTheirs();
        } else if (event.target.closest("[data-setting-history-more]")) {
            loadHistory(editor.item, Number(event.target.closest("[data-setting-history-more]").dataset.settingHistoryMore));
        }
    });
    document.body.append(el);

    return el;
}

async function openSetting(id, edit) {
    const cached = state.items.find((item) => item.id === id);
    if (!cached) return;

    const el = dialog();
    const request = ++state.openRequest;
    Object.assign(editor, { item: null, trigger: { id, edit }, afterClose: null });
    el.innerHTML = frame(cached, `<p class="p-6 text-sm text-slate-500" role="status">${esc(t("loading"))}</p>`);
    if (!el.open) {
        el.showModal();
        addEventListener("beforeunload", warnBeforeUnload);
    }

    try {
        const fresh = (await OperationsAPI.getSetting(id)).data;
        if (request !== state.openRequest) return;
        replaceItem(fresh);
        edit && fresh.editable ? renderEdit(fresh) : renderView(fresh);
    } catch (error) {
        if (request !== state.openRequest) return;
        el.innerHTML = frame(cached, `<p class="p-6 text-sm text-rose-600 dark:text-rose-400" role="alert">${accessProblemHtml(error) ?? esc(t("load_failed"))}</p>`);
    }
}

function frame(item, body) {
    return `
        <div class="sticky top-0 z-10 bg-white dark:bg-slate-900 px-6 py-4 border-b border-slate-200 dark:border-slate-800 flex justify-between items-center gap-4">
            <h1 id="${DIALOG_ID}-title" class="text-lg font-bold">${esc(item.name)}</h1>
            <button type="button" data-setting-close aria-label="${esc(t("close"))}" title="${esc(t("close"))}"
                class="p-2 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-lg text-xl leading-none">&times;</button>
        </div>${body}`;
}

function renderView(item) {
    const el = dialog();
    editor.item = item;
    editor.initial = new Map();

    const part = (label, html) => `<div><dt class="text-xs font-bold text-slate-500 dark:text-slate-400 mb-1">${esc(t(label))}</dt><dd>${html}</dd></div>`;
    const updated = item.updated_at ? dateText(item.updated_at) : t("not_set");

    el.innerHTML = frame(item, `
        <div class="p-6 space-y-5 text-sm">
            <dl class="space-y-5">
                ${item.description ? part("purpose", esc(item.description)) : ""}
                ${part("current_value", previewHtml(item, true))}
                ${item.used_in ? part("used_in_label", esc(item.used_in)) : ""}
                ${part("updated_at", esc(updated))}
            </dl>
            ${item.warning ? noticeHtml(item.warning) : ""}
            ${item.editable ? `<details data-setting-history>
                <summary class="cursor-pointer font-semibold">${esc(t("history"))}</summary>
                <ol class="mt-3 space-y-3"></ol>
                <p role="status" class="mt-2 text-slate-500 dark:text-slate-400"></p>
            </details>` : ""}
            <details class="text-slate-500 dark:text-slate-400">
                <summary class="cursor-pointer font-semibold">${esc(t("technical"))}</summary>
                <p class="mt-2">${esc(t("technical_key"))}: <code dir="ltr" class="select-all">${esc(item.key)}</code></p>
                <p class="mt-1">${esc(t("technical_type"))}: <code dir="ltr">${esc(item.type)}</code></p>
                <p class="mt-1">${esc(t("created_at"))}: ${esc(item.created_at ? dateText(item.created_at) : t("not_set"))}</p>
            </details>
            <div class="flex flex-wrap justify-end gap-2">
                <button type="button" data-setting-close class="${SECONDARY}">${esc(t("close"))}</button>
                ${item.editable ? `<button type="button" data-setting-start-edit autofocus class="${PRIMARY}">${esc(t("edit"))}</button>` : ""}
            </div>
        </div>`);
    el.querySelector("[autofocus]")?.focus();
    el.querySelector("[data-setting-history]")?.addEventListener("toggle", (event) => {
        if (event.target.open && !event.target.dataset.loaded) {
            event.target.dataset.loaded = "1";
            loadHistory(item, 1);
        }
    });
}

const dateText = (iso) =>
    new Intl.DateTimeFormat(document.documentElement.lang || undefined, { dateStyle: "medium", timeStyle: "short" }).format(new Date(iso));

/** One page of past changes, newest first; older pages are added below. */
async function loadHistory(item, page) {
    const holder = document.querySelector(`#${DIALOG_ID} [data-setting-history]`);
    if (!holder) return;
    const status = holder.querySelector("[role=status]");
    holder.querySelector("[data-setting-history-more]")?.remove();
    status.textContent = t("loading");

    try {
        const { data, meta } = await OperationsAPI.getSettingHistory(item.id, page);
        if (!holder.isConnected) return;
        status.textContent = data.length === 0 ? t("history_empty") : "";
        holder.querySelector("ol").insertAdjacentHTML("beforeend", data.map(historyHtml).join(""));
        if (meta.pagination.current_page < meta.pagination.total_pages) {
            holder.insertAdjacentHTML("beforeend", `<button type="button" data-setting-history-more="${page + 1}" class="mt-3 ${SECONDARY}">${esc(t("history_more"))}</button>`);
        }
    } catch (error) {
        if (holder.isConnected) status.innerHTML = accessProblemHtml(error) ?? esc(t("history_failed"));
    }
}

const historyHtml = (entry) => `
    <li class="rounded-xl border border-slate-200 dark:border-slate-700 px-4 py-3">
        <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">${esc(t("history_by", { name: entry.changed_by ?? t("history_unknown"), date: dateText(entry.changed_at) }))}</p>
        ${entry.changes.map((change) => `<dl class="mt-2 grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1">
            <dt class="col-span-2 font-semibold">${esc(change.label)}</dt>
            <dt class="text-slate-500 dark:text-slate-400">${esc(t("history_from"))}</dt><dd class="break-words"><bdi>${esc(change.old)}</bdi></dd>
            <dt class="text-slate-500 dark:text-slate-400">${esc(t("history_to"))}</dt><dd class="break-words"><bdi>${esc(change.new)}</bdi></dd>
        </dl>`).join("")}
    </li>`;

const noticeHtml = (text) =>
    `<p class="rounded-xl border border-amber-300 dark:border-amber-700 bg-amber-50 dark:bg-amber-950/40 px-4 py-3 text-sm text-amber-900 dark:text-amber-200">${esc(text)}</p>`;

function renderEdit(item) {
    const el = dialog();
    releaseObjectUrl();
    editor.item = item;

    el.innerHTML = frame(item, `
        <form id="${DIALOG_ID}-form" class="p-6" aria-labelledby="${DIALOG_ID}-title" novalidate>
            <div id="${DIALOG_ID}-alert" role="alert"></div>
            <div class="space-y-5">
            ${descriptionHtml(item)}
            ${isInvalid(item) ? noticeHtml(invalidText(item)) : ""}
            ${fieldsHtml(item)}
            ${item.warning ? noticeHtml(item.warning) : ""}
            ${item.needs_confirmation ? `
                <div>
                    <label class="flex items-start gap-3 text-sm font-semibold py-1">
                        <input type="checkbox" name="confirm" ${described("confirm")} class="mt-0.5 h-5 w-5 accent-primary-600">
                        <span>${esc(t("confirm"))}</span>
                    </label>${errorHtml("confirm")}
                </div>` : ""}
            <details data-help-text class="rounded-xl border border-slate-200 dark:border-slate-700 px-4 py-3">
                <summary class="cursor-pointer text-sm font-semibold">${esc(t("help_text"))}</summary>
                <p class="${HINT} mb-3">${esc(t("help_text_hint"))}</p>
                <div class="space-y-4">${localizedHtml("description", item.descriptions, { max: 255, rows: 2 })}</div>
            </details>
            <div class="pt-2">
                <div data-setting-unsaved class="invisible mb-3 flex items-center justify-between gap-2">
                    <p id="${DIALOG_ID}-unsaved" class="text-sm font-semibold text-amber-800 dark:text-amber-300">${esc(t("unsaved"))}</p>
                    <button type="button" data-setting-discard aria-describedby="${DIALOG_ID}-unsaved"
                        class="px-3 py-2 rounded-xl text-sm font-bold text-rose-700 dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-950/40">${esc(t("discard"))}</button>
                </div>
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" data-setting-close class="${SECONDARY}">${esc(t("cancel"))}</button>
                    <button type="submit" class="${PRIMARY}">${esc(t("save"))}</button>
                </div>
            </div>
            </div>
        </form>`);

    const form = el.querySelector("form");
    form.addEventListener("submit", onSubmit);
    form.addEventListener("input", onInput);
    form.elements.image?.addEventListener("change", onImageChosen);

    editor.initial = new Map(controls(form).map((control) => [control.name, controlState(control)]));
    form.querySelector("[name^=value], [name=image]")?.focus();
}

const errorHtml = (name) => `<p id="${DIALOG_ID}-error-${name}" data-error-for="${name}" class="mt-1 text-sm text-rose-700 dark:text-rose-400"></p>`;
const described = (name, hint = false) =>
    `aria-describedby="${hint ? `${DIALOG_ID}-hint-${name} ` : ""}${DIALOG_ID}-error-${name}"`;

function localizedHtml(field, values, { max, rows = 1, required = false }) {
    return ["en", "ar"].map((code) => {
        const name = `${field}.${code}`;
        const attributes = `id="${DIALOG_ID}-${name}" name="${name}" lang="${code}" dir="${code === "ar" ? "rtl" : "ltr"}" maxlength="${max}"
            ${required ? "required" : ""} ${described(name)} class="${INPUT}"`;
        const value = esc(values?.[code]);

        return `<div>
            <label for="${DIALOG_ID}-${name}" class="${LABEL}">${esc(t(code === "en" ? "english" : "arabic"))}</label>
            ${rows > 1 ? `<textarea ${attributes} rows="${rows}">\n${value}</textarea>` : `<input type="text" ${attributes} value="${value}">`}
            ${errorHtml(name)}
        </div>`;
    }).join("");
}

function fieldsHtml(item) {
    const id = `${DIALOG_ID}-value`;
    const hints = [
        item.kind === "number" ? t("number_range", { min: item.min, max: item.max.toLocaleString("en-US") }) : null,
        item.kind === "image" ? t("image_hint", { size: item.max_megabytes }) : null,
        item.hint,
    ].filter(Boolean).join(" · ");
    const hint = (name) => (hints ? `<p id="${DIALOG_ID}-hint-${name}" class="${HINT}">${esc(hints)}</p>` : "");
    const input = (label, attributes, after = "") => `
        <div>
            <label for="${id}" class="${LABEL}">${esc(label)}${item.optional ? ` <span class="font-normal text-slate-500 dark:text-slate-400">(${esc(t("optional"))})</span>` : ""}</label>
            <div class="flex items-center gap-3">
                <input id="${id}" name="value" value="${esc(item.value)}" ${item.optional ? "" : "required"} ${described("value", Boolean(hints))} ${attributes}>${after}
            </div>${hint("value")}${errorHtml("value")}
        </div>`;
    const identifier = `dir="ltr" autocapitalize="none" autocorrect="off" spellcheck="false" autocomplete="off" maxlength="${item.max_length}" class="${INPUT}"`;

    switch (item.kind) {
        case "localized_text":
            return localizedHtml("value", item.value, { max: item.max_length, rows: item.multiline ? 4 : 1, required: true });
        case "toggle":
            return `<div>
                <label class="flex items-center gap-3 font-semibold py-1">
                    <input type="checkbox" role="switch" name="value" class="ops-switch" ${item.value ? "checked" : ""} aria-describedby="${DIALOG_ID}-state ${DIALOG_ID}-error-value">
                    <span>${esc(item.name)}</span>
                </label>
                <p id="${DIALOG_ID}-state" class="mt-2 text-sm">${toggleText(item, item.value)}</p>${hint("value")}${errorHtml("value")}
            </div>`;
        case "number":
            return input(t("value_label"), `type="text" inputmode="numeric" autocomplete="off" dir="ltr" class="${INPUT} max-w-40 tabular-nums"`,
                item.unit ? `<span class="text-sm font-semibold">${esc(item.unit)}</span>` : "");
        case "color":
            return `<div>
                <label for="${id}" class="${LABEL}">${esc(t("color"))}</label>
                <div class="flex items-center gap-3">
                    <input type="color" data-color-picker value="${esc(safeColor(item.value))}" aria-label="${esc(t("color_picker"))}"
                        class="h-12 w-20 shrink-0 cursor-pointer rounded-lg border border-slate-400 dark:border-slate-600 bg-transparent p-1">
                    <input id="${id}" name="value" type="text" value="${esc(item.value)}" required placeholder="#RRGGBB" ${described("value", Boolean(hints))}
                        dir="ltr" autocapitalize="characters" spellcheck="false" autocomplete="off" maxlength="7" class="${INPUT} max-w-40 tabular-nums">
                </div>${hint("value")}${errorHtml("value")}
            </div>`;
        case "image":
            return `<div>
                <p id="${DIALOG_ID}-image-caption" class="${LABEL}">${esc(t(item.image_url ? "image_current" : "not_set"))}</p>
                <img id="${DIALOG_ID}-image-preview" ${item.image_url ? `src="${esc(item.image_url)}"` : "hidden"} alt="" class="mb-3 max-h-56 max-w-full rounded-lg object-contain bg-slate-100 dark:bg-slate-800">
                <input id="${DIALOG_ID}-image" name="image" type="file" accept="${IMAGE_TYPES.join(",")}" ${described("image", true)} class="peer sr-only">
                <label for="${DIALOG_ID}-image" class="${SECONDARY} inline-block cursor-pointer peer-focus-visible:ring-2 peer-focus-visible:ring-primary-500">${esc(t(item.image_url ? "replace_image" : "upload_image"))}</label>
                ${hint("image")}${errorHtml("image")}
            </div>`;
        case "social_link":
            return input(t("link"), `type="url" inputmode="url" ${identifier}`);
        case "email":
            return input(t("value_label"), `type="email" inputmode="email" ${identifier}`);
        case "phone":
            return input(t("value_label"), `type="tel" inputmode="tel" ${identifier}`);
        case "link_prefix":
            return input(t("value_label"), `type="text" ${identifier}`);
        default:
            return input(t("value_label"), `type="text" dir="auto" autocomplete="off" maxlength="${item.max_length}" class="${INPUT}"`);
    }
}

const toggleText = (item, on) => `<strong>${esc(t(on ? "on" : "off"))}</strong> · ${esc((on ? item.on_text : item.off_text) ?? "")}`;

// ─── Form state ──────────────────────────────────────────────────────────

const currentForm = () => document.getElementById(`${DIALOG_ID}-form`);

const controls = (form) => [...form.elements].filter((control) => control.name && control.name !== "confirm");

const controlState = (control) =>
    control.type === "checkbox" ? control.checked : control.type === "file" ? control.files.length : control.value;

const changedControls = (form) => controls(form).filter((control) => controlState(control) !== editor.initial.get(control.name));

/** Control name -> the server's field name (SettingFields). */
const fieldOf = (name) => (name === "image" ? "value" : name.replace(".", "_"));

function isDirty() {
    const form = currentForm();

    return Boolean(editor.item && form && changedControls(form).length > 0);
}

/** Reloading or closing the page would lose what was typed. */
function warnBeforeUnload(event) {
    if (isDirty()) event.preventDefault();
}

/**
 * Called before another tab replaces this one (Back, Forward, a changed address). True: go ahead. False: stay here,
 * the form is asking about unsaved changes, and `proceed` runs if they are discarded.
 */
export function leaveSettingsTab(proceed) {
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

/** Its space is reserved, so showing it never moves Cancel or Save under the pointer. */
function showUnsaved(visible) {
    currentForm()?.querySelector("[data-setting-unsaved]")?.classList.toggle("invisible", !visible);
}

function askToDiscard() {
    showUnsaved(true);
    currentForm()?.querySelector("[data-setting-discard]")?.focus();
}

function onInput(event) {
    editor.afterClose = null; // Typing again means staying.

    // The picker and the code beside it are one field: the code is what is sent.
    if (event.target.matches("[data-color-picker]")) {
        event.currentTarget.elements.value.value = event.target.value.toUpperCase();
    } else if (editor.item.kind === "color" && event.target.name === "value" && /^#[0-9a-f]{6}$/i.test(event.target.value)) {
        event.currentTarget.querySelector("[data-color-picker]").value = event.target.value;
    }

    // An unreadable value has no state to compare with: touching its field is already a change.
    if (isInvalid(editor.item) && event.target.name === "value") editor.initial.delete("value");

    setError(event.target.name || "value", "");
    showUnsaved(false);

    if (event.target.type === "checkbox" && event.target.name === "value") {
        document.getElementById(`${DIALOG_ID}-state`).innerHTML = toggleText(editor.item, event.target.checked);
    }
}

function releaseObjectUrl() {
    if (editor.objectUrl) URL.revokeObjectURL(editor.objectUrl);
    editor.objectUrl = null;
}

function onImageChosen(event) {
    const input = event.target;
    const file = input.files[0];
    const preview = document.getElementById(`${DIALOG_ID}-image-preview`);
    const problem = !file ? "" : !IMAGE_TYPES.includes(file.type) ? t("errors.image_type") : file.size > editor.item.max_bytes ? t("errors.image_size", { size: editor.item.max_megabytes }) : "";

    if (problem) input.value = "";
    releaseObjectUrl();

    const chosen = file && !problem;
    if (chosen) editor.objectUrl = URL.createObjectURL(file);
    const source = chosen ? editor.objectUrl : editor.item.image_url;
    preview.hidden = !source;
    if (source) preview.src = source;
    document.getElementById(`${DIALOG_ID}-image-caption`).textContent =
        t(chosen ? "image_new" : source ? "image_current" : "not_set");
    setError("image", problem);
}

function setError(name, message) {
    const form = currentForm();
    const holder = [...(form?.querySelectorAll("[data-error-for]") ?? [])].find((el) => el.dataset.errorFor === name);
    if (!holder) return false;

    holder.textContent = message;
    const control = form.elements[name];
    message ? control?.setAttribute("aria-invalid", "true") : control?.removeAttribute("aria-invalid");

    return true;
}

/** `html` is trusted markup built in this file; `message` is escaped. */
function setAlert(message, html = "") {
    const holder = document.getElementById(`${DIALOG_ID}-alert`);
    if (!holder) return;
    holder.innerHTML = message || html
        ? `<div class="mb-5 rounded-xl bg-rose-50 dark:bg-rose-950/40 px-4 py-3 text-sm font-semibold text-rose-800 dark:text-rose-200"><p>${esc(message)}</p>${html}</div>`
        : "";
}

function focusFirstError() {
    const control = currentForm()?.querySelector("[aria-invalid=true]");
    const details = control?.closest("details");
    if (details) details.open = true;
    control?.focus();
}

// ─── Saving ──────────────────────────────────────────────────────────────

/** Arabic keyboards type ٠-٩ or ۰-۹. */
const latinDigits = (text) => text.replace(/[٠-٩۰-۹]/g, (digit) => String(digit.charCodeAt(0) & 0xf));

/** Only what was changed: the server keeps every other field, even if someone edited it meanwhile. */
function readForm(form, item) {
    const body = { versions: {} };

    for (const control of changedControls(form)) {
        const [part, code] = control.name.split(".");
        const field = fieldOf(control.name);
        body.versions[field] = item.versions[field];

        if (part === "image") {
            body.image = control.files[0];
        } else if (code) {
            (body[part] ??= {})[code] = control.value.trim();
        } else {
            body.value = control.type === "checkbox" ? control.checked
                : item.kind === "number" ? latinDigits(control.value.trim()) : control.value.trim();
        }
    }

    return body;
}

async function onSubmit(event) {
    event.preventDefault();
    if (editor.saving) return;

    const form = event.currentTarget;
    const item = editor.item;

    if (!isDirty()) {
        dialog().close();
        OperationsUI.toast(esc(t("no_changes")), "info");
        return;
    }

    form.querySelectorAll("[data-error-for]").forEach((el) => setError(el.dataset.errorFor, ""));
    setAlert("");
    showUnsaved(false);

    const valueChanged = changedControls(form).some((control) => !control.name.startsWith("description"));
    if (item.needs_confirmation && valueChanged && !form.elements.confirm.checked) {
        setError("confirm", t("confirm_required"));
        focusFirstError();
        return;
    }

    const submit = form.querySelector("[type=submit]");
    const body = readForm(form, item);
    editor.saving = true;
    submit.disabled = true;
    submit.textContent = t("saving");

    try {
        const result = item.kind === "image"
            ? await OperationsAPI.updateSettingImage(item.id, body)
            : await OperationsAPI.updateSetting(item.id, body);

        replaceItem(result.data);
        editor.trigger = { id: result.data.id, edit: true };
        const trigger = editor.trigger;
        dialog().close();
        OperationsUI.toast(esc(t("saved")), "success");
        // A changed help text can change what the current search matches: the server decides again.
        if (state.search) load().then(() => document.activeElement === document.body && restoreFocus(trigger));
    } catch (error) {
        showSaveError(error);
    } finally {
        editor.saving = false;
        submit.disabled = false;
        submit.textContent = t("save");
    }
}

/** What was typed always stays in the form. */
function showSaveError(error) {
    const conflict = error.code === "SETTING_CONFLICT" ? error.errors : null;

    if (conflict) {
        // The next save replaces these fields knowingly: they are named here with their current text. Other fields keep
        // the version that was on screen, so a later clash there is still noticed.
        const { fields, current } = conflict;
        const versions = { ...editor.item.versions };
        fields.forEach((field) => (versions[field] = current.versions[field]));
        Object.assign(editor, { item: { ...editor.item, versions }, conflict });
        replaceItem(current);
        setAlert(error.message, `
            <ul class="mt-2 space-y-1 font-normal">${fields.map((field) => `<li><strong>${esc(t(`fields.${field}`))}:</strong> <bdi>${esc(fieldText(current, field))}</bdi></li>`).join("")}</ul>
            <button type="button" data-setting-use-theirs class="mt-3 ${SECONDARY} text-slate-900 dark:text-slate-100">${esc(t("use_theirs"))}</button>`);
        return;
    }

    const access = accessProblemHtml(error);
    if (access) {
        setAlert("", access);
        return;
    }

    if (error.status === 422 && error.errors) {
        const unplaced = Object.entries(error.errors).filter(([name, messages]) => !setError(name, messages[0])).map(([, messages]) => messages[0]);
        setAlert([t("fix_errors"), ...unplaced].join(" "));
        focusFirstError();
        return;
    }

    if (error.status === 413) {
        setError("image", t("errors.image_size", { size: editor.item.max_megabytes }));
        focusFirstError();
        return;
    }

    setAlert(error.code === "SETTING_READ_ONLY" ? error.message : t("save_failed"));
}

/** The raw value a control shows for a field of `item`. */
function fieldValue(item, field) {
    const [part, code] = field.split("_");

    return part === "description" ? item.descriptions[code] ?? "" : code ? item.value[code] : item.value;
}

function fieldText(item, field) {
    const value = fieldValue(item, field);
    if (field === "value" && item.kind === "toggle" && !isInvalid(item)) return t(value ? "on" : "off");
    if (field === "value" && item.kind === "image") return t("image_current");
    if (field === "value" && isInvalid(item)) return item.invalid_value || t("not_set");
    if (value === "" || value === null) return t("not_set");

    return field === "value" ? [item.display ?? value, item.unit].filter(Boolean).join(" ") : value;
}

/** Takes the other admin's text for the fields in conflict; everything else typed here stays. */
function useTheirs() {
    const form = currentForm();
    const { fields, current } = editor.conflict;

    fields.forEach((field) => {
        const control = controls(form).find((candidate) => fieldOf(candidate.name) === field);
        if (control.type === "file") {
            editor.item = { ...editor.item, image_url: current.image_url };
            control.value = "";
            onImageChosen({ target: control });
        } else if (control.type === "checkbox") {
            control.checked = current.value;
            document.getElementById(`${DIALOG_ID}-state`).innerHTML = toggleText(editor.item, current.value);
        } else {
            control.value = fieldValue(current, field) ?? "";
            const picker = form.querySelector("[data-color-picker]");
            if (picker && field === "value") picker.value = safeColor(current.value);
        }
        editor.initial.set(control.name, controlState(control));
    });

    setAlert(t("theirs_loaded"));
    controls(form)[0]?.focus();
}

function replaceItem(fresh) {
    state.items = state.items.map((item) => (item.id === fresh.id ? fresh : item));
    renderList();
}

/** Rows are rendered again after a change, so look the button up instead of keeping a reference to it. */
function restoreFocus(trigger) {
    if (!trigger) return;
    const button = (kind) => document.querySelector(`[data-setting-${kind}="${trigger.id}"]`);
    (button(trigger.edit ? "edit" : "view") ?? button("view") ?? document.getElementById("settings-search"))?.focus();
}
