// public/js/operations/modules/finance.js

import { Draft } from "./shared/draft.js";
import { filtersInPlace } from "./shared/filters.js";
import { missingFields, sendForm, showProblems } from "./shared/form.js";
import { money } from "./shared/format.js";
import { fold } from "./shared/fold.js";
import { badge, empty, showFailed, skeleton, tiles } from "./shared/parts.js";
import { esc, translator } from "./shared/text.js";
import { toast } from "./shared/toast.js";
import { refreshSnapshot } from "./snapshot.js";
import { mountPayment } from "./split-payment.js";

const t = translator("finance");
const element = (id) => document.getElementById(id);

let payment = null;
/** An expense that is not saved yet outlives a refresh. */
let draft = null;

export function initFinanceTab(place) {
    const date = element("balance-date");
    const currencies = element("currency-filters");
    const form = element("expense-form");

    currencies.querySelector("[data-all-currencies]").addEventListener("click", ({ target }) => {
        currencies.querySelectorAll("[name=currency]").forEach((box) => { box.checked = true; });
        target.dispatchEvent(new Event("change", { bubbles: true }));
    });
    // The snapshot above the page shows today by itself.
    let day = date.value;
    let hasBreakdown = false;
    filtersInPlace(place, currencies.closest(".toolbar"), () => {
        loadBalance();
        if (date.value !== day) refreshSnapshot(date.value);
        if (date.value !== day || !hasBreakdown) loadBreakdown();
        [day, hasBreakdown] = [date.value, true];
    });
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        saveExpense(form);
    });

    suggestCategories();
    draft = new Draft(form, place);
    startPayment();
    // Once the calendar of pickers.js has written its date.
    Promise.resolve().then(() => draft.restore());
    place.opens({});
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

    return fold(`finance.${row.currency_code}`, `${badge(row.currency_code, "info")}<span class="text-muted">${esc(row.currency_symbol)}</span>`, tiles([
            [t("total_revenue"), amount(row.total_revenue)],
            [t("packages"), amount(row.package_revenue)],
            [t("merchandise"), amount(row.merchandise_revenue)],
            [t("expenses"), amount(row.total_expenses)],
            [t("refunds"), amount(row.total_refunds)],
            [t("true_balance"), amount(row.true_balance), row.true_balance >= 0 ? "success" : "danger"],
    ]), { isOpen: true, isCard: true });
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
    mountPayment(element("expense-payment"), { purpose: "expense", noTarget: true, draft, onChange: (editor) => { payment = editor; } });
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
        draft.drop();
        startPayment();
        loadDay();
        refreshSnapshot(element("balance-date").value);
    });
}
