// public/js/operations/modules/tabs.js
//
// The screens of the panel. Which one is open, and what is open in it, is said by the address (shared/place.js).

import { initApprovalsTab } from './approvals.js';
import { openClassPage } from './class-pages.js';
import { initClassesTab } from './classes.js';
import { initClientsTab } from './clients.js';
import { everywhere } from './everywhere.js';
import { initFinanceTab } from './finance.js';
import { initOverviewTab, initReportsTab } from './insights.js';
import { initNotificationsTab } from './notifications.js';
import { initRecordsScreen } from './records.js';
import { initScheduleTab } from './schedule.js';
import { initSettingsTab } from './settings.js';
import { startPlaces, topPlace, visit } from './shared/place.js';
import { markCurrent } from './sidebar.js';
import { initStoreTab } from './store.js';
import { initTestimonialsTab } from './testimonials.js';

/** Each screen: its <template id="tpl-…"> is put on the page, then this is called with its place. */
const SCREENS = {
    approvals: initApprovalsTab,
    classes: initClassesTab,
    clients: initClientsTab,
    finance: initFinanceTab,
    notifications: initNotificationsTab,
    overview: initOverviewTab,
    reports: initReportsTab,
    schedule: initScheduleTab,
    settings: initSettingsTab,
    store: initStoreTab,
    testimonials: initTestimonialsTab,
};

/** Records screens share one template and one module; their entries in the menu say which they are. */
const isRecords = (name) => Boolean(document.querySelector(`[data-tab="${CSS.escape(name)}"][data-records]`));

/** An admin has no template for a screen they may not open. */
function screenOf(name) {
    if (isRecords(name)) return { template: document.getElementById('tpl-records'), start: initRecordsScreen };

    return { template: document.getElementById(`tpl-${name}`), start: Object.hasOwn(SCREENS, name) ? SCREENS[name] : null };
}

function open(place) {
    const { template, start } = screenOf(place.name);
    if (!template || !start) return false;

    document.getElementById('tab-content-container').replaceChildren(template.content.cloneNode(true));
    markCurrent(place.name);
    start(place);

    return true;
}

/** A page of its own (one class, the profile): the page itself is the first place. */
function openPage(place) {
    if (document.getElementById('class-detail')) openClassPage(place);
    else place.opens({});

    return true;
}

export function initTabs() {
    if (!document.getElementById('tab-content-container')) return startPlaces({ open: openPage, everywhere });

    document.querySelectorAll('[data-tab]').forEach((button) => button.addEventListener('click', () => visit(button.dataset.tab)));
    document.querySelectorAll('[data-action="update-rates"]').forEach((button) => button.addEventListener('click', () => topPlace().go('rates')));
    startPlaces({ open, first: 'clients', everywhere });
}
