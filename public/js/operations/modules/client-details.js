// public/js/operations/modules/client-details.js
//
// Everything about one client, in the shared dialog. What can be done from here opens in the same dialog, and comes back.

import { openBookingDates, openBookingSessions } from "./booking-sessions.js";
import { openClientWaitlists } from "./client-waitlists.js";
import { choosePackage } from "./package-sale.js";
import { openRefund } from "./refund-modal.js";
import { confirm, modal } from "./shared/dialog.js";
import { dateText, dateTimeText, daysText, money, moneyIn } from "./shared/format.js";
import { fold, folds, seeAll } from "./shared/fold.js";
import { avatar, badge, notice, onPress, table, tiles } from "./shared/parts.js";
import { common, esc, joined, translator } from "./shared/text.js";
import { toast } from "./shared/toast.js";
import { refreshSnapshot } from "./snapshot.js";
import { chooseItem } from "./store-sale.js";

const t = translator("clients");
const store = translator("store");
const packages = translator("packages");

/** `onChanged` runs when something about the client was changed: the list behind shows it too. */
export async function openClient(place, id, onChanged = () => {}) {
    const { data } = await modal.load(place, t("modal_title"), () => OperationsAPI.getClientDetails(id), { text: t("client_details_failed") });
    show(place, data, onChanged);
}

function show(place, client, onChanged) {
    /** Given to everything that opens from here. */
    const context = {
        client: { id: client.id, name: client.fullname ?? "" },
        back: { label: t("back_to_client") },
        done: () => {
            onChanged();
            refreshSnapshot();
            place.refresh();
        },
    };
    const { active_package: active, frozen_package: frozen, pending_package: pending } = client;
    /** One of the packages listed here. An older one has its own page among the bookings. */
    const withBooking = (open) => (at, id) => {
        const booking = client.packages.find((item) => item.id === id);
        booking ? open(at, booking, context) : at.fail();
    };

    const body = modal.show(t("modal_title"), detailsHtml(client), { place });
    const go = (name) => () => place.go(name);
    const goTo = (name) => ({ dataset }) => place.go(`${name}:${dataset.id}`);
    onPress(body, {
        order: go("order"), waitlists: go("waitlists"), assign: go("assign"), freeze: go("freeze"), unfreeze: go("unfreeze"), "cancel-pending": go("cancel-pending"),
        refund: go("refund"), "refund-order": goTo("refund-order"), sessions: goTo("sessions"), dates: goTo("dates"),
    });
    // Only what is possible for this client now: an old link to anything else says so.
    place.opens({
        order: (at) => chooseItem(at, context),
        waitlists: (at) => openClientWaitlists(at, context),
        ...((!frozen && !client.blocking_package) || pending ? { assign: (at) => choosePackage(at, context) } : {}),
        ...(!frozen && active?.remaining_credits > 0 ? { freeze: (at) => ask(at, "freeze", () => OperationsAPI.freezeBooking(active.id), context) } : {}),
        ...(frozen ? { unfreeze: (at) => ask(at, "unfreeze", () => OperationsAPI.unfreezeBooking(frozen.id), context) } : {}),
        ...(pending ? { "cancel-pending": (at) => ask(at, "cancel_pending", () => OperationsAPI.cancelPendingPurchase(pending.id), context) } : {}),
        ...(window.OperationsCanRefund ? { "refund-order": (at, id) => openRefund(at, "merchandise", id, context) } : {}),
        ...(window.OperationsCanRefund && !frozen && active?.remaining_credits > 0 && isRefundable(active) ? { refund: (at) => openRefund(at, "booking", active.id, context) } : {}),
        sessions: withBooking(openBookingSessions),
        dates: withBooking((at, item) => (item.can_edit ? openBookingDates(at, item, context) : at.fail())),
    });
}

/** Several currencies leave paid_amount empty, so whether there is something to refund comes from the ledger. */
const isRefundable = (item) => item.has_recorded_payment || item.payment_origin === "free";

