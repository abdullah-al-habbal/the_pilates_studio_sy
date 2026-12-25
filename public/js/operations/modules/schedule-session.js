// public/js/operations/modules/schedule-session.js
//
// One class of the schedule: who has a seat, who came, its capacity. Its waitlist is schedule-waitlist.js, adding people
// who came without a booking is schedule-walkin.js. Each of them opens from here and comes back.

import { openWalkIns } from "./schedule-walkin.js";
import { Waitlist } from "./schedule-waitlist.js";
import { modal } from "./shared/dialog.js";
import { attempt, fieldHtml, formActions, formAlert, requireFilled } from "./shared/form.js";
import { keepFocus } from "./shared/focus.js";
import { longDateText, timeRange } from "./shared/format.js";
import { avatar, badge, empty, meter, notice, onPress, tiles } from "./shared/parts.js";
import { esc, translator } from "./shared/text.js";
import { tablistHtml, wireTablist } from "./shared/tablist.js";
import { toast } from "./shared/toast.js";
import { refreshSnapshot } from "./snapshot.js";

const t = translator("schedule");
const TABS = ["attendees", "waitlist"];
/** Also in UpdateSessionCapacityRequest. */
const MOST_SPOTS = 500;
/** From here on only a few spots are left, in percent. */
const FEW_SPOTS = 75;

/** `onChanged` runs when something about the class was changed: the list behind shows it too. */
export async function openSession(place, id, onChanged = () => {}) {
    const { data } = await modal.load(place, t("title"), () => OperationsAPI.getScheduleSession(id), {
        text: t("session_failed"), isQuiet: Boolean(modal.isOpen && modal.body.querySelector(`[data-session="${id}"]`)),
    });
    show(place, data, onChanged);
}

function show(place, first, onChanged) {
    let session = first;
    const chosenTab = () => (TABS.includes(place.params.tab) ? place.params.tab : TABS[0]);
    const body = modal.show(session.title ?? "—", `<div data-session="${session.id}" class="space-y-5">
        <div data-head class="space-y-4"></div>
        ${tablistHtml("session", session.title ?? t("title"), [
            { key: "attendees", label: t("attendees"), count: session.reserved }, { key: "waitlist", label: t("waitlist"), count: session.waitlist_count },
        ], chosenTab())}</div>`, { place });
    const tabs = wireTablist(body, "session", (tab) => {
        place.set({ tab: tab === TABS[0] ? "" : tab }, { push: true });
        drawPanel();
    });
    const waitlist = new Waitlist(place, session.id);

    const drawPanel = async () => {
        if (chosenTab() === "waitlist") return waitlist.show(tabs.panel);
        waitlist.hide();
        keepFocus(tabs.panel, () => { tabs.panel.innerHTML = attendeesHtml(session); });
    };
    const draw = () => {
        keepFocus(body, () => { body.querySelector("[data-head]").innerHTML = headHtml(session); });
        tabs.count("attendees", session.reserved);
        tabs.count("waitlist", session.waitlist_count);

        return drawPanel();
    };
    /** The class as it is now, without moving what the person is looking at. `after`: the seat that was pressed. */
    const reload = async (after = null) => {
        onChanged();
        const answer = await place.load(() => OperationsAPI.getScheduleSession(session.id), () => toast(t("session_failed"), "error"));
        if (!answer || !body.isConnected) return;
        session = answer.data;
        await draw();
        if (document.activeElement === document.body || document.activeElement === modal.element) nextAfter(after).focus({ preventScroll: true });
    };
    /** What was pressed is gone: the keyboard goes on with the next one who is not marked yet, or with the open tab. */
    const nextAfter = (id) => {
        const rows = [...body.querySelectorAll("[data-seat]")];
        const at = Math.max(rows.findIndex((row) => row.dataset.seat === id), 0);

        return (id && [...rows.slice(at), ...rows].map((row) => row.querySelector("[data-do]")).find(Boolean)) || body.querySelector("[role=tab][aria-selected=true]");
    };
    /** The button stays busy until the seats are read again: nobody is marked twice. */
    const mark = (button, status) => attempt(button, async () => {
        const { id, name } = button.dataset;
        try {
            await OperationsAPI.markAttendance(session.id, id, status);
            toast(t(`marked_${status}`, { name }), "success");
        } finally {
            // Also when it was refused: somebody else may have marked this one meanwhile.
            await reload(id);
        }
    });
    /** Given to everything that opens from here. */
    const context = {
        get session() { return session; },
        back: { label: t("back_to_class") },
        done: () => {
            onChanged();
            refreshSnapshot();
            place.refresh();
        },
        reload,
    };

    const go = (name) => () => place.go(name);
    onPress(body, {
        capacity: go("capacity"), walkin: go("walkin"), ...waitlist.presses,
        attended: (button) => mark(button, "attended"), missed: (button) => mark(button, "missed"),
    });
    place.onParams = () => {
        tabs.select(chosenTab());
        drawPanel();
    };
    draw();
    place.opens({
        capacity: (at) => openCapacity(at, context),
        ...(session.takes_place ? { walkin: (at) => openWalkIns(at, context) } : {}),
        ...waitlist.routes(context),
    });
}

