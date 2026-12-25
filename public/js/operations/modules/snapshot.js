// public/js/operations/modules/snapshot.js
//
// The daily snapshot above every screen: today's balance in each currency. Folded by default; the choice is remembered.

import { money } from "./shared/format.js";
import { loading, showFailed } from "./shared/parts.js";
import { esc, translator } from "./shared/text.js";

const t = translator("finance");
const KEY = "operations-snapshot";

export function initSnapshot() {
    const box = document.getElementById("quick-stats-container");
    if (!box) return;
    box.open = localStorage.getItem(KEY) === "open";
    box.addEventListener("toggle", () => localStorage.setItem(KEY, box.open ? "open" : "folded"));
    refreshSnapshot();
}

/** Without a date: today. */
export async function refreshSnapshot(date = "") {
    const list = document.getElementById("quick-stats-currency-list");
    if (!list) return;
    if (!list.childElementCount) list.innerHTML = loading();

    try {
        const { data } = await OperationsAPI.getDailyBalance(date);
        list.innerHTML = data.length ? data.map((row) => `<div class="well flex items-center justify-between gap-3">
            <dt class="text-muted"><bdi>${esc(row.currency_code)} ${esc(row.currency_symbol)}</bdi></dt>
            <dd class="font-bold tabular-nums text-${row.true_balance >= 0 ? "success" : "danger"}"><bdi>${esc(money(row.true_balance, row.currency_code, row.currency_decimals))}</bdi></dd></div>`).join("")
            : `<p class="text-muted">${esc(t("no_today_data"))}</p>`;
    } catch (error) {
        showFailed(list, error, () => refreshSnapshot(date), t("load_failed"));
    }
}
