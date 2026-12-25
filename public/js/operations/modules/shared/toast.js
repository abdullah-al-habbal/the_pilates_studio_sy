// public/js/operations/modules/shared/toast.js

import { common, esc } from "./text.js";

/** Behind an open dialog nothing can be seen, pressed or read out: messages then belong inside it. */
const place = (selector) => ([...document.querySelectorAll("dialog.dialog[open]")].at(-1) ?? document.body).querySelector(`:scope > ${selector}`);

/** What dialog.js puts in every dialog; the page itself has the same (layouts/operations). */
export const messagePlaces = `
    <div data-toasts class="toasts sticky bottom-0 z-30 px-4 pb-4 empty:hidden"></div>
    <div data-announce="polite" role="status" aria-live="polite" class="sr-only"></div>
    <div data-announce="assertive" role="alert" aria-live="assertive" class="sr-only"></div>`;

/**
 * Reads a message to screen readers without moving the focus. `urgent` interrupts. The places are there before and are
 * emptied afterwards, so each message is read once and the same one can be read again later.
 */
export function announce(message, urgent = false) {
    // A short wait keeps the message from being lost when the focus moves, or a dialog closes, at the same moment.
    setTimeout(() => {
        const region = place(`[data-announce="${urgent ? "assertive" : "polite"}"]`);
        if (!region) return;
        clearTimeout(region.clearTimer);
        region.textContent = message;
        region.clearTimer = setTimeout(() => { region.textContent = ""; }, 5000);
    }, 200);
}

const TONES = { success: "success", error: "danger", warning: "warning", info: "info" };

/** type: success, error, warning or info. Messages can carry names staff typed: always text. */
export function toast(message, type = "info") {
    const note = document.createElement("div");
    note.className = "toast";
    note.dataset.tone = TONES[type];
    note.innerHTML = `<span class="min-w-0 [overflow-wrap:anywhere]">${esc(message)}</span>
        <button type="button" aria-label="${esc(common("close"))}" class="btn btn-icon btn-sm">&times;</button>`;
    note.querySelector("button").addEventListener("click", () => note.remove());
    place("[data-toasts]").append(note);
    announce(message, type === "error" || type === "warning");
    // Something that went wrong takes longer to read.
    setTimeout(() => note.remove(), type === "error" || type === "warning" ? 10_000 : 5000);
}

/** When a dialog closes, what it still says moves to what is behind it. */
export const moveToasts = (dialog) => place("[data-toasts]").append(...dialog.querySelector(":scope > [data-toasts]").childNodes);
