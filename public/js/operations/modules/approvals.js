// public/js/operations/modules/approvals.js

import { confirm } from "./shared/dialog.js";
import { attempt, fieldHtml } from "./shared/form.js";
import { dateText, money } from "./shared/format.js";
import { List } from "./shared/list.js";
import { onPress } from "./shared/parts.js";
import { esc, translator } from "./shared/text.js";
import { toast } from "./shared/toast.js";

const t = translator("approvals");
let list = null;

export function initApprovalsTab(place) {
    list = new List("approvals", {
        place,
        source: OperationsAPI.getPendingExpenses,
        item: rowHtml,
        emptyText: t("all_reviewed"),
        failedText: t("load_failed"),
    });
    onPress(list.root, {
        approve: (button) => approve(button),
        reject: (button) => place.go(`reject:${button.dataset.id}`),
    });
    list.load();
    place.opens({
        reject: async (at, id) => {
            const expense = await at.load(() => list.row(id));
            expense ? reject(at, expense) : at.fail();
        },
    });
}

const expenseOf = (button) => list.rows.find((expense) => expense.id === Number(button.dataset.id));

/** One amount per currency. Expenses from before several currencies carry theirs in the row itself. */
const amountText = (expense) => (expense.payments?.length
    ? expense.payments.map((line) => money(line.amount, line.currency_code, line.decimal_places))
    : expense.currency_code ? [money(expense.amount ?? 0, expense.currency_code, expense.currency_decimals)] : []).join(" + ") || "—";

const nameOf = (expense) => `${expense.category_name ?? ""}, ${amountText(expense)}`;

function rowHtml(expense) {
    const button = (action, css) => `<button type="button" data-do="${action}" data-id="${expense.id}" aria-label="${esc(`${t(action)}: ${nameOf(expense)}`)}" class="btn ${css}">${esc(t(action))}</button>`;

    return `<div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0 flex-1 basis-60 space-y-1">
            <p class="section-title tabular-nums"><bdi>${esc(amountText(expense))}</bdi></p>
            <p class="font-semibold break-words"><bdi>${esc(expense.category_name)}</bdi></p>
            ${expense.notes ? `<p class="text-sm break-words" dir="auto">${esc(expense.notes)}</p>` : ""}
            <p class="hint">${esc(dateText(expense.expense_date))} · ${esc(t("recorded_by"))} <bdi>${esc(expense.recorded_by_name)}</bdi></p>
        </div>
        <div class="flex shrink-0 gap-2">${button("approve", "btn-primary")}${button("reject", "btn-danger")}</div></div>`;
}

async function approve(button) {
    const { id } = expenseOf(button);
    if (await attempt(button, () => OperationsAPI.approveExpense(id))) decided("expense_approved");
    else list.load(); // Someone else may have decided it meanwhile.
}

async function reject(place, expense) {
    const done = await confirm({
        place,
        title: `${t("reject")}: ${nameOf(expense)}`,
        action: t("confirm_rejection"),
        fields: fieldHtml({ prefix: "reject", name: "reason", type: "textarea", label: t("rejection_label"), required: true, rows: 3, max: 2000 }),
        collect: (form) => {
            const reason = form.elements.reason.value.trim();
            if (!reason) throw new Error(t("rejection_reason_required"));

            return reason;
        },
        run: (reason) => OperationsAPI.rejectExpense(expense.id, reason),
    });
    if (done) decided("expense_rejected");
}

/** The row is gone: the keyboard goes on with the next one. */
async function decided(message) {
    toast(t(message), "success");
    await list.load();
    (list.root.querySelector("[data-do]") ?? document.getElementById("approvals-search"))?.focus();
}
