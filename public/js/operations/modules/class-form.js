// public/js/operations/modules/class-form.js
//
// Adding a class or changing one, in five steps of one form. The server says before saving what will happen to the
// sessions (POST /classes/preview): nothing, new ones, all replaced, or that it is not possible. The step is in the address.

import { openRecordForm } from "./record-dialog.js";
import { modal } from "./shared/dialog.js";
import { bilingualHtml, choiceHtml, errorHtml, fieldHtml, formActions, formAlert, missingFields, showFormError, showProblems, whileBusy } from "./shared/form.js";
import { dateRange, dateText, dayValue, timeRange } from "./shared/format.js";
import { classOptionSource, lookupHtml, wireLookup } from "./shared/lookup.js";
import { notice, tiles } from "./shared/parts.js";
import { richHtml, wireRich } from "./shared/richtext.js";
import { common, esc, joined, localized, translator } from "./shared/text.js";
import { toast } from "./shared/toast.js";

const t = translator("classes");
const PREFIX = "class";
const STEPS = ["information", "schedule", "datetime", "capacity", "review"];
const LAST = STEPS.length - 1;

/** The first step goes without saying. */
const stepName = (index) => (index ? STEPS[index] : "");

/** Without an id: adds one. */
export async function openClassForm(place, id, onSaved) {
    const [record, options] = await modal.load(place, id ? common("edit") : t("create"), () => Promise.all([
        id ? OperationsAPI.getClass(id).then(({ data }) => data) : null, OperationsAPI.getClassOptions().then(({ data }) => data),
    ]));
    record?.trashed ? place.fail() : show(place, record, options, onSaved);
}

function show(place, record, options, onSaved) {
    const form = modal.show(record ? `${common("edit")}: ${localized(record.title)}` : t("create"), formHtml(record, options), { place }).querySelector("form");
    const { elements } = form;
    const next = form.querySelector("[type=submit]");
    const nextText = next.textContent;
    let step = 0;
    let preview = null;

    const section = (index) => form.querySelector(`[data-step="${index}"]`);
    const mode = () => form.querySelector("[name=schedule_mode]:checked").value;
    const days = () => [...form.querySelectorAll("[name=weekdays]:checked")].map((box) => box.value);
    /** Read from the controls, not from FormData: those of a locked schedule are disabled and still count. */
    const payload = () => ({
        title: { en: elements["title[en]"].value.trim(), ar: elements["title[ar]"].value.trim() },
        about: { en: elements["about[en]"].value, ar: elements["about[ar]"].value },
        ...Object.fromEntries(["instructor_id", "class_category_id", "status", "start_date", "end_date", "start_time", "end_time", "total_spots"].map((name) => [name, elements[name].value])),
        schedule_mode: mode(),
        ...(mode() === "weekdays" ? { weekdays: days() } : { recurrence_pattern_id: elements.recurrence_pattern_id.value }),
    });

    /** Each step is one for Back; `push: false` when the browser itself, or a link, led here. */
    const showStep = (index, push = true) => {
        step = index;
        place.set({ step: stepName(index) }, { push });
        STEPS.forEach((_, position) => { section(position).hidden = position !== index; });
        form.querySelectorAll("[data-go]").forEach((button) => (Number(button.dataset.go) === index ? button.setAttribute("aria-current", "step") : button.removeAttribute("aria-current")));
        form.querySelector("[data-previous]").hidden = index === 0;
        if (index === LAST) form.querySelector("[data-review]").innerHTML = reviewHtml(form, payload(), preview, options);
        next.textContent = index < LAST ? nextText : record ? common("save") : t("create_sessions");
        // It would be refused: the review says why.
        next.disabled = index === LAST && (preview.mode === "blocked" || preview.conflict_count > 0);
        form.querySelector(`[data-go="${index}"]`).focus();
    };
    /** Opens the step the first marked field is in. */
    const showErrors = (push = true) => {
        const marked = form.querySelector("[aria-invalid=true], .field-error:not(:empty)")?.closest("[data-step]");
        if (marked && Number(marked.dataset.step) !== step) showStep(Number(marked.dataset.step), push);
        marked?.querySelector("[aria-invalid=true]:not([type=hidden])")?.focus();
    };
    const check = (until, push) => {
        const problems = Object.fromEntries(Object.entries(missingFields(form)).filter(([name]) => Number(form.querySelector(`[data-name="${CSS.escape(name)}"]`).closest("[data-step]").dataset.step) < until));
        if (until > 1 && mode() === "weekdays" && !days().length) problems.weekdays = common("errors.choose");
        if (mode() === "weekdays") delete problems.recurrence_pattern_id;
        const spots = Number(elements.total_spots.value);
        if (until > 3 && !(Number.isInteger(spots) && spots >= 1 && spots <= 999)) problems.total_spots = `1 – 999`;
        const isRight = showProblems(form, problems);
        if (!isRight) showErrors(push);

        return isRight;
    };
    const go = (target, push = true) => {
        if (target < step && push) return place.back({ step: stepName(target) });
        if (target <= step) return showStep(target, push);
        if (!check(target, push)) return;

        return whileBusy(next, async () => {
            // Past the dates the server is asked; for an edit it compares with this class's own sessions.
            if (target > 2) {
                try {
                    preview = (await OperationsAPI.previewClass({ ...payload(), ...(record ? { class_id: record.id } : {}) })).data;
                } catch (error) {
                    showFormError(form, error);
                    return showErrors(push);
                }
            }
            if (form.isConnected) showStep(target, push);
        });
    };

    wireRich(form);
    [["instructor", "instructor_id"], ["category", "class_category_id"]].forEach(([type, name]) => wireLookup(elements[name].closest("[data-lookup]"), classOptionSource(type)));
    form.addEventListener("change", ({ target }) => {
        if (target.name === "schedule_mode") form.querySelectorAll("[data-mode]").forEach((part) => { part.hidden = part.dataset.mode !== target.value; });
    });
    form.addEventListener("click", ({ target }) => {
        const button = target.closest("[data-go], [data-previous], [data-add-instructor]");
        if (!button) return;
        if ("addInstructor" in button.dataset) place.go("new-instructor");
        else go(button.dataset.go ? Number(button.dataset.go) : step - 1);
    });
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        if (step < LAST) return go(step + 1);
        modal.submit(form, async () => {
            await OperationsAPI.saveClass(record?.id ?? null, payload());
            modal.close();
            toast(t("saved"), "success");
            onSaved();
        }, (error) => {
            showFormError(form, error);
            showErrors();
            return true;
        });
    });
    const draft = modal.watch(form, { stamp: record?.updated_at });
    place.opens({ "new-instructor": (at) => openRecordForm(at, "instructors", null, { onSaved: ({ id }) => choose(elements.instructor_id, id) }) });

    /** The step the address names, or the last one before it that still misses something. */
    const follow = async () => {
        const { step: name = "" } = place.params;
        await go(Math.max(0, STEPS.indexOf(name)), false);
        if (!form.isConnected || stepName(step) === name) return;
        place.set({ step: stepName(step) });
        toast(common("place_incomplete"), "info");
    };
    place.onParams = follow;
    draft.restored.then(() => place.params.step && follow());
}

