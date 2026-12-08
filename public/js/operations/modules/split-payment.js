// public\js\operations\modules\split-payment.js
//
// Shared multi-currency payment-lines editor (purchases, refund payouts, expenses).
//
// The browser never decides anything financial: every total, difference and base value shown here
// comes from POST /finance/payments/preview, and the server re-validates the whole payment on
// submit (exact total, rates token, idempotency). This module only collects lines and displays
// what the server computed.

const t = (key) => window.__(`operations_ui.split_payment.${key}`);

const esc = (value) =>
    String(value ?? "").replace(/[&<>"']/g, (c) => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
    })[c]);

const instances = new Map();
let sequence = 0;

export function newIdempotencyKey() {
    return crypto.randomUUID();
}

/** Server flag + current rates + rates token. */
export async function loadPaymentConfig() {
    const result = await OperationsAPI.getPaymentRates();

    return result.data;
}

/** "15000.00000000" -> "15000", "0.90000000" -> "0.9" (display only; the stored/sent rate is untouched). */
export function trimRate(rate) {
    const text = String(rate ?? "");

    return text.includes(".") ? text.replace(/\.?0+$/, "") : text;
}

/** Group digits only for display; the amount sent is always the plain integer. */
function groupDigits(value) {
    return String(value).replace(/\B(?=(\d{3})+(?!\d))/g, ",");
}

export class SplitPayment {
    /**
     * @param {object} config      result of loadPaymentConfig()
     * @param {object} options
     * @param {string} options.purpose        package | merchandise | refund_booking | refund_merchandise
     * @param {() => object} options.params   extra preview params (package_id, quantity, refundable_id, ...)
     * @param {string} [options.targetLabel]  label of the amount the lines must add up to
     * @param {Record<number,string>} [options.originalRates]  refund: original rate per currency id
     * @param {boolean} [options.allowEmpty]  free purchases need no lines
     * @param {(state: object) => void} [options.onChange]
     * @param {boolean} [options.showSummary=true]
     */
    constructor(config, options) {
        this.id = `sp${++sequence}`;
        this.config = config;
        this.options = { showSummary: true, ...options };
        this.lines = [];
        this.preview = null;
        this.previewError = null;
        this.loading = false;
        this.requestToken = 0;
        this.timer = null;
        this.ratesToken = config.rates_token;
        this.idempotencyKey = newIdempotencyKey();
        instances.set(this.id, this);
    }

    get currencies() {
        return this.config.currencies || [];
    }

    currencyById(id) {
        return this.currencies.find((c) => Number(c.id) === Number(id)) || null;
    }

    /** The rate a line will use if the admin does not override it. */
    defaultRate(currencyId) {
        return this.options.originalRates?.[currencyId] ?? this.currencyById(currencyId)?.rate ?? "1";
    }

    html() {
        return `<div id="${this.id}" class="space-y-3" data-split-payment></div>`;
    }

    mount() {
        if (this.lines.length === 0) this.addLine(false);
        this.render();
        this.schedulePreview(0);
    }

    destroy() {
        clearTimeout(this.timer);
        instances.delete(this.id);
    }

    addLine(rerender = true) {
        const used = new Set(this.lines.map((l) => Number(l.currencyId)));
        const free = this.currencies.find((c) => !used.has(Number(c.id)));
        if (!free) return;

        this.lines.push({ currencyId: free.id, amount: "", rate: "", reason: "", override: false });
        if (rerender) {
            this.render();
            this.schedulePreview();
        }
    }

    removeLine(index) {
        this.lines.splice(index, 1);
        this.render();
        this.schedulePreview();
    }

    setField(index, field, value) {
        const line = this.lines[index];
        if (!line) return;

        if (field === "amount") {
            // Whole units only: strip everything that is not a digit instead of rejecting late.
            line.amount = String(value).replace(/\D/g, "");
        } else if (field === "currencyId") {
            line.currencyId = Number(value);
            line.rate = "";
            line.reason = "";
            line.override = false;
            this.render();
        } else {
            line[field] = value;
        }

        this.schedulePreview();
    }

