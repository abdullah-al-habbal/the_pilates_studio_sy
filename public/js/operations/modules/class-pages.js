// public/js/operations/modules/class-pages.js
//
// The page of one class: its status, capacity, photos and sessions. The server
// renders it, so each change loads it again.

import { openClassForm } from "./class-form.js";
import { confirm, modal } from "./shared/dialog.js";
import { attempt, fieldHtml, formActions, formAlert, requireFilled } from "./shared/form.js";
import { dayValue } from "./shared/format.js";
import { onPress } from "./shared/parts.js";
import { common, esc, translator } from "./shared/text.js";

const t = translator("classes");

export function initClassDetailPage() {
    const page = document.getElementById("class-detail");
    if (!page) return;
    const id = page.dataset.classId;
    const reload = () => location.reload();
    const run = (button, request) => attempt(button, request).then((isDone) => isDone && reload());
    const remove = async (text, request) => await confirm({ title: text, action: common("delete"), run: request }) && reload();

    onPress(page, {
        edit: (button) => attempt(button, async () => openClassForm((await OperationsAPI.getClass(id)).data, reload)),
        status: (button) => run(button, () => OperationsAPI.setClassStatus(id, button.dataset.status)),
        restore: (button) => run(button, () => OperationsAPI.restoreClass(id)),
        delete: async () => {
            if (await confirm({ title: t("delete_confirm"), text: common("delete_soft_confirm"), action: common("delete"), run: () => OperationsAPI.deleteClass(id) })) location.assign("/admin/operations#classes");
        },
        "photo-main": (button) => run(button, () => OperationsAPI.setPrimaryClassImage(id, button.dataset.id)),
        "photo-delete": ({ dataset }) => remove(t("delete_image_confirm"), () => OperationsAPI.deleteClassImage(id, dataset.id)),
        capacity: ({ dataset }) => openCapacity(id, JSON.parse(page.dataset.newSession).total_spots, dataset.hint, reload),
        "session-add": () => openSession(id, page, null, reload),
        "session-edit": ({ dataset }) => openSession(id, page, JSON.parse(dataset.session), reload),
        "session-delete": ({ dataset }) => remove(t("delete_session_confirm"), () => OperationsAPI.deleteClassSession(id, dataset.id)),
    });

    const upload = page.querySelector("[data-image-upload]");
    upload?.addEventListener("change", () => {
        if (upload.files[0]) run(upload, () => OperationsAPI.uploadClassImage(id, upload.files[0], upload.dataset.first === "1"));
    });
}

/** Asks in the panel's dialog; `send(values)` runs when it is filled in, then the page is loaded again. */
function openForm(title, fields, send, onSaved) {
    const form = modal.show(title, `<form novalidate class="space-y-5">${formAlert()}${fields}${formActions()}</form>`).querySelector("form");
    modal.watch(form);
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
const openCapacity = (id, spots, hint, onSaved) => openForm(t("apply_capacity"),
    `<p class="text-muted">${esc(hint)}</p>${field("capacity", spots, SPOTS)}${field("reason", "", { type: "textarea", rows: 3, max: 500 })}`,
    (values) => OperationsAPI.applyClassCapacity(id, values), onSaved);

/** `page` carries what a new session starts with, and the statuses there are. */
function openSession(classId, page, session, onSaved) {
    const values = session ?? { date: dayValue(), ...JSON.parse(page.dataset.newSession) };

    openForm(t(session ? "edit_session" : "add_session"), `<div class="grid gap-4 md:grid-cols-2">
        ${field("date", values.date, { type: "date" })}
        ${field("total_spots", values.total_spots, SPOTS)}
        ${field("start_time", values.start_time, { type: "time" })}
        ${field("end_time", values.end_time, { type: "time" })}
        ${field("status", values.status, { type: "select", options: JSON.parse(page.dataset.sessionStatuses) })}</div>`,
        (body) => OperationsAPI.saveClassSession(classId, session?.id ?? null, body), onSaved);
}
