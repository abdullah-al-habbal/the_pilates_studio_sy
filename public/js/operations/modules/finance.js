// /home/lenovo/work/projects/the_pilates_studio_sy/public/js/operations/modules/finance.js
import { SplitPayment, loadPaymentConfig, paymentErrorMessage, RATE_STALE_CODE } from "./split-payment.js";
import { esc, failedHtml } from "./shared/records.js";

/** Suggests the categories already used, searched by the server. A new name can simply be typed. */
function initCategorySuggestions() {
    const input = document.getElementById('category-input');
    const list = document.getElementById('category-options');
    if (!input || !list) return;
    let timer = null;
    let newest = 0;

    const suggest = async () => {
        const request = ++newest;
        try {
            const { data } = await OperationsAPI.request(`/admin/operations/finance/categories?${new URLSearchParams({ search: input.value.trim() })}`);
            if (request === newest) list.innerHTML = data.map((name) => `<option value="${esc(name)}"></option>`).join('');
        } catch (e) {
            console.error('Failed to load expense categories', e); // The name can still be typed.
        }
    };
    input.addEventListener('focus', suggest, { once: true });
    input.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(suggest, 300);
    });
}

export async function renderBalance(date = '') {
    OperationsUI.renderBalanceShimmer();

    const checkboxes = document.querySelectorAll('.currency-filter-cb:checked');
    const selectedCurrencies = Array.from(checkboxes).map((cb) => cb.value);
    const convertToBase = document.getElementById('convert-to-base')?.checked ?? false;

    try {
        const result = await OperationsAPI.getDailyBalance(date, selectedCurrencies, convertToBase);
        OperationsUI.renderBalance(result.data);
    } catch (e) {
        console.error('Failed to load balance:', e);
        const container = document.getElementById('balance-container');
        if (container) {
            container.innerHTML = failedHtml(e, window.__('operations_ui.finance.finance_load_failed'));
            container.querySelector('[data-retry]').addEventListener('click', () => renderBalance(document.getElementById('balance-date').value));
        }
        OperationsUI.toast(window.__('operations_ui.finance.balance_load_failed'), 'error');
    }
}

export function applyCurrencyFilter() {
    const dateInput = document.getElementById('balance-date');
    if (dateInput) {
        renderBalance(dateInput.value);
        renderExpenseBreakdown(dateInput.value);
    }
}

let expenseSplit = null;

/** Multi-currency expense lines. */
async function initExpenseSplit() {
    const holder = document.getElementById('expense-split');
    if (!holder) return;

    try {
        const config = await loadPaymentConfig();
        expenseSplit?.destroy();
        expenseSplit = new SplitPayment(config, { purpose: 'expense', noTarget: true });
        holder.classList.remove('hidden');
        holder.innerHTML = expenseSplit.html();
        document.getElementById('expense-legacy-amount')?.classList.add('hidden');
        document.getElementById('expense-legacy-currency')?.classList.add('hidden');
        // Hidden single-currency inputs must not block submit via native validation.
        document.querySelector('#expense-form [name="amount"]')?.removeAttribute('required');
        document.querySelector('#expense-form [name="currency_id"]')?.removeAttribute('required');
        expenseSplit.mount();
    } catch (e) {
        console.warn('Payment config unavailable', e);
    }
}

export function initFinanceTab() {
    const dateInput = document.getElementById('balance-date');
    if (!dateInput) return;

    dateInput.addEventListener('change', (e) => {
        renderBalance(e.target.value);
        renderExpenseBreakdown(e.target.value);
        if (window.updateGlobalStats) window.updateGlobalStats(e.target.value);
    });

    renderBalance(dateInput.value);
    initCategorySuggestions();
    initExpenseSplit();
    // render expense breakdown for the selected date
    renderExpenseBreakdown(dateInput.value);

    document.getElementById('expense-form')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const formData = new FormData(e.target);
        const btn = e.target.querySelector('button[type="submit"]');

        const currencyId = parseInt(formData.get('currency_id'), 10) || null;
        const amount = parseInt(formData.get('amount'), 10) || 0;

        const split = expenseSplit;
        if (split && !split.isValid()) {
            OperationsUI.toast(window.__('operations_ui.split_payment.fix_before_submit'), 'error');
            return;
        }

        const payload = {
            category_name: formData.get('category_name'),
            ...(split ? split.payload() : { currency_id: currencyId, amount: amount }),
            notes: formData.get('notes'),
            date: formData.get('date'),
        };

        if (btn) {
            btn.disabled = true;
            btn.textContent = window.__('operations_ui.finance.saving');
        }

        try {
            await OperationsAPI.recordExpense(payload, split ? { idempotencyKey: split.idempotencyKey } : null);
            OperationsUI.toast(window.__('operations_ui.finance.expense_recorded'), 'success');
            e.target.reset();
            if (split) await initExpenseSplit(); // fresh lines + a new idempotency key for the next expense
            renderBalance(dateInput.value);
            renderExpenseBreakdown(dateInput.value);
            if (window.updateGlobalStats) window.updateGlobalStats(dateInput.value);
        } catch (err) {
            if (split && err.code === RATE_STALE_CODE) await split.refreshRates().catch(() => {});
            OperationsUI.toast(split ? paymentErrorMessage(err) : err.message, 'error');
        } finally {
            if (btn) {
                btn.disabled = false;
                btn.textContent = window.__('operations_ui.finance.save_expense');
            }
        }
    });
}

// ─── Expense breakdown ───────────────────────────────────────────────────────
async function renderExpenseBreakdown(date = '') {
    const container = document.getElementById('expense-breakdown');
    if (!container) return;
    container.innerHTML = '<p class="text-sm text-slate-600 dark:text-slate-300">' + window.__('operations_ui.finance.loading_breakdown') + '</p>';
    try {
        const result = await OperationsAPI.request(`/admin/operations/finance/expenses/breakdown?date=${encodeURIComponent(date)}`);
        const expenses = result.data ?? [];
        if (!expenses.length) {
            container.innerHTML = '<p class="text-sm text-slate-600 dark:text-slate-300 italic text-center py-8">' + window.__('operations_ui.finance.no_expenses_date') + '</p>';
            return;
        }
        // Amounts of different currencies are never added together: each category lists one amount per currency.
        const fmt = (amount, code) => {
            try {
                return new Intl.NumberFormat('en-US', { style: 'currency', currency: code, minimumFractionDigits: 0 }).format(amount);
            } catch (_) {
                return `${Number(amount).toLocaleString('en-US')} ${esc(code)}`;
            }
        };

        let html = '<ul class="space-y-3">';
        expenses.forEach(e => {
            const amounts = (e.by_currency ?? []).map(c => `<span class="block">${esc(fmt(c.amount, c.currency_code))}</span>`).join('');
            html += `
                <li class="flex items-start justify-between">
                    <p class="text-sm font-medium text-slate-700 dark:text-slate-200">${esc(e.category_name)}</p>
                    <span class="ms-3 text-sm font-bold text-slate-800 dark:text-white text-end">${amounts}</span>
                </li>`;
        });
        html += '</ul>';
        container.innerHTML = html;
    } catch (e) {
        console.error('Failed to load expense breakdown', e);
        container.innerHTML = failedHtml(e, window.__('operations_ui.finance.breakdown_failed'));
        container.querySelector('[data-retry]').addEventListener('click', () => renderExpenseBreakdown(date));
    }
}

window.renderBalance = renderBalance;
window.OperationsFinance = window.OperationsFinance || {};
window.OperationsFinance.applyCurrencyFilter = applyCurrencyFilter;
window.OperationsFinance.renderBalance = renderBalance;
