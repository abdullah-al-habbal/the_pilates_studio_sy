// public/js/scheduler/waitlist.js
// Waitlist tab of the session modal: whether the session takes new clients (and why not), the live
// queue in order, add a client, remove a client. The waitlist is always on; the server decides per
// session (state: open | free_spots | started | cancelled | class_inactive | no_capacity | join_window_closed).
(function (S) {
    'use strict';

    const { state, api, ui } = S;
    const t = (key) => window.__(`waitlist_ui.${key}`);

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    })[c]);

    const fresh = () => ({
        loading: false,
        saving: false,
        error: '',
        state: '',
        stateMessage: '',
        canAdd: false,
        entries: [],
        openVacancies: 0,
        freeSpots: 0,
        hasUrgent: false,
        replace: null,
        users: [],
        confirmId: null,
        sessionId: null,
    });

    state.waitlist = fresh();
    let requestVersion = 0;

    const isCurrent = (version, sessionId) =>
        version === requestVersion
        && state.modal.sessionId === sessionId
        && state.waitlist.sessionId === sessionId;

    const formatTime = (iso) => {
        const date = iso ? new Date(iso) : null;
        if (!date || Number.isNaN(date.getTime())) return '';
        return date.toLocaleString(document.documentElement.lang || undefined, {
            weekday: 'short', hour: '2-digit', minute: '2-digit',
        });
    };

    function entryRow(entry) {
        const user = entry.user ?? { name: '—', phone: '', initial: '?', credits: 0 };
        const confirming = state.waitlist.confirmId === entry.id;
        const canAssign = state.waitlist.freeSpots > 0 && entry.eligible;
        const eligibility = entry.eligible
            ? `<span class="text-green-700 dark:text-green-400">${escapeHtml(t('eligible'))}</span>`
            : `<span class="text-amber-700 dark:text-amber-400">${escapeHtml(t('not_eligible'))}</span>`;

        return `
<li class="flex items-center gap-3 px-4 py-3 rounded-2xl border border-gray-100 dark:border-gray-800 bg-white dark:bg-gray-900">
    <span class="w-7 text-center text-sm font-black tabular-nums text-gray-500" aria-label="${escapeHtml(t('position'))}">${entry.position}</span>
    <span class="w-9 h-9 rounded-full bg-violet-100 dark:bg-violet-900/40 text-violet-700 dark:text-violet-300 flex items-center justify-center font-bold" aria-hidden="true">${escapeHtml(user.initial)}</span>
    <div class="flex-1 min-w-0">
        <p class="text-sm font-bold truncate">${escapeHtml(user.name)}</p>
        <p class="text-xs text-gray-500 truncate">
            ${escapeHtml(user.phone)} · ${escapeHtml(t('credits'))}: <span class="tabular-nums">${Number(user.credits) || 0}</span> · ${eligibility}
            ${entry.added_by_staff ? ` · ${escapeHtml(t('added_by_staff'))}` : ''}
        </p>
    </div>
    ${entry.offer ? `<p class="text-xs text-violet-700 dark:text-violet-300">${escapeHtml(t('offer_expires'))}: ${escapeHtml(formatTime(entry.offer.expires_at))}</p>` : ''}
    ${canAssign ? `<button type="button" data-waitlist-assign="${entry.id}" class="shrink-0 px-3 py-1.5 rounded-lg text-xs font-bold text-violet-700 hover:bg-violet-50 dark:text-violet-300 dark:hover:bg-violet-900/20" ${state.waitlist.saving ? 'disabled' : ''}>${escapeHtml(t('assign_seat'))}</button>` : ''}
    <button type="button" data-waitlist-remove="${entry.id}"
        class="shrink-0 px-3 py-1.5 rounded-lg text-xs font-bold ${confirming ? 'bg-red-600 text-white' : 'text-red-600 hover:bg-red-50 dark:hover:bg-red-900/20'}"
        ${state.waitlist.saving ? 'disabled' : ''}>
        ${escapeHtml(confirming ? t('remove_confirm') : t('remove'))}
    </button>
</li>`;
    }

    S.waitlist = {
        reset: () => {
            requestVersion++;
            state.waitlist = fresh();
        },

        render: () => {
            const w = state.waitlist;

            if (w.confirmId !== null && !w.entries.some((entry) => entry.id === w.confirmId)) {
                w.confirmId = null;
            }

            ui.text('waitlist-count', w.entries.length);
            ui.text('waitlist-open-spots', w.openVacancies);
            w.loading && w.entries.length === 0 ? ui.show('waitlist-skeleton') : ui.hide('waitlist-skeleton');

            const notice = ui.$('waitlist-state');
            if (notice) {
                // Only rewrite on change, so the polite live region announces each state once.
                if (notice.textContent !== w.stateMessage) notice.textContent = w.stateMessage;
                notice.dataset.state = w.state;
                w.stateMessage ? ui.show('waitlist-state') : ui.hide('waitlist-state');
            }

            w.hasUrgent ? ui.show('waitlist-urgent') : ui.hide('waitlist-urgent');
            const assignNext = ui.$('waitlist-assign-next');
            if (assignNext) assignNext.hidden = w.freeSpots < 1 || !w.entries.some((entry) => entry.eligible);
            w.canAdd && !w.loading ? ui.show('waitlist-add-form') : ui.hide('waitlist-add-form');

            if (w.error) {
                ui.text('waitlist-error', w.error);
                ui.show('waitlist-error');
            } else {
                ui.hide('waitlist-error');
            }

            if (!w.loading && w.entries.length === 0) {
                ui.show('waitlist-empty');
                ui.hide('waitlist-list');
            } else {
                ui.hide('waitlist-empty');
                ui.html('waitlist-list', w.entries.map(entryRow).join(''));
                ui.show('waitlist-list');
            }

            const options = ui.$('waitlist-add-options');
            const queued = new Set(w.entries.map((e) => e.user?.id));
            const availableUsers = w.users.filter((u) => !queued.has(u.id));
            if (options) {
                options.replaceChildren(...availableUsers
                    .map((u) => Object.assign(document.createElement('option'), { value: u.label })));
            }

            const addEmpty = ui.$('waitlist-add-empty');
            if (addEmpty) {
                const show = w.canAdd && !w.loading && availableUsers.length === 0;
                addEmpty.hidden = !show;
                if (show) addEmpty.textContent = t('no_available_clients');
            }

            const submit = ui.$('waitlist-add-submit');
            if (submit) {
                submit.disabled = w.saving;
                const label = w.replace ? t('replace') : t('add_client');
                if (submit.textContent.trim() !== label) submit.textContent = label;
            }
        },

        load: async (sessionId) => {
            const version = ++requestVersion;
            state.waitlist.sessionId = sessionId;
            state.waitlist.loading = true;
            state.waitlist.saving = false;
            state.waitlist.error = '';
            state.waitlist.replace = null;
            state.waitlist.confirmId = null;
            S.waitlist.render();

            try {
                const [queue, users] = await Promise.all([
                    api.getWaitlist(sessionId),
                    state.waitlist.users.length ? null : api.getUsers(sessionId, 'waitlist'),
                ]);
                if (!isCurrent(version, sessionId)) return;
                state.waitlist.state = queue.data.state ?? '';
                state.waitlist.stateMessage = queue.data.state_message ?? '';
                state.waitlist.canAdd = Boolean(queue.data.can_add);
                state.waitlist.entries = queue.data.entries ?? [];
                state.waitlist.openVacancies = queue.data.open_vacancies ?? 0;
                state.waitlist.hasUrgent = Boolean(queue.data.has_urgent_vacancy);
                state.waitlist.freeSpots = Number(queue.data.free_spots) || 0;
                if (users?.success) state.waitlist.users = users.data;
            } catch (err) {
                if (isCurrent(version, sessionId)) {
                    state.waitlist.error = err.message || window.__('scheduler_ui.api.network_error');
                }
            } finally {
                if (isCurrent(version, sessionId)) {
                    state.waitlist.loading = false;
                    S.waitlist.render();
                }
            }
        },

        add: async () => {
            if (state.waitlist.saving) return;
            const label = (ui.val('waitlist-add-input') || '').trim();
            const user = state.waitlist.users.find((u) => u.label === label);

            if (!user) {
                state.waitlist.replace = null;
                state.waitlist.error = t('select_client');
                S.waitlist.render();
                ui.$('waitlist-add-input')?.focus();
                return;
            }

            state.waitlist.saving = true;
            state.waitlist.error = '';
            state.waitlist.confirmId = null;
            S.waitlist.render();
            const sessionId = state.modal.sessionId;
            const version = ++requestVersion;

            // After a time-conflict refusal the same submit, once more for the same client, replaces
            // the overlapping entry (the server does both in one transaction).
            const pending = state.waitlist.replace;
            const replaceEntryId = pending && pending.userId === user.id ? pending.entryId : null;

            try {
                await api.addToWaitlist(sessionId, user.id, replaceEntryId);
                if (!isCurrent(version, sessionId)) return;
                state.waitlist.replace = null;
                ui.val('waitlist-add-input', '');
                await S.waitlist.afterChange();
            } catch (err) {
                if (!isCurrent(version, sessionId)) return;
                if (err.code === 'WAITLIST_TIME_CONFLICT' && err.conflict) {
                    state.waitlist.replace = { userId: user.id, entryId: err.conflict.entry_id };
                    state.waitlist.error = err.message;
                } else {
                    state.waitlist.replace = null;
                    await S.waitlist.refreshAfterRefusal(err);
                }
            } finally {
                if (isCurrent(version, sessionId)) {
                    state.waitlist.saving = false;
                    S.waitlist.render();
                }
            }
        },

        remove: async (entryId) => {
            // First click arms the button, second click removes.
            if (state.waitlist.confirmId !== entryId) {
                state.waitlist.confirmId = entryId;
                S.waitlist.render();
                ui.$('waitlist-list')?.querySelector(`[data-waitlist-remove="${entryId}"]`)?.focus();
                return;
            }

            state.waitlist.confirmId = null;
            state.waitlist.saving = true;
            state.waitlist.error = '';
            S.waitlist.render();
            const sessionId = state.modal.sessionId;
            const version = ++requestVersion;

            try {
                await api.removeFromWaitlist(sessionId, entryId);
                if (!isCurrent(version, sessionId)) return;
                await S.waitlist.afterChange();
            } catch (err) {
                if (isCurrent(version, sessionId)) await S.waitlist.refreshAfterRefusal(err);
            } finally {
                if (isCurrent(version, sessionId)) {
                    state.waitlist.saving = false;
                    S.waitlist.render();
                }
            }
        },

        assign: async (entryId = null) => {
            if (state.waitlist.saving) return;
            state.waitlist.saving = true;
            state.waitlist.error = '';
            state.waitlist.confirmId = null;
            S.waitlist.render();
            const sessionId = state.modal.sessionId;
            const version = ++requestVersion;
            try {
                await api.assignWaitlistSeat(sessionId, entryId);
                if (!isCurrent(version, sessionId)) return;
                await S.waitlist.afterChange();
            } catch (err) {
                if (isCurrent(version, sessionId)) await S.waitlist.refreshAfterRefusal(err);
            } finally {
                if (isCurrent(version, sessionId)) {
                    state.waitlist.saving = false;
                    S.waitlist.render();
                }
            }
        },

        // A refused add/remove usually means the session or queue changed since the tab loaded
        // (a seat freed, the class started, someone left): reload, then show the server's reason.
        refreshAfterRefusal: async (err) => {
            const message = err.errors ? Object.values(err.errors).flat().join(' ') : (err.message || '');
            if (err.status !== undefined && err.status < 500) {
                await S.waitlist.load(state.modal.sessionId);
            }
            state.waitlist.error = message;
            S.waitlist.render();
        },

        afterChange: async () => {
            await S.waitlist.load(state.modal.sessionId);
            await S.events?.loadSessions?.();
            // Refresh modal seat count to reflect any capacity changes from waitlist actions.
            if (state.modal.sessionId) {
                await S.modal.fetchDetails(state.modal.sessionId);
            }
        },

        bind: () => {
            ui.$('waitlist-add-form')?.addEventListener('submit', (e) => {
                e.preventDefault();
                S.waitlist.add();
            });

            ui.$('waitlist-add-input')?.addEventListener('input', () => {
                const label = (ui.val('waitlist-add-input') || '').trim();
                const user = state.waitlist.users.find((u) => u.label === label);
                if (!user || !state.waitlist.replace || state.waitlist.replace.userId !== user.id) {
                    state.waitlist.replace = null;
                    state.waitlist.error = '';
                }
                S.waitlist.render();
            });

            ui.$('waitlist-list')?.addEventListener('click', (e) => {
                const assignButton = e.target.closest('[data-waitlist-assign]');
                if (assignButton) S.waitlist.assign(Number(assignButton.dataset.waitlistAssign));
                const button = e.target.closest('[data-waitlist-remove]');
                if (button) S.waitlist.remove(Number(button.dataset.waitlistRemove));
            });
            ui.$('waitlist-assign-next')?.addEventListener('click', () => S.waitlist.assign());

            ui.$('waitlist-list')?.addEventListener('focusout', (e) => {
                // Leaving an armed remove button disarms it.
                if (e.target.matches?.('[data-waitlist-remove]') && state.waitlist.confirmId !== null
                    && !e.currentTarget.contains(e.relatedTarget)) {
                    state.waitlist.confirmId = null;
                    S.waitlist.render();
                }
            });
        },
    };
})(window.Scheduler);
