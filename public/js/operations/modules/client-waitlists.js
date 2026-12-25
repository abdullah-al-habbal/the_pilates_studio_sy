// public/js/operations/modules/client-waitlists.js
//
// "Waitlists" view opened from the Client Workspace modal. Shows every waitlist the client is on
// (live first, then recent history) with its status, and lets staff remove a live entry, for a
// client who walks in and asks to leave a waitlist. The server decides which actions an entry
// has (`actions`); a closed entry is history and has none. Loading, confirmation and in-flight
// state live in memory only.
import { showClientDetails } from "./clients.js";

const state = {
    userId: null,
    userName: "",
    version: 0,
    confirmId: null,
    removingId: null,
};

const tr = (key) => window.__(`operations_ui.clients.${key}`);

const esc = (value) =>
    String(value ?? "").replace(/[&<>"']/g, (char) => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
    }[char]));

const locale = () => (document.documentElement.lang?.startsWith("ar") ? "ar" : "en");

const formatDateTime = (iso) => {
    if (!iso) return "—";
    const date = new Date(iso);
    return Number.isNaN(date.getTime())
        ? "—"
        : new Intl.DateTimeFormat(locale(), { dateStyle: "medium", timeStyle: "short" }).format(date);
};

const formatTime = (value) => {
    const [hours = 0, minutes = 0] = String(value ?? "").split(":").map(Number);
    return `${hours % 12 || 12}:${String(minutes).padStart(2, "0")} ${hours >= 12 ? "PM" : "AM"}`;
};

const STATUS_TONE = {
    waiting: "bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-300",
    offered: "bg-violet-100 text-violet-800 dark:bg-violet-900/30 dark:text-violet-300",
    booked: "bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300",
    booked_by_admin: "bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300",
    booked_directly: "bg-emerald-100 text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300",
};
const DEFAULT_TONE = "bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300";

function entryCard(entry) {
    const tone = STATUS_TONE[entry.status] ?? DEFAULT_TONE;
    const confirming = state.confirmId === entry.id;
    const removing = state.removingId === entry.id;
    const busy = state.removingId !== null;

    const meta = [
        entry.session_date
            ? `<span dir="ltr" class="tabular-nums">${esc(entry.session_date)} · ${esc(formatTime(entry.start_time))} – ${esc(formatTime(entry.end_time))}</span>`
            : "",
        entry.instructor ? `<span>${esc(entry.instructor)}</span>` : "",
        entry.category ? `<span>${esc(entry.category)}</span>` : "",
    ].filter(Boolean).join(`<span aria-hidden="true" class="text-slate-300">•</span>`);

    const details = [
        entry.is_live && entry.position
            ? esc(tr("waitlist_position").replace(":position", entry.position).replace(":size", entry.queue_size ?? entry.position))
            : "",
        esc(tr("waitlist_joined").replace(":date", formatDateTime(entry.joined_at))),
        entry.offer_expires_at ? esc(tr("waitlist_offer_expires").replace(":date", formatDateTime(entry.offer_expires_at))) : "",
        entry.added_by_staff ? esc(tr("waitlist_added_by_staff")) : "",
    ].filter(Boolean).map((text) => `<li>${text}</li>`).join("");

    const canRemove = entry.actions.includes("remove");
    const removeButton = canRemove
        ? `<button type="button" data-waitlist-remove="${entry.id}" data-session="${entry.session_id}" ${busy ? "disabled" : ""}
                   class="px-4 py-2 rounded-lg text-xs font-bold transition-colors disabled:opacity-50 disabled:cursor-not-allowed ${confirming ? "bg-rose-600 text-white hover:bg-rose-700" : "bg-rose-50 text-rose-700 hover:bg-rose-100 dark:bg-rose-900/20 dark:text-rose-300"}">
               ${esc(removing ? tr("waitlist_removing") : confirming ? tr("waitlist_remove_confirm") : tr("waitlist_remove"))}
           </button>`
        : `<span class="text-xs text-slate-600 dark:text-slate-300">${esc(tr("waitlist_no_actions"))}</span>`;

    const schedulerLink = entry.session_date
        ? `<a href="/admin/scheduler?date=${encodeURIComponent(entry.session_date)}&session=${Number(entry.session_id)}&tab=waitlist" target="_blank" rel="noopener"
              class="inline-flex min-h-9 items-center text-sm font-semibold text-primary-600 hover:underline">${esc(tr("waitlist_open_scheduler"))}</a>`
        : "";

    return `<li class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-4 space-y-3">
        <div class="flex items-start justify-between gap-3 flex-wrap">
            <div class="min-w-0">
                <p class="font-bold text-base break-words">${esc(entry.class_title ?? "—")}</p>
                <p class="mt-1 flex flex-wrap items-center gap-x-2 text-sm text-slate-500">${meta}</p>
            </div>
            <span class="shrink-0 rounded-full px-3 py-1 text-xs font-bold ${tone}">${esc(entry.status_label)}</span>
        </div>
        <ul class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-500">${details}</ul>
        <div class="flex items-center justify-between gap-3 flex-wrap pt-1">${schedulerLink}${removeButton}</div>
    </li>`;
}