    toggleOverride(index) {
        const line = this.lines[index];
        if (!line) return;

        line.override = !line.override;
        if (!line.override) {
            line.rate = "";
            line.reason = "";
        } else {
            line.rate = trimRate(this.defaultRate(line.currencyId));
        }
        this.render();
        this.schedulePreview();
    }

    applyClosing(currencyId, amount) {
        // The option is "the amount still needed in this currency": add it to what is already entered.
        const existing = this.lines.find((l) => Number(l.currencyId) === Number(currencyId));
        if (existing) {
            existing.amount = String((Number(existing.amount) || 0) + Number(amount));
        } else {
            this.lines.push({ currencyId, amount: String(amount), rate: "", reason: "", override: false });
        }
        this.render();
        this.schedulePreview(0);
    }

    /** Rows with an amount; a blank row is an unfinished row, not a payment. */
    filledLines() {
        return this.lines.filter((l) => Number(l.amount) > 0);
    }

    /** Lines exactly as the API expects them. */
    payments() {
        return this.filledLines().map((l) => ({
            currency_id: Number(l.currencyId),
            amount: Number(l.amount),
            ...(l.override && l.rate !== "" ? { rate: String(l.rate).trim() } : {}),
            ...(l.override && l.reason.trim() !== "" ? { rate_reason: l.reason.trim() } : {}),
        }));
    }

    /** Body fields shared by every submit. */
    payload() {
        return { payments: this.payments(), rates_token: this.ratesToken };
    }

    /** True only when the server said the lines hit the target exactly. */
    isValid() {
        if (this.loading || !this.preview) return false;
        if (this.options.noTarget) return this.filledLines().length > 0 && this.preview.valid === true;
        if (this.options.allowEmpty && this.filledLines().length === 0 && this.preview.valid !== false) {
            return true;
        }

        return this.preview.valid === true;
    }

    schedulePreview(delay = 300) {
        clearTimeout(this.timer);
        this.loading = true;
        this.renderSummary();
        this.timer = setTimeout(() => this.runPreview(), delay);
    }

    async runPreview() {
        const token = ++this.requestToken;
        const body = {
            purpose: this.options.purpose,
            ...(this.options.params ? this.options.params() : {}),
            payments: this.lines
                .filter((l) => Number(l.amount) > 0)
                .map((l) => ({
                    currency_id: Number(l.currencyId),
                    amount: Number(l.amount),
                    ...(l.override && l.rate !== "" ? { rate: String(l.rate).trim() } : {}),
                    ...(l.override && l.reason.trim() !== "" ? { rate_reason: l.reason.trim() } : {}),
                })),
        };

        try {
            const result = await OperationsAPI.previewPayment(body);
            if (token !== this.requestToken) return; // a newer edit superseded this answer
            this.preview = result.data;
            this.previewError = null;
            if (result.data?.rates_token) this.ratesToken = result.data.rates_token;
        } catch (e) {
            if (token !== this.requestToken) return;
            this.preview = null;
            this.previewError = e.errors ? Object.values(e.errors).flat().join(" ") : e.message;
        }

        this.loading = false;
        this.renderSummary();
        this.options.onChange?.(this);
    }

    /** After PAYMENT_RATE_STALE: pull the current rates + token, keep the lines, recompute. */
    async refreshRates() {
        const fresh = await loadPaymentConfig();
        this.config = fresh;
        this.ratesToken = fresh.rates_token;
        this.render();
        this.schedulePreview(0);
    }

    // ------------------------------------------------------------------ rendering

    render() {
        const root = document.getElementById(this.id);
        if (!root) return;

        const used = new Set(this.lines.map((l) => Number(l.currencyId)));
        const canAdd = this.currencies.some((c) => !used.has(Number(c.id)));

        root.innerHTML = `
            <div class="flex items-center justify-between">
                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">${t("lines_title")}</p>
                ${this.options.targetLabel ? `<p class="text-xs text-slate-500">${esc(this.options.targetLabel)}</p>` : ""}
            </div>
            <div class="space-y-2" data-rows>
                ${this.lines.map((l, i) => this.rowHtml(l, i)).join("")}
            </div>
            <button type="button" ${canAdd ? "" : "disabled"} onclick="window.SplitPay.add('${this.id}')"
                    class="text-xs font-bold text-primary-600 hover:underline disabled:opacity-40 disabled:no-underline">
                + ${t("add_currency")}
            </button>
            ${this.options.showSummary ? `<div id="${this.id}-summary"></div>` : ""}`;

        this.renderSummary();
    }

