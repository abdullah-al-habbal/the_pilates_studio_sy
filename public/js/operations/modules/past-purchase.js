// public/js/operations/modules/past-purchase.js
//
// Recording a package that was bought in the past, with the classes the client already came to or missed:
// when and at which rate, then the classes, then a look at everything before it is saved. The step is in the address,
// what was chosen in the draft of the place.

import { packageHtml } from "./package-card.js";
import { classFiltersHtml, wireClassFilters } from "./shared/class-filters.js";
import { modal } from "./shared/dialog.js";
import { keptParts } from "./shared/draft.js";
import { fieldHtml, formActions, formAlert, showProblems } from "./shared/form.js";
import { currencyById, currencyOptions, dateText, dayValue, defaultCurrencyId, plainRate, timeRange } from "./shared/format.js";
import { empty, loading, notice, onPress, showFailed, tiles } from "./shared/parts.js";
import { common, esc, translator } from "./shared/text.js";
import { toast } from "./shared/toast.js";

const t = translator("historical_backfill");
const PREFIX = "past";

/** context = { client, back, done }: see client-details.js. */
export function openPastPurchase(place, item, context) {
    const kept = keptParts(place).purchase;
    /**
     * `marks`: class session id → attended or missed. `known`: the marked classes, for the last look. `key`: the same
     * purchase, however often it is sent.
     */
    const purchase = { date: "", currencyId: defaultCurrencyId(), rate: "", key: crypto.randomUUID(), ...kept, marks: new Map(kept?.marks), known: new Map(kept?.known) };
    const steps = { "": whenStep, classes: classesStep, review: reviewStep };

    const draw = () => {
        const { step = "" } = place.params;
        // A link from someone else, or an old one: what these steps are about is not chosen here.
        if (!Object.hasOwn(steps, step) || (step && !purchase.date)) {
            place.set(NO_STEP);
            toast(common("place_incomplete"), "info");
            return draw();
        }
        steps[step](place, item, purchase, context);
    };
    place.onParams = draw;
    place.opens({});
    draw();
}

/** The first step; the filters of the second one go with it. */
const NO_STEP = { step: "", date: "", instructor: "", category: "" };

function goTo(place, step) {
    place.set({ ...NO_STEP, step }, { push: true });
    place.onParams();
}

/** Keeps what was chosen so far, whatever step it was chosen in. */
function keep(form, purchase) {
    const draft = modal.keep(form);
    draft.part("purchase", () => ({ ...purchase, marks: [...purchase.marks], known: [...purchase.known].filter(([id]) => purchase.marks.has(id)) }));

    return draft;
}

const count = (purchase, kind) => [...purchase.marks.values()].filter((mark) => mark === kind).length;
const remaining = (item, purchase) => item.total_credits - purchase.marks.size;
const currentRate = (currencyId) => plainRate(currencyById(currencyId)?.exchange_rate ?? 1);

function show(place, step, html, { client }, back) {
    const steps = `<ol class="flex flex-wrap gap-2 text-sm">${[1, 2, 3].map((number) =>
        `<li ${number === step ? 'aria-current="step"' : ""} class="badge" data-tone="${number === step ? "info" : number < step ? "success" : "muted"}">${number}. ${esc(t(`step_${number}_label`))}</li>`).join("")}</ol>`;

    return modal.show(`${t("trigger_button")}: ${client.name}`, `<div class="space-y-5">${steps}${html}</div>`, { place, back });
}

const summaryHtml = (item, purchase) => tiles([
    [t("summary_attended"), count(purchase, "attended"), "success"],
    [t("summary_missed"), count(purchase, "missed"), "warning"],
    [t("summary_remaining"), remaining(item, purchase)],
    [t("summary_total"), item.total_credits],
]);

// ─── 1. When, and in which currency ──────────────────────────────────────

