// public\js\operations\modules\clients.js
import { renderShimmerRows } from "./tabs.js";
import { SECONDARY, badgeHtml, esc, failedHtml, pagedList, translator } from "./shared/records.js";
import { openRefundModal } from "./refund-modal.js";
import {
    showPackageAssignment,
    handleFreeze,
    handleUnfreeze,
    handleCancelPending,
} from "./packages.js";

const t = translator("clients");

// Ledger lines of a purchase ("50 USD + 600,000 SYP"); falls back to the legacy single amount.
function renderPaymentLines(lines, fallback) {
    if (!Array.isArray(lines) || lines.length === 0) return fallback();

    return lines
        .map((l) => `<span class="block tabular-nums">${esc(OperationsUI.formatCurrencyBlock(l.amount, l.decimal_places, l.currency_code))}</span>`)
        .join("");
}

let activeClientFilter = "";
let clientList = null;

function humanizeRemainingDays(daysTotal) {
    if (daysTotal == null || isNaN(daysTotal)) return "";
    const total = Math.round(Number(daysTotal));
    if (total <= 0) return window.__('operations_ui.clients.no_days_left');

    const months = Math.floor(total / 30);
    const remainingAfterMonths = total % 30;
    const weeks = Math.floor(remainingAfterMonths / 7);
    const days = remainingAfterMonths % 7;

    const parts = [];
    if (months > 0) parts.push(`${months} ${months !== 1 ? window.__('operations_ui.clients.months') : window.__('operations_ui.clients.month')}`);
    if (weeks > 0) parts.push(`${weeks} ${weeks !== 1 ? window.__('operations_ui.clients.weeks') : window.__('operations_ui.clients.week')}`);
    if (days > 0) parts.push(`${days} ${days !== 1 ? window.__('operations_ui.clients.days') : window.__('operations_ui.clients.day')}`);

    if (parts.length === 0) parts.push(`${days} ${days !== 1 ? window.__('operations_ui.clients.days') : window.__('operations_ui.clients.day')}`);

    return parts.join(", ") + " " + window.__('operations_ui.clients.left');
}

/** Loads the list again when it is on the screen: the same page, or the given one. */
export const renderClients = (page) => clientList?.(page);

export function initClientsTab() {
    const list = document.getElementById("client-table-body");
    if (!list) return;

    activeClientFilter = "";
    renderShimmerRows("client-table-body", 6, 6);
    clientList = pagedList({
        list,
        search: document.getElementById("client-search"),
        summary: document.getElementById("client-summary"),
        pager: document.getElementById("client-pagination"),
        load: ({ search, page, per_page }) => OperationsAPI.getClients(search, page, activeClientFilter, per_page),
        draw: (clients) => {
            list.innerHTML = clients.length
                ? clients.map(clientRow).join("")
                : `<tr><td colspan="6" class="!py-12 text-slate-600 dark:text-slate-300">${esc(t("no_clients"))}</td></tr>`;
        },
        failed: (error) => {
            list.innerHTML = `<tr><td colspan="6">${failedHtml(error, t("error_loading"))}</td></tr>`;
        },
    });

    // One ranking at a time; pressing the active one again shows everybody.
    const pills = document.getElementById("client-filter-pills");
    pills.addEventListener("click", (event) => {
        const pressed = event.target.closest("[data-filter]");
        if (!pressed) return;
        activeClientFilter = pressed.getAttribute("aria-pressed") === "true" ? "" : pressed.dataset.filter;
        pills.querySelectorAll("[data-filter]").forEach((pill) =>
            pill.setAttribute("aria-pressed", String(pill.dataset.filter === activeClientFilter)));
        clientList(1);
    });

    clientList(1);
}

const STATUS_TONES = { active: "success", frozen: "info", deactivated: "muted" };

