// public/js/operations/modules/testimonials.js
//
// What clients say, as shown on the website: add, change, show or hide, put in order, delete one or several.

import { Dialog, confirm } from "./shared/dialog.js";
import { attempt, bilingualHtml, choiceHtml, errorHtml, formActions, formAlert, requireFilled, setAlert, switchHtml, whileBusy } from "./shared/form.js";
import { dateText } from "./shared/format.js";
import { List, selectBox } from "./shared/list.js";
import { avatar, badge, onPress, optional } from "./shared/parts.js";
import { photoFormData, photoHtml, wirePhotos } from "./shared/photo.js";
import { common, esc, localized, translator } from "./shared/text.js";
import { toast } from "./shared/toast.js";

const t = translator("testimonials");
const PREFIX = "testimonial";
let freePicture = () => {};
const dialog = new Dialog("testimonials-dialog", { onClosed: () => freePicture() });

export function initTestimonialsTab(place) {
    const isOrdered = () => !list.isFiltered() && list.value("sort") === "order";
    const list = new List("testimonials", {
        place,
        defaults: { status: "all", sort: "order" },
        source: OperationsAPI.getTestimonials,
        item: (item) => cardHtml(item, list, isOrdered()),
        emptyText: t("empty"),
        failedText: t("load_failed"),
        bulk: () => [{ key: "delete", label: common("delete_selected"), tone: "danger" }],
        onBulk: (_key, ids) => place.go("bulk-delete", { ids }),
        summary: ({ meta }) => [
            list.isFiltered() ? common("results", { count: meta.pagination.total }) : t("summary", { shown: meta.shown, total: meta.total }),
            !isOrdered() && meta.total > 1 ? t("order_hint") : "",
        ].filter(Boolean).join(" · "),
    });
    const changed = (message) => {
        toast(message, "success");
        return list.load();
    };
    const itemOf = ({ dataset }) => list.rows.find((row) => row.id === Number(dataset.id));
    const move = (button, direction) => attempt(button, () => OperationsAPI.moveTestimonial(button.dataset.id, direction)).then(() => list.load());
    const show = (item, isShown) => OperationsAPI.setTestimonialVisibility(item.id, isShown);

    onPress(list.root, {
        edit: (button) => whileBusy(button, () => place.go(`edit:${button.dataset.id}`)),
        toggle: async (button) => {
            const item = itemOf(button);
            if (await attempt(button, () => show(item, !item.is_active))) changed(common("saved_message"));
        },
        up: (button) => move(button, "up"),
        down: (button) => move(button, "down"),
        delete: (button) => whileBusy(button, () => place.go(`delete:${button.dataset.id}`)),
    });
    document.querySelector("[data-testimonial-add]").addEventListener("click", () => place.go("new"));
    list.load();
    /** What is stored now, not what the list showed a while ago; with the limits of the form. */
    const load = (at, id) => at.load(async () => {
        const [meta, item] = await Promise.all([list.ready(), id ? OperationsAPI.getTestimonial(id).then(({ data }) => data) : null]);

        return meta && { item, limits: meta.limits };
    });
    place.opens({
        new: async (at) => {
            const loaded = await load(at, null);
            if (loaded === undefined) return;
            loaded ? openForm(at, null, loaded.limits, () => {
                toast(common("saved_message"), "success");
                // A new one goes last in the website order: show the page it is on.
                const { total } = list.meta;
                list.reset();
                return list.set({ sort: "order", page: Math.ceil((total + 1) / list.meta.pagination.per_page) });
            }) : at.fail();
        },
        edit: async (at, id) => {
            const loaded = await load(at, id);
            if (loaded === undefined) return;
            loaded ? openForm(at, loaded.item, loaded.limits, () => changed(common("saved_message"))) : at.fail();
        },
        delete: async (at, id) => {
            const item = await at.load(() => OperationsAPI.getTestimonial(id).then(({ data }) => data));
            if (!item) return;
            const done = await confirm({
                place: at, title: t("delete_title"), text: `${t("delete_warning", { name: localized(item.name) })} ${item.is_active ? t("delete_hint") : ""}`,
                action: common("delete"), run: () => OperationsAPI.deleteTestimonial(item.id),
                instead: item.is_active ? { label: t("hide_instead"), run: () => show(item, false) } : null,
            });
            if (done) changed(common("done_message"));
        },
        "bulk-delete": async (at) => {
            const ids = await list.select(at.params.ids ?? "");
            if (!ids.length) return at.fail();
            const done = await confirm({ place: at, title: t("bulk_delete_title"), text: t("bulk_delete_warning", { count: ids.length }), action: common("delete"), run: () => OperationsAPI.deleteTestimonials(ids) });
            if (done) changed(t("bulk_deleted"));
        },
    });
}

