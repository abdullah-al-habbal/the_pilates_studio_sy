// public/js/operations/modules/record-dialog.js
//
// One record of a records screen: its details, its form, and what can be done with it. The records screen uses it, and
// so can any other page that wants to add or change such a record: openRecordForm("packages", null, { onSaved }).

import { recordFieldHtml, recordFormData, wireFields } from "./record-fields.js";
import { Dialog } from "./shared/dialog.js";
import { formActions, formAlert, requireFilled } from "./shared/form.js";
import { fold, folds, seeAll } from "./shared/fold.js";
import { colorHtml, facts, notice, picture, table } from "./shared/parts.js";
import { common, esc, joined, problemText } from "./shared/text.js";
import { toast } from "./shared/toast.js";

let freePictures = () => {};
const dialog = new Dialog("records-dialog", { onClosed: () => freePictures() });

const TONES = { primary: "btn-primary", danger: "btn-danger", default: "" };
let isFetching = false;

/** `onFailed` runs when it could not be opened: the list behind is then probably old. */
async function withRecord(screen, id, then, onFailed = () => {}) {
    if (isFetching) return;
    isFetching = true;
    try {
        const { data } = await OperationsAPI.records(`${screen}/${id ?? "new"}`);
        then({ ...data, screen });
    } catch (error) {
        toast(problemText(error, common("load_failed")), "error");
        onFailed();
    } finally {
        isFetching = false;
    }
}

/** onSaved(data) runs after anything was changed; after adding, data.id is the new record. */
export const openRecord = (screen, id, { onSaved = () => {}, onFailed } = {}) =>
    withRecord(screen, id, (record) => showDetail(record, onSaved), onFailed);

/** Without an id: adds one. */
export const openRecordForm = (screen, id, { onSaved = () => {}, onFailed } = {}) =>
    withRecord(screen, id, (record) => showForm(record, onSaved), onFailed);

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
    const filled = tables.filter(({ total }) => total > 0);
    const bare = tables.filter(({ total }) => total === 0);

    return `${image ? picture(image, "size-32 object-cover") : ""}
        ${sections.filter(({ folded }) => !folded).map((section) => `<section>
            <h2 class="section-title mb-2">${esc(section.title)}</h2>${factsHtml(section)}</section>`).join("")}
        ${folds([
            ...filled.map((item) => fold(`${screen}.${item.title}`, esc(item.title), relatedHtml(item), { count: item.total, isOpen: tables.length === 1 })),
            ...sections.filter(({ folded }) => folded).map((section) => fold(`${screen}.${section.title}`, esc(section.title), factsHtml(section))),
        ])}
        ${bare.length ? `<p class="hint">${esc(common("nothing_yet", { names: joined(bare.map(({ title }) => title)) }))}</p>` : ""}`;
}

function showDetail(record, onSaved) {
    const body = dialog.show(record.title, `<div class="space-y-6">
        ${detailHtml(record)}
        ${record.blocked ? notice(record.blocked) : ""}
        <div class="actions">
            ${record.actions.map((action) => `<button type="button" data-record-action="${esc(action.key)}" class="btn ${TONES[action.tone]} ${action.tone === "danger" ? "me-auto" : ""}">${esc(action.label)}</button>`).join("")}
            <button type="button" data-close class="btn">${esc(common("close"))}</button>
            ${record.fields.length ? `<button type="button" data-record-start-edit class="btn btn-primary">${esc(common("edit"))}</button>` : ""}
        </div></div>`, { size: record.detail.tables ? "lg" : "md" }); // A table needs the width.

    body.addEventListener("click", ({ target }) => {
        const action = target.closest("[data-record-action]")?.dataset.recordAction;
        if (action) showAction(record.screen, record.actions.find(({ key }) => key === action), { record, limits: record.limits, onSaved });
        else if (target.closest("[data-record-start-edit]")) showForm(record, onSaved);
        else if (target.closest("[data-record-link], [data-see-all]")) dialog.close(); // The link opens another record, or a list.
    });
}

// ─── Forms ───────────────────────────────────────────────────────────────

/** `path` and `body(form)` say what is sent; `watch` whether what is typed is worth asking about before closing. */
function ask(title, html, { screen, fields, limits, path, body, onSaved, watch }) {
    freePictures();
    const form = dialog.show(title, `<form novalidate class="space-y-5">${formAlert()}${html}</form>`).querySelector("form");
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
    if (watch) dialog.watch(form);
    (form.querySelector(fields.length ? "input:not([type=file], [type=hidden]):not(:disabled), select, textarea:not([hidden])" : "[data-close]"))?.focus();
}

function showForm(record, onSaved) {
    const { id, screen, fields, values, limits } = record;

    ask(id ? common("edit_title", { name: record.title }) : record.title,
        fields.map((field) => recordFieldHtml(field, values ? values[field.name] : field.default, limits)).join("") + formActions(),
        {
            screen, fields, limits, onSaved, watch: true,
            path: id ? `/${id}` : "",
            body: (form) => {
                const body = recordFormData(form);
                if (id) body.set("version", record.version);

                return body;
            },
        });
}

/** Asks before an action, with the fields it needs. For the open `record`, or for the selected `ids`. */
export function showAction(screen, action, { record = null, ids = null, limits = {}, onSaved }) {
    ask(ids ? `${action.label} (${ids.length})` : `${action.label}: ${record.title}`,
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
