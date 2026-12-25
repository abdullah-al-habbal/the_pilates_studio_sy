// public/js/operations/modules/settings.js
//
// App settings in business language. The server owns names, texts, limits, validation and search. Settings are
// predefined: nothing is added or deleted.
//
// Saving sends only the fields that were changed, each with the version that was on screen. The server keeps
// everything else and answers 409 with the names of the fields another admin changed meanwhile.

import { Dialog } from "./shared/dialog.js";
import { keepFocus } from "./shared/focus.js";
import { bilingualHtml, checkHtml, controlHtml, errorHtml, fieldHtml, formActions, formAlert, setAlert, showProblems, switchHtml, whileBusy } from "./shared/form.js";
import { fold, folds } from "./shared/fold.js";
import { dateTimeText, grouped, latinDigits } from "./shared/format.js";
import { badge, colorHtml, empty, facts, failed, loading, notice, onPress, picture } from "./shared/parts.js";
import { photoHtml, wirePhotos } from "./shared/photo.js";
import { common, esc, isArabic, joined, translator } from "./shared/text.js";
import { toast } from "./shared/toast.js";

const t = translator("settings");
const PREFIX = "setting";
let freePicture = () => {};
const dialog = new Dialog("settings-dialog", { onClosed: () => freePicture() });

// ─── List ────────────────────────────────────────────────────────────────

/** Not a List of shared/list.js: the settings are few, in groups, and never paged. */
export function initSettingsTab(place) {
    const part = (name) => document.getElementById(`settings-${name}`);
    const [search, list, groups] = [part("search"), part("list"), part("groups")];
    const state = { items: [], groups: [], group: place.params.group ?? "", search: place.params.search ?? "" };
    let timer = null;
    let request = 0;

    const draw = () => keepFocus(list, () => {
        groups.innerHTML = state.groups.map(({ key, label }) => `<button type="button" data-settings-group="${esc(key)}" ${!state.search && key === state.group ? 'aria-current="true"' : ""} class="btn xl:justify-start">${esc(label)}</button>`).join("");
        list.innerHTML = state.items.length ? Object.entries(Object.groupBy(state.items, ({ group }) => group)).map(([key, items]) => `<section aria-labelledby="settings-group-${esc(key)}" class="card card-flush">
            <h3 id="settings-group-${esc(key)}" class="section-title border-b border-line p-4 sm:px-5">${esc(state.groups.find((group) => group.key === key)?.label ?? "")}</h3>
            <ul class="divide-y divide-line">${items.map(rowHtml).join("")}</ul></section>`).join("") : empty(common("no_matches"));
    });
    /** The group or the search. Only the newest request may change the page. */
    const load = async () => {
        const mine = ++request;
        list.setAttribute("aria-busy", "true");
        try {
            const { data, meta } = await OperationsAPI.getSettings(state.search ? { search: state.search } : state.group ? { group: state.group } : {});
            if (mine !== request) return;
            Object.assign(state, { items: data, groups: meta.groups, group: meta.group ?? state.group });
            draw();
            // Known settings without a database row would otherwise just not be there.
            part("missing").innerHTML = meta.missing.length ? notice(t("missing", { names: joined(meta.missing) })) : "";
            part("status").textContent = state.search ? common("results", { count: meta.total }) : "";
        } catch (error) {
            if (mine !== request) return;
            // A link to a group that does not exist: the first one.
            if (error.status === 422 && (state.group || state.search)) {
                Object.assign(state, { group: "", search: "" });
                search.value = "";
                remember(false);
                toast(common("link_adjusted"), "info");
                return load();
            }
            list.innerHTML = failed(error);
            list.querySelector("[data-retry]").addEventListener("click", load);
        } finally {
            if (mine === request) list.removeAttribute("aria-busy");
        }
    };
    const remember = (push) => place.replace(state.search ? { search: state.search } : { group: state.group }, { push });
    const schedule = () => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            const text = search.value.trim();
            if (text === state.search || !list.isConnected) return;
            state.search = text;
            remember(false);
            load();
        }, 300);
    };
    // While a keyboard composes a word the text is unfinished: search when the word is committed.
    search.addEventListener("compositionstart", () => clearTimeout(timer));
    search.addEventListener("compositionend", schedule);
    search.addEventListener("input", (event) => event.isComposing || schedule());
    search.value = state.search;
    place.onParams = ({ group = "", search: text = "" }) => {
        if (group === state.group && text === state.search) return;
        clearTimeout(timer);
        Object.assign(state, { group, search: text });
        search.value = text;
        load();
    };

    groups.addEventListener("click", async (event) => {
        const button = event.target.closest("[data-settings-group]");
        if (!button) return;
        clearTimeout(timer);
        Object.assign(state, { group: button.dataset.settingsGroup, search: "" });
        search.value = "";
        remember(true);
        await load();
        groups.querySelector("[aria-current]")?.focus();
    });

    /** What another admin or this form changed. A search is asked again: a new help text can match it or not. */
    const changed = (fresh) => {
        state.items = state.items.map((item) => (item.id === fresh.id ? fresh : item));
        draw();
        if (state.search) load();
    };
    /** Always what is stored now. */
    const open = (show) => async (at, id) => {
        const item = await at.load(() => OperationsAPI.getSetting(id).then(({ data }) => data));
        if (!item) return;
        changed(item);
        show(at, item, changed);
    };
    const go = (name) => (button) => whileBusy(button, () => place.go(name + button.dataset.id));
    onPress(list, { view: go(""), edit: go("edit:") });
    load();
    place.opens({ id: open(showDetail), edit: open((at, item, onChanged) => (item.editable ? showForm(at, item, onChanged) : at.fail())) });
}

