// public/js/operations/modules/schedule-walkin.js
//
// People who came to a class without a booking: clients of the studio, or somebody new.

import { modal } from "./shared/dialog.js";
import { fieldHtml, formActions, formAlert, requireFilled, setAlert, setError } from "./shared/form.js";
import { lookupHtml, peopleSource, wireLookup } from "./shared/lookup.js";
import { notice, onPress } from "./shared/parts.js";
import { common, esc, translator } from "./shared/text.js";
import { toast } from "./shared/toast.js";

const t = translator("schedule");
const clients = translator("clients");

/** context = { session, back, done }: see schedule-session.js. */
export function openWalkIns(place, context) {
    const { session, back, done } = context;
    /** [{ id, name, phone }] */
    let chosen = [];
    const free = session.free_spots;

    const body = modal.show(t("walk_ins"), free < 1 ? notice(t("is_full")) : `<form novalidate class="space-y-5">
        ${formAlert()}
        <div class="notice space-y-1" data-tone="info"><p>${esc(t(session.check_in_open ? "walk_ins_now" : "walk_ins_later"))}</p><p>${esc(t("walk_ins_credit"))}</p></div>
        <div><label for="walkin-search" class="label">${esc(t("walk_ins_who"))}</label>
            ${lookupHtml({ id: "walkin-search", placeholder: t("walk_ins_search") })}
            <p data-count role="status" class="hint"></p></div>
        <ul data-chosen class="space-y-2 empty:hidden"></ul>
        <button type="button" data-do="new" class="btn">${esc(t("new_client"))}</button>
        ${formActions({ save: t("walk_ins_add") })}</form>`, { place, back });
    place.opens(free < 1 ? {} : { new: (at) => openNewWalkIn(at, context) });
    if (free < 1) return;

    const form = body.querySelector("form");
    const box = form.querySelector("[data-lookup]");
    const drawChosen = () => {
        form.querySelector("[data-chosen]").innerHTML = chosen.map(({ id, name, phone }) => `<li class="well flex items-center justify-between gap-3">
            <span class="min-w-0 break-words"><bdi class="font-semibold">${esc(name)}</bdi> <bdi dir="ltr" class="text-sm text-muted">${esc(phone ?? "")}</bdi></span>
            <button type="button" data-do="take-back" data-id="${id}" aria-label="${esc(`${common("remove_row")}: ${name}`)}" class="btn btn-icon btn-sm">&times;</button></li>`).join("");
        form.querySelector("[data-count]").textContent = chosen.length < free ? t("walk_ins_chosen", { count: chosen.length, free }) : t("walk_ins_filled");
        // More than there are spots can never be chosen.
        const field = box.querySelector("[role=combobox]");
        const hadFocus = document.activeElement === field;
        field.disabled = chosen.length >= free;
        if (hadFocus && field.disabled) form.querySelector("[type=submit]").focus();
    };
    const change = (next) => {
        chosen = next;
        setAlert(form, "");
        drawChosen();
        draft.save();
    };

    wireLookup(box, peopleSource(session.id, "walkin", () => chosen.map(({ id }) => id)), {
        keep: false,
        onPick: (person) => person && !chosen.some(({ id }) => id === person.value) && change([...chosen, { id: person.value, name: person.label, phone: person.hint }]),
    });
    onPress(body, {
        "take-back": ({ dataset }) => {
            change(chosen.filter(({ id }) => id !== Number(dataset.id)));
            box.querySelector("[role=combobox]").focus();
        },
        new: () => place.go("new"),
    });
    const draft = modal.watch(form, { isChanged: () => chosen.length > 0 });
    chosen = (draft.part("chosen", () => chosen) ?? []).slice(0, free);
    drawChosen();

    form.addEventListener("submit", (event) => {
        event.preventDefault();
        if (!chosen.length) {
            setAlert(form, t("walk_ins_none"));
            return box.querySelector("[role=combobox]").focus();
        }
        modal.submit(form, async () => {
            const { data: { added, refused } } = await OperationsAPI.addWalkIns(session.id, chosen.map(({ id }) => id));
            toast(t("walk_ins_added", { count: added.length }), "success");
            // Who could not be added is read above the class, by name.
            if (refused.length) toast(`${t("walk_ins_refused")} ${refused.map(({ name, reason }) => `${name}: ${reason}`).join(" ")}`, "error");
            done();
        });
    });
}

/** Said while typing, before the form is sent. The server checks again. */
const CONTACTS = { phone_number: "error_phone_taken", email: "error_email_taken" };
const SHORTEST_CONTACT = 3;

export function openNewWalkIn(place, { session, done }) {
    const field = (name, options = {}) => fieldHtml({ prefix: "walkin", name, label: clients(`field_${name}`), ...options });
    const form = modal.show(t("new_client"), `<form novalidate class="space-y-5">
        ${formAlert()}
        <div class="grid gap-4 md:grid-cols-2">
            ${field("fullname", { required: true, max: 255, attributes: "autofocus" })}
            ${field("phone_number", { type: "tel", required: true, max: 20 })}
            ${field("email", { type: "email", max: 255 })}
        </div>
        <p class="hint">${esc(t(session.check_in_open ? "walk_ins_now" : "walk_ins_later"))}</p>
        ${formActions({ save: t("new_client_add") })}</form>`, { place, back: { label: t("back_to_walk_ins") } }).querySelector("form");

    modal.watch(form);
    place.opens({});
    wireContacts(form);
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        if (!requireFilled(form)) return;
        const values = Object.fromEntries([...new FormData(form)].map(([name, value]) => [name, value.trim() || null]));
        modal.submit(form, async () => {
            await OperationsAPI.addNewWalkIn(session.id, values);
            toast(t("new_client_added", { name: values.fullname }), "success");
            done();
        });
    });
}

function wireContacts(form) {
    const timers = {};
    form.addEventListener("input", ({ target }) => {
        const { name } = target;
        if (!(name in CONTACTS)) return;
        clearTimeout(timers[name]);
        const value = target.value.trim();
        if (value.length < SHORTEST_CONTACT) return;
        timers[name] = setTimeout(async () => {
            try {
                const { data } = await OperationsAPI.checkClientContact(name, value);
                // Typed on meanwhile, or closed.
                if (form.isConnected && target.value.trim() === value && !data.available) setError(form, name, clients(CONTACTS[name]));
            } catch {
                // Only a help: saving checks it and says why it failed.
            }
        }, 500);
    });
}
