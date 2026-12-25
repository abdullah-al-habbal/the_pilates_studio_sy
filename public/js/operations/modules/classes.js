import { localDateValue } from './pickers.js';
import { DANGER, LABEL, PAGE_SIZES, SECONDARY, badgeHtml, checkboxHtml, esc as escapeHtml, failedHtml, handleSelection, renderBulkBar, renderPager, showListTop, wireFilters } from './shared/records.js';
import { classOptionSource, lookupHtml, wireLookup } from './shared/lookup.js';

const state = {
    options: null,
    page: 1,
    perPage: 20,
    search: '',
    status: '',
    instructorId: '',
    categoryId: '',
    scope: 'active',
    sort: 'newest',
    upcoming: '',
    rows: [],
    selected: new Set(),
    markFilters: () => {},
    wizard: null,
    listRequestId: 0,
    popstateBound: false,
};

let searchTimer = null;

const t = (key, fallback) => {
    const value = window.__(`operations_ui.classes.${key}`);
    return value === `operations_ui.classes.${key}` ? fallback : value;
};

const display = (translated) => translated?.[document.documentElement.lang?.startsWith('ar') ? 'ar' : 'en']
    || translated?.en || translated?.ar || '';

const formatTime = (value) => {
    const [hours = 0, minutes = 0] = String(value ?? '').split(':').map(Number);
    const period = hours >= 12 ? 'PM' : 'AM';
    return `${hours % 12 || 12}:${String(minutes).padStart(2, '0')} ${period}`;
};

const defaultForm = () => ({
    title: { en: '', ar: '' }, about: { en: '', ar: '' }, instructor_id: '', class_category_id: '',
    status: 'active', schedule_mode: 'weekdays', weekdays: [], recurrence_pattern_id: '',
    start_date: localDateValue(), end_date: localDateValue(), start_time: '09:00:00', end_time: '10:00:00', total_spots: 20,
});

async function ensureOptions() {
    if (state.options) return state.options;
    const response = await OperationsAPI.getClassOptions();
    state.options = response.data;
    return state.options;
}

/** The dropdowns of the list: which part of the state each one sets, and its value when it filters nothing. */
const CONTROLS = {
    'classes-status-filter': ['status', ''],
    'classes-instructor-filter': ['instructorId', ''],
    'classes-category-filter': ['categoryId', ''],
    'classes-scope-filter': ['scope', 'active'],
    'classes-upcoming-filter': ['upcoming', ''],
    'classes-sort': ['sort', 'newest'],
};
const FOLDED = ['instructorId', 'categoryId', 'scope', 'upcoming'];

export async function initClassesTab() {
    const search = document.getElementById('classes-search');
    if (!search) return;

    hydrateListStateFromUrl();

    try {
        const options = await ensureOptions();
        if (!search.isConnected) return; // Another tab may have been opened meanwhile.
        const fill = (id, all, items) => {
            document.getElementById(id).innerHTML = `<option value="">${escapeHtml(all)}</option>${items.map(([value, label]) => `<option value="${escapeHtml(value)}">${escapeHtml(label)}</option>`).join('')}`;
        };
        fill('classes-status-filter', t('all_statuses', 'All statuses'), options.statuses.map((item) => [item.value, item.label]));
        fill('classes-instructor-filter', t('all_instructors', 'All instructors'), (options.instructors ?? []).map((item) => [item.id, item.name]));
        fill('classes-category-filter', t('all_categories', 'All categories'), (options.categories ?? []).map((item) => [item.id, item.name]));
    } catch (error) {
        const body = document.getElementById('classes-table-body');
        if (!body) return;
        body.innerHTML = `<tr><td colspan="5">${failedHtml(error)}</td></tr>`;
        body.querySelector('[data-retry]').addEventListener('click', () => initClassesTab());
        return;
    }

    normalizeListState();
    syncListControls();
    syncListUrl({ replace: true });
    bindPopstateListener();
    state.selected.clear();

    const changed = () => {
        state.page = 1;
        syncListUrl();
        loadClasses();
    };
    const scheduleSearch = () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            if (search.value.trim() === state.search) return;
            state.search = search.value.trim();
            state.page = 1;
            syncListUrl({ replace: true });
            loadClasses();
        }, 300);
    };
    search.addEventListener('input', (event) => event.isComposing || scheduleSearch());
    search.addEventListener('compositionend', scheduleSearch);
    Object.entries(CONTROLS).forEach(([id, [key]]) => document.getElementById(id).addEventListener('change', (event) => {
        state[key] = event.target.value;
        changed();
    }));
    state.markFilters = wireFilters(document.getElementById('classes-filter-bar'), () => {
        Object.values(CONTROLS).forEach(([key, fallback]) => { if (key !== 'sort') state[key] = fallback; });
        syncListControls();
        changed();
    });

    const pager = document.getElementById('classes-pagination');
    pager.addEventListener('click', (event) => {
        const button = event.target.closest('[data-page]');
        if (!button) return;
        state.page = Number(button.dataset.page);
        syncListUrl();
        loadClasses().then(() => showListTop(document.getElementById('classes-list')));
    });
    pager.addEventListener('change', (event) => {
        if (!event.target.matches('[data-page-size]')) return;
        state.perPage = Number(event.target.value);
        changed();
    });

    const list = document.getElementById('classes-list');
    list.addEventListener('change', (event) => {
        if (!handleSelection(event, state.rows, state.selected)) return;
        const all = 'selectAll' in event.target.dataset;
        if (all) list.querySelectorAll('[data-select]').forEach((box) => { box.checked = event.target.checked; });
        renderBulk();
        if (all) list.querySelector('[data-select-all]')?.focus();
    });
    list.addEventListener('click', onListClick);
    list.addEventListener('keydown', (event) => {
        const menu = event.target.closest('details[open]');
        if (event.key !== 'Escape' || !menu) return;
        menu.open = false;
        menu.querySelector('summary').focus();
    });
    // One row's menu at a time; pressing elsewhere closes it.
    if (!state.menusBound) {
        state.menusBound = true;
        document.addEventListener('click', (event) => document.querySelectorAll('#classes-list details[open]').forEach((menu) => {
            if (!menu.contains(event.target)) menu.open = false;
        }));
    }
    document.getElementById('classes-create-button').addEventListener('click', () => openWizard());
    loadClasses();
}

