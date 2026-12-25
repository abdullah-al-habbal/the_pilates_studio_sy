// public/js/operations/modules/client-order.js
//
// "Quick Order" opened from the client details modal. The customer is fixed, so the flow is
// client-first: pick an item, set quantity/currency, confirm. One item per order, paid in full
// immediately (the server computes the total) — same rules as the Store tab's Quick Sale.
import { showClientDetails } from "./clients.js";
import { updateGlobalStats } from "./tabs.js";
import { emptyHtml, esc, failedHtml, pagedList } from "./shared/records.js";
import { SplitPayment, loadPaymentConfig, paymentErrorMessage, RATE_STALE_CODE } from "./split-payment.js";

const state = {
    userId: null,
    userName: "",
    items: [],
    selected: null,
    submitting: false,
    split: null,
};

const INPUT_CLS =
    "w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 rounded-xl border-transparent focus:ring-2 focus:ring-primary-500 outline-none";

const t = (key) => window.__(`operations_ui.store.${key}`);

function modalTitle() {
    return t("quick_order_title");
}

function defaultCurrencyId() {
    // Same default the Store tab's Quick Sale uses.
    return window.OperationsCurrencies?.[0]?.id ?? null;
}

function unitPrice(item, currencyId) {
    if (item.base_price == null) return null;
    return OperationsUI.computeAmountFromBase(item.base_price, currencyId);
}

function header() {
    return `
        <div class="flex items-center justify-between gap-3 flex-wrap">
            <p class="text-sm text-slate-500">
                ${esc(t("quick_order_for"))} <strong class="text-slate-800 dark:text-slate-100">${esc(state.userName)}</strong>
            </p>
            <button onclick="window.backToClientFromOrder()"
                    class="min-h-9 text-sm font-bold text-primary-600 dark:text-primary-300 hover:underline">${esc(t("back_to_client"))}</button>
        </div>`;
}

export function showClientOrder(userId, fullname = "") {
    Object.assign(state, { userId: Number(userId), userName: fullname, items: [], selected: null, submitting: false });
    renderPicker();
}

function renderPicker() {
    OperationsUI.openModal(
        modalTitle(),
        `
        <div class="space-y-5">
            ${header()}
            <input type="search" id="qo-search" autocomplete="off" maxlength="100" dir="auto" aria-label="${esc(t("search_items_placeholder"))}"
                   placeholder="${esc(t("search_items_placeholder"))}" class="${INPUT_CLS}">
            <div id="qo-items" class="space-y-2 aria-busy:opacity-60"><p class="py-8 text-center">${esc(t("loading"))}</p></div>
            <nav id="qo-pages" aria-label="${esc(window.__("operations_ui.records.pages"))}" class="flex flex-wrap items-center justify-center gap-3"></nav>
        </div>`,
    );

    const list = document.getElementById("qo-items");
    const search = document.getElementById("qo-search");
    // Always asked from the server: stock changes with every sale.
    pagedList({
        list,
        search,
        pager: document.getElementById("qo-pages"),
        size: 10,
        sizes: [],
        load: (params) => OperationsAPI.getStoreItems(params),
        draw: (items) => {
            state.items = items;
            list.innerHTML = items.length ? items.map(itemButton).join("") : emptyHtml(t(search.value.trim() ? "no_items_match" : "no_merchandise"));
        },
        failed: (error) => {
            list.innerHTML = failedHtml(error, t("load_failed"));
        },
    })(1);
    search.focus();
}

function itemButton(item) {
    const currencyId = defaultCurrencyId();
    const price = unitPrice(item, currencyId);
    const outOfStock = Number(item.stock_quantity) <= 0;
    const unavailable = outOfStock || item.base_price == null;

    return `
        <button type="button" ${unavailable ? "disabled" : ""}
                onclick="window.selectQuickOrderItem(${Number(item.id)})"
                class="w-full flex items-center justify-between gap-4 px-4 py-3 rounded-xl border border-slate-300 dark:border-slate-700 text-start transition-colors ${
                    unavailable ? "opacity-60 cursor-not-allowed" : "hover:border-primary-500 hover:bg-primary-50 dark:hover:bg-slate-800"
                }">
            <span class="min-w-0">
                <bdi class="block font-bold break-words">${esc(item.name)}</bdi>
                <span class="block text-sm ${Number(item.stock_quantity) <= 5 ? "text-amber-700 dark:text-amber-300" : "text-slate-600 dark:text-slate-300"}">
                    <bdi>${esc(item.category || t("product_fallback"))}</bdi> &bull;
                    ${outOfStock ? esc(t("out_of_stock")) : `${esc(t("stock_label"))}: ${Number(item.stock_quantity)}`}
                </span>
            </span>
            <bdi class="font-bold whitespace-nowrap">${price === null ? esc(t("no_price")) : esc(OperationsUI.formatCurrency(price, currencyId))}</bdi>
        </button>`;
}

export function selectQuickOrderItem(itemId) {
    const item = state.items.find((i) => i.id === Number(itemId));
    if (!item) {
        OperationsUI.toast(t("item_not_found"), "error");
        return;
    }
    state.selected = item;
    renderOrderForm();
}

