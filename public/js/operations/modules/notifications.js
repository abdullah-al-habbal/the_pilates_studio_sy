// public/js/operations/modules/notifications.js

import { Draft } from "./shared/draft.js";
import { missingFields, sendForm, showProblems } from "./shared/form.js";
import { timeText } from "./shared/format.js";
import { clientSource, lookupHtml, wireLookup } from "./shared/lookup.js";
import { notice, tiles } from "./shared/parts.js";
import { common, esc, problemText, translator } from "./shared/text.js";
import { toast } from "./shared/toast.js";

const t = translator("notifications");

export function initNotificationsTab(place) {
    const form = document.getElementById("notification-form");
    const picker = document.getElementById("notif-user-picker");
    const chosenList = document.getElementById("notif-selected-users");
    /** The clients chosen: id → name. */
    const draft = new Draft(form, place);
    const chosen = new Map(draft.part("recipients", () => [...chosen]));

    const drawChosen = () => {
        chosenList.innerHTML = chosen.size ? [...chosen].map(([id, name]) => `<span class="badge inline-flex max-w-full items-center gap-1 pe-0!" data-tone="info">
            <bdi class="truncate">${esc(name)}</bdi>
            <button type="button" data-remove-user="${id}" aria-label="${esc(`${common("remove_row")}: ${name}`)}" class="btn btn-icon btn-sm">&times;</button></span>`).join("")
            : `<p class="text-sm text-muted">${esc(t("no_users_selected"))}</p>`;
    };

    const field = document.getElementById("notif-user-field");
    field.innerHTML = lookupHtml({ id: "notif-user-search", key: "user_ids", placeholder: t("user_search_placeholder"), describedBy: "notif-error-user_ids" });
    wireLookup(field.querySelector("[data-lookup]"), clientSource, {
        keep: false,
        onPick: (client) => {
            if (!client) return;
            chosen.set(Number(client.value), client.label);
            showProblems(form, {});
            form.querySelector('[data-error-for="user_ids"]').textContent = "";
            drawChosen();
            draft.save();
        },
    });
    chosenList.addEventListener("click", (event) => {
        const button = event.target.closest("[data-remove-user]");
        if (!button) return;
        chosen.delete(Number(button.dataset.removeUser));
        drawChosen();
        draft.save();
        document.getElementById("notif-user-search").focus();
    });
    drawChosen();

    form.addEventListener("input", ({ target }) => {
        const count = form.querySelector(`[data-count-for="${target.name}"]`);
        if (count) count.textContent = target.value.length;
    });
    form.addEventListener("change", () => { picker.hidden = form.elements.target.value !== "specific"; });
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        const target = form.elements.target.value;
        const payload = { title: form.elements.title.value.trim(), body: form.elements.body.value.trim(), target, ...(target === "specific" ? { user_ids: [...chosen.keys()] } : {}) };
        if (!showProblems(form, { ...missingFields(form), user_ids: target === "specific" && !chosen.size ? t("select_user_required") : "" })) return;

        sendForm(form, async () => {
            const { data } = await OperationsAPI.sendNotification(payload);
            draft.drop();
            showResult(payload, data ?? {});
        }, (error) => {
            document.getElementById("notif-results-panel").innerHTML = notice(`${t("dispatch_failed")}. ${problemText(error, "")}`, "danger");
            return false; // The form says it too, beside the field when there is one.
        });
    });
    draft.restore();
    place.opens({});
}

function showResult(payload, { dispatched = 0, total_users: found = 0, failed = 0, reason = "" }) {
    document.getElementById("notif-results-panel").innerHTML = `<div class="space-y-3">
        ${notice(t("dispatch_complete"), "success")}
        ${tiles([[t("dispatched_metric"), dispatched], [t("users_found_metric"), found], [t("failed_metric"), failed, failed ? "danger" : ""]])}
        ${reason ? notice(reason) : ""}</div>`;
    toast(`${t("dispatched_to")} ${dispatched} ${t("users_suffix")}`, "success");

    const entry = document.createElement("li");
    entry.className = "well flex items-start justify-between gap-3 text-sm";
    const now = new Date();
    entry.innerHTML = `<div class="min-w-0"><p class="truncate font-bold"><bdi>${esc(payload.title)}</bdi></p><p class="truncate text-muted"><bdi>${esc(payload.body)}</bdi></p></div>
        <div class="shrink-0 text-end"><p class="font-bold">${dispatched} ${esc(t("sent"))}</p><p class="text-muted">${esc(timeText(`${now.getHours()}:${now.getMinutes()}`))}</p></div>`;
    document.getElementById("notif-history").prepend(entry);
}
