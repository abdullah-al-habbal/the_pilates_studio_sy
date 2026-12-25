// public/js/operations/modules/refund-modal.js
//
// Giving money back for a package or a store order, all of it or a part, in any currencies.
// Every number comes from the server (refund-preview and payments/preview). Its suggestion only informs: the admin
// decides how much, and in what.

import { modal } from "./shared/dialog.js";
import { checkHtml, fieldHtml, formActions, formAlert, showProblems } from "./shared/form.js";
import { money, plainRate, wholeNumber } from "./shared/format.js";
import { loading, notice, showFailed, tiles } from "./shared/parts.js";
import { esc, translator } from "./shared/text.js";
import { toast } from "./shared/toast.js";
import { SplitPayment, loadPaymentConfig } from "./split-payment.js";

const t = translator("refund");
const PREFIX = "refund";

/** kind: booking or merchandise. context = { back, done }: see client-details.js. */
export async function openRefund(kind, id, context) {
    modal.show(t("title"), loading(), { back: context.back });
    const { version } = modal;

    try {
        const [config, { data }] = await Promise.all([loadPaymentConfig(), kind === "booking" ? OperationsAPI.getRefundPreview(id) : OperationsAPI.getMerchandiseRefundPreview(id)]);
        if (version !== modal.version) return;
        // Free: nothing to pay out. Legacy: the rate of a payment is unknown, so each currency is refunded by itself.
        const mode = data.is_free ? free : data.mode === "legacy_same_currency" ? perCurrency : byValue;
        mode({ kind, id, data, config: { ...config, rates_token: data.rates_token }, context });
    } catch (error) {
        if (version === modal.version) showFailed(modal.body, error, () => openRefund(kind, id, context));
    }
}

/** What every refund has: a reason, what happens to the package, and one key for all tries of this refund. */
function show(refund, html) {
    const { kind, id, context } = refund;
    const key = crypto.randomUUID();
    const form = modal.show(t("title"), `<form novalidate class="space-y-5">
        ${formAlert()}
        ${html}
        ${fieldHtml({ prefix: PREFIX, name: "reason", label: t("reason_label"), required: false, max: 1000 })}
        ${kind === "booking" ? `<div>${checkHtml({ name: "close_booking", label: t("close_booking"), checked: true })}<p class="hint">${esc(t("close_booking_hint"))}</p></div>` : notice(t("warning_merchandise"))}
        ${formActions({ save: t("confirm"), danger: true })}</form>`, { back: context.back }).querySelector("form");

    const send = (body, idempotencyKey = key) => {
        const { reason, close_booking: close } = form.elements;
        const all = { ...body, ...(reason.value.trim() ? { reason: reason.value.trim() } : {}), ...(close ? { close_booking: close.checked } : {}) };

        return kind === "booking" ? OperationsAPI.refundBooking(id, all, idempotencyKey) : OperationsAPI.refundMerchandiseOrder(id, all, idempotencyKey);
    };
    /** `request(send)` runs on submit, unless `problems()` finds some. */
    const onSubmit = (request, problems = () => ({})) => form.addEventListener("submit", (event) => {
        event.preventDefault();
        if (!showProblems(form, problems())) return;
        modal.submit(form, async () => {
            await request(send);
            toast(t("success"), "success");
            context.done();
        });
    });

    return { form, onSubmit };
}

function free(refund) {
    show(refund, `<p>${esc(t("free_note"))}</p>`).onSubmit((send) => send({}));
}

function perCurrency(refund) {
    const { entries = [], suggestion, remaining_by_currency: remaining = {} } = refund.data;
    const suggested = (currencyId) => suggestion?.per_currency?.find((line) => Number(line.currency_id) === Number(currencyId))?.suggested ?? "";
    const { form, onSubmit } = show(refund, `${notice(t("legacy_note"))}
        <div class="grid gap-4 md:grid-cols-2">${entries.map(({ currency_id: id, currency_code: code }) => fieldHtml({
            prefix: PREFIX, name: `currency_${id}`, label: `${t("amount_label")} (${code})`, required: true, hint: `${t("max")}: ${remaining[id] ?? 0}`,
            value: suggested(id), dir: "ltr", attributes: `inputmode="numeric" data-legacy-currency="${id}" data-max="${remaining[id] ?? 0}"`,
        })).join("")}</div>`);
    const inputs = [...form.querySelectorAll("[data-legacy-currency]")];
    const button = form.querySelector("[type=submit]");
    const check = () => { button.disabled = !inputs.some((input) => Number(input.value) > 0); };

    inputs.forEach((input) => input.addEventListener("input", () => {
        input.value = wholeNumber(input.value);
        check();
    }));
    check();
    onSubmit((send) => send({
        lines: inputs.filter((input) => Number(input.value) > 0).map((input) => ({ currency_id: Number(input.dataset.legacyCurrency), amount: Number(input.value) })),
        rates_token: refund.config.rates_token,
    }), () => Object.fromEntries(inputs.map((input) => [input.name, Number(input.value) > Number(input.dataset.max) ? `${t("max")}: ${input.dataset.max}` : ""])));
}

