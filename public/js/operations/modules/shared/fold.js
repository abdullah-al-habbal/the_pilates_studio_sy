// public/js/operations/modules/shared/fold.js
//
// What is needed now and then waits under its title. A fold stays as it was left, on every page, until the tab is closed.
// The address says which ones of a place are open, so a copied link shows the same: `folds=client.bookings,-other`
// (the minus: folded, though it is open at first). Blade has the same one: <x-operations.fold>.

import { badge } from "./parts.js";
import { onRestored, openPlaces } from "./place.js";
import { common, esc } from "./text.js";

const KEY = "operations-folds";
const kept = () => JSON.parse(sessionStorage.getItem(KEY) ?? "{}");
const listed = ({ params }) => params.folds?.split(",") ?? [];

function isLeftOpen(key, isOpen) {
    const names = openPlaces().flatMap(listed);

    return names.includes(key) || (names.includes(`-${key}`) ? false : kept()[key] ?? isOpen);
}

/** The place a fold belongs to: the one its dialog shows, or the screen. */
const placeOf = (item) => {
    const dialog = item.closest("dialog");

    return dialog ? openPlaces().findLast((place) => place.dialog?.element === dialog) : openPlaces()[0];
};

const isMarkedOpen = (item) => item.hasAttribute("data-open");
const scopeOf = ({ dialog }) => dialog?.element ?? document.getElementById("tab-content-container") ?? document.querySelector("main");

/** Writes down what is not as it is at first. */
function list(place) {
    const folds = [...scopeOf(place).querySelectorAll("[data-fold]")].filter((item) => item.dataset.fold && item.open !== isMarkedOpen(item))
        .map((item) => (item.open ? item.dataset.fold : `-${item.dataset.fold}`)).join(",");
    if (folds !== (place.params.folds ?? "")) place.set({ folds });
}

/**
 * `key` names it for remembering; `title` and `html` are markup. count: how many there are inside; isOpen: at first;
 * isCard: it stands on the page by itself.
 */
export const fold = (key, title, html, { count, isOpen = false, isCard = false } = {}) => `<details data-fold="${esc(key)}" ${isOpen ? "data-open" : ""} ${isLeftOpen(key, isOpen) ? "open" : ""} ${isCard ? 'class="card py-0!"' : ""}>
    <summary class="disclosure"><span class="chevron" aria-hidden="true"></span>${title}${count === undefined ? "" : badge(count)}</summary>
    <div class="pb-4">${html}</div></details>`;

/** Several under each other. */
export const folds = (all) => (all.length ? `<div class="divide-y divide-line border-y border-line">${all.join("")}</div>` : "");

/** Below the newest few: the way to the list with all of them. */
export const seeAll = (url, count) => `<p class="mt-2"><a href="${esc(url)}" data-see-all class="link link-onward min-h-11">${esc(common("see_all", { count }))}</a></p>`;

/** Opens the folds the server has rendered as they were left. */
export const restoreFolds = (root = document) => root.querySelectorAll("[data-fold]").forEach((item) => { item.open = isLeftOpen(item.dataset.fold, isMarkedOpen(item)); });

export function initFolds() {
    restoreFolds();
    onRestored((place) => {
        const names = listed(place);
        scopeOf(place).querySelectorAll("[data-fold]").forEach((item) => {
            item.open = isMarkedOpen(item) ? !names.includes(`-${item.dataset.fold}`) : names.includes(item.dataset.fold);
        });
    });
    // "toggle" does not bubble. It also comes for a fold that is drawn open.
    document.addEventListener("toggle", ({ target }) => {
        if (!target.dataset?.fold || !target.isConnected) return;
        sessionStorage.setItem(KEY, JSON.stringify({ ...kept(), [target.dataset.fold]: target.open }));
        const place = placeOf(target);
        if (place) list(place);
    }, true);
}
