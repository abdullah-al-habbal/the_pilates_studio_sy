// public/js/operations/modules/shared/list.js
//
// Every list the server searches, filters, sorts and pages. Its markup is <x-operations.list> (or listHtml() in a
// dialog): ids that begin with the list's name. Its state is in the address, so refresh and Back bring it back.

import { keepFocus } from "./focus.js";
import { empty, failed, skeleton } from "./parts.js";
import { common, esc } from "./text.js";
import { toast } from "./toast.js";

const PAGE_SIZES = [10, 20, 50, 100];

/**
 * The same markup as <x-operations.search> and <x-operations.list>, for a list that script draws. `filters` and
 * `folded` are fields around a [data-control]; `folded` go behind the "Filters" button. `action` is a button beside them.
 */
export const listParts = (name, { search = common("search"), filters = "", folded = "", action = "", bulk = false } = {}) => `
    <search class="block space-y-3">
        <div class="toolbar"><div data-search><label for="${name}-search" class="label">${esc(search)}</label>
            <input id="${name}-search" type="search" enterkeyhint="search" autocomplete="off" maxlength="100" dir="auto" class="input"></div>${filters}
            ${folded ? `<button type="button" data-filters-toggle aria-expanded="false" aria-controls="${name}-filters" class="btn">${esc(common("filters"))}</button>` : ""}
            ${filters || folded ? `<button type="button" data-filters-reset hidden class="btn btn-quiet">${esc(common("reset"))}</button>` : ""}${action}</div>
        ${folded ? `<div id="${name}-filters" hidden class="card toolbar">${folded}</div>` : ""}
    </search>
    <p id="${name}-summary" role="status" class="text-sm text-muted"></p>
    ${bulk ? `<div id="${name}-bulk"></div>` : ""}
    <div id="${name}-list" data-list></div>
    <nav id="${name}-pages" aria-label="${esc(common("pages"))}" class="pager"></nav>`;

export const listHtml = (name, options) => `<div data-list-root class="space-y-4">${listParts(name, options)}</div>`;

/** The checkbox of one row. */
export const selectBox = (id, label, checked) => `<label class="flex size-11 shrink-0 items-center justify-center -ms-3">
    <input type="checkbox" data-select="${id}" ${checked ? "checked" : ""} aria-label="${esc(`${common("select")}: ${label}`)}" class="check"></label>`;

export class List {
    rows = [];
    meta = null;
    selected = new Set();
    #request = 0;
    /** The newest request, until it is answered. */
    #loading = null;
    #timer = null;

    /**
     * source(params)    asks the server; answers { data, meta: { pagination } }
     * item(row, list)   the markup inside one <li>, or the <tr> of a table when `columns` says how many it has
     * place             the place it is on (place.js): its state is kept in the address of that place
     * defaults          filters and sorting that are on without choosing: they stay out of the address
     * fixed             names of what is always chosen (the day of a schedule): not a filter, and "Reset" keeps it
     * folded            names of the filters in the panel that a button unfolds
     * bulk(list)        what can be done with several: [{ key, label, tone }], and onBulk(key, ids, button)
     */
    constructor(name, options) {
        Object.assign(this, { name, layout: "space-y-3", itemClass: "card", sizes: PAGE_SIZES, size: 20, columns: 0, place: null, defaults: {}, fixed: [], folded: [], bulk: () => [], onBulk: () => {}, emptyText: common("empty"), failedText: common("load_failed"), summary: null, drawn: () => {} }, options);
        this.root = this.#part("list").closest("[data-list-root]") ?? this.#part("list").parentElement;
        this.params = this.#clean(this.place?.params ?? {});
        if (this.place) this.place.onParams = (params) => this.isShown() && this.restore(params);
        this.#wire();
        this.#syncControls();
        this.#holder.innerHTML = this.columns ? `<tr><td colspan="${this.columns}">${skeleton(6)}</td></tr>` : skeleton().repeat(3);
    }

