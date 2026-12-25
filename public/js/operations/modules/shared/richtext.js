// public/js/operations/modules/shared/richtext.js
//
// A small editor for formatted text. The hidden textarea is what the form sends; the server cleans the markup.

import { confirm } from "./dialog.js";
import { fieldHtml } from "./form.js";
import { openPlaces, topPlace } from "./place.js";
import { common, esc } from "./text.js";

/** Plain text from before formatting keeps its line breaks. */
const markup = (value) => (/<[a-z][\s\S]*>/i.test(value ?? "") ? value : esc(value).replace(/\n/g, "<br>"));

/** Same arguments as controlHtml() of form.js, and `label`. */
export function richHtml({ prefix, name, key = name, label, value = "", dir = "auto", disabled = false, required = false }) {
    const tool = (command, text, name, argument = "") => `<button type="button" data-command="${command}" data-argument="${argument}" ${name ? `aria-label="${esc(name)}"` : ""} class="btn btn-sm" ${disabled ? "disabled" : ""}>${text}</button>`;

    return `<div data-rich class="space-y-2">
        <div class="flex flex-wrap gap-1" role="toolbar" aria-label="${esc(common("formatting"))}">
            ${tool("bold", "<b>B</b>", common("bold"))}${tool("italic", "<i>I</i>", common("italic"))}${tool("underline", "<u>U</u>", common("underline"))}
            ${tool("formatBlock", esc(common("heading")), "", "h2")}${tool("formatBlock", esc(common("subheading")), "", "h3")}${tool("formatBlock", esc(common("paragraph")), "", "p")}
            ${tool("insertUnorderedList", esc(common("bullets")))}${tool("insertOrderedList", esc(common("numbers")))}
            ${tool("createLink", esc(common("link")))}${tool("removeFormat", esc(common("clear_format")))}
        </div>
        <div id="${prefix}-${key}" contenteditable="${!disabled}" role="textbox" aria-multiline="true" aria-label="${esc(label)}" aria-describedby="${prefix}-error-${key}" dir="${dir}"
            class="input prose min-h-40 max-h-96 overflow-y-auto">${markup(value)}</div>
        <textarea name="${name}" data-name="${key}" ${required ? "required" : ""} hidden>${esc(value)}</textarea>
    </div>`;
}

/** The editor a link is for, and the words that were selected in it. */
let selection = null;

export function wireRich(root) {
    root.addEventListener("input", (event) => {
        const editor = event.target.closest("[data-rich] [contenteditable]");
        if (editor) editor.closest("[data-rich]").querySelector("textarea").value = editor.textContent.trim() || editor.querySelector("img, li") ? editor.innerHTML : "";
    });
    // draft.js has put back what was typed.
    root.querySelectorAll("[data-rich] textarea").forEach((area) => area.addEventListener("synced", () => {
        area.closest("[data-rich]").querySelector("[contenteditable]").innerHTML = markup(area.value);
    }));
    // A press on the toolbar must not take the focus: the selected words would be forgotten.
    root.addEventListener("mousedown", (event) => {
        if (event.target.closest("[data-command]")) event.preventDefault();
    });
    root.addEventListener("click", (event) => {
        const button = event.target.closest("[data-command]");
        if (!button) return;
        const editor = button.closest("[data-rich]").querySelector("[contenteditable]");
        const { command } = button.dataset;
        editor.focus();
        if (command !== "createLink") return run(editor, command, button.dataset.argument || null);
        selection = { editor, range: getSelection().rangeCount ? getSelection().getRangeAt(0).cloneRange() : null };
        topPlace().go(`link:${editorsOf(topPlace()).indexOf(editor)}`);
    });
}

const editorsOf = (place) => [...(place.dialog?.body.querySelectorAll("[data-rich] [contenteditable]") ?? [])];

function run(editor, command, argument) {
    document.execCommand(command, false, argument);
    editor.dispatchEvent(new Event("input", { bubbles: true }));
}

/** The place "link:0": a link for the first editor of the form below. */
export async function askForLink(place, index) {
    const editor = editorsOf(openPlaces().at(-2))[index];
    if (!editor) return place.fail();
    const address = await linkAddress(place);
    if (!address) return;
    editor.focus();
    if (selection?.editor === editor && selection.range) {
        getSelection().removeAllRanges();
        getSelection().addRange(selection.range);
    }
    run(editor, "createLink", address);
}

const linkAddress = (place) => confirm({
    place,
    title: common("link"),
    action: common("add_row"),
    danger: false,
    fields: fieldHtml({ prefix: "link", name: "address", label: common("link_address"), value: "https://", required: true, dir: "ltr" }),
    collect: (form) => {
        const address = form.elements.address.value.trim();
        if (!/^(https?:\/\/.|mailto:.|tel:.)/i.test(address)) throw new Error(common("errors.link"));

        return address;
    },
});
