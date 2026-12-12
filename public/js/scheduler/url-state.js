// public/js/scheduler/url-state.js
(function (S) {
    'use strict';

    const TABS = new Set(['attendees', 'walkin', 'waitlist']);

    const today = () => new Date().toISOString().slice(0, 10);

    const isDate = (value) => /^\d{4}-\d{2}-\d{2}$/.test(value) && !Number.isNaN(new Date(`${value}T00:00:00`).getTime());

    const toInt = (value) => {
        const n = Number.parseInt(String(value ?? ''), 10);
        return Number.isInteger(n) && n > 0 ? n : null;
    };

    const cleanTab = (value) => (TABS.has(value) ? value : 'attendees');

    const read = () => {
        const params = new URL(window.location.href).searchParams;
        const date = params.get('date');
        const page = toInt(params.get('page'));
        const instructorId = toInt(params.get('instructor_id'));
        const categoryId = toInt(params.get('category_id'));
        const sessionId = toInt(params.get('session'));
        const tab = cleanTab(params.get('tab'));

        return {
            date: isDate(date) ? date : today(),
            page: page ?? 1,
            instructorId: instructorId ?? null,
            categoryId: categoryId ?? null,
            sessionId: sessionId ?? null,
            tab: sessionId ? tab : 'attendees',
        };
    };

    const buildUrl = (source) => {
        const url = new URL(window.location.href);
        const currentDate = isDate(source?.date) ? source.date : today();
        const page = toInt(source?.page) ?? 1;
        const instructorId = toInt(source?.instructorId);
        const categoryId = toInt(source?.categoryId);
        const sessionId = toInt(source?.sessionId);
        const tab = cleanTab(source?.tab);

        const set = (key, value, fallback = '') => {
            if (value === fallback || value === null || value === undefined || value === '') {
                url.searchParams.delete(key);
            } else {
                url.searchParams.set(key, String(value));
            }
        };

        // Keep default date out of URL? No: preserve explicit selected date across refresh.
        // But default to today when absent on read. We only write date when it differs from "today"
        // OR when other state exists? Better always write selected date so refresh keeps it.
        set('date', currentDate, '');
        set('page', page > 1 ? page : '', '');
        set('instructor_id', instructorId ?? '', '');
        set('category_id', categoryId ?? '', '');
        set('session', sessionId ?? '', '');
        set('tab', sessionId && tab !== 'attendees' ? tab : '', '');

        // If everything is default (today, page 1, no filters, no modal), keep URL clean.
        const isDefault = currentDate === today() && page <= 1 && !instructorId && !categoryId && !sessionId;
        if (isDefault) {
            ['date', 'page', 'instructor_id', 'category_id', 'session', 'tab'].forEach((k) => url.searchParams.delete(k));
        }

        return url;
    };

    const current = () => `${window.location.pathname}${window.location.search}`;

    const write = (source, options = {}) => {
        const url = buildUrl(source);
        const next = `${url.pathname}${url.search}`;
        if (next === current()) return false;

        const mode = options.mode === 'push' ? 'pushState' : 'replaceState';
        window.history[mode]({}, '', url);
        return true;
    };

    const fromState = () => ({
        date: S.state.selectedDate,
        page: S.state.meta?.current_page ?? 1,
        instructorId: S.state.selectedInstructorId,
        categoryId: S.state.selectedCategoryId,
        sessionId: (S.state.modal?.show && S.state.modal?.persistUrl !== false) ? S.state.modal.sessionId : null,
        tab: S.state.modal?.tab ?? 'attendees',
    });

    const sync = (options = {}) => write(fromState(), options);

    S.urlState = {
        read,
        buildUrl,
        write,
        sync,
        fromState,
        today,
        cleanTab,
    };
})(window.Scheduler);
