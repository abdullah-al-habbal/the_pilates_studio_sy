// public\js\operations\main.js
import { initTheme } from './modules/theme.js';
import { initTabs, loadTab, updateGlobalStats } from './modules/tabs.js';
import { initClientsTab } from './modules/clients.js';
import { initStoreTab } from './modules/store.js';
import { initFinanceTab } from './modules/finance.js';
import { initNotificationsTab } from './modules/notifications.js';
import { initApprovalsTab } from './modules/approvals.js';
import { initClassDetailPage, initClassEditPage, initClassesTab } from './modules/classes.js';
import { observeOperationsPickers } from './modules/pickers.js';
import './modules/create-client.js';
import './modules/booking-sessions.js';
import './modules/client-order.js';
import './modules/client-waitlists.js';
import './modules/split-payment.js';
import './modules/refund-modal.js';
import { openRateModal } from './modules/rate-modal.js';
import { initAlerts } from './modules/alerts.js';
import { initHeaderMenus } from './modules/header-menu.js';
import { initSidebar } from './modules/sidebar.js';
import { initPasswordToggles } from './modules/password-toggle.js';

function initConnectionStatus() {
    const status = document.getElementById('connection-status');
    const show = () => { status.textContent = navigator.onLine ? '' : window.__('operations_ui.common.offline'); };
    if (!status) return;
    addEventListener('online', show);
    addEventListener('offline', show);
    show();
}

document.addEventListener('DOMContentLoaded', () => {
    initTheme();
    initHeaderMenus();
    initAlerts();
    initPasswordToggles();
    initSidebar();
    initConnectionStatus();
    observeOperationsPickers();
    initTabs();
    initClassDetailPage();
    initClassEditPage();
    
    const snapshot = document.getElementById('quick-stats-container');
    if (snapshot) {
        snapshot.open = localStorage.getItem('operations-snapshot') === 'open';
        snapshot.addEventListener('toggle', () => localStorage.setItem('operations-snapshot', snapshot.open ? 'open' : 'folded'));
    }

    const balanceDate = document.getElementById('balance-date')?.value || '';
    updateGlobalStats(balanceDate);
    window.updateGlobalStats = updateGlobalStats;

    // Sidebar "Currency Rates": opens the quick rate modal, never a tab (no data-tab on purpose).
    document.querySelectorAll('[data-action="update-rates"]').forEach((button) => {
        button.addEventListener('click', () => openRateModal());
    });
});

document.addEventListener('click', function(e) {
    const btn = e.target.closest('.btn-single-action');
    if (!btn || btn.disabled) return;
    if (btn.type === 'submit') return;

    btn.disabled = true;
    const originalText = btn.textContent;
    btn.innerHTML = '<span class="btn-spinner"></span>' + originalText;
    setTimeout(() => {
        if (btn.disabled && btn.innerHTML.includes('btn-spinner')) {
            btn.innerHTML = originalText;
            btn.disabled = false;
        }
    }, 5000);
});
