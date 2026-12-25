// public/js/operations/modules/shared/filters.js
//
// Filters that are not those of a List: the address holds what differs from how they are at first. Every control says
// which one it is with data-param; boxes with the same name are one filter, `currencies=USD,EUR` ("-": none of them).

import { common } from "./text.js";
import { toast } from "./toast.js";

const NONE = "-";
const isBox = ({ type }) => type === "checkbox" || type === "radio";

/** Shows what the address says, and `run()`s now and after every change. */
export async function filtersInPlace(place, root, run) {
    const all = Map.groupBy([...root.querySelectorAll("[data-param]")], ({ dataset }) => dataset.param);
    const read = () => Object.fromEntries([...all].map(([name, controls]) =>
        [name, isBox(controls[0]) ? controls.filter((box) => box.checked).map((box) => box.value).join(",") : controls[0].value]));
    const first = read();
    const changes = () => Object.fromEntries(Object.entries(read()).map(([name, value]) => [name, value === first[name] ? "" : value || NONE]));

    const show = () => {
        // The ends of a range limit each other: free, until both are set.
        all.forEach(([{ _flatpickr: picker, dataset }]) => {
            picker?.set("minDate", dataset.minDate ?? null);
            picker?.set("maxDate", dataset.maxDate ?? null);
        });
        all.forEach((controls, name) => {
            const value = place.params[name] ?? first[name];
            const [control] = controls;
            if (isBox(control)) controls.forEach((box) => { box.checked = value.split(",").includes(box.value); });
            else if (control._flatpickr) control._flatpickr.setDate(value);
            else control.value = value;
        });
        // A link with a date or a choice that does not exist: without it.
        const shown = changes();
        if (![...all.keys()].some((name) => shown[name] !== (place.params[name] ?? ""))) return;
        place.set(shown);
        toast(common("link_adjusted"), "info");
    };

    place.onParams = () => {
        show();
        run();
    };
    root.addEventListener("change", () => {
        place.set(changes(), { push: true });
        run();
    });
    // The calendars of pickers.js are there as soon as this script is done.
    await Promise.resolve();
    if (place.isOpen) place.onParams();
}
