// public\js\operations\modules\refund-modal.js
//
// Refund preview + execution for package bookings and store orders (multi-currency, partial).
// All numbers come from the server (refund-preview endpoint and payments/preview); the formula and
// the proportional suggestion are informational — the admin decides the final amount and payout.
import { SplitPayment, loadPaymentConfig, newIdempotencyKey, paymentErrorMessage, trimRate, RATE_STALE_CODE } from "./split-payment.js";

const t = (key) => window.__(`operations_ui.refund.${key}`);

const esc = (value) =>
    String(value ?? "").replace(/[&<>"']/g, (c) => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
    })[c]);

const state = {
    kind: "booking",
    id: null,
    userId: null,
    config: null,
    preview: null,
    split: null,
    wholeAmount: "",
    fullRemaining: false,
    reason: "",
    legacyLines: {},
    idempotencyKey: null,
    submitting: false,
    singleAmount: "",
    onDone: null,
};

const stat = (label, value, tone = "") => `
    <div class="glass-card rounded-xl px-3 py-2 text-center">
        <p class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">${esc(label)}</p>
        <p class="text-sm font-bold tabular-nums truncate ${tone}">${esc(value)}</p>
    </div>`;

const baseCode = () => (state.config?.currencies || []).find((c) => c.is_base)?.code ?? "";

/**
 * @param {{kind:'booking'|'merchandise', id:number, userId:number, onDone?:()=>void}} opts
 */
export async function openRefundModal({ kind, id, userId, onDone = null }) {
    state.split?.destroy();
    Object.assign(state, {
        kind, id, userId, onDone,
        config: null, preview: null, split: null,
        wholeAmount: "", fullRemaining: false, closeBooking: true, reason: "", legacyLines: {}, singleAmount: "",
        idempotencyKey: newIdempotencyKey(), submitting: false,
    });

    OperationsUI.openModal(
        t("title"),
        `<div class="space-y-3">${Array(4).fill('<div class="shimmer-cell w-full" style="height:44px;border-radius:12px;"></div>').join("")}</div>`,
    );

    try {
        const [config, preview] = await Promise.all([
            loadPaymentConfig(),
            kind === "booking" ? OperationsAPI.getRefundPreview(id) : OperationsAPI.getMerchandiseRefundPreview(id),
        ]);
        state.config = config;
        state.preview = preview.data;
        state.config.rates_token = preview.data.rates_token;
        render();
    } catch (e) {
        OperationsUI.openModal(
            t("title"),
            `<p class="text-sm text-rose-600">${esc(paymentErrorMessage(e))}</p>
             <button onclick="OperationsUI.closeModal()" class="mt-4 px-4 py-2 bg-slate-100 dark:bg-slate-800 rounded-xl text-sm font-medium">${esc(t("close"))}</button>`,
        );
    }
}

function suggestedWhole() {
    const s = state.preview?.suggestion;
    if (state.kind !== "booking") return state.preview?.remaining_refundable ? String(Math.floor(Number(state.preview.remaining_refundable))) : "";

    return s?.available && s.mode === "whole_base" ? String(s.suggested_base_amount ?? "") : "";
}