function section(title, entries, emptyKey) {
    return `<section class="space-y-3">
        <h4 class="text-xs font-bold uppercase tracking-wide text-slate-600 dark:text-slate-300">${esc(title)} <span class="tabular-nums">(${entries.length})</span></h4>
        ${entries.length
            ? `<ul class="space-y-3">${entries.map(entryCard).join("")}</ul>`
            : `<p class="rounded-xl border border-dashed border-slate-300 dark:border-slate-600 p-4 text-sm text-slate-500">${esc(tr(emptyKey))}</p>`}
    </section>`;
}

function shell(body) {
    return `<div class="space-y-6">
        <button type="button" data-waitlist-back class="min-h-9 text-sm font-bold text-primary-600 hover:underline">← ${esc(tr("waitlist_back"))}</button>
        <div id="client-waitlists-body" class="space-y-6">${body}</div>
    </div>`;
}

function open(body) {
    OperationsUI.openModal(`${tr("waitlist_title")} · ${state.userName}`, shell(body));
    bind();
}

function renderLoading() {
    open(`<p class="text-slate-500" role="status">${esc(tr("waitlist_loading"))}</p>`);
}

function renderError() {
    open(`<div class="rounded-xl bg-rose-50 dark:bg-rose-900/20 p-4 space-y-3">
        <p class="text-rose-600 font-bold">${esc(tr("waitlist_failed"))}</p>
        <button type="button" data-waitlist-retry class="px-4 py-2 rounded-lg bg-rose-600 text-white text-xs font-bold">${esc(tr("waitlist_retry"))}</button>
    </div>`);
}

let lastData = null;

function renderData() {
    const body = document.getElementById("client-waitlists-body");
    if (!body || !lastData) return;
    body.innerHTML = section(tr("waitlist_live"), lastData.live, "waitlist_empty")
        + (lastData.history.length ? section(tr("waitlist_history"), lastData.history, "waitlist_history_empty") : "");
}

async function load({ silent = false } = {}) {
    const version = ++state.version;
    if (!silent) renderLoading();
    try {
        const result = await OperationsAPI.getClientWaitlists(state.userId);
        if (version !== state.version) return; // a newer load or a closed view wins
        lastData = result.data;
        if (silent) renderData();
        else { open(""); renderData(); }
    } catch (error) {
        if (version !== state.version) return;
        if (silent) OperationsUI.toast(error.message || tr("waitlist_failed"), "error");
        else renderError();
    }
}

async function remove(sessionId, entryId) {
    if (state.removingId !== null) return;
    if (state.confirmId !== entryId) {
        state.confirmId = entryId;
        renderData();
        document.querySelector(`[data-waitlist-remove="${entryId}"]`)?.focus();
        return;
    }
    state.confirmId = null;
    state.removingId = entryId;
    renderData();
    try {
        await OperationsAPI.removeFromWaitlist(sessionId, entryId);
        OperationsUI.toast(tr("waitlist_removed"), "success");
    } catch (error) {
        // The entry may already be closed or gone (404/409): show the server's reason, then reload.
        OperationsUI.toast(error.message || tr("waitlist_failed"), "error");
    } finally {
        state.removingId = null;
        await load({ silent: true });
    }
}

function bind() {
    const root = document.getElementById("modal-container");
    root.onclick = (event) => {
        const removeBtn = event.target.closest("[data-waitlist-remove]");
        if (removeBtn) {
            remove(Number(removeBtn.dataset.session), Number(removeBtn.dataset.waitlistRemove));
            return;
        }
        if (event.target.closest("[data-waitlist-retry]")) { load(); return; }
        if (event.target.closest("[data-waitlist-back]")) {
            state.version++; // drop any response still in flight
            root.onclick = null;
            showClientDetails(state.userId);
        }
    };
}

export function showClientWaitlists(userId, fullname = "") {
    state.userId = Number(userId);
    state.userName = fullname;
    state.confirmId = null;
    state.removingId = null;
    lastData = null;
    return load();
}

window.showClientWaitlists = showClientWaitlists;