const rowHtml = (item) => `<li class="grid gap-3 p-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] sm:items-center sm:px-5">
    <div class="min-w-0"><button type="button" data-do="view" data-id="${item.id}" class="link text-start">${esc(item.name)}</button>
        ${item.in_use === false ? badge(t("not_in_use")) : ""}${descriptionHtml(item)}</div>
    <div class="min-w-0 text-sm">${valueHtml(item)}</div>
    ${item.editable ? `<button type="button" data-do="edit" data-id="${item.id}" aria-label="${esc(`${common("edit")}: ${item.name}`)}" class="btn justify-self-start">${esc(common("edit"))}</button>` : ""}</li>`;

/** Left out when it only repeats the name ("Studio Name" / "Studio name"). */
const descriptionHtml = ({ name, description }) =>
    description && description.toLowerCase() !== name.toLowerCase() ? `<p class="text-sm text-muted">${esc(description)}</p>` : "";

// ─── Values in words ─────────────────────────────────────────────────────

/** The stored text is not a value of this kind. It can be an empty text, so compare with null. */
const isInvalid = (item) => item.invalid_value != null;
const invalidText = (item) => t("invalid_value", { value: item.invalid_value || t("not_set") });
const switchText = (item, isOn) => `${badge(t(isOn ? "on" : "off"), isOn ? "success" : "muted")} <span class="text-muted">${esc((isOn ? item.on_text : item.off_text) ?? "")}</span>`;

/** The current value: never JSON, a file path or true/false. `isFull` is the details view. */
function valueHtml(item, isFull = false) {
    const clamp = isFull ? "whitespace-pre-line break-words" : "line-clamp-2 break-words";
    const written = (text, attributes = "") => text ? `<p class="${clamp}" ${attributes}><bdi>${esc(text)}</bdi></p>` : `<p class="text-muted" ${attributes}>${esc(t("not_set"))}</p>`;

    if (isInvalid(item)) return `<p class="font-semibold text-warning">${esc(isFull ? invalidText(item) : t("invalid_short"))}</p>`;
    switch (item.kind) {
        case null: return `<p class="text-muted">${esc(t("read_only"))}</p>`;
        case "localized_text": return isFull
            ? [["en", "english", "ltr"], ["ar", "arabic", "rtl"]].map(([code, language, dir]) => `<p class="sublabel">${esc(common(language))}</p>${written(item.value[code], `lang="${code}" dir="${dir}"`)}`).join("")
            : written(item.value[isArabic() ? "ar" : "en"] || item.value.en);
        case "toggle": return `<p>${switchText(item, item.value)}</p>`;
        case "number": return item.value === null ? written("") : `<p><b class="tabular-nums">${esc(item.value)}</b> ${esc(item.unit ?? "")}</p>`;
        case "image": return item.image_url ? picture(item.image_url, `${isFull ? "max-h-56" : "h-16"} object-contain`, item.name) : written("");
        case "color": return colorHtml(item.value);
        default: return written(item.display ?? item.value);
    }
}

