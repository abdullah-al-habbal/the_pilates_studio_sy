// public/js/operations/modules/rate-modal.js
//
// Quick, app-wide exchange-rate update. Opened from the sidebar ("Currency Rates") and from the
// "Update rate" button of every payment-lines editor (Assign New Package, quick sale, refunds...).
//
// It is a native <dialog> opened with showModal(): it sits in the top layer above the shared
// #modal-overlay, so the modal underneath (and its typed payment lines) stays intact.
// The server owns every rule (base currency fixed, > 0, max decimals, 409 on a concurrent change);
// after a save the fresh rates snapshot is broadcast as `operations:rates-updated`.

const t = (key, replace = {}) =>
    Object.entries(replace).reduce(
        (text, [name, value]) => text.replace(`:${name}`, value),
        window.__(`operations_ui.rates.${key}`),
    );

const esc = (value) =>
    String(value ?? "").replace(/[&<>"']/g, (c) => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
    })[c]);

/** "15000.00000000" -> "15000", "0.90000000" -> "0.9" (display only). */
const trimRate = (rate) => {
    const text = String(rate ?? "");

    return text.includes(".") ? text.replace(/\.?0+$/, "") : text;
};

const groupDigits = (text) => {
    const [whole, fraction] = String(text).split(".");

    return whole.replace(/\B(?=(\d{3})+(?!\d))/g, ",") + (fraction ? `.${fraction}` : "");
};

const DIALOG_ID = "rate-dialog";

const state = {
    config: null,
    history: [],
    historyMeta: null,
    historyLoading: false,
    saving: false,
    error: null,
    fieldErrors: {},
    onUpdated: null,
};

function dialog() {
    let el = document.getElementById(DIALOG_ID);
    if (el) return el;

    el = document.createElement("dialog");
    el.id = DIALOG_ID;
    el.setAttribute("aria-labelledby", `${DIALOG_ID}-title`);
    el.className = "rate-dialog glass-card rounded-2xl shadow-2xl w-full max-w-lg p-0 text-slate-900 dark:text-slate-100";
    el.addEventListener("close", () => {
        el.returnValue = "";
        state.onUpdated = null;
    });
    document.body.append(el);

    return el;
}

/**
 * @param {object} [options]
 * @param {(snapshot: object) => void} [options.onUpdated]  called with the fresh rates snapshot
 */
export async function openRateModal(options = {}) {
    const el = dialog();
    state.onUpdated = options.onUpdated ?? null;
    state.error = null;
    state.fieldErrors = {};
    state.saving = false;

    el.innerHTML = frame(`<p class="text-sm text-slate-500" aria-live="polite">${t("loading")}</p>`);
    if (!el.open) el.showModal();

    try {
        const [rates, history] = await Promise.all([
            OperationsAPI.getPaymentRates(),
            OperationsAPI.getRateHistory().catch(() => ({ data: { recent_changes: [] } })),
        ]);
        state.config = rates.data;
        setHistory(history.data);
        render();
    } catch (e) {
        el.innerHTML = frame(`<p class="text-sm text-rose-600" role="alert">${esc(e.message || t("load_failed"))}</p>`);
    }
}

function frame(body) {
    return `
        <div class="sticky top-0 bg-white/80 dark:bg-slate-900/80 backdrop-blur-md px-6 py-4 border-b border-slate-200 dark:border-slate-800 flex justify-between items-center">
            <h1 id="${DIALOG_ID}-title" class="text-lg font-bold">${t("title")}</h1>
            <form method="dialog">
                <button type="submit" value="close" aria-label="${t("close")}" title="${t("close")}"
                        class="p-2 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-lg transition-colors text-xl leading-none">&times;</button>
            </form>
        </div>
        <div class="p-6 space-y-5">${body}</div>`;
}

function editable() {
    return (state.config?.currencies ?? []).filter((c) => !c.is_base);
}

function baseCode() {
    return esc((state.config?.currencies ?? []).find((c) => c.is_base)?.code ?? "");
}

