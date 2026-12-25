// public/js/operations/modules/schedule.js
//
// The classes of one day. One class is schedule-session.js.

import { markDays } from "./pickers.js";
import { openSession, statusHtml } from "./schedule-session.js";
import { fillClassFilters } from "./shared/class-filters.js";
import { whileBusy } from "./shared/form.js";
import { longDateText, timeRange } from "./shared/format.js";
import { List } from "./shared/list.js";
import { meter, onPress, tableRow } from "./shared/parts.js";
import { common, esc, translator } from "./shared/text.js";
import { toast } from "./shared/toast.js";

const t = translator("schedule");
const COLUMNS = ["class", "time", "seats", "status", ""].map((column) => column && t(`column_${column}`));

export function initScheduleTab(place) {
    const date = document.getElementById("schedule-date");
    const list = new List("schedule", {
        place,
        size: 10,
        // The day is not a filter: there always is one.
        fixed: ["date"],
        columns: COLUMNS.length,
        source: OperationsAPI.getSchedule,
        item: rowHtml,
        emptyText: t("empty"),
        failedText: t("failed"),
        summary: ({ meta }) => t("count", { date: longDateText(meta.date), count: meta.pagination.total }),
    });
    const onChanged = () => list.load();
    const marks = markDays(date, async (from, until) => (await OperationsAPI.getScheduledDays(from, until)).data, { label: t("has_classes"), failedText: t("days_failed") });
    const fillFilters = () => fillClassFilters({ instructor: document.getElementById("schedule-instructor_id"), category: document.getElementById("schedule-category_id") }, (name) => list.value(`${name}_id`));

    onPress(list.root, { open: ({ dataset }) => place.go(dataset.id) });
    list.root.querySelector("[data-schedule-today]").addEventListener("click", () => list.set({ date: "" }));
    list.root.querySelector("[data-schedule-refresh]").addEventListener("click", ({ currentTarget }) => whileBusy(currentTarget, async () => {
        marks.forget();
        await Promise.all([list.load(), fillFilters()]);
        if (list.meta) toast(t("loaded"), "success");
    }));
    place.opens({ id: (at, id) => openSession(at, id, onChanged) });
    fillFilters();
    list.load();
}

function rowHtml(session) {
    return tableRow(COLUMNS, [
        `<bdi class="font-semibold">${esc(session.title ?? "—")}</bdi><span class="block text-sm font-normal text-muted"><bdi>${esc(session.instructor ?? "—")}</bdi></span>`,
        `<span><span class="font-semibold tabular-nums">${esc(timeRange(session.start_time, session.end_time))}</span><span class="block text-sm text-muted">${esc(t("minutes", { count: session.duration_minutes }))}</span></span>`,
        `<span>${meter(session.fill_pct, t("seats_taken", session))}<span class="block text-sm text-muted">${esc(t("checked_in", { count: session.attended }))}</span></span>`,
        statusHtml(session),
        `<button type="button" data-do="open" data-id="${session.id}" aria-label="${esc(`${common("view")}: ${session.title ?? ""}, ${timeRange(session.start_time, session.end_time)}`)}" class="btn">${esc(common("view"))}</button>`,
    ]);
}