function render() {
    const p = state.preview;
    const s = p.suggestion || {};
    const base = baseCode();

    if (state.config.split_enabled === false) {
        // The server is in single-currency mode: lines are not accepted, so keep the simple form.
        return renderSingleCurrency();
    }

    if (p.is_free) return renderFree();
    if (p.mode === "legacy_same_currency") return renderLegacyPerCurrency();

    if (state.wholeAmount === "" && !state.fullRemaining) state.wholeAmount = suggestedWhole();

    const entries = (p.entries || [])
        .map((e) => `<li class="flex justify-between"><span>${esc(e.currency_code)}</span><span class="tabular-nums">${esc(e.amount)} @ ${esc(trimRate(e.rate))}</span></li>`)
        .join("");

    const sessionStats = state.kind === "booking" ? `
        <div class="grid grid-cols-2 md:grid-cols-5 gap-2">
            ${stat(t("total_sessions"), s.total_sessions ?? "—")}
            ${stat(t("consumed_sessions"), s.consumed_sessions ?? "—")}
            ${stat(t("remaining_sessions"), s.remaining_sessions ?? "—", "text-emerald-600")}
            ${stat(t("value_paid"), `${p.value_paid} ${base}`)}
            ${stat(t("value_per_session"), s.value_per_session ? `${s.value_per_session} ${base}` : "—")}
        </div>` : `
        <div class="grid grid-cols-2 md:grid-cols-3 gap-2">
            ${stat(t("quantity"), p.quantity ?? "—")}
            ${stat(t("value_paid"), `${p.value_paid} ${base}`)}
            ${stat(t("remaining_refundable"), `${p.remaining_refundable} ${base}`, "text-emerald-600")}
        </div>`;

    const formula = state.kind === "booking" && s.available && s.mode === "whole_base"
        ? `<p class="text-xs text-slate-500">${esc(t("formula"))}: ${esc(s.value_paid)} × ${esc(s.remaining_sessions)} ÷ ${esc(s.total_sessions)} = ${esc(s.suggested_exact)} → <strong>${esc(s.suggested_base_amount)} ${esc(base)}</strong>
             <span class="block text-slate-400">${esc(t("suggestion_note"))}</span></p>`
        : "";

    OperationsUI.openModal(t("title"), `
        <div class="space-y-5">
            ${sessionStats}
            <details class="text-xs text-slate-500"><summary class="cursor-pointer font-bold">${esc(t("original_payment"))}</summary>
                <ul class="mt-2 space-y-1">${entries}</ul></details>
            ${formula}

            <div class="space-y-2">
                <label class="text-xs font-bold text-slate-500 uppercase" for="rf-amount">${esc(t("amount_label"))} (${esc(base)})</label>
                <input type="text" inputmode="numeric" id="rf-amount" autocomplete="off" value="${esc(state.wholeAmount)}" ${state.fullRemaining ? "disabled" : ""}
                       oninput="window.RefundModal.amount(this.value)"
                       class="w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 rounded-xl border-transparent focus:ring-2 focus:ring-primary-500 outline-none tabular-nums">
                <label class="flex items-center gap-2 text-xs text-slate-500">
                    <input type="checkbox" ${state.fullRemaining ? "checked" : ""} onchange="window.RefundModal.full(this.checked)" class="accent-primary-600">
                    ${esc(t("full_remaining"))} (${esc(p.remaining_refundable)} ${esc(base)})
                </label>
                <p class="text-xs text-slate-400">${esc(t("max"))}: ${esc(p.remaining_refundable)} ${esc(base)}</p>
            </div>

            <div id="rf-split">${splitHtml()}</div>

            <div class="space-y-1">
                <label class="text-xs font-bold text-slate-500 uppercase" for="rf-reason">${esc(t("reason_label"))}</label>
                <input type="text" id="rf-reason" maxlength="1000" value="${esc(state.reason)}" oninput="window.RefundModal.reason(this.value)"
                       class="w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 rounded-xl border-transparent focus:ring-2 focus:ring-primary-500 outline-none">
            </div>

            ${footer()}
        </div>`);

    state.split.mount();
    updateSubmit();
}

function splitHtml() {
    state.split?.destroy();
    state.split = new SplitPayment(state.config, {
        purpose: state.kind === "booking" ? "refund_booking" : "refund_merchandise",
        params: () => ({
            refundable_id: state.id,
            ...(state.fullRemaining
                ? { target_kind: "full_remaining" }
                : { target_kind: "whole_base", target_amount: Number(state.wholeAmount) || 1 }),
        }),
        originalRates: state.preview.original_rates || {},
        targetName: t("payout_target"),
        targetLabel: t("payout_lines_hint"),
        onChange: () => updateSubmit(),
    });
    // The split object keeps the idempotency key of the whole refund so a retry cannot pay twice.
    state.split.idempotencyKey = state.idempotencyKey;

    return state.split.html();
}

function footer() {
    return `
        ${state.kind === "booking" ? `
        <label class="flex items-start gap-2 rounded-xl bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 px-4 py-3 text-xs text-amber-700 dark:text-amber-300">
            <input type="checkbox" ${state.closeBooking ? "checked" : ""} onchange="window.RefundModal.close(this.checked)" class="mt-0.5 accent-primary-600">
            <span>⚠ ${esc(t("close_booking"))}<span class="block text-amber-600/80">${esc(t("close_booking_hint"))}</span></span>
        </label>` : `
        <div class="rounded-xl bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 px-4 py-3 text-xs text-amber-700 dark:text-amber-300">
            ⚠ ${esc(t("warning_merchandise"))}
        </div>`}
        <p id="rf-error" class="hidden text-sm font-medium text-rose-600 rounded-xl bg-rose-50 dark:bg-rose-900/20 px-4 py-3"></p>
        <button id="rf-submit" onclick="window.RefundModal.submit()" disabled
                class="w-full bg-rose-600 text-white py-3 rounded-xl font-bold text-sm hover:bg-rose-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
            ${esc(t("confirm"))}
        </button>`;
}