export function statusHtml({ capacity, free_spots: free, fill_pct: percent, waitlist_count: waiting, has_urgent_vacancy: isUrgent }) {
    const [name, tone] = free < 1 || capacity < 1 ? ["full", "danger"] : percent >= FEW_SPOTS ? ["limited", "warning"] : ["open", "success"];

    return `<span class="inline-flex flex-wrap gap-1.5">${badge(t(name), tone)}${waiting ? badge(t("waiting", { count: waiting }), "info") : ""}${isUrgent ? badge(t("urgent"), "danger") : ""}</span>`;
}

const headHtml = (session) => `
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0"><p class="font-semibold">${esc(longDateText(session.date))}</p>
            <p class="text-muted">${esc(timeRange(session.start_time, session.end_time))} · <bdi>${esc(session.instructor ?? "—")}</bdi></p></div>
        ${statusHtml(session)}</div>
    ${session.takes_place ? "" : notice(t("not_taking_place"))}
    <div class="card flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0 flex-1 basis-48">${meter(session.fill_pct, t("seats_taken", session))}<span class="text-sm text-muted">${esc(t("checked_in", { count: session.attended }))}</span></div>
        <button type="button" data-do="capacity" class="btn btn-sm">${esc(t("change_capacity"))}</button></div>`;

const attendeesHtml = (session) => `<div class="space-y-4">
    ${session.takes_place ? `<div class="flex flex-wrap items-center justify-between gap-3">
        <p class="hint min-w-0 flex-1 basis-60">${esc(session.free_spots < 1 ? t("is_full") : session.check_in_open ? "" : t("check_in_later"))}</p>
        <button type="button" data-do="walkin" class="btn btn-primary" ${session.free_spots < 1 ? "disabled" : ""}>${esc(t("walk_ins"))}</button></div>` : ""}
    ${session.seats.length ? `<ul class="space-y-3">${session.seats.map(seatHtml).join("")}</ul>` : empty(t("no_attendees"))}</div>`;

function seatHtml(seat) {
    const name = seat.name ?? t("unknown_client");
    const button = (status, css) => `<button type="button" data-do="${status}" data-id="${seat.id}" data-name="${esc(name)}" aria-label="${esc(t(`mark_${status}`, { name }))}" class="btn ${css}">${esc(t(status))}</button>`;

    return `<li data-seat="${seat.id}" class="card flex flex-wrap items-center gap-3">
        ${avatar(name)}
        <div class="min-w-0 flex-1 basis-40"><p class="font-semibold break-words"><bdi>${esc(name)}</bdi></p>
            <p class="text-sm text-muted"><bdi dir="ltr">${esc(seat.phone ?? "—")}</bdi> · ${esc(t("credits", { count: seat.credits }))}</p></div>
        ${seat.attendance ? badge(t(seat.attendance), seat.attendance === "attended" ? "success" : "warning") : `<div class="flex gap-2">${button("attended", "btn-primary")}${button("missed", "")}</div>`}</li>`;
}

function openCapacity(place, { session, back, done }) {
    const form = modal.show(t("change_capacity"), `<form novalidate class="space-y-5">
        ${formAlert()}
        ${tiles([[t("capacity_now"), session.capacity], [t("capacity_least"), session.reserved]])}
        ${fieldHtml({ prefix: "session", name: "capacity", label: t("capacity_new"), type: "number", value: session.capacity, required: true, hint: t("capacity_max", { max: MOST_SPOTS }), attributes: `inputmode="numeric" min="${Math.max(1, session.reserved)}" max="${MOST_SPOTS}" autofocus` })}
        ${fieldHtml({ prefix: "session", name: "reason", label: t("capacity_reason"), type: "textarea", rows: 3, max: 500, required: true, hint: t("capacity_reason_hint") })}
        ${formActions()}</form>`, { place, back }).querySelector("form");

    // Changed by somebody else since it was typed: the draft says so.
    modal.watch(form, { stamp: session.capacity });
    place.opens({});
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        if (!requireFilled(form)) return;
        modal.submit(form, async () => {
            await OperationsAPI.changeSessionCapacity(session.id, { capacity: form.elements.capacity.value, reason: form.elements.reason.value, current: session.capacity });
            toast(t("capacity_saved"), "success");
            done();
        });
    });
}
