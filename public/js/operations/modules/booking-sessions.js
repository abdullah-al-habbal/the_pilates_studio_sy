// public/js/operations/modules/booking-sessions.js
//
// The classes booked on one package: attendance, cancelling, adding a class. And the package's own dates.

import { classFiltersHtml, wireClassFilters } from "./shared/class-filters.js";
import { modal } from "./shared/dialog.js";
import { checkHtml, fieldHtml, formActions, formAlert, optionsHtml, requireFilled, setAlert } from "./shared/form.js";
import { dateText, dayValue, timeText } from "./shared/format.js";
import { fold, folds } from "./shared/fold.js";
import { badge, onPress, showFailed, table } from "./shared/parts.js";
import { common, esc, translator } from "./shared/text.js";
import { toast } from "./shared/toast.js";

const t = translator("clients");

/** context = { client, back, done }: see client-details.js. */
export async function openBookingSessions(place, booking, context) {
    const title = `${t("sessions_modal_title")}: ${booking.package_name ?? ""}`;
    const { data } = await modal.load(place, title, () => OperationsAPI.getBookingSessions(booking.id), { back: context.back, text: t("sessions_load_failed") });
    show(place, booking, title, data, context);
}

function show(place, booking, title, rows, context) {
    /** Classes found for adding, and the ones already chosen. */
    let found = [];
    let added = [];
    let request = 0;

    const body = modal.show(title, `<form novalidate class="space-y-5">
        ${formAlert()}
        ${rows.length ? table(t("sessions_modal_title"), ["class", "when", "status", "change"].map((column) => t(`sessions_col_${column}`)), rows.map(rowCells), { first: 8 }) : `<p class="card empty">${esc(t("sessions_empty"))}</p>`}
        ${folds([fold("sessions.add", esc(t("add_title")), `<div class="space-y-4">
            ${classFiltersHtml("add", { date: place.params.date ?? dayValue() })}
            <div data-found data-list class="max-h-72 space-y-2 overflow-y-auto"></div>
            </div>`, { isOpen: !rows.length })])}
        <ul data-added class="space-y-2 empty:hidden"></ul>
        ${formActions()}</form>`, { place, back: context.back });
    const form = body.querySelector("form");
    const foundHolder = form.querySelector("[data-found]");

    const drawAdded = () => {
        form.querySelector("[data-added]").innerHTML = added.map((item, index) => `<li class="notice flex items-center justify-between gap-3" data-tone="success">
            <input type="hidden" name="added" value="${item.id}:${item.status}">
            <span><bdi>${esc(item.label)}</bdi> · <b>${esc(t(`add_as_${item.status}`))}</b></span>
            <button type="button" data-do="take-back" data-index="${index}" aria-label="${esc(`${common("remove_row")}: ${item.label}`)}" class="btn btn-icon btn-sm">&times;</button></li>`).join("");
    };
    const search = async ({ date, instructor, category }) => {
        const newest = ++request;
        const isStale = () => newest !== request || !foundHolder.isConnected;
        const day = date ?? dayValue();
        foundHolder.setAttribute("aria-busy", "true");
        try {
            const { data } = await OperationsAPI.getSchedule({ date: day, instructor_id: instructor, category_id: category, per_page: 100 });
            if (isStale()) return;
            found = data.map((item) => ({ ...item, label: `${item.title}, ${dateText(day)}, ${timeText(item.start_time)}` }));
            foundHolder.innerHTML = found.map(foundHtml).join("") || `<p class="empty">${esc(t("add_none"))}</p>`;
        } catch (error) {
            if (!isStale()) showFailed(foundHolder, error, () => search({ date, instructor, category }), t("sessions_load_failed"));
        }
        if (!isStale()) foundHolder.removeAttribute("aria-busy");
    };

    onPress(body, {
        add: ({ dataset }) => {
            const item = found.find((candidate) => candidate.id === Number(dataset.id));
            if (added.some((other) => other.id === item.id)) return;
            added.push({ id: item.id, label: item.label, status: form.querySelector(`[data-add-status="${item.id}"]`).value });
            drawAdded();
            draft.save();
        },
        "take-back": ({ dataset }) => {
            added.splice(Number(dataset.index), 1);
            drawAdded();
            draft.save();
        },
    });
    form.addEventListener("change", ({ target }) => {
        const override = form.querySelector(`[data-override="${target.dataset.change}"]`);
        if (override) override.hidden = target.value !== "cancelled";
    });
    wireClassFilters(body, search, { place, date: dayValue() });
    const draft = modal.watch(form);
    const chosen = draft.part("added", () => added);
    // Once the form is known as it was: chosen classes are a change.
    draft.restored.then(() => {
        added = chosen ?? added;
        drawAdded();
    });
    place.opens({});

    form.addEventListener("submit", (event) => {
        event.preventDefault();
        const items = [
            ...[...form.querySelectorAll("[data-change]")].filter((select) => select.value).map(({ value, dataset: { change: id } }) => ({
                booking_session_id: Number(id),
                status: value,
                ...(value === "cancelled" ? { override: Boolean(form.elements[`override_${id}`]?.checked) } : {}),
            })),
            ...added.map(({ id, status }) => ({ class_session_id: id, status })),
        ];
        if (!items.length) return setAlert(form, t("sessions_nothing_changed"));
        modal.submit(form, async () => {
            await OperationsAPI.saveBookingSessions(booking.id, items);
            toast(t("sessions_saved"), "success");
            context.done();
        });
    });
}

