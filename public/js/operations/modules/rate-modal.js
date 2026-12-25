// public/js/operations/modules/rate-modal.js
//
// Changes the exchange rates of the whole app. Opened from the menu ("Currency Rates") and from every payment
// (split-payment.js), above the dialog that is already open: what is typed there stays.
// The server owns every rule (the base currency is fixed, more than 0, number of decimals, 409 when someone else was
// first). After a save the new rates are told to the page as `operations:rates-updated`.

import { Dialog } from "./shared/dialog.js";
import { fieldHtml, formActions, formAlert, setError, showProblems } from "./shared/form.js";
import { dateTimeText, grouped, latinDigits, plainRate } from "./shared/format.js";
import { empty } from "./shared/parts.js";
import { toast } from "./shared/toast.js";
import { common, esc, problemText, translator } from "./shared/text.js";

const t = translator("rates");
const PREFIX = "rate";
const dialog = new Dialog("rate-dialog");

/** The place "rates"; `page` is the one of the history. */
export async function openRates(place) {
    const [rates, history] = await dialog.load(place, t("title"), () => Promise.all([
        OperationsAPI.getPaymentRates(), OperationsAPI.getRateHistory(Number(place.params.page) || 1).catch(() => ({ data: {} })),
    ]), { text: t("load_failed") });
    show(place, rates.data, history.data);
}

function show(place, config, history) {
    const base = config.currencies.find((currency) => currency.is_base)?.code ?? "";
    const others = config.currencies.filter((currency) => !currency.is_base);
    const decimals = Number(config.rate_max_decimals ?? 4);

    const fields = others.map(({ id, code, rate }) => {
        const name = `rate_${id}`;

        return fieldHtml({
            prefix: PREFIX, name, label: t("rate_label", { code }), required: true,
            hint: `${t("current")}: ${grouped(plainRate(rate))} · ${t("hint", { decimals })}`,
            control: `<div class="flex items-center gap-2" dir="ltr">
                <span class="whitespace-nowrap text-muted">1 ${esc(base)} =</span>
                <input id="${PREFIX}-${name}" name="${name}" data-name="${name}" data-currency-id="${id}" data-current="${esc(rate)}" type="text" inputmode="decimal" autocomplete="off" required
                    value="${esc(plainRate(rate))}" aria-describedby="${PREFIX}-${name}-hint ${PREFIX}-error-${name}" class="input text-end tabular-nums">
                <b>${esc(code)}</b></div>`,
        });
    }).join("");

    const body = dialog.show(t("title"), `<div class="space-y-6">
        ${others.length ? `<p class="text-muted">${esc(t("intro"))}</p>
            <form novalidate class="space-y-5">${formAlert()}${fields}${formActions({ save: t("save") })}</form>` : empty(t("no_currencies"))}
        <section data-history aria-labelledby="rate-history" class="border-t border-line pt-4"></section></div>`, { place });
    drawHistory(history);
    place.onParams = ({ page }) => turn(place, page ?? 1);
    body.querySelector("[data-history]").addEventListener("click", ({ target }) => {
        const { historyPage: page } = target.dataset;
        if (!page) return;
        place.set({ page: page === "1" ? "" : page }, { push: true });
        turn(place, page);
    });
    place.opens({});

    const form = body.querySelector("form");
    if (!form) return;
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        save(form);
    });
    dialog.watch(form);
    form.querySelector("input").focus();
}

/** One currency after the other: the ones already saved stay saved when a later one is refused. */
function save(form) {
    const inputs = [...form.querySelectorAll("[data-currency-id]")];
    inputs.forEach((input) => { input.value = latinDigits(input.value.trim()); });
    if (!showProblems(form, Object.fromEntries(inputs.map((input) => [input.name, !input.value ? common("errors.required") : Number(input.value) > 0 ? "" : common("errors.number")])))) return;

    const changed = inputs.filter((input) => Number(input.value) !== Number(input.dataset.current));
    if (!changed.length) {
        toast(t("no_changes"), "info");
        return dialog.close();
    }

    dialog.submit(form, async () => {
        for (const input of changed) {
            try {
                const { data } = await OperationsAPI.updateExchangeRate(input.dataset.currencyId, { rate: input.value, expected_rate: input.dataset.current });
                input.dataset.current = input.value;
                tell(data);
                drawHistory(data);
            } catch (error) {
                if (error.status !== 409 && error.status !== 422) throw error;
                // The rate the other admin saved is shown; this admin decides again.
                if (error.status === 409) await takeCurrent(input);
                setError(form, input.name, error.status === 409 ? t("conflict") : problemText(error));
                input.focus();
                return;
            }
        }
        toast(t("saved"), "success");
        dialog.close();
    });
}