    rowHtml(line, index) {
        const taken = new Set(this.lines.filter((_, i) => i !== index).map((l) => Number(l.currencyId)));
        const options = this.currencies
            .filter((c) => !taken.has(Number(c.id)))
            .map((c) => `<option value="${c.id}" ${Number(c.id) === Number(line.currencyId) ? "selected" : ""}>${esc(c.code)}</option>`)
            .join("");

        const currency = this.currencyById(line.currencyId);
        const rate = trimRate(line.override && line.rate !== "" ? line.rate : this.defaultRate(line.currencyId));
        const base = this.currencies.find((c) => c.is_base);
        const rateText = currency?.is_base
            ? t("base_currency")
            : `1 ${esc(base?.code ?? "")} = ${esc(rate)} ${esc(currency?.code ?? "")}`;
        const originalNote = this.options.originalRates?.[line.currencyId] !== undefined && !line.override
            ? ` <span class="text-slate-400">(${t("original_rate")})</span>` : "";

        const canOverride = this.config.can_override_rates && !currency?.is_base;

        return `
            <div class="rounded-xl border border-slate-200 dark:border-slate-700 p-3 space-y-2" data-row="${index}">
                <div class="grid grid-cols-12 gap-2 items-center">
                    <select aria-label="${t("currency")}" class="col-span-4 rounded-lg border border-slate-200 dark:border-slate-700 bg-transparent px-2 py-2 text-sm"
                            onchange="window.SplitPay.field('${this.id}', ${index}, 'currencyId', this.value)">${options}</select>
                    <input type="text" inputmode="numeric" autocomplete="off" aria-label="${t("amount")}" placeholder="${t("amount")}"
                           value="${esc(line.amount)}"
                           class="col-span-6 rounded-lg border border-slate-200 dark:border-slate-700 bg-transparent px-3 py-2 text-sm text-end tabular-nums"
                           oninput="this.value=this.value.replace(/\\D/g,''); window.SplitPay.field('${this.id}', ${index}, 'amount', this.value)">
                    <button type="button" aria-label="${t("remove")}" title="${t("remove")}"
                            ${this.lines.length === 1 ? "disabled" : ""}
                            onclick="window.SplitPay.remove('${this.id}', ${index})"
                            class="col-span-2 text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-900/20 rounded-lg py-2 text-sm disabled:opacity-30">&times;</button>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                    <span data-rate-text>${rateText}${originalNote}</span>
                    <span class="font-semibold" data-base-value="${index}"></span>
                    ${canOverride ? `<button type="button" class="font-bold text-amber-600 hover:underline"
                        onclick="window.SplitPay.override('${this.id}', ${index})">${line.override ? t("use_system_rate") : t("override_rate")}</button>` : ""}
                </div>
                ${line.override ? `
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <input type="text" inputmode="decimal" autocomplete="off" placeholder="${t("rate")} (≤ ${this.config.rate_max_decimals} ${t("decimals")})"
                           value="${esc(line.rate)}" aria-label="${t("rate")}"
                           class="rounded-lg border border-amber-300 bg-transparent px-3 py-2 text-sm tabular-nums"
                           oninput="window.SplitPay.field('${this.id}', ${index}, 'rate', this.value)">
                    <input type="text" placeholder="${t("override_reason")}" value="${esc(line.reason)}" aria-label="${t("override_reason")}"
                           class="rounded-lg border border-amber-300 bg-transparent px-3 py-2 text-sm"
                           oninput="window.SplitPay.field('${this.id}', ${index}, 'reason', this.value)">
                </div>` : ""}
            </div>`;
    }