function render() {
    const el = dialog();
    const currencies = editable();
    const decimals = Number(state.config?.rate_max_decimals ?? 4);

    if (currencies.length === 0) {
        el.innerHTML = frame(`<p class="text-sm text-slate-500">${t("no_currencies")}</p>${historyHtml()}`);
        return;
    }

    const rows = currencies.map((c, i) => {
        const current = trimRate(c.rate);
        const fieldId = `${DIALOG_ID}-rate-${c.id}`;
        const errorId = `${fieldId}-error`;
        const error = state.fieldErrors[c.id];

        return `
            <div class="space-y-1">
                <label for="${fieldId}" class="block text-xs font-bold text-slate-500 uppercase tracking-wider">
                    ${esc(t("rate_label", { code: c.code }))}
                </label>
                <div class="flex items-center gap-2">
                    <span class="text-sm text-slate-500 whitespace-nowrap">1 ${baseCode()} =</span>
                    <input id="${fieldId}" name="rate_${c.id}" type="text" inputmode="decimal" autocomplete="off" required
                           data-currency-id="${c.id}" data-current="${esc(c.rate)}" value="${esc(current)}"
                           pattern="\\d+(\\.\\d{1,${decimals}})?"
                           aria-describedby="${fieldId}-hint${error ? ` ${errorId}` : ""}"
                           ${error ? 'aria-invalid="true"' : ""} ${i === 0 ? "autofocus" : ""}
                           class="flex-1 min-w-0 rounded-lg border ${error ? "border-rose-400" : "border-slate-200 dark:border-slate-700"} bg-transparent px-3 py-2 text-sm text-end tabular-nums">
                    <span class="text-sm font-semibold">${esc(c.code)}</span>
                </div>
                <p id="${fieldId}-hint" class="text-xs text-slate-600 dark:text-slate-300">
                    ${t("current")}: <span class="tabular-nums">${esc(groupDigits(current))}</span> · ${esc(t("hint", { decimals }))}
                </p>
                ${error ? `<p id="${errorId}" class="text-xs text-rose-600">${esc(error)}</p>` : ""}
            </div>`;
    }).join("");

    el.innerHTML = frame(`
        <p class="text-sm text-slate-500">${t("intro")}</p>
        <form id="${DIALOG_ID}-form" class="space-y-4" novalidate>
            ${rows}
            ${state.error ? `<p class="text-sm text-rose-600" role="alert">${esc(state.error)}</p>` : ""}
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" data-rate-cancel
                        class="px-4 py-2 rounded-xl text-sm font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700">${t("cancel")}</button>
                <button type="submit" ${state.saving ? "disabled" : ""}
                        class="px-4 py-2 rounded-xl text-sm font-bold bg-primary-600 text-white hover:bg-primary-700 disabled:opacity-50">${t("save")}</button>
            </div>
        </form>
        ${historyHtml()}`);

    el.querySelector("[data-rate-cancel]")?.addEventListener("click", () => el.close());
    el.querySelector(`#${DIALOG_ID}-form`)?.addEventListener("submit", onSubmit);
    bindHistoryPager();
}

/** Store one page of history from a GET history / PUT rate response (`recent_changes` + `recent_changes_meta`). */
function setHistory(data) {
    state.history = Array.isArray(data?.recent_changes) ? data.recent_changes : [];
    state.historyMeta = data?.recent_changes_meta ?? null;
}

