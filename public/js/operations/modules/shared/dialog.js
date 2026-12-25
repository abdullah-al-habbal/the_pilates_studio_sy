// public/js/operations/modules/shared/dialog.js
//
// Every dialog of the panel. A native modal <dialog>: the browser keeps the focus inside, closes it on Esc and makes the
// rest of the page unreachable. This adds what all of them share: the frame, a press outside, unsaved changes, and the
// focus going back to the button that opened it.

import { clearErrors, formAlert, showFormError, whileBusy } from "./form.js";
import { selectorOf } from "./focus.js";
import { moveToasts, messagePlaces } from "./toast.js";
import { common, esc } from "./text.js";

/** Open dialogs, the one on top last. */
const open = [];

/** Safari does not focus a pressed button. */
let pressed = null;
document.addEventListener("click", (event) => { pressed = event.target.closest?.("button, a, summary") ?? null; }, true);

function focusBack(element, selector) {
    let target = element?.isConnected && !element.disabled ? element : selector ? document.querySelector(selector) : null;
    // Inside a menu that has closed meanwhile.
    const menu = target?.closest("details:not([open])");
    if (menu && !target.matches("summary")) target = menu.querySelector("summary");
    (target ?? document.getElementById("tab-content-container"))?.focus({ preventScroll: true });
}

export class Dialog {
    #element = null;
    #opener = null;
    #initial = null;
    #form = null;
    #isChanged = null;
    #pressedOutside = false;
    #isShown = false;

    /** Changes when it shows something else or closes: a late answer can tell that it is no longer wanted. */
    version = 0;
    /** Something is being saved: the result must stay visible, so nothing closes it. */
    busy = false;
    /** Selector of what gets the focus after closing, when that is not the button that opened it. */
    returnTo = null;
    /** Runs instead of giving the focus back: another screen is about to open. */
    #after = null;

    constructor(id, { size = "md", onClosed = () => {}, onClick = () => {} } = {}) {
        Object.assign(this, { id, size, onClosed, onClick });
    }

