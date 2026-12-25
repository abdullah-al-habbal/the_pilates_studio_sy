// public/js/operations/modules/record-dialog.js
//
// One record of a records screen: its details, its form, and what can be done with it. The records screen uses it, and
// so can any other page that wants to add or change such a record: openRecordForm(place, "packages", null, { onSaved }).

import { recordFieldHtml, recordFormData, restoreRows, rowNames, wireFields } from "./record-fields.js";
import { Dialog } from "./shared/dialog.js";
import { formActions, formAlert, requireFilled } from "./shared/form.js";
import { fold, folds, seeAll } from "./shared/fold.js";
import { colorHtml, facts, notice, picture, table } from "./shared/parts.js";
import { common, esc, joined } from "./shared/text.js";
import { toast } from "./shared/toast.js";

let freePictures = () => {};
const dialog = new Dialog("records-dialog", { onClosed: () => freePictures() });

const TONES = { primary: "btn-primary", danger: "btn-danger", default: "" };

/** `onFailed` runs when it could not be opened: the list behind is then probably old. */
async function withRecord(place, screen, id, then, onFailed = () => {}) {
    const { data } = await dialog.load(place, common("load_failed"), async () => {
        try {
            return await OperationsAPI.records(`${screen}/${id ?? "new"}`);
        } catch (error) {
            onFailed();
            throw error;
        }
    }, { isQuiet: true });
    then({ ...data, screen });
}

/** onSaved(data) runs after anything was changed; after adding, data.id is the new record. */
export const openRecord = (place, screen, id, { onSaved = () => {}, onFailed } = {}) =>
    withRecord(place, screen, id, (record) => showDetail(place, record, onSaved), onFailed);

/** Without an id: adds one. */
export const openRecordForm = (place, screen, id, { onSaved = () => {}, onFailed } = {}) =>
    withRecord(place, screen, id, (record) => (record.fields.length ? showForm(place, record, onSaved) : place.fail()), onFailed);

// ─── Details ─────────────────────────────────────────────────────────────

function valueHtml(value, type) {
    if (value === null || value === "" || value?.length === 0) return "—";
    if (type === "html") return `<div class="prose" dir="auto">${value}</div>`; // Sanitised by the server.
    if (type === "image") return picture(value, "max-h-48 object-cover");
    if (type === "images") return `<div class="flex flex-wrap gap-2">${value.map((src) => picture(src, "size-24 object-cover")).join("")}</div>`;
    if (type === "link") return `<a href="${esc(value[1])}" target="_blank" rel="noopener" class="link">${esc(value[0])}</a>`;
    if (type === "color") return colorHtml(value);

    return `<bdi class="whitespace-pre-line">${esc(value)}</bdi>`;
}

const factsHtml = ({ items }) => facts(items.map(([label, value, type]) => [label, valueHtml(value, type), ["html", "images"].includes(type)]));

const relatedHtml = ({ title, columns, rows, total, all }) => table(title, columns, rows.map((row) => row.cells.map((value, index) => (index === 0 && row.url
    ? `<a href="${esc(row.url)}" data-record-link class="link"><bdi>${esc(value)}</bdi></a>` : `<bdi>${esc(value)}</bdi>`))))
    + (all ? seeAll(all, total) : total > rows.length ? `<p class="hint">${esc(common("more_rows", { count: total - rows.length }))}</p>` : "");

/** First what the record is. Then, folded: what belongs to it, and what is seldom asked for. */
function detailHtml({ screen, image, detail: { sections = [], tables = [] } }) {
    /** Their place on the page names them: the same in both languages. */
    const nameOf = (kind, all, item) => `${screen}.${kind}-${all.indexOf(item) + 1}`;
    const filled = tables.filter(({ total }) => total > 0);
    const bare = tables.filter(({ total }) => total === 0);

    return `${image ? picture(image, "size-32 object-cover") : ""}
        ${sections.filter(({ folded }) => !folded).map((section) => `<section>
            <h2 class="section-title mb-2">${esc(section.title)}</h2>${factsHtml(section)}</section>`).join("")}
        ${folds([
            ...filled.map((item) => fold(nameOf("list", tables, item), esc(item.title), relatedHtml(item), { count: item.total, isOpen: tables.length === 1 })),
            ...sections.filter(({ folded }) => folded).map((section) => fold(nameOf("facts", sections, section), esc(section.title), factsHtml(section))),
        ])}
        ${bare.length ? `<p class="hint">${esc(common("nothing_yet", { names: joined(bare.map(({ title }) => title)) }))}</p>` : ""}`;
}

