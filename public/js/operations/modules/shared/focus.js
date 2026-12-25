// public/js/operations/modules/shared/focus.js
//
// Finding a control again after its part of the page was drawn anew: lists do that while a dialog is open.

/** Null when nothing in particular has the focus. */
export function selectorOf(element) {
    if (!element || element === document.body) return null;
    if (element.id) return `#${CSS.escape(element.id)}`;
    const names = element.getAttributeNames().filter((name) => name.startsWith("data-"));

    return names.length ? element.localName + names.map((name) => `[${name}="${CSS.escape(element.getAttribute(name))}"]`).join("") : null;
}

/** Draws `holder` anew with the keyboard on the same control, or on another one of the same record. */
export function keepFocus(holder, draw) {
    const active = holder.contains(document.activeElement) ? document.activeElement : null;
    const selector = selectorOf(active);
    const id = active?.dataset.id;
    draw();
    if (!active) return;
    const target = (selector && holder.querySelector(`${selector}:not(:disabled)`)) ?? (id && holder.querySelector(`[data-id="${id}"]:not(:disabled)`));
    target?.focus({ preventScroll: true });
}
