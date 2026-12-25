// public/js/operations/modules/records.js
//
// Draws the list of any records screen from what the server describes: search, filters, sorting, several at once.
// No screen has rules of its own here (app/Records/Screens does). One record is record-dialog.js.

import { openRecord, openRecordForm, showAction } from "./record-dialog.js";
import { lookupSource } from "./record-fields.js";
import { optionsHtml, whileBusy } from "./shared/form.js";
import { List, listParts, selectBox } from "./shared/list.js";
import { lookupHtml, wireLookup } from "./shared/lookup.js";
import { badge, loading, onPress, showFailed } from "./shared/parts.js";
import { common, esc } from "./shared/text.js";
import { toast } from "./shared/toast.js";

export async function initRecordsScreen(place) {
    const screen = place.name;
    const root = document.getElementById("records-root");
    const source = ({ page, per_page, search = "", sort = "", ...filters }) => {
        const query = new URLSearchParams({ page, per_page, search, sort });
        Object.entries(filters).forEach(([name, value]) => query.set(`filters[${name}]`, value));

        return OperationsAPI.records(`${screen}?${query}`);
    };

    // The first answer also says which filters and sorting the screen has.
    let first;
    try {
        const { folds, ...params } = place.params;
        first = await source({ page: 1, per_page: 20, ...params }).catch((error) => {
            // A link with a filter that does not exist: the list without it.
            if (error.status !== 422 || !Object.keys(params).length) throw error;
            if (place.isOpen) place.replace({});
            toast(common("link_adjusted"), "info");
            return source({ page: 1, per_page: 20 });
        });
    } catch (error) {
        if (root.isConnected) showFailed(root, error, () => {
            root.innerHTML = loading();
            initRecordsScreen(place);
        });
        return;
    }
    if (!root.isConnected) return;
    const { meta } = first;
    // One or two filters are simply there. Of more, the first stays and the others fold away.
    const folded = meta.filters.length > 2 ? meta.filters.slice(1) : [];
    root.innerHTML = shellHtml(meta, folded);

    const reload = () => {
        list.selected.clear();
        return list.load();
    };
    const changed = { onSaved: reload, onFailed: reload };
    const list = new List("records", {
        place,
        source: async (asked) => {
            const answer = first ?? await source(asked);
            first = null;
            return answer;
        },
        defaults: Object.fromEntries([["sort", meta.sorts[0]?.value ?? ""], ...meta.filters.map((filter) => [filter.key, filter.default])]),
        folded: folded.map((filter) => filter.key),
        item: cardHtml,
        // The text of a picker that Back or a link has set.
        drawn: ({ meta: { filters } }) => filters.filter((filter) => filter.lookup).forEach((filter) =>
            root.querySelector(`[data-control="${filter.key}"]`).dispatchEvent(new CustomEvent("synced", { detail: filter.selected?.label ?? "" }))),
        bulk: () => meta.bulk,
        onBulk: (key, ids) => place.go(`bulk-${key}`, { ids }),
    });
    meta.filters.filter((filter) => filter.lookup).forEach((filter) =>
        wireLookup(document.getElementById(`records-${filter.key}`).closest("[data-lookup]"), lookupSource(screen, filter.lookup)));
    onPress(root, {
        add: (button) => whileBusy(button, () => place.go("new")),
        view: (button) => whileBusy(button, () => place.go(button.dataset.id)),
        edit: (button) => whileBusy(button, () => place.go(`edit:${button.dataset.id}`)),
    });

    await list.load();
    if (!place.isOpen) return;
    place.opens({
        id: (at, id) => openRecord(at, screen, id, changed),
        edit: (at, id) => openRecordForm(at, screen, id, changed),
        ...(meta.can_create ? { new: (at) => openRecordForm(at, screen, null, changed) } : {}),
        ...Object.fromEntries(meta.bulk.map((action) => [`bulk-${action.key}`, async (at) => {
            const ids = await list.select(at.params.ids ?? "");
            ids.length ? showAction(at, screen, action, { ids, onSaved: reload }) : at.fail();
        }])),
    });
}

function filterHtml(filter) {
    const id = `records-${filter.key}`;
    if (filter.lookup) {
        return `<div data-filter-field><label for="${id}" class="label">${esc(filter.label)}</label>
            ${lookupHtml({ id, value: filter.selected?.value ?? "", text: filter.selected?.label ?? "", placeholder: common("all"), hiddenAttributes: `data-control="${esc(filter.key)}"` })}</div>`;
    }
    const options = filter.default === "" ? [{ value: "", label: common("all") }, ...filter.options] : filter.options;
    const control = filter.type === "date"
        ? `<input type="text" id="${id}" data-control="${esc(filter.key)}" data-operations-picker="date" class="input">`
        : `<select id="${id}" data-control="${esc(filter.key)}" class="input">${optionsHtml(options, filter.default)}</select>`;

    return `<div data-filter-field><label for="${id}" class="label">${esc(filter.label)}</label>${control}</div>`;
}

const shellHtml = (meta, folded) => `
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0 space-y-1"><h2 class="page-title">${esc(meta.title)}</h2><p class="text-muted">${esc(meta.description)}</p></div>
        ${meta.can_create ? `<button type="button" data-do="add" class="btn btn-primary max-sm:w-full"><span aria-hidden="true">+</span> ${esc(meta.add_label)}</button>` : ""}
    </div>
    <div data-list-root class="space-y-4">${listParts("records", {
        filters: meta.filters.filter((filter) => !folded.includes(filter)).map(filterHtml).join("")
            + (meta.sorts.length > 1 ? filterHtml({ key: "sort", label: common("sort"), default: meta.sorts[0].value, options: meta.sorts }) : ""),
        folded: folded.map(filterHtml).join(""),
        bulk: meta.bulk.length > 0,
    })}</div>`;

function cardHtml(row, list) {
    const button = (action, css = "") =>
        `<button type="button" data-do="${action}" data-id="${row.id}" aria-label="${esc(`${common(action)}: ${row.title}`)}" class="btn ${css}">${esc(common(action))}</button>`;

    return `<div class="flex flex-col gap-3 @2xl:flex-row"><div class="flex min-w-0 flex-1 items-start gap-3">
        ${list.meta.bulk.length ? selectBox(row.id, row.title, list.selected.has(row.id)) : ""}
        ${row.image ? `<img src="${esc(row.image)}" alt="" loading="lazy" class="size-12 shrink-0 rounded-xl bg-sunken object-cover">` : ""}
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <h3 class="font-bold break-words"><bdi>${esc(row.title)}</bdi></h3>
                ${(row.badges ?? []).map(([text, tone]) => badge(text, tone)).join("")}
            </div>
            ${row.subtitle ? `<p class="text-sm break-words text-muted"><bdi>${esc(row.subtitle)}</bdi></p>` : ""}
            ${row.lines?.length ? `<dl class="mt-2 grid gap-x-4 gap-y-1 text-sm @md:grid-cols-2">${row.lines.map(([label, value]) =>
                `<div class="flex gap-1"><dt class="shrink-0 text-muted">${esc(label)}:</dt><dd class="min-w-0 break-words"><bdi>${esc(value)}</bdi></dd></div>`).join("")}</dl>` : ""}
        </div></div>
    <div class="flex shrink-0 flex-wrap items-start gap-2">${button("view")}${row.can_edit ? button("edit") : ""}</div></div>`;
}