function hydrateListStateFromUrl() {
    const params = new URL(window.location.href).searchParams;
    const page = Number.parseInt(params.get('page') ?? '', 10);
    const perPage = Number.parseInt(params.get('per_page') ?? '', 10);

    state.search = params.get('search') ?? '';
    state.status = params.get('status') ?? '';
    state.instructorId = params.get('instructor_id') ?? '';
    state.categoryId = params.get('category_id') ?? '';
    state.scope = params.get('scope') ?? 'active';
    state.upcoming = params.get('upcoming') ?? '';
    state.sort = params.get('sort') ?? 'newest';
    state.page = Number.isInteger(page) && page > 0 ? page : 1;
    state.perPage = PAGE_SIZES.includes(perPage) ? perPage : 20;
}

function normalizeListState() {
    const statuses = state.options?.statuses?.map((item) => item.value) ?? [];
    if (!statuses.includes(state.status)) state.status = '';
    const knownIds = (list) => (list ?? []).map((item) => String(item.id));
    if (!knownIds(state.options?.instructors).includes(state.instructorId)) state.instructorId = '';
    if (!knownIds(state.options?.categories).includes(state.categoryId)) state.categoryId = '';
    if (!['active', 'all', 'trashed'].includes(state.scope)) state.scope = 'active';
    if (!['yes', 'no'].includes(state.upcoming)) state.upcoming = '';
    const sorts = [...(document.getElementById('classes-sort')?.options ?? [])].map((option) => option.value);
    if (!sorts.includes(state.sort)) state.sort = 'newest';
}

function syncListControls() {
    const search = document.getElementById('classes-search');
    if (search) search.value = state.search;
    Object.entries(CONTROLS).forEach(([id, [key]]) => {
        const control = document.getElementById(id);
        if (control) control.value = state[key];
    });
}

function syncListUrl({ replace = false } = {}) {
    // A slow first load can finish after another tab was opened: the address is no longer ours.
    if (!document.getElementById('classes-search')) return;

    const url = new URL(window.location.href);
    const params = [
        ['search', state.search, ''],
        ['status', state.status, ''],
        ['instructor_id', state.instructorId, ''],
        ['category_id', state.categoryId, ''],
        ['scope', state.scope, 'active'],
        ['upcoming', state.upcoming, ''],
        ['sort', state.sort, 'newest'],
        ['per_page', String(state.perPage), '20'],
        ['page', String(state.page), '1'],
    ];
    for (const [key, value, fallback] of params) {
        if (value === '' || value === fallback) url.searchParams.delete(key);
        else url.searchParams.set(key, value);
    }
    url.hash = 'classes';

    history[replace ? 'replaceState' : 'pushState']({}, '', url);
}

function bindPopstateListener() {
    if (state.popstateBound) return;
    state.popstateBound = true;

    window.addEventListener('popstate', () => {
        if (window.location.hash !== '#classes') return;
        // Cross-tab back/forward: hash flips before tabs.js re-renders the classes
        // DOM. Let hashchange/initClassesTab own that load to avoid a duplicate GET.
        if (!document.getElementById('classes-search')) return;

        clearTimeout(searchTimer);
        hydrateListStateFromUrl();
        normalizeListState();
        syncListControls();
        loadClasses();
    });
}

async function loadClasses() {
    const body = document.getElementById('classes-table-body');
    if (!body) return;
    const requestId = ++state.listRequestId;
    state.selected.clear();
    body.setAttribute('aria-busy', 'true');
    const isOn = ([key, fallback]) => key !== 'sort' && state[key] !== fallback;
    const on = Object.values(CONTROLS).filter(isOn).map(([key]) => key);
    state.markFilters(on.filter((key) => FOLDED.includes(key)).length, on.length > 0);

    try {
        const response = await OperationsAPI.getClasses({
            page: state.page,
            per_page: state.perPage,
            search: state.search,
            status: state.status,
            instructor_id: state.instructorId,
            category_id: state.categoryId,
            scope: state.scope,
            sort: state.sort,
            upcoming: state.upcoming,
        });
        if (requestId !== state.listRequestId || !body.isConnected) return;
        const { data = [], meta } = response;
        if (!data.length && meta.last_page > 0 && meta.current_page > meta.last_page) {
            state.page = meta.last_page;
            syncListUrl({ replace: true });
            return loadClasses();
        }
        renderList(data, meta);
    } catch (error) {
        if (requestId !== state.listRequestId || !body.isConnected) return;
        state.rows = [];
        renderBulk();
        document.getElementById('classes-pagination').innerHTML = '';
        body.innerHTML = `<tr><td colspan="5">${failedHtml(error)}</td></tr>`;
        body.querySelector('[data-retry]').addEventListener('click', loadClasses);
    } finally {
        if (requestId === state.listRequestId) body.removeAttribute('aria-busy');
    }
}

