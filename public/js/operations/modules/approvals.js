// public/js/operations/modules/approvals.js

const escapeHtml = (value) =>
    String(value ?? "").replace(/[&<>"']/g, (c) => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
    })[c]);

/**
 * The expense's money: one line per currency from the ledger (`payments`). Older single-currency
 * expenses without ledger lines fall back to the row's own amount and currency.
 */
function expenseLines(exp) {
    if (Array.isArray(exp.payments) && exp.payments.length > 0) {
        return exp.payments.map((l) => ({ amount: l.amount, decimals: l.decimal_places, code: l.currency_code }));
    }

    return exp.currency_code ? [{ amount: exp.amount ?? 0, decimals: exp.currency_decimals ?? 0, code: exp.currency_code }] : [];
}

function formatLine(line) {
    try {
        return OperationsUI.formatCurrencyBlock(line.amount, line.decimals, line.code);
    } catch {
        return `${line.amount} ${line.code}`;
    }
}

export function initApprovalsTab() {
    const container = document.getElementById('approvals-container');
    if (!container) return;

    renderApprovalsShimmer(container);

    loadPendingExpenses(container);
}

async function loadPendingExpenses(container) {
    try {
        const result = await OperationsAPI.getPendingExpenses();
        renderApprovals(container, result.data);
    } catch (e) {
        console.error('Failed to load pending expenses:', e);
        container.innerHTML = `
            <div class="glass-card rounded-2xl p-8 text-center space-y-3">
                <p class="text-rose-500 font-bold">${window.__('operations_ui.approvals.load_failed')}</p>
                <p class="text-sm text-slate-400">${escapeHtml(e.message)}</p>
                <button type="button" data-approvals-retry
                    class="text-xs text-primary-600 underline">${window.__('operations_ui.approvals.retry')}</button>
            </div>`;
        container.querySelector('[data-approvals-retry]')?.addEventListener('click', () => {
            renderApprovalsShimmer(container);
            loadPendingExpenses(container);
        });
        OperationsUI.toast(window.__('operations_ui.approvals.load_failed'), 'error');
    }
}

function renderApprovalsShimmer(container) {
    container.innerHTML = `
        <div class="glass-card rounded-2xl p-6 space-y-4">
            <div class="shimmer-cell w-30" style="height:14px;border-radius:4px;"></div>
            <div class="space-y-3">
                ${Array(4).fill('').map(() => `
                    <div class="flex items-center gap-4 p-4">
                        <div class="flex-1 space-y-2">
                            <div class="shimmer-cell w-50" style="height:12px;"></div>
                            <div class="shimmer-cell w-30" style="height:10px;"></div>
                        </div>
                        <div class="shimmer-cell w-15" style="height:32px;border-radius:8px;"></div>
                        <div class="shimmer-cell w-15" style="height:32px;border-radius:8px;"></div>
                    </div>
                `).join('')}
            </div>
        </div>`;
}

