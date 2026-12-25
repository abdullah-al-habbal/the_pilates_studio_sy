// public/js/operations/modules/package-sale.js
//
// Selling a package to a client: which one, then the payment. A purchase from before is past-purchase.js.

import { packageHtml, packagePrice } from "./package-card.js";
import { openPastPurchase } from "./past-purchase.js";
import { openRecordForm } from "./record-dialog.js";
import { modal } from "./shared/dialog.js";
import { formActions, formAlert } from "./shared/form.js";
import { List, listHtml } from "./shared/list.js";
import { onPress } from "./shared/parts.js";
import { common, esc, translator } from "./shared/text.js";
import { toast } from "./shared/toast.js";
import { mountPayment } from "./split-payment.js";

const t = translator("packages");

/** context = { client, back, done }: see client-details.js. */
export function choosePackage(place, context) {
    const body = modal.show(`${t("assign_modal_title")}: ${context.client.name}`, listHtml("packages", {
        action: `<button type="button" data-do="add" class="btn">${esc(t("new_package_button"))}</button>`,
    }), { place, back: context.back });
    const list = new List("packages", {
        place,
        source: OperationsAPI.getPackages,
        size: 10,
        failedText: t("load_failed"),
        layout: "grid gap-4 md:grid-cols-2",
        itemClass: "card flex flex-col justify-between gap-4",
        item: (item) => `${packageHtml(item)}
            <div class="flex flex-wrap gap-2">
                <button type="button" data-do="choose" data-id="${item.id}" aria-label="${esc(`${t("assign_button")}: ${item.name}`)}" class="btn btn-primary flex-1" ${packagePrice(item) ? "" : "disabled"}>${esc(t("assign_button"))}</button>
                <button type="button" data-do="edit" data-id="${item.id}" aria-label="${esc(`${common("edit")}: ${item.name}`)}" class="btn">${esc(common("edit"))}</button></div>
            ${packagePrice(item) ? "" : `<p class="hint">${esc(t("no_price_currency"))}</p>`}`,
    });
    const changed = { onSaved: () => list.load(), onFailed: () => list.load() };

    onPress(body, {
        add: () => place.go("new-package"),
        edit: ({ dataset }) => place.go(`edit-package:${dataset.id}`),
        choose: ({ dataset }) => place.go(`package:${dataset.id}`),
    });
    list.load();
    place.opens({
        "new-package": (at) => openRecordForm(at, "packages", null, changed),
        "edit-package": (at, id) => openRecordForm(at, "packages", id, changed),
        package: async (at, id) => {
            const item = await at.load(() => list.row(id));
            if (item && packagePrice(item)) sell(at, item, context);
            else at.fail();
        },
    });
}

function sell(place, item, context) {
    let payment = null;
    const body = modal.show(`${t("assign_modal_title")}: ${context.client.name}`, `<form novalidate class="space-y-5">
        ${formAlert()}
        ${packageHtml(item)}
        <button type="button" data-past class="link link-onward">${esc(translator("historical_backfill")("trigger_button"))}</button>
        <div data-payment></div>
        ${formActions({ save: t("assign_button") })}</form>`, { place, back: { label: t("change_package") } });
    const form = body.querySelector("form");
    const button = form.querySelector("[type=submit]");
    button.disabled = true;

    mountPayment(form.querySelector("[data-payment]"), {
        draft: modal.keep(form),
        purpose: "package",
        params: () => ({ package_id: item.id }),
        targetName: translator("split_payment")("price"),
        onChange: (editor) => {
            payment = editor;
            button.disabled = !editor.isValid();
        },
    });
    form.querySelector("[data-past]").addEventListener("click", () => place.go("past"));
    place.opens({ past: (at) => openPastPurchase(at, item, { ...context, back: { label: t("sell_now") } }) });
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        modal.submit(form, async () => {
            await payment.send((paid) => OperationsAPI.assignPackage(context.client.id, item.id, paid));
            toast(t("assign_success"), "success");
            context.done();
        });
    });
}
