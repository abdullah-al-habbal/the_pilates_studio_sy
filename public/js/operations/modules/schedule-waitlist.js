// public/js/operations/modules/schedule-waitlist.js
//
// Who waits for a class, in order. The server decides whether it takes more people (`can_add`) and who can take a spot.

import { confirm, modal } from "./shared/dialog.js";
import { errorHtml, formActions, formAlert, requireFilled, setAlert } from "./shared/form.js";
import { keepFocus } from "./shared/focus.js";
import { dateTimeText } from "./shared/format.js";
import { lookupHtml, peopleSource, wireLookup } from "./shared/lookup.js";
import { badge, empty, loading, notice, showFailed, tiles } from "./shared/parts.js";
import { esc, translator } from "./shared/text.js";
import { toast } from "./shared/toast.js";

const t = translator("schedule");
const nameOf = (entry) => entry.user?.name ?? t("unknown_client");

export class Waitlist {
    #place;
    #sessionId;
    #panel = null;
    /** The answer of the server, or null until it is there. */
    #queue = null;

    constructor(place, sessionId) {
        this.#place = place;
        this.#sessionId = sessionId;
    }

    /** What the buttons of the panel open. */
    presses = {
        join: () => this.#place.go("join"),
        "assign-next": () => this.#place.go("assign-next"),
        assign: ({ dataset }) => this.#place.go(`assign:${dataset.id}`),
        remove: ({ dataset }) => this.#place.go(`remove:${dataset.id}`),
    };

