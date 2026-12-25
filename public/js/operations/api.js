// public/js/operations/api.js
const OperationsAPI = {
    async request(url, method = "GET", body = null, timeoutMs = 10_000, extraHeaders = {}) {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), timeoutMs);

        const headers = {
            "Content-Type": "application/json",
            Accept: "application/json",
            "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]')
                .content,
            ...extraHeaders,
        };

        const config = { method, headers, signal: controller.signal };
        if (body) config.body = JSON.stringify(body);

        try {
            const response = await fetch(url, config);
            clearTimeout(timer);
            if (response.status === 204) return null;

            const data = await response.json();

            if (!response.ok) {
                const error = new Error(data.message || "Something went wrong");
                // Laravel returns { errors: { field: [msg, ...] } } on 422. Without carrying it
                // across, callers can only ever show one flattened sentence and cannot attach a
                // message to the input that caused it.
                error.errors = data.errors ?? null;
                // Stable machine code from the financial rules (PAYMENT_RATE_STALE, PAYMENT_TOTAL_MISMATCH, ...).
                error.code = data.code ?? null;
                error.data = data;
                error.status = response.status;
                throw error;
            }

            return data;
        } catch (error) {
            clearTimeout(timer);
            if (error.name === "AbortError") {
                throw new Error(window.__("operations_ui.common.timeout"));
            }
            console.error("API Error:", error);
            throw error;
        }
    },

    getClients(search = "", page = 1, filter = "", perPage = 15, options = {}) {
        let url = `/admin/operations/clients?search=${encodeURIComponent(search)}&page=${page}&filter=${encodeURIComponent(filter)}&per_page=${perPage}`;
        if (options.onlyClients) url += '&only_clients=1';
        if (options.withValidFcm) url += '&with_valid_fcm=1';
        return this.request(url);
    },

    getClientsCursor(search = "", cursor = null, perPage = 10, options = {}) {
        let url = `/admin/operations/clients?search=${encodeURIComponent(search)}&per_page=${perPage}&pagination=cursor`;
        if (cursor) url += `&cursor=${encodeURIComponent(cursor)}`;
        if (options.onlyClients) url += '&only_clients=1';
        if (options.withValidFcm) url += '&with_valid_fcm=1';
        return this.request(url);
    },

    sendNotification(payload) {
        return this.request('/admin/operations/notifications/send', 'POST', payload);
    },

    getClientDetails(userId) {
        return this.request(`/admin/operations/clients/${userId}/details`);
    },

    getClientWaitlists(userId) {
        return this.request(`/admin/operations/clients/${userId}/waitlists`);
    },

    removeFromWaitlist(sessionId, entryId) {
        return this.request(`/admin/scheduler/sessions/${sessionId}/waitlist/${entryId}`, 'DELETE');
    },

    // { search, page, per_page } → data and meta.pagination { total, per_page, current_page, total_pages }.
    getPackages(params = {}) {
        return this.request(`/admin/operations/packages?${new URLSearchParams(params).toString()}`);
    },

    getPaymentRates() {
        return this.request("/admin/operations/finance/rates");
    },

    previewPayment(body) {
        return this.request("/admin/operations/finance/payments/preview", "POST", body);
    },

    // 5 changes per page, newest first; data.recent_changes_meta = { current_page, last_page, per_page, total }.
    getRateHistory(page = 1) {
        return this.request(`/admin/operations/finance/rates/history?page=${encodeURIComponent(page)}`);
    },

    // body = { rate, expected_rate }: 409 RATE_CONFLICT when expected_rate is no longer current.
    updateExchangeRate(currencyId, body) {
        return this.request(`/admin/operations/finance/rates/${encodeURIComponent(currencyId)}`, "PUT", body);
    },

    getRateAudits() {
        return this.request("/admin/operations/finance/rate-audits");
    },

    getRefundPreview(bookingId) {
        return this.request(`/admin/operations/bookings/${bookingId}/refund-preview`);
    },

    getMerchandiseRefundPreview(orderId) {
        return this.request(`/admin/operations/store/orders/${orderId}/refund-preview`);
    },

    // `payment` = { payments, rates_token, idempotencyKey } from SplitPayment.
    assignPackage(userId, packageId, currencyId, backfill = null, payment = null) {
        const split = payment && payment.payments;

        return this.request(
            `/admin/operations/packages/${packageId}/assign`,
            "POST",
            {
                user_id: userId,
                ...(split ? {} : { currency_id: parseInt(currencyId, 10) }),
                ...(split ? { payments: payment.payments, rates_token: payment.rates_token } : {}),
                // Only a historical entry sends these; their absence is what marks a live sale.
                ...(backfill ?? {}),
            },
            10_000,
            payment?.idempotencyKey ? { "Idempotency-Key": payment.idempotencyKey } : {},
        );
    },

    getStoreItems(params = {}) {
        return this.request(`/admin/operations/store/items?${new URLSearchParams(params).toString()}`);
    },

    placeOrder(customerId, merchandiseId, quantity, currencyId, orderedAt = null, payment = null) {
        const split = payment && payment.payments;

        return this.request("/admin/operations/store/orders", "POST", {
            customer_id: customerId,
            merchandise_id: merchandiseId,
            quantity: parseInt(quantity, 10),
            ...(split
                ? { payments: payment.payments, rates_token: payment.rates_token }
                : { currency_id: parseInt(currencyId, 10) }),
            ...(orderedAt ? { ordered_at: orderedAt } : {}),
        }, 10_000, payment?.idempotencyKey ? { "Idempotency-Key": payment.idempotencyKey } : {});
    },

    storeWalkInOrder(
        merchandiseId,
        quantity,
        currencyId,
        fullname,
        phoneNumber,
        email = null,
        payment = null,
    ) {
        const split = payment && payment.payments;

        return this.request("/admin/operations/store/walk-in-order", "POST", {
            merchandise_id: merchandiseId,
            quantity: parseInt(quantity, 10),
            ...(split
                ? { payments: payment.payments, rates_token: payment.rates_token }
                : { currency_id: parseInt(currencyId, 10) }),
            fullname,
            phone_number: phoneNumber,
            email,
        }, 10_000, payment?.idempotencyKey ? { "Idempotency-Key": payment.idempotencyKey } : {});
    },

    getDailyBalance(date = "", currencies = [], convertToBase = false) {
        let url = `/admin/operations/finance/daily?date=${date}`;
        if (convertToBase) {
            url += "&convertToBase=1";
        }
        if (currencies && currencies.length > 0) {
            currencies.forEach((c) => {
                url += `&currencies[]=${encodeURIComponent(c)}`;
            });
        }
        return this.request(url);
    },

    // `payment` = { idempotencyKey } for split expenses (data then carries payments + rates_token).
    recordExpense(data, payment = null) {
        return this.request("/admin/operations/finance/expenses", "POST", data, 10_000,
            payment?.idempotencyKey ? { "Idempotency-Key": payment.idempotencyKey } : {});
    },

    getBookingSessions(bookingId) {
        return this.request(`/admin/operations/bookings/${bookingId}/sessions`);
    },

    batchUpdateBookingSessions(bookingId, items) {
        return this.request(
            `/admin/operations/bookings/${bookingId}/sessions/batch`,
            "POST",
            { items },
        );
    },

    updateBooking(bookingId, { purchasedAt, expiresAt }) {
        return this.request(`/admin/operations/bookings/${bookingId}`, "PUT", {
            purchased_at: purchasedAt,
            expires_at: expiresAt || null,
        });
    },

    freezeBooking(bookingId) {
        return this.request(
            `/admin/operations/bookings/${bookingId}/freeze`,
            "POST",
        );
    },

    cancelPendingPurchase(bookingId) {
        return this.request(
            `/admin/operations/bookings/${bookingId}/cancel-pending`,
            "POST",
        );
    },

    unfreezeBooking(bookingId) {
        return this.request(
            `/admin/operations/bookings/${bookingId}/unfreeze`,
            "POST",
        );
    },

    // Multi-currency refund: `body` = { target:{kind,amount}, lines, reason, rates_token }.
    refundBookingSplit(bookingId, body, idempotencyKey) {
        return this.request(`/admin/operations/bookings/${bookingId}/refund`, "POST", body, 10_000,
            idempotencyKey ? { "Idempotency-Key": idempotencyKey } : {});
    },

    refundMerchandiseOrder(orderId, body, idempotencyKey) {
        return this.request(`/admin/operations/store/orders/${orderId}/refund`, "POST", body, 10_000,
            idempotencyKey ? { "Idempotency-Key": idempotencyKey } : {});
    },

    updatePackage(packageId, data) {
        return this.request(`/admin/operations/packages/${packageId}`, "PUT", {
            name: data.name,
            total_credits: parseInt(data.total_credits, 10),
            validity_days: data.validity_days
                ? parseInt(data.validity_days, 10)
                : null,
            currency_id: parseInt(data.currency_id, 10),
            amount: parseInt(data.amount, 10),
        });
    },

    deletePackage(packageId) {
        return this.request(
            `/admin/operations/packages/${packageId}`,
            "DELETE",
        );
    },

    createPackage(data) {
        return this.request("/admin/operations/packages", "POST", {
            name: data.name,
            total_credits: parseInt(data.total_credits, 10),
            validity_days: data.validity_days
                ? parseInt(data.validity_days, 10)
                : null,
            currency_id: parseInt(data.currency_id, 10),
            amount: parseInt(data.amount, 10),
        });
    },

    getBackfillSessions({ userId, packageId, purchasedAt, cursor = null, perPage = 20, month = null, year = null, date = null, instructorId = null, categoryId = null }) {
        const params = new URLSearchParams({
            user_id: userId,
            package_id: packageId,
            purchased_at: purchasedAt,
            per_page: perPage,
        });
        if (cursor) params.set("cursor", cursor);
        if (month) params.set("month", month);
        if (year) params.set("year", year);
        if (date) params.set("date", date);
        if (instructorId) params.set("instructor_id", instructorId);
        if (categoryId) params.set("category_id", categoryId);

        return this.request(`/admin/operations/bookings/backfill/sessions?${params.toString()}`);
    },

    createClient(payload) {
        return this.request("/admin/operations/clients", "POST", payload);
    },

    // { group } or { search }: the server filters; meta = { group, groups: [{ key, label, count }], total }.
    getSettings(params = {}) {
        return this.request(`/admin/operations/settings?${new URLSearchParams(params).toString()}`);
    },

    getSetting(settingId) {
        return this.request(`/admin/operations/settings/${settingId}`);
    },

    getSettingHistory(settingId, page = 1) {
        return this.request(`/admin/operations/settings/${settingId}/history?page=${page}`);
    },

    // body = { versions: { field: version }, value?, description?: { en?, ar? } }: changed fields only.
    // 409 SETTING_CONFLICT: errors = { fields, current }.
    updateSetting(settingId, body) {
        return this.request(`/admin/operations/settings/${settingId}`, "PUT", body);
    },

    // Multipart: request() sends JSON only. Errors carry the same fields as request().
    async updateSettingImage(settingId, { versions, description = {}, image }) {
        const form = new FormData();
        Object.entries(versions).forEach(([field, version]) => form.append(`versions[${field}]`, version));
        Object.entries(description).forEach(([locale, text]) => form.append(`description[${locale}]`, text));
        if (image) form.append("image", image);

        const response = await fetch(`/admin/operations/settings/${settingId}/image`, {
            method: "POST",
            headers: { Accept: "application/json", "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').content },
            body: form,
        });
        // A proxy that refuses a large upload answers with HTML, not JSON.
        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            const error = new Error(data.message || "");
            Object.assign(error, { errors: data.errors ?? null, code: data.code ?? null, status: response.status, data });
            throw error;
        }

        return data;
    },

    getTestimonials(params = {}) {
        return this.request(`/admin/operations/testimonials?${new URLSearchParams(params).toString()}`);
    },

    getTestimonial(id) {
        return this.request(`/admin/operations/testimonials/${id}`);
    },

    // Add (id null) or edit. Multipart because of the photo; errors carry the same fields as request().
    async saveTestimonial(id, form) {
        const response = await fetch(`/admin/operations/testimonials${id ? `/${id}` : ""}`, {
            method: "POST",
            headers: { Accept: "application/json", "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').content },
            body: form,
        });
        // A proxy that refuses a large upload answers with HTML, not JSON.
        const data = await response.json().catch(() => ({}));

        if (!response.ok) {
            const error = new Error(data.message || "");
            Object.assign(error, { errors: data.errors ?? null, code: data.code ?? null, status: response.status, data });
            throw error;
        }

        return data;
    },

    moveTestimonial(id, direction) {
        return this.request(`/admin/operations/testimonials/${id}/move`, "POST", { direction });
    },

    setTestimonialVisibility(id, isActive) {
        return this.request(`/admin/operations/testimonials/${id}/visibility`, "POST", { is_active: isActive });
    },

    deleteTestimonials(ids) {
        return this.request("/admin/operations/testimonials/bulk-delete", "POST", { ids });
    },

    deleteTestimonial(id) {
        return this.request(`/admin/operations/testimonials/${id}`, "DELETE");
    },

    getPendingExpenses(params = {}) {
        return this.request(`/admin/operations/approvals/pending?${new URLSearchParams(params).toString()}`);
    },

    getAlerts() { return this.request("/admin/operations/alerts"); },
    markAlertsRead() { return this.request("/admin/operations/alerts/read", "POST"); },
    dismissAlert(alertId) { return this.request(`/admin/operations/alerts/${encodeURIComponent(alertId)}`, "DELETE"); },
    clearAlerts() { return this.request("/admin/operations/alerts", "DELETE"); },

    approveExpense(expenseId) {
        return this.request(`/admin/operations/approvals/${expenseId}/approve`, "POST");
    },

    rejectExpense(expenseId, reason) {
        return this.request(`/admin/operations/approvals/${expenseId}/reject`, "POST", {
            rejection_reason: reason,
        });
    },

    getClasses(params = {}) {
        return this.request(`/admin/operations/classes?${new URLSearchParams(params).toString()}`);
    },

    searchClassOptions(type, { search = '', page = 1, perPage = 10 } = {}) {
        return this.request(`/admin/operations/classes/lookup?${new URLSearchParams({ type, search, page, per_page: perPage }).toString()}`);
    },

    getSchedulerSessions(date, instructorId = null, categoryId = null) {
        const params = new URLSearchParams({ date, page: 1, per_page: 50 });
        if (instructorId) params.set('instructor_id', instructorId);
        if (categoryId) params.set('category_id', categoryId);
        return this.request(`/admin/scheduler/sessions?${params.toString()}`);
    },
    getClassOptions() { return this.request('/admin/operations/classes/options'); },
    getClass(classId) { return this.request(`/admin/operations/classes/${classId}`); },
    previewClass(payload) { return this.request('/admin/operations/classes/preview', 'POST', payload); },
    createClass(payload) { return this.request('/admin/operations/classes', 'POST', payload); },
    updateClass(classId, payload) { return this.request(`/admin/operations/classes/${classId}`, 'PUT', payload); },
    setClassStatus(classId, status) { return this.request(`/admin/operations/classes/${classId}/status`, 'POST', { status }); },
    deleteClass(classId) { return this.request(`/admin/operations/classes/${classId}`, 'DELETE'); },
    restoreClass(classId) { return this.request(`/admin/operations/classes/${classId}/restore`, 'POST'); },
    forceDeleteClass(classId) { return this.request(`/admin/operations/classes/${classId}/force`, 'DELETE'); },

    async uploadClassImage(classId, file, isPrimary = false) {
        const form = new FormData(); form.append('image', file); form.append('is_primary', isPrimary ? '1' : '0');
        const response = await fetch(`/admin/operations/classes/${classId}/images`, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: form });
        const data = await response.json();
        if (!response.ok) { const error = new Error(data.message || 'Image upload failed.'); error.errors = data.errors ?? null; throw error; }
        return data;
    },
    deleteClassImage(classId, imageId) { return this.request(`/admin/operations/classes/${classId}/images/${imageId}`, 'DELETE'); },
    setPrimaryClassImage(classId, imageId) { return this.request(`/admin/operations/classes/${classId}/images/${imageId}/primary`, 'POST'); },
    createClassSession(classId, payload) { return this.request(`/admin/operations/classes/${classId}/sessions`, 'POST', payload); },
    updateClassSession(classId, sessionId, payload) { return this.request(`/admin/operations/classes/${classId}/sessions/${sessionId}`, 'PUT', payload); },
    deleteClassSession(classId, sessionId) { return this.request(`/admin/operations/classes/${classId}/sessions/${sessionId}`, 'DELETE'); },
};