function updateSubmit() {
    const btn = document.getElementById("rf-submit");
    if (!btn || state.submitting) return;

    const amountOk = state.fullRemaining || Number(state.wholeAmount) > 0;
    btn.disabled = !(amountOk && state.split?.isValid());
}

function showError(message) {
    const el = document.getElementById("rf-error");
    if (!el) return;
    el.textContent = message ?? "";
    el.classList.toggle("hidden", !message);
}

// ------------------------------------------------------------ other modes

/** Free purchase: nothing to pay out; the booking is simply cancelled. */
function renderFree() {
    OperationsUI.openModal(t("title"), `
        <div class="space-y-4">
            <p class="text-sm text-slate-600">${esc(t("free_note"))}</p>
            ${reasonField()}
            ${footer()}
        </div>`);
    const btn = document.getElementById("rf-submit");
    if (btn) btn.disabled = false;
}

/** Some payment has no knowable rate: refund per currency, never converted. */
function renderLegacyPerCurrency() {
    const p = state.preview;
    const per = p.suggestion?.per_currency || [];
    const rows = (p.entries || []).map((e) => {
        const left = p.remaining_by_currency?.[e.currency_id] ?? 0;
        const sug = per.find((x) => Number(x.currency_id) === Number(e.currency_id))?.suggested;

        return `
            <div class="flex items-center gap-3">
                <span class="w-16 text-sm font-bold">${esc(e.currency_code)}</span>
                <input type="text" inputmode="numeric" autocomplete="off" data-legacy-currency="${e.currency_id}"
                       value="${esc(state.legacyLines[e.currency_id] ?? sug ?? "")}"
                       oninput="window.RefundModal.legacy(${e.currency_id}, this.value, ${left})"
                       class="flex-1 px-3 py-2 bg-slate-50 dark:bg-slate-800 rounded-lg outline-none tabular-nums">
                <span class="text-xs text-slate-400 whitespace-nowrap">${esc(t("max"))} ${esc(left)}</span>
            </div>`;
    }).join("");

    (p.entries || []).forEach((e) => {
        const sug = per.find((x) => Number(x.currency_id) === Number(e.currency_id))?.suggested;
        if (state.legacyLines[e.currency_id] === undefined && sug) state.legacyLines[e.currency_id] = String(sug);
    });

    OperationsUI.openModal(t("title"), `
        <div class="space-y-4">
            <div class="rounded-xl bg-amber-50 dark:bg-amber-900/20 border border-amber-200 px-4 py-3 text-xs text-amber-700 dark:text-amber-300">${esc(t("legacy_note"))}</div>
            <div class="space-y-2">${rows}</div>
            ${reasonField()}
            ${footer()}
        </div>`);
    updateLegacySubmit();
}

/** Server is in single-currency mode (flag off): one amount, same currency, original rate. */
function renderSingleCurrency() {
    const e = (state.preview.entries || [])[0];
    const code = e?.currency_code ?? "";
    const left = e ? (state.preview.remaining_by_currency?.[e.currency_id] ?? e.amount) : 0;

    OperationsUI.openModal(t("title"), `
        <div class="space-y-4">
            <p class="text-sm text-slate-600">${esc(t("original_payment"))}: <strong>${esc(e?.amount ?? 0)} ${esc(code)}</strong></p>
            <div class="space-y-1">
                <label class="text-xs font-bold text-slate-500 uppercase" for="rf-single">${esc(t("amount_label"))} (${esc(code)})</label>
                <input type="text" inputmode="numeric" id="rf-single" autocomplete="off" placeholder="${esc(left)}"
                       oninput="this.value=this.value.replace(/\\D/g,''); window.RefundModal.single(this.value, ${Number(left)})"
                       class="w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 rounded-xl border-transparent focus:ring-2 focus:ring-primary-500 outline-none tabular-nums">
                <p class="text-xs text-slate-400">${esc(t("max"))}: ${esc(left)} ${esc(code)} — ${esc(t("single_hint"))}</p>
            </div>
            ${reasonField()}
            ${footer()}
        </div>`);
    const btn = document.getElementById("rf-submit");
    if (btn) btn.disabled = false;
}