async function renderOrderForm() {
    const item = state.selected;
    const currencyId = defaultCurrencyId();

    state.split?.destroy();
    state.split = null;
    try {
        const config = await loadPaymentConfig();
        state.split = new SplitPayment(config, {
            purpose: "merchandise",
            params: () => ({
                merchandise_id: Number(state.selected?.id),
                quantity: Math.max(1, Number(document.getElementById("qo-quantity")?.value) || 1),
            }),
            targetName: window.__("operations_ui.split_payment.total"),
            onChange: () => refreshButton(),
        });
    } catch (e) {
        console.warn("Payment config unavailable", e);
    }

    OperationsUI.openModal(
        modalTitle(),
        `
        <div class="space-y-6">
            ${header()}

            <div class="flex items-center justify-between gap-3 rounded-2xl border border-slate-200 dark:border-slate-800 px-4 py-3 bg-slate-50 dark:bg-slate-900">
                <div class="min-w-0">
                    <p class="text-[10px] font-black uppercase tracking-widest text-primary-500">${esc(t("selected_item"))}</p>
                    <p class="font-bold truncate">${esc(item.name)}</p>
                    <p class="text-xs text-slate-600 dark:text-slate-300">${esc(t("in_stock_prefix"))} ${Number(item.stock_quantity)}</p>
                </div>
                <button onclick="window.changeQuickOrderItem()"
                        class="min-h-9 text-sm font-bold text-primary-600 dark:text-primary-300 hover:underline">${esc(t("change_item"))}</button>
            </div>

            <div class="grid ${state.split ? "grid-cols-1" : "grid-cols-2"} gap-4">
                <div class="space-y-2 ${state.split ? "hidden" : ""}">
                    <label for="qo-currency" class="text-sm font-bold text-slate-600 dark:text-slate-400">${esc(t("currency_label"))}</label>
                    <select id="qo-currency" class="${INPUT_CLS}">
                        ${(window.OperationsCurrencies || [])
                            .map(
                                (c) =>
                                    `<option value="${Number(c.id)}" ${c.id === currencyId ? "selected" : ""}>${esc(OperationsUI.currencyLabel(c))}</option>`,
                            )
                            .join("")}
                    </select>
                </div>
                <div class="space-y-2">
                    <label for="qo-quantity" class="text-sm font-bold text-slate-600 dark:text-slate-400">${esc(t("quantity_label"))}</label>
                    <input type="number" id="qo-quantity" value="1" min="1" max="${Number(item.stock_quantity)}" step="1" class="${INPUT_CLS}">
                </div>
            </div>

            <div class="space-y-2">
                <label class="text-sm font-bold text-slate-600 dark:text-slate-400" for="qo-ordered-at">${esc(t("purchase_date_label"))}</label>
                <input type="datetime-local" id="qo-ordered-at" max="${esc(nowLocalValue())}" class="${INPUT_CLS}">
                <p class="text-xs text-slate-600 dark:text-slate-300">${esc(t("purchase_date_hint"))}</p>
            </div>

            <p id="qo-error" role="alert" class="hidden text-sm font-medium text-rose-600 rounded-xl bg-rose-50 dark:bg-rose-900/20 px-4 py-3"></p>

            <div id="qo-preview">${state.split ? state.split.html() : ""}</div>

            <p class="text-xs text-slate-600 dark:text-slate-300">${esc(t("pay_note"))}</p>

            <button id="qo-submit" onclick="window.submitQuickOrder()"
                    class="w-full bg-primary-600 text-white py-4 rounded-xl font-bold text-lg hover:shadow-lg hover:scale-[1.01] transition-all disabled:opacity-60 disabled:cursor-not-allowed">
                ${esc(t("pay_now"))}
            </button>
        </div>`,
    );

    const qty = document.getElementById("qo-quantity");
    const cur = document.getElementById("qo-currency");
    qty?.addEventListener("input", refreshPreview);
    cur?.addEventListener("change", refreshPreview);
    document.getElementById("qo-ordered-at")?.addEventListener("input", refreshPreview);
    if (state.split) state.split.mount();
    refreshPreview();
}

function refreshButton() {
    const btn = document.getElementById("qo-submit");
    if (btn && !state.submitting) btn.disabled = Boolean(validate(readForm())) || (state.split ? !state.split.isValid() : false);
}

/** Current local time as a datetime-local value (YYYY-MM-DDTHH:mm). */
function nowLocalValue() {
    const d = new Date();
    d.setMinutes(d.getMinutes() - d.getTimezoneOffset());
    return d.toISOString().slice(0, 16);
}

function readForm() {
    const quantity = Number(document.getElementById("qo-quantity")?.value);
    const currencyId = state.split ? 0 : Number(document.getElementById("qo-currency")?.value);
    const orderedAt = document.getElementById("qo-ordered-at")?.value || null;
    return { quantity, currencyId, orderedAt };
}

