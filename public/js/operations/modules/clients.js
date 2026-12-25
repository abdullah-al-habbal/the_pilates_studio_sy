// public/js/operations/modules/clients.js
//
// The list of clients. One client is client-details.js.

import { openClient } from "./client-details.js";
import { modal } from "./shared/dialog.js";
import { fieldHtml, formActions, formAlert, requireFilled } from "./shared/form.js";
import { dayValue } from "./shared/format.js";
import { List } from "./shared/list.js";
import { badge, onPress, tableRow } from "./shared/parts.js";
import { common, esc, translator } from "./shared/text.js";
import { toast } from "./shared/toast.js";

const t = translator("clients");
const COLUMNS = ["client", "phone", "status", "current_package", "sessions", ""].map((column) => column && t(`table_${column}`));
const TONES = { active: "success", frozen: "info", deactivated: "muted" };

export function initClientsTab(place) {
    const ranking = document.getElementById("clients-ranking");
    const list = new List("clients", {
        place,
        columns: COLUMNS.length,
        source: OperationsAPI.getClients,
        item: rowHtml,
        emptyText: t("no_clients"),
        failedText: t("error_loading"),
        synced: ({ params: chosen }) => ranking.querySelectorAll("[data-filter]").forEach((button) =>
            button.setAttribute("aria-pressed", String(button.dataset.filter === chosen.filter))),
    });
    // One ranking at a time; pressing the active one again shows everybody.
    ranking.addEventListener("click", (event) => {
        const { filter } = event.target.closest("[data-filter]")?.dataset ?? {};
        if (filter) list.set({ filter: list.value("filter") === filter ? "" : filter });
    });
    const onChanged = () => list.load();
    onPress(list.root, { open: ({ dataset }) => place.go(dataset.id) });
    document.querySelector("[data-client-add]").addEventListener("click", () => place.go("new"));
    place.opens({
        id: (at, id) => openClient(at, id, onChanged),
        new: (at) => openNewClient(at, onChanged),
    });
    list.load();
}

function rowHtml(client) {
    const current = client.frozen_package ?? client.active_package;

    return tableRow(COLUMNS, [
        `<bdi class="font-semibold">${esc(client.fullname)}</bdi>`,
        `<bdi dir="ltr">${esc(client.phone_number)}</bdi>`,
        badge(client.status in TONES ? t(`statuses.${client.status}`) : client.status, TONES[client.status]),
        current ? `<span><bdi class="font-medium">${esc(current.name)}</bdi>${client.frozen_package ? ` <span class="text-sm text-muted">${esc(t("frozen_suffix"))}</span>` : ""}
            <bdi dir="ltr" class="text-sm text-muted">(${Number(current.remaining_credits)}/${Number(current.total_credits)})</bdi></span>`
            : `<span class="text-muted">${esc(t("no_package"))}</span>`,
        `${Number(client.sessions_attended)} ${esc(t("attended_suffix"))}`,
        `<button type="button" data-do="open" data-id="${client.id}" aria-label="${esc(`${common("view")}: ${client.fullname ?? ""}`)}" class="btn">${esc(common("view"))}</button>`,
    ]);
}

function openNewClient(place, onChanged) {
    const field = (name, options = {}) => fieldHtml({ prefix: "client", name, label: t(`field_${name}`), ...options });
    const form = modal.show(t("add_client_title"), `<form novalidate class="space-y-5">
        ${formAlert()}
        <div class="grid gap-4 md:grid-cols-2">
            ${field("fullname", { required: true, attributes: "autofocus" })}
            ${field("phone_number", { type: "tel", required: true })}
            ${field("email", { type: "email" })}
            ${field("date_of_birth", { type: "date", attributes: `data-max-date="${dayValue()}"` })}
        </div>
        ${field("password", { dir: "ltr", hint: t("password_hint") })}
        ${formActions({ save: t("create_client") })}</form>`, { place }).querySelector("form");

    modal.watch(form);
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        if (!requireFilled(form)) return;
        const values = Object.fromEntries([...new FormData(form)].map(([name, value]) => [name, value.trim() || null]));
        modal.submit(form, async () => {
            await OperationsAPI.createClient(values);
            modal.close();
            toast(t("client_created"), "success");
            onChanged();
        });
    });
}
