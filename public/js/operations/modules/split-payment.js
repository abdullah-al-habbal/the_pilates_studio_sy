// public\js\operations\modules\split-payment.js
//
// Shared multi-currency payment-lines editor (purchases, refund payouts, expenses).
//
// The browser never decides anything financial: every total, difference and base value shown here
// comes from POST /finance/payments/preview, and the server re-validates the whole payment on
// submit (exact total, rates token, idempotency). This module only collects lines and displays
// what the server computed. Lines never carry their own rate: "Update rate" changes the currency
// rate app-wide (rate-modal.js) and every open editor refreshes in place, keeping its lines.

const t = (key) => window.__(`operations_ui.split_payment.${key}`);

const esc = (value) =>
    String(value ?? "").replace(/[&<>"']/g, (c) => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
    })[c]);

import { openRateModal } from "./rate-modal.js";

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

/** Per-line base value: the server's display text, marked "≈" unless it already carries a sign. */
function approx(text) {
    const value = String(text ?? "");

    return /^[≈<>]/.test(value) ? value : `≈ ${value}`;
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

    /** The rate a line uses: the original payment rate (refunds) or the current system rate. */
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

        this.lines.push({ currencyId: free.id, amount: "" });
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
            this.render();
        } else {
            line[field] = value;
        }

        this.schedulePreview();
    }

    applyClosing(currencyId, amount) {
        // The option is "the amount still needed in this currency": add it to what is already entered.
        const existing = this.lines.find((l) => Number(l.currencyId) === Number(currencyId));
        if (existing) {
            existing.amount = String((Number(existing.amount) || 0) + Number(amount));
        } else {
            this.lines.push({ currencyId, amount: String(amount) });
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
        }));
    }

    /** Body fields shared by every submit. */
    payload() {
        return { payments: this.payments(), rates_token: this.ratesToken };
    }

    /** True only when the server said the lines hit the target exactly. */
    isValid() {
        return !this.loading && this.isValidAnswer();
    }

    /** Is the last server answer itself an exact match (ignoring a check still running)? */
    isValidAnswer() {
        if (!this.preview) return false;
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
        // Tell the caller at once: its submit button must not stay enabled on the previous answer
        // while this edit (or a rate change) is still being checked.
        this.options.onChange?.(this);
        this.timer = setTimeout(() => this.runPreview(), delay);
    }

    async runPreview() {
        const token = ++this.requestToken;
        const body = {
            purpose: this.options.purpose,
            ...(this.options.params ? this.options.params() : {}),
            payments: this.payments(),
        };

        try {
            const result = await OperationsAPI.previewPayment(body);
            if (token !== this.requestToken) return; // a newer edit superseded this answer
            this.preview = result.data;
            this.previewError = null;
            if (result.data?.rates_token) {
                this.ratesToken = result.data.rates_token;
                // Another admin (or tab) changed a rate since this editor loaded its rates: the totals
                // above already use the new rate, so refresh the "1 USD = ..." line text to match.
                if (result.data.rates_token !== this.config.rates_token) this.refreshRates().catch(() => {});
            }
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
        this.applyRates(await loadPaymentConfig());
    }

    /** New rates (after a save in the rate modal): keep the lines, recompute against the new rates. */
    applyRates(fresh) {
        this.config = { ...this.config, ...fresh };
        this.ratesToken = fresh.rates_token;
        this.render();
        this.schedulePreview(0);
    }

    isMounted() {
        return document.getElementById(this.id) !== null;
    }

    // ------------------------------------------------------------------ rendering

    render() {
        const root = document.getElementById(this.id);
        if (!root) return;

        const used = new Set(this.lines.map((l) => Number(l.currencyId)));
        const canAdd = this.currencies.some((c) => !used.has(Number(c.id)));

        root.innerHTML = `
            <div class="flex items-center justify-between">
                <p class="text-xs font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider">${t("lines_title")}</p>
                ${this.options.targetLabel ? `<p class="text-xs text-slate-500">${esc(this.options.targetLabel)}</p>` : ""}
            </div>
            <div class="space-y-2" data-rows>
                ${this.lines.map((l, i) => this.rowHtml(l, i)).join("")}
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <button type="button" ${canAdd ? "" : "disabled"} onclick="window.SplitPay.add('${this.id}')"
                        class="min-h-9 text-sm font-bold text-primary-600 dark:text-primary-300 hover:underline disabled:opacity-40 disabled:no-underline">
                    + ${t("add_currency")}
                </button>
                ${this.config.can_override_rates ? `
                <button type="button" aria-haspopup="dialog" onclick="window.SplitPay.updateRates()"
                        class="min-h-9 text-sm font-bold text-amber-700 dark:text-amber-400 hover:underline">
                    ${t("update_rate")}
                </button>` : ""}
            </div>
            ${this.options.showSummary ? `<div id="${this.id}-summary"></div>` : ""}
            <p id="${this.id}-status" role="status" class="sr-only"></p>`;
        // A fresh status node starts empty: let the next settled result be announced.
        this.lastAnnounced = null;

        this.renderSummary();
    }

    rowHtml(line, index) {
        const taken = new Set(this.lines.filter((_, i) => i !== index).map((l) => Number(l.currencyId)));
        const options = this.currencies
            .filter((c) => !taken.has(Number(c.id)))
            .map((c) => `<option value="${c.id}" ${Number(c.id) === Number(line.currencyId) ? "selected" : ""}>${esc(c.code)}</option>`)
            .join("");

        const currency = this.currencyById(line.currencyId);
        const rate = trimRate(this.defaultRate(line.currencyId));
        const base = this.currencies.find((c) => c.is_base);
        const rateText = currency?.is_base
            ? t("base_currency")
            : `1 ${esc(base?.code ?? "")} = ${esc(rate)} ${esc(currency?.code ?? "")}`;
        const originalNote = this.options.originalRates?.[line.currencyId] !== undefined
            ? ` <span class="text-slate-600 dark:text-slate-300">(${t("original_rate")})</span>` : "";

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
                    <span class="value-skeleton font-semibold tabular-nums" data-base-value="${index}"><span data-value></span></span>
                </div>
            </div>`;
    }

    /**
     * What the payment values currently show. Derived from the last server answer, so the summary,
     * the line values and the caller's button can never disagree:
     *   loading   a check is running (values shimmer, nothing in the summary is clickable)
     *   error     the check itself failed (network/server): retry offered
     *   rejected  the server refused the lines (e.g. inactive currency): its message is shown
     *   empty     no amount entered yet
     *   mismatch  amounts entered but over or under the target
     *   success   exact match: ready to confirm
     *   idle      nothing checked yet (not mounted)
     */
    get status() {
        return this.loading ? "loading" : this.settledStatus();
    }

    settledStatus() {
        if (this.previewError) return "error";
        if (!this.preview) return "idle";
        if (this.preview.valid === false && this.preview.message) return "rejected";
        if (this.isValidAnswer()) return "success";
        if (this.filledLines().length === 0) return "empty";

        return "mismatch";
    }

    renderSummary() {
        const status = this.status;
        const busy = status === "loading";

        this.renderLineValues(busy);

        const box = document.getElementById(`${this.id}-summary`);
        if (box) {
            box.innerHTML = this.summaryHtml(busy ? this.settledStatus() : status, busy);
            box.dataset.state = status;
        }

        if (!busy) this.announce(status);
    }

    /** Per-line "≈ base value": kept in place and shimmering while a new answer is on its way. */
    renderLineValues(busy) {
        const rows = this.preview?.lines ?? [];
        let n = 0;

        this.lines.forEach((l, i) => {
            const holder = document.querySelector(`#${this.id} [data-base-value="${i}"]`);
            const value = holder?.querySelector("[data-value]");
            if (!holder || !value) return;

            const filled = Number(l.amount) > 0;
            const row = filled ? rows[n++] : null;

            if (busy && filled) {
                // Keep the last text so the bar has the right width; a new line gets a placeholder.
                if (!value.textContent.trim()) value.textContent = `≈ 0000 ${this.baseCode()}`;
                holder.setAttribute("aria-busy", "true");
                return;
            }

            holder.removeAttribute("aria-busy");
            value.textContent = filled && row && !this.previewError
                ? `${approx(row.base_value_display ?? row.base_value)} ${this.baseCode()}`
                : "";
        });
    }

    /**
     * The summary component for one state. While busy it keeps the last answer's layout (or a
     * placeholder on the first check) with every value shimmering and the closing chips inert, so
     * nothing jumps and no stale amount can be clicked.
     */
    summaryHtml(state, busy) {
        if (!busy && state === "error") {
            return `
                <div class="rounded-xl border-2 border-rose-300 px-4 py-3 flex flex-wrap items-center justify-between gap-2">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-rose-600">${t("check_failed")}</p>
                        ${this.previewError ? `<p class="text-xs text-rose-600 dark:text-rose-400 mt-0.5">${esc(this.previewError)}</p>` : ""}
                    </div>
                    <button type="button" onclick="window.SplitPay.retry('${this.id}')"
                            class="shrink-0 px-3 py-1.5 rounded-lg bg-rose-50 dark:bg-rose-900/20 text-rose-700 dark:text-rose-300 text-xs font-bold hover:bg-rose-100">
                        ${t("retry")}
                    </button>
                </div>`;
        }

        if (!busy && state === "rejected") {
            return `
                <div class="rounded-xl border-2 border-rose-300 px-4 py-3">
                    <p class="text-sm text-rose-600">${esc(this.preview.message)}</p>
                </div>`;
        }

        if (!busy && state === "idle") return "";

        // Value states (loading / empty / mismatch / success). On a first check or after an error
        // there is no previous answer to keep: show the same layout with placeholders.
        const p = ["empty", "mismatch", "success"].includes(state) ? this.preview : null;
        const base = this.baseCode();
        const placeholder = "0000";
        const value = (v) => `<span data-value>${p ? esc(v) : placeholder} ${base}</span>`;
        const success = !busy && state === "success";
        const tone = busy || state === "empty"
            ? "border-slate-200 dark:border-slate-700"
            : success ? "border-emerald-400" : "border-rose-300";
        const busyAttrs = busy ? `aria-busy="true"` : "";

        if (this.options.noTarget) {
            return `
                <div class="value-skeleton rounded-xl border-2 ${tone} px-4 py-3" ${busyAttrs}>
                    <p class="text-xs text-slate-500">${t("total_in_base")}</p>
                    <p class="text-sm font-bold tabular-nums">${value(p?.total_display ?? p?.total)}</p>
                </div>`;
        }

        const diffZero = p?.difference === "0";
        const rawDifference = p?.difference_display ?? p?.difference ?? "";
        const difference = esc(rawDifference);
        const diffTone = busy || !p ? "" : diffZero ? "text-emerald-600" : state === "empty" ? "" : "text-rose-600";

        let message;
        let messageTone;
        if (busy) {
            message = t("checking");
            messageTone = "text-slate-600 dark:text-slate-300";
        } else if (success) {
            message = `<span aria-hidden="true">✓</span> ${t("exact_match")}`;
            messageTone = "text-emerald-600";
        } else if (state === "empty") {
            message = t("enter_lines");
            messageTone = "text-slate-500";
        } else {
            message = p.difference_direction === "below"
                ? `${t("underpaid")} ${difference} ${base}`
                : `${t("overpaid")} ${difference} ${base}`;
            messageTone = "text-rose-600";
        }

        const options = p?.closing_options ?? [];
        const chips = options.length ? `
            <div class="mt-2 flex flex-wrap gap-2 items-center" ${busy ? "inert" : ""}>
                <span class="text-xs text-slate-500">${t("close_with")}</span>
                ${options.map((o) => `
                    <button type="button" data-value class="px-2 py-1 rounded-lg bg-primary-50 dark:bg-primary-900/20 text-primary-700 dark:text-primary-300 text-xs font-bold hover:bg-primary-100"
                            onclick="window.SplitPay.close('${this.id}', ${o.currency_id}, ${o.amount})">
                        ${esc(o.code)} ${groupDigits(o.amount)}
                    </button>`).join("")}
            </div>` : "";

        return `
            <div class="value-skeleton rounded-xl border-2 ${tone} px-4 py-3 transition-colors" ${busyAttrs}>
                <div class="grid grid-cols-3 gap-2 text-center">
                    <div><p class="text-[10px] uppercase text-slate-600 dark:text-slate-300 font-bold">${esc(this.options.targetName || t("required"))}</p>
                         <p class="text-sm font-bold tabular-nums">${value(p?.target_display ?? p?.target)}</p></div>
                    <div><p class="text-[10px] uppercase text-slate-600 dark:text-slate-300 font-bold">${t("entered")}</p>
                         <p class="text-sm font-bold tabular-nums">${value(p?.total_display ?? p?.total)}</p></div>
                    <div><p class="text-[10px] uppercase text-slate-600 dark:text-slate-300 font-bold">${t("difference")}</p>
                         <p class="text-sm font-bold tabular-nums ${diffTone}">${value(diffZero ? "0" : rawDifference)}</p></div>
                </div>
                <p class="mt-2 text-xs font-semibold ${messageTone}">${message}</p>
                ${chips}
            </div>`;
    }

    /**
     * One persistent role="status" node per editor. Only settled results are announced, and only when
     * they change, so typing digit by digit does not make a screen reader repeat "Checking…".
     */
    announce(status) {
        const node = document.getElementById(`${this.id}-status`);
        if (!node) return;

        const p = this.preview;
        const base = this.currencies.find((c) => c.is_base)?.code ?? "";
        const difference = p?.difference_display ?? p?.difference ?? "";
        const message = {
            error: t("check_failed"),
            rejected: p?.message ?? "",
            empty: t("enter_lines"),
            success: t("exact_match"),
            mismatch: p?.difference_direction === "below"
                ? `${t("underpaid")} ${difference} ${base}`
                : `${t("overpaid")} ${difference} ${base}`,
        }[status] ?? "";

        if (message === this.lastAnnounced) return;
        this.lastAnnounced = message;
        node.textContent = message;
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
    updateRates: () => openRateModal(),
    retry: (id) => instances.get(id)?.schedulePreview(0),
    close: (id, currencyId, amount) => instances.get(id)?.applyClosing(currencyId, amount),
};

// A rate saved anywhere on the page (sidebar or another editor's "Update rate"): every mounted
// editor takes the new rates + token at once, so its next submit is not rejected as stale.
document.addEventListener("operations:rates-updated", (event) => {
    for (const editor of instances.values()) {
        if (editor.isMounted()) editor.applyRates(event.detail);
    }
});
