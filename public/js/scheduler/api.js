// public/js/scheduler/api.js
(function (S) {
    'use strict';

    const BASE = '/admin/scheduler';

    const ROUTES = Object.freeze({
        sessions:       `${BASE}/sessions`,
        session:        (id)                   => `${BASE}/sessions/${id}`,
        users:          (sessionId, purpose = null) => {
            const params = new URLSearchParams({ session_id: sessionId });
            if (purpose) params.set('purpose', purpose);
            return `${BASE}/users?${params}`;
        },
        attendance:     (sessionId, bookingId) => `${BASE}/sessions/${sessionId}/attendance/${bookingId}`,
        capacity:       (sessionId)            => `${BASE}/sessions/${sessionId}/capacity`,
        walkInExisting: (sessionId)            => `${BASE}/sessions/${sessionId}/walkin/existing`,
        walkInNew:      (sessionId)            => `${BASE}/sessions/${sessionId}/walkin/new`,
        validateField:  `${BASE}/walkin/validate`,
        daysInMonth:    `${BASE}/sessions/days-in-month`,
        instructors:    `${BASE}/instructors`,
        categories:     `${BASE}/categories`,
        waitlist:       (sessionId)            => `${BASE}/sessions/${sessionId}/waitlist`,
        waitlistEntry:  (sessionId, entryId)   => `${BASE}/sessions/${sessionId}/waitlist/${entryId}`,
        waitlistAssign: (sessionId)            => `${BASE}/sessions/${sessionId}/waitlist/assign`,
    });

    const csrf = () => {
        const c = document.cookie.split('; ').find(r => r.startsWith('XSRF-TOKEN='));
        if (c) return decodeURIComponent(c.split('=')[1]);
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
    };

    const request = async (url, options = {}) => {
        const headers = {
            'Accept':           'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...options.headers,
        };

        if (options.method && options.method !== 'GET') {
            headers['X-XSRF-TOKEN'] = csrf();
            if (!(options.body instanceof FormData)) {
                headers['Content-Type'] = 'application/json';
            }
        }

        const response = await fetch(url, { ...options, headers, credentials: 'same-origin' });

        if (response.status === 422) {
            const err = await response.json();
            throw { status: 422, errors: err.errors, message: err.message };
        }

        if (!response.ok) {
            const err = await response.json().catch(() => ({}));
            throw {
                status:   response.status,
                message:  err.message || window.__('scheduler_ui.api.network_error'),
                code:     err.code,
                conflict: err.errors?.conflict,
            };
        }

        return response.json();
    };

    S.api = {

        getSessions: (date, page, perPage, instructorId = null, categoryId = null) => {
            const params = new URLSearchParams({ date, page, per_page: perPage });
            if (instructorId) params.append('instructor_id', instructorId);
            if (categoryId) params.append('category_id', categoryId);
            return request(`${ROUTES.sessions}?${params}`);
        },

        getSession: (sessionId) =>
            request(ROUTES.session(sessionId)),

        getUsers: (sessionId, purpose = null) =>
            request(ROUTES.users(sessionId, purpose)),

        postAttendance: (sessionId, bookingId, status) =>
            request(ROUTES.attendance(sessionId, bookingId), {
                method: 'POST',
                body:   JSON.stringify({ status }),
            }),

        postCapacity: (sessionId, capacity, reason) =>
            request(ROUTES.capacity(sessionId), {
                method: 'POST',
                body:   JSON.stringify({ capacity, reason }),
            }),

        postExistingWalkIn: (sessionId, userIds) =>
            request(ROUTES.walkInExisting(sessionId), {
                method: 'POST',
                body:   JSON.stringify({ user_ids: userIds }),
            }),

        postNewWalkIn: (sessionId, userData) =>
            request(ROUTES.walkInNew(sessionId), {
                method: 'POST',
                body:   JSON.stringify(userData),
            }),

        validateField: (field, value) => {
            const params = new URLSearchParams({ field, value });
            return request(`${ROUTES.validateField}?${params}`);
        },

        getDaysInMonth: (year, month) => {
            const params = new URLSearchParams({ year, month });
            return request(`${ROUTES.daysInMonth}?${params}`);
        },

        getInstructors: () =>
            request(ROUTES.instructors),

        getCategories: () =>
            request(ROUTES.categories),

        getWaitlist: (sessionId) =>
            request(ROUTES.waitlist(sessionId)),

        addToWaitlist: (sessionId, userId, replaceEntryId = null) =>
            request(ROUTES.waitlist(sessionId), {
                method: 'POST',
                body:   JSON.stringify({ user_id: userId, replace_entry_id: replaceEntryId }),
            }),

        removeFromWaitlist: (sessionId, entryId) =>
            request(ROUTES.waitlistEntry(sessionId, entryId), { method: 'DELETE' }),

        assignWaitlistSeat: (sessionId, entryId = null) =>
            request(ROUTES.waitlistAssign(sessionId), {
                method: 'POST',
                body: JSON.stringify(entryId === null ? {} : { entry_id: entryId }),
            }),
    };

})(window.Scheduler);
