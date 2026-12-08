// filePath: /home/lenovo/work/projects/the_pilates_studio_sy/public/js/operations/modules/store.js
import { updateGlobalStats } from "./tabs.js";
import { SplitPayment, loadPaymentConfig, paymentErrorMessage, RATE_STALE_CODE } from "./split-payment.js";

// Active quick-sale split-payment editor (null while the server runs single-currency mode).
let saleSplit = null;

const saleClientPicker = {
    users: [],
    nextCursor: null,
    hasMore: true,
    isLoading: false,
    query: '',
    searchTimeout: null,
    isFocused: false,
    blurTimer: null,
    selected: null,
    error: null,
};
const SALE_CLIENT_PAGE_SIZE = 10;

export function initStoreTab() {
    renderStore();
}

export async function renderStore() {
    OperationsUI.renderStoreShimmer();

    try {
        const result = await OperationsAPI.getStoreItems();
        window.OperationsStoreItems = result.data || [];

        if (!result.data || result.data.length === 0) {
            window.OperationsStoreItems = [];
            document.getElementById("store-grid").innerHTML = `
                <div class="col-span-full py-12 text-center text-slate-400">
                    ${window.__('operations_ui.store.no_merchandise')}
                </div>`;
            return;
        }

        document.getElementById("store-grid").innerHTML = result.data
            .map(
                (item) => `
            <div class="glass-card rounded-2xl p-6 space-y-4 hover:shadow-xl transition-all border-b-4 ${item.stock_quantity > 5 ? "border-primary-500" : "border-amber-500"}">
                <div class="flex justify-between items-start">
                    <div>
                        <span class="text-[10px] font-black uppercase tracking-widest text-primary-500">
                            ${item.category || window.__('operations_ui.store.product_fallback')}
                        </span>
                        <h4 class="text-xl font-bold">${item.name}</h4>
                    </div>
                    <div class="text-right">
                        <span class="text-xl font-black">${OperationsUI.formatCurrency(OperationsUI.computeAmountFromBase(item.base_price, window.OperationsCurrencies?.[0]?.id))}</span>
                    </div>
                </div>
                <div class="flex justify-between items-center text-sm">
                    <span class="text-slate-500">${window.__('operations_ui.store.in_stock_prefix')}</span>
                    <span class="font-bold ${item.stock_quantity <= 5 ? "text-amber-500" : ""}">
                        ${item.stock_quantity}
                    </span>
                </div>
                <button
                    onclick="window.showQuickSale(${item.id})"
                    class="w-full bg-slate-900 dark:bg-white dark:text-slate-900 text-white py-3 rounded-xl font-bold text-sm hover:scale-[1.02] transition-all disabled:opacity-50 disabled:cursor-not-allowed disabled:hover:scale-100 btn-single-action"
                    ${item.stock_quantity <= 0 ? "disabled" : ""}>
                    ${item.stock_quantity <= 0 ? window.__('operations_ui.store.out_of_stock') : window.__('operations_ui.store.quick_sale')}
                </button>
            </div>`,
            )
            .join("");
    } catch (e) {
        console.error("Failed to load store:", e);
        document.getElementById("store-grid").innerHTML = `
            <div class="col-span-full py-12 text-center space-y-3">
                <p class="text-rose-500 font-bold">${window.__('operations_ui.store.load_failed')}</p>
                <p class="text-sm text-slate-400">${e.message}</p>
                <button onclick="window.renderStore()" class="text-xs text-primary-600 underline">${window.__('operations_ui.clients.try_again')}</button>
            </div>`;
        OperationsUI.toast(window.__('operations_ui.store.load_store_failed'), "error");
    }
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
        if (config.split_enabled) {
            saleSplit = new SplitPayment(config, {
                purpose: "merchandise",
                params: () => ({
                    merchandise_id: Number(document.getElementById("sale-merchandise-id")?.value),
                    quantity: Math.max(1, parseInt(document.getElementById("sale-quantity")?.value || "1", 10) || 1),
                }),
                targetName: window.__("operations_ui.split_payment.total"),
                onChange: () => updateSaleSubmit(),
            });
        }
    } catch (e) {
        console.warn("Payment config unavailable", e);
    }

    const existingTab = () => `
        <div id="existing-customer-form" class="space-y-4">
            <div class="space-y-2">
                <label class="text-sm font-bold text-slate-600 dark:text-slate-400">${window.__('operations_ui.store.select_customer')}</label>
                <input type="hidden" id="sale-customer-id" value="">
                <div class="relative">
                    <input type="text" id="sale-customer-search" placeholder="${window.__('operations_ui.store.customer_search_placeholder')}"
                           autocomplete="off"
                           class="w-full pl-10 pr-4 py-3 bg-slate-50 dark:bg-slate-800 rounded-xl border-transparent focus:ring-2 focus:ring-primary-500 outline-none">
                    <svg class="w-4 h-4 absolute left-3 top-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>
                <div id="sale-customer-results"
                     class="hidden max-h-56 overflow-y-auto rounded-xl border border-slate-200 dark:border-slate-700 
                            bg-white dark:bg-slate-900 shadow-sm divide-y divide-slate-100 dark:divide-slate-800">
                </div>
                <div id="sale-customer-chip" class="hidden"></div>
            </div>
        </div>`;

    const walkInTab = () => `
        <div id="walkin-customer-form" class="space-y-4 hidden">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="space-y-1">
                    <label class="text-xs font-bold text-slate-500 uppercase">${window.__('operations_ui.store.full_name_label')} <span class="text-rose-500">*</span></label>
                    <input type="text" id="walkin-fullname" placeholder="${window.__('operations_ui.store.full_name_placeholder')}"
                        class="w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 rounded-xl border-transparent focus:ring-2 focus:ring-primary-500 outline-none">
                </div>
                <div class="space-y-1">
                    <label class="text-xs font-bold text-slate-500 uppercase">Phone <span class="text-rose-500">*</span></label>
                    <input type="text" id="walkin-phone" placeholder="+971..."
                        class="w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 rounded-xl border-transparent focus:ring-2 focus:ring-primary-500 outline-none">
                </div>
            </div>
            <div class="space-y-1">
                <label class="text-xs font-bold text-slate-500 uppercase">${window.__('operations_ui.store.email_label')} <span class="text-slate-400">${window.__('operations_ui.store.email_optional')}</span></label>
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
                <button id="btn-existing" onclick="window.toggleSaleMode('existing')"
                    class="flex-1 py-2.5 bg-primary-600 text-white transition-colors">
                    ${window.__('operations_ui.store.existing_client')}
                </button>
                <button id="btn-walkin" onclick="window.toggleSaleMode('walkin')"
                    class="flex-1 py-2.5 bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 transition-colors">
                    ${window.__('operations_ui.store.walkin_label')}
                </button>
            </div>

            ${existingTab()}
            ${walkInTab()}

            <!-- Quantity & Currency -->
            <div class="grid ${saleSplit ? "grid-cols-1" : "grid-cols-2"} gap-4">
                <div class="space-y-2 ${saleSplit ? "hidden" : ""}">
                    <label class="text-sm font-bold text-slate-600 dark:text-slate-400">${window.__('operations_ui.store.currency_label')}</label>
                    <select id="sale-currency-id" class="w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 rounded-xl border-transparent focus:ring-2 focus:ring-primary-500 outline-none">
                        ${(window.OperationsCurrencies || [])
                            .map(
                                (c) =>
                                    `<option value="${c.id}" ${c.id === defaultCurrencyId ? "selected" : ""}>${OperationsUI.currencyLabel(c)}</option>`,
                            )
                            .join("")}
                    </select>
                </div>
                <div class="space-y-2">
                    <label class="text-sm font-bold text-slate-600 dark:text-slate-400">${window.__('operations_ui.store.quantity_label')}</label>
                    <input type="number" id="sale-quantity" value="1" min="1" step="1"
                        class="w-full px-4 py-3 bg-slate-50 dark:bg-slate-800 rounded-xl border-transparent focus:ring-2 focus:ring-primary-500 outline-none">
                </div>
            </div>

            <div id="sale-preview-container">
                ${saleSplit ? saleSplit.html() : renderSalePreview(item, currentQuantity, currentCurrencyId)}
            </div>
            <p id="sale-split-error" class="hidden text-sm font-medium text-rose-600 rounded-xl bg-rose-50 dark:bg-rose-900/20 px-4 py-3"></p>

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

    _initSalePicker();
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

function _initSalePicker() {
    Object.assign(saleClientPicker, {
        users: [],
        nextCursor: null,
        hasMore: true,
        isLoading: false,
        query: '',
        selected: null,
        error: null,
    });

    const input = document.getElementById("sale-customer-search");
    const results = document.getElementById("sale-customer-results");
    if (!input || !results) return;

    _renderSaleClientChip();

    input.addEventListener("focus", () => {
        saleClientPicker.isFocused = true;
        clearTimeout(saleClientPicker.blurTimer);
        if (saleClientPicker.users.length > 0 || saleClientPicker.isLoading) {
            _renderSaleClientResults();
            return;
        }
        _resetAndSearch('');
    });

    input.addEventListener("blur", () => {
        saleClientPicker.blurTimer = setTimeout(() => {
            if (saleClientPicker.isFocused) return;
            results.classList.add("hidden");
        }, 200);
    });

    input.addEventListener("input", (e) => {
        clearTimeout(saleClientPicker.searchTimeout);
        saleClientPicker.searchTimeout = setTimeout(() => {
            const query = e.target.value.trim();
            if (query === saleClientPicker.query) return;
            _resetAndSearch(query);
        }, 300);
    });

    results.addEventListener("mouseenter", () => {
        clearTimeout(saleClientPicker.blurTimer);
        saleClientPicker.isFocused = true;
    });
    results.addEventListener("mouseleave", () => {
        saleClientPicker.isFocused = false;
        if (document.activeElement !== input) {
            saleClientPicker.blurTimer = setTimeout(() => {
                if (!saleClientPicker.isFocused) results.classList.add("hidden");
            }, 200);
        }
    });
    results.addEventListener("scroll", () => {
        if (saleClientPicker.isLoading || !saleClientPicker.hasMore) return;
        const { scrollTop, scrollHeight, clientHeight } = results;
        if (scrollTop + clientHeight >= scrollHeight - 40) {
            _loadMoreSaleClients();
        }
    });

    _resetAndSearch('');
}

function _resetAndSearch(query) {
    saleClientPicker.query = query;
    saleClientPicker.users = [];
    saleClientPicker.nextCursor = null;
    saleClientPicker.hasMore = true;
    saleClientPicker.error = null;
    _fetchSaleClients(null);
}

function _loadMoreSaleClients() {
    if (
        saleClientPicker.isLoading ||
        !saleClientPicker.hasMore ||
        !saleClientPicker.nextCursor
    ) return;
    _fetchSaleClients(saleClientPicker.nextCursor);
}

async function _fetchSaleClients(cursor) {
    const results = document.getElementById("sale-customer-results");
    if (!results || saleClientPicker.isLoading) return;
    saleClientPicker.isLoading = true;
    _renderSaleClientResults();
    try {
        const result = await OperationsAPI.getClientsCursor(
            saleClientPicker.query,
            cursor,
            SALE_CLIENT_PAGE_SIZE,
            {},
        );
        const users = result.data ?? [];
        saleClientPicker.users = cursor
            ? saleClientPicker.users.concat(users)
            : users;
        saleClientPicker.nextCursor = result.meta?.next_cursor ?? null;
        saleClientPicker.hasMore = Boolean(result.meta?.has_more);
        saleClientPicker.error = null;
    } catch (e) {
        console.error("[Store] failed to load clients", e);
        saleClientPicker.error = e.message || "Failed to load clients.";
    } finally {
        saleClientPicker.isLoading = false;
        _renderSaleClientResults();
    }
}

function _renderSaleClientResults() {
    const results = document.getElementById("sale-customer-results");
    if (!results) return;

    const shouldShow =
        saleClientPicker.isFocused &&
        (saleClientPicker.users.length > 0 ||
            saleClientPicker.isLoading ||
            saleClientPicker.error);
    if (!shouldShow) {
        results.classList.add("hidden");
        return;
    }

    results.classList.remove("hidden");

    let html = "";

    if (saleClientPicker.error) {
        html += `
            <div class="px-4 py-3 space-y-1">
                <p class="text-sm text-rose-500 font-bold">${window.__('operations_ui.store.load_clients_failed')}</p>
                <p class="text-xs text-slate-400">${_esc(saleClientPicker.error)}</p>
                <button onclick="window.retrySaleClients()"
                        class="text-xs text-primary-600 underline">${window.__('operations_ui.clients.try_again')}</button>
            </div>`;
    } else if (saleClientPicker.users.length > 0) {
        html += saleClientPicker.users
            .map(
                (u) => `
                <button onclick="window.selectSaleClient(${u.id}, '${_esc(u.fullname)}', '${_esc(u.phone_number)}')"
                        class="w-full flex items-center gap-3 px-4 py-2.5 hover:bg-primary-50 dark:hover:bg-primary-900/20 cursor-pointer transition-colors rounded-lg text-left">
                    <span class="flex-1 text-sm font-medium text-gray-900 dark:text-white">${_esc(u.fullname)}</span>
                    <span class="text-xs text-slate-400">${_esc(u.phone_number)}</span>
                </button>`,
            )
            .join("");
    } else if (!saleClientPicker.isLoading) {
        html += '<p class="px-4 py-3 text-xs text-slate-400 italic">' + window.__('operations_ui.store.no_clients_found') + '</p>';
    }

    if (saleClientPicker.isLoading) {
        html += `
            <div class="flex items-center justify-center px-4 py-3 text-primary-500 text-xs gap-2">
                <div class="w-4 h-4 border-2 border-primary-500 border-t-transparent rounded-full animate-spin"></div>
                ${window.__('operations_ui.store.loading')}
            </div>`;
    }

    results.innerHTML = html;
}

function selectSaleClient(id, fullname, phone_number) {
    saleClientPicker.selected = { id, fullname, phone_number };
    const hidden = document.getElementById("sale-customer-id");
    if (hidden) hidden.value = id;
    const results = document.getElementById("sale-customer-results");
    if (results) results.classList.add("hidden");
    _renderSaleClientChip();
}

function clearSaleClient() {
    saleClientPicker.selected = null;
    const hidden = document.getElementById("sale-customer-id");
    if (hidden) hidden.value = "";
    _renderSaleClientChip();
}

function retrySaleClients() {
    const input = document.getElementById("sale-customer-search");
    _resetAndSearch(input?.value?.trim() ?? '');
}

function _renderSaleClientChip() {
    const chip = document.getElementById("sale-customer-chip");
    if (!chip) return;

    const { selected } = saleClientPicker;
    if (!selected) {
        chip.classList.add("hidden");
        chip.innerHTML = "";
        return;
    }

    chip.classList.remove("hidden");
    chip.innerHTML = `
        <span class="inline-flex items-center gap-1.5 px-3 py-1 bg-primary-100 dark:bg-primary-900/30
                     text-primary-700 dark:text-primary-300 text-xs font-medium rounded-full">
            ${_esc(selected.fullname)}${selected.phone_number ? ` (${_esc(selected.phone_number)})` : ""}
            <button onclick="window.clearSaleClient()"
                    class="hover:text-rose-500 transition-colors font-bold">&times;</button>
        </span>`;
}

function _esc(str) {
    return String(str ?? "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;");
}

export function toggleSaleMode(mode) {
    const isExisting = mode === "existing";    document
        .getElementById("existing-customer-form")
        .classList.toggle("hidden", !isExisting);
    document
        .getElementById("walkin-customer-form")
        .classList.toggle("hidden", isExisting);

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
window.selectSaleClient = selectSaleClient;
window.clearSaleClient = clearSaleClient;
window.retrySaleClients = retrySaleClients;
