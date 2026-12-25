// public/js/operations/modules/store-sale.js
//
// Selling one store item, paid in full at once. From the store the item is chosen first; from a client, the client is.

import { modal } from "./shared/dialog.js";
import { choiceHtml, fieldHtml, formActions, formAlert, missingFields, showProblems } from "./shared/form.js";
import { dayValue, defaultCurrencyId, fromBase, moneyIn } from "./shared/format.js";
import { List, listHtml } from "./shared/list.js";
import { clientSource, lookupHtml, wireLookup } from "./shared/lookup.js";
import { onPress } from "./shared/parts.js";
import { common, esc, translator } from "./shared/text.js";
import { toast } from "./shared/toast.js";
import { mountPayment } from "./split-payment.js";

const t = translator("store");
const clients = translator("clients");
const PREFIX = "sale";

export const canSell = (item) => item.stock_quantity > 0 && item.base_price !== null;
export const priceText = (item) => (item.base_price === null ? t("no_price") : moneyIn(fromBase(item.base_price, defaultCurrencyId()), defaultCurrencyId()));
export const stockHtml = (item) => (item.stock_quantity <= 0 ? esc(t("out_of_stock"))
    : `${esc(t("in_stock_prefix"))} <b class="tabular-nums ${item.stock_quantity <= 5 ? "text-warning" : ""}">${item.stock_quantity}</b>`);

/** context = { client, back, done }: see client-details.js. */
export function chooseItem(place, context) {
    const body = modal.show(`${t("quick_order_for")} ${context.client.name}`, listHtml("items", { search: t("search_items_placeholder") }), { place, back: context.back });
    const list = new List("items", {
        place,
        source: OperationsAPI.getStoreItems, // Always asked again: stock changes with every sale.
        size: 10,
        emptyText: t("no_merchandise"),
        failedText: t("load_failed"),
        item: (item) => `<div class="flex flex-wrap items-center justify-between gap-3">
            <div class="min-w-0"><p class="font-bold break-words"><bdi>${esc(item.name)}</bdi></p>
                <p class="text-sm text-muted"><bdi>${esc(item.category || t("product_fallback"))}</bdi> · ${stockHtml(item)}</p></div>
            <div class="flex items-center gap-3"><bdi class="font-bold tabular-nums">${esc(priceText(item))}</bdi>
                <button type="button" data-do="choose" data-id="${item.id}" aria-label="${esc(`${common("select")}: ${item.name}`)}" class="btn" ${canSell(item) ? "" : "disabled"}>${esc(common("select"))}</button></div></div>`,
    });
    onPress(body, { choose: ({ dataset }) => place.go(`item:${dataset.id}`) });
    list.load();
    document.getElementById("items-search").focus();
    place.opens({
        item: async (at, id) => {
            const item = await at.load(() => list.row(id));
            if (item && canSell(item)) sellItem(at, item, { ...context, back: { label: t("change_item") } });
            else at.fail();
        },
    });
}

/** Without `client`: somebody from the list, or a visitor who is added now. */
export function sellItem(place, item, { client = null, back = null, done = () => {} }) {
    let payment = null;
    const field = (options) => fieldHtml({ prefix: PREFIX, ...options });
    const form = modal.show(`${t("sale_prefix")}${item.name}`, `<form novalidate class="space-y-5">
        ${formAlert()}
        <p class="well flex flex-wrap justify-between gap-2"><span>${client ? `<bdi class="font-bold">${esc(client.name)}</bdi> · ` : ""}${stockHtml(item)}</span>
            <span>${esc(t("price_per_unit"))}: <bdi class="font-bold tabular-nums">${esc(priceText(item))}</bdi></span></p>
        ${client ? "" : `${choiceHtml({ name: "customer", label: t("customer"), value: "existing", options: [{ value: "existing", label: t("existing_client") }, { value: "walkin", label: t("walkin_label") }] })}
            <div data-customer="existing">${field({ name: "customer_id", key: "customer_id", label: t("select_customer"), required: true, control: lookupHtml({
                id: `${PREFIX}-customer_id`, name: "customer_id", key: "customer_id", required: true, placeholder: t("customer_search_placeholder"), describedBy: `${PREFIX}-error-customer_id` }) })}</div>
            <fieldset data-customer="walkin" hidden disabled class="grid gap-4 md:grid-cols-2">
                ${field({ name: "fullname", label: clients("field_fullname"), required: true })}
                ${field({ name: "phone_number", type: "tel", label: clients("field_phone_number"), required: true })}
                ${field({ name: "email", type: "email", label: clients("field_email") })}
            </fieldset>`}
        <div class="grid gap-4 md:grid-cols-2">
            ${field({ name: "quantity", type: "number", label: t("quantity_label"), value: 1, required: true, attributes: `min="1" max="${item.stock_quantity}" step="1" inputmode="numeric"` })}
            <div data-customer="existing">${field({ name: "ordered_at", type: "datetime", label: t("purchase_date_label"), hint: t("purchase_date_hint"), attributes: `data-max-date="${dayValue()} 23:59"` })}</div>
        </div>
        <div data-payment></div>
        <p class="hint">${esc(t("pay_note"))}</p>
        ${formActions({ save: t("pay_now") })}</form>`, { place, back }).querySelector("form");
    const { elements } = form;
    const button = form.querySelector("[type=submit]");
    const quantity = () => Number(elements.quantity.value);
    const isWalkIn = () => elements.customer?.value === "walkin";
    button.disabled = true;

    if (!client) wireLookup(form.querySelector("[data-lookup]"), clientSource);
    const draft = modal.watch(form);
    mountPayment(form.querySelector("[data-payment]"), {
        draft,
        purpose: "merchandise",
        params: () => ({ merchandise_id: item.id, quantity: Math.max(1, Math.trunc(quantity()) || 1) }),
        targetName: translator("split_payment")("total"),
        onChange: (editor) => {
            payment = editor;
            button.disabled = !editor.isValid();
        },
    });
    elements.quantity.addEventListener("input", () => payment?.check());
    form.addEventListener("change", ({ target }) => {
        if (target.name === "customer") {
            form.querySelectorAll("[data-customer]").forEach((part) => {
                part.hidden = part.dataset.customer !== target.value;
                if (part.matches("fieldset")) part.disabled = part.hidden;
            });
        }
    });
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        const problems = missingFields(form);
        if (isWalkIn()) delete problems.customer_id;
        if (!Number.isInteger(quantity()) || quantity() < 1) problems.quantity = t("quantity_invalid");
        else if (quantity() > item.stock_quantity) problems.quantity = t("insufficient_stock", { stock: item.stock_quantity });
        if (!showProblems(form, problems)) return;

        const sale = { itemId: item.id, quantity: quantity() };
        modal.submit(form, async () => {
            await payment.send((paid) => (isWalkIn()
                ? OperationsAPI.placeWalkInOrder({ ...sale, fullname: elements.fullname.value.trim(), phone_number: elements.phone_number.value.trim(), email: elements.email.value.trim() || null }, paid)
                : OperationsAPI.placeOrder({ ...sale, customerId: client?.id ?? Number(elements.customer_id.value), orderedAt: elements.ordered_at.value || null }, paid)));
            if (!client) modal.close(); // Else what is behind it is shown again, by done().
            toast(t("sale_success"), "success");
            done();
        });
    });
    place.opens({});
}