function byValue(refund) {
    const { kind, id, data, config } = refund;
    const { suggestion = {} } = data;
    const { code: base = "", decimal_places: decimals = 0 } = config.currencies.find((currency) => currency.is_base) ?? {};
    const inBase = (value) => (value === null || value === undefined || value === "" ? "—" : money(value, base, decimals));
    const isSuggested = kind === "booking" && suggestion.available && suggestion.mode === "whole_base";
    const start = kind === "booking" ? (isSuggested ? suggestion.suggested_base_amount : "") : Math.floor(Number(data.remaining_refundable ?? 0)) || "";

    const { form, onSubmit } = show(refund, `
        ${tiles(kind === "booking" ? [
            [t("total_sessions"), suggestion.total_sessions ?? "—"], [t("consumed_sessions"), suggestion.consumed_sessions ?? "—"],
            [t("remaining_sessions"), suggestion.remaining_sessions ?? "—", "success"], [t("value_paid"), inBase(data.value_paid)], [t("value_per_session"), inBase(suggestion.value_per_session)],
        ] : [[t("quantity"), data.quantity ?? "—"], [t("value_paid"), inBase(data.value_paid)], [t("remaining_refundable"), inBase(data.remaining_refundable), "success"]])}
        <details><summary class="disclosure"><span class="chevron" aria-hidden="true"></span>${esc(t("original_payment"))}</summary>
            <ul class="space-y-1 text-sm">${(data.entries ?? []).map((entry) => `<li class="flex justify-between gap-3"><span>${esc(entry.currency_code)}</span><bdi dir="ltr" class="tabular-nums">${esc(entry.amount)} @ ${esc(plainRate(entry.rate))}</bdi></li>`).join("")}</ul></details>
        ${isSuggested ? `<p class="hint">${esc(t("formula"))}: <bdi dir="ltr">${esc(`${suggestion.value_paid} × ${suggestion.remaining_sessions} ÷ ${suggestion.total_sessions} = ${suggestion.suggested_exact}`)}</bdi> → <b>${esc(inBase(suggestion.suggested_base_amount))}</b><br>${esc(t("suggestion_note"))}</p>` : ""}
        <div>${fieldHtml({ prefix: PREFIX, name: "amount", label: `${t("amount_label")} (${base})`, value: start, required: true, dir: "ltr", hint: `${t("max")}: ${inBase(data.remaining_refundable)}`, attributes: 'inputmode="numeric"' })}
            ${checkHtml({ name: "full", label: `${t("full_remaining")} (${inBase(data.remaining_refundable)})` })}</div>
        <div data-payment></div>`);
    const { amount, full } = form.elements;
    const button = form.querySelector("[type=submit]");
    const isAsked = () => full.checked || Number(amount.value) > 0;
    const payment = new SplitPayment(config, {
        purpose: `refund_${kind}`,
        params: () => ({ refundable_id: id, ...(full.checked ? { target_kind: "full_remaining" } : { target_kind: "whole_base", target_amount: Number(amount.value) || 1 }) }),
        originalRates: data.original_rates ?? {},
        targetName: t("payout_target"),
        targetLabel: t("payout_lines_hint"),
        onChange: (editor) => { button.disabled = !(isAsked() && editor.isValid()); },
    });
    payment.mount(form.querySelector("[data-payment]"));

    amount.addEventListener("input", () => {
        amount.value = wholeNumber(amount.value);
        payment.check();
    });
    full.addEventListener("change", () => {
        amount.disabled = full.checked;
        payment.check();
    });
    onSubmit((send) => payment.send(({ payments, rates_token, idempotencyKey }) => send({
        lines: payments, rates_token, target: full.checked ? { kind: "full_remaining" } : { kind: "whole_base", amount: Number(amount.value) },
    }, idempotencyKey)));
}
