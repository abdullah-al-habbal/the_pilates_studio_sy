// public/js/operations/modules/shared/draft.js
//
// What is typed but not saved yet stays in this browser tab: after a refresh, a change of language or signing in again
// it is back in its form. It is never in the address. Saving, discarding or closing the form forgets it, and so does
// signing out. Passwords and chosen files are never kept.

import { common } from "./text.js";
import { toast } from "./toast.js";

const PREFIX = "operations-draft:";
/** Two people can use one browser: each finds only their own. */
const mine = () => `${PREFIX}${document.body.dataset.user ?? ""}:`;
const keyOf = (place) => `${mine()}${location.pathname}#${place.path}`;
const keys = () => Object.keys(sessionStorage).filter((key) => key.startsWith(PREFIX));

/** Of this place and of everything that was opened from it. */
export const forgetDraft = (place) => keys().filter((key) => key === keyOf(place) || key.startsWith(`${keyOf(place)}/`))
    .forEach((key) => sessionStorage.removeItem(key));

/** What is kept for a place besides named controls, before its form is there. */
export function keptParts(place) {
    try {
        return JSON.parse(sessionStorage.getItem(keyOf(place)))?.parts ?? {};
    } catch {
        return {};
    }
}

export function initDrafts() {
    keys().filter((key) => !key.startsWith(mine())).forEach((key) => sessionStorage.removeItem(key));
    document.addEventListener("operations:left", ({ detail }) => forgetDraft(detail));
    document.querySelectorAll("[data-sign-out]").forEach((form) => form.addEventListener("submit", () =>
        keys().forEach((key) => sessionStorage.removeItem(key))));
}

/** The controls that can be kept, each with a name of its own: one name can stand for several boxes. */
function controlsOf(form) {
    const seen = {};

    return [...form.elements].filter((el) => el.name && !el.disabled && !/password/.test(`${el.type} ${el.name}`) && !["file", "submit", "button"].includes(el.type) && el.localName !== "fieldset")
        .map((el) => {
            const isBox = el.type === "checkbox" || el.type === "radio";
            const name = isBox ? `${el.name}=${el.value}` : el.name;
            seen[name] = (seen[name] ?? -1) + 1;

            return { el, isBox, key: `${name}#${seen[name]}` };
        });
}

const textOf = (el) => el.closest("[data-lookup]")?.querySelector("[role=combobox]") ?? null;
const valueOf = ({ el, isBox }) => (isBox ? el.checked : el.value);

function fill({ el, isBox }, [value, text]) {
    if (isBox) el.checked = value;
    else if (el._flatpickr) el._flatpickr.setDate(value);
    else el.value = value;
    // For lookup.js and richtext.js: what is shown belongs to the value.
    el.dispatchEvent(new CustomEvent("synced", { detail: text }));
}

export class Draft {
    #form;
    #place;
    #stamp;
    #initial = null;
    #parts = new Map();
    #kept;
    #isRestoring = false;

    /** `stamp` changes when someone else saves the record: then what comes back was typed over an older one. */
    constructor(form, place, { stamp = null } = {}) {
        this.#form = form;
        this.#place = place;
        this.#stamp = stamp === null ? null : String(stamp);
        try {
            this.#kept = JSON.parse(sessionStorage.getItem(keyOf(place)));
        } catch {
            this.#kept = null;
        }
        const save = () => this.save();
        form.addEventListener("input", save);
        form.addEventListener("change", save);
    }

    /** Something came back, or will as soon as the form is filled. */
    get isKept() {
        return this.#kept !== null;
    }

    /** What is not a named control: chosen rows, lines of a payment. `read()` answers it; this answers what was kept. */
    part(name, read) {
        this.#parts.set(name, read);

        return this.#kept?.parts?.[name];
    }

    /** Once the form is filled with what is stored: puts back what was typed over it. */
    restore() {
        this.#initial = new Map(controlsOf(this.#form).map((control) => [control.key, valueOf(control)]));
        if (!this.#kept) return;
        const typed = controlsOf(this.#form).filter(({ key }) => Object.hasOwn(this.#kept.values, key));
        this.#isRestoring = true;
        typed.forEach((control) => fill(control, this.#kept.values[control.key]));
        typed.forEach(({ el }) => ["input", "change"].forEach((type) => el.dispatchEvent(new Event(type, { bubbles: true }))));
        this.#isRestoring = false;
        if (typed.length && this.#kept.stamp !== this.#stamp) toast(common("draft_outdated"), "warning");
    }

    save() {
        if (!this.#initial || this.#isRestoring || !this.#form.isConnected) return;
        const values = Object.fromEntries(controlsOf(this.#form).filter((control) => valueOf(control) !== this.#initial.get(control.key))
            .map((control) => [control.key, [valueOf(control), textOf(control.el)?.value]]));
        // A part that is not on the page yet stays as it was kept.
        const parts = { ...this.#kept?.parts, ...Object.fromEntries([...this.#parts].map(([name, read]) => [name, read()])) };
        try {
            sessionStorage.setItem(keyOf(this.#place), JSON.stringify({ stamp: this.#stamp, values, parts }));
        } catch {
            // Full, or not allowed: the form works, only a refresh would lose it.
        }
    }

    /** It is saved: the next one starts empty. */
    drop() {
        this.#kept = null;
        forgetDraft(this.#place);
    }
}
