// public/js/operations/main.js: starts every page of the panel for a signed-in admin.
import { initAlerts } from './modules/alerts.js';
import { initDrafts } from './modules/shared/draft.js';
import { initFolds } from './modules/shared/fold.js';
import { keepPlaceInLinks } from './modules/shared/links.js';
import { initMenus } from './modules/menu.js';
import { initPasswordToggles } from './modules/password-toggle.js';
import { observePickers } from './modules/pickers.js';
import { initSidebar } from './modules/sidebar.js';
import { initSnapshot } from './modules/snapshot.js';
import { initTabs } from './modules/tabs.js';
import { initTheme } from './modules/theme.js';

function initConnectionStatus() {
    const status = document.getElementById('connection-status');
    const show = () => { status.textContent = navigator.onLine ? '' : window.__('operations_ui.common.offline'); };
    addEventListener('online', show);
    addEventListener('offline', show);
    show();
}

// A module runs after the page has been read. What a page does not have is skipped by its own init.
initTheme();
initMenus();
keepPlaceInLinks();
initDrafts();
initAlerts();
initPasswordToggles();
initSidebar();
initConnectionStatus();
observePickers();
initTabs();
initSnapshot();
initFolds();