function historyHtml() {
    const meta = state.historyMeta;
    const page = Number(meta?.current_page ?? 1);
    const pages = Number(meta?.last_page ?? 1);
    const pager = pages > 1
        ? `<nav aria-label="${esc(t("history_nav"))}" class="flex items-center justify-between gap-2 pt-2 text-xs">
                <button type="button" data-history-page="${page - 1}" aria-describedby="${DIALOG_ID}-history-status" ${page <= 1 ? "disabled" : ""}
                        class="px-3 py-1.5 rounded-lg font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 disabled:opacity-40 disabled:cursor-not-allowed">${t("history_prev")}</button>
                <span id="${DIALOG_ID}-history-status" class="text-slate-600 dark:text-slate-300 tabular-nums">${esc(t("history_page", { current: page, last: pages }))}</span>
                <button type="button" data-history-page="${page + 1}" aria-describedby="${DIALOG_ID}-history-status" ${page >= pages ? "disabled" : ""}
                        class="px-3 py-1.5 rounded-lg font-semibold bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 disabled:opacity-40 disabled:cursor-not-allowed">${t("history_next")}</button>
           </nav>`
        : "";

    return `
        <section id="${DIALOG_ID}-history-section" aria-labelledby="${DIALOG_ID}-history" ${state.historyLoading ? 'aria-busy="true"' : ""}
                 class="pt-2 border-t border-slate-200 dark:border-slate-800">
            <h2 id="${DIALOG_ID}-history" class="text-xs font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-2">${t("history_title")}</h2>
            ${historyListHtml()}
            ${pager}
        </section>`;
}

function historyListHtml() {
    const items = state.history;
    const formatter = new Intl.DateTimeFormat(document.documentElement.lang || undefined, {
        dateStyle: "short",
        timeStyle: "short",
    });

    return items.length === 0
        ? `<p class="text-xs text-slate-600 dark:text-slate-300">${t("history_empty")}</p>`
        : `<ol class="divide-y divide-slate-100 dark:divide-slate-800 text-xs">
            ${items.map((h) => `
                <li class="py-2 flex flex-wrap items-center justify-between gap-2">
                    <span class="tabular-nums">
                        <span class="font-semibold">${esc(h.currency_code ?? "")}</span>
                        ${h.old_rate === null
                            ? `<span class="text-slate-600 dark:text-slate-300">${t("first_rate")}</span>`
                            : `<span class="text-slate-600 dark:text-slate-300 line-through">${esc(groupDigits(trimRate(h.old_rate)))}</span>`}
                        → <span class="font-bold">${esc(groupDigits(trimRate(h.new_rate)))}</span>
                        ${changeBadge(h.old_rate, h.new_rate)}
                    </span>
                    <span class="text-slate-600 dark:text-slate-300">
                        ${h.changed_at ? `<time datetime="${esc(h.changed_at)}">${esc(formatter.format(new Date(h.changed_at)))}</time>` : ""}
                        ${h.changed_by ? ` · ${t("by")} ${esc(h.changed_by)}` : ""}
                    </span>
                </li>`).join("")}
           </ol>`;
}

function bindHistoryPager() {
    dialog().querySelector(`#${DIALOG_ID}-history-section`)?.addEventListener("click", (event) => {
        const button = event.target.closest("button[data-history-page]");
        if (!button || button.disabled) return;

        const page = Number(button.dataset.historyPage);
        goToHistoryPage(page, page > Number(state.historyMeta?.current_page ?? 1));
    });
}

/**
 * Load one page and re-render only the history section: the rate inputs (and what the admin typed)
 * are left untouched. Focus stays on the pager, moving to the other button when the clicked one
 * becomes disabled (first or last page), so keyboard users are not dropped to the document.
 */
async function goToHistoryPage(page, forward) {
    if (state.historyLoading || !(page >= 1)) return;

    const section = () => dialog().querySelector(`#${DIALOG_ID}-history-section`);
    state.historyLoading = true;
    section()?.setAttribute("aria-busy", "true");

    try {
        const result = await OperationsAPI.getRateHistory(page);
        setHistory(result.data);
    } catch (e) {
        OperationsUI.toast(e?.message || t("load_failed"), "error");
    } finally {
        state.historyLoading = false;
    }

    const current = section();
    if (!current) return;

    current.outerHTML = historyHtml();
    bindHistoryPager();

    const [prev, next] = section()?.querySelectorAll("button[data-history-page]") ?? [];
    const target = forward ? (next?.disabled ? prev : next) : (prev?.disabled ? next : prev);
    target?.focus();
}