function reasonField() {
    return `
        <div class="space-y-1">
            <label class="text-xs font-bold text-slate-500 uppercase" for="rf-reason">${esc(t("reason_label"))}</label>
            <input type="text" id="rf-reason" maxlength="1000" value="${esc(state.reason)}" oninput="window.RefundModal.reason(this.value)"
                   class="w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 rounded-xl border-transparent focus:ring-2 focus:ring-primary-500 outline-none">
        </div>`;
}

function updateLegacySubmit() {
    const btn = document.getElementById("rf-submit");
    if (!btn) return;
    btn.disabled = !Object.values(state.legacyLines).some((v) => Number(v) > 0);
}

// ------------------------------------------------------------ submit

async function submit() {
    if (state.submitting) return;

    const p = state.preview;
    const body = state.reason.trim() ? { reason: state.reason.trim() } : {};
    let mode = "value";
    if (state.kind === "booking") body.close_booking = state.closeBooking;

    if (state.config.split_enabled === false) {
        mode = "single";
        if (state.singleAmount) body.amount = Number(state.singleAmount);
    } else if (p.is_free) {
        mode = "free";
    } else if (p.mode === "legacy_same_currency") {
        mode = "legacy";
        body.lines = Object.entries(state.legacyLines)
            .filter(([, v]) => Number(v) > 0)
            .map(([currencyId, v]) => ({ currency_id: Number(currencyId), amount: Number(v) }));
        body.rates_token = state.config.rates_token;
    } else {
        if (!state.split?.isValid()) {
            showError(window.__("operations_ui.split_payment.fix_before_submit"));
            return;
        }
        const payload = state.split.payload();
        body.lines = payload.payments;
        body.rates_token = payload.rates_token;
        body.target = state.fullRemaining
            ? { kind: "full_remaining" }
            : { kind: "whole_base", amount: Number(state.wholeAmount) };
    }

    const btn = document.getElementById("rf-submit");
    state.submitting = true;
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = `<span class="btn-spinner"></span>${esc(t("confirm"))}`;
    }
    showError("");

    try {
        if (state.kind === "booking") {
            await OperationsAPI.refundBookingSplit(state.id, body, state.idempotencyKey);
        } else {
            await OperationsAPI.refundMerchandiseOrder(state.id, body, state.idempotencyKey);
        }
        OperationsUI.toast(t("success"), "success");
        state.split?.destroy();
        OperationsUI.closeModal();
        state.onDone?.();
    } catch (e) {
        if (state.split && e.code === RATE_STALE_CODE) {
            await state.split.refreshRates().catch(() => {});
        }
        const message = paymentErrorMessage(e);
        showError(message);
        OperationsUI.toast(message, "error");
    } finally {
        state.submitting = false;
        if (btn) {
            btn.innerHTML = esc(t("confirm"));
            btn.disabled = false;
            if (state.split) updateSubmit();
        }
    }
}

window.RefundModal = {
    amount(value) {
        state.wholeAmount = String(value).replace(/\D/g, "");
        const input = document.getElementById("rf-amount");
        if (input && input.value !== state.wholeAmount) input.value = state.wholeAmount;
        state.split?.schedulePreview();
        updateSubmit();
    },
    full(checked) {
        state.fullRemaining = Boolean(checked);
        const input = document.getElementById("rf-amount");
        if (input) input.disabled = state.fullRemaining;
        state.split?.schedulePreview();
        updateSubmit();
    },
    reason(value) {
        state.reason = value;
    },
    close(checked) {
        state.closeBooking = Boolean(checked);
    },
    legacy(currencyId, value, max) {
        let n = String(value).replace(/\D/g, "");
        if (Number(n) > max) n = String(max);
        state.legacyLines[currencyId] = n;
        const input = document.querySelector(`[data-legacy-currency="${currencyId}"]`);
        if (input && input.value !== n) input.value = n;
        updateLegacySubmit();
    },
    single(value, max) {
        state.singleAmount = Number(value) > max ? String(max) : value;
    },
    submit,
};