/** Puts a record that was just added into its picker. */
async function choose(control, id) {
    const { data } = await OperationsAPI.records(`instructors/${id}`);
    control.value = id;
    control.dispatchEvent(new CustomEvent("synced", { detail: data.title }));
}

// ─── Markup ──────────────────────────────────────────────────────────────

function formHtml(record, options) {
    const schedule = record?.schedule ?? { mode: "weekdays", weekdays: [], start_date: dayValue(), end_date: dayValue(), start_time: "09:00:00", end_time: "10:00:00" };
    const isLocked = Boolean(record?.is_schedule_locked);
    const field = (name, more) => fieldHtml({ prefix: PREFIX, name, label: t(name), ...more });
    const picker = (name, type, chosen, required) => field(name, { label: t(type), required, control: lookupHtml({
        id: `${PREFIX}-${name}`, name, key: name, value: chosen?.id ?? "", text: chosen?.display_name ?? "", required, placeholder: t(`${type}_placeholder`), describedBy: `${PREFIX}-error-${name}`,
    }) });
    const when = (name, type) => field(name, { type, value: schedule[name], required: true, disabled: isLocked });
    const steps = [
        `${bilingualHtml({ prefix: PREFIX, name: "title", label: t("title_field"), value: record?.title, required: true, max: 255 })}
        <div class="grid gap-4 md:grid-cols-2">
            <div>${picker("instructor_id", "instructor", record?.instructor, false)}
                <button type="button" data-add-instructor class="link min-h-11">+ ${esc(t("add_instructor"))}</button></div>
            ${picker("class_category_id", "category", record?.category, true)}</div>
        ${bilingualHtml({ prefix: PREFIX, name: "about", label: t("description_field"), value: record?.about, wide: true, control: richHtml })}
        ${field("status", { type: "select", value: record?.status ?? "active", required: true, options: options.statuses })}`,

        `${isLocked ? notice(t("schedule_locked")) : ""}
        <fieldset ${isLocked ? "disabled" : ""} class="space-y-5">
            ${choiceHtml({ name: "schedule_mode", label: t("schedule"), value: schedule.mode, options: [{ value: "weekdays", label: t("specific_days") }, { value: "interval", label: t("automated") }] })}
            <fieldset data-mode="weekdays" ${schedule.mode === "weekdays" ? "" : "hidden"}><legend class="label">${esc(t("choose_days"))}</legend>
                <div class="grid grid-cols-2 gap-2 md:grid-cols-4">${options.weekdays.map((day) => `<label class="check-card"><input type="checkbox" name="weekdays" value="${esc(day.value)}" ${(schedule.weekdays ?? []).includes(day.value) ? "checked" : ""} class="check"> ${esc(day.label)}</label>`).join("")}</div>
                ${errorHtml(PREFIX, "weekdays")}</fieldset>
            <div data-mode="interval" ${schedule.mode === "interval" ? "" : "hidden"}>${field("recurrence_pattern_id", { label: t("recurrence"), type: "select", value: schedule.recurrence_pattern_id ?? options.recurrence_patterns[0]?.id, required: true,
                options: options.recurrence_patterns.map((pattern) => ({ value: pattern.id, label: localized(pattern.label) })) })}</div>
        </fieldset>`,

        `${isLocked ? notice(t("schedule_locked")) : ""}
        <div class="grid gap-4 md:grid-cols-2">${when("start_date", "date")}${when("end_date", "date")}${when("start_time", "time")}${when("end_time", "time")}</div>`,

        field("total_spots", { label: t("capacity"), type: "number", value: record?.total_spots ?? 20, required: true, hint: t("capacity_hint"), attributes: 'min="1" max="999" step="1" inputmode="numeric"' }),

        `<div data-review class="space-y-5"></div>`,
    ];

    return `<form novalidate class="space-y-5">
        <ol class="flex flex-wrap gap-2">${STEPS.map((step, index) => `<li><button type="button" data-go="${index}" class="btn btn-sm" ${index === 0 ? 'aria-current="step"' : ""}>${index + 1}. ${esc(t(`step_${step}`))}</button></li>`).join("")}</ol>
        ${formAlert()}
        ${steps.map((html, index) => `<div data-step="${index}" class="space-y-5" ${index === 0 ? "" : "hidden"}>${html}</div>`).join("")}
        <button type="button" data-previous hidden class="link link-back">${esc(common("previous"))}</button>
        ${formActions({ save: common("next") })}</form>`;
}