/** freeze, unfreeze and cancel_pending: the same question with other words. */
async function ask(place, action, run, { done }) {
    const answer = await confirm({
        place, title: packages(`${action}_title`), text: packages(`${action}_text`), action: packages(`confirm_${action}`), danger: action === "cancel_pending", run,
    });
    if (!answer) return;
    toast(packages(`${action}_done`), "success");
    done();
}

// ─── Markup ──────────────────────────────────────────────────────────────

const button = (action, text, css = "", more = "") => `<button type="button" data-do="${action}" class="btn ${css}" ${more}>${esc(text)}</button>`;

/** What was paid, one line per currency. Purchases from before several currencies have one amount. */
const paidHtml = ({ payments, total_price: total, currency_id: currencyId }) => (payments?.length
    ? payments.map((line) => money(line.amount, line.currency_code, line.decimal_places)) : [moneyIn(total ?? 0, currencyId)])
    .map((text) => `<bdi class="block tabular-nums">${esc(text)}</bdi>`).join("");

/** `blocking_package` is what the database would refuse: active with sessions left, even when it has expired. */
function packageActionHtml(client) {
    if (client.frozen_package) return button("unfreeze", t("unfreeze_button"), "btn-primary");
    if (client.blocking_package) return button("assign", t("assign_package"), "btn-primary", 'disabled aria-describedby="assign-blocked"');

    return button("assign", t(client.active_package ? "assign_new_package" : "assign_package"), "btn-primary");
}

const detailsHtml = (client) => `<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="flex min-w-0 items-center gap-4">${avatar(client.fullname)}
            <div class="min-w-0"><h2 class="page-title"><bdi>${esc(client.fullname)}</bdi></h2>
                <p class="text-muted"><bdi dir="ltr">${esc(client.phone_number)}</bdi> · ${esc(t("member_since"))} ${esc(dateText(client.member_since))}</p></div></div>
        <div class="flex flex-wrap gap-2">
            ${button("order", store("quick_order"))}
            ${client.live_waitlist_count > 0 ? button("waitlists", `${t("waitlist_title")} (${client.live_waitlist_count})`) : ""}
            ${packageActionHtml(client)}
        </div>
    </div>
    ${client.blocking_package && !client.frozen_package ? `<p id="assign-blocked" class="notice" data-tone="warning">${esc(translator("errors")("active_booking_exists", {
        package_name: client.blocking_package.name ?? "—", remaining_credits: client.blocking_package.remaining_credits ?? 0 }))}</p>` : ""}
    ${client.pending_package ? pendingHtml(client.pending_package) : ""}
    <div class="grid items-start gap-4 md:grid-cols-2">
        ${currentPackageHtml(client)}
        <section class="card space-y-4"><h3 class="section-title">${esc(t("activity_snapshot"))}</h3>
            ${tiles([[t("attended_label"), client.activity_snapshot.total_sessions_attended], [t("cancelled_label"), client.activity_snapshot.total_sessions_cancelled]])}</section>
    </div>
    ${folds([historyHtml("bookings", client, client.packages_count, t("packages_heading"), [t("packages_heading"), t("credits_label"), t("dates_label"), ""], client.packages.map((item) => [
        `<bdi class="font-medium">${esc(item.package_name ?? "—")}</bdi><span class="block text-sm text-muted">${esc(item.status_label ?? item.status)}</span>`,
        `<bdi dir="ltr">${item.remaining_credits}/${item.total_credits}</bdi>`,
        `${esc(dateText(item.purchased_at))} – ${esc(item.expires_at ? dateText(item.expires_at) : t("never"))}`,
        `<div class="flex flex-wrap justify-end gap-2">${button("sessions", t("view_classes"), "btn-sm", `data-id="${item.id}"`)}${item.can_edit ? button("dates", t("edit_modal_title"), "btn-sm", `data-id="${item.id}"`) : ""}</div>`,
    ])), historyHtml("store-orders", client, client.store_purchases_count, t("store_purchases"), [store("item"), store("quantity_label"), store("total_label"), store("purchase_date_label"), ""], client.store_purchases.map((order) => [
        `<bdi class="font-medium">${esc(order.item_name ?? "—")}</bdi>`,
        String(order.quantity),
        `<span class="font-bold">${paidHtml(order)}</span>`,
        esc(dateText(order.ordered_at)),
        window.OperationsCanRefund ? button("refund-order", t("refund_button"), "btn-sm btn-danger", `data-id="${order.id}"`) : "",
    ]))].filter(Boolean))}
    ${bareHtml([[client.packages_count, t("packages_heading")], [client.store_purchases_count, t("store_purchases")]])}
</div>`;

