// filePath: /home/lenovo/work/projects/the_pilates_studio_sy/public/js/operations/modules/store.js
import { updateGlobalStats } from "./tabs.js";
import { PRIMARY, emptyHtml, esc, failedHtml, pagedList, translator } from "./shared/records.js";
import { clientSource, lookupHtml, wireLookup } from "./shared/lookup.js";
import { SplitPayment, loadPaymentConfig, paymentErrorMessage, RATE_STALE_CODE } from "./split-payment.js";

const t = translator("store");

// Active quick-sale split-payment editor (null if the rates could not be loaded).
let saleSplit = null;

let storeList = null;

/** Loads the items again when the store is on the screen. */
export const renderStore = (page) => storeList?.(page);

export function initStoreTab() {
    const list = document.getElementById("store-grid");
    if (!list) return;

    OperationsUI.renderStoreShimmer();
    storeList = pagedList({
        list,
        search: document.getElementById("store-search"),
        summary: document.getElementById("store-summary"),
        pager: document.getElementById("store-pages"),
        load: (params) => OperationsAPI.getStoreItems(params),
        draw: (items, result) => {
            // Quick Sale opens with what the card shows.
            window.OperationsStoreItems = items;
            list.innerHTML = items.length
                ? items.map(itemCard).join("")
                : `<div class="col-span-full">${emptyHtml(t(result.meta.pagination.total || document.getElementById("store-search").value.trim() ? "no_items_match" : "no_merchandise"))}</div>`;
        },
        failed: (error) => {
            list.innerHTML = `<div class="col-span-full">${failedHtml(error, t("load_failed"))}</div>`;
        },
    });
    storeList(1);
}

function itemCard(item) {
    const stock = Number(item.stock_quantity);
    const price = OperationsUI.formatCurrency(OperationsUI.computeAmountFromBase(item.base_price, window.OperationsCurrencies?.[0]?.id));

    return `
        <article class="glass-card flex flex-col gap-4 rounded-2xl p-5">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-sm font-semibold text-primary-700 dark:text-primary-300"><bdi>${esc(item.category || t("product_fallback"))}</bdi></p>
                    <h3 class="text-lg font-bold break-words"><bdi>${esc(item.name)}</bdi></h3>
                </div>
                <p class="shrink-0 text-lg font-bold tabular-nums"><bdi>${item.base_price == null ? esc(t("no_price")) : esc(price)}</bdi></p>
            </div>
            <p class="flex items-center justify-between text-sm text-slate-600 dark:text-slate-300">${esc(t("in_stock_prefix"))}
                <span class="font-bold tabular-nums ${stock <= 5 ? "text-amber-700 dark:text-amber-300" : ""}">${stock}</span></p>
            <button type="button" onclick="window.showQuickSale(${Number(item.id)})" aria-label="${esc(`${t(stock <= 0 ? "out_of_stock" : "quick_sale")}: ${item.name}`)}"
                class="${PRIMARY} mt-auto w-full disabled:cursor-not-allowed" ${stock <= 0 || item.base_price == null ? "disabled" : ""}>${esc(t(stock <= 0 ? "out_of_stock" : "quick_sale"))}</button>
        </article>`;
}

function getStoreItemById(itemId) {
    return (
        (window.OperationsStoreItems || []).find(
            (item) => item.id === Number(itemId),
        ) || null
    );
}