const starsHtml = (rating) => `<p role="img" aria-label="${esc(t("stars", { count: rating }))}" class="text-warning"><bdi dir="ltr">${"★".repeat(rating)}<span class="opacity-30">${"★".repeat(Math.max(0, 5 - rating))}</span></bdi></p>`;

function cardHtml(item, { selected, meta }, isOrdered) {
    const name = localized(item.name);
    const action = (kind, text, label, css = "", isOff = false) =>
        `<button type="button" data-do="${kind}" data-id="${item.id}" aria-label="${esc(`${label}: ${name}`)}" class="btn ${css}" ${isOff ? "disabled" : ""}>${text}</button>`;
    const written = (kind, label, css) => action(kind, esc(label), label, css);

    return `<div class="flex items-start gap-3">
            ${selectBox(item.id, name, selected.has(item.id))}
            ${avatar(name, item.photo_url)}
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1"><h3 class="font-bold break-words"><bdi>${esc(name)}</bdi></h3>${badge(t(item.is_active ? "shown" : "hidden"), item.is_active ? "success" : "muted")}</div>
                ${localized(item.role) ? `<p class="text-sm break-words text-muted"><bdi>${esc(localized(item.role))}</bdi></p>` : ""}
                ${starsHtml(item.rating)}
                <p class="mt-1 line-clamp-3 text-sm break-words" dir="auto">${esc(localized(item.quote))}</p>
                <p class="hint">${esc(t("added_on", { date: dateText(item.created_at) }))}${item.updated_at === item.created_at ? "" : ` · ${esc(t("updated_on", { date: dateText(item.updated_at) }))}`}</p>
            </div></div>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap gap-2">${written("edit", common("edit"))}${written("toggle", t(item.is_active ? "hide" : "show"))}${written("delete", common("delete"), "btn-danger")}</div>
            ${isOrdered && meta.total > 1 ? `<div class="flex gap-2">${action("up", '<span aria-hidden="true">↑</span>', t("move_up"), "", item.id === meta.first_id)}${action("down", '<span aria-hidden="true">↓</span>', t("move_down"), "", item.id === meta.last_id)}</div>` : ""}
        </div>`;
}

/** Without an item: adds one. */
function openForm(place, item, limits, onSaved) {
    const both = (name, more = {}) => bilingualHtml({ prefix: PREFIX, name, label: t(name), value: item?.[name], max: limits[name], required: true, ...more });

    freePicture();
    const form = dialog.show(t(item ? "edit_title" : "add_title"), `<form novalidate class="space-y-5">
        ${formAlert()}
        ${both("name")}
        ${both("quote", { type: "textarea" })}
        ${both("role", { required: false, hint: t("role_hint") })}
        <div>${choiceHtml({ name: "rating", label: t("rating"), value: item?.rating ?? 5, dir: "ltr", options: [1, 2, 3, 4, 5].map((value) => ({ value, html: `${value} <span aria-hidden="true">★</span>` })) })}${errorHtml(PREFIX, "rating")}</div>
        ${photoHtml({ prefix: PREFIX, name: "photo", label: `${esc(t("photo"))}${optional()}`, current: item?.photo_url, megabytes: limits.photo_megabytes })}
        ${switchHtml({ prefix: PREFIX, name: "is_active", label: t("visible"), value: item?.is_active !== false })}
        ${formActions()}</form>`, { place }).querySelector("form");
    freePicture = wirePhotos(form, { bytes: limits.photo_bytes, megabytes: limits.photo_megabytes });
    const draft = dialog.watch(form, { stamp: item?.version });
    place.opens({});
    form.querySelector("input").focus();

    form.addEventListener("submit", (event) => {
        event.preventDefault();
        if (item && !dialog.isDirty()) {
            dialog.close();
            return toast(common("no_changes"), "info");
        }
        // The same check the server makes, so both languages are pointed out at once.
        if (!requireFilled(form)) return;
        const body = photoFormData(form);
        body.set("is_active", form.elements.is_active.checked ? "1" : "0");
        if (item) body.set("version", item.version);

        dialog.submit(form, async () => {
            await OperationsAPI.saveTestimonial(item?.id, body);
            await onSaved();
            dialog.close();
        }, (error) => {
            if (error.code !== "TESTIMONIAL_CONFLICT") return false;
            setAlert(form, error.message, `<button type="button" data-use-theirs class="btn mt-3">${esc(common("use_theirs"))}</button>`);
            form.querySelector("[data-use-theirs]").addEventListener("click", () => {
                draft.drop();
                openForm(place, error.data.errors.current, limits, onSaved);
            });
            return true;
        });
    });
}