    get element() {
        if (this.#element) return this.#element;

        const el = document.createElement("dialog");
        el.id = this.id;
        el.className = "dialog";
        el.dataset.size = this.size;
        el.setAttribute("aria-labelledby", `${this.id}-title`);
        el.innerHTML = `
            <div class="dialog-head">
                <div class="flex items-center justify-between gap-4">
                    <h1 id="${this.id}-title" tabindex="-1" class="section-title"></h1>
                    <button type="button" data-close aria-label="${esc(common("close"))}" class="btn btn-icon -me-2">&times;</button>
                </div>
                <button type="button" data-back class="link link-back" hidden></button>
            </div>
            <div class="dialog-body"></div>${messagePlaces}`;

        // Esc and the back gesture. A closed file picker also fires `cancel`, and it bubbles.
        el.addEventListener("cancel", (event) => {
            if (event.target === el && !this.#mayClose()) event.preventDefault();
        });
        // Told a moment later: by then it may be open again.
        el.addEventListener("close", () => el.open || this.#closed());
        // Letting go outside after selecting text inside is not a press outside; neither is a press on the scroll bar.
        const outside = (event) => {
            const box = el.getBoundingClientRect();
            return event.target === el && (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom);
        };
        el.addEventListener("pointerdown", (event) => { this.#pressedOutside = outside(event); });
        el.addEventListener("click", (event) => {
            if (outside(event)) {
                if (this.#pressedOutside) this.requestClose();
            } else if (event.target.closest("[data-close]")) this.requestClose();
            else if (event.target.closest("[data-discard]")) this.close();
            else this.onClick(event);
        });

        return (this.#element = el);
    }

    get isOpen() {
        return Boolean(this.#element?.open);
    }

    get body() {
        return this.element.querySelector(".dialog-body");
    }

    /**
     * Opens it, or replaces what it shows. `title` is text, `body` is markup. `back` = { label, run } adds the way back
     * to what was shown before. The keyboard stays on the same control when it is still there, else goes to [autofocus]
     * or the title. Answers the element around the body: listeners on it go away with it.
     */
    show(title, body, { back = null, size = this.size } = {}) {
        const el = this.element;
        el.dataset.size = size;
        const focusedId = this.body.contains(document.activeElement) ? document.activeElement.id : "";
        this.#unwatch();
        this.version += 1;

        const fresh = document.createElement("div");
        fresh.className = "dialog-body";
        fresh.innerHTML = body;
        this.body.replaceWith(fresh);
        el.querySelector("h1").textContent = title;
        const way = el.querySelector("[data-back]");
        way.hidden = !back;
        way.textContent = back?.label ?? "";
        way.onclick = back ? () => { if (this.#mayClose()) back.run(); } : null;

        if (!el.open) {
            this.#opener = [document.body, null].includes(document.activeElement) ? pressed : document.activeElement;
            this.returnTo = selectorOf(this.#opener);
            document.body.append(el); // The one opened last is the last in the page: toast.js relies on it.
            el.showModal();
            this.#isShown = true;
            open.push(this);
        }
        const same = focusedId ? document.getElementById(focusedId) : null;
        (same && !same.disabled ? same : fresh.querySelector("[autofocus]") ?? el.querySelector("h1")).focus({ preventScroll: true });
        if (!same) el.scrollTop = 0;

        return fresh;
    }

    close() {
        if (!this.isOpen) return;
        this.#element.close();
        this.#closed();
    }

    /** What the close button, Esc and a press outside do. */
    requestClose() {
        this.#after = null;
        if (this.#mayClose()) this.close();
    }

    #mayClose() {
        if (this.busy) return false;
        if (!this.isDirty()) return true;
        this.#askToDiscard();

        return false;
    }

    #closed() {
        if (!this.#isShown) return;
        this.#isShown = false;
        const [opener, after] = [this.#opener, this.#after];
        this.#unwatch();
        this.version += 1;
        this.busy = false;
        this.#opener = this.#after = null;
        open.splice(open.indexOf(this), 1);
        moveToasts(this.#element);
        this.body.replaceChildren();
        this.onClosed();
        after ? after() : focusBack(selectorOf(opener) === this.returnTo ? opener : null, this.returnTo);
    }

    // ─── Unsaved changes ─────────────────────────────────────────────────

    /**
     * Call once the form is filled: from here on nothing typed is lost without asking. Needs formActions() in it.
     * `isChanged` decides instead of a comparison of every named control.
     */
    watch(form, isChanged = null) {
        this.#form = form;
        this.#isChanged = isChanged;
        // The calendar of pickers.js rewrites its dates as soon as this script is done: that is not a change.
        this.#initial = null;
        queueMicrotask(() => { if (this.#form === form) this.#initial = this.#snapshot(); });
        addEventListener("beforeunload", this.#warn);
        form.addEventListener("input", () => {
            this.#after = null; // Typing again means staying.
            this.#showUnsaved(false);
        });
    }

    #unwatch() {
        removeEventListener("beforeunload", this.#warn);
        this.#form = null;
    }

    #warn = (event) => {
        if (this.isDirty()) event.preventDefault();
    };

    #snapshot() {
        return JSON.stringify([...this.#form.elements].filter((el) => el.name).map((el) =>
            [el.name, el.type === "checkbox" || el.type === "radio" ? el.checked : el.type === "file" ? el.files.length : el.value]));
    }

    isDirty() {
        return Boolean(this.#form) && (this.#isChanged ? this.#isChanged() : this.#snapshot() !== this.#initial);
    }

    /** Its space is reserved, so showing it never moves Cancel or Save under the pointer. */
    #showUnsaved(visible) {
        this.#form?.querySelector("[data-unsaved]")?.classList.toggle("invisible", !visible);
    }

    #askToDiscard() {
        this.#showUnsaved(true);
        this.#form.querySelector("[data-discard]").focus();
    }

    /** Before another screen opens. False: stay; `proceed` runs if the changes are discarded. */
    leave(proceed) {
        if (this.busy) return false;
        this.#after = proceed;
        if (!this.#mayClose()) return false;
        this.#after = () => {};
        this.close();

        return true;
    }

    /**
     * Sends a form of this dialog, once. While `request` runs nothing closes the dialog; when it fails, everything typed
     * stays and the reason is shown. `onError` answers true when it has shown the reason itself.
     */
    async submit(form, request, onError = () => false) {
        if (this.busy) return;
        this.busy = true;
        this.#showUnsaved(false);
        clearErrors(form);
        await whileBusy(form.querySelector("[type=submit]"), async () => {
            try {
                await request();
            } catch (error) {
                if (this.isOpen && !onError(error)) showFormError(form, error);
            }
        });
        this.busy = false;
    }
}

/** Asked by tabs.js before it opens another screen. */
export const leaveDialogs = (proceed) => [...open].reverse().every((dialog) => dialog.leave(proceed));

/** For everything about one client, a sale, a class…: one dialog whose contents change. */
export const modal = new Dialog("modal", { size: "lg" });

/**
 * Asks before something is done. Answers false, or what `collect(form)` returns (true without it).
 *
 * `text` is a sentence, `fields` more markup. collect may throw an Error: its message is shown and the question stays.
 * `run(answer)` does the thing while the question is still open, so a refusal is read where it was asked.
 * `instead` = { label, run }: a milder thing to do, offered as the main button.
 */
export function confirm({ title, text = "", action, danger = true, fields = "", collect = () => true, run = null, instead = null }) {
    return new Promise((resolve) => {
        let answer = false;
        const dialog = new Dialog("confirm", { size: "sm", onClosed: () => { dialog.element.remove(); resolve(answer); } });
        const body = dialog.show(title, `<form novalidate class="space-y-4">
            ${text ? `<p id="confirm-text">${esc(text)}</p>` : ""}
            ${formAlert()}
            ${fields}
            <div class="actions">
                <button type="button" data-close data-confirm-no class="btn">${esc(common("cancel"))}</button>
                ${instead ? `<button type="button" data-instead class="btn btn-primary">${esc(instead.label)}</button>` : ""}
                <button type="submit" class="btn ${danger ? "btn-danger btn-solid" : "btn-primary"}">${esc(action)}</button>
            </div></form>`);
        if (text) dialog.element.setAttribute("aria-describedby", "confirm-text");

        const form = body.querySelector("form");
        const finish = (value, request) => dialog.submit(form, async () => {
            await request?.(value);
            answer = value;
            dialog.close();
        });
        form.addEventListener("submit", (event) => {
            event.preventDefault();
            try {
                finish(collect(form), run);
            } catch (error) {
                showFormError(form, error);
                form.querySelector("input, textarea, select")?.focus();
            }
        });
        form.querySelector("[data-instead]")?.addEventListener("click", () => finish(true, instead.run));
        // The first field, or the safe answer.
        (form.querySelector("input:not([type=hidden]), textarea, select") ?? form.querySelector("[data-confirm-no]")).focus();
    });
}