function renderSalePreview(item, quantity, currencyId) {
    const unitPrice = OperationsUI.computeAmountFromBase(item.base_price, currencyId);
    const totalPrice = unitPrice * quantity;
    const currencyLabel = currencyId
        ? OperationsUI.formatCurrency(unitPrice, currencyId)
        : OperationsUI.formatCurrency(unitPrice);
    const totalLabel = currencyId
        ? OperationsUI.formatCurrency(totalPrice, currencyId)
        : OperationsUI.formatCurrency(totalPrice);

    return `
        <div class="rounded-2xl border border-slate-200 dark:border-slate-800 p-4 bg-slate-50 dark:bg-slate-900">
            <div class="flex justify-between items-center mb-3">
                <span class="text-sm font-medium text-slate-500">${window.__('operations_ui.store.price_per_unit')}</span>
                <span class="font-bold">${currencyLabel}</span>
            </div>
            <div class="flex justify-between items-center">
                <span class="text-sm font-medium text-slate-500">${window.__('operations_ui.store.quantity_label')}</span>
                <span class="font-bold">${quantity}</span>
            </div>
            <div class="border-t border-slate-200 dark:border-slate-800 mt-4 pt-4 flex justify-between items-center">
                <span class="text-sm font-medium text-slate-500">${window.__('operations_ui.store.total_label')}</span>
                <span class="text-xl font-black text-slate-900 dark:text-white">${totalLabel}</span>
            </div>
        </div>`;
}

