// public/js/operations/modules/store.js

import { List } from "./shared/list.js";
import { onPress } from "./shared/parts.js";
import { esc, translator } from "./shared/text.js";
import { refreshSnapshot } from "./snapshot.js";
import { canSell, priceText, sellItem, stockHtml } from "./store-sale.js";

const t = translator("store");

export function initStoreTab(place) {
    const list = new List("store", {
        place,
        layout: "grid gap-4 @lg:grid-cols-2 @4xl:grid-cols-3",
        itemClass: "card flex flex-col gap-4",
        source: OperationsAPI.getStoreItems,
        item: itemHtml,
        emptyText: t("no_merchandise"),
        failedText: t("load_failed"),
    });
    onPress(list.root, { sell: ({ dataset }) => place.go(`sell:${dataset.id}`) });
    list.load();
    place.opens({
        sell: async (at, id) => {
            const item = await at.load(() => list.row(id));
            if (!item || !canSell(item)) return at.fail();
            sellItem(at, item, {
                done: () => {
                    list.load();
                    refreshSnapshot();
                },
            });
        },
    });
}

const itemHtml = (item) => `<div class="flex items-start justify-between gap-3">
        <div class="min-w-0"><p class="text-sm text-muted"><bdi>${esc(item.category || t("product_fallback"))}</bdi></p>
            <h3 class="section-title"><bdi>${esc(item.name)}</bdi></h3></div>
        <bdi class="shrink-0 text-lg font-bold tabular-nums">${esc(priceText(item))}</bdi></div>
    <p class="text-sm text-muted">${stockHtml(item)}</p>
    <button type="button" data-do="sell" data-id="${item.id}" aria-label="${esc(`${t("quick_sale")}: ${item.name}`)}" class="btn btn-primary mt-auto w-full" ${canSell(item) ? "" : "disabled"}>${esc(t("quick_sale"))}</button>`;
