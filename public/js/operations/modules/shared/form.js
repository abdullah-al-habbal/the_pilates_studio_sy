// public/js/operations/modules/shared/form.js
//
// Fields, their errors and the buttons under them. A field is named three times: `name` in the request, `data-name` as
// the server names it in its errors ("title.en"), and an id made of the form's prefix.

import { optional } from "./parts.js";
import { toast } from "./toast.js";
import { accessProblemHtml, common, esc, problemText } from "./text.js";

const LANGUAGES = [["en", "english", "ltr"], ["ar", "arabic", "rtl"]];

// ─── Markup ──────────────────────────────────────────────────────────────

/** Where setAlert() writes: what is wrong with the form as a whole. */
export const formAlert = () => '<div data-alert role="alert" class="empty:hidden"></div>';

export const errorHtml = (prefix, name) => `<p id="${prefix}-error-${name}" data-error-for="${name}" class="field-error"></p>`;

export const optionsHtml = (options, value = "") => options.map((option) =>
    `<option value="${esc(option.value)}" ${String(option.value) === String(value ?? "") ? "selected" : ""}>${esc(option.label)}</option>`).join("");

const TYPED_LTR = ["number", "email", "password", "tel", "url", "month"];

/**
 * The control alone. type: text, number, email, tel, url, password, color, month, textarea, select (with `options`), or
 * date, time and datetime (the calendar of pickers.js). `attributes` is more markup for the element.
 */
export function controlHtml({ prefix, name, key = name, type = "text", value = "", options = [], required = false, disabled = false, max = null, rows = 4, dir = "auto", hint = "", placeholder = "", attributes = "" }) {
    const id = `${prefix}-${key}`;
    const shared = `id="${id}" name="${name}" data-name="${key}" aria-describedby="${hint ? `${id}-hint ` : ""}${prefix}-error-${key}" class="input"
        ${required ? "required" : ""} ${disabled ? "disabled" : ""} ${placeholder ? `placeholder="${esc(placeholder)}"` : ""} ${attributes}`;

    if (type === "select") return `<select ${shared}>${optionsHtml(options, value)}</select>`;
    if (type === "textarea") return `<textarea ${shared} dir="${dir}" rows="${rows}" ${max ? `maxlength="${max}"` : ""}>\n${esc(value)}</textarea>`;
    if (["date", "time", "datetime"].includes(type)) return `<input type="text" ${shared} data-operations-picker="${type}" value="${esc(value)}">`;

    const length = max && type !== "number" ? `maxlength="${max}"` : "";
    return `<input type="${type}" ${shared} ${length} autocomplete="${type === "password" ? "new-password" : "off"}" dir="${TYPED_LTR.includes(type) ? "ltr" : dir}" value="${esc(value)}">`;
}

/** Label, control, hint and error. `control` replaces the markup of controlHtml(). */
export function fieldHtml(field) {
    const { prefix, name, key = name, label, hint = "", required = false, disabled = false, control = null } = field;

    return `<div class="min-w-0"><label for="${prefix}-${key}" class="label">${esc(label)}${required || disabled ? "" : optional()}</label>
        ${control ?? controlHtml(field)}
        ${hint ? `<p id="${prefix}-${key}-hint" class="hint">${esc(hint)}</p>` : ""}${errorHtml(prefix, key)}</div>`;
}

/** One box per language, side by side when there is room. `control(field, code)` can replace the box. */
export function bilingualHtml({ prefix, name, label, value = {}, hint = "", required = false, disabled = false, wide = false, control = controlHtml, ...rest }) {
    return `<fieldset><legend class="label">${esc(label)}${required || disabled ? "" : optional()}</legend>
        <div class="grid gap-3 ${wide ? "" : "sm:grid-cols-2"}">${LANGUAGES.map(([code, language, dir]) => {
            const key = `${name}.${code}`;

            return `<div class="min-w-0"><label for="${prefix}-${key}" class="sublabel">${esc(common(language))}</label>
                ${control({ ...rest, prefix, name: `${name}[${code}]`, key, label: `${label} (${common(language)})`, value: value?.[code] ?? "", required, disabled, dir, attributes: `lang="${code}" ${rest.attributes ?? ""}` })}
                ${errorHtml(prefix, key)}</div>`;
        }).join("")}</div>
        ${hint ? `<p class="hint">${esc(hint)}</p>` : ""}</fieldset>`;
}

export const switchHtml = ({ prefix, name, label, value = false, disabled = false, hint = "", attributes = "" }) => `<div>
    <label class="check-row"><input type="checkbox" role="switch" id="${prefix}-${name}" name="${name}" data-name="${name}" value="1" ${value ? "checked" : ""} ${disabled ? "disabled" : ""}
        aria-describedby="${prefix}-error-${name}" class="switch" ${attributes}><span>${esc(label)}</span></label>
    ${hint ? `<p class="hint">${esc(hint)}</p>` : ""}${errorHtml(prefix, name)}</div>`;

export const checkHtml = ({ name, value = "1", label, checked = false, disabled = false, type = "checkbox", attributes = "" }) => `
    <label class="check-row"><input type="${type}" name="${name}" value="${esc(value)}" ${checked ? "checked" : ""} ${disabled ? "disabled" : ""} class="check" ${attributes}> <bdi>${esc(label)}</bdi></label>`;