// ─── Details ─────────────────────────────────────────────────────────────

function showDetail(place, item, onChanged) {
    const body = dialog.show(item.name, `<div class="space-y-5">
        ${facts([
            ...(item.description ? [[t("purpose"), esc(item.description), true]] : []),
            [t("current_value"), valueHtml(item, true), true],
            ...(item.used_in ? [[t("used_in_label"), esc(item.used_in), true]] : []),
            [common("updated_at"), esc(dateTimeText(item.updated_at)), true],
        ])}
        ${item.warning ? notice(item.warning) : ""}
        ${folds([
            ...(item.editable ? [`<div data-history>${fold("settings.history", esc(t("history")), '<ol class="space-y-3"></ol><div></div>')}</div>`] : []),
            fold("settings.technical", esc(t("technical")), facts([[t("technical_key"), `<code dir="ltr" class="select-all">${esc(item.key)}</code>`], [t("technical_type"), `<code dir="ltr">${esc(item.type)}</code>`], [common("created_at"), esc(dateTimeText(item.created_at))]])),
        ])}
        <div class="actions"><button type="button" data-close class="btn">${esc(common("close"))}</button>
            ${item.editable ? `<button type="button" data-do="start" autofocus class="btn btn-primary">${esc(common("edit"))}</button>` : ""}</div></div>`, { place });

    onPress(body, {
        start: () => place.go("edit"),
        older: ({ dataset: { next } }) => {
            place.set({ older: next });
            loadHistory(item, body, Number(next));
        },
    });
    body.querySelector("[data-history] details")?.addEventListener("toggle", async () => {
        const pages = Number(place.params.older) || 1;
        for (let page = 1; page <= pages && body.isConnected; page++) if (!(await loadHistory(item, body, page))) break;
    }, { once: true });
    place.opens(item.editable ? { edit: (at) => showForm(at, item, onChanged) } : {});
}

/** One page of past changes, newest first; older ones are added below. Answers whether there are more. */
async function loadHistory(item, body, page) {
    const [list, after] = body.querySelectorAll("[data-history] ol, [data-history] ol + div");
    after.innerHTML = loading();
    try {
        const { data, meta } = await OperationsAPI.getSettingHistory(item.id, page);
        list.insertAdjacentHTML("beforeend", data.map(historyHtml).join(""));
        after.innerHTML = page < meta.pagination.total_pages ? `<button type="button" data-do="older" data-next="${page + 1}" class="btn mt-3">${esc(t("history_more"))}</button>`
            : data.length || page > 1 ? "" : `<p class="text-muted">${esc(t("history_empty"))}</p>`;
        return page < meta.pagination.total_pages;
    } catch (error) {
        after.innerHTML = failed(error);
        after.querySelector("[data-retry]").addEventListener("click", () => loadHistory(item, body, page));
    }
}

const historyHtml = (entry) => `<li class="well space-y-2 text-sm">
    <p class="text-muted">${esc(t("history_by", { name: entry.changed_by ?? t("history_unknown"), date: dateTimeText(entry.changed_at) }))}</p>
    ${entry.changes.map((change) => `<p class="font-semibold">${esc(change.label)}</p>${facts([[t("history_from"), `<bdi>${esc(change.old)}</bdi>`], [t("history_to"), `<bdi>${esc(change.new)}</bdi>`]])}`).join("")}</li>`;

// ─── Form ────────────────────────────────────────────────────────────────

const isColor = (text) => /^#[0-9a-f]{6}$/i.test(text ?? "");