function whenStep(place, item, purchase, context) {
    const form = show(place, 1, `<form novalidate class="space-y-5">
        ${formAlert()}
        ${packageHtml(item)}
        <div class="grid gap-4 md:grid-cols-3">
            ${fieldHtml({ prefix: PREFIX, name: "purchased_at", type: "date", label: t("purchased_at_label"), value: purchase.date, required: true, attributes: `data-max-date="${dayValue()}"` })}
            ${fieldHtml({ prefix: PREFIX, name: "currency_id", type: "select", label: t("currency_label"), value: purchase.currencyId, required: true, options: currencyOptions() })}
            ${fieldHtml({ prefix: PREFIX, name: "exchange_rate_snapshot", type: "number", label: t("exchange_rate_label"), value: purchase.rate, placeholder: currentRate(purchase.currencyId), attributes: 'step="0.000001" min="0.000001" inputmode="decimal"' })}
        </div>
        <p class="hint">${esc(t("exchange_rate_hint"))}</p>
        ${formActions({ save: common("next") })}</form>`, context, context.back).querySelector("form");
    const { purchased_at: date, currency_id: currency, exchange_rate_snapshot: rate } = form.elements;

    const draft = keep(form, purchase);
    currency.addEventListener("change", () => { rate.placeholder = currentRate(currency.value); });
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        if (!showProblems(form, {
            purchased_at: date.value ? "" : t("error_date_required"),
            exchange_rate_snapshot: rate.value && !(Number(rate.value) > 0) ? common("errors.number") : "",
        })) return;
        // The date decides which classes can be marked.
        if (date.value !== purchase.date) Object.assign(purchase, { marks: new Map(), known: new Map() });
        Object.assign(purchase, { date: date.value, currencyId: Number(currency.value), rate: rate.value });
        draft.save();
        goTo(place, "classes");
    });
}

// ─── 2. The classes ──────────────────────────────────────────────────────

function classesStep(place, item, purchase, context) {
    const state = { rows: [], filters: {}, cursor: null, request: 0 };
    const body = show(place, 2, `<form novalidate class="space-y-5"><div data-totals></div>
        <p class="text-muted">${esc(t("step_2_hint"))}</p>
        ${classFiltersHtml(PREFIX, { date: place.params.date, from: purchase.date, until: dayValue() })}
        <div data-classes data-list class="space-y-3"></div>
        <div class="actions"><button type="submit" class="btn btn-primary">${esc(common("next"))}</button></div></form>`,
        context, { label: t("step_1_label"), run: () => place.back(NO_STEP) });
    const form = body.querySelector("form");
    const draft = keep(form, purchase);
    const holder = body.querySelector("[data-classes]");

    const draw = () => {
        const focused = holder.contains(document.activeElement) ? document.activeElement.id : "";
        body.querySelector("[data-totals]").innerHTML = summaryHtml(item, purchase);
        holder.innerHTML = state.rows.length ? `<ul class="space-y-2">${state.rows.map((row) => classHtml(row, purchase.marks.get(row.id))).join("")}</ul>
            ${state.cursor ? `<button type="button" id="past-more" data-do="more" class="btn w-full">${esc(common("show_more"))}</button>` : ""}` : empty(t("no_sessions_in_window"));
        if (focused) document.getElementById(focused)?.focus({ preventScroll: true });
    };
    /** A newer request supersedes an older one: a slow answer never replaces fresh rows. */
    const load = async (more = false) => {
        const request = ++state.request;
        const isStale = () => request !== state.request || !holder.isConnected;
        if (!state.rows.length) holder.innerHTML = loading();
        holder.setAttribute("aria-busy", "true");
        try {
            const { data, meta } = await OperationsAPI.getBackfillSessions({
                userId: context.client.id, packageId: item.id, purchasedAt: purchase.date, cursor: more ? state.cursor : null,
                date: state.filters.date, instructorId: state.filters.instructor, categoryId: state.filters.category,
            });
            if (isStale()) return;
            data.forEach((row) => purchase.known.set(row.id, row));
            Object.assign(state, { rows: more ? [...state.rows, ...data] : data, cursor: meta.has_more ? meta.next_cursor : null });
            draw();
        } catch (error) {
            if (!isStale()) showFailed(holder, error, () => load(more), t("load_sessions_failed"));
        }
        if (!isStale()) holder.removeAttribute("aria-busy");
    };

    onPress(body, {
        more: () => load(true),
        mark: ({ dataset: { id, mark } }) => {
            const session = Number(id);
            const isNew = !purchase.marks.has(session);
            if (isNew && remaining(item, purchase) <= 0) return toast(t("error_credit_overflow_short"), "warning");
            // One or the other: pressing the same again takes the mark away.
            purchase.marks.get(session) === mark ? purchase.marks.delete(session) : purchase.marks.set(session, mark);
            draw();
            draft.save();
        },
    });
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        goTo(place, "review");
    });
    draw();
    wireClassFilters(body, (filters) => {
        state.filters = filters;
        load();
    }, { place });
}