    async show(panel) {
        this.#panel = panel;
        if (!this.#queue) panel.innerHTML = loading();
        try {
            await this.#load();
        } catch (error) {
            if (this.#panel === panel && panel.isConnected) showFailed(panel, error, () => this.show(panel), t("waitlist_failed"));
            return;
        }
        // Another tab was opened meanwhile.
        if (this.#panel === panel && panel.isConnected) keepFocus(panel, () => { panel.innerHTML = panelHtml(this.#queue); });
    }

    hide() {
        this.#panel = null;
    }

    async #load() {
        this.#queue = (await OperationsAPI.getSessionWaitlist(this.#sessionId)).data;

        return this.#queue;
    }

    routes({ session, back, done, reload }) {
        /** Asks with what is true now, also when a link leads straight to the question. */
        const ask = (find, question) => async (place, id) => {
            const queue = await place.load(() => this.#load());
            if (!queue) return;
            const entry = find(queue, id);
            if (!entry) return place.fail();
            const { success, ...asked } = question(entry);
            if (await confirm({ place, ...asked })) toast(success, "success");
            // Also when it was refused: the queue has changed since it was read.
            reload();
        };
        const assign = (entryId) => () => OperationsAPI.assignWaitlistSeat(session.id, entryId);
        const canTake = (queue) => (entry) => queue.free_spots > 0 && entry.eligible;

        return {
            join: async (place) => {
                const queue = await place.load(() => this.#load());
                if (queue) queue.can_add ? openJoin(place, { session, back, done }) : place.fail();
            },
            "assign-next": ask((queue) => queue.entries.find(canTake(queue)), () => ({
                title: t("assign_next"), text: t("assign_next_text"), action: t("assign"), danger: false, run: assign(null), success: t("assigned"),
            })),
            assign: ask((queue, id) => queue.entries.filter(canTake(queue)).find((entry) => entry.id === id), (entry) => ({
                title: t("assign"), text: t("assign_text", { name: nameOf(entry) }), action: t("assign"), danger: false, run: assign(entry.id), success: t("assigned"),
            })),
            remove: ask((queue, id) => queue.entries.find((entry) => entry.id === id), (entry) => ({
                title: t("remove_title"), text: t("remove_text", { name: nameOf(entry) }), action: t("remove"),
                run: () => OperationsAPI.removeFromWaitlist(session.id, entry.id), success: t("removed"),
            })),
        };
    }
}

const panelHtml = (queue) => `<div class="space-y-4">
    ${queue.state_message ? notice(queue.state_message, queue.can_add ? "info" : "warning") : ""}
    ${queue.has_urgent_vacancy ? notice(t("urgent"), "danger") : ""}
    ${tiles([[t("free_spots"), queue.free_spots], [t("open_spots"), queue.open_vacancies]])}
    <div class="flex flex-wrap gap-2 empty:hidden">${queue.free_spots > 0 && queue.entries.some(({ eligible }) => eligible) ? `<button type="button" data-do="assign-next" class="btn btn-primary">${esc(t("assign_next"))}</button>` : ""}${queue.can_add ? `<button type="button" data-do="join" class="btn">${esc(t("join"))}</button>` : ""}</div>
    ${queue.entries.length ? `<ol class="space-y-3">${queue.entries.map((entry) => entryHtml(entry, queue.free_spots > 0)).join("")}</ol>` : empty(t("waitlist_empty"))}</div>`;

function entryHtml(entry, hasSpot) {
    const name = nameOf(entry);
    const button = (action, text, label, css) => `<button type="button" data-do="${action}" data-id="${entry.id}" aria-label="${esc(t(label, { name }))}" class="btn ${css}">${esc(t(text))}</button>`;
    const details = [
        entry.user && `<bdi dir="ltr">${esc(entry.user.phone ?? "—")}</bdi>`, esc(t("credits", { count: entry.user?.credits ?? 0 })),
        entry.added_by_staff && esc(t("added_by_staff")), entry.offer && esc(t("offer_expires", { date: dateTimeText(entry.offer.expires_at) })),
    ].filter(Boolean);

    return `<li class="card flex flex-wrap items-center gap-3">
        <span class="badge tabular-nums" data-tone="info"><span aria-hidden="true">${entry.position}</span><span class="sr-only">${esc(t("position", { position: entry.position }))}</span></span>
        <div class="min-w-0 flex-1 basis-48 space-y-1"><p class="font-semibold break-words"><bdi>${esc(name)}</bdi> ${badge(t(entry.eligible ? "eligible" : "not_eligible"), entry.eligible ? "success" : "warning")}</p>
            <p class="text-sm text-muted">${details.join(" · ")}</p></div>
        <div class="flex flex-wrap gap-2">${hasSpot && entry.eligible ? button("assign", "assign", "assign_to", "btn-primary") : ""}${button("remove", "remove", "remove_from", "btn-danger")}</div></li>`;
}

function openJoin(place, { session, back, done }) {
    /** The overlapping entry this client would give up: { person, entry }. */
    let conflict = null;
    const form = modal.show(t("join"), `<form novalidate class="space-y-5">
        ${formAlert()}
        <div><label for="join-user_id" class="label">${esc(t("join_who"))}</label>
            ${lookupHtml({ id: "join-user_id", name: "user_id", key: "user_id", placeholder: t("walk_ins_search"), required: true, describedBy: "join-hint join-error-user_id" })}
            <p id="join-hint" class="hint">${esc(t("join_hint"))}</p>${errorHtml("join", "user_id")}</div>
        ${formActions({ save: t("join") })}</form>`, { place, back }).querySelector("form");
    const submit = form.querySelector("[type=submit]");
    const setConflict = (next) => {
        conflict = next;
        submit.textContent = t(next ? "replace" : "join");
    };

    wireLookup(form.querySelector("[data-lookup]"), peopleSource(session.id, "waitlist"), {
        onPick: () => {
            if (conflict) setAlert(form, "");
            setConflict(null);
        },
    });
    modal.watch(form);
    place.opens({});
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        if (!requireFilled(form)) return;
        const person = form.elements.user_id.value;
        modal.submit(form, async () => {
            await OperationsAPI.addToWaitlist(session.id, { user_id: person, replace_entry_id: conflict?.person === person ? conflict.entry : null });
            toast(t("joined"), "success");
            done();
        }, (error) => {
            if (error.code !== "WAITLIST_TIME_CONFLICT" || !error.errors?.conflict) {
                setConflict(null);
                return false;
            }
            // Sent once more it gives up the other one: the server does both together.
            setAlert(form, error.message);
            setConflict({ person, entry: error.errors.conflict.entry_id });

            return true;
        });
    });
}