function renderApprovals(container, data) {
    if (!Array.isArray(data) || data.length === 0) {
        container.innerHTML = `
            <div class="glass-card rounded-2xl p-12 text-center space-y-3">
                <svg class="w-12 h-12 mx-auto text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <p class="text-lg font-bold text-slate-600 dark:text-slate-300">${window.__('operations_ui.approvals.all_clear')}</p>
                <p class="text-sm text-slate-400">${window.__('operations_ui.approvals.all_reviewed')}</p>
            </div>`;
        return;
    }

    let html = `<div class="space-y-4">`;

    data.forEach(exp => {
        const lines = expenseLines(exp);
        const amounts = lines.length === 0
            ? '<span class="font-bold text-lg text-slate-900 dark:text-white">—</span>'
            : lines.map((line) => `
                <span class="font-bold text-lg text-slate-900 dark:text-white tabular-nums">${escapeHtml(formatLine(line))}</span>
                <span class="text-xs font-medium text-slate-400">${escapeHtml(line.code)}</span>`).join('<span class="text-slate-300" aria-hidden="true">+</span>');
        const date = escapeHtml(exp.expense_date || '—');

        html += `
            <div class="glass-card rounded-2xl p-5 border border-slate-200 dark:border-slate-800 hover:shadow-md transition-shadow" data-expense-id="${exp.id}">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="flex-1 min-w-0 space-y-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-400 bg-slate-100 dark:bg-slate-800 px-2 py-0.5 rounded-full">${date}</span>
                            ${amounts}
                        </div>
                        <p class="text-sm font-semibold text-primary-600 dark:text-primary-400">${escapeHtml(exp.category_name)}</p>
                        ${exp.notes ? `<p class="text-xs text-slate-500 italic">${escapeHtml(exp.notes)}</p>` : ''}
                        <p class="text-xs text-slate-400">${window.__('operations_ui.approvals.recorded_by')} <span class="font-medium text-slate-600 dark:text-slate-300">${escapeHtml(exp.recorded_by_name)}</span></p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <button onclick="window.approveExpense(${exp.id})"
                            class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold rounded-xl transition-all hover:scale-[1.02] active:scale-[0.98] btn-single-action">
                            ${window.__('operations_ui.approvals.approve')}
                        </button>
                        <button onclick="window.showRejectModal(${exp.id})"
                            class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl transition-all hover:scale-[1.02] active:scale-[0.98]">
                            ${window.__('operations_ui.approvals.reject')}
                        </button>
                    </div>
                </div>
                <div id="reject-form-${exp.id}" class="hidden mt-4 pt-4 border-t border-slate-200 dark:border-slate-700 space-y-3">
                    <textarea id="reject-reason-${exp.id}" rows="2" placeholder="${window.__('operations_ui.approvals.rejection_placeholder')}"
                        class="w-full px-4 py-2 bg-slate-50 dark:bg-slate-800 rounded-lg border-transparent focus:ring-2 focus:ring-rose-500 outline-none text-sm"></textarea>
                    <div class="flex gap-2">
                        <button onclick="window.confirmReject(${exp.id})"
                            class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl transition-all btn-single-action">
                            ${window.__('operations_ui.approvals.confirm_rejection')}
                        </button>
                        <button onclick="window.hideRejectModal(${exp.id})"
                            class="px-4 py-2 bg-slate-200 dark:bg-slate-700 text-slate-600 dark:text-slate-300 text-xs font-bold rounded-xl transition-all">
                            ${window.__('operations_ui.approvals.cancel')}
                        </button>
                    </div>
                </div>
            </div>`;
    });

    html += '</div>';
    container.innerHTML = html;
}

window.approveExpense = async function(expenseId) {
    const card = document.querySelector(`[data-expense-id="${expenseId}"]`);
    if (card) card.style.opacity = '0.5';

    try {
        await OperationsAPI.approveExpense(expenseId);
        OperationsUI.toast(window.__('operations_ui.approvals.expense_approved'), 'success');
        const container = document.getElementById('approvals-container');
        renderApprovalsShimmer(container);
        loadPendingExpenses(container);
    } catch (e) {
        OperationsUI.toast(e.message, 'error');
        if (card) card.style.opacity = '1';
    }
};

window.showRejectModal = function(expenseId) {
    const form = document.getElementById(`reject-form-${expenseId}`);
    if (form) form.classList.remove('hidden');
};

window.hideRejectModal = function(expenseId) {
    const form = document.getElementById(`reject-form-${expenseId}`);
    if (form) form.classList.add('hidden');
};

window.confirmReject = async function(expenseId) {
    const reason = document.getElementById(`reject-reason-${expenseId}`)?.value?.trim();
    if (!reason) {
        OperationsUI.toast(window.__('operations_ui.approvals.rejection_reason_required'), 'warning');
        return;
    }

    const card = document.querySelector(`[data-expense-id="${expenseId}"]`);
    if (card) card.style.opacity = '0.5';

    try {
        await OperationsAPI.rejectExpense(expenseId, reason);
        OperationsUI.toast(window.__('operations_ui.approvals.expense_rejected'), 'success');
        const container = document.getElementById('approvals-container');
        renderApprovalsShimmer(container);
        loadPendingExpenses(container);
    } catch (e) {
        OperationsUI.toast(e.message, 'error');
        if (card) card.style.opacity = '1';
    }
};