function renderList(classes, meta) {
    state.rows = classes;
    renderBulk();
    document.getElementById('classes-summary').textContent = t('pagination_summary', 'Showing :from to :to of :total entries.')
        .replace(':from', meta.from ?? 0).replace(':to', meta.to ?? 0).replace(':total', meta.total ?? 0);
    document.getElementById('classes-table-body').innerHTML = classes.length
        ? classes.map(classRow).join('')
        : `<tr><td colspan="5" class="!py-12 text-slate-600 dark:text-slate-300">${escapeHtml(t('empty', 'No classes found.'))}</td></tr>`;
    renderPager(document.getElementById('classes-pagination'), { page: meta.current_page, pages: meta.last_page, total: meta.total, size: state.perPage, sizes: PAGE_SIZES });
}

function classRow(item) {
    const { schedule } = item;
    const title = item.display_title;
    const small = 'text-sm text-slate-600 dark:text-slate-300';
    const entry = 'flex min-h-11 w-full items-center px-4 text-start font-medium hover:bg-slate-100 dark:hover:bg-slate-800';
    const act = (action, label, extra = '') => `<button type="button" data-class-action="${action}" data-id="${item.id}" ${extra} class="${entry} ${['delete', 'force'].includes(action) ? 'text-rose-700 dark:text-rose-400' : ''}">${escapeHtml(label)}</button>`;
    const status = item.trashed ? badgeHtml(t('deleted', 'Deleted'), 'danger') : badgeHtml(t(`statuses.${item.status}`, item.status), item.status === 'active' ? 'success' : 'warning');

    return `<tr>
        <td class="ops-name"><div class="flex items-start gap-3">${checkboxHtml(item.id, title, state.selected.has(item.id))}
            <div class="min-w-0"><bdi class="block font-bold break-words">${escapeHtml(title)}</bdi>
                <bdi class="block ${small}">${escapeHtml(item.instructor?.display_name || t('no_instructor', 'No instructor'))}</bdi>
                ${item.booking_sessions_count ? badgeHtml(t('has_bookings', 'Has bookings'), 'info') : ''}</div></div></td>
        <td data-label="${escapeHtml(t('table_schedule', 'Schedule'))}"><span class="tabular-nums"><bdi dir="ltr" class="block">${escapeHtml(schedule.start_date)} – ${escapeHtml(schedule.end_date)}</bdi><bdi dir="ltr" class="block ${small}">${escapeHtml(formatTime(schedule.start_time))} – ${escapeHtml(formatTime(schedule.end_time))}</bdi></span></td>
        <td data-label="${escapeHtml(t('table_capacity', 'Capacity'))}"><span>${Number(item.total_spots)} <span class="${small}">· ${Number(item.upcoming_sessions_count)} ${escapeHtml(t('sessions', 'sessions'))}</span></span></td>
        <td data-label="${escapeHtml(t('table_status', 'Status'))}">${status}</td>
        <td class="ops-end"><details class="relative inline-block text-start"><summary class="${SECONDARY} cursor-pointer list-none [&::-webkit-details-marker]:hidden" aria-label="${escapeHtml(`${t('table_actions', 'Actions')}: ${title}`)}">${escapeHtml(t('table_actions', 'Actions'))}</summary>
            <div class="absolute end-0 z-10 mt-1 w-52 overflow-hidden rounded-xl border border-slate-300 bg-white py-1 text-sm shadow-lg dark:border-slate-700 dark:bg-slate-900">
                <a href="${classPageUrl(item.id, 'view')}" class="${entry}">${escapeHtml(t('view', 'View'))}</a>
                ${item.trashed ? act('restore', t('restore', 'Restore')) + act('force', t('force_delete', 'Delete permanently'))
                    : `<a href="${classPageUrl(item.id, 'edit')}" class="${entry}">${escapeHtml(t('edit', 'Edit'))}</a>`
                        + act('status', item.status === 'active' ? t('deactivate', 'Mark inactive') : t('activate', 'Reactivate'), `data-status="${item.status === 'active' ? 'inactive' : 'active'}"`)
                        + act('delete', t('delete', 'Delete'))}
            </div></details></td>
    </tr>`;
}

function renderBulk() {
    const holder = document.getElementById('classes-bulk');
    if (!holder) return;
    // Only what makes sense for the list being shown.
    const actions = [
        state.scope !== 'active' && { action: 'restore', label: t('restore', 'Restore'), css: SECONDARY },
        state.scope !== 'trashed' && { action: 'delete', label: t('delete', 'Delete'), css: DANGER },
        state.scope !== 'active' && { action: 'force', label: t('force_delete', 'Delete permanently'), css: DANGER },
    ].filter(Boolean);
    renderBulkBar(holder, (key, { count } = {}) => t(key, key).replace(':count', count), state.rows, state.selected, actions);
}

function onListClick(event) {
    const button = event.target.closest('[data-bulk],[data-class-action]');
    if (!button) return;
    const { bulk, classAction, id, status } = button.dataset;

    if (bulk) {
        confirmMutation(`${button.textContent.trim()} (${state.selected.size})?`, button.textContent.trim(), () =>
            OperationsAPI.request(`/admin/operations/classes/bulk/${bulk}`, 'POST', { ids: [...state.selected] }), bulk !== 'restore');
    } else if (classAction === 'status') mutate(() => OperationsAPI.setClassStatus(id, status));
    else if (classAction === 'restore') mutate(() => OperationsAPI.restoreClass(id));
    else if (classAction === 'delete') confirmMutation(t('delete_confirm', 'Delete this class?'), t('delete', 'Delete'), () => OperationsAPI.deleteClass(id));
    else if (classAction === 'force') confirmMutation(t('force_confirm', 'Permanently delete this class and its images?'), t('force_delete', 'Delete permanently'), () => OperationsAPI.forceDeleteClass(id));
}

const classPageUrl = (classId, page) => `/admin/operations/classes/${classId}/${page}`;

async function mutate(action) {
    try {
        await action();
        OperationsUI.toast(t('saved', 'Saved.'), 'success');
        await loadClasses();
        document.getElementById('classes-search')?.focus({ preventScroll: true });
    } catch (error) { OperationsUI.toast(failure(error), 'error'); }
}

