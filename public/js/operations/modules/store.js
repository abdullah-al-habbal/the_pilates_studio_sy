// public/js/operations/modules/store.js

import { List } from "./shared/list.js";
import { onPress } from "./shared/parts.js";
import { esc, translator } from "./shared/text.js";
import { refreshSnapshot } from "./snapshot.js";
import { canSell, priceText, sellItem, stockHtml } from "./store-sale.js";

const t = translator("store");

export function initStoreTab({ params }) {
    const list = new List("store", {
        address: "store",
        params,
        layout: "grid gap-4 @lg:grid-cols-2 @4xl:grid-cols-3",
        itemClass: "card flex flex-col gap-4",
        source: OperationsAPI.getStoreItems,
        item: itemHtml,
        emptyText: t("no_merchandise"),
        failedText: t("load_failed"),
    });
    onPress(list.root, {
        sell: ({ dataset }) => sellItem(list.rows.find((item) => item.id === Number(dataset.id)), {
            done: () => {
                list.load();
                refreshSnapshot();
            },
        }),
    });
    list.load();
}

const itemHtml = (item) => `<div class="flex items-start justify-between gap-3">
        <div class="min-w-0"><p class="text-sm text-muted"><bdi>${esc(item.category || t("product_fallback"))}</bdi></p>
            <h3 class="section-title"><bdi>${esc(item.name)}</bdi></h3></div>
        <bdi class="shrink-0 text-lg font-bold tabular-nums">${esc(priceText(item))}</bdi></div>
    <p class="text-sm text-muted">${stockHtml(item)}</p>
    <button type="button" data-do="sell" data-id="${item.id}" aria-label="${esc(`${t("quick_sale")}: ${item.name}`)}" class="btn btn-primary mt-auto w-full" ${canSell(item) ? "" : "disabled"}>${esc(t("quick_sale"))}</button>`;