/** The control of each kind of value. */
function valueField(item) {
    const hint = [
        item.kind === "number" ? t("number_range", { min: item.min, max: grouped(item.max) }) : "",
        item.hint,
    ].filter(Boolean).join(" ");
    const field = { prefix: PREFIX, name: "value", label: t("value_label"), value: item.value, hint, required: !item.optional, max: item.max_length };
    /** An address, a code or a number: never corrected by the keyboard, always left to right. */
    const exact = (more) => fieldHtml({ ...field, dir: "ltr", ...more, attributes: `autocapitalize="none" spellcheck="false" ${more.attributes ?? ""}` });
    const beside = (before, more, after = "") => {
        const control = { ...field, dir: "ltr", max: null, ...more };
        return fieldHtml({ ...field, label: more.label ?? field.label, control: `<div class="flex max-w-60 items-center gap-3">${before}${controlHtml(control)}${after}</div>` });
    };

    switch (item.kind) {
        case "localized_text": return bilingualHtml({ ...field, type: item.multiline ? "textarea" : "text", wide: Boolean(item.multiline) });
        case "toggle": return switchHtml({ prefix: PREFIX, name: "value", label: item.name, value: item.value, hint }) + `<p data-state class="text-sm">${switchText(item, item.value)}</p>`;
        case "number": return beside("", { attributes: 'inputmode="numeric"' }, item.unit ? `<span class="shrink-0 font-semibold">${esc(item.unit)}</span>` : "");
        case "color": return beside(`<input type="color" data-color-picker value="${isColor(item.value) ? item.value : "#000000"}" aria-label="${esc(t("color_picker"))}" class="input w-20 shrink-0">`,
            { label: t("color"), max: 7, placeholder: "#RRGGBB", attributes: 'spellcheck="false"' });
        case "image": return photoHtml({ prefix: PREFIX, name: "image", label: esc(item.name), current: item.image_url, removable: false, megabytes: item.max_megabytes, hint: item.hint ?? "" });
        case "social_link": return exact({ label: t("link"), type: "url" });
        case "email": return exact({ type: "email" });
        case "phone": return exact({ type: "tel" });
        case "link_prefix": return exact({});
        default: return fieldHtml(field);
    }
}

