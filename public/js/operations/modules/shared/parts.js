// public/js/operations/modules/shared/parts.js
//
// Small pieces of markup that many screens show. Their look is in resources/css/operations.

import { accessProblemHtml, common, esc } from "./text.js";

/** tone: success, danger, warning, info or muted. The same names as the server uses. */
export const badge = (text, tone = "muted") => `<span class="badge" data-tone="${esc(tone)}">${esc(text)}</span>`;

export const notice = (text, tone = "warning") => `<p class="notice" data-tone="${esc(tone)}">${esc(text)}</p>`;

export const empty = (text, more = "") => `<div class="card empty"><p>${esc(text)}</p>${more ? `<p class="hint">${esc(more)}</p>` : ""}</div>`;

export const loading = () => `<p role="status" class="empty">${esc(common("loading"))}</p>`;

/** The reason and a way to try again. The button carries [data-retry]. */
export const failed = (error, text = common("load_failed")) => `<div class="card empty space-y-4">
    <p role="alert" class="text-danger">${accessProblemHtml(error) ?? esc(text)}</p>
    <button type="button" data-retry class="btn">${esc(common("retry"))}</button></div>`;

/** Shows failed() and does it again when asked. */
export function showFailed(holder, error, again, text) {
    holder.innerHTML = failed(error, text);
    holder.querySelector("[data-retry]").addEventListener("click", again);
}

export const skeleton = (lines = 3) => `<div aria-hidden="true" class="card space-y-3">${Array.from({ length: lines }, (_, line) =>
    `<div class="skeleton" style="inline-size: ${[40, 85, 60][line % 3]}%"></div>`).join("")}</div>`;

/** How much of something is taken, in percent. The words beside the bar say it. */
export const meter = (percent, text) => `<span class="block font-semibold tabular-nums">${esc(text)}</span>
    <span aria-hidden="true" class="meter" data-tone="${percent >= 100 ? "danger" : percent >= 75 ? "warning" : "success"}"><span style="inline-size: ${Number(percent)}%"></span></span>`;

/** Figures with their names: [name, value, tone?]. */
export const tiles = (figures) => `<dl class="tiles">${figures.map(([name, value, tone]) =>
    `<div class="tile well"><dt>${esc(name)}</dt><dd ${tone ? `class="text-${tone}"` : ""}><bdi>${esc(value)}</bdi></dd></div>`).join("")}</dl>`;

/**
 * A table whose rows become cards when it is narrow. A row is a list of cells (markup) in the order of `columns`; the
 * first names the row, and a column without a title holds its buttons. `first`: how many are shown before "See all".
 */
export const table = (caption, columns, rows, { first = Infinity } = {}) => `<div class="card card-flush table-box"><table class="data-table"><caption class="sr-only">${esc(caption)}</caption>
    <thead><tr>${columns.map((column) => (column ? `<th scope="col">${esc(column)}</th>` : `<th scope="col" class="cell-end">${esc(common("actions"))}</th>`)).join("")}</tr></thead>
    <tbody>${rows.map((cells, index) => tableRow(columns, cells, index >= first)).join("")}</tbody></table></div>
    ${rows.length > first ? `<button type="button" data-all-rows class="btn mt-3 w-full">${esc(common("see_all", { count: rows.length }))}</button>` : ""}`;

export const tableRow = (columns, cells, isHidden = false) => `<tr ${isHidden ? "hidden" : ""}>${cells.map((cell, index) =>
    `<td ${index === 0 ? 'class="cell-name"' : columns[index] ? `data-label="${esc(columns[index])}"` : 'class="cell-end"'}>${cell}</td>`).join("")}</tr>`;

export const optional = () => ` <span class="font-normal text-muted">(${esc(common("optional"))})</span>`;

/** What a record says: [label, markup, isWide?], two beside each other when there is room. */
export const facts = (items) => `<dl class="grid gap-3 sm:grid-cols-2">${items.map(([label, html, isWide]) =>
    `<div class="min-w-0 ${isWide ? "sm:col-span-2" : ""}"><dt class="text-sm text-muted">${esc(label)}</dt><dd class="break-words">${html}</dd></div>`).join("")}</dl>`;

export const picture = (src, css = "size-16 object-contain", alt = "") => `<img src="${esc(src)}" alt="${esc(alt)}" loading="lazy" class="max-w-full rounded-xl bg-sunken ${css}">`;

export const colorHtml = (value) => `<span class="inline-flex items-center gap-2"><span aria-hidden="true" class="size-6 rounded border border-line" style="background: ${esc(value)}"></span><bdi dir="ltr">${esc(value)}</bdi></span>`;

/** A picture of someone, or the first letter of the name. */
export const avatar = (name, src = null) => src
    ? `<img src="${esc(src)}" alt="" loading="lazy" class="size-12 shrink-0 rounded-full bg-sunken object-cover">`
    : `<span aria-hidden="true" class="flex size-12 shrink-0 items-center justify-center rounded-full bg-sunken text-lg font-bold text-accent-ink">${esc([...(name || "?")][0].toUpperCase())}</span>`;

/** What a press on a [data-do="name"] inside `root` does. A button that is still working does nothing. */
export const onPress = (root, actions) => root.addEventListener("click", (event) => {
    const button = event.target.closest("[data-do]");
    if (button && !button.disabled && button.getAttribute("aria-busy") !== "true") actions[button.dataset.do]?.(button);
});

/** The rest of a table. The keyboard goes on with the first row that was not there. */
document.addEventListener("click", ({ target }) => {
    const button = target.closest("[data-all-rows]");
    if (!button) return;
    const rows = button.previousElementSibling.querySelectorAll("tr[hidden]");
    rows.forEach((row) => { row.hidden = false; });
    rows[0].tabIndex = -1;
    rows[0].focus();
    button.remove();
});
