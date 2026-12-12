(function (S) {
    "use strict";

    const { state, api, render, modal, ui } = S;
    let usersRequestId = 0;
    const fieldValidationIds = {};
    const fieldValidationTimers = {};

    S.walkin = {
        loadUsers: async (sessionId) => {
            if (state.walkin.usersLoaded && state.walkin.loadedSessionId === sessionId) return;
            const requestId = ++usersRequestId;
            state.walkin.usersLoading = true;
            state.walkin.usersError = "";
            state.walkin.loadedSessionId = sessionId;
            render.walkinExisting();
            try {
                const json = await api.getUsers(sessionId);
                if (requestId !== usersRequestId) return;
                if (json.success) {
                    state.walkin.allUsers = json.data;
                    state.walkin.usersLoaded = true;
                } else {
                    state.walkin.usersError = json.message || window.__("scheduler_ui.walkin.users_load_failed");
                }
            } catch (err) {
                if (requestId === usersRequestId) {
                    state.walkin.usersError = err.message || window.__("scheduler_ui.walkin.users_load_failed");
                }
            } finally {
                if (requestId === usersRequestId) {
                    state.walkin.usersLoading = false;
                    render.walkinExisting();
                    S.walkin._updateSubmitButtonState();
                    S.walkin._updateNewSubmitButtonState();
                }
            }
        },

        filter: () => {
            const q = state.walkin.search.toLowerCase().trim();
            const selectedIds = new Set(state.walkin.selected.map(u => u.id));
            const existingAttendeeIds = new Set(
                state.modal.bookings.map(b => b.user?.id).filter(Boolean)
            );
            return state.walkin.allUsers
                .filter(u =>
                    !selectedIds.has(u.id) &&
                    !existingAttendeeIds.has(u.id) &&
                    (!q || u.label.toLowerCase().includes(q))
                )
                .slice(0, 25);
        },

        _updateSubmitButtonState: () => {
            const session = state.modal.session;
            const availableSpots = session?.available_spots ?? null;
            const btn = ui.$("btn-submit-existing");
            if (!btn) return;
            if (availableSpots !== null && state.walkin.selected.length >= availableSpots) {
                btn.disabled = true;
                btn.classList.add("disabled:opacity-30", "disabled:cursor-not-allowed");
                btn.classList.remove("bg-primary-600", "hover:bg-primary-500");
                btn.classList.add("bg-primary-500", "hover:bg-primary-400");
                state.walkin.error = window.__("scheduler_ui.walkin.no_spots");
                ui.text("walkin-existing-error-msg", window.__("scheduler_ui.walkin.no_spots_detail"));
                ui.show("walkin-existing-error");
            } else {
                btn.disabled = false;
                btn.classList.add("bg-primary-600", "hover:bg-primary-500");
                btn.classList.remove("bg-primary-500", "hover:bg-primary-400");
                ui.hide("walkin-existing-error");
            }
        },

        _updateNewSubmitButtonState: () => {
            const btn = ui.$("btn-submit-new");
            if (!btn) return;
            const hasFullname = !!state.walkin.newUser.fullname;
            const hasPhone = !!state.walkin.newUser.phone_number;
            if (state.walkin.submitting || !hasFullname || !hasPhone) {
                btn.disabled = true;
                btn.classList.add("opacity-30", "cursor-not-allowed");
                btn.classList.remove("bg-primary-600", "hover:bg-primary-500");
            } else {
                btn.disabled = false;
                btn.classList.add("bg-primary-600", "hover:bg-primary-500");
                btn.classList.remove("opacity-30", "cursor-not-allowed");
            }
        },

        select: (user) => {
            const spots = state.modal.session?.available_spots ?? null;
            if (spots !== null && state.walkin.selected.length >= spots) {
                state.walkin.error = window.__("scheduler_ui.walkin.no_spots");
                render.walkinExisting();
                S.walkin._updateSubmitButtonState();
                return;
            }
            if (!state.walkin.selected.find(u => u.id === user.id)) {
                state.walkin.selected.push(user);
            }
            state.walkin.search = "";
            state.walkin.dropdownOpen = false;
            state.walkin.error = "";
            ui.val("walkin-search", "");
            render.walkinExisting();
            S.walkin._updateSubmitButtonState();
        },

        remove: (userId) => {
            state.walkin.selected = state.walkin.selected.filter(u => u.id !== userId);
            render.walkinExisting();
            S.walkin._updateSubmitButtonState();
        },

        switchMode: (mode) => {
            state.walkin.mode = mode;
            render.walkinExisting();
            render.walkinNew();
            S.walkin._updateSubmitButtonState();
            S.walkin._updateNewSubmitButtonState();
        },

        validateField: (field, value) => {
            const requestId = (fieldValidationIds[field] || 0) + 1;
            fieldValidationIds[field] = requestId;
            clearTimeout(fieldValidationTimers[field]);

            fieldValidationTimers[field] = setTimeout(async () => {
                if (!value || value.length < 3) {
                    if (requestId !== fieldValidationIds[field]) return;
                    delete state.walkin.newErrors[field];
                    render.walkinNew();
                    return;
                }
                try {
                    const json = await api.validateField(field, value);
                    if (requestId !== fieldValidationIds[field]) return;
                    if (json.success && !json.data.available) {
                        const label = field === "phone_number" ? window.__("scheduler_ui.walkin.phone_label") : window.__("scheduler_ui.walkin.email_label");
                        state.walkin.newErrors[field] = [window.__("scheduler_ui.walkin.already_registered").replace(":label", label)];
                    } else {
                        delete state.walkin.newErrors[field];
                    }
                    render.walkinNew();
                } catch (_) {
                    // Availability checks are advisory; submit still performs authoritative validation.
                }
            }, 500);
        },

        submitExisting: async () => {
            if (!state.walkin.selected.length || state.walkin.submitting) return;
            state.walkin.submitting = true;
            state.walkin.error = "";
            render.walkinExisting();
            try {
                const userIds = state.walkin.selected.map(u => u.id);
                const json = await api.postExistingWalkIn(state.modal.sessionId, userIds);
                if (json.success) {
                    state.walkin.selected = [];
                    modal.showToast(json.message || window.__("scheduler_ui.walkin.walkins_added"));
                    S.toaster.success(json.message || window.__("scheduler_ui.walkin.walkins_added"));
                    modal.switchTab("attendees");
                    await modal.fetchDetails(state.modal.sessionId);
                    await S.events.loadSessions();
                } else {
                    state.walkin.error = json.message || window.__("scheduler_ui.walkin.walkins_failed");
                    S.toaster.error(state.walkin.error);
                }
            } catch (err) {
                const firstError = err.errors
                    ? Object.values(err.errors).flat().filter(Boolean)[0]
                    : null;
                state.walkin.error = firstError || err.message || window.__("scheduler_ui.walkin.connection_failed");
                S.toaster.error(state.walkin.error);
            } finally {
                state.walkin.submitting = false;
                render.walkinExisting();
                S.walkin._updateSubmitButtonState();
            }
        },

        submitNew: async () => {
            const newUser = state.walkin.newUser;
            if (state.walkin.submitting) return;

            if (!newUser.fullname || !newUser.phone_number) {
                state.walkin.newSubmitAttempted = true;
                if (!newUser.fullname) state.walkin.newErrors.fullname = [window.__("scheduler_ui.walkin.fullname_required")];
                if (!newUser.phone_number) state.walkin.newErrors.phone_number = [window.__("scheduler_ui.walkin.phone_required")];
                render.walkinNew();
                S.walkin._updateNewSubmitButtonState();
                return;
            }

            const hasValidationErrors = Object.keys(state.walkin.newErrors).length > 0;
            if (hasValidationErrors) {
                S.toaster.warning(window.__("scheduler_ui.walkin.validation_errors"));
                return;
            }

            state.walkin.submitting = true;
            state.walkin.newErrors = {};
            render.walkinNew();
            S.walkin._updateNewSubmitButtonState();
            try {
                const payload = { ...newUser };
                if (!payload.password) payload.password = "pilates";

                const json = await api.postNewWalkIn(state.modal.sessionId, payload);

                if (json.success) {
                    state.walkin.newUser = { fullname: "", phone_number: "", email: "", password: "" };
                    state.walkin.newSubmitAttempted = false;
                    ui.val("input-fullname", "");
                    ui.val("input-phone", "");
                    ui.val("input-email", "");

                    modal.showToast(json.message || window.__("scheduler_ui.walkin.member_created"));
                    S.toaster.success(json.message || window.__("scheduler_ui.walkin.member_created_added"));
                    modal.switchTab("attendees");
                    await modal.fetchDetails(state.modal.sessionId);
                    await S.events.loadSessions();
                } else {
                    state.walkin.newErrors.general = json.message || window.__("scheduler_ui.walkin.member_create_failed");
                    S.toaster.error(state.walkin.newErrors.general);
                }
            } catch (err) {
                if (err.status === 422) {
                    state.walkin.newErrors = err.errors || {};
                    S.toaster.warning(window.__("scheduler_ui.walkin.check_form"));
                } else {
                    state.walkin.newErrors.general = err.message || window.__("scheduler_ui.walkin.something_wrong");
                    S.toaster.error(state.walkin.newErrors.general);
                }
            } finally {
                state.walkin.submitting = false;
                render.walkinNew();
                S.walkin._updateNewSubmitButtonState();
            }
        },

    };

})(window.Scheduler);