export async function showQuickSale(itemId) {
    const item = getStoreItemById(itemId);
    if (!item) {
        OperationsUI.toast(
            window.__('operations_ui.store.item_not_found'),
            "error",
        );
        return;
    }

    saleSplit?.destroy();
    saleSplit = null;
    try {
        const config = await loadPaymentConfig();
        saleSplit = new SplitPayment(config, {
            purpose: "merchandise",
            params: () => ({
                merchandise_id: Number(document.getElementById("sale-merchandise-id")?.value),
                quantity: Math.max(1, parseInt(document.getElementById("sale-quantity")?.value || "1", 10) || 1),
            }),
            targetName: window.__("operations_ui.split_payment.total"),
            onChange: () => updateSaleSubmit(),
        });
    } catch (e) {
        console.warn("Payment config unavailable", e);
    }

    const existingTab = () => `
        <div id="existing-customer-form" class="space-y-4">
            <div class="space-y-2">
                <label for="sale-customer-search" class="text-sm font-bold text-slate-600 dark:text-slate-400">${esc(t("select_customer"))}</label>
                ${lookupHtml({ id: "sale-customer-search", hiddenAttributes: 'id="sale-customer-id"', placeholder: t("customer_search_placeholder") })}
            </div>
        </div>`;

    const walkInTab = () => `
        <div id="walkin-customer-form" class="space-y-4 hidden">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="space-y-1">
                    <label for="walkin-fullname" class="text-xs font-bold text-slate-500 uppercase">${window.__('operations_ui.store.full_name_label')} <span class="text-rose-600 dark:text-rose-400">*</span></label>
                    <input type="text" id="walkin-fullname" placeholder="${window.__('operations_ui.store.full_name_placeholder')}"
                        class="w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 rounded-xl border-transparent focus:ring-2 focus:ring-primary-500 outline-none">
                </div>
                <div class="space-y-1">
                    <label for="walkin-phone" class="text-xs font-bold text-slate-500 uppercase">${esc(window.__("operations_ui.clients.field_phone"))} <span class="text-rose-600 dark:text-rose-400">*</span></label>
                    <input type="tel" dir="ltr" id="walkin-phone" autocomplete="off"
                        class="w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 rounded-xl border-transparent focus:ring-2 focus:ring-primary-500 outline-none">
                </div>
            </div>
            <div class="space-y-1">
                <label for="walkin-email" class="text-xs font-bold text-slate-500 uppercase">${window.__('operations_ui.store.email_label')} <span class="text-slate-600 dark:text-slate-300">${window.__('operations_ui.store.email_optional')}</span></label>
                <input type="email" id="walkin-email" placeholder="jane@example.com"
                    class="w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 rounded-xl border-transparent focus:ring-2 focus:ring-primary-500 outline-none">
            </div>
        </div>`;

    const defaultCurrencyId = window.OperationsCurrencies?.[0]?.id || null;
    const currentQuantity = 1;
    const currentCurrencyId = defaultCurrencyId;

    const content = `
        <div class="space-y-6">
            <input type="hidden" id="sale-merchandise-id" value="${itemId}">

            <!-- Customer mode toggle -->
            <div class="flex rounded-xl overflow-hidden border border-slate-200 dark:border-slate-700 text-sm font-bold">
                <button type="button" id="btn-existing" aria-pressed="true" onclick="window.toggleSaleMode('existing')"
                    class="flex-1 py-2.5 bg-primary-600 text-white transition-colors">
                    ${window.__('operations_ui.store.existing_client')}
                </button>
                <button type="button" id="btn-walkin" aria-pressed="false" onclick="window.toggleSaleMode('walkin')"
                    class="flex-1 py-2.5 bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 transition-colors">
                    ${window.__('operations_ui.store.walkin_label')}
                </button>
            </div>

            ${existingTab()}
            ${walkInTab()}

            <!-- Quantity & Currency -->
            <div class="grid ${saleSplit ? "grid-cols-1" : "grid-cols-2"} gap-4">
                <div class="space-y-2 ${saleSplit ? "hidden" : ""}">
                    <label for="sale-currency-id" class="text-sm font-bold text-slate-600 dark:text-slate-400">${window.__('operations_ui.store.currency_label')}</label>
                    <select id="sale-currency-id" class="w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 rounded-xl border-transparent focus:ring-2 focus:ring-primary-500 outline-none">
                        ${(window.OperationsCurrencies || [])
                            .map(
                                (c) =>
                                    `<option value="${c.id}" ${c.id === defaultCurrencyId ? "selected" : ""}>${esc(OperationsUI.currencyLabel(c))}</option>`,
                            )
                            .join("")}
                    </select>
                </div>
                <div class="space-y-2">
                    <label for="sale-quantity" class="text-sm font-bold text-slate-600 dark:text-slate-400">${window.__('operations_ui.store.quantity_label')}</label>
                    <input type="number" id="sale-quantity" value="1" min="1" step="1"
                        class="w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 rounded-xl border-transparent focus:ring-2 focus:ring-primary-500 outline-none">
                </div>
            </div>

            <div id="sale-preview-container">
                ${saleSplit ? saleSplit.html() : renderSalePreview(item, currentQuantity, currentCurrencyId)}
            </div>
            <p id="sale-split-error" role="alert" class="hidden text-sm font-medium text-rose-600 rounded-xl bg-rose-50 dark:bg-rose-900/20 px-4 py-3"></p>

            <button id="sale-submit-btn" onclick="window.submitQuickSale()"
                class="w-full bg-primary-600 text-white py-4 rounded-xl font-bold text-lg hover:shadow-lg hover:scale-[1.01] transition-all btn-single-action">
                ${window.__('operations_ui.store.confirm_purchase')}
            </button>
        </div>`;

    OperationsUI.openModal(`${window.__('operations_ui.store.sale_prefix')}${item.name}`, content);

    const quantityInput = document.getElementById("sale-quantity");
    const currencySelect = document.getElementById("sale-currency-id");

    const refreshPreview = () => {
        const quantity = Math.max(1, parseInt(quantityInput?.value || "1", 10));
        const currencyId = parseInt(
            currencySelect?.value || defaultCurrencyId,
            10,
        );
        if (saleSplit) {
            saleSplit.schedulePreview();

            return;
        }
        const previewContainer = document.getElementById(
            "sale-preview-container",
        );
        if (previewContainer) {
            previewContainer.innerHTML = renderSalePreview(
                item,
                quantity,
                currencyId,
            );
        }
    };

    quantityInput?.addEventListener("input", refreshPreview);
    currencySelect?.addEventListener("change", refreshPreview);

    if (saleSplit) {
        saleSplit.mount();
        updateSaleSubmit();
    } else {
        refreshPreview();
    }

    wireLookup(document.querySelector("#existing-customer-form [data-lookup]"), clientSource());
}

function updateSaleSubmit() {
    const btn = document.getElementById("sale-submit-btn");
    if (btn && saleSplit) btn.disabled = !saleSplit.isValid();
}