function classHtml(row, mark) {
    const button = (kind) => `<button type="button" id="past-${kind}-${row.id}" data-do="mark" data-id="${row.id}" data-mark="${kind}" aria-pressed="${mark === kind}"
        aria-label="${esc(`${t(`mark_${kind}`)}: ${row.class_title ?? ""}, ${dateText(row.date)}`)}" class="btn btn-sm">${esc(t(`mark_${kind}`))}</button>`;

    return `<li class="well flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0"><p class="font-semibold break-words"><bdi>${esc(row.class_title ?? "—")}</bdi></p>
            <p class="text-sm text-muted">${esc([dateText(row.date), timeRange(row.start_time, row.end_time), row.instructor_name, row.category_name].filter(Boolean).join(" · "))}</p></div>
        <div class="flex gap-2">${button("attended")}${button("missed")}</div></li>`;
}

// ─── 3. A last look ──────────────────────────────────────────────────────

function reviewStep(place, item, purchase, context) {
    const chosen = (kind) => [...purchase.marks].filter(([, mark]) => mark === kind).map(([id]) => id);
    const listed = (kind) => `<section class="well"><h3 class="font-bold">${esc(t(`summary_${kind}`))} (${count(purchase, kind)})</h3>
        <ul class="mt-2 max-h-40 space-y-1 overflow-y-auto text-sm">${chosen(kind).map((id) => {
            const row = purchase.known.get(id);
            return `<li>${esc(dateText(row.date))} · <bdi>${esc(row.class_title ?? "")}</bdi></li>`;
        }).join("") || `<li class="text-muted">—</li>`}</ul></section>`;

    const form = show(place, 3, `<form novalidate class="space-y-5">
        ${formAlert()}
        ${packageHtml(item)}
        ${summaryHtml(item, purchase)}
        <div class="grid gap-4 md:grid-cols-2">${listed("attended")}${listed("missed")}</div>
        ${tiles([
            [t("purchased_at_label"), dateText(purchase.date)],
            [t("currency_label"), currencyById(purchase.currencyId)?.code ?? "—"],
            [`${t("exchange_rate_label")} (${t(purchase.rate ? "rate_overridden" : "rate_current")})`, purchase.rate || currentRate(purchase.currencyId)],
        ])}
        ${remaining(item, purchase) > 0 ? notice(t("leftover_credits_notice"), "info") : ""}
        ${formActions({ save: t("submit_button") })}</form>`, context, { label: t("step_2_label"), run: () => place.back({ step: "classes" }) }).querySelector("form");

    const draft = keep(form, purchase);
    form.addEventListener("submit", (event) => {
        event.preventDefault();
        draft.save(); // The key, before it is used: after a refresh in the middle it is still the same purchase.
        modal.submit(form, async () => {
            await OperationsAPI.recordPastPurchase(context.client.id, item.id, {
                currency_id: purchase.currencyId,
                purchased_at: purchase.date,
                attended_session_ids: chosen("attended"),
                missed_session_ids: chosen("missed"),
                idempotency_key: purchase.key,
                ...(purchase.rate ? { exchange_rate_snapshot: Number(purchase.rate) } : {}),
            });
            toast(t("success"), "success");
            context.done();
        });
    });
}