function reviewHtml(form, values, preview, options) {
    const shown = (name) => form.elements[name].closest("[data-lookup]").querySelector("[role=combobox]").value;
    const repeats = values.schedule_mode === "weekdays"
        ? joined(options.weekdays.filter((day) => values.weekdays.includes(day.value)).map((day) => day.label))
        : localized(options.recurrence_patterns.find((pattern) => pattern.id === Number(values.recurrence_pattern_id))?.label);

    return `<div><h2 class="section-title"><bdi>${esc(values.title.en)}</bdi></h2>${values.title.ar ? `<p lang="ar" dir="rtl" class="text-muted">${esc(values.title.ar)}</p>` : ""}</div>
        ${tiles([
            [t("instructor"), shown("instructor_id") || t("no_instructor")],
            [t("category"), shown("class_category_id") || "—"],
            [t("capacity"), `${values.total_spots} ${t("spots")}`],
            [t("recurrence"), repeats || "—"],
            [t("date_range"), dateRange(values.start_date, values.end_date)],
            [t("time_range"), timeRange(values.start_time, values.end_time)],
        ])}
        <div role="status" class="space-y-3">${previewHtml(preview)}</div>`;
}

/** What saving will do, in the server's words: blocked, unchanged, regenerate or create. */
function previewHtml(preview) {
    const conflicts = preview.conflict_count > 0 ? `<div class="notice" data-tone="danger">
        <p class="font-bold">${preview.mode === "unchanged" ? esc(t("review_activation_conflicts")) : `${preview.conflict_count} ${esc(t("conflicts"))}`}</p>
        <ul class="mt-2 list-disc space-y-1 ps-5">${(preview.conflicts ?? []).map((conflict) => `<li>${esc(conflict.description)}</li>`).join("")}</ul></div>` : "";

    if (preview.mode === "blocked") return notice(`${t("review_blocked_title")}. ${t("review_blocked_body")}`, "danger");
    if (preview.mode === "unchanged") return notice(`${t("review_unchanged_title")}. ${t("review_unchanged_body", { count: preview.existing_sessions ?? 0 })}`, "info") + conflicts;

    const replaced = preview.mode === "regenerate" && preview.existing_sessions > 0
        ? notice([t("review_replaces", { count: preview.existing_sessions }), preview.customised_sessions > 0 ? t("review_customised", { count: preview.customised_sessions }) : ""].join(" ")) : "";

    return `<div class="card space-y-3"><p><b class="text-2xl tabular-nums">${preview.count}</b> ${esc(t("sessions_generated"))}</p>
            <ul class="flex flex-wrap gap-2">${(preview.dates ?? []).map((date) => `<li class="badge" data-tone="muted">${esc(dateText(date))}</li>`).join("")}${preview.has_more_dates ? '<li aria-hidden="true">…</li>' : ""}</ul></div>
        ${replaced}${conflicts || notice(t("no_conflicts"), "success")}`;
}
