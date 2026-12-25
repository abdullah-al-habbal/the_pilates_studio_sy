// public/js/operations/modules/record-fields.js
//
// The fields of a records form, as the server describes them (app/Records/Field.php), made of the shared controls.

import { bilingualHtml, checkHtml, controlHtml, errorHtml, fieldHtml, switchHtml } from "./shared/form.js";
import { lookupHtml, wireLookup } from "./shared/lookup.js";
import { optional } from "./shared/parts.js";
import { photoFormData, photoHtml, wirePhotos } from "./shared/photo.js";
import { richHtml, wireRich } from "./shared/richtext.js";
import { common, esc } from "./shared/text.js";

/** The records dialog, whose ids begin with this. */
const PREFIX = "record";

const legend = (field) => `${esc(field.label)}${field.required || field.disabled ? "" : optional()}`;
const hint = (field) => (field.hint ? `<p class="hint">${esc(field.hint)}</p>` : "");

/** One picker of the server's: `screen` and `name` say where its rows come from. */
export const lookupSource = (screen, name) => async (search, page) => {
    const { data, meta } = await OperationsAPI.records(`${screen}/lookup/${name}?${new URLSearchParams({ search, page })}`);

    return { items: data, more: meta.has_more };
};

/** Every picker below `root` that is not working yet. */
const wireLookups = (root, screen) => root.querySelectorAll("[data-lookup-name]:not([data-wired])").forEach((holder) => {
    holder.dataset.wired = "";
    wireLookup(holder.querySelector("[data-lookup]"), lookupSource(screen, holder.dataset.lookupName));
});

/** A control by the type the server gave it. Arguments as controlHtml(). */
function control(field, options) {
    const { type, required, disabled } = field;
    const all = { ...options, type, required, disabled, max: field.max };

    if (type === "richtext") return richHtml(all);
    if (type === "select") return controlHtml({ ...all, options: [{ value: "", label: common("choose") }, ...field.options] });
    if (type === "lookup") {
        const { key = options.name, name, value } = options;

        return `<div data-lookup-name="${esc(field.lookup)}">${lookupHtml({
            id: `${PREFIX}-${key}`, name, key, value: value ?? "", text: value ? field.selected?.label ?? "" : "", required, disabled, describedBy: `${PREFIX}-error-${key}`,
        })}</div>`;
    }
    if (type === "number") return controlHtml({ ...all, attributes: 'step="any" inputmode="decimal"' });

    return controlHtml(type === "color" ? { ...all, value: options.value || "#000000" } : all);
}

const checklist = (field, value) => {
    const chosen = new Set((value ?? []).map(String));

    return `<fieldset><legend class="label">${legend(field)}</legend>
        <div class="grid max-h-56 gap-1 overflow-y-auto sm:grid-cols-2">${field.options.map((option) =>
            checkHtml({ name: `${field.name}[]`, value: option.value, label: option.label, checked: chosen.has(option.value), disabled: field.disabled })).join("")}</div>
        ${hint(field)}${errorHtml(PREFIX, field.name)}</fieldset>`;
};

/** Pictures already there, each with "main photo" and "remove". */
const gallery = (field, value) => ((value ?? []).length ? `<div class="mb-3 flex flex-wrap gap-3">${value.map((photo) => `<div class="w-32">
    <img src="${esc(photo.url)}" alt="" class="h-24 w-full rounded-xl bg-sunken object-cover">
    ${checkHtml({ type: "radio", name: `${field.name}_primary`, value: photo.id, label: common("main_photo"), checked: photo.primary })}
    ${checkHtml({ name: `${field.name}_remove[]`, value: photo.id, label: common("remove_photo") })}</div>`).join("")}</div>` : "");

function repeaterRow(field, index, row = {}) {
    return `<div data-row="${index}" class="well"><div class="grid gap-3 sm:grid-cols-2">${field.fields.map((sub) => {
        const key = `${field.name}.${index}.${sub.name}`;

        return `<div class="min-w-0"><label for="${PREFIX}-${key}" class="sublabel">${esc(sub.label)}</label>
            ${control(sub, { prefix: PREFIX, name: `${field.name}[${index}][${sub.name}]`, key, value: row[sub.name] ?? sub.default ?? "" })}${errorHtml(PREFIX, key)}</div>`;
    }).join("")}</div>
        <button type="button" data-row-remove class="btn btn-sm btn-danger mt-3">${esc(common("remove_row"))}</button></div>`;
}

