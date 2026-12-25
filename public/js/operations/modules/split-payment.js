// public/js/operations/modules/split-payment.js
//
// The payment lines of every sale, refund and expense: one line per currency.
//
// The browser never decides anything financial: every total, difference and base value shown here comes from
// POST /finance/payments/preview, and the server checks the whole payment again on submit (exact total, rates token,
// idempotency). Lines never carry their own rate: "Update rate" changes the currency rate for the whole app
// (rate-modal.js) and every open editor counts again, keeping its lines.

import { optionsHtml } from "./shared/form.js";
import { grouped, plainRate, wholeNumber, money } from "./shared/format.js";
import { loading, onPress, showFailed } from "./shared/parts.js";
import { topPlace } from "./shared/place.js";
import { common, esc, problemText, translator } from "./shared/text.js";

const t = translator("split_payment");
const editors = new Set();
let serial = 0;

/** The currencies with their rates, the token of those rates, and whether this admin may change them. */
export const loadPaymentConfig = async () => (await OperationsAPI.getPaymentRates()).data;

/**
 * Puts an editor into `holder` as soon as the current rates are here. `onChange(editor)` hands it over: on every
 * change of what it holds. Without the rates nothing can be paid, so the holder then offers to try again.
 */
export async function mountPayment(holder, options) {
    holder.innerHTML = loading();
    try {
        const config = await loadPaymentConfig();
        if (holder.isConnected) new SplitPayment(config, options).mount(holder);
    } catch (error) {
        if (holder.isConnected) showFailed(holder, error, () => mountPayment(holder, options), t("rates_failed"));
    }
}

/** Per line: the server's text, marked "≈" unless it already carries a sign. */
const approx = (text) => (/^[≈<>]/.test(String(text ?? "")) ? String(text) : `≈ ${text ?? ""}`);

export class SplitPayment {
    lines = [];
    preview = null;
    previewError = null;
    isLoading = false;
    /** The same for every try of this payment, so that trying again cannot pay twice. */
    idempotencyKey = crypto.randomUUID();
    #root = null;
    #request = 0;
    #timer = null;
    #lastSaid = null;