async function confirmMutation(title, action, request, danger = true) {
    if (await OperationsUI.confirm({ title, action, danger })) mutate(request);
}

async function openWizard(record = null) {
    try {
        await ensureOptions();
        state.wizard = createWizardState(record);
        renderWizard();
    } catch (error) { OperationsUI.toast(error.message, 'error'); }
}

function createWizardState(record, pageMode = false) {
    return { record, pageMode, step: 1, preview: null, submitting: false, labels: { instructor_id: record?.instructor?.display_name, class_category_id: record?.category?.display_name }, form: record ? {
        title: record.title || {}, about: record.about || {}, instructor_id: record.instructor?.id || '', class_category_id: record.category?.id || '', status: record.status,
        schedule_mode: record.schedule.mode, weekdays: record.schedule.weekdays || [], recurrence_pattern_id: record.schedule.recurrence_pattern_id || '', start_date: record.schedule.start_date, end_date: record.schedule.end_date, start_time: record.schedule.start_time, end_time: record.schedule.end_time, total_spots: record.total_spots,
    } : defaultForm() };
}

function captureWizard() {
    const wizard = state.wizard; if (!wizard) return;
    const form = wizard.form;
    document.querySelectorAll('[data-class-field]').forEach((input) => {
        const key = input.dataset.classField;
        if (key.startsWith('title.') || key.startsWith('about.')) { const [group, locale] = key.split('.'); form[group][locale] = input.value; }
        else if (input.type === 'checkbox') { if (key === 'weekdays') form.weekdays = [...document.querySelectorAll('[data-class-field="weekdays"]:checked')].map((node) => node.value); }
        else if (input.type === 'radio' && input.checked) form[key] = input.value;
        else if (input.type !== 'radio') form[key] = input.value;
    });
}

function schedulePayload(form) {
    const payload = { ...form };

    if (payload.schedule_mode === 'weekdays') {
        delete payload.recurrence_pattern_id;
    } else {
        delete payload.weekdays;
    }

    return payload;
}

function validateWizardStepsThrough(lastStep) {
    const form = state.wizard?.form;
    if (!form) return false;

    const errors = [];
    const required = (value, message) => {
        if (String(value ?? '').trim() === '') errors.push(message);
    };

    if (lastStep >= 1) {
        required(form.title?.en, t('title_en_required', 'English title is required.'));
        required(form.class_category_id, t('category_required', 'Category is required.'));
        required(form.status, t('status_required', 'Status is required.'));
    }

    if (lastStep >= 2) {
        required(form.schedule_mode, t('schedule_mode_required', 'Choose a schedule type.'));
        if (form.schedule_mode === 'weekdays' && (!Array.isArray(form.weekdays) || form.weekdays.length === 0)) {
            errors.push(t('weekdays_required', 'Choose at least one weekday.'));
        }
        if (form.schedule_mode === 'interval') {
            required(form.recurrence_pattern_id, t('recurrence_required', 'Choose a recurrence pattern.'));
        }
    }

    if (lastStep >= 3) {
        required(form.start_date, t('start_date_required', 'Start date is required.'));
        required(form.end_date, t('end_date_required', 'End date is required.'));
        required(form.start_time, t('start_time_required', 'Start time is required.'));
        required(form.end_time, t('end_time_required', 'End time is required.'));
    }

    if (lastStep >= 4) {
        const totalSpots = Number(form.total_spots);
        if (!Number.isInteger(totalSpots) || totalSpots < 1 || totalSpots > 999) {
            errors.push(t('capacity_required', 'Capacity must be between 1 and 999.'));
        }
    }

    if (errors.length > 0) {
        showWizardErrors(errors);
        return false;
    }

    return true;
}

async function previewWizardSchedule(wizard) {
    // An edit sends the class id so the server judges the form against this class's own sessions.
    const payload = schedulePayload(wizard.form);
    if (wizard.record?.id) payload.class_id = wizard.record.id;
    wizard.preview = (await OperationsAPI.previewClass(payload)).data;
}

async function goToWizardStep(requestedStep) {
    const wizard = state.wizard;
    if (!wizard || requestedStep < 1 || requestedStep > 5 || requestedStep === wizard.step) return;

    captureWizard();

    if (requestedStep < wizard.step) {
        wizard.step = requestedStep;
        renderWizard();
        return;
    }

    if (!validateWizardStepsThrough(requestedStep - 1)) return;

    try {
        while (wizard.step < requestedStep) {
            if (wizard.step === 3) await previewWizardSchedule(wizard);
            wizard.step++;
        }
        renderWizard();
    } catch (error) {
        showWizardError(error);
    }
}

