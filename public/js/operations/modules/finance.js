// public/js/operations/modules/finance.js

import { missingFields, sendForm, showProblems } from "./shared/form.js";
import { money } from "./shared/format.js";
import { empty, showFailed, skeleton, tiles } from "./shared/parts.js";
import { esc, translator } from "./shared/text.js";
import { toast } from "./shared/toast.js";
import { refreshSnapshot } from "./snapshot.js";
import { mountPayment } from "./split-payment.js";

const t = translator("finance");
const element = (id) => document.getElementById(id);

let payment = null;

export function initFinanceTab() {
    const date = element("balance-date");
    const currencies = element("currency-filters");
    const form = element("expense-form");

    date.addEventListener("change", () => {
        loadDay();
        refreshSnapshot(date.value);
    });
    currencies.addEventListener("change", loadBalance);
    element("convert-to-base").addEventListener("change", loadBalance);
    currencies.querySelector("[data-all-currencies]").addEventListener("click", () => {
        currencies.querySelectorAll("[name=currency]").forEach((box) => { box.checked = true; });
        loadBalance();
    });
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        saveExpense(form);
    });

    suggestCategories();
    startPayment();
    loadDay();
}

function loadDay() {
    loadBalance();
    loadBreakdown();
}

/** Loads one part of the page; only its newest request may fill it. */
async function fill(holder, request, draw, failedText) {
    const number = (holder.request = (holder.request ?? 0) + 1);
    const isStale = () => number !== holder.request || !holder.isConnected;
    if (!holder.childElementCount) holder.innerHTML = skeleton(4);
    holder.setAttribute("aria-busy", "true");

    try {
        const { data } = await request();
        if (!isStale()) holder.innerHTML = draw(data ?? []);
    } catch (error) {
        if (!isStale()) showFailed(holder, error, () => fill(holder, request, draw, failedText), failedText);
    }
    if (!isStale()) holder.removeAttribute("aria-busy");
}

const loadBalance = () => fill(
    element("balance-container"),
    () => OperationsAPI.getDailyBalance(
        element("balance-date").value,
        [...document.querySelectorAll("#currency-filters [name=currency]:checked")].map((box) => box.value),
        element("convert-to-base").checked,
    ),
    (rows) => (rows.length ? rows.map(balanceHtml).join("") : empty(t("no_data"))),
    t("finance_load_failed"),
);

const balanceHtml = (row) => {
    const amount = (value) => money(value, row.currency_code, row.currency_decimals);

    return `<details open class="card py-0!">
        <summary class="disclosure"><span class="chevron" aria-hidden="true"></span><span class="badge" data-tone="info">${esc(row.currency_code)}</span><span class="text-muted">${esc(row.currency_symbol)}</span></summary>
        <div class="pb-4">${tiles([
            [t("total_revenue"), amount(row.total_revenue)],
            [t("packages"), amount(row.package_revenue)],
            [t("merchandise"), amount(row.merchandise_revenue)],
            [t("expenses"), amount(row.total_expenses)],
            [t("refunds"), amount(row.total_refunds)],
            [t("true_balance"), amount(row.true_balance), row.true_balance >= 0 ? "success" : "danger"],
        ])}</div></details>`;
};

/** Amounts in different currencies are never added together: each category lists one amount per currency. */
const loadBreakdown = () => fill(
    element("expense-breakdown"),
    () => OperationsAPI.getExpenseBreakdown(element("balance-date").value),
    (rows) => (rows.length ? `<ul class="divide-y divide-line">${rows.map((row) => `<li class="flex items-start justify-between gap-4 py-2">
        <bdi class="min-w-0 break-words">${esc(row.category_name)}</bdi>
        <b class="shrink-0 text-end tabular-nums">${(row.by_currency ?? []).map((line) => `<bdi class="block">${esc(money(line.amount, line.currency_code))}</bdi>`).join("")}</b></li>`).join("")}</ul>`
        : `<p class="empty">${esc(t("no_expenses_date"))}</p>`),
    t("breakdown_failed"),
);

/** The categories used before, searched by the server. A new name can simply be typed. */
function suggestCategories() {
    const input = element("category-input");
    const list = element("category-options");
    let timer = null;
    let newest = 0;

    const suggest = async () => {
        const request = ++newest;
        const { data } = await OperationsAPI.getExpenseCategories(input.value.trim()).catch(() => ({ data: [] }));
        if (request === newest) list.innerHTML = data.map((name) => `<option value="${esc(name)}"></option>`).join("");
    };
    input.addEventListener("focus", suggest, { once: true });
    input.addEventListener("input", () => {
        clearTimeout(timer);
        timer = setTimeout(suggest, 300);
    });
}

function startPayment() {
    payment = null;
    mountPayment(element("expense-payment"), { purpose: "expense", noTarget: true, onChange: (editor) => { payment = editor; } });
}

function saveExpense(form) {
    const fields = form.elements;
    const problems = missingFields(form);
    if (!payment?.isValid()) problems.payments = t("amount_required");
    if (!showProblems(form, problems)) return;

    const expense = { category_name: fields.category_name.value.trim(), notes: fields.notes.value.trim() || null, date: fields.date.value };
    sendForm(form, async () => {
        await payment.send((paid) => OperationsAPI.recordExpense(expense, paid));
        toast(t("expense_recorded"), "success");
        // The date stays: several expenses of one day are often entered one after another.
        ["category_name", "notes"].forEach((name) => { fields[name].value = ""; });
        fields.category_name.focus();
        startPayment();
        loadDay();
        refreshSnapshot(element("balance-date").value);
    });
}
