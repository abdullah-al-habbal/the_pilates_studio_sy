// public/js/operations/modules/class-pages.js
//
// The page of one class: its status, capacity, photos and sessions. The server
// renders it, so each change loads it again.

import { openClassForm } from "./class-form.js";
import { confirm, modal } from "./shared/dialog.js";
import { attempt, fieldHtml, formActions, formAlert, requireFilled } from "./shared/form.js";
import { dayValue } from "./shared/format.js";
import { onPress } from "./shared/parts.js";
import { settled } from "./shared/place.js";
import { common, esc, translator } from "./shared/text.js";

const t = translator("classes");

/** A page of its own: tabs.js starts it with the first place of its address, which has no name. */
export function openClassPage(place) {
    const page = document.getElementById("class-detail");
    const id = Number(page.dataset.classId);
    const reload = () => settled(() => location.reload());
    const run = (button, request) => attempt(button, request).then((isDone) => isDone && reload());
    const remove = async (at, text, request) => await confirm({ place: at, title: text, action: common("delete"), run: request }) && reload();
    /** Only what the page offers can be opened: a class that was deleted has no buttons. */
    const buttonOf = (action, item = null) => page.querySelector(`[data-do="${action}"]${item === null ? "" : `[data-id="${item}"]`}`);
    const withButton = (action, open) => (at, item) => {
        const button = buttonOf(action, item);
        button ? open(at, item, button.dataset) : at.fail();
    };
    const go = (name) => ({ dataset }) => place.go(dataset.id ? `${name}:${dataset.id}` : name);

    onPress(page, {
        edit: go("edit"),
        status: (button) => run(button, () => OperationsAPI.setClassStatus(id, button.dataset.status)),
        restore: (button) => run(button, () => OperationsAPI.restoreClass(id)),
        delete: go("delete"),
        "photo-main": (button) => run(button, () => OperationsAPI.setPrimaryClassImage(id, button.dataset.id)),
        "photo-delete": go("photo-delete"),
        capacity: go("capacity"),
        "session-add": go("session-add"),
        "session-edit": go("session-edit"),
        "session-delete": go("session-delete"),
    });
    place.opens({
        edit: withButton("edit", (at) => openClassForm(at, id, reload)),
        delete: withButton("delete", async (at) => {
            const done = await confirm({ place: at, title: t("delete_confirm"), text: common("delete_soft_confirm"), action: common("delete"), run: () => OperationsAPI.deleteClass(id) });
            if (done) settled(() => location.assign("/admin/operations#classes"));
        }),
        "photo-delete": withButton("photo-delete", (at, photo) => remove(at, t("delete_image_confirm"), () => OperationsAPI.deleteClassImage(id, photo))),
        capacity: withButton("capacity", (at, _item, { hint }) => openCapacity(at, id, JSON.parse(page.dataset.newSession).total_spots, hint, reload)),
        "session-add": withButton("session-add", (at) => openSession(at, id, page, null, reload)),
        "session-edit": withButton("session-edit", (at, _item, { session }) => openSession(at, id, page, JSON.parse(session), reload)),
        "session-delete": withButton("session-delete", (at, session) => remove(at, t("delete_session_confirm"), () => OperationsAPI.deleteClassSession(id, session))),
    });

    const upload = page.querySelector("[data-image-upload]");
    upload?.addEventListener("change", () => {
        if (upload.files[0]) run(upload, () => OperationsAPI.uploadClassImage(id, upload.files[0], upload.dataset.first === "1"));
    });
}

/** Asks in the panel's dialog; `send(values)` runs when it is filled in, then the page is loaded again. */
function openForm(place, title, fields, send, onSaved) {
    const form = modal.show(title, `<form novalidate class="space-y-5">${formAlert()}${fields}${formActions()}</form>`, { place }).querySelector("form");
    modal.watch(form);
    place.opens({});
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        if (!requireFilled(form)) return;
        modal.submit(form, async () => {
            await send(Object.fromEntries(new FormData(form)));
            modal.close();
            onSaved();
        });
    });
}

const field = (name, value, more) => fieldHtml({ prefix: "class", name, label: t(name), value, required: true, ...more });
const SPOTS = { label: t("capacity"), type: "number", attributes: 'min="1" max="999" step="1" inputmode="numeric"' };

/** A new capacity for the class and every session still to come. */
const openCapacity = (place, id, spots, hint, onSaved) => openForm(place, t("apply_capacity"),
    `<p class="text-muted">${esc(hint)}</p>${field("capacity", spots, SPOTS)}${field("reason", "", { type: "textarea", rows: 3, max: 500 })}`,
    (values) => OperationsAPI.applyClassCapacity(id, values), onSaved);

/** `page` carries what a new session starts with, and the statuses there are. */
function openSession(place, classId, page, session, onSaved) {
    const values = session ?? { date: dayValue(), ...JSON.parse(page.dataset.newSession) };

    openForm(place, t(session ? "edit_session" : "add_session"), `<div class="grid gap-4 md:grid-cols-2">
        ${field("date", values.date, { type: "date" })}
        ${field("total_spots", values.total_spots, SPOTS)}
        ${field("start_time", values.start_time, { type: "time" })}
        ${field("end_time", values.end_time, { type: "time" })}
        ${field("status", values.status, { type: "select", options: JSON.parse(page.dataset.sessionStatuses) })}</div>`,
        (body) => OperationsAPI.saveClassSession(classId, session?.id ?? null, body), onSaved);
}