/** The newest, folded; `screen` has all of them, for staff who may open it. */
const historyHtml = (screen, client, count, title, columns, rows) => (count ? fold(`client.${screen}`, esc(title), table(title, columns, rows)
    + (count > rows.length && document.querySelector(`[data-tab="${screen}"]`) ? seeAll(`#${screen}/person=${client.id}`, count) : ""), { count }) : "");

const bareHtml = (lists) => {
    const names = lists.filter(([count]) => !count).map(([, title]) => title);

    return names.length ? `<p class="hint">${esc(common("nothing_yet", { names: joined(names) }))}</p>` : "";
};

const pendingHtml = (pending) => `<div class="notice space-y-3" data-tone="warning">
    <div><p class="font-bold">${esc(t("pending_title"))}: <bdi>${esc(pending.name ?? "—")}</bdi></p>
        <p>${esc(t("pending_text", { date: dateTimeText(pending.requested_at) }))}</p></div>
    <div class="flex flex-wrap gap-2">${button("assign", t("pending_confirm"), "btn-primary")}${button("cancel-pending", t("pending_cancel"), "btn-danger")}</div></div>`;

function currentPackageHtml(client) {
    const { frozen_package: frozen } = client;
    const current = frozen ?? client.active_package;
    const title = `<h3 class="section-title">${esc(t(frozen ? "frozen_package_label" : "table_current_package"))}</h3>`;
    if (!current) return `<section class="card space-y-4">${title}<div class="empty"><p>${esc(t("no_active_package"))}</p><p class="hint">${esc(t("client_needs_subscription"))}</p></div></section>`;

    const days = current.remaining_days;
    const canRefund = isRefundable(current);

    return `<section class="card space-y-4">
        <div class="flex items-start justify-between gap-3">${title}${frozen ? badge(t("statuses.frozen"), "info") : ""}</div>
        <div class="flex items-start justify-between gap-4">
            <div class="min-w-0"><p class="text-lg font-bold break-words"><bdi>${esc(current.name)}</bdi></p>
                <p class="text-sm text-muted">${esc(t("source_label"))} ${esc(current.source_type ?? "—")}</p></div>
            <p class="shrink-0 text-end"><bdi dir="ltr" class="text-2xl font-bold tabular-nums">${current.remaining_credits} / ${current.total_credits}</bdi><span class="block text-sm text-muted">${esc(t("credits_label"))}</span></p>
        </div>
        <p class="flex flex-wrap items-center gap-2 text-sm">${esc(t("expires_label"))} ${esc(current.expires_at ? dateText(current.expires_at) : t("never"))}
            ${days === null ? "" : days > 0 ? badge(`${daysText(days)} ${t("left")}`, "info") : badge(t("no_days_left"), "danger")}</p>
        ${!frozen && current.remaining_credits === 0 ? notice(`${t("fully_used")} ${t("assign_new_to_continue")}`) : ""}
        ${!frozen && current.remaining_credits > 0 ? `<div class="flex flex-wrap gap-2">${button("freeze", t("freeze_button"))}
            ${window.OperationsCanRefund ? button("refund", t("refund_button"), "btn-danger", canRefund ? "" : 'disabled aria-describedby="refund-unavailable"') : ""}</div>
            ${window.OperationsCanRefund && !canRefund ? `<p id="refund-unavailable" class="hint">${esc(t("refund_unavailable"))}</p>` : ""}` : ""}
    </section>`;
}