function renderWizard() {
    const wizard = state.wizard; const form = wizard.form; const options = state.options;
    const labels = [t('step_information', 'Information'), t('step_schedule', 'Schedule'), t('step_datetime', 'Date & time'), t('step_capacity', 'Capacity'), t('step_review', 'Review')];
    const stepper = `<div class="flex gap-2 mb-6 overflow-x-auto">${labels.map((label, index) => `<button type="button" data-wizard-step="${index + 1}" ${wizard.step === index + 1 ? 'aria-current="step"' : ''} class="min-h-11 shrink-0 px-4 py-1.5 rounded-full text-xs font-bold ${wizard.step === index + 1 ? 'bg-primary-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200'}">${index + 1}. ${escapeHtml(label)}</button>`).join('')}</div>`;
    let content = wizard.step === 1 ? stepInformation(form, options) : wizard.step === 2 ? stepSchedule(form, options) : wizard.step === 3 ? stepDateTime(form) : wizard.step === 4 ? stepCapacity(form) : stepReview(form, wizard.preview, options);
    const wizardMarkup = `${stepper}<div id="class-wizard-errors" role="alert" class="hidden mb-4 rounded-xl bg-rose-50 text-rose-700 p-3 text-sm"></div>${content}<div class="flex justify-between gap-3 mt-7"><button type="button" id="wizard-back" ${wizard.step === 1 ? 'disabled' : ''} class="px-4 py-2 rounded-xl border disabled:opacity-40">${escapeHtml(t('back', 'Back'))}</button><button type="button" id="wizard-next" ${reviewBlocksSave(wizard) ? 'disabled aria-disabled="true"' : ''} class="px-4 py-2 rounded-xl bg-primary-600 text-white font-bold disabled:opacity-40 disabled:cursor-not-allowed">${escapeHtml(wizard.step === 5 ? (wizard.record ? t('save', 'Save changes') : t('create_sessions', 'Create class and sessions')) : t('next', 'Next'))}</button></div>`;
    const pageContainer = document.getElementById('class-wizard-page');
    if (wizard.pageMode && pageContainer) pageContainer.innerHTML = wizardMarkup;
    else OperationsUI.openModal(wizard.record ? t('edit', 'Edit class') : t('create', 'Create class'), wizardMarkup);
    document.querySelectorAll('[data-wizard-step]').forEach((button) => button.addEventListener('click', () => goToWizardStep(Number(button.dataset.wizardStep))));
    document.querySelectorAll('[data-class-field="schedule_mode"]').forEach((input) => input.addEventListener('change', (event) => {
        wizard.form.schedule_mode = event.currentTarget.value;
        renderWizard();
    }));
    bindRichFields();
    document.querySelectorAll('[data-option-type]').forEach((holder) => wireLookup(holder.querySelector('[data-lookup]'), classOptionSource(holder.dataset.optionType), {
        onPick: (item) => { wizard.labels[holder.dataset.optionField] = item?.label; },
    }));
    document.getElementById('wizard-add-instructor')?.addEventListener('click', quickInstructor);
    document.getElementById('wizard-back')?.addEventListener('click', () => { captureWizard(); wizard.step--; renderWizard(); });
    document.getElementById('wizard-next')?.addEventListener('click', () => nextWizard());
}

function optionField(type, field, label, placeholder, value) {
    return `<div data-option-type="${type}" data-option-field="${field}"><label for="wizard-${type}">${escapeHtml(label)}</label>
        <div class="mt-1.5">${lookupHtml({ id: `wizard-${type}`, value: value ?? '', text: value ? state.wizard.labels[field] ?? '' : '', placeholder, hiddenAttributes: `data-class-field="${field}"` })}</div></div>`;
}

// Plain text from before formatting keeps its line breaks in the editor.
const editorHtml = (value) => /<[a-z][\s\S]*>/i.test(value ?? '') ? value : escapeHtml(value).replace(/\n/g, '<br>');

function richField(name, label, value, dir) {
    const tool = (command, text) => `<button type="button" data-rich-command="${command}" class="rounded-lg border px-3 py-1 text-sm">${text}</button>`;
    return `<div data-rich><p class="mb-1">${escapeHtml(label)}</p>
        <div class="mb-1 flex flex-wrap gap-1" role="toolbar">${tool('bold', '<b>B</b>')}${tool('italic', '<i>I</i>')}${tool('underline', '<u>U</u>')}${tool('insertUnorderedList', '•')}${tool('insertOrderedList', '1.')}</div>
        <div contenteditable="true" role="textbox" aria-multiline="true" aria-label="${escapeHtml(label)}" dir="${dir}" class="field ops-prose min-h-24 max-h-56 overflow-y-auto">${editorHtml(value)}</div>
        <textarea data-class-field="${name}" hidden>${escapeHtml(value)}</textarea></div>`;
}

function bindRichFields() {
    document.querySelectorAll('[data-rich]').forEach((rich) => {
        const editor = rich.querySelector('[contenteditable]');
        const sync = () => { rich.querySelector('textarea').value = editor.textContent.trim() ? editor.innerHTML : ''; };
        editor.addEventListener('input', sync);
        rich.querySelectorAll('[data-rich-command]').forEach((button) => {
            // Keeps the selected words selected while the button is pressed.
            button.addEventListener('mousedown', (event) => event.preventDefault());
            button.addEventListener('click', () => { editor.focus(); document.execCommand(button.dataset.richCommand); sync(); });
        });
    });
}

// An instructor who is not listed yet can be added without leaving the class.
async function quickInstructor() {
    const input = (id, label, dir) => `<div><label for="${id}" class="${LABEL}">${escapeHtml(label)}</label><input id="${id}" dir="${dir}" maxlength="255" autocomplete="off" class="field !mt-0"></div>`;
    const name = await OperationsUI.confirm({
        title: t('add_instructor', 'Add instructor'),
        action: t('save', 'Save changes'),
        danger: false,
        fields: input('quick-instructor-en', t('instructor_name_en', 'Name in English'), 'ltr') + input('quick-instructor-ar', t('instructor_name_ar', 'Name in Arabic'), 'rtl'),
        collect: (form) => {
            const [en, ar] = [...form.querySelectorAll('input')].map((field) => field.value.trim());
            if (!en) throw new Error(t('instructor_required', 'A name is required.'));

            return { en, ar: ar || en };
        },
    });
    if (!name) return;

    try {
        const created = await OperationsAPI.request('/admin/operations/records/instructors', 'POST', { name });
        state.options.instructors.push({ id: created.data.id, name: display(name) });
        captureWizard();
        state.wizard.form.instructor_id = created.data.id;
        state.wizard.labels.instructor_id = display(name);
        renderWizard();
    } catch (error) { OperationsUI.toast(failure(error), 'error'); }
}

