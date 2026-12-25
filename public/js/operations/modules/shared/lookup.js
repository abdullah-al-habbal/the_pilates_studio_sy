// public/js/operations/modules/shared/lookup.js
//
// A picker for lists too long for a dropdown: the server searches and sends one page at a time. Follows the ARIA
// combobox pattern: the text field keeps the focus, the arrow keys move through the list, Enter chooses.

import { INPUT, esc, translator } from "./records.js";

const t = translator("records");
let serial = 0;

/**
 * `name` is what the form sends (the value). `key` marks the visible field for error messages and "is it filled in".
 */
export function lookupHtml({ id = `lookup-${++serial}`, name = "", key = "", value = "", text = "", label = "", placeholder = "", required = false, disabled = false, describedBy = "", hiddenAttributes = "", css = INPUT }) {
    return `<div data-lookup class="relative font-normal">
        <input type="hidden" data-lookup-value ${name ? `name="${esc(name)}"` : ""} value="${esc(value)}" ${hiddenAttributes} ${disabled ? "disabled" : ""}>
        <input type="text" id="${esc(id)}" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="${esc(id)}-list" autocomplete="off" dir="auto"
            ${label ? `aria-label="${esc(label)}"` : ""} ${key ? `data-name="${esc(key)}"` : ""} ${describedBy ? `aria-describedby="${esc(describedBy)}"` : ""}
            placeholder="${esc(placeholder || t("search"))}" value="${esc(text)}" ${required ? "required" : ""} ${disabled ? "disabled" : ""} class="${css} ltr:!pr-11 rtl:!pl-11">
        <button type="button" data-lookup-clear aria-label="${esc(label ? `${t("clear")}: ${label}` : t("clear"))}" ${value && !disabled ? "" : "hidden"}
            class="absolute end-1 top-1 h-9 w-9 rounded-lg text-xl leading-none hover:bg-slate-100 dark:hover:bg-slate-800">&times;</button>
        <div data-lookup-panel hidden class="absolute inset-x-0 top-full z-30 mt-1 max-h-60 overflow-y-auto overscroll-contain rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 shadow-lg">
            <ul role="listbox" id="${esc(id)}-list" aria-label="${esc(label || t("search"))}"></ul>
            <p data-lookup-message role="status" class="px-4 py-3 text-sm text-slate-600 dark:text-slate-300"></p>
        </div>
    </div>`;
}

/**
 * source(search, page, cursor) answers { items: [{ value, label, hint? }], more, cursor? }.
 * onPick(item | null) runs after a choice or after clearing. `keep: false` empties the field after each choice, for
 * choosing several one after another.
 */