function showError(message) {
    const el = document.getElementById("qo-error");
    if (!el) return;
    el.textContent = message ?? "";
    el.classList.toggle("hidden", !message);
}

/** Returns an error message, or null when the form can be submitted. */
function validate({ quantity, currencyId, orderedAt }) {
    const item = state.selected;
    if (!item) return t("select_item_required");
    if (!state.split && !currencyId) return t("select_currency");
    if (!Number.isInteger(quantity) || quantity < 1) return t("quantity_invalid");
    if (orderedAt && orderedAt > nowLocalValue()) return t("purchase_date_future");
    if (quantity > Number(item.stock_quantity)) {
        return t("insufficient_stock").replace(":stock", Number(item.stock_quantity));
    }
    return null;
}

function refreshPreview() {
    const item = state.selected;
    const box = document.getElementById("qo-preview");
    const btn = document.getElementById("qo-submit");
    if (!item || !box) return;

    const form = readForm();
    const error = validate(form);
    showError(error);

    if (state.split) {
        // The payment-lines editor owns the amount display (server-calculated); only re-check totals.
        state.split.schedulePreview();
        if (btn && !state.submitting) btn.disabled = true;

        return;
    }

    if (btn && !state.submitting) btn.disabled = Boolean(error);

    const quantity = Number.isInteger(form.quantity) && form.quantity > 0 ? form.quantity : 1;
    const unit = unitPrice(item, form.currencyId) ?? 0;
    const fmt = (n) => esc(OperationsUI.formatCurrency(n, form.currencyId));

    box.innerHTML = `
        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 p-4 bg-slate-50 dark:bg-slate-900">
            <div class="flex justify-between items-center mb-3">
                <span class="text-sm font-medium text-slate-500">${esc(t("price_per_unit"))}</span>
                <span class="font-bold">${fmt(unit)}</span>
            </div>
            <div class="flex justify-between items-center">
                <span class="text-sm font-medium text-slate-500">${esc(t("quantity_label"))}</span>
                <span class="font-bold">${quantity}</span>
            </div>
            <div class="border-t border-slate-200 dark:border-slate-800 mt-4 pt-4 flex justify-between items-center">
                <span class="text-sm font-medium text-slate-500">${esc(t("total_label"))}</span>
                <span class="text-xl font-black">${fmt(unit * quantity)}</span>
            </div>
        </div>`;
}

export function changeQuickOrderItem() {
    state.selected = null;
    renderPicker();
}

export function backToClientFromOrder() {
    return showClientDetails(state.userId);
}

/** Server-side field errors (422) → one readable line; falls back to the response message. */
function describeError(e) {
    if (e?.errors) {
        const first = Object.values(e.errors).flat()[0];
        if (first) return String(first);
    }
    return e?.message || t("order_failed");
}

export async function submitQuickOrder() {
    if (state.submitting) return;

    const form = readForm();
    const error = validate(form);
    if (error) {
        showError(error);
        return;
    }

    if (state.split && !state.split.isValid()) {
        showError(window.__("operations_ui.split_payment.fix_before_submit"));
        return;
    }

    const btn = document.getElementById("qo-submit");
    const label = btn?.textContent;
    state.submitting = true;
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = `<span class="btn-spinner"></span>${esc(label?.trim())}`;
    }

    try {
        const split = state.split;
        await OperationsAPI.placeOrder(
            state.userId, state.selected.id, form.quantity, form.currencyId, form.orderedAt,
            split ? { ...split.payload(), idempotencyKey: split.idempotencyKey } : null,
        );
        split?.destroy();
        state.split = null;

        OperationsUI.toast(t("sale_success"), "success");
        updateGlobalStats();
        window.renderStore?.();
        state.submitting = false;
        await showClientDetails(state.userId);
    } catch (e) {
        console.error("Quick order failed:", e);
        state.submitting = false;
        if (state.split && e?.code === RATE_STALE_CODE) {
            await state.split.refreshRates().catch(() => {});
        }
        const message = state.split ? paymentErrorMessage(e) : describeError(e);
        showError(message);
        OperationsUI.toast(message, "error");
        if (btn) {
            btn.textContent = label?.trim() ?? "";
            btn.disabled = false;
        }
        // Stock may have changed under us; refresh it so the next attempt validates correctly.
        if (e?.status === 422) refreshStockSilently();
    }
}

async function refreshStockSilently() {
    try {
        const { id, name } = state.selected;
        const { data } = await OperationsAPI.getStoreItems({ search: String(name).slice(0, 100), per_page: 100 });
        const current = data.find((item) => item.id === id);
        if (!current || state.selected?.id !== id) return;
        state.selected = current;
        const quantity = document.getElementById("qo-quantity");
        if (quantity) quantity.max = String(current.stock_quantity);
    } catch {
        /* keep the stock that was shown; the server checks it again on every order */
    }
}

window.showClientOrder = showClientOrder;
window.selectQuickOrderItem = selectQuickOrderItem;
window.changeQuickOrderItem = changeQuickOrderItem;
window.backToClientFromOrder = backToClientFromOrder;
window.submitQuickOrder = submitQuickOrder;
