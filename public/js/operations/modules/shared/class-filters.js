// public/js/operations/modules/shared/class-filters.js
//
// Day, instructor and category: how classes are looked for inside a dialog.

import { optionsHtml } from "./form.js";
import { esc, problemText, translator } from "./text.js";
import { toast } from "./toast.js";

const t = translator("classes");

/** The instructors and categories that classes have, as options of a dropdown whose first one means "all". */
async function classOptions() {
    const { data } = await OperationsAPI.getClassOptions();
    const options = (rows, all) => [{ value: "", label: all }, ...(rows ?? []).map(({ id, name }) => ({ value: id, label: name }))];

    return { instructor: options(data.instructors, t("all_instructors")), category: options(data.categories, t("all_categories")) };
}

/** The controls have no `name`: they are not part of the form around them. `from` and `until` limit the day. */
export const classFiltersHtml = (prefix, { date = "", from = "", until = "" } = {}) => `<div data-class-filters class="toolbar">
    <div data-filter-field><label for="${prefix}-date" class="label">${esc(t("date"))}</label>
        <input id="${prefix}-date" data-class-filter="date" type="text" data-operations-picker="date" data-min-date="${esc(from)}" data-max-date="${esc(until)}" value="${esc(date)}" class="input"></div>
    ${["instructor", "category"].map((name) => `<div data-filter-field><label for="${prefix}-${name}" class="label">${esc(t(name))}</label>
        <select id="${prefix}-${name}" data-class-filter="${name}" class="input"><option value="">${esc(t(`all_${name === "category" ? "categories" : "instructors"}`))}</option></select></div>`).join("")}
</div>`;

/**
 * Fills the dropdowns and tells every change: onChange({ date, instructor, category }). Runs once at the start. With a
 * `place`, what is chosen is in its address; `date` is the day that goes without saying.
 */
export function wireClassFilters(root, onChange, { place = null, date = "" } = {}) {
    const holder = root.querySelector("[data-class-filters]");
    const controls = [...holder.querySelectorAll("[data-class-filter]")];
    const chosen = () => Object.fromEntries(controls.map((control) => [control.dataset.classFilter, control.value || null]));
    const tell = () => onChange(chosen());

    holder.addEventListener("change", (event) => {
        event.stopPropagation();
        place?.set({ ...chosen(), ...(chosen().date === date ? { date: "" } : {}) });
        tell();
    });
    // The dropdowns are empty until their options are here; what the address says is known at once.
    controls.filter((control) => control.localName === "select" && place?.params[control.dataset.classFilter]).forEach((select) => {
        select.append(new Option("…", place.params[select.dataset.classFilter], true, true));
    });
    classOptions().then((options) => controls.filter((control) => control.localName === "select").forEach((select) => {
        select.innerHTML = optionsHtml(options[select.dataset.classFilter], select.value);
    })).catch((error) => toast(problemText(error), "error"));
    tell();
}
