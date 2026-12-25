// public/js/operations/modules/shared/dialog.js
//
// Every dialog of the panel. A native modal <dialog>: the browser keeps the focus inside, closes it on Esc and makes the
// rest of the page unreachable. This adds what all of them share: the frame, a press outside, unsaved changes, and the
// focus going back to the button that opened it. What it shows is a place of the address (place.js).

import { Draft } from "./draft.js";
import { clearErrors, formAlert, showFormError, whileBusy } from "./form.js";
import { selectorOf } from "./focus.js";
import { loading, showFailed } from "./parts.js";
import { dialogClosed } from "./place.js";
import { moveToasts, messagePlaces } from "./toast.js";
import { common, esc } from "./text.js";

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
    /** The place it shows. */
    #place = null;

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
     * Opens it, or replaces what it shows, for a `place`. `title` is text, `body` is markup. `back` = { label, run } adds
     * the way back; without `run` it leads to the place this one was opened from. The keyboard stays on the same control
     * when it is still there, else goes to [autofocus] or the title. Answers the element around the body: listeners on it
     * go away with it.
     */
    show(title, body, { place = this.#place, back = null, size = this.size } = {}) {
        const el = this.element;
        this.#place = place;
        el.dataset.size = size;
        const focusedId = this.body.contains(document.activeElement) ? document.activeElement.id : "";
        this.#unwatch();

        const fresh = document.createElement("div");
        fresh.className = "dialog-body";
        fresh.innerHTML = body;
        this.body.replaceWith(fresh);
        el.querySelector("h1").textContent = title;
        const way = el.querySelector("[data-back]");
        way.hidden = !back;
        way.textContent = back?.label ?? "";
        way.onclick = back ? () => { if (this.#mayClose()) back.run ? back.run() : place.close(); } : null;

        if (!el.open) {
            this.#opener = [document.body, null].includes(document.activeElement) ? pressed : document.activeElement;
            this.returnTo = selectorOf(this.#opener);
            document.body.append(el); // The one opened last is the last in the page: toast.js relies on it.
            el.showModal();
            this.#isShown = true;
        }
        place?.isShownBy(this);
        const same = focusedId ? document.getElementById(focusedId) : null;
        (same && !same.disabled ? same : fresh.querySelector("[autofocus]") ?? el.querySelector("h1")).focus({ preventScroll: true });
        if (!same) el.scrollTop = 0;

        return fresh;
    }

    /**
     * Loads what a place shows. Something that is gone or not allowed leads back to where it was opened from. Any other
     * failure is shown here, to try again. `isQuiet`: nothing is shown until it is there.
     */
    load(place, title, request, { back = null, text, isQuiet = false } = {}) {
        if (!isQuiet) this.show(title, loading(), { place, back });

        return new Promise((resolve) => {
            const ask = async () => {
                const answer = await place.load(request, (error) => {
                    this.show(title, "", { place, back });
                    showFailed(this.body, error, () => {
                        this.body.innerHTML = loading();
                        ask();
                    }, text);
                });
                if (answer !== undefined) resolve(answer);
            };
            ask();
        });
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
        this.busy = false;
        this.#opener = this.#after = this.#place = null;
        moveToasts(this.#element);
        this.body.replaceChildren();
        dialogClosed(this, Boolean(after));
        this.onClosed();
        after ? after() : focusBack(selectorOf(opener) === this.returnTo ? opener : null, this.returnTo);
    }

    // ─── Unsaved changes ─────────────────────────────────────────────────

    /**
     * Keeps what is typed in the form through a refresh (draft.js), and puts back what was kept. Call it once the form is
     * filled. Answers the Draft: `draft.part()` keeps what is not a named control, `await draft.restored` waits for it.
     */
    keep(form, { stamp = null } = {}) {
        const draft = new Draft(form, this.#place, { stamp });
        // The calendar of pickers.js rewrites its dates as soon as this script is done: that is not a change.
        draft.restored = Promise.resolve().then(() => {
            if (this.#form === form) this.#initial = this.#snapshot();
            if (form.isConnected) draft.restore();
        });

        return draft;
    }

    /**
     * keep(), and from here on nothing typed is lost without asking. Needs formActions() in the form. `isChanged` decides
     * instead of a comparison of every named control.
     */
    watch(form, { isChanged = null, stamp = null } = {}) {
        this.#form = form;
        this.#isChanged = isChanged;
        this.#initial = null;
        addEventListener("beforeunload", this.#warn);
        form.addEventListener("input", () => {
            this.#after = null; // Typing again means staying.
            this.#showUnsaved(false);
        });

        return this.keep(form, { stamp });
    }

    #unwatch() {
        removeEventListener("beforeunload", this.#warn);
        this.#form = null;
    }

    /** A refresh keeps the rest. */
    #warn = (event) => {
        if (this.#form.querySelector("[type=password]")?.value || [...this.#form.querySelectorAll("[type=file]")].some((el) => el.files.length)) event.preventDefault();
    };

    #snapshot() {
        return JSON.stringify([...this.#form.elements].filter((el) => el.name).map((el) =>
            [el.name, el.type === "checkbox" || el.type === "radio" ? el.checked : el.type === "file" ? el.files.length : el.value]));
    }

    isDirty() {
        return Boolean(this.#form && (this.#isChanged || this.#initial)) && (this.#isChanged ? this.#isChanged() : this.#snapshot() !== this.#initial);
    }

    /** Its space is reserved, so showing it never moves Cancel or Save under the pointer. */
    #showUnsaved(visible) {
        this.#form?.querySelector("[data-unsaved]")?.classList.toggle("invisible", !visible);
    }

    #askToDiscard() {
        this.#showUnsaved(true);
        this.#form.querySelector("[data-discard]").focus();
    }

    /** Asked by place.js before another place opens. False: stay; `proceed` runs if the changes are discarded. */
    mayLeave(proceed) {
        if (this.busy) return false;
        this.#after = proceed;
        if (!this.#mayClose()) return false;
        this.#after = null;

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

/** For everything about one client, a sale, a class…: one dialog whose contents change. */
export const modal = new Dialog("modal", { size: "lg" });

/**
 * Asks before something is done: the question is a `place` of its own. Answers false, or what `collect(form)` returns
 * (true without it).
 *
 * `text` is a sentence, `fields` more markup. collect may throw an Error: its message is shown and the question stays.
 * `run(answer)` does the thing while the question is still open, so a refusal is read where it was asked.
 * `instead` = { label, run }: a milder thing to do, offered as the main button.
 */
export function confirm({ place, title, text = "", action, danger = true, fields = "", collect = () => true, run = null, instead = null }) {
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
            </div></form>`, { place });
        if (text) dialog.element.setAttribute("aria-describedby", "confirm-text");

        const form = body.querySelector("form");
        dialog.keep(form);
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