function clientRow(user) {
    const current = user.frozen_package ?? user.active_package;
    const status = user.status in STATUS_TONES ? t(`statuses.${user.status}`) : user.status;

    return `
        <tr>
            <td class="ops-name font-semibold"><bdi>${esc(user.fullname)}</bdi></td>
            <td data-label="${esc(t("table_phone"))}"><bdi dir="ltr">${esc(user.phone_number)}</bdi></td>
            <td data-label="${esc(t("table_status"))}">${badgeHtml(status, STATUS_TONES[user.status])}</td>
            <td data-label="${esc(t("table_current_package"))}">${current
                ? `<span><bdi class="font-medium">${esc(current.name)}</bdi>${user.frozen_package ? ` <span class="text-sm text-sky-700 dark:text-sky-300">${esc(t("frozen_suffix"))}</span>` : ""}
                    <bdi dir="ltr" class="text-sm text-slate-600 dark:text-slate-300">(${Number(current.remaining_credits)}/${Number(current.total_credits)})</bdi></span>`
                : `<span class="text-slate-600 dark:text-slate-300">${esc(t("no_package"))}</span>`}</td>
            <td data-label="${esc(t("table_sessions"))}">${Number(user.sessions_attended)} ${esc(t("attended_suffix"))}</td>
            <td class="ops-end">
                <button type="button" onclick="window.showClientDetails(${Number(user.id)})" aria-label="${esc(`${t("details_button")}: ${user.fullname ?? ""}`)}" class="${SECONDARY}">${esc(t("details_button"))}</button>
            </td>
        </tr>`;
}