/** One of a few, all visible: buttons that are really radio buttons, so the arrow keys work. */
export const choiceHtml = ({ name, label, options, value, dir = "" }) => `<fieldset>
    <legend class="label">${esc(label)}</legend>
    <div class="flex flex-wrap gap-2" ${dir ? `dir="${dir}"` : ""}>${options.map((option) => `
        <label class="btn has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-(--focus)">
            <input type="radio" name="${name}" value="${esc(option.value)}" ${String(option.value) === String(value) ? "checked" : ""} class="sr-only">${option.html ?? esc(option.label)}</label>`).join("")}</div>
    </fieldset>`;

/** The end of a form in a dialog: what Dialog.watch() needs to ask about unsaved changes, then Cancel and Save. */
export const formActions = ({ save = common("save"), danger = false } = {}) => `<div>
    <div data-unsaved class="invisible mb-3 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm font-semibold text-warning">${esc(common("unsaved"))}</p>
        <button type="button" data-discard class="btn btn-quiet btn-danger">${esc(common("discard"))}</button>
    </div>
    <div class="actions">
        <button type="button" data-close class="btn">${esc(common("cancel"))}</button>
        <button type="submit" class="btn ${danger ? "btn-danger btn-solid" : "btn-primary"}">${esc(save)}</button>
    </div></div>`;

// ─── Errors ──────────────────────────────────────────────────────────────

/** Answers false when the form has no such field. */
export function setError(form, name, message) {
    const holder = [...form.querySelectorAll("[data-error-for]")].find((el) => el.dataset.errorFor === name);
    if (!holder) return false;
    holder.textContent = message;
    const control = form.querySelector(`[data-name="${CSS.escape(name)}"]`);
    // The calendar shows its own field and hides this one.
    [control, control?.nextElementSibling?.matches(".flatpickr-input") ? control.nextElementSibling : null].forEach((el) =>
        message ? el?.setAttribute("aria-invalid", "true") : el?.removeAttribute("aria-invalid"));

    return true;
}

/** `html` is trusted markup built by the caller; `message` is escaped. */
export function setAlert(form, message, html = "") {
    form.querySelector("[data-alert]").innerHTML = message || html
        ? `<div class="notice" data-tone="danger">${message ? `<p>${esc(message)}</p>` : ""}${html}</div>` : "";
}

/** Whatever is corrected stops being marked, and the sentence above the form goes with the last mark. */
document.addEventListener("input", ({ target }) => {
    const form = target.closest("form");
    const name = target.dataset.name ?? target.name;
    const isMarked = () => form?.querySelector(".field-error:not(:empty)");
    if (!name || !isMarked()) return;
    setError(form, name, "");
    if (!isMarked() && form.querySelector("[data-alert]")) setAlert(form, "");
});

export function clearErrors(form) {
    form.querySelectorAll("[data-error-for]").forEach((el) => setError(form, el.dataset.errorFor, ""));
    setAlert(form, "");
}

const focusFirstError = (form) => {
    const control = [...form.querySelectorAll("[aria-invalid=true]")].find((el) => el.type !== "hidden");
    const folded = control?.closest("details:not([open])");
    if (folded) folded.open = true;
    control?.focus();
};

/** Marks what is known to be wrong without asking the server: { name: message }. True when nothing is. */
export function showProblems(form, problems) {
    const found = Object.entries(problems).filter(([, message]) => message);
    const unplaced = found.filter(([name, message]) => !setError(form, name, message)).map(([, message]) => message);
    if (!found.length) {
        setAlert(form, "");
        return true;
    }
    setAlert(form, [found.length > unplaced.length ? common("errors.fix") : "", ...unplaced].filter(Boolean).join(" "));
    focusFirstError(form);

    return false;
}

/** The required fields that are empty, as problems for showProblems(). */
export const missingFields = (form) => Object.fromEntries([...form.querySelectorAll("[data-name][required]:not(:disabled)")]
    .filter((el) => !el.value.trim()).map((el) => [el.dataset.name, common("errors.required")]));

export const requireFilled = (form) => showProblems(form, missingFields(form));

/** Errors of the server: beside their fields when it named them, above the form otherwise. */
export function showFormError(form, error) {
    const access = accessProblemHtml(error);
    const photo = form.querySelector("[data-photo]")?.dataset;
    if (access) setAlert(form, "", access);
    // The server refused the upload before the application could answer.
    else if (error.status === 413 && photo) showProblems(form, { [photo.photo]: common("errors.image_size", { size: photo.megabytes }) });
    else if (error.status === 422 && error.errors) {
        // Something about the whole request, under a name no field has, is just its own sentence.
        showProblems(form, Object.fromEntries(Object.entries(error.errors).map(([name, messages]) => [name, [messages].flat()[0]])));
    } else setAlert(form, error.status >= 500 ? common("errors.failed") : problemText(error));
}

// ─── Working ─────────────────────────────────────────────────────────────

/** Shows on the button that something runs, and lets it run once however often it is pressed. */
export async function whileBusy(button, action) {
    if (button?.getAttribute("aria-busy") === "true") return;
    button?.setAttribute("aria-busy", "true");
    try {
        return await action();
    } finally {
        button?.removeAttribute("aria-busy");
    }
}

/** The same for a button that is not in a form: a failure is a toast. Answers whether it worked. */
export const attempt = (button, action) => whileBusy(button, async () => {
    try {
        await action();
        return true;
    } catch (error) {
        toast(problemText(error), "error");
        return false;
    }
});

/** A form of the page itself, not of a dialog (those have Dialog.submit). */
export const sendForm = (form, request, onError = () => false) => whileBusy(form.querySelector("[type=submit]"), async () => {
    clearErrors(form);
    try {
        await request();
    } catch (error) {
        if (!onError(error)) showFormError(form, error);
    }
});