const repeater = (field, value) => `<fieldset data-repeater="${field.name}"><legend class="label">${legend(field)}</legend>
    <div data-rows class="space-y-3">${(value ?? []).map((row, index) => repeaterRow(field, index, row)).join("")}</div>
    <button type="button" data-row-add class="btn mt-2">+ ${esc(common("add_row"))}</button>
    ${hint(field)}${errorHtml(PREFIX, field.name)}</fieldset>`;

/** Label, control, hint and error of one field with its value. */
export function recordFieldHtml(field, value, limits) {
    const { name, type } = field;

    if (type === "toggle") return switchHtml({ prefix: PREFIX, name, label: field.label, value, disabled: field.disabled, hint: field.hint ?? "", attributes: "data-toggle" });
    if (type === "checklist") return checklist(field, value);
    if (type === "repeater") return repeater(field, value);
    if (["image", "images", "gallery"].includes(type)) {
        const many = type !== "image";

        return photoHtml({ prefix: PREFIX, name, label: legend(field), current: many ? null : value, many, megabytes: limits.photo_megabytes, hint: field.hint ?? "", extra: type === "gallery" ? gallery(field, value) : "" });
    }
    if (field.localized) {
        return bilingualHtml({ prefix: PREFIX, name, label: field.label, value: value ?? {}, hint: field.hint ?? "", required: field.required, disabled: field.disabled, wide: type === "richtext", control: (options) => control(field, options) })
            + errorHtml(PREFIX, name);
    }

    return fieldHtml({ prefix: PREFIX, name, label: field.label, hint: field.hint ?? "", required: field.required, disabled: field.disabled, control: control(field, { prefix: PREFIX, name, label: field.label, value: value ?? "" }) });
}

/** The rows of every list of rows, for draft.js: { social_links: ["0", "1000"] }. */
export const rowNames = (form) => Object.fromEntries([...form.querySelectorAll("[data-repeater]")].map((holder) =>
    [holder.dataset.repeater, [...holder.querySelectorAll("[data-row]")].map((row) => row.dataset.row)]));

/** Makes the rows the same as they were left; draft.js then fills them. */
export function restoreRows(form, { screen, fields }, names) {
    form.querySelectorAll("[data-repeater]").forEach((holder) => {
        const kept = names[holder.dataset.repeater] ?? [];
        const rows = holder.querySelector("[data-rows]");
        const field = fields.find(({ name }) => name === holder.dataset.repeater);
        [...rows.children].filter((row) => !kept.includes(row.dataset.row)).forEach((row) => row.remove());
        kept.filter((index) => !rows.querySelector(`:scope > [data-row="${CSS.escape(index)}"]`))
            .forEach((index) => rows.insertAdjacentHTML("beforeend", repeaterRow(field, Number(index))));
        wireLookups(rows, screen);
    });
}

/** Makes the fields of a form work. Answers a function that frees its pictures. */
export function wireFields(form, { screen, fields, limits }) {
    /** Above every row that is already there. */
    const nextRow = (rows) => Math.max(999, ...[...rows.children].map((row) => Number(row.dataset.row))) + 1;

    wireLookups(form, screen);
    wireRich(form);
    form.addEventListener("click", (event) => {
        const holder = event.target.closest("[data-repeater]");
        if (!holder) return;
        const rows = holder.querySelector("[data-rows]");

        if (event.target.closest("[data-row-add]")) {
            rows.insertAdjacentHTML("beforeend", repeaterRow(fields.find((field) => field.name === holder.dataset.repeater), nextRow(rows)));
            wireLookups(rows.lastElementChild, screen);
            rows.lastElementChild.querySelector("input:not([type=hidden]), select, textarea")?.focus();
        } else if (event.target.closest("[data-row-remove]")) {
            event.target.closest("[data-row]").remove();
            holder.querySelector("[data-row-add]").focus();
        }
    });

    return wirePhotos(form, { bytes: limits.photo_bytes, megabytes: limits.photo_megabytes });
}

/** Everything the form sends. Toggles say 0 or 1; pictures that were not chosen say nothing. */
export function recordFormData(form) {
    const body = photoFormData(form);
    form.querySelectorAll("[data-toggle]:not(:disabled)").forEach((box) => body.set(box.name, box.checked ? "1" : "0"));

    return body;
}