    #part(suffix) {
        return document.getElementById(`${this.name}-${suffix}`);
    }

    get #holder() {
        return this.#part("list");
    }

    isShown() {
        return this.root.isConnected;
    }

    /** Once it has been loaded: what the server says about the list. Null when that failed. */
    async ready() {
        await (this.#loading ?? this.load());

        return this.meta;
    }

    /** The row a link points to: on the page that is shown, or asked for by itself. Undefined when there is none. */
    async row(id) {
        await (this.#loading ?? this.load());
        const shown = this.rows.find((row) => row.id === id);
        if (shown) return shown;
        const { data } = await this.source({ ...this.defaults, id, page: 1, per_page: 1 });

        return data.find((row) => row.id === id);
    }

    /**
     * Selects the rows a link names ("4,7") and answers their ids: only ones that can be seen, so that nothing is done
     * to a record nobody has looked at.
     */
    async select(names) {
        await (this.#loading ?? this.load());
        const ids = names.split(",").map(Number);
        this.selected = new Set(this.rows.map((row) => row.id).filter((id) => ids.includes(id)));
        this.#holder.querySelectorAll("[data-select]").forEach((box) => { box.checked = this.selected.has(Number(box.dataset.select)); });
        this.#drawBulk();

        return [...this.selected];
    }

    /** What a control shows: what was chosen, or its default. */
    value(name) {
        return this.params[name] ?? this.defaults[name] ?? "";
    }

    isFiltered() {
        return Object.keys(this.params).some((name) => !["page", "per_page", "sort", ...this.fixed].includes(name));
    }

    /** Without empty values and defaults: that is what the address holds. */
    #clean({ folds, ...params }) {
        const defaults = { page: "1", per_page: String(this.size), ...this.defaults };

        return Object.fromEntries(Object.entries(params).map(([name, value]) => [name, String(value ?? "")]).filter(([name, value]) =>
            name in this.defaults || value !== "" ? value !== (defaults[name] ?? "") : false));
    }

    /** Changes something and loads: set({ status: "active" }). Anything but turning the page starts at page 1. */
    set(changes, { push = true } = {}) {
        this.params = this.#clean({ ...this.params, ...("page" in changes ? {} : { page: 1 }), ...changes });
        this.selected.clear();
        this.place?.replace(this.params, { push });
        this.synced?.(this);

        return this.load();
    }

    reset() {
        clearTimeout(this.#timer);
        const { sort, per_page } = this.params;
        const fixed = Object.fromEntries(this.fixed.map((name) => [name, this.params[name]]));
        this.params = {};
        const loaded = this.set({ ...fixed, sort: sort ?? this.defaults.sort ?? "", per_page: per_page ?? this.size });
        this.#syncControls();

        return loaded;
    }

    restore(params) {
        clearTimeout(this.#timer);
        const before = JSON.stringify(this.params);
        this.params = this.#clean(params);
        if (JSON.stringify(this.params) === before) return;
        this.selected.clear();
        this.#syncControls();
        this.load();
    }

    /** Only the newest request may change the page. The previous rows stay, dimmed, until its answer arrives. */
    load() {
        this.#loading = this.#load();

        return this.#loading;
    }

    async #load() {
        if (!this.isShown()) return;
        const request = ++this.#request;
        const holder = this.#holder;
        const isStale = () => request !== this.#request || !this.isShown();
        holder.setAttribute("aria-busy", "true");
        this.#markFilters();

        try {
            const { data, meta } = await this.source({ page: 1, per_page: this.size, ...this.defaults, ...this.params });
            if (isStale()) return;
            const { pagination } = meta;
            // The last row of the last page is gone.
            if (!data.length && pagination.current_page > 1 && pagination.total) return this.set({ page: pagination.total_pages }, { push: false });
            Object.assign(this, { rows: data, meta });
            // What was left open and the server has chosen (today): from now on the address says it too.
            if (meta.chosen) {
                this.params = this.#clean({ ...this.params, ...meta.chosen });
                this.place?.replace(this.params);
                this.#syncControls();
            }
            this.#draw();
        } catch (error) {
            if (isStale()) return;
            // A link with a filter or a page that does not exist: the list without them.
            if (error.status === 422 && Object.keys(this.params).length) {
                toast(common("link_adjusted"), "info");
                const wrong = Object.keys(error.errors ?? {}).filter((name) => name in this.params);
                this.params = wrong.length ? Object.fromEntries(Object.entries(this.params).filter(([name]) => !wrong.includes(name))) : {};
                this.#syncControls();
                return this.set({}, { push: false });
            }
            console.error("List failed:", error);
            this.rows = [];
            this.#message(failed(error, this.failedText));
            holder.querySelector("[data-retry]").addEventListener("click", () => this.load());
            this.#part("pages").replaceChildren();
            this.#part("summary")?.replaceChildren();
            this.#drawBulk();
        } finally {
            if (request === this.#request) holder.removeAttribute("aria-busy");
        }
    }

    #message(html) {
        this.#holder.innerHTML = this.columns ? `<tr><td colspan="${this.columns}">${html}</td></tr>` : html;
    }

    #draw() {
        const { rows, meta, selected } = this;
        [...selected].forEach((id) => rows.some((row) => row.id === id) || selected.delete(id));

        keepFocus(this.#holder, () => {
            if (!rows.length) this.#message(empty(this.isFiltered() ? common("no_matches") : this.emptyText));
            else if (this.columns) this.#holder.innerHTML = rows.map((row) => this.item(row, this)).join("");
            else this.#holder.innerHTML = `<ul class="${this.layout}">${rows.map((row) => `<li class="${this.itemClass}">${this.item(row, this)}</li>`).join("")}</ul>`;
        });

        const summary = this.#part("summary");
        if (summary) summary.textContent = this.summary?.(this) ?? common("results", { count: meta.pagination.total });
        this.#drawPager(meta.pagination);
        this.#drawBulk();
        this.drawn(this);
    }

    /** The keyboard stays on the button that was pressed, or on the other one when that has nowhere left to go. */
    #drawPager({ current_page: page, total_pages: pages, total, per_page: size }) {
        const holder = this.#part("pages");
        const pressed = holder.contains(document.activeElement) ? document.activeElement.dataset : null;
        const button = (way, target, off) => `<button type="button" data-page="${target}" data-way="${way}" class="btn" ${off ? "disabled" : ""}>${esc(common(way))}</button>`;

        holder.innerHTML = (pages > 1 ? button("previous", page - 1, page <= 1)
            + `<span class="tabular-nums">${esc(common("page_of", { page, total: pages }))}</span>`
            + button("next", page + 1, page >= pages) : "")
            + (this.sizes.length && total > Math.min(...this.sizes) ? `<label class="flex items-center gap-2">${esc(common("per_page"))}
                <select data-page-size class="input">${this.sizes.map((option) => `<option ${option === size ? "selected" : ""}>${option}</option>`).join("")}</select></label>` : "");

        if (!pressed) return;
        const target = "pageSize" in pressed ? holder.querySelector("[data-page-size]")
            : holder.querySelector(`[data-way="${pressed.way}"]:not(:disabled)`) ?? holder.querySelector("[data-way]:not(:disabled)");
        target?.focus({ preventScroll: true });
    }

    /** "Select all" above the list and, once something is selected, what can be done with it. */
    #drawBulk() {
        const holder = this.#part("bulk");
        if (!holder) return;
        const actions = this.rows.length ? this.bulk(this) : [];
        if (!actions.length) return holder.replaceChildren();
        const { selected } = this;
        const all = selected.size === this.rows.length;
        const focused = holder.contains(document.activeElement);

        holder.innerHTML = `<div class="flex flex-wrap items-center gap-2">
            <label class="check-row"><input type="checkbox" data-select-all ${all ? "checked" : ""} class="check"> ${esc(common("select_all"))}</label>
            ${selected.size ? `<span role="status" class="text-sm">${esc(common("selected", { count: selected.size }))}</span>
                ${actions.map(({ key, label, tone }) => `<button type="button" data-bulk="${esc(key)}" class="btn ${tone === "danger" ? "btn-danger" : ""}">${esc(label)}</button>`).join("")}` : ""}</div>`;
        const box = holder.querySelector("[data-select-all]");
        box.indeterminate = !all && selected.size > 0;
        if (focused) box.focus();
    }

    // ─── Controls ────────────────────────────────────────────────────────

    #wire() {
        const { root } = this;
        const search = this.#part("search");
        const schedule = () => {
            clearTimeout(this.#timer);
            this.#timer = setTimeout(() => {
                const text = search.value.trim();
                if (this.isShown() && text !== this.value("search")) this.set({ search: text }, { push: false });
            }, 300);
        };
        // While a keyboard composes a word the text is unfinished: search when the word is committed.
        search?.addEventListener("compositionstart", () => clearTimeout(this.#timer));
        search?.addEventListener("compositionend", schedule);
        search?.addEventListener("input", (event) => event.isComposing || schedule());

        root.addEventListener("change", ({ target }) => {
            const { control, select } = target.dataset;
            if (control) this.set({ [control]: target.value });
            else if (target.matches("[data-page-size]")) this.set({ per_page: target.value });
            else if (select) {
                target.checked ? this.selected.add(Number(select)) : this.selected.delete(Number(select));
                this.#drawBulk();
            } else if (target.matches("[data-select-all]")) {
                this.rows.forEach((row) => (target.checked ? this.selected.add(row.id) : this.selected.delete(row.id)));
                this.#holder.querySelectorAll("[data-select]").forEach((box) => { box.checked = target.checked; });
                this.#drawBulk();
            }
        });
        root.addEventListener("click", ({ target }) => {
            const button = target.closest("button");
            if (!button || button.disabled) return;
            const { page, bulk } = button.dataset;
            if (page) this.set({ page }).then(() => this.#showTop());
            else if (bulk) this.onBulk(bulk, [...this.selected], button);
            else if ("filtersReset" in button.dataset) {
                this.reset();
                root.querySelector("[data-filters-toggle]")?.focus();
            } else if ("filtersToggle" in button.dataset) this.#unfold(button.getAttribute("aria-expanded") !== "true");
        });
    }

    #unfold(isOpen) {
        const toggle = this.root.querySelector("[data-filters-toggle]");
        if (!toggle) return;
        toggle.setAttribute("aria-expanded", String(isOpen));
        document.getElementById(toggle.getAttribute("aria-controls")).hidden = !isOpen;
    }

    /** The pager is under the list: after turning the page, the first row is what to look at. */
    #showTop() {
        if (this.#holder.getBoundingClientRect().top < 0) this.#holder.scrollIntoView({ block: "start" });
    }

    #syncControls() {
        const search = this.#part("search");
        if (search) search.value = this.value("search");
        this.root.querySelectorAll("[data-control]").forEach((control) => {
            const value = this.value(control.dataset.control);
            if (control.value === value) return;
            control.value = value;
            control._flatpickr?.setDate(value);
            control.dispatchEvent(new CustomEvent("synced")); // For lookup.js: its text belongs to the value.
        });
        // What filters the list is never hidden when the list opens.
        if (this.folded.some((name) => name in this.params)) this.#unfold(true);
        this.synced?.(this);
    }

    /** The button of the folded filters says how many of them are on. */
    #markFilters() {
        const toggle = this.root.querySelector("[data-filters-toggle]");
        const reset = this.root.querySelector("[data-filters-reset]");
        const on = this.folded.filter((name) => name in this.params).length;
        if (toggle) toggle.textContent = on ? common("filters_on", { count: on }) : common("filters");
        if (reset) reset.hidden = !this.isFiltered();
    }
}