    renderSummary() {
        // Per-row base values.
        document.querySelectorAll(`#${this.id} [data-base-value]`).forEach((el) => el.replaceChildren());
        const rows = this.preview?.lines ?? [];
        let n = 0;
        this.lines.forEach((l, i) => {
            if (Number(l.amount) > 0) {
                const row = rows[n++];
                const el = document.querySelector(`#${this.id} [data-base-value="${i}"]`);
                if (el && row) el.textContent = `≈ ${row.base_value} ${this.baseCode()}`;
            }
        });

        const box = document.getElementById(`${this.id}-summary`);
        if (!box) return;

        const base = this.baseCode();
        let body;
        let tone = "border-slate-200 dark:border-slate-700";

        if (this.loading) {
            body = `<p class="text-xs text-slate-400">${t("checking")}</p>`;
        } else if (this.previewError) {
            tone = "border-rose-300";
            body = `<p class="text-sm text-rose-600">${esc(this.previewError)}</p>`;
        } else if (!this.preview) {
            body = "";
        } else if (this.preview.valid === false && this.preview.message) {
            tone = "border-rose-300";
            body = `<p class="text-sm text-rose-600">${esc(this.preview.message)}</p>`;
        } else {
            const p = this.preview;
            const exact = this.isValid();
            const diffZero = p.difference === "0";
            tone = exact ? "border-emerald-400" : "border-rose-300";

            body = this.options.noTarget ? `
                <p class="text-xs text-slate-500">${t("total_in_base")}</p>
                <p class="text-sm font-bold tabular-nums">${esc(p.total)} ${base}</p>` : `
                <div class="grid grid-cols-3 gap-2 text-center">
                    <div><p class="text-[10px] uppercase text-slate-400 font-bold">${esc(this.options.targetName || t("required"))}</p>
                         <p class="text-sm font-bold tabular-nums">${esc(p.target)} ${base}</p></div>
                    <div><p class="text-[10px] uppercase text-slate-400 font-bold">${t("entered")}</p>
                         <p class="text-sm font-bold tabular-nums">${esc(p.total)} ${base}</p></div>
                    <div><p class="text-[10px] uppercase text-slate-400 font-bold">${t("difference")}</p>
                         <p class="text-sm font-bold tabular-nums ${diffZero ? "text-emerald-600" : "text-rose-600"}">${diffZero ? "0" : esc(p.difference)} ${base}</p></div>
                </div>
                <p class="mt-2 text-xs font-semibold ${exact ? "text-emerald-600" : "text-rose-600"}">
                    ${exact ? t("exact_match")
                        : diffZero ? t("enter_lines")
                        : p.difference_direction === "below"
                            ? `${t("underpaid")} ${esc(p.difference)} ${base}`
                            : `${t("overpaid")} ${esc(p.difference)} ${base}`}
                </p>
                ${(p.closing_options || []).length ? `
                <div class="mt-2 flex flex-wrap gap-2 items-center">
                    <span class="text-xs text-slate-500">${t("close_with")}</span>
                    ${p.closing_options.map((o) => `
                        <button type="button" class="px-2 py-1 rounded-lg bg-primary-50 dark:bg-primary-900/20 text-primary-700 dark:text-primary-300 text-xs font-bold hover:bg-primary-100"
                                onclick="window.SplitPay.close('${this.id}', ${o.currency_id}, ${o.amount})">
                            ${esc(o.code)} ${groupDigits(o.amount)}
                        </button>`).join("")}
                </div>` : ""}`;
        }

        box.innerHTML = `<div class="rounded-xl border-2 ${tone} px-4 py-3" aria-live="polite">${body}</div>`;
    }

    baseCode() {
        return esc(this.currencies.find((c) => c.is_base)?.code ?? "");
    }
}

export const RATE_STALE_CODE = "PAYMENT_RATE_STALE";

/** Map a failed API call to one readable sentence (server message wins; its codes are stable). */
export function paymentErrorMessage(error) {
    const fields = error?.errors && typeof error.errors === "object" ? Object.values(error.errors).flat() : [];
    const first = fields.find((v) => typeof v === "string");

    return first || error?.message || t("generic_error");
}

// Inline-handler bridge. Modal HTML is re-rendered wholesale, so handlers resolve the instance by id.
window.SplitPay = {
    add: (id) => instances.get(id)?.addLine(),
    remove: (id, i) => instances.get(id)?.removeLine(i),
    field: (id, i, f, v) => instances.get(id)?.setField(i, f, v),
    override: (id, i) => instances.get(id)?.toggleOverride(i),
    close: (id, currencyId, amount) => instances.get(id)?.applyClosing(currencyId, amount),
};
