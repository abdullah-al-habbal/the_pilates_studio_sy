// public/js/scheduler/events.js
(function (S) {
    'use strict';

    const { state, api, render, modal, ui, walkin } = S;

    S.events = {
        bind: () => {
            ui.$('btn-today')?.addEventListener('click', () => {
                state.selectedDate      = new Date().toISOString().slice(0, 10);
                state.meta.current_page = 1;
                ui.val('input-date', state.selectedDate);
                S.events.loadSessions();
            });

            ui.$('btn-refresh')?.addEventListener('click', () => S.events.loadSessions());

            ui.$('input-date')?.addEventListener('change', (e) => {
                state.selectedDate      = e.target.value;
                state.meta.current_page = 1;
                S.events.loadSessions();
            });

            ui.$('input-instructor')?.addEventListener('change', (e) => {
                state.selectedInstructorId = e.target.value || null;
                state.meta.current_page    = 1;
                S.events.loadSessions();
            });

            ui.$('input-category')?.addEventListener('change', (e) => {
                state.selectedCategoryId = e.target.value || null;
                state.meta.current_page  = 1;
                S.events.loadSessions();
            });

            ui.$('btn-prev')?.addEventListener('click',
                () => S.events.changePage(state.meta.current_page - 1));
            ui.$('btn-next')?.addEventListener('click',
                () => S.events.changePage(state.meta.current_page + 1));

            ui.$('btn-retry')?.addEventListener('click', () => S.events.loadSessions());

            ui.$('btn-close-modal')?.addEventListener('click', modal.close);
            ui.$('modal-backdrop')?.addEventListener('click', modal.close);

            ui.$('btn-adjust-capacity')?.addEventListener('click', modal.openCapacityModal);
            ui.$('btn-close-capacity-modal')?.addEventListener('click', modal.closeCapacityModal);
            ui.$('capacity-modal-backdrop')?.addEventListener('click', modal.closeCapacityModal);
            ui.$('btn-cancel-capacity')?.addEventListener('click', modal.closeCapacityModal);
            ui.$('btn-save-capacity')?.addEventListener('click', modal.saveCapacity);

            ui.$('capacity-input')?.addEventListener('input', (e) => {
                state.capacity.newCapacity = e.target.value;
                state.capacity.error = '';
            });
            ui.$('capacity-reason')?.addEventListener('input', (e) => {
                state.capacity.reason = e.target.value;
            });

            ui.$('tab-btn-attendees')?.addEventListener('click', () => modal.switchTab('attendees'));
            ui.$('tab-btn-walkin')?.addEventListener('click',    () => modal.switchTab('walkin'));
            ui.$('tab-btn-waitlist')?.addEventListener('click',  () => modal.switchTab('waitlist'));
            S.waitlist?.bind();

            ui.$('walkin-mode-existing')?.addEventListener('click', () => walkin.switchMode('existing'));
            ui.$('walkin-mode-new')?.addEventListener('click',      () => walkin.switchMode('new'));

            const walkinSearch = ui.$('walkin-search');
            walkinSearch?.addEventListener('input', (e) => {
                state.walkin.search       = e.target.value;
                state.walkin.dropdownOpen = true;
                render.walkinExisting();
            });
            walkinSearch?.addEventListener('focus', async () => {
                state.walkin.dropdownOpen = true;
                if (!state.walkin.usersLoaded && state.modal.sessionId) {
                    await S.walkin.loadUsers(state.modal.sessionId);
                }
                render.walkinExisting();
            });

            document.addEventListener('click', (e) => {
                if (!ui.$('walkin-existing-section')?.contains(e.target)) {
                    state.walkin.dropdownOpen = false;
                    render.walkinExisting();
                }
            });

            ui.$('btn-submit-existing')?.addEventListener('click', walkin.submitExisting);

            ui.$('input-fullname')?.addEventListener('input', (e) => {
                state.walkin.newUser.fullname = e.target.value;
            });

            ui.$('input-phone')?.addEventListener('input', (e) => {
                state.walkin.newUser.phone_number = e.target.value;
                walkin.validateField('phone_number', e.target.value);
            });

            ui.$('input-email')?.addEventListener('input', (e) => {
                state.walkin.newUser.email = e.target.value;
                if (e.target.value.trim()) {
                    walkin.validateField('email', e.target.value.trim());
                } else {
                    delete state.walkin.newErrors.email;
                    render.walkinNew();
                }
            });

            ui.$('btn-submit-new')?.addEventListener('click', walkin.submitNew);
        },

        loadSessions: async (opts = {}) => {
            // A silent refresh keeps the current cards on screen and the scroll where it was.
            const silent = opts && opts.silent === true;
            const pageY  = window.scrollY;
            if (!silent) {
                state.loading = true;
                state.error   = null;
                render.all();
            }
            try {
                const json = await api.getSessions(
                    state.selectedDate,
                    state.meta.current_page,
                    state.meta.per_page,
                    state.selectedInstructorId,
                    state.selectedCategoryId
                );
                if (json.success) {
                    state.sessions     = json.data;
                    state.meta         = { ...state.meta, ...json.meta };
                    state.resolvedDate = new Date(state.selectedDate + 'T00:00:00')
                        .toLocaleDateString(undefined, {
                            weekday: 'long', year: 'numeric', month: 'long', day: 'numeric',
                        });
                } else {
                    state.error = {
                        title:   window.__('scheduler_ui.events.load_failed'),
                        message: json.message || window.__('scheduler_ui.events.could_not_retrieve'),
                    };
                }
            } catch (err) {
                console.error('[Scheduler:events] loadSessions error:', err);
                state.error = {
                    title:   window.__('scheduler_ui.events.connection_lost'),
                    message: window.__('scheduler_ui.events.check_connection'),
                };
            } finally {
                state.loading = false;
                render.all();
                if (silent) window.scrollTo(window.scrollX, pageY);
            }
        },

        changePage: (page) => {
            if (page < 1 || page > state.meta.last_page) return;
            state.meta.current_page = page;
            S.events.loadSessions();
        },

        initFlatpickr: () => {
            const input = ui.$('input-date');
            if (!input || typeof flatpickr === 'undefined') return;

            let enabledDates = [];

            const fetchDates = async (year, month) => {
                try {
                    const res = await api.getDaysInMonth(year, month);
                    if (res.success) {
                        enabledDates = res.data;
                        fp.set('enable', enabledDates);
                        fp.redraw();
                    }
                } catch (e) {
                    console.error('[Scheduler:events] Failed to fetch session dates', e);
                }
            };

            const fp = flatpickr(input, {
                dateFormat: 'Y-m-d',
                defaultDate: state.selectedDate,
                disableMobile: true,
                onMonthChange: (selectedDates, dateStr, instance) => {
                    fetchDates(instance.currentYear, instance.currentMonth + 1);
                },
                onYearChange: (selectedDates, dateStr, instance) => {
                    fetchDates(instance.currentYear, instance.currentMonth + 1);
                },
                onReady: (selectedDates, dateStr, instance) => {
                    fetchDates(instance.currentYear, instance.currentMonth + 1);

                    const style = document.createElement('style');
                    style.innerHTML = `
                        .flatpickr-day.has-session {
                            background: #fbbf24 !important;
                            color: #fff !important;
                            border-color: #f59e0b !important;
                        }
                        .flatpickr-day.has-session.selected {
                            background: #d97706 !important;
                            border-color: #b45309 !important;
                        }
                    `;
                    document.head.appendChild(style);
                },
                onDayCreate: (dObj, dStr, fp, dayElem) => {
                    const dateStr = dayElem.dateObj.toISOString().slice(0, 10);
                    if (enabledDates.includes(dateStr)) {
                        dayElem.classList.add('has-session');
                    }
                },
            });
        },

        loadInstructors: async () => {
            try {
                const json = await api.getInstructors();
                if (json.success) {
                    state.instructors = json.data;
                    render.instructorDropdown();
                }
            } catch (err) {
                console.error('[Scheduler:events] loadInstructors error:', err);
            }
        },

        loadCategories: async () => {
            try {
                const json = await api.getCategories();
                if (json.success) {
                    state.categories = json.data;
                    render.categoryDropdown();
                }
            } catch (err) {
                console.error('[Scheduler:events] loadCategories error:', err);
            }
        },

        toggleAttendance: async (bookingId, status) => {
            const booking = state.modal.bookings.find(b => b.id === bookingId);
            if (!booking || booking._pending) return;

            // The modal body scrolls, not the page: remember where it was and put it back after
            // the partial update, so toggling a client never jumps the list to the top.
            const scroller  = ui.$('attendees-list')?.closest('.overflow-y-auto');
            const scrollTop = scroller ? scroller.scrollTop : 0;
            const restore   = () => { if (scroller) scroller.scrollTop = scrollTop; };

            booking._pending = true;
            render.attendeesTab();
            restore();

            try {
                const json = await api.postAttendance(state.modal.sessionId, bookingId, status);

                if (json.success) {
                    const label = status === 'attended' ? window.__('scheduler_ui.events.marked_attended') : window.__('scheduler_ui.events.marked_missed');
                    S.toaster.success(`${window.__('scheduler_ui.events.attendance_prefix')} ${label} ${window.__('scheduler_ui.events.success_suffix')}`);

                    // Patch the one row in place instead of refetching and rebuilding everything.
                    booking.attendance = status;
                    booking._pending   = false;
                    if (status === 'missed') {
                        state.modal.bookings = state.modal.bookings.filter(b => b.id !== bookingId);
                    }
                    render.attendeesTab();
                    restore();

                    S.events.loadSessions({ silent: true });
                } else {
                    S.toaster.error(json.message || window.__('scheduler_ui.events.attendance_failed'));
                }
            } catch (err) {
                console.error('[Scheduler:events] toggleAttendance error:', err);
                S.toaster.error(window.__('scheduler_ui.events.attendance_retry'));
            } finally {
                booking._pending = false;
                render.attendeesTab();
                restore();
            }
        },
    };

})(window.Scheduler);
