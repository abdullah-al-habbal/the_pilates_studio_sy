// public/js/operations/modules/insights.js
// The overview and the reports: the server renders the figures, this asks for them.

import { filtersInPlace } from "./shared/filters.js";
import { restoreFolds } from "./shared/fold.js";
import { showFailed } from "./shared/parts.js";
import { translator } from "./shared/text.js";

const t = translator("insights");
let timer = null;

async function load(body, path, signal) {
    body.setAttribute("aria-busy", "true");
    try {
        const response = await fetch(`/admin/operations/insights/${path}`, { headers: { Accept: "text/html", "X-Requested-With": "XMLHttpRequest" }, signal });
        if (!response.ok) throw Object.assign(new Error(), { status: response.status });
        // Markup of our own Blade views, with every value escaped there.
        body.innerHTML = await response.text();
        restoreFolds(body);
    } catch (error) {
        if (error.name === "AbortError") return;
        showFailed(body, error, () => load(body, path, signal), t("load_failed"));
    }
    body.removeAttribute("aria-busy");
}

export function initOverviewTab(place) {
    const body = document.getElementById("overview-body");
    const refresh = () => load(body, "overview");
    document.querySelector("[data-refresh]").addEventListener("click", refresh);
    refresh();
    place.opens({});

    clearInterval(timer);
    timer = setInterval(() => {
        if (!body.isConnected) clearInterval(timer);
        else if (!document.hidden) refresh();
    }, 30_000);
}

export function initReportsTab(place) {
    const form = document.getElementById("report-filters");
    const body = document.getElementById("report-body");
    const boxes = [...form.querySelectorAll('[name="currencies[]"]')];
    let request = null;

    /** No currency ticked means all of them, so say so by ticking them. */
    const tickAll = () => boxes.some((box) => box.checked) || boxes.forEach((box) => { box.checked = true; });
    const run = () => {
        const { from, to, period } = form.elements;
        form.querySelectorAll("[data-period]").forEach((field) => { field.hidden = field.dataset.period !== period.value; });
        tickAll();
        // Each end of a range limits the other, so it cannot be chosen backwards.
        to._flatpickr?.set("minDate", from.value || null);
        from._flatpickr?.set("maxDate", to.value || from.dataset.maxDate);

        request?.abort();
        request = new AbortController();
        load(body, `report?${new URLSearchParams([...new FormData(form)].filter(([, value]) => value !== ""))}`, request.signal);
    };

    form.addEventListener("change", tickAll);
    form.addEventListener("submit", (event) => event.preventDefault());
    filtersInPlace(place, form, run);
    place.opens({});
}
