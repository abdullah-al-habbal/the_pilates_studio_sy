// public/js/scheduler/modal.js
(function(S) {
    const { state, api, render } = S;

    S.modal = {
        open: async (sessionId, opts = {}) => {
            const restoredTab = S.urlState?.cleanTab?.(opts.tab) ?? 'attendees';
            const historyMode = opts.history ?? 'push';

            state.modal = {
                show: true,
                loading: false,
                tab: restoredTab,
                session: null,
                bookings: [],
                successMsg: '',
                error: '',
                notFound: false,
                sessionId: sessionId,
                persistUrl: historyMode === 'none',
            };
            
            state.walkin = {
                ...state.walkin,
                mode: 'existing',
                submitting: false,
                error: '',
                search: '',
                selected: [],
                dropdownOpen: false,
                newUser: { fullname: '', phone_number: '', email: '', password: '' },
                newErrors: {},
                newSubmitAttempted: false,
            };

            state.capacity = { show: false, saving: false, error: '' };
            S.waitlist?.reset();

            render.modal();
            const ok = await S.modal.fetchDetails(sessionId);

            if (!ok) {
                if (state.modal.notFound) {
                    S.toaster?.error?.(state.modal.error);
                    S.modal.close({ history: 'none' });
                    S.urlState?.sync?.({ mode: 'replace' });
                } else {
                    state.modal.persistUrl = historyMode === 'none';
                    S.toaster?.error?.(state.modal.error || window.__('scheduler_ui.api.network_error'));
                    render.modal();
                }
                return;
            }

            state.modal.persistUrl = true;
            if (historyMode !== 'none') {
                S.urlState?.sync?.({ mode: historyMode });
            }

            if (restoredTab === 'walkin') {
                S.walkin.loadUsers(sessionId);
            }
            if (restoredTab === 'waitlist') {
                S.waitlist.load(sessionId);
            }
        },

        close: (opts = {}) => {
            state.modal.show = false;
            state.modal.sessionId = null;
            state.modal.persistUrl = false;
            state.capacity = { show: false, saving: false, error: '' };
            render.modal();

            const historyMode = opts.history ?? 'push';
            if (historyMode !== 'none') {
                S.urlState?.sync?.({ mode: historyMode });
            }
        },

        switchTab: (tab, opts = {}) => {
            if (!state.modal.show) return;
            state.modal.tab = S.urlState?.cleanTab?.(tab) ?? tab;
            render.modalTabs();
            if (state.modal.tab === 'walkin') {
                S.walkin.loadUsers(state.modal.sessionId);
            }
            if (state.modal.tab === 'waitlist') {
                S.waitlist.load(state.modal.sessionId);
            }
            const historyMode = opts.history ?? 'replace';
            if (historyMode !== 'none') {
                S.urlState?.sync?.({ mode: historyMode });
            }
        },

        fetchDetails: async (sessionId) => {
            state.modal.loading = true;
            state.modal.error = '';
            state.modal.notFound = false;
            render.modalHeader();
            render.attendeesTab();
            let ok = false;
            
            try {
                const json = await api.getSession(sessionId);
                if (json.success) {
                    state.modal.session = json.data;
                    state.modal.bookings = json.data.bookings.map(b => ({ ...b, _pending: false }));
                    // Tab label count before the waitlist tab is opened.
                    S.ui.text('waitlist-count', json.data.waitlist_count ?? 0);
                    ok = true;
                } else {
                    state.modal.error = json.message || window.__('scheduler_ui.modal_errors.load_session_failed');
                    state.modal.bookings = [];
                }
            } catch (err) {
                if (err.status === 404) {
                    state.modal.notFound = true;
                    state.modal.error = err.message || window.__('scheduler_ui.modal_errors.session_not_found');
                } else {
                    console.error('Session Details Error:', err);
                    state.modal.error = err.message || window.__('scheduler_ui.modal_errors.load_session_failed');
                }
                state.modal.bookings = [];
            } finally {
                state.modal.loading = false;
                render.modalHeader();
                render.attendeesTab();
                render.walkinTab();
            }

            return ok;
        },

        retry: async () => {
            if (!state.modal.show || !state.modal.sessionId || state.modal.loading || state.modal.notFound) return;
            const ok = await S.modal.fetchDetails(state.modal.sessionId);
            if (!ok) {
                S.toaster?.error?.(state.modal.error || window.__('scheduler_ui.api.network_error'));
                return;
            }

            state.modal.persistUrl = true;
            S.urlState?.sync?.({ mode: 'replace' });
            if (state.modal.tab === 'walkin') S.walkin.loadUsers(state.modal.sessionId);
            if (state.modal.tab === 'waitlist') S.waitlist.load(state.modal.sessionId);
        },

        openCapacityModal: () => {
            const s = state.modal.session;
            if (!s) return;

            state.capacity = {
                show: true,
                saving: false,
                error: '',
                currentCapacity: s.capacity,
                reserved: s.reserved,
                minAllowed: s.reserved,
                newCapacity: s.capacity,
                reason: '',
            };
            render.capacityModal();
        },

        closeCapacityModal: () => {
            if (state.capacity.saving) return;
            state.capacity.show = false;
            render.capacityModal();
        },

        saveCapacity: async () => {
            const c = state.capacity;
            const val = parseInt(c.newCapacity, 10);

            if (!val || val < 1) {
                c.error = window.__('scheduler_ui.modal_errors.capacity_min');
                render.capacityModal();
                return;
            }
            if (val > 500) {
                c.error = window.__('scheduler_ui.modal_errors.capacity_max').replace(':max', 500);
                render.capacityModal();
                return;
            }
            if (val < c.minAllowed) {
                c.error = window.__('scheduler_ui.modal_errors.capacity_reserved').replace(':min', c.minAllowed);
                render.capacityModal();
                return;
            }
            if (!c.reason.trim()) {
                c.error = window.__('scheduler_ui.modal_errors.reason_required');
                render.capacityModal();
                return;
            }

            c.saving = true;
            c.error = '';
            render.capacityModal();

            try {
                const json = await api.postCapacity(state.modal.sessionId, val, c.reason.trim());
                if (json.success) {
                    state.capacity.show = false;
                    S.modal.showToast(window.__('scheduler_ui.modal_errors.capacity_updated'));
                    await S.modal.fetchDetails(state.modal.sessionId);
                    await S.events.loadSessions();
                } else {
                    c.error = json.message || window.__('scheduler_ui.modal_errors.capacity_update_failed');
                }
            } catch (err) {
                console.error('Capacity Update Error:', err);
                if (err.status === 422 && err.errors) {
                    c.error = Object.values(err.errors).flat().join(' ');
                } else {
                    c.error = err.message || window.__('scheduler_ui.modal_errors.capacity_update_retry');
                }
            } finally {
                c.saving = false;
                render.capacityModal();
            }
        },

        showToast: (msg, duration = 4000) => {
            state.modal.successMsg = msg;
            render.modalToast();
            setTimeout(() => {
                state.modal.successMsg = '';
                render.modalToast();
            }, duration);
        }
    };
})(window.Scheduler);
