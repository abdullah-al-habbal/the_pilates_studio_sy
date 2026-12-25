// public/js/operations/modules/shared/fold.js
//
// What is needed now and then waits under its title. A fold stays as it was left, on every page, until the tab is closed.
// Blade has the same one: <x-operations.fold>.

import { badge } from "./parts.js";
import { common, esc } from "./text.js";

const KEY = "operations-folds";
const kept = () => JSON.parse(sessionStorage.getItem(KEY) ?? "{}");

/**
 * `key` names it for remembering; `title` and `html` are markup. count: how many there are inside; isOpen: at first;
 * isCard: it stands on the page by itself.
 */
export const fold = (key, title, html, { count, isOpen = false, isCard = false } = {}) => `<details data-fold="${esc(key)}" ${kept()[key] ?? isOpen ? "open" : ""} ${isCard ? 'class="card py-0!"' : ""}>
    <summary class="disclosure"><span class="chevron" aria-hidden="true"></span>${title}${count === undefined ? "" : badge(count)}</summary>
    <div class="pb-4">${html}</div></details>`;

/** Several under each other. */
export const folds = (all) => (all.length ? `<div class="divide-y divide-line border-y border-line">${all.join("")}</div>` : "");

/** Below the newest few: the way to the list with all of them. */
export const seeAll = (url, count) => `<p class="mt-2"><a href="${esc(url)}" data-see-all class="link link-onward min-h-11">${esc(common("see_all", { count }))}</a></p>`;

/** Opens the folds the server has rendered as they were left. */
export const restoreFolds = (root = document) => root.querySelectorAll("[data-fold]").forEach((item) => { item.open = kept()[item.dataset.fold] ?? item.open; });

export function initFolds() {
    restoreFolds();
    // "toggle" does not bubble.
    document.addEventListener("toggle", ({ target }) => {
        if (target.dataset?.fold) sessionStorage.setItem(KEY, JSON.stringify({ ...kept(), [target.dataset.fold]: target.open }));
    }, true);
}
