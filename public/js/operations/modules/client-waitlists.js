// public/js/operations/modules/client-waitlists.js
//
// Every waiting list a client is on, and was on lately. Staff can take the client off one; the server says of each
// entry whether that is still possible (`actions`).

import { confirm, modal } from "./shared/dialog.js";
import { dateText, dateTimeText, timeRange } from "./shared/format.js";
import { badge, onPress } from "./shared/parts.js";
import { esc, translator } from "./shared/text.js";
import { toast } from "./shared/toast.js";

const t = translator("clients");
const TONES = { waiting: "warning", offered: "info", booked: "success", booked_by_admin: "success", booked_directly: "success" };

/** context = { client, back }: see client-details.js. */
export async function openClientWaitlists(place, context) {
    const { back, client } = context;
    const title = `${t("waitlist_title")}: ${client.name}`;
    const { data } = await modal.load(place, title, () => OperationsAPI.getClientWaitlists(client.id), {
        back, text: t("waitlist_failed"), isQuiet: Boolean(modal.isOpen && modal.body.querySelector("[data-waitlists]")),
    });
    const body = modal.show(title, `<div data-waitlists class="space-y-6">
        ${sectionHtml("waitlist_live", data.live, "waitlist_empty")}
        ${data.history.length ? sectionHtml("waitlist_history", data.history) : ""}</div>`, { place, back });
    onPress(body, { remove: ({ dataset }) => place.go(`remove:${dataset.id}`) });
    place.opens({
        remove: (at, id) => {
            const entry = data.live.find((item) => item.id === id && item.actions.includes("remove"));
            entry ? remove(at, entry, () => openClientWaitlists(place, context)) : at.fail();
        },
    });
}

async function remove(place, entry, reload) {
    const done = await confirm({
        place, title: t("waitlist_remove"),
        text: `${entry.class_title ?? "—"}, ${dateText(entry.session_date)}`,
        action: t("waitlist_remove"),
        run: () => OperationsAPI.removeFromWaitlist(entry.session_id, entry.id),
    });
    if (done) toast(t("waitlist_removed"), "success");
    // Also when it was refused: the entry may have been closed meanwhile.
    reload();
}

const sectionHtml = (title, entries, emptyText) => `<section class="space-y-3"><h2 class="section-title">${esc(t(title))} (${entries.length})</h2>
    ${entries.length ? `<ul class="space-y-3">${entries.map(entryHtml).join("")}</ul>` : `<p class="card empty">${esc(t(emptyText))}</p>`}</section>`;

function entryHtml(entry) {
    const details = [
        entry.is_live && entry.position ? t("waitlist_position", { position: entry.position, size: entry.queue_size ?? entry.position }) : "",
        t("waitlist_joined", { date: dateTimeText(entry.joined_at) }),
        entry.offer_expires_at ? t("waitlist_offer_expires", { date: dateTimeText(entry.offer_expires_at) }) : "",
        entry.added_by_staff ? t("waitlist_added_by_staff") : "",
    ].filter(Boolean);

    return `<li class="card space-y-3">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0"><p class="font-bold break-words"><bdi>${esc(entry.class_title ?? "—")}</bdi></p>
                <p class="text-sm text-muted">${esc([entry.session_date && dateText(entry.session_date), entry.session_date && timeRange(entry.start_time, entry.end_time), entry.instructor, entry.category].filter(Boolean).join(" · "))}</p></div>
            ${badge(entry.status_label, TONES[entry.status])}</div>
        <ul class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted">${details.map((text) => `<li>${esc(text)}</li>`).join("")}</ul>
        <div class="flex flex-wrap items-center justify-between gap-3">
            ${entry.session_date ? `<a href="/admin/scheduler?date=${encodeURIComponent(entry.session_date)}&session=${entry.session_id}&tab=waitlist" target="_blank" rel="noopener" class="link">${esc(t("waitlist_open_scheduler"))}</a>` : ""}
            ${entry.actions.includes("remove") ? `<button type="button" data-do="remove" data-id="${entry.id}" class="btn btn-danger">${esc(t("waitlist_remove"))}</button>` : `<span class="hint">${esc(t("waitlist_no_actions"))}</span>`}</div></li>`;
}
