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
export function choosePackage(context) {
    const body = modal.show(`${t("assign_modal_title")}: ${context.client.name}`, listHtml("packages", {
        action: `<button type="button" data-do="add" class="btn">${esc(t("new_package_button"))}</button>`,
    }), { back: context.back });
    const list = new List("packages", {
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
        add: () => openRecordForm("packages", null, changed),
        edit: ({ dataset }) => openRecordForm("packages", Number(dataset.id), changed),
        choose: ({ dataset }) => sell(list.rows.find((item) => item.id === Number(dataset.id)), context),
    });
    list.load();
}

function sell(item, context) {
    const back = { label: t("change_package"), run: () => choosePackage(context) };
    let payment = null;
    const body = modal.show(`${t("assign_modal_title")}: ${context.client.name}`, `<form novalidate class="space-y-5">
        ${formAlert()}
        ${packageHtml(item)}
        <button type="button" data-past class="link link-onward">${esc(translator("historical_backfill")("trigger_button"))}</button>
        <div data-payment></div>
        ${formActions({ save: t("assign_button") })}</form>`, { back });
    const form = body.querySelector("form");
    const button = form.querySelector("[type=submit]");
    button.disabled = true;

    mountPayment(form.querySelector("[data-payment]"), {
        purpose: "package",
        params: () => ({ package_id: item.id }),
        targetName: translator("split_payment")("price"),
        onChange: (editor) => {
            payment = editor;
            button.disabled = !editor.isValid();
        },
    });
    form.querySelector("[data-past]").addEventListener("click", () => openPastPurchase(item, { ...context, back: { label: t("sell_now"), run: () => sell(item, context) } }));
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        modal.submit(form, async () => {
            await payment.send((paid) => OperationsAPI.assignPackage(context.client.id, item.id, paid));
            toast(t("assign_success"), "success");
            context.done();
        });
    });
}
