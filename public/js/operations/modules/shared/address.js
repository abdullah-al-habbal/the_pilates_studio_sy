// public/js/operations/modules/shared/address.js
//
// The address says which screen is open and how: "#clients", "#bookings/12" (one record), "#classes/search=mat&page=2"
// (a list as it was left). So refresh, Back and a copied link all show the same thing.

/** The address of what is on the page now. */
let shown = "";

export function readAddress() {
    const [tab, ...rest] = location.hash.slice(1).split("/");
    const tail = rest.join("/");
    const isRecord = /^\d+$/.test(tail);

    return { tab, id: isRecord ? Number(tail) : null, params: isRecord ? {} : Object.fromEntries(new URLSearchParams(tail)) };
}

/** `push` leaves a step for the Back button. Neither way tells the page: it is already showing this. */
export function writeAddress(tab, params = {}, { push = false } = {}) {
    const tail = new URLSearchParams(params).toString();
    const hash = `#${tab}${tail ? `/${tail}` : ""}`;
    if (hash !== location.hash) history[push ? "pushState" : "replaceState"](history.state, "", hash);
    shown = hash;
}

/** The page shows what the address says. */
export const acceptAddress = () => { shown = location.hash; };

/** It does not: the address goes back to what is shown. */
export const refuseAddress = () => history.pushState(history.state, "", shown || location.pathname);