export function wireLookup(box, source, { onPick = () => {}, keep = true } = {}) {
    const hidden = box.querySelector("[data-lookup-value]");
    const field = box.querySelector("[role=combobox]");
    const clear = box.querySelector("[data-lookup-clear]");
    const panel = box.querySelector("[data-lookup-panel]");
    const list = box.querySelector("[role=listbox]");
    const message = box.querySelector("[data-lookup-message]");
    const state = { items: [], active: -1, page: 0, more: false, cursor: null, loading: false, request: 0, timer: null, text: field.value };

    const isOpen = () => !panel.hidden;

    const setActive = (index) => {
        state.active = index;
        [...list.children].forEach((option, position) => {
            option.toggleAttribute("data-active", position === index);
            if (position === index) option.scrollIntoView({ block: "nearest" });
        });
        index < 0 ? field.removeAttribute("aria-activedescendant") : field.setAttribute("aria-activedescendant", list.children[index].id);
    };

    const render = () => {
        list.innerHTML = state.items.map((item, index) => `
            <li role="option" id="${esc(field.id)}-option-${index}" data-index="${index}" aria-selected="${String(item.value) === hidden.value}"
                class="flex min-h-11 cursor-pointer items-center justify-between gap-3 px-4 py-2 text-sm hover:bg-primary-50 dark:hover:bg-primary-900/30 data-active:bg-primary-100 dark:data-active:bg-primary-900/60 aria-selected:font-bold">
                <bdi class="min-w-0 break-words">${esc(item.label)}</bdi>${item.hint ? `<bdi dir="ltr" class="shrink-0 text-xs text-slate-500 dark:text-slate-400">${esc(item.hint)}</bdi>` : ""}
            </li>`).join("");
        setActive(Math.min(state.active, state.items.length - 1));
    };

    const say = (text) => {
        message.textContent = text;
        message.hidden = !text;
    };

    /** Only the newest request may fill the list. */
    async function load(page) {
        const request = ++state.request;
        state.loading = true;
        if (page === 1 && !state.items.length) say(t("loading"));

        try {
            const found = await source(field.value.trim() === state.text.trim() ? "" : field.value.trim(), page, page === 1 ? null : state.cursor);
            if (request !== state.request) return;
            Object.assign(state, { page, more: Boolean(found.more), cursor: found.cursor ?? null, items: page === 1 ? found.items : [...state.items, ...found.items] });
            if (page === 1) state.active = -1;
            render();
            say(state.items.length ? "" : t("no_matches"));
        } catch {
            if (request !== state.request) return;
            if (page === 1) {
                state.items = [];
                render();
            }
            say(t("load_failed"));
        } finally {
            if (request === state.request) state.loading = false;
        }
    }

    const open = () => {
        if (isOpen() || field.disabled) return;
        panel.hidden = false;
        field.setAttribute("aria-expanded", "true");
        load(1);
    };

    const close = () => {
        clearTimeout(state.timer);
        state.request++;
        state.loading = false;
        panel.hidden = true;
        field.setAttribute("aria-expanded", "false");
        setActive(-1);
    };

    const set = (item) => {
        hidden.value = item && keep ? item.value : "";
        state.text = item && keep ? item.label : "";
        field.value = state.text;
        clear.hidden = !hidden.value;
        hidden.dispatchEvent(new Event("input", { bubbles: true }));
        field.dispatchEvent(new Event("input", { bubbles: true }));
        onPick(item);
    };

    const choose = (index) => {
        const item = state.items[index];
        if (!item) return;
        close();
        set(item);
    };

    field.addEventListener("click", open);
    field.addEventListener("input", (event) => {
        if (!event.isTrusted || event.isComposing) return;
        clearTimeout(state.timer);
        state.timer = setTimeout(() => (isOpen() ? load(1) : open()), 300);
    });
    field.addEventListener("compositionend", () => (isOpen() ? load(1) : open()));

    field.addEventListener("keydown", (event) => {
        if (event.isComposing) return;
        const { key } = event;

        if (key === "ArrowDown" || key === "ArrowUp") {
            event.preventDefault();
            if (!isOpen()) return open();
            if (!state.items.length) return;
            const next = state.active + (key === "ArrowDown" ? 1 : -1);
            if (next >= state.items.length - 1 && state.more && !state.loading) load(state.page + 1);
            setActive(Math.min(Math.max(next, 0), state.items.length - 1));
        } else if (key === "Enter") {
            // Never sends the form around it.
            event.preventDefault();
            if (isOpen()) choose(state.active);
        } else if (key === "Escape" && isOpen()) {
            // Closes the list only, not the dialog it is in.
            event.preventDefault();
            event.stopPropagation();
            close();
            field.value = state.text;
        }
    });

    // A text that was not chosen from the list is not a choice: the last one comes back, or none when it was emptied.
    field.addEventListener("blur", () => {
        close();
        if (!field.value.trim() && hidden.value) set(null);
        else field.value = state.text;
    });

    // Pressing on the list must not take the focus from the field.
    panel.addEventListener("mousedown", (event) => event.preventDefault());
    panel.addEventListener("scroll", () => {
        if (!state.loading && state.more && panel.scrollTop + panel.clientHeight >= panel.scrollHeight - 60) load(state.page + 1);
    });
    list.addEventListener("click", (event) => {
        const option = event.target.closest("[data-index]");
        if (option) choose(Number(option.dataset.index));
    });
    clear.addEventListener("click", () => {
        set(null);
        field.focus();
    });
}

/** Clients, by name, phone or email. */
export const clientSource = (options = {}) => async (search, page, cursor) => {
    const { data, meta } = await OperationsAPI.getClientsCursor(search, cursor, 20, options);

    return {
        items: (data ?? []).map((user) => ({ value: user.id, label: user.fullname ?? "—", hint: user.phone_number })),
        more: Boolean(meta?.has_more && meta?.next_cursor),
        cursor: meta?.next_cursor,
    };
};

/** `instructor` or `category` of a class. */
export const classOptionSource = (type) => async (search, page) => {
    const { data, meta } = await OperationsAPI.searchClassOptions(type, { search, page, perPage: 20 });

    return { items: (data ?? []).map((item) => ({ value: item.id, label: item.display_name })), more: meta.current_page < meta.last_page };
};
