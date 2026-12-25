// public/js/operations/modules/classes.js
//
// The list of classes. Adding and changing one is class-form.js; the page of one class is class-pages.js.

import { openClassForm } from "./class-form.js";
import { confirm } from "./shared/dialog.js";
import { attempt, optionsHtml, whileBusy } from "./shared/form.js";
import { dateRange, timeRange } from "./shared/format.js";
import { List, selectBox } from "./shared/list.js";
import { badge, onPress, tableRow } from "./shared/parts.js";
import { common, esc, problemText, translator } from "./shared/text.js";
import { toast } from "./shared/toast.js";

const t = translator("classes");
const COLUMNS = ["class", "schedule", "capacity", "status", ""].map((column) => column && t(`table_${column}`));

export function initClassesTab(place) {
    const list = new List("classes", {
        place,
        defaults: { sort: "newest", deleted: "active" },
        folded: ["instructor_id", "category_id", "deleted", "upcoming"],
        columns: COLUMNS.length,
        source: OperationsAPI.getClasses,
        item: rowHtml,
        emptyText: t("empty"),
        // Only what makes sense for the classes being shown.
        bulk: () => [
            list.value("deleted") !== "active" && { key: "restore", label: common("restore") },
            list.value("deleted") !== "deleted" && { key: "delete", label: common("delete"), tone: "danger" },
            list.value("deleted") !== "active" && { key: "force", label: common("force_delete"), tone: "danger" },
        ].filter(Boolean),
        onBulk: (key, ids) => place.go(`bulk-${key}`, { ids }),
    });

    /** Asks first, except for what is easily undone. */
    const change = async (at, action, name, run) => {
        const title = { restore: common("restore"), delete: common("delete"), force: common("force_delete") }[action];
        const done = await confirm({ place: at, title: `${title}: ${name}`, text: common(`${{ restore: "restore", delete: "delete_soft", force: "force_delete" }[action]}_confirm`), action: title, danger: action !== "restore", run });
        if (!done) return;
        toast(common("done_message"), "success");
        list.selected.clear();
        list.load();
    };
    /** Deleting is for a class that is there, the other two for one that was deleted. */
    const changeOne = (action, isForDeleted, request) => async (at, id) => {
        const item = await at.load(() => OperationsAPI.getClass(id).then(({ data }) => data));
        if (!item) return;
        item.trashed === isForDeleted ? change(at, action, item.display_title, () => request(id)) : at.fail();
    };
    const changeSeveral = (action) => async (at) => {
        const ids = await list.select(at.params.ids ?? "");
        ids.length ? change(at, action, `(${ids.length})`, () => OperationsAPI.bulkClasses(action, ids)) : at.fail();
    };
    const go = (name) => (button) => whileBusy(button, () => place.go(`${name}:${button.dataset.id}`));

    onPress(list.root, {
        edit: go("edit"),
        status: (button) => attempt(button, async () => {
            await OperationsAPI.setClassStatus(button.dataset.id, button.dataset.status);
            toast(common("saved_message"), "success");
            list.load();
        }),
        restore: go("restore"),
        delete: go("delete"),
        force: go("force"),
    });
    document.getElementById("classes-create-button").addEventListener("click", () => place.go("new"));

    list.load();
    fillFilters(list);
    place.opens({
        new: (at) => openClassForm(at, null, () => list.load()),
        edit: (at, id) => openClassForm(at, id, () => list.load()),
        restore: changeOne("restore", true, OperationsAPI.restoreClass),
        delete: changeOne("delete", false, OperationsAPI.deleteClass),
        force: changeOne("force", true, OperationsAPI.forceDeleteClass),
        "bulk-restore": changeSeveral("restore"),
        "bulk-delete": changeSeveral("delete"),
        "bulk-force": changeSeveral("force"),
    });
}

/** The list does not wait for its dropdowns. */
async function fillFilters(list) {
    try {
        const { data } = await OperationsAPI.getClassOptions();
        const named = (rows) => (rows ?? []).map(({ id, name }) => ({ value: id, label: name }));
        [["status", "all_statuses", data.statuses], ["instructor_id", "all_instructors", named(data.instructors)], ["category_id", "all_categories", named(data.categories)]].forEach(([name, all, options]) => {
            const select = document.getElementById(`classes-${name}`);
            if (select) select.innerHTML = optionsHtml([{ value: "", label: t(all) }, ...options], list.value(name));
        });
    } catch (error) {
        toast(problemText(error), "error");
    }
}

function rowHtml(item, list) {
    const { schedule, display_title: title } = item;
    const isActive = item.status === "active";
    const act = (action, label, more = "") => `<button type="button" data-do="${action}" data-id="${item.id}" ${more} class="menu-item">${esc(label)}</button>`;

    return tableRow(COLUMNS, [
        `<div class="flex items-start gap-2">${selectBox(item.id, title, list.selected.has(item.id))}
            <div class="min-w-0"><bdi class="block font-bold break-words">${esc(title)}</bdi>
                <bdi class="block text-sm text-muted">${esc(item.instructor?.display_name || t("no_instructor"))}</bdi>
                ${item.booking_sessions_count ? badge(t("has_bookings"), "info") : ""}</div></div>`,
        `<span class="tabular-nums"><span class="block">${esc(dateRange(schedule.start_date, schedule.end_date))}</span><bdi dir="ltr" class="block text-sm text-muted">${esc(timeRange(schedule.start_time, schedule.end_time))}</bdi></span>`,
        `<span>${Number(item.total_spots)} <span class="text-sm text-muted">· ${Number(item.upcoming_sessions_count)} ${esc(t("sessions"))}</span></span>`,
        item.trashed ? badge(common("deleted"), "danger") : badge(t(`statuses.${item.status}`), isActive ? "success" : "warning"),
        `<details data-menu class="inline-block text-start"><summary class="btn" aria-label="${esc(`${common("actions")}: ${title}`)}">${esc(common("actions"))}<span class="chevron" aria-hidden="true"></span></summary>
            <div class="menu"><a href="/admin/operations/classes/${item.id}/view" class="menu-item">${esc(common("view"))}</a>
                ${item.trashed ? act("restore", common("restore")) + act("force", common("force_delete"), "data-danger")
                    : act("edit", common("edit")) + act("status", t(isActive ? "deactivate" : "activate"), `data-status="${isActive ? "inactive" : "active"}"`) + act("delete", common("delete"), "data-danger")}</div></details>`,
    ]);
}