function stepInformation(form, options) {
    return `<div class="space-y-4"><div class="grid md:grid-cols-2 gap-4"><label>${escapeHtml(t('title_en', 'English title'))}<input data-class-field="title.en" value="${escapeHtml(form.title.en)}" class="field"></label><label>${escapeHtml(t('title_ar', 'Arabic title'))}<input data-class-field="title.ar" value="${escapeHtml(form.title.ar)}" class="field"></label></div><div class="grid md:grid-cols-2 gap-4">${optionField('instructor', 'instructor_id', t('instructor', 'Instructor'), t('instructor_placeholder', 'Search instructors…'), form.instructor_id)}${optionField('category', 'class_category_id', t('category', 'Category'), t('category_placeholder', 'Search categories…'), form.class_category_id)}</div><button type="button" id="wizard-add-instructor" class="min-h-9 text-sm font-bold text-primary-600">+ ${escapeHtml(t('add_instructor', 'Add instructor'))}</button>${richField('about.en', t('description_en', 'English description'), form.about.en, 'ltr')}${richField('about.ar', t('description_ar', 'Arabic description'), form.about.ar, 'rtl')}<label>${escapeHtml(t('status', 'Status'))}<select data-class-field="status" class="field">${options.statuses.map((item) => `<option value="${item.value}" ${form.status === item.value ? 'selected' : ''}>${escapeHtml(item.label)}</option>`).join('')}</select></label></div>`;
}
function stepSchedule(form, options) { const locked = Boolean(state.wizard?.record?.is_schedule_locked); const disabled = locked ? 'disabled' : ''; return `<div class="space-y-5">${locked ? `<p class="rounded-xl bg-amber-50 p-3 text-sm text-amber-800">${escapeHtml(t('schedule_locked', 'This schedule is locked because it has customer bookings.'))}</p>` : ''}<div class="flex gap-3"><label><input type="radio" name="schedule_mode" data-class-field="schedule_mode" value="weekdays" ${form.schedule_mode === 'weekdays' ? 'checked' : ''} ${disabled}> ${escapeHtml(t('specific_days', 'Specific weekdays'))}</label><label><input type="radio" name="schedule_mode" data-class-field="schedule_mode" value="interval" ${form.schedule_mode === 'interval' ? 'checked' : ''} ${disabled}> ${escapeHtml(t('automated', 'Automated recurrence'))}</label></div>${form.schedule_mode === 'weekdays' ? `<div><p class="font-bold mb-2">${escapeHtml(t('choose_days', 'Choose days'))}</p><div class="grid grid-cols-2 md:grid-cols-4 gap-2">${options.weekdays.map((day) => `<label class="rounded-xl border p-3"><input type="checkbox" data-class-field="weekdays" value="${day.value}" ${form.weekdays.includes(day.value) ? 'checked' : ''} ${disabled}> ${escapeHtml(day.label)}</label>`).join('')}</div></div>` : `<label>${escapeHtml(t('recurrence', 'Recurrence'))}<select data-class-field="recurrence_pattern_id" class="field" ${disabled}>${options.recurrence_patterns.map((item) => `<option value="${item.id}" ${Number(form.recurrence_pattern_id) === item.id ? 'selected' : ''}>${escapeHtml(display(item.label))}</option>`).join('')}</select></label>`}</div>`; }
function stepDateTime(form) { const disabled = state.wizard?.record?.is_schedule_locked ? 'disabled' : ''; return `<div class="grid md:grid-cols-2 gap-4"><label>${escapeHtml(t('start_date', 'Start date'))}<input type="text" data-operations-picker="date" data-class-field="start_date" value="${escapeHtml(form.start_date)}" class="field" ${disabled}></label><label>${escapeHtml(t('end_date', 'End date'))}<input type="text" data-operations-picker="date" data-class-field="end_date" value="${escapeHtml(form.end_date)}" class="field" ${disabled}></label><label>${escapeHtml(t('start_time', 'Start time'))}<input type="text" data-operations-picker="time" data-class-field="start_time" value="${escapeHtml(form.start_time)}" class="field" ${disabled}></label><label>${escapeHtml(t('end_time', 'End time'))}<input type="text" data-operations-picker="time" data-class-field="end_time" value="${escapeHtml(form.end_time)}" class="field" ${disabled}></label></div>`; }
function stepCapacity(form) { return `<div class="space-y-4"><label>${escapeHtml(t('capacity', 'Capacity'))}<input min="1" max="999" type="number" data-class-field="total_spots" value="${escapeHtml(form.total_spots)}" class="field"></label><p class="text-sm text-slate-500">${escapeHtml(t('capacity_hint', 'The default capacity applies to newly generated sessions.'))}</p></div>`; }
function reviewItem(label, value, extra = '') {
    return `<div class="rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-4 ${extra}">
        <dt class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">${escapeHtml(label)}</dt>
        <dd class="mt-1 text-base font-semibold text-slate-900 dark:text-white break-words">${value}</dd>
    </div>`;
}

function reviewNotice(tone, title, body = '') {
    const tones = {
        info: 'border-sky-200 bg-sky-50 text-sky-900 dark:border-sky-800 dark:bg-sky-950/40 dark:text-sky-200',
        warn: 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200',
        error: 'border-rose-200 bg-rose-50 text-rose-800 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-200',
    };
    return `<section class="rounded-2xl border p-5 ${tones[tone]}" aria-live="polite"><p class="text-base font-bold">${escapeHtml(title)}</p>${body ? `<p class="mt-1 text-sm">${escapeHtml(body)}</p>` : ''}</section>`;
}

function conflictList(preview) {
    return `<div class="mt-4 border-t border-rose-200 dark:border-rose-800 pt-3"><p class="text-sm font-bold">${preview.conflict_count} ${escapeHtml(t('conflicts', 'conflicts'))}</p><ul class="mt-2 space-y-1 text-sm list-disc ps-5">${(preview.conflicts ?? []).map((item) => `<li>${escapeHtml(item.description)}</li>`).join('')}</ul></div>`;
}

