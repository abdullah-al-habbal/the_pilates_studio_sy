// public/js/operations/modules/approvals.js

import { HINT, INPUT, LABEL, SECONDARY, PRIMARY, dateText, esc, failedHtml, pagedList, translator } from "./shared/records.js";

const t = translator("approvals");
let approvalList = null;
let approvals = [];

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
    const list = document.getElementById("approvals-container");
    if (!list) return;
    const search = document.getElementById("approvals-search");

    approvalList = pagedList({
        list,
        search,
        summary: document.getElementById("approvals-summary"),
        pager: document.getElementById("approvals-pages"),
        load: (params) => OperationsAPI.getPendingExpenses(params),
        draw: (expenses) => {
            approvals = expenses;
            list.innerHTML = expenses.length ? `<ul class="space-y-3">${expenses.map(expenseCard).join("")}</ul>` : nothingHtml(search.value.trim() !== "");
        },
        failed: (error) => {
            list.innerHTML = failedHtml(error, t("load_failed"));
        },
    });
    list.addEventListener("click", (event) => {
        const button = event.target.closest("[data-approve],[data-reject]");
        const expense = approvals.find((candidate) => candidate.id === Number(button?.dataset.approve ?? button?.dataset.reject));
        if (expense) button.dataset.approve ? decide(expense, () => OperationsAPI.approveExpense(expense.id), "expense_approved") : reject(expense);
    });
    approvalList(1);
}

const nothingHtml = (searched) => searched
    ? `<p class="glass-card rounded-2xl p-8 text-center text-slate-600 dark:text-slate-300">${esc(window.__("operations_ui.records.no_matches"))}</p>`
    : `<div class="glass-card rounded-2xl p-12 text-center space-y-2">
        <p class="text-lg font-bold">${esc(t("all_clear"))}</p>
        <p class="text-slate-600 dark:text-slate-300">${esc(t("all_reviewed"))}</p>
    </div>`;

const amountText = (expense) => expenseLines(expense).map(formatLine).join(" + ") || "—";

function expenseCard(expense) {
    const named = (label) => esc(`${label}: ${expense.category_name ?? ""}, ${amountText(expense)}`);

    return `
        <li class="glass-card rounded-2xl p-4 sm:p-5" data-expense-id="${Number(expense.id)}">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="min-w-0 flex-1 basis-60 space-y-1">
                    <p class="text-lg font-bold tabular-nums"><bdi>${esc(amountText(expense))}</bdi></p>
                    <p class="font-semibold text-primary-700 dark:text-primary-300 break-words"><bdi>${esc(expense.category_name)}</bdi></p>
                    ${expense.notes ? `<p class="text-sm break-words" dir="auto">${esc(expense.notes)}</p>` : ""}
                    <p class="${HINT}">${esc(expense.expense_date ? dateText(expense.expense_date) : "—")} · ${esc(t("recorded_by"))} <bdi>${esc(expense.recorded_by_name)}</bdi></p>
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    <button type="button" data-approve="${Number(expense.id)}" aria-label="${named(t("approve"))}" class="${PRIMARY}">${esc(t("approve"))}</button>
                    <button type="button" data-reject="${Number(expense.id)}" aria-label="${named(t("reject"))}" class="${SECONDARY} text-rose-700 dark:text-rose-300">${esc(t("reject"))}</button>
                </div>
            </div>
        </li>`;
}

/** The buttons of the row stay off until the answer; the list is then loaded again. */
async function decide(expense, request, message) {
    const row = document.querySelector(`[data-expense-id="${Number(expense.id)}"]`);
    const buttons = [...(row?.querySelectorAll("button") ?? [])];
    buttons.forEach((button) => { button.disabled = true; });

    try {
        await request();
        OperationsUI.toast(t(message), "success");
        await approvalList();
        (document.querySelector("#approvals-container button") ?? document.getElementById("approvals-search"))?.focus();
    } catch (error) {
        OperationsUI.toast(error.message, "error");
        buttons.forEach((button) => { button.disabled = false; });
        if (error.status === 404 || error.status === 409 || error.status === 422) approvalList();
    }
}

async function reject(expense) {
    const reason = await OperationsUI.confirm({
        title: `${t("reject")}: ${expense.category_name ?? ""}, ${amountText(expense)}`,
        action: t("confirm_rejection"),
        fields: `<div><label for="reject-reason" class="${LABEL}">${esc(t("rejection_label"))}</label>
            <textarea id="reject-reason" rows="3" maxlength="2000" class="${INPUT}" placeholder="${esc(t("rejection_placeholder"))}"></textarea></div>`,
        collect: (form) => {
            const text = form.querySelector("textarea").value.trim();
            if (!text) throw new Error(t("rejection_reason_required"));

            return text;
        },
    });

    if (reason) decide(expense, () => OperationsAPI.rejectExpense(expense.id, reason), "expense_rejected");
}
