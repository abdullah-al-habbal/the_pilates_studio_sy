// public/js/operations/api.js
//
// Every request of the panel. A failed one throws an Error with `status`, `errors` ({ field: [message] }), `code` and
// `data`: what shared/form.js and shared/text.js need to say what happened.
const OperationsAPI = (() => {
    const BASE = "/admin/operations";
    const query = (params) => new URLSearchParams(Object.entries(params).filter(([, value]) => value !== null && value !== undefined)).toString();
    const id = encodeURIComponent;
    /** The same key again means the same payment again: the server then records it once. */
    const once = (key) => (key ? { headers: { "Idempotency-Key": key } } : {});

    /** `body` is sent as JSON; a FormData (with files) as it is. */
    async function request(url, method = "GET", body = null, { headers = {}, timeout = body instanceof FormData ? 60_000 : 10_000 } = {}) {
        const isForm = body instanceof FormData;
        const config = {
            method,
            signal: AbortSignal.timeout(timeout),
            headers: {
                Accept: "application/json",
                "X-Requested-With": "XMLHttpRequest", // Else the server takes it for the page to go back to.
                "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').content,
                ...(isForm ? {} : { "Content-Type": "application/json" }),
                ...headers,
            },
        };
        if (body) config.body = isForm ? body : JSON.stringify(body);

        let response;
        let data;
        try {
            response = await fetch(url, config);
            if (response.status === 204) return null;
            // A proxy that refuses a large upload answers with HTML, not JSON.
            data = await response.json().catch((error) => {
                if (error.name === "SyntaxError") return {};
                throw error;
            });
        } catch (error) {
            console.error("API Error:", error);
            throw new Error(window.__(`operations_ui.common.${error.name === "TimeoutError" ? "timeout" : "unreachable"}`), { cause: error });
        }
        if (response.ok) return data;

        throw Object.assign(new Error(data.message || ""), { status: response.status, errors: data.errors ?? null, code: data.code ?? null, data });
    }

    /** Sends what is paid: `payment` is SplitPayment.payment(), lines of one or more currencies. */
    const pay = (url, body, { payments, rates_token, idempotencyKey }) => request(url, "POST", { ...body, payments, rates_token }, once(idempotencyKey));

    // Lists take { search, page, per_page, …filters } and answer `data` with
    // `meta.pagination` = { total, count, per_page, current_page, total_pages }.
    return {
        request,

        // ─── Clients and their packages ──────────────────────────────────
        getClients: (params = {}) => request(`${BASE}/clients?${query(params)}`),
        getClientsCursor: (search = "", cursor = null) => request(`${BASE}/clients?${query({ search, per_page: 20, pagination: "cursor", cursor })}`),
        createClient: (payload) => request(`${BASE}/clients`, "POST", payload),
        checkClientContact: (field, value) => request(`${BASE}/clients/contact?${query({ field, value })}`),
        getClientDetails: (userId) => request(`${BASE}/clients/${userId}/details`),
        getClientWaitlists: (userId) => request(`${BASE}/clients/${userId}/waitlists`),

        getPackages: (params = {}) => request(`${BASE}/packages?${query(params)}`),
        assignPackage: (userId, packageId, payment) => pay(`${BASE}/packages/${packageId}/assign`, { user_id: userId }, payment),
        // `purchase` = { currency_id, purchased_at, attended_session_ids, missed_session_ids, idempotency_key, exchange_rate_snapshot? }
        recordPastPurchase: (userId, packageId, purchase) => request(`${BASE}/packages/${packageId}/assign`, "POST", { user_id: userId, ...purchase }),
        getBackfillSessions: ({ userId, packageId, purchasedAt, cursor = null, date = null, instructorId = null, categoryId = null }) =>
            request(`${BASE}/bookings/backfill/sessions?${query({ user_id: userId, package_id: packageId, purchased_at: purchasedAt, per_page: 20, cursor, date, instructor_id: instructorId, category_id: categoryId })}`),

        getBookingSessions: (bookingId) => request(`${BASE}/bookings/${bookingId}/sessions`),
        saveBookingSessions: (bookingId, items) => request(`${BASE}/bookings/${bookingId}/sessions/batch`, "POST", { items }),
        updateBooking: (bookingId, { purchasedAt, expiresAt }) => request(`${BASE}/bookings/${bookingId}`, "PUT", { purchased_at: purchasedAt, expires_at: expiresAt || null }),
        freezeBooking: (bookingId) => request(`${BASE}/bookings/${bookingId}/freeze`, "POST"),
        unfreezeBooking: (bookingId) => request(`${BASE}/bookings/${bookingId}/unfreeze`, "POST"),
        cancelPendingPurchase: (bookingId) => request(`${BASE}/bookings/${bookingId}/cancel-pending`, "POST"),

        // ─── Money ───────────────────────────────────────────────────────
        getPaymentRates: () => request(`${BASE}/finance/rates`),
        previewPayment: (body) => request(`${BASE}/finance/payments/preview`, "POST", body),
        // 5 changes per page, newest first; data.recent_changes_meta = { current_page, last_page, per_page, total }.
        getRateHistory: (page = 1) => request(`${BASE}/finance/rates/history?page=${page}`),
        // body = { rate, expected_rate }: 409 RATE_CONFLICT when expected_rate is no longer current.
        updateExchangeRate: (currencyId, body) => request(`${BASE}/finance/rates/${id(currencyId)}`, "PUT", body),
        getDailyBalance(date = "", currencies = [], convertToBase = false) {
            const chosen = currencies.map((code) => `&currencies[]=${id(code)}`).join("");
            return request(`${BASE}/finance/daily?date=${id(date)}${convertToBase ? "&convertToBase=1" : ""}${chosen}`);
        },
        getExpenseBreakdown: (date) => request(`${BASE}/finance/expenses/breakdown?date=${id(date)}`),
        getExpenseCategories: (search) => request(`${BASE}/finance/categories?${query({ search })}`),
        recordExpense: (expense, payment) => pay(`${BASE}/finance/expenses`, expense, payment),
        getPendingExpenses: (params = {}) => request(`${BASE}/approvals/pending?${query(params)}`),
        approveExpense: (expenseId) => request(`${BASE}/approvals/${expenseId}/approve`, "POST"),
        rejectExpense: (expenseId, reason) => request(`${BASE}/approvals/${expenseId}/reject`, "POST", { rejection_reason: reason }),
        getRefundPreview: (bookingId) => request(`${BASE}/bookings/${bookingId}/refund-preview`),
        getMerchandiseRefundPreview: (orderId) => request(`${BASE}/store/orders/${orderId}/refund-preview`),
        // body = { target: { kind, amount }, lines, reason, rates_token }
        refundBooking: (bookingId, body, idempotencyKey) => request(`${BASE}/bookings/${bookingId}/refund`, "POST", body, once(idempotencyKey)),
        refundMerchandiseOrder: (orderId, body, idempotencyKey) => request(`${BASE}/store/orders/${orderId}/refund`, "POST", body, once(idempotencyKey)),

        // ─── Store ───────────────────────────────────────────────────────
        getStoreItems: (params = {}) => request(`${BASE}/store/items?${query(params)}`),
        placeOrder: ({ customerId, itemId, quantity, orderedAt = null }, payment) =>
            pay(`${BASE}/store/orders`, { customer_id: customerId, merchandise_id: itemId, quantity, ...(orderedAt ? { ordered_at: orderedAt } : {}) }, payment),
        placeWalkInOrder: ({ itemId, quantity, ...person }, payment) => pay(`${BASE}/store/walk-in-order`, { merchandise_id: itemId, quantity, ...person }, payment),

        // ─── Classes ─────────────────────────────────────────────────────
        getClasses: (params = {}) => request(`${BASE}/classes?${query(params)}`),
        searchClassOptions: (type, { search = "", page = 1 } = {}) => request(`${BASE}/classes/lookup?${query({ type, search, page })}`),
        getClassOptions: () => request(`${BASE}/classes/options`),
        getClass: (classId) => request(`${BASE}/classes/${classId}`),
        previewClass: (payload) => request(`${BASE}/classes/preview`, "POST", payload),
        saveClass: (classId, payload) => request(`${BASE}/classes${classId ? `/${classId}` : ""}`, classId ? "PUT" : "POST", payload),
        setClassStatus: (classId, status) => request(`${BASE}/classes/${classId}/status`, "POST", { status }),
        applyClassCapacity: (classId, payload) => request(`${BASE}/classes/${classId}/capacity`, "POST", payload),
        bulkClasses: (action, ids) => request(`${BASE}/classes/bulk/${action}`, "POST", { ids }),
        deleteClass: (classId) => request(`${BASE}/classes/${classId}`, "DELETE"),
        restoreClass: (classId) => request(`${BASE}/classes/${classId}/restore`, "POST"),
        forceDeleteClass: (classId) => request(`${BASE}/classes/${classId}/force`, "DELETE"),
        uploadClassImage(classId, file, isPrimary = false) {
            const form = new FormData();
            form.append("image", file);
            form.append("is_primary", isPrimary ? "1" : "0");
            return request(`${BASE}/classes/${classId}/images`, "POST", form);
        },
        deleteClassImage: (classId, imageId) => request(`${BASE}/classes/${classId}/images/${imageId}`, "DELETE"),
        setPrimaryClassImage: (classId, imageId) => request(`${BASE}/classes/${classId}/images/${imageId}/primary`, "POST"),
        saveClassSession: (classId, sessionId, payload) => request(`${BASE}/classes/${classId}/sessions${sessionId ? `/${sessionId}` : ""}`, sessionId ? "PUT" : "POST", payload),
        deleteClassSession: (classId, sessionId) => request(`${BASE}/classes/${classId}/sessions/${sessionId}`, "DELETE"),

        // ─── The schedule: classes of a day, one class, its waitlist ─────
        getSchedule: (params = {}) => request(`${BASE}/schedule?${query(params)}`),
        getScheduledDays: (from, until) => request(`${BASE}/schedule/days?${query({ from, until })}`),
        getScheduleSession: (sessionId) => request(`${BASE}/schedule/${sessionId}`),
        findSchedulePeople: (sessionId, params) => request(`${BASE}/schedule/${sessionId}/people?${query(params)}`),
        markAttendance: (sessionId, seatId, status) => request(`${BASE}/schedule/${sessionId}/attendance/${seatId}`, "POST", { status }),
        changeSessionCapacity: (sessionId, payload) => request(`${BASE}/schedule/${sessionId}/capacity`, "POST", payload),
        addWalkIns: (sessionId, userIds) => request(`${BASE}/schedule/${sessionId}/walk-ins`, "POST", { user_ids: userIds }),
        addNewWalkIn: (sessionId, payload) => request(`${BASE}/schedule/${sessionId}/walk-ins/new`, "POST", payload),
        getSessionWaitlist: (sessionId) => request(`${BASE}/schedule/${sessionId}/waitlist`),
        addToWaitlist: (sessionId, payload) => request(`${BASE}/schedule/${sessionId}/waitlist`, "POST", payload),
        assignWaitlistSeat: (sessionId, entryId = null) => request(`${BASE}/schedule/${sessionId}/waitlist/assign`, "POST", { entry_id: entryId }),
        removeFromWaitlist: (sessionId, entryId) => request(`${BASE}/schedule/${sessionId}/waitlist/${entryId}`, "DELETE"),

        // ─── Records screens: `path` is the screen, "/12", "/12/action"… ─
        records: (path, method = "GET", body = null) => request(`${BASE}/records/${path}`, method, body),

        // ─── Testimonials ────────────────────────────────────────────────
        getTestimonials: (params = {}) => request(`${BASE}/testimonials?${query(params)}`),
        getTestimonial: (testimonialId) => request(`${BASE}/testimonials/${testimonialId}`),
        // FormData because of the photo. Without an id it is added.
        saveTestimonial: (testimonialId, form) => request(`${BASE}/testimonials${testimonialId ? `/${testimonialId}` : ""}`, "POST", form),
        moveTestimonial: (testimonialId, direction) => request(`${BASE}/testimonials/${testimonialId}/move`, "POST", { direction }),
        setTestimonialVisibility: (testimonialId, isActive) => request(`${BASE}/testimonials/${testimonialId}/visibility`, "POST", { is_active: isActive }),
        deleteTestimonial: (testimonialId) => request(`${BASE}/testimonials/${testimonialId}`, "DELETE"),
        deleteTestimonials: (ids) => request(`${BASE}/testimonials/bulk-delete`, "POST", { ids }),

        // ─── Settings ────────────────────────────────────────────────────
        // { group } or { search }: meta = { group, groups: [{ key, label, count }], total }.
        getSettings: (params = {}) => request(`${BASE}/settings?${query(params)}`),
        getSetting: (settingId) => request(`${BASE}/settings/${settingId}`),
        getSettingHistory: (settingId, page = 1) => request(`${BASE}/settings/${settingId}/history?page=${page}`),
        // body = { versions: { field: version }, value?, description?: { en?, ar? } }: changed fields only.
        // 409 SETTING_CONFLICT: errors = { fields, current }.
        updateSetting: (settingId, body) => request(`${BASE}/settings/${settingId}`, "PUT", body),
        updateSettingImage(settingId, { versions, description = {}, image }) {
            const form = new FormData();
            Object.entries(versions).forEach(([field, version]) => form.append(`versions[${field}]`, version));
            Object.entries(description).forEach(([locale, text]) => form.append(`description[${locale}]`, text));
            if (image) form.append("image", image);
            return request(`${BASE}/settings/${settingId}/image`, "POST", form);
        },

        // ─── Notifications and the bell ──────────────────────────────────
        sendNotification: (payload) => request(`${BASE}/notifications/send`, "POST", payload, { timeout: 60_000 }),
        getAlerts: () => request(`${BASE}/alerts`),
        markAlertsRead: () => request(`${BASE}/alerts/read`, "POST"),
        dismissAlert: (alertId) => request(`${BASE}/alerts/${id(alertId)}`, "DELETE"),
        clearAlerts: () => request(`${BASE}/alerts`, "DELETE"),
    };
})();