// What saving will do, in the server's words: unchanged | blocked | regenerate | create.
function reviewPreview(preview) {
    if (!preview) {
        return `<p class="rounded-xl border border-dashed border-slate-300 dark:border-slate-600 p-4 text-sm text-slate-500">${escapeHtml(t('preview_pending', 'The exact preview will load before saving.'))}</p>`;
    }
    const hasConflicts = Number(preview.conflict_count) > 0;

    if (preview.mode === 'blocked') {
        return reviewNotice('error', t('review_blocked_title', 'The schedule cannot be changed'), t('review_blocked_body', 'Customers have booked sessions of this class, so its dates and times are fixed. Create a new class instead.'));
    }
    if (preview.mode === 'unchanged') {
        const notice = reviewNotice('info', t('review_unchanged_title', 'The schedule is unchanged'), t('review_unchanged_body', 'Saving keeps the :count existing sessions exactly as they are.').replace(':count', preview.existing_sessions ?? 0));
        return hasConflicts
            ? `${notice}<section class="rounded-2xl border border-rose-200 bg-rose-50 text-rose-800 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-200 p-5 mt-4"><p class="text-sm font-bold">${escapeHtml(t('review_activation_conflicts', 'Activating this class would overlap other sessions.'))}</p>${conflictList(preview)}</section>`
            : notice;
    }

    const tone = hasConflicts
        ? 'border-rose-200 bg-rose-50 text-rose-800 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-200'
        : 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200';
    const chips = (preview.dates ?? []).map((date) => `<li class="rounded-lg bg-white/70 dark:bg-slate-900/60 px-2.5 py-1 text-xs font-medium tabular-nums" dir="ltr">${escapeHtml(date)}</li>`).join('');
    const replaces = preview.mode === 'regenerate' && Number(preview.existing_sessions) > 0
        ? `<p class="mt-3 rounded-lg bg-amber-100/80 dark:bg-amber-900/30 text-amber-900 dark:text-amber-200 px-3 py-2 text-sm">${escapeHtml(t('review_replaces', 'Saving replaces all :count existing sessions.').replace(':count', preview.existing_sessions))}${Number(preview.customised_sessions) > 0 ? ' ' + escapeHtml(t('review_customised', ':count of them were added or edited one by one and will be lost.').replace(':count', preview.customised_sessions)) : ''}</p>`
        : '';

    return `<section class="rounded-2xl border p-5 ${tone}" aria-live="polite">
        <div class="flex items-baseline gap-3"><span class="text-4xl font-black tabular-nums">${preview.count}</span><span class="text-sm font-semibold">${escapeHtml(t('sessions_generated', 'sessions will be generated'))}</span></div>
        ${chips ? `<p class="mt-4 text-xs font-semibold uppercase tracking-wide opacity-80">${escapeHtml(t('generated_dates', 'Generated dates'))}</p><ul class="mt-2 flex flex-wrap gap-2">${chips}${preview.has_more_dates ? '<li class="px-1 text-sm font-bold" aria-hidden="true">…</li>' : ''}</ul>` : ''}
        ${replaces}
        ${hasConflicts ? conflictList(preview) : `<p class="mt-3 text-sm font-medium">${escapeHtml(t('no_conflicts', 'No scheduling conflicts.'))}</p>`}
    </section>`;
}

// The review step cannot save while the server says the save would be refused.
function reviewBlocksSave(wizard) {
    const preview = wizard.preview;
    return wizard.step === 5 && Boolean(preview) && (preview.mode === 'blocked' || Number(preview.conflict_count) > 0);
}

function stepReview(form, preview, options) {
    const weekdays = form.schedule_mode === 'weekdays'
        ? form.weekdays.map((day) => options.weekdays.find((item) => item.value === day)?.label || day).join(document.documentElement.lang?.startsWith('ar') ? '، ' : ', ')
        : display(options.recurrence_patterns.find((item) => Number(item.id) === Number(form.recurrence_pattern_id))?.label);
    const instructor = (options.instructors ?? []).find((item) => Number(item.id) === Number(form.instructor_id))?.name || state.wizard?.labels.instructor_id || t('no_instructor', 'No instructor');
    const category = (options.categories ?? []).find((item) => Number(item.id) === Number(form.class_category_id))?.name || state.wizard?.labels.class_category_id || '—';
    const ltr = (value) => `<span dir="ltr" class="tabular-nums">${escapeHtml(value)}</span>`;

    return `<div class="space-y-5">
        <header class="rounded-2xl bg-gradient-to-br from-slate-50 to-slate-100 dark:from-slate-800 dark:to-slate-900 border border-slate-200 dark:border-slate-700 p-5">
            <p class="text-xs font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400">${escapeHtml(t('review_heading', 'Review before saving'))}</p>
            <h3 class="mt-1 text-xl font-bold text-slate-900 dark:text-white break-words" style="text-wrap: balance">${escapeHtml(form.title.en || '—')}</h3>
            ${form.title.ar ? `<p class="mt-0.5 text-lg text-slate-600 dark:text-slate-300 break-words" dir="rtl" lang="ar">${escapeHtml(form.title.ar)}</p>` : ''}
        </header>
        <dl class="grid gap-3 sm:grid-cols-2">
            ${reviewItem(t('instructor', 'Instructor'), escapeHtml(instructor))}
            ${reviewItem(t('category', 'Category'), escapeHtml(category))}
            ${reviewItem(t('recurrence', 'Recurrence'), escapeHtml(weekdays || '—'), 'sm:col-span-2')}
            ${reviewItem(t('date_range', 'Dates'), `${ltr(form.start_date)} <span aria-hidden="true">→</span> ${ltr(form.end_date)}`)}
            ${reviewItem(t('time_range', 'Time'), `${ltr(formatTime(form.start_time))} <span aria-hidden="true">→</span> ${ltr(formatTime(form.end_time))}`)}
            ${reviewItem(t('capacity', 'Capacity'), `${escapeHtml(form.total_spots)} ${escapeHtml(t('spots', 'spots'))}`, 'sm:col-span-2')}
        </dl>
        ${reviewPreview(preview)}
    </div>`;
}