function showDetail(place, record, onSaved) {
    const body = dialog.show(record.title, `<div class="space-y-6">
        ${detailHtml(record)}
        ${record.blocked ? notice(record.blocked) : ""}
        <div class="actions">
            ${record.actions.map((action) => `<button type="button" data-record-action="${esc(action.key)}" class="btn ${TONES[action.tone]} ${action.tone === "danger" ? "me-auto" : ""}">${esc(action.label)}</button>`).join("")}
            <button type="button" data-close class="btn">${esc(common("close"))}</button>
            ${record.fields.length ? `<button type="button" data-record-start-edit class="btn btn-primary">${esc(common("edit"))}</button>` : ""}
        </div></div>`, { place, size: record.detail.tables ? "lg" : "md" }); // A table needs the width.

    body.addEventListener("click", ({ target }) => {
        const action = target.closest("[data-record-action]")?.dataset.recordAction;
        if (action) place.go(action);
        else if (target.closest("[data-record-start-edit]")) place.go("edit");
    });
    place.opens({
        ...Object.fromEntries(record.actions.map((action) => [action.key, (at) => showAction(at, record.screen, action, { record, limits: record.limits, onSaved })])),
        ...(record.fields.length ? { edit: (at) => showForm(at, record, onSaved) } : {}),
    });
}

// ─── Forms ───────────────────────────────────────────────────────────────

/** `path` and `body(form)` say what is sent; `watch` whether what is typed is worth asking about before closing. */
function ask(place, title, html, { screen, fields, limits, path, body, onSaved, watch, stamp = null }) {
    freePictures();
    const form = dialog.show(title, `<form novalidate class="space-y-5">${formAlert()}${html}</form>`, { place }).querySelector("form");
    freePictures = wireFields(form, { screen, fields, limits });
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        if (!requireFilled(form)) return;
        dialog.submit(form, async () => {
            const { message, data } = await OperationsAPI.records(`${screen}${path}`, "POST", body(form));
            await onSaved(data);
            dialog.close();
            toast(message, "success");
        });
    });
    const draft = watch ? dialog.watch(form, { stamp }) : dialog.keep(form);
    const rows = draft.part("rows", () => rowNames(form));
    if (rows) restoreRows(form, { screen, fields }, rows);
    place.opens({});
    (form.querySelector(fields.length ? "input:not([type=file], [type=hidden]):not(:disabled), select, textarea:not([hidden])" : "[data-close]"))?.focus();
}

function showForm(place, record, onSaved) {
    const { id, screen, fields, values, limits } = record;

    ask(place, id ? common("edit_title", { name: record.title }) : record.title,
        fields.map((field) => recordFieldHtml(field, values ? values[field.name] : field.default, limits)).join("") + formActions(),
        {
            screen, fields, limits, onSaved, watch: true, stamp: record.version,
            path: id ? `/${id}` : "",
            body: (form) => {
                const body = recordFormData(form);
                if (id) body.set("version", record.version);

                return body;
            },
        });
}

/** Asks before an action, with the fields it needs. For the open `record`, or for the selected `ids`. */
export function showAction(place, screen, action, { record = null, ids = null, limits = {}, onSaved }) {
    ask(place, ids ? `${action.label} (${ids.length})` : `${action.label}: ${record.title}`,
        `${action.confirm ? `<p>${esc(action.confirm)}</p>` : ""}
        ${action.fields.map((field) => recordFieldHtml(field, field.default, limits)).join("")}
        ${formActions({ save: action.label, danger: action.tone === "danger" })}`,
        {
            screen, fields: action.fields, limits, onSaved, watch: action.fields.length > 0,
            path: ids ? `/bulk/${action.key}` : `/${record.id}/${action.key}`,
            body: (form) => {
                const body = recordFormData(form);
                ids?.forEach((id) => body.append("ids[]", id));

                return body;
            },
        });
}