async function takeCurrent(input) {
    const { data } = await OperationsAPI.getPaymentRates();
    const rate = data.currencies.find((currency) => Number(currency.id) === Number(input.dataset.currencyId))?.rate;
    input.dataset.current = rate;
    input.value = plainRate(rate);
    tell(data);
    drawHistory((await OperationsAPI.getRateHistory()).data);
}

/** Everything on the page that shows or uses the rates. */
function tell(snapshot) {
    snapshot.currencies.forEach(({ id, rate }) => {
        const known = (window.OperationsCurrencies ?? []).find((currency) => currency.id === Number(id));
        if (known) known.exchange_rate = Number(rate);
    });
    document.dispatchEvent(new CustomEvent("operations:rates-updated", { detail: snapshot }));
}

// ─── Earlier changes ─────────────────────────────────────────────────────

/** The one place of the panel with a page inside a dialog that must not touch the form above it. */
function drawHistory({ recent_changes: changes = [], recent_changes_meta: meta = null } = {}) {
    const holder = dialog.body.querySelector("[data-history]");
    if (!holder) return;
    const [page, pages] = [Number(meta?.current_page ?? 1), Number(meta?.last_page ?? 1)];
    const pressed = holder.contains(document.activeElement) ? document.activeElement.dataset.way : null;
    const button = (way, target, off) => `<button type="button" data-way="${way}" data-history-page="${target}" class="btn btn-sm" ${off ? "disabled" : ""}>${esc(common(way))}</button>`;

    holder.innerHTML = `<h2 id="rate-history" class="section-title mb-2">${esc(t("history_title"))}</h2>
        ${changes.length ? `<ol class="divide-y divide-line text-sm">${changes.map(changeHtml).join("")}</ol>` : `<p class="text-muted">${esc(t("history_empty"))}</p>`}
        ${pages > 1 ? `<nav aria-label="${esc(t("history_nav"))}" class="pager mt-3">${button("previous", page - 1, page <= 1)}
            <span class="tabular-nums">${esc(common("page_of", { page, total: pages }))}</span>${button("next", page + 1, page >= pages)}</nav>` : ""}`;

    if (pressed) (holder.querySelector(`[data-way="${pressed}"]:not(:disabled)`) ?? holder.querySelector("[data-way]:not(:disabled)"))?.focus();
}

/** Only the newest press may turn it. */
async function turn(place, page) {
    const holder = dialog.body.querySelector("[data-history]");
    const isStale = () => !holder.isConnected || (place.params.page ?? "1") !== String(page);
    holder.setAttribute("aria-busy", "true");
    try {
        const { data } = await OperationsAPI.getRateHistory(page);
        if (!isStale()) drawHistory(data);
    } catch (error) {
        if (isStale()) return;
        toast(problemText(error, t("load_failed")), "error");
    }
    holder.removeAttribute("aria-busy");
}

function changeHtml({ currency_code: code, old_rate: before, new_rate: after, changed_at: at, changed_by: by }) {
    const percent = Number(before) > 0 ? ((Number(after) - Number(before)) / Number(before)) * 100 : null;

    return `<li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-2">
        <bdi dir="ltr" class="tabular-nums"><b>${esc(code)}</b> ${before === null ? "" : `<s class="text-muted">${esc(grouped(plainRate(before)))}</s> → `}<b>${esc(grouped(plainRate(after)))}</b>
            ${percent === null ? "" : `<span class="text-muted">(${percent > 0 ? "+" : ""}${percent.toFixed(2)}%)</span>`}</bdi>
        <span class="text-muted">${before === null ? `${esc(t("first_rate"))} · ` : ""}${esc(dateTimeText(at))}${by ? ` · ${esc(t("by"))} <bdi>${esc(by)}</bdi>` : ""}</span></li>`;
}
