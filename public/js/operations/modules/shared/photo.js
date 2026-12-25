// public/js/operations/modules/shared/photo.js
//
// Choosing pictures: what may be sent, and a look at them before they are.

import { errorHtml, setError } from "./form.js";
import { picture } from "./parts.js";
import { common, esc } from "./text.js";

const TYPES = ["image/jpeg", "image/png", "image/webp"];

/**
 * One picture (`current` = its address, `removable` adds "remove") or, with `many`, several more. `extra` is markup
 * above. The input is only visually hidden: its label is the button.
 */
export function photoHtml({ prefix, name, label, current = null, many = false, removable = true, megabytes, hint = "", extra = "" }) {
    const id = `${prefix}-${name}`;

    return `<fieldset data-photo="${name}" data-megabytes="${megabytes}" data-current="${esc(current)}"><legend class="label">${label}</legend>${extra}
        <div class="flex flex-wrap items-center gap-3">
            <div data-preview class="flex flex-wrap gap-2 empty:hidden">${current ? picture(current) : ""}</div>
            <label class="btn has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-(--focus)">
                <input id="${id}" name="${name}${many ? "[]" : ""}" data-name="${name}" type="file" ${many ? "multiple" : ""} accept="${TYPES.join(",")}" aria-describedby="${id}-hint ${prefix}-error-${name}" class="sr-only">
                ${esc(common(many ? "add_photos" : current ? "replace_photo" : "upload_photo"))}</label>
            ${current && removable && !many ? `<label class="check-row"><input type="checkbox" name="remove_${name}" value="1" class="check"> ${esc(common("remove_photo"))}</label>` : ""}
        </div>
        <p id="${id}-hint" class="hint">${esc([common("photo_hint", { size: megabytes }), hint].filter(Boolean).join(" "))}</p>${errorHtml(prefix, name)}</fieldset>`;
}

/** Checks and shows what is chosen in every photoHtml() of the form. Answers a function that frees the pictures. */
export function wirePhotos(form, { bytes, megabytes }) {
    const urls = [];

    form.addEventListener("change", (event) => {
        const holder = event.target.closest("[data-photo]");
        if (!holder) return;
        const input = holder.querySelector("[type=file]");
        const remove = holder.querySelector(`[name="remove_${holder.dataset.photo}"]`);
        const preview = holder.querySelector("[data-preview]");

        if (event.target === remove) {
            if (remove.checked) input.value = "";
        } else if (event.target === input) {
            const files = [...input.files];
            const problem = files.some((file) => !TYPES.includes(file.type)) ? common("errors.image_type")
                : files.some((file) => file.size > bytes) ? common("errors.image_size", { size: megabytes }) : "";
            if (problem) input.value = "";
            setError(form, holder.dataset.photo, problem);
            if (remove && input.files.length) remove.checked = false;
        } else return;

        const chosen = [...input.files].map((file) => {
            urls.push(URL.createObjectURL(file));
            return urls.at(-1);
        });
        const { current } = holder.dataset;
        preview.innerHTML = (chosen.length ? chosen : current ? [current] : []).map((src) => picture(src)).join("");
        preview.classList.toggle("opacity-30", Boolean(remove?.checked));
    });

    return () => urls.splice(0).forEach((url) => URL.revokeObjectURL(url));
}

/** An untouched file input would send an empty file. */
export function photoFormData(form) {
    const body = new FormData(form);
    form.querySelectorAll("[data-photo] [type=file]").forEach((input) => input.files.length || body.delete(input.name));

    return body;
}
