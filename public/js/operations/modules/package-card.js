// public/js/operations/modules/package-card.js

import { defaultCurrencyId, fromBase, moneyIn } from "./shared/format.js";
import { esc, translator } from "./shared/text.js";

const t = translator("packages");

export const packagePrice = (item) => fromBase(item.base_price, defaultCurrencyId());

/** Name, sessions, validity and price: in the list to choose from, and above the payment. */
export const packageHtml = (item) => `<div class="well flex flex-wrap items-center justify-between gap-2">
    <div class="min-w-0"><p class="font-bold break-words"><bdi>${esc(item.name)}</bdi></p>
        <p class="text-sm text-muted">${item.total_credits} ${esc(t("sessions_unit"))} · ${item.validity_days > 0 ? `${item.validity_days} ${esc(t("days_unit"))}` : esc(t("no_expiry"))}</p></div>
    <bdi class="font-bold tabular-nums">${esc(moneyIn(packagePrice(item), defaultCurrencyId()))}</bdi></div>`;