/** Display-only percentage between two stored rates. */
function changeBadge(oldRate, newRate) {
    const before = Number(oldRate);
    const after = Number(newRate);
    if (!oldRate || !(before > 0) || !(after > 0)) return "";

    const pct = ((after - before) / before) * 100;
    const tone = pct > 0 ? "text-rose-600" : pct < 0 ? "text-emerald-600" : "text-slate-600 dark:text-slate-300";

    return `<span class="${tone}">(${pct > 0 ? "+" : ""}${pct.toFixed(2)}%)</span>`;
}

async function onSubmit(event) {
    event.preventDefault();
    if (state.saving) return;

    const el = dialog();
    const inputs = [...el.querySelectorAll("input[data-currency-id]")];
    const changed = inputs.filter((input) => {
        const value = input.value.trim();

        return value !== "" && Number(value) !== Number(input.dataset.current);
    });

    // Keep what the admin typed across re-renders.
    const typed = Object.fromEntries(inputs.map((i) => [i.dataset.currencyId, i.value.trim()]));

    if (changed.length === 0) {
        OperationsUI.toast(t("no_changes"), "info");
        el.close();
        return;
    }

    state.saving = true;
    state.error = null;
    state.fieldErrors = {};
    render();
    restoreTyped(typed);

    let snapshot = null;

    for (const input of changed) {
        const currencyId = input.dataset.currencyId;
        try {
            const result = await OperationsAPI.updateExchangeRate(currencyId, {
                rate: typed[currencyId],
                expected_rate: input.dataset.current,
            });
            snapshot = result.data;
        } catch (e) {
            state.saving = false;
            if (e.status === 409) {
                // Show the rate the other admin saved; the admin decides again.
                const reloaded = await reloadRates();
                state.fieldErrors[currencyId] = t("conflict");
                delete typed[currencyId];
                // The reloaded rates are newer than a snapshot from an earlier save in this loop:
                // broadcasting that snapshot would put the conflicting rate back to its old value.
                if (reloaded) broadcast(state.config);
                else if (snapshot) broadcast(snapshot);
            } else {
                state.fieldErrors[currencyId] = rateError(e);
                if (snapshot) broadcast(snapshot);
            }
            render();
            restoreTyped(typed);
            return;
        }
    }

    state.saving = false;
    broadcast(snapshot);
    OperationsUI.toast(t("saved"), "success");
    el.close();
}

function rateError(e) {
    const fields = e?.errors && typeof e.errors === "object"
        ? Object.values(e.errors).flat().filter((v) => typeof v === "string")
        : [];

    return fields[0] || e?.message || t("load_failed");
}

function restoreTyped(typed) {
    for (const input of dialog().querySelectorAll("input[data-currency-id]")) {
        const value = typed[input.dataset.currencyId];
        if (value !== undefined) input.value = value;
    }
}

async function reloadRates() {
    try {
        const [rates, history] = await Promise.all([OperationsAPI.getPaymentRates(), OperationsAPI.getRateHistory()]);
        state.config = rates.data;
        setHistory(history.data);

        return true;
    } catch {
        // Keep the previous values; the server still guards the next save.
        return false;
    }
}

/** Push the fresh rates to everything on the page that shows or uses them. */
function broadcast(snapshot) {
    state.config = snapshot;
    if (Array.isArray(snapshot.recent_changes)) setHistory(snapshot);

    for (const fresh of snapshot.currencies ?? []) {
        const known = (window.OperationsCurrencies || []).find((c) => Number(c.id) === Number(fresh.id));
        if (known) known.exchange_rate = Number(fresh.rate);
    }

    const callback = state.onUpdated;
    document.dispatchEvent(new CustomEvent("operations:rates-updated", { detail: snapshot }));
    callback?.(snapshot);
}

window.openRateModal = openRateModal;