function showForm(place, item, onChanged) {
    freePicture();
    const form = dialog.show(item.name, `<form novalidate class="space-y-5">
        ${formAlert()}
        ${descriptionHtml(item)}
        ${isInvalid(item) ? notice(invalidText(item)) : ""}
        ${valueField(item)}
        ${item.warning ? notice(item.warning) : ""}
        ${item.needs_confirmation ? `<div>${checkHtml({ name: "confirm", label: t("confirm"), attributes: `data-name="confirm" aria-describedby="${PREFIX}-error-confirm"` })}${errorHtml(PREFIX, "confirm")}</div>` : ""}
        <div data-help-text>${fold("settings.help", esc(t("help_text")), bilingualHtml({ prefix: PREFIX, name: "description", label: t("help_text"), value: item.descriptions, type: "textarea", rows: 2, max: 255, hint: t("help_text_hint") }))}</div>
        ${formActions()}</form>`, { place }).querySelector("form");

    const picker = form.querySelector("[data-color-picker]");
    const controls = [...form.querySelectorAll("[data-name]:not([data-name=confirm])")];
    const stateOf = (control) => (control.type === "checkbox" ? control.checked : control.type === "file" ? control.files.length : control.value);
    const initial = new Map(controls.map((control) => [control, stateOf(control)]));
    const changedControls = () => controls.filter((control) => stateOf(control) !== initial.get(control));
    const showState = () => { form.querySelector("[data-state]").innerHTML = switchText(item, form.elements.value.checked); };
    /** Another admin's version of these fields was shown: saving again replaces it knowingly. */
    const versions = { ...item.versions };

    freePicture = wirePhotos(form, { bytes: item.max_bytes, megabytes: item.max_megabytes });
    form.addEventListener("input", ({ target }) => {
        // The picker and the code beside it are one field: the code is what is sent.
        if (target === picker) form.elements.value.value = target.value.toUpperCase();
        else if (picker && target.name === "value" && isColor(target.value)) picker.value = target.value;
        // An unreadable value has nothing to compare with: touching its field is already a change.
        if (isInvalid(item) && (target === picker || target.name === "value")) initial.delete(form.elements.value);
        if (item.kind === "toggle" && target.name === "value") showState();
    });
    const draft = dialog.watch(form, { isChanged: () => changedControls().length > 0, stamp: JSON.stringify(item.versions) });
    place.opens({});
    form.querySelector("[data-name]").focus();

    /** Takes the other admin's text for the fields in conflict; everything else typed here stays. */
    const useTheirs = (fields, current) => {
        controls.filter((control) => fields.includes(fieldOf(control))).forEach((control) => {
            if (control.type === "file") {
                control.closest("[data-photo]").dataset.current = current.image_url ?? "";
                control.value = "";
                control.dispatchEvent(new Event("change", { bubbles: true }));
            } else if (control.type === "checkbox") {
                control.checked = current.value;
                showState();
            } else {
                control.value = rawValue(current, fieldOf(control)) ?? "";
                if (picker && isColor(control.value)) picker.value = control.value;
            }
            initial.set(control, stateOf(control));
        });
        draft.save();
        setAlert(form, t("theirs_loaded"));
        controls[0].focus();
    };

    form.addEventListener("submit", (event) => {
        event.preventDefault();
        const changes = changedControls();
        if (!changes.length) {
            dialog.close();
            return toast(common("no_changes"), "info");
        }
        if (item.needs_confirmation && !form.elements.confirm.checked && changes.some((control) => !control.dataset.name.startsWith("description"))) {
            return showProblems(form, { confirm: t("confirm_required") });
        }

        dialog.submit(form, async () => {
            const send = item.kind === "image" ? OperationsAPI.updateSettingImage : OperationsAPI.updateSetting;
            const { data } = await send(item.id, requestBody(changes, item, versions));
            onChanged(data);
            dialog.close();
            toast(common("saved_message"), "success");
        }, (error) => {
            if (error.code !== "SETTING_CONFLICT") return false;
            const { fields, current } = error.errors;
            fields.forEach((field) => { versions[field] = current.versions[field]; });
            onChanged(current);
            setAlert(form, error.message, `<ul class="mt-2 space-y-1 font-normal">${fields.map((field) => `<li><b>${esc(t(`fields.${field}`))}:</b> <bdi>${esc(shownValue(current, field))}</bdi></li>`).join("")}</ul>
                <button type="button" data-use-theirs class="btn mt-3">${esc(common("use_theirs"))}</button>`);
            form.querySelector("[data-use-theirs]").addEventListener("click", () => useTheirs(fields, current));

            return true;
        });
    });
}

// ─── Fields, as the server names them ────────────────────────────────────

/** "description.en" is description_en there, and a picture is the value (SettingFields). */
const fieldOf = ({ dataset }) => (dataset.name === "image" ? "value" : dataset.name.replace(".", "_"));

/** Only what was changed, each with the version it was changed from. */
function requestBody(changes, item, versions) {
    const body = { versions: {} };
    changes.forEach((control) => {
        const [part, code] = control.dataset.name.split(".");
        body.versions[fieldOf(control)] = versions[fieldOf(control)];
        if (part === "image") [body.image] = control.files;
        else if (code) (body[part] ??= {})[code] = control.value.trim();
        else body.value = control.type === "checkbox" ? control.checked : item.kind === "number" ? latinDigits(control.value.trim()) : control.value.trim();
    });

    return body;
}

function rawValue(item, field) {
    const [part, code] = field.split("_");

    return part === "description" ? item.descriptions[code] : code ? item.value[code] : item.value;
}

function shownValue(item, field) {
    const value = rawValue(item, field);
    if (field === "value" && isInvalid(item)) return item.invalid_value || t("not_set");
    if (field === "value" && item.kind === "toggle") return t(value ? "on" : "off");
    if (field === "value" && item.kind === "image") return t("image_current");
    if (value === "" || value == null) return t("not_set");

    return field === "value" ? [item.display ?? value, item.unit].filter(Boolean).join(" ") : value;
}
