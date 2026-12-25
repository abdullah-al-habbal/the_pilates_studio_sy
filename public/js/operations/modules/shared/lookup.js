// public/js/operations/modules/shared/lookup.js
//
// A picker for lists too long for a dropdown: the server searches and sends one page at a time. Follows the ARIA
// combobox pattern: the text field keeps the focus, the arrow keys move through the list, Enter chooses.

import { common as t, esc } from "./text.js";

let serial = 0;

/**
 * `name` is what the form sends (the value). `key` marks the visible field for error messages and "is it filled in".
 */
export function lookupHtml({ id = `lookup-${++serial}`, name = "", key = "", value = "", text = "", label = "", placeholder = "", required = false, disabled = false, describedBy = "", hiddenAttributes = "" }) {
    return `<div data-lookup class="relative font-normal">
        <input type="hidden" data-lookup-value ${name ? `name="${esc(name)}"` : ""} value="${esc(value)}" ${hiddenAttributes} ${disabled ? "disabled" : ""}>
        <input type="text" id="${esc(id)}" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="${esc(id)}-list" autocomplete="off" dir="auto"
            ${label ? `aria-label="${esc(label)}"` : ""} ${key ? `data-name="${esc(key)}"` : ""} ${describedBy ? `aria-describedby="${esc(describedBy)}"` : ""}
            placeholder="${esc(placeholder || t("search"))}" value="${esc(text)}" ${required ? "required" : ""} ${disabled ? "disabled" : ""} class="input pe-11!">
        <button type="button" data-lookup-clear aria-label="${esc(label ? `${t("clear")}: ${label}` : t("clear"))}" ${value && !disabled ? "" : "hidden"}
            class="btn btn-icon btn-sm absolute end-1 top-1">&times;</button>
        <div data-lookup-panel hidden class="menu absolute inset-x-0 top-full z-30 mt-1 max-h-60 w-auto overflow-y-auto overscroll-contain">
            <ul role="listbox" id="${esc(id)}-list" aria-label="${esc(label || t("search"))}"></ul>
            <p data-lookup-message role="status" class="px-4 py-3 text-sm text-muted"></p>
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
                class="menu-item cursor-pointer justify-between data-active:bg-(--accent-soft) aria-selected:font-bold">
                <bdi class="min-w-0 break-words">${esc(item.label)}</bdi>${item.hint ? `<bdi dir="ltr" class="shrink-0 text-xs text-muted">${esc(item.hint)}</bdi>` : ""}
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
        hidden.dispatchEvent(new Event("change", { bubbles: true }));
        field.dispatchEvent(new Event("input", { bubbles: true }));
        onPick(item);
    };

    const choose = (index) => {
        const item = state.items[index];
        if (!item) return;
        close();
        set(item);
    };

    // Its value was changed from outside: by "Reset filters", or by Back. `detail` is its text.
    hidden.addEventListener("synced", ({ detail }) => {
        state.text = field.value = hidden.value ? detail ?? field.value : "";
        clear.hidden = !hidden.value;
    });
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
export async function clientSource(search, _page, cursor) {
    const { data, meta } = await OperationsAPI.getClientsCursor(search, cursor);

    return {
        items: data.map((user) => ({ value: user.id, label: user.fullname ?? "—", hint: user.phone_number })),
        more: Boolean(meta.has_more && meta.next_cursor),
        cursor: meta.next_cursor,
    };
}

/** Clients who can be added to a class of the schedule: `purpose` is walkin or waitlist. `skip()` answers ids to leave out. */
export const peopleSource = (sessionId, purpose, skip = () => []) => async (search, page) => {
    const { data, meta: { pagination } } = await OperationsAPI.findSchedulePeople(sessionId, { for: purpose, search, page, except: skip().join(",") || null });

    return { items: data.map((user) => ({ value: user.id, label: user.fullname ?? "—", hint: user.phone_number })), more: pagination.current_page < pagination.total_pages };
};

/** `instructor` or `category` of a class. */
export const classOptionSource = (type) => async (search, page) => {
    const { data, meta: { pagination } } = await OperationsAPI.searchClassOptions(type, { search, page });

    return { items: data.map((item) => ({ value: item.id, label: item.display_name })), more: pagination.current_page < pagination.total_pages };
};