async function nextWizard() {
    captureWizard(); const wizard = state.wizard;
    if (wizard.step < 5) return goToWizardStep(wizard.step + 1);
    if (!validateWizardStepsThrough(4)) return;
    if (wizard.submitting) return; wizard.submitting = true;
    const payload = schedulePayload(wizard.form);
    try {
        await (wizard.record ? OperationsAPI.updateClass(wizard.record.id, payload) : OperationsAPI.createClass(payload));
        if (wizard.pageMode) window.location.assign(document.getElementById('class-wizard-page')?.dataset.classDetailUrl);
        else { OperationsUI.closeModal(); OperationsUI.toast(t('saved', 'Class saved.'), 'success'); loadClasses(); }
    } catch (error) { wizard.submitting = false; showWizardError(error); }
}

function showWizardErrors(messages) { const container = document.getElementById('class-wizard-errors'); if (!container) return; container.textContent = messages.join(' '); container.classList.remove('hidden'); }
function showWizardError(error) { showWizardErrors(error.errors ? Object.values(error.errors).flat() : [error.message]); }

window.openOperationsClassWizard = openWizard;

export async function initClassEditPage() {
    const container = document.getElementById('class-wizard-page');
    if (!container) return;

    try {
        await ensureOptions();
        const response = await OperationsAPI.getClass(container.dataset.classId);
        state.wizard = createWizardState(response.data, true);
        renderWizard();
    } catch (error) {
        container.innerHTML = `<p class="rounded-xl bg-rose-50 p-4 text-rose-700">${escapeHtml(error.message)}</p>`;
    }
}

const failure = (error) => (error.errors ? Object.values(error.errors).flat().join(' ') : error.message);

// The class page: its sessions and photos. Each change reloads, so the page shows what the server stored.
function bindSessionsAndImages() {
    const page = document.getElementById('class-detail');
    if (!page) return;

    const id = page.dataset.classId;
    const run = async (action) => {
        try {
            await action();
            window.location.reload();
        } catch (error) { OperationsUI.toast(failure(error), 'error'); }
    };
    const confirmed = (title) => OperationsUI.confirm({ title, action: t('delete', 'Delete') });

    page.addEventListener('click', async (event) => {
        const button = event.target.closest('button');
        if (!button) return;
        const { sessionEdit, sessionDelete, imagePrimary, imageDelete } = button.dataset;

        if (button.matches('[data-session-add]')) openSessionForm(id, null, run);
        else if (sessionEdit) openSessionForm(id, JSON.parse(sessionEdit), run);
        else if (sessionDelete && await confirmed(t('delete_session_confirm', 'Delete this session?'))) run(() => OperationsAPI.deleteClassSession(id, sessionDelete));
        else if (imagePrimary) run(() => OperationsAPI.setPrimaryClassImage(id, imagePrimary));
        else if (imageDelete && await confirmed(t('delete_image_confirm', 'Delete this photo?'))) run(() => OperationsAPI.deleteClassImage(id, imageDelete));
    });

    page.querySelector('[data-image-upload]')?.addEventListener('change', (event) => {
        const file = event.currentTarget.files?.[0];
        if (file) run(() => OperationsAPI.uploadClassImage(id, file, event.target.dataset.first === '1'));
    });
}

function openSessionForm(classId, session, run) {
    const template = document.getElementById('class-session-template');
    OperationsUI.openModal(session ? t('edit_session', 'Edit session') : t('add_session', 'Add session'), template.innerHTML);
    const form = document.querySelector('#modal-container form');

    Object.entries(session ?? {}).forEach(([name, value]) => {
        const field = form.elements.namedItem(name);
        if (field) field.value = value;
    });
    if (!session) form.elements.namedItem('date').value = localDateValue();

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const payload = Object.fromEntries(new FormData(form));
        run(() => (session ? OperationsAPI.updateClassSession(classId, session.id, payload) : OperationsAPI.createClassSession(classId, payload)));
    });
}

export function initClassDetailPage() {
    bindSessionsAndImages();
    document.getElementById('class-capacity-form')?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const form = event.currentTarget;
        const submit = form.querySelector('[type="submit"]');
        submit.disabled = true;
        try {
            await OperationsAPI.request(`/admin/operations/classes/${form.dataset.classId}/capacity`, 'POST', Object.fromEntries(new FormData(form)));
            window.location.reload();
        } catch (error) {
            OperationsUI.toast(error.message, 'error');
            submit.disabled = false;
        }
    });
    document.querySelectorAll('[data-detail-class-action]').forEach((button) => button.addEventListener('click', async () => {
        const classId = button.dataset.classId;
        try {
            if (button.dataset.detailClassAction === 'delete') {
                if (!await OperationsUI.confirm({ title: t('delete_confirm', 'Delete this class?'), action: t('delete', 'Delete') })) return;
                await OperationsAPI.deleteClass(classId);
                window.location.assign('/admin/operations#classes');
                return;
            }
            if (button.dataset.detailClassAction === 'restore') await OperationsAPI.restoreClass(classId);
            else await OperationsAPI.setClassStatus(classId, button.dataset.status);
            window.location.reload();
        } catch (error) { OperationsUI.toast(error.message, 'error'); }
    }));
}