    /**
     * config         what loadPaymentConfig() answered
     * purpose        package, merchandise, refund_booking, refund_merchandise or expense
     * params()       what else the preview needs: package_id, quantity, refundable_id…
     * targetName     name of the amount the lines must add up to; targetLabel says more about it
     * originalRates  of a refund: the rate each currency was paid at, by currency id
     * allowEmpty     a free purchase needs no lines; noTarget: any amount will do
     * draft          the Draft of the form around it: the lines and the key outlive a refresh, so it cannot pay twice
     * onChange       runs before and after each check
     */
    constructor(config, { purpose, params = () => ({}), targetName = t("required"), targetLabel = "", originalRates = {}, allowEmpty = false, noTarget = false, draft = null, onChange = () => {} }) {
        this.id = `payment-${++serial}`;
        Object.assign(this, { config, ratesToken: config.rates_token, options: { purpose, params, targetName, targetLabel, originalRates, allowEmpty, noTarget, draft, onChange } });
        const kept = draft?.part("payment", () => ({ lines: this.lines, idempotencyKey: this.idempotencyKey }));
        if (kept) Object.assign(this, { lines: kept.lines.filter(({ currencyId }) => this.#currencies.some(({ id }) => Number(id) === currencyId)), idempotencyKey: kept.idempotencyKey });
    }

    mount(holder) {
        holder.innerHTML = `<div id="${this.id}" data-split-payment class="space-y-3"></div>`;
        this.#root = holder.firstElementChild;
        this.#root.addEventListener("input", ({ target }) => {
            if (!("amount" in target.dataset)) return;
            target.value = wholeNumber(target.value);
            this.lines[target.closest("[data-row]").dataset.row].amount = target.value;
            this.check();
        });
        this.#root.addEventListener("change", ({ target }) => {
            if (!("currency" in target.dataset)) return;
            this.lines[target.closest("[data-row]").dataset.row].currencyId = Number(target.value);
            this.#render();
            this.check();
        });
        onPress(this.#root, {
            add: () => this.#add(),
            remove: (button) => this.#remove(Number(button.closest("[data-row]").dataset.row)),
            rates: () => topPlace().go("rates"),
            retry: () => this.check(0),
            close: ({ dataset }) => this.#closeWith(Number(dataset.currencyId), Number(dataset.amount)),
        });
        editors.add(this);
        if (!this.lines.length) this.lines.push({ currencyId: this.#freeCurrency().id, amount: "" });
        this.#render();
        this.check(0);
    }

    get isMounted() {
        return Boolean(this.#root?.isConnected);
    }

    // ─── Lines ───────────────────────────────────────────────────────────

    get #currencies() {
        return this.config.currencies ?? [];
    }

    get base() {
        return this.#currencies.find((currency) => currency.is_base)?.code ?? "";
    }

    #inBase(amount) {
        return money(amount ?? "", this.base, this.#currencies.find((currency) => currency.is_base)?.decimal_places);
    }

    #freeCurrency() {
        return this.#currencies.find((currency) => !this.lines.some((line) => line.currencyId === Number(currency.id)));
    }

    #add() {
        this.lines.push({ currencyId: Number(this.#freeCurrency().id), amount: "" });
        this.#render();
        document.getElementById(`${this.id}-amount-${this.lines.length - 1}`).focus();
        this.check();
    }

    #remove(index) {
        this.lines.splice(index, 1);
        this.#render();
        document.getElementById(`${this.id}-add`).focus();
        this.check();
    }

    /** What is offered is the amount still missing in that currency: it is added to what is already entered. */
    #closeWith(currencyId, amount) {
        const line = this.lines.find((candidate) => candidate.currencyId === currencyId);
        if (line) line.amount = String(Number(line.amount) + amount);
        else this.lines.push({ currencyId, amount: String(amount) });
        this.#render();
        this.check(0);
    }

    /** A line without an amount is unfinished, not a payment. */
    #filled() {
        return this.lines.filter((line) => Number(line.amount) > 0);
    }

    // ─── What the forms send ─────────────────────────────────────────────

    payment() {
        return {
            payments: this.#filled().map((line) => ({ currency_id: line.currencyId, amount: Number(line.amount) })),
            rates_token: this.ratesToken,
            idempotencyKey: this.idempotencyKey,
        };
    }

    /** True only when the server said that these lines are exactly right. */
    isValid() {
        return !this.isLoading && this.#isAccepted();
    }

    #isAccepted() {
        if (!this.preview) return false;
        if (this.options.noTarget) return this.#filled().length > 0 && this.preview.valid === true;
        if (this.options.allowEmpty && !this.#filled().length) return this.preview.valid !== false;

        return this.preview.valid === true;
    }

    /** Sends the payment. A rate that changed meanwhile: the lines stay and are counted with the new one. */
    async send(request) {
        try {
            return await request(this.payment());
        } catch (error) {
            if (error.code === "PAYMENT_RATE_STALE") this.applyRates(await loadPaymentConfig().catch(() => this.config));
            throw error;
        }
    }

    // ─── Checking ────────────────────────────────────────────────────────

    /** Tells the form at once: its button must not stay on because of an answer about other amounts. */
    check(delay = 300) {
        clearTimeout(this.#timer);
        this.isLoading = true;
        this.options.draft?.save();
        this.#renderResult();
        this.options.onChange(this);
        this.#timer = setTimeout(() => this.#ask(), delay);
    }

    async #ask() {
        if (!this.isMounted) return;
        const request = ++this.#request;
        const { payments } = this.payment();

        try {
            const { data } = await OperationsAPI.previewPayment({ purpose: this.options.purpose, ...this.options.params(), payments });
            if (request !== this.#request) return;
            Object.assign(this, { preview: data, previewError: null });
            if (data?.rates_token) {
                this.ratesToken = data.rates_token;
                // Someone changed a rate since these were loaded: the totals already use it, the lines must show it.
                if (data.rates_token !== this.config.rates_token) loadPaymentConfig().then((config) => this.applyRates(config)).catch(() => {});
            }
        } catch (error) {
            if (request !== this.#request) return;
            Object.assign(this, { preview: null, previewError: problemText(error, t("check_failed")) });
        }

        this.isLoading = false;
        if (!this.isMounted) return;
        this.#renderResult();
        this.options.onChange(this);
    }

    applyRates(fresh) {
        this.config = { ...this.config, ...fresh };
        this.ratesToken = fresh.rates_token;
        if (!this.isMounted) return;
        this.#render();
        this.check(0);
    }

    // ─── Drawing ─────────────────────────────────────────────────────────

    #render() {
        const focused = this.#root.contains(document.activeElement) ? document.activeElement.id : "";
        this.#root.innerHTML = `
            <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                <p class="label">${esc(t("lines_title"))}</p>
                ${this.options.targetLabel ? `<p class="hint">${esc(this.options.targetLabel)}</p>` : ""}
            </div>
            <div class="space-y-2">${this.lines.map((line, index) => this.#lineHtml(line, index)).join("")}</div>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <button type="button" id="${this.id}-add" data-do="add" class="btn btn-sm btn-quiet" ${this.#freeCurrency() ? "" : "disabled"}>+ ${esc(t("add_currency"))}</button>
                ${this.config.can_override_rates ? `<button type="button" id="${this.id}-rates" data-do="rates" aria-haspopup="dialog" class="btn btn-sm btn-quiet">${esc(t("update_rate"))}</button>` : ""}
            </div>
            <div data-summary></div>
            <p data-status role="status" class="sr-only"></p>`;
        // The new status element is empty: the next answer is read out again.
        this.#lastSaid = null;
        this.#renderResult();
        if (focused) document.getElementById(focused)?.focus({ preventScroll: true });
    }

    #lineHtml(line, index) {
        const taken = this.lines.filter((other) => other !== line).map((other) => other.currencyId);
        const currency = this.#currencies.find((candidate) => Number(candidate.id) === line.currencyId);
        const original = this.options.originalRates?.[line.currencyId];
        const rate = currency?.is_base ? t("base_currency") : `1 ${this.base} = ${grouped(plainRate(original ?? currency?.rate ?? "1"))} ${currency?.code ?? ""}`;
        const choices = this.#currencies.filter((candidate) => !taken.includes(Number(candidate.id))).map(({ id, code }) => ({ value: id, label: code }));

        return `<div data-row="${index}" class="rounded-xl border border-line p-3">
            <div class="flex items-center gap-2">
                <select id="${this.id}-currency-${index}" data-currency aria-label="${esc(t("currency"))}" class="input max-w-28">${optionsHtml(choices, line.currencyId)}</select>
                <input id="${this.id}-amount-${index}" data-amount type="text" inputmode="numeric" autocomplete="off" dir="ltr" aria-label="${esc(t("amount"))}" placeholder="${esc(t("amount"))}" value="${esc(line.amount)}" class="input text-end tabular-nums">
                <button type="button" data-do="remove" aria-label="${esc(`${common("remove_row")}: ${currency?.code ?? ""}`)}" class="btn btn-icon btn-danger" ${this.lines.length === 1 ? "disabled" : ""}>&times;</button>
            </div>
            <div class="mt-1 flex flex-wrap items-center justify-between gap-2 text-sm text-muted">
                <span><bdi>${esc(rate)}</bdi>${original === undefined ? "" : ` (${esc(t("original_rate"))})`}</span>
                <bdi data-base-value class="value-skeleton font-semibold tabular-nums"><span data-value></span></bdi>
            </div>
        </div>`;
    }

    /**
     * What the last answer says, whatever is being checked now:
     *   error     the check itself failed: trying again is offered
     *   rejected  the server refused the lines (an inactive currency): its message is shown
     *   empty     no amount yet          mismatch  too much or too little
     *   success   exactly right          idle      nothing checked yet
     */
    #answer() {
        if (this.previewError) return "error";
        if (!this.preview) return "idle";
        if (this.preview.valid === false && this.preview.message) return "rejected";
        if (this.#isAccepted()) return "success";

        return this.#filled().length ? "mismatch" : "empty";
    }

    #renderResult() {
        this.#renderLineValues();
        const answer = this.#answer();
        const summary = this.#root.querySelector("[data-summary]");
        summary.dataset.state = this.isLoading ? "loading" : answer;
        summary.innerHTML = this.#summaryHtml(answer);
        if (!this.isLoading) this.#say(answer);
    }

    /** The value of each line stays in place, shimmering, while a new one is on its way. */
    #renderLineValues() {
        const values = [...(this.preview?.lines ?? [])];
        this.#root.querySelectorAll("[data-base-value]").forEach((holder, index) => {
            const text = holder.querySelector("[data-value]");
            const isFilled = Number(this.lines[index].amount) > 0;
            const value = isFilled ? values.shift() : null;

            holder.toggleAttribute("aria-busy", false);
            if (this.isLoading && isFilled) {
                text.textContent ||= `≈ 0000 ${this.base}`;
                holder.setAttribute("aria-busy", "true");
            } else text.textContent = value && !this.previewError ? this.#inBase(approx(value.base_value_display ?? value.base_value)) : "";
        });
    }

    #sentence(answer) {
        const { difference_direction: direction, difference_display: shown, difference } = this.preview ?? {};

        return {
            error: t("check_failed"),
            rejected: this.preview?.message ?? "",
            empty: t("enter_lines"),
            success: t("exact_match"),
            mismatch: `${t(direction === "below" ? "underpaid" : "overpaid")} ${this.#inBase(shown ?? difference)}`,
        }[answer] ?? "";
    }

    /** While something is checked the last layout stays, with its values shimmering and nothing to press. */
    #summaryHtml(answer) {
        const busy = this.isLoading;
        if (!busy && answer === "error") {
            return `<div class="notice flex flex-wrap items-center justify-between gap-2" data-tone="danger">
                <p class="min-w-0">${esc([t("check_failed"), this.previewError].filter((text, index, all) => all.indexOf(text) === index).join(" "))}</p>
                <button type="button" data-do="retry" class="btn btn-sm">${esc(common("retry"))}</button></div>`;
        }
        if (!busy && answer === "rejected") return `<p class="notice" data-tone="danger">${esc(this.preview.message)}</p>`;
        if (!busy && answer === "idle") return "";

        const known = ["empty", "mismatch", "success"].includes(answer) ? this.preview : null;
        const figure = (name, value) => `<div class="tile"><dt>${esc(name)}</dt><dd><bdi data-value>${esc(this.#inBase(known ? value : "0000"))}</bdi></dd></div>`;
        const total = known?.total_display ?? known?.total;
        const attributes = `class="value-skeleton well space-y-2" ${busy ? 'aria-busy="true"' : ""}`;
        if (this.options.noTarget) return `<dl ${attributes}>${figure(t("total_in_base"), total)}</dl>`;

        const difference = known?.difference === "0" ? "0" : known?.difference_display ?? known?.difference;
        const tone = busy || answer === "empty" ? "muted" : answer === "success" ? "success" : "danger";
        const offers = (known?.closing_options ?? []).map((offer) => `
            <button type="button" data-do="close" data-currency-id="${offer.currency_id}" data-amount="${offer.amount}" class="btn btn-sm"><bdi data-value>${esc(money(offer.amount, offer.code))}</bdi></button>`).join("");

        return `<div ${attributes}>
            <dl class="grid grid-cols-3 gap-2">
                ${figure(this.options.targetName, known?.target_display ?? known?.target)}${figure(t("entered"), total)}${figure(t("difference"), difference)}
            </dl>
            <p class="text-sm font-semibold text-${tone}">${esc(busy ? t("checking") : this.#sentence(answer))}</p>
            ${offers ? `<div class="flex flex-wrap items-center gap-2" ${busy ? "inert" : ""}><span class="text-sm text-muted">${esc(t("close_with"))}</span>${offers}</div>` : ""}
        </div>`;
    }

    /** Only settled answers, and only when they change: typing digit by digit must not be read out each time. */
    #say(answer) {
        const text = this.#sentence(answer);
        if (text === this.#lastSaid) return;
        this.#lastSaid = text;
        this.#root.querySelector("[data-status]").textContent = text;
    }
}

// A rate saved anywhere on the page: every open editor takes it at once, so its payment is not refused as outdated.
document.addEventListener("operations:rates-updated", (event) => {
    editors.forEach((editor) => (editor.isMounted ? editor.applyRates(event.detail) : editors.delete(editor)));
});