export async function showClientDetails(userId) {
    const version = OperationsUI.openModal(
        window.__('operations_ui.clients.modal_title'),
        `
        <div class="space-y-6">
            ${Array(3)
                .fill("")
                .map(
                    () => `
                <div class="glass-card rounded-2xl p-6 space-y-3">
                    <div class="shimmer-cell w-30" style="height:12px;"></div>
                    <div class="shimmer-cell w-50" style="height:24px;border-radius:6px;"></div>
                    <div class="shimmer-cell w-20" style="height:12px;"></div>
                </div>`,
                )
                .join("")}
        </div>`,
    );

    try {
        const result = await OperationsAPI.getClientDetails(userId);
        if (version !== OperationsUI.modalVersion) return; // Closed, or showing something else by now.
        const user = result.data;

        if (!user) throw new Error("Empty response from server.");

        const currentPackage = user.frozen_package ?? user.active_package;
        const isFrozen = Boolean(user.frozen_package);

        // blocking_package is what the database would refuse: active with credits, regardless of
        // expiry. active_package filters expiry, so a stale row leaves it null and the button used
        // to render enabled — the admin clicked straight into a 422.
        const blocking = user.blocking_package;
        const blockedNotice = blocking
            ? `<div class="text-end">
                   <button disabled
                           class="bg-slate-300 dark:bg-slate-700 text-slate-500 px-5 py-2.5 rounded-xl font-bold text-sm cursor-not-allowed">
                       ${window.__('operations_ui.clients.assign_package')}
                   </button>
                   <p class="text-xs text-amber-700 dark:text-amber-400 mt-1 max-w-xs">
                       ${window.__('operations_ui.errors.active_booking_exists')
                           .replace(':package_name', () => esc(blocking.name ?? '—'))
                           .replace(':remaining_credits', blocking.remaining_credits ?? 0)}
                   </p>
               </div>`
            : null;

        const pending = user.pending_package;
        const pendingNotice = pending
            ? `<div class="w-full md:max-w-md rounded-xl border border-amber-300 bg-amber-50 dark:bg-amber-900/20 dark:border-amber-700 p-4 text-start">
                   <p class="font-bold text-amber-800 dark:text-amber-300 text-sm">${window.__('operations_ui.clients.pending_title')}: ${esc(pending.name ?? '—')}</p>
                   <p class="text-xs text-amber-700 dark:text-amber-400 mt-1">${esc(window.__('operations_ui.clients.pending_text').replace(':date', pending.requested_at ?? ''))}</p>
                   <div class="flex gap-2 mt-3">
                       <button onclick="window.showPackageAssignment(${user.id})"
                               class="bg-primary-600 text-white px-4 py-2 rounded-lg font-bold text-xs hover:bg-primary-700 transition-colors">
                           ${window.__('operations_ui.clients.pending_confirm')}
                       </button>
                       <button onclick="window.handleCancelPending(${pending.id}, ${user.id})"
                               class="bg-rose-100 text-rose-700 px-4 py-2 rounded-lg font-bold text-xs hover:bg-rose-200 transition-colors">
                           ${window.__('operations_ui.clients.pending_cancel')}
                       </button>
                   </div>
               </div>`
            : "";

        const actionButton = isFrozen
            ? `<button onclick="window.handleUnfreeze(${user.frozen_package.id}, ${user.id})"
                       class="bg-primary-600 text-white px-5 py-2.5 rounded-xl font-bold text-sm hover:scale-105 transition-all">
                       🔓 ${window.__('operations_ui.clients.unfreeze_button')}
                   </button>`
            : blockedNotice
            ? blockedNotice
            : user.active_package?.remaining_credits === 0
              ? `<button onclick="window.showPackageAssignment(${user.id})"
                        class="bg-primary-600 text-white px-5 py-2.5 rounded-xl font-bold text-sm hover:scale-105 transition-all">
                        ${window.__('operations_ui.clients.assign_new_package')}
                   </button>`
              : !user.active_package
                ? `<button onclick="window.showPackageAssignment(${user.id})"
                          class="bg-primary-600 text-white px-5 py-2.5 rounded-xl font-bold text-sm hover:scale-105 transition-all">
                                                    ${window.__('operations_ui.clients.assign_package')}
                      </button>`
                : "";

        // Store purchases are independent of packages and of the frozen state, so this is always
        // offered. The name travels through a data attribute, never an inline JS string.
        const orderButton = `<button data-client-name="${esc(user.fullname)}"
                       onclick="window.showClientOrder(${Number(user.id)}, this.dataset.clientName)"
                       class="bg-slate-900 dark:bg-white dark:text-slate-900 text-white px-5 py-2.5 rounded-xl font-bold text-sm hover:scale-105 transition-all">
                       🛍 ${window.__('operations_ui.store.quick_order')}
                   </button>`;

        // Only a client who is waiting or holds an offer gets the shortcut to manage waitlists.
        const waitlistButton = Number(user.live_waitlist_count) > 0
            ? `<button data-client-name="${esc(user.fullname)}"
                       onclick="window.showClientWaitlists(${Number(user.id)}, this.dataset.clientName)"
                       class="bg-violet-100 text-violet-700 dark:bg-violet-900/30 dark:text-violet-300 px-5 py-2.5 rounded-xl font-bold text-sm hover:scale-105 transition-all">
                       ⏳ ${window.__('operations_ui.clients.waitlist_button')} (${Number(user.live_waitlist_count)})
                   </button>`
            : "";

        const remainingDaysRaw = currentPackage?.remaining_days;
        const daysLeftText = humanizeRemainingDays(remainingDaysRaw);
        const daysBadge =
            remainingDaysRaw != null
                ? `<span class="px-2 py-0.5 rounded-lg bg-gold-100 text-gold-700 text-xs font-bold">
                   ${daysLeftText}
               </span>`
                : currentPackage?.expires_at
                  ? `<span class="px-2 py-0.5 rounded-lg bg-rose-100 text-rose-700 text-xs font-bold">${window.__('operations_ui.clients.no_days_left')}</span>`
                  : "";

        const snap = user.activity_snapshot ?? {
            total_sessions_attended: 0,
            total_sessions_cancelled: 0,
        };

        const content = `
            <div class="space-y-8">
                <!-- Header -->
                <div class="flex items-start justify-between flex-wrap gap-4">
                    <div class="flex min-w-0 gap-4 items-center">
                        <div class="w-16 h-16 shrink-0 bg-slate-100 dark:bg-slate-800 rounded-2xl flex items-center justify-center text-2xl font-bold text-slate-600 dark:text-slate-300">
                            ${esc((user.fullname ?? "?").charAt(0).toUpperCase())}
                        </div>
                        <div>
                            <h2 class="text-2xl font-bold [overflow-wrap:anywhere]"><bdi>${esc(user.fullname)}</bdi></h2>
                            <p class="text-slate-500">${esc(user.phone_number)} &bull; ${window.__('operations_ui.clients.member_since')} ${user.member_since ?? "—"}</p>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-start gap-2">${orderButton}${waitlistButton}${actionButton}</div>
                    ${pendingNotice}
                </div>

                <!-- Package + Activity -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <!-- Current Package -->
                    <div class="glass-card rounded-2xl p-6 border-s-4 ${isFrozen ? "border-sky-500" : "border-gold-500"}">
                        <h5 class="text-xs font-bold text-slate-600 dark:text-slate-300 uppercase mb-4">${isFrozen ? window.__('operations_ui.clients.frozen_package_label') : window.__('operations_ui.clients.table_current_package')}</h5>
                        ${
                            currentPackage
                                ? `
                            <div class="space-y-4">
                                <div class="flex justify-between items-start">
                                    <div>
                                        <p class="text-xl font-bold break-words"><bdi>${esc(currentPackage.name)}</bdi></p>
                                        <p class="text-sm text-slate-500">${window.__('operations_ui.clients.source_label')} ${esc(currentPackage.source_type ?? "—")}</p>
                                    </div>
                                    <div class="text-end">
                                        <p class="text-2xl font-black text-primary-600">
                                            ${currentPackage.remaining_credits} / ${currentPackage.total_credits}
                                        </p>
                                        <p class="text-xs font-bold text-slate-600 dark:text-slate-300">${window.__('operations_ui.clients.credits_label')}</p>
                                    </div>
                                </div>
                                <div class="flex justify-between items-center pt-2">
                                    <span class="text-sm font-medium text-slate-600 dark:text-slate-400">
                                        ${window.__('operations_ui.clients.expires_label')} ${currentPackage.expires_at ?? window.__('operations_ui.clients.never')}
                                    </span>
                                    ${daysBadge}
                                </div>
                                <div class="flex gap-2 pt-2">
                                    ${
                                        isFrozen
                                            ? `<button onclick="window.handleUnfreeze(${currentPackage.id}, ${user.id})"
                                                class="flex-1 bg-emerald-100 text-emerald-700 py-2 rounded-lg font-bold text-xs uppercase tracking-wider hover:bg-emerald-200 transition-colors">
                                                ${window.__('operations_ui.clients.unfreeze_now')}
                                           </button>`
                                            : currentPackage
                                                    .remaining_credits === 0
                                              ? `<div class="space-y-3 pt-2">
                                                <div class="rounded-xl bg-amber-50 dark:bg-amber-900/20 border border-amber-200 px-4 py-3 text-sm text-amber-700 dark:text-amber-300">
                                                    ⚠ ${window.__('operations_ui.clients.fully_used')}<br>
                                                    <strong>${window.__('operations_ui.clients.assign_new_to_continue')}</strong>
                                                </div>
                                                ${blocking
                                                    ? `<button disabled class="w-full bg-slate-300 dark:bg-slate-700 text-slate-500 py-2.5 rounded-lg font-bold text-sm cursor-not-allowed">
                                                           ${window.__('operations_ui.clients.assign_package')}
                                                       </button>`
                                                    : `<button onclick="window.showPackageAssignment(${user.id})"
                                                    class="w-full bg-primary-600 text-white py-2.5 rounded-lg font-bold text-sm hover:bg-primary-700 transition-colors">
                          ${window.__('operations_ui.clients.assign_package')}
                                                </button>`}
                                            </div>`
                                              : (() => {
                                                    // Split payments leave paid_amount null, so "refundable" comes from the
                                                    // ledger (has_recorded_payment) or a free purchase.
                                                    const refundBtnDisabled =
                                                        !currentPackage.has_recorded_payment &&
                                                        currentPackage.payment_origin !== "free";
                                                    const refundTitle =
                                                        refundBtnDisabled
                                                            ? `title="${esc(t("refund_unavailable"))}"`
                                                            : "";
                                                    const refundCls =
                                                        refundBtnDisabled
                                                            ? "opacity-50 cursor-not-allowed"
                                                            : "hover:bg-rose-200";
                                                    const paidAmountJs = currentPackage.paid_amount ?? "null";
                                                    const currencyIdJs = currentPackage.currency_id ?? "null";

                                                    return `
                                                <div class="flex flex-1 gap-2">
                                                    <button onclick="window.handleFreeze(${currentPackage.id}, ${user.id})"
                                                        class="flex-1 bg-amber-100 text-amber-700 py-2 rounded-lg font-bold text-xs uppercase tracking-wider hover:bg-amber-200 transition-colors">
                                                        ${window.__('operations_ui.clients.freeze_button')}
                                                    </button>
                                                    ${window.OperationsCanRefund ? `<button onclick="window.showRefundModal(${currentPackage.id}, ${paidAmountJs}, ${currencyIdJs}, ${user.id})"
                                                        ${refundBtnDisabled ? "disabled" : ""}
                                                        ${refundTitle}
                                                        class="flex-1 bg-rose-100 text-rose-700 py-2 rounded-lg font-bold text-xs uppercase tracking-wider ${refundCls} transition-colors">
                                                        ${window.__('operations_ui.clients.refund_button')}
                                                    </button>` : ""}
                                                </div>`;
                                                })()
                                    }
                                </div>
                            </div>`
                                : `
                            <div class="flex flex-col items-center py-6 text-center">
                                <p class="text-slate-600 dark:text-slate-300 font-medium">${window.__('operations_ui.clients.no_active_package')}</p>
                                <p class="text-xs text-slate-600 dark:text-slate-300 mt-1">${window.__('operations_ui.clients.client_needs_subscription')}</p>
                            </div>`
                        }
                    </div>

                    <!-- Activity Snapshot -->
                    <div class="glass-card rounded-2xl p-6">
                        <h5 class="text-xs font-bold text-slate-600 dark:text-slate-300 uppercase mb-4">${window.__('operations_ui.clients.activity_snapshot')}</h5>
                        <div class="grid grid-cols-2 gap-4">
                            <div class="p-4 bg-slate-50 dark:bg-slate-800 rounded-xl">
                                <p class="text-2xl font-bold">${snap.total_sessions_attended}</p>
                                <p class="text-xs text-slate-500 font-medium">${window.__('operations_ui.clients.attended_label')}</p>
                            </div>
                            <div class="p-4 bg-slate-50 dark:bg-slate-800 rounded-xl">
                                <p class="text-2xl font-bold text-rose-600 dark:text-rose-400">${snap.total_sessions_cancelled}</p>
                                <p class="text-xs text-slate-500 font-medium">${window.__('operations_ui.clients.cancelled_label')}</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Packages -->
                <div class="space-y-4">
                    <h5 class="text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">${window.__('operations_ui.clients.packages_heading')}</h5>
                    <div class="ops-table-box rounded-xl border border-slate-200 dark:border-slate-800">
                        ${
                            (user.packages ?? []).length > 0
                                ? `<table class="ops-table"><tbody>
                                    ${user.packages.map((b) => `
                                        <tr>
                                            <td class="ops-name font-medium"><bdi>${esc(b.package_name ?? "—")}</bdi><div class="text-xs text-slate-600 dark:text-slate-300">${esc(b.status_label ?? b.status)}</div></td>
                                            <td class="text-slate-600 dark:text-slate-300">${b.remaining_credits}/${b.total_credits}</td>
                                            <td class="text-sm text-slate-600 dark:text-slate-300">${b.purchased_at ?? "—"} → ${b.expires_at ?? window.__('operations_ui.clients.never')}</td>
                                            <td class="ops-end">
                                                <button onclick="window.showBookingSessions(${b.id}, ${user.id})"
                                                        class="min-h-9 px-2 text-primary-600 dark:text-primary-300 font-bold text-sm">${window.__('operations_ui.clients.view_classes')}</button>
                                                ${b.can_edit ? `<button onclick="window.showBookingEdit(${b.id}, ${user.id}, '${b.purchased_at ?? ""}', '${b.expires_at ?? ""}')"
                                                        class="min-h-9 px-2 font-bold text-sm">${window.__('operations_ui.clients.edit_package')}</button>` : ""}
                                            </td>
                                        </tr>`).join("")}
                                </tbody></table>`
                                : `<p class="p-6 text-center text-slate-600 dark:text-slate-300 italic">${window.__('operations_ui.clients.no_packages')}</p>`
                        }
                    </div>
                </div>

                <!-- Store Purchases -->
                <div class="space-y-4">
                    <h5 class="text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">${window.__('operations_ui.clients.recent_store_purchases')}</h5>
                    <div class="ops-table-box rounded-xl border border-slate-200 dark:border-slate-800">
                        ${
                            user.store_purchases &&
                            user.store_purchases.length > 0
                                ? `
                            <table class="ops-table">
                                <tbody>
                                    ${user.store_purchases
                                        .map(
                                            (o) => `
                                        <tr>
                                            <td class="ops-name"><bdi>${esc(o.item_name ?? "—")}</bdi></td>
                                            <td class="text-slate-600 dark:text-slate-300">${o.quantity} ${window.__('operations_ui.clients.unit_singular')}</td>
                                            <td class="font-bold">${renderPaymentLines(o.payments, () => OperationsUI.formatCurrency(o.total_price ?? 0, o.currency_id))}</td>
                                            <td class="ops-end text-sm text-slate-600 dark:text-slate-300">${o.ordered_at ?? ""}
                                                ${o.id && window.OperationsCanRefund ? `<button onclick="window.showMerchandiseRefund(${o.id}, ${user.id})"
                                                    class="block ms-auto mt-1 text-rose-600 font-bold hover:underline">${window.__('operations_ui.clients.refund_button')}</button>` : ""}
                                            </td>
                                        </tr>`,
                                        )
                                        .join("")}
                                </tbody>
                            </table>`
                                : `
                            <p class="p-6 text-center text-slate-600 dark:text-slate-300 italic">${window.__('operations_ui.clients.no_purchase_history')}</p>`
                        }
                    </div>
                </div>
            </div>`;

        OperationsUI.openModal(window.__('operations_ui.clients.modal_title'), content);
    } catch (e) {
        if (version !== OperationsUI.modalVersion) return;
        console.error("Failed to load client details:", e);
        OperationsUI.openModal(
            window.__('operations_ui.clients.modal_title'),
            `
            <div class="flex flex-col items-center py-16 gap-4">
                <svg class="w-12 h-12 text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                </svg>
                <p class="text-rose-600 dark:text-rose-400 font-bold">${window.__('operations_ui.clients.client_details_failed')}</p>
                <p class="text-sm text-slate-600 dark:text-slate-300">${esc(e.message)}</p>
                <button onclick="OperationsUI.closeModal()" class="px-4 py-2 bg-slate-100 dark:bg-slate-800 rounded-xl text-sm font-medium">${window.__('operations_ui.clients.close_button')}</button>
            </div>`,
        );
    }
}

export function showRefundModal(bookingId, _maxAmount, _currencyId, userId) {
    return openRefundModal({
        kind: "booking",
        id: bookingId,
        userId,
        onDone: () => {
            showClientDetails(userId);
            renderClients();
        },
    });
}

export function showMerchandiseRefund(orderId, userId) {
    return openRefundModal({
        kind: "merchandise",
        id: orderId,
        userId,
        onDone: () => {
            showClientDetails(userId);
            if (typeof window.updateGlobalStats === "function") window.updateGlobalStats();
        },
    });
}

window.renderClients = renderClients;
window.showClientDetails = showClientDetails;
window.showRefundModal = showRefundModal;
window.showMerchandiseRefund = showMerchandiseRefund;