function showSaleSplitError(message) {
    const el = document.getElementById("sale-split-error");
    if (!el) return;
    el.textContent = message ?? "";
    el.classList.toggle("hidden", !message);
}

export function toggleSaleMode(mode) {
    const isExisting = mode === "existing";
    document
        .getElementById("existing-customer-form")
        .classList.toggle("hidden", !isExisting);
    document
        .getElementById("walkin-customer-form")
        .classList.toggle("hidden", isExisting);

    document.getElementById("btn-existing").setAttribute("aria-pressed", String(isExisting));
    document.getElementById("btn-walkin").setAttribute("aria-pressed", String(!isExisting));
    document.getElementById("btn-existing").className =
        `flex-1 py-2.5 transition-colors font-bold text-sm ${isExisting ? "bg-primary-600 text-white" : "bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300"}`;
    document.getElementById("btn-walkin").className =
        `flex-1 py-2.5 transition-colors font-bold text-sm ${!isExisting ? "bg-primary-600 text-white" : "bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300"}`;
}

export async function submitQuickSale() {
    const btn = document.getElementById("sale-submit-btn");
    const merchandiseId = document.getElementById("sale-merchandise-id").value;
    const quantityInput = document.getElementById("sale-quantity");
    const quantity = parseInt(quantityInput?.value || "0", 10);
    const currencyId = document.getElementById("sale-currency-id")?.value;
    const split = saleSplit;
    const isWalkIn = !document
        .getElementById("walkin-customer-form")
        .classList.contains("hidden");

    try {
        if (!split && !currencyId) {
            OperationsUI.toast(window.__('operations_ui.store.select_currency'), "warning");
            return;
        }

        if (split && !split.isValid()) {
            showSaleSplitError(window.__("operations_ui.split_payment.fix_before_submit"));
            return;
        }
        showSaleSplitError("");
        const payment = split ? { ...split.payload(), idempotencyKey: split.idempotencyKey } : null;

        if (!Number.isInteger(quantity) || quantity < 1) {
            OperationsUI.toast(
                window.__('operations_ui.store.quantity_invalid'),
                "warning",
            );
            return;
        }

        if (isWalkIn) {
            const fullname = document
                .getElementById("walkin-fullname")
                .value.trim();
            const phone = document.getElementById("walkin-phone").value.trim();
            const email =
                document.getElementById("walkin-email").value.trim() || null;

            if (!fullname || !phone) {
                OperationsUI.toast(
                    window.__('operations_ui.store.walkin_required_fields'),
                    "warning",
                );
                return;
            }

            await OperationsAPI.storeWalkInOrder(
                merchandiseId,
                quantity,
                currencyId,
                fullname,
                phone,
                email,
                payment,
            );
        } else {
            const customerId = document.getElementById(
                "sale-customer-id",
            ).value;
            if (!customerId) {
                OperationsUI.toast(window.__('operations_ui.store.select_customer_required'), "warning");
                return;
            }
            await OperationsAPI.placeOrder(
                customerId,
                merchandiseId,
                quantity,
                currencyId,
                null,
                payment,
            );
        }

        split?.destroy();
        saleSplit = null;
        OperationsUI.toast(window.__('operations_ui.store.sale_success'), "success");
        OperationsUI.closeModal();
        renderStore();
        updateGlobalStats();
    } catch (err) {
        console.error("Quick sale failed:", err);
        if (saleSplit && err.code === RATE_STALE_CODE) {
            await saleSplit.refreshRates().catch(() => {});
        }
        const message = saleSplit ? paymentErrorMessage(err) : err.message;
        showSaleSplitError(saleSplit ? message : "");
        OperationsUI.toast(message, "error");
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.textContent = window.__('operations_ui.store.confirm_purchase');
        }
    }
}

window.renderStore = renderStore;
window.showQuickSale = showQuickSale;
window.toggleSaleMode = toggleSaleMode;
window.submitQuickSale = submitQuickSale;