function statusText(row) {
    if (row.status === "cancelled") return badge(t("sessions_cancelled"), "danger");
    if (row.attendance_status === "attended") return badge(t("sessions_attended"), "success");
    if (row.attendance_status === "missed") return badge(t("sessions_missed"), "warning");

    return badge(t(row.can_mark_missed ? "sessions_unmarked" : "sessions_reserved"), row.can_mark_missed ? "muted" : "info");
}

/** Only what the server would accept for this class now. */
const changes = (row) => (row.status !== "reserved" ? [] : [
    row.can_mark_attended && row.attendance_status !== "attended" && ["attended", "sessions_attended"],
    row.can_mark_missed && row.attendance_status !== "missed" && ["missed", "sessions_missed"],
    row.can_cancel && ["cancelled", row.inside_cancel_window ? "sessions_cancelled_waiver" : "sessions_cancelled"],
    row.can_cancel && row.inside_cancel_window && ["late_cancelled", "sessions_late_cancel"],
].filter(Boolean).map(([value, key]) => ({ value, label: t(key) })));

function rowCells(row) {
    const options = changes(row);

    return [
        `<bdi class="font-semibold">${esc(row.class_title ?? "—")}</bdi><span class="block text-sm text-muted">${esc([row.instructor_name, row.category_name].filter(Boolean).join(" · "))}</span>`,
        `<span>${esc(dateText(row.date))}, ${esc(row.starts_at ?? "—")} ${row.inside_cancel_window ? badge(t("sessions_inside_window"), "warning") : ""}</span>`,
        statusText(row),
        options.length ? `<div><select name="change_${row.id}" data-change="${row.id}" aria-label="${esc(`${t("sessions_col_change")}: ${row.class_title ?? ""}, ${dateText(row.date)}`)}" class="input">${optionsHtml([{ value: "", label: t("sessions_keep") }, ...options])}</select>
            ${row.inside_cancel_window ? `<div data-override="${row.id}" hidden>${checkHtml({ name: `override_${row.id}`, label: t("sessions_override") })}</div>` : ""}</div>` : "—",
    ];
}

const foundHtml = (item) => `<div class="well flex flex-wrap items-center justify-between gap-3">
    <div class="min-w-0"><p class="font-semibold break-words"><bdi>${esc(item.title)}</bdi></p>
        <p class="text-sm text-muted">${esc([timeText(item.start_time), item.instructor].filter(Boolean).join(" · "))}</p></div>
    <div class="flex gap-2">
        <select data-add-status="${item.id}" aria-label="${esc(`${t("sessions_col_status")}: ${item.label}`)}" class="input">${optionsHtml(["reserved", "attended", "missed"].map((status) => ({ value: status, label: t(`add_as_${status}`) })))}</select>
        <button type="button" data-do="add" data-id="${item.id}" aria-label="${esc(`${common("add_row")}: ${item.label}`)}" class="btn">${esc(common("add_row"))}</button></div></div>`;

/** When the package was bought and when it ends. */
export function openBookingDates(place, booking, context) {
    const field = (name, more = {}) => fieldHtml({ prefix: "booking", name, type: "date", label: t(`edit_${name}`), value: booking[name] ?? "", ...more });
    const form = modal.show(`${t("edit_modal_title")}: ${booking.package_name ?? ""}`, `<form novalidate class="space-y-5">
        ${formAlert()}
        <p class="text-muted">${esc(t("edit_hint"))}</p>
        <div class="grid gap-4 md:grid-cols-2">${field("purchased_at", { required: true })}${field("expires_at")}</div>
        ${formActions()}</form>`, { place, back: context.back }).querySelector("form");

    modal.watch(form);
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        if (!requireFilled(form)) return;
        modal.submit(form, async () => {
            await OperationsAPI.updateBooking(booking.id, { purchasedAt: form.elements.purchased_at.value, expiresAt: form.elements.expires_at.value });
            toast(t("edit_saved"), "success");
            context.done();
        });
    });
}
