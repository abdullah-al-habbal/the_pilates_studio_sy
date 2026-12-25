// public/js/operations/modules/tabs.js
//
// The screens of the panel and the way between them. The address (shared/address.js) says which one is open and how.

import { initApprovalsTab } from './approvals.js';
import { initClassesTab } from './classes.js';
import { initClientsTab } from './clients.js';
import { initFinanceTab } from './finance.js';
import { initOverviewTab, initReportsTab } from './insights.js';
import { initNotificationsTab } from './notifications.js';
import { openRateModal } from './rate-modal.js';
import { initRecordsScreen } from './records.js';
import { initSettingsTab } from './settings.js';
import { acceptAddress, readAddress, refuseAddress } from './shared/address.js';
import { leaveDialogs } from './shared/dialog.js';
import { restoreList } from './shared/list.js';
import { markCurrent } from './sidebar.js';
import { initStoreTab } from './store.js';
import { initTestimonialsTab } from './testimonials.js';

/** Each screen: its <template id="tpl-…"> is put on the page, then this is called with { tab, id, params }. */
const SCREENS = {
    approvals: initApprovalsTab,
    classes: initClassesTab,
    clients: initClientsTab,
    finance: initFinanceTab,
    notifications: initNotificationsTab,
    overview: initOverviewTab,
    reports: initReportsTab,
    settings: initSettingsTab,
    store: initStoreTab,
    testimonials: initTestimonialsTab,
};
const FIRST = 'clients';

let current = null;

/** Records screens share one template and one module; their entries in the menu say which they are. */
const isRecords = (tab) => Boolean(tab && document.querySelector(`[data-tab="${CSS.escape(tab)}"][data-records]`));

/** An admin has no template for a screen they may not open. */
function screenOf(tab) {
    if (isRecords(tab)) return { template: document.getElementById('tpl-records'), start: initRecordsScreen };

    return { template: document.getElementById(`tpl-${tab}`), start: SCREENS[tab] };
}

function show() {
    const address = readAddress();
    const asked = location.hash;

    // Unsaved work: the address goes back to where it was, and the form asks first.
    if (!leaveDialogs(() => { location.hash = asked; })) return refuseAddress();
    acceptAddress();
    // Back and Forward within a list: only its search, filters and page change.
    if (current === address.tab && !address.id && restoreList(address.params)) return;

    open(address);
}

function open(address) {
    const { template, start } = screenOf(address.tab);
    if (!template || !start) return open({ tab: FIRST, id: null, params: {} });

    current = address.tab;
    document.getElementById('tab-content-container').replaceChildren(template.content.cloneNode(true));
    markCurrent(current);
    start(address);
}

export function initTabs() {
    if (!document.getElementById('tab-content-container')) return;

    // Opens the screen as new, also when it is the one already open.
    document.querySelectorAll('[data-tab]').forEach((button) => button.addEventListener('click', () => {
        if (location.hash === `#${button.dataset.tab}`) open(readAddress());
        else location.hash = button.dataset.tab;
    }));
    document.querySelectorAll('[data-action="update-rates"]').forEach((button) => button.addEventListener('click', () => openRateModal()));
    addEventListener('hashchange', show);
    show();
}
