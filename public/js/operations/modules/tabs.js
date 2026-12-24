// filePath: /home/lenovo/work/projects/the_pilates_studio_sy/public/js/operations/modules/tabs.js
import { initClientsTab } from './clients.js';
import { initStoreTab } from './store.js';
import { initFinanceTab } from './finance.js';
import { initNotificationsTab } from './notifications.js';
import { initApprovalsTab } from './approvals.js';
import { initClassesTab } from './classes.js';
import { initSettingsTab, leaveSettingsTab } from './settings.js';
import { initTestimonialsTab, leaveTestimonialsTab } from './testimonials.js';
import { initOverviewTab, initReportsTab } from './insights.js';
import { initRecordsScreen, leaveRecordsScreen } from './records.js';

/** Records screens share one template; their sidebar buttons say which they are. */
const isRecordsScreen = (tab) => Boolean(document.querySelector(`[data-tab="${CSS.escape(tab)}"][data-records]`));

export function initTabs() {
    const buttons = document.querySelectorAll('[data-tab]');
    const CLASS_QUERY_KEYS = ['search', 'status', 'scope', 'per_page', 'page'];

    const stripClassParams = () => {
        const url = new URL(window.location.href);
        let changed = false;
        CLASS_QUERY_KEYS.forEach((key) => {
            if (url.searchParams.has(key)) {
                url.searchParams.delete(key);
                changed = true;
            }
        });
        if (changed) history.replaceState({}, '', url);
    };

    let currentTab = null;

    const navToggle = document.getElementById('nav-toggle');
    const navPanel = document.getElementById('nav-panel');
    const setMenu = (open) => {
        navPanel?.classList.toggle('max-lg:hidden', !open);
        navToggle?.setAttribute('aria-expanded', String(open));
    };
    navToggle?.addEventListener('click', () => setMenu(navToggle.getAttribute('aria-expanded') !== 'true'));

    const switchTabFromHash = () => {
        const [hash, recordId] = window.location.hash.replace('#', '').split('/');
        const fixed = ['clients', 'store', 'finance', 'classes', 'notifications', 'approvals', 'settings', 'testimonials', 'overview', 'reports'];
        const tab = fixed.includes(hash) || (hash && isRecordsScreen(hash)) ? hash : 'clients';

        // Unsaved work: put the address back and let the form ask first.
        const leave = { settings: leaveSettingsTab, testimonials: leaveTestimonialsTab }[currentTab]
            ?? (currentTab && isRecordsScreen(currentTab) ? leaveRecordsScreen : null);
        if (leave && tab !== currentTab && !leave(() => { window.location.hash = tab; })) {
            const url = new URL(window.location.href);
            url.hash = currentTab;
            history.pushState({}, '', url);
            return;
        }
        // The same screen with a record named: only its details are asked for.
        // "#screen/12" opens one record; "#screen/class=5" shows the list already filtered.
        const open = recordId && isRecordsScreen(tab) ? recordId : null;
        currentTab = tab;

        if (tab !== 'classes') stripClassParams();

        loadTab(tab, open);

        buttons.forEach(b => {
            const isActive = b.dataset.tab === tab;
            b.classList.toggle('bg-primary-600', isActive);
            b.classList.toggle('text-white', isActive);
            b.classList.toggle('shadow-lg', isActive);
            b.classList.toggle('shadow-primary-500/20', isActive);
            b.classList.toggle('active-tab', isActive);
            b.classList.toggle('hover:bg-slate-100', !isActive);
            b.classList.toggle('dark:hover:bg-slate-800', !isActive);
            if (isActive) {
                const name = document.getElementById('nav-current');
                if (name) name.textContent = b.querySelector('span')?.textContent.trim() ?? '';
            }
        });
        setMenu(false);
    };

    buttons.forEach(btn => {
        btn.addEventListener('click', () => {
            const tab = btn.dataset.tab;
            if (window.location.hash === `#${tab}`) { switchTabFromHash(); return; }
            const url = new URL(window.location.href);
            if (tab !== 'classes') {
                CLASS_QUERY_KEYS.forEach((key) => url.searchParams.delete(key));
            }
            url.hash = tab;
            history.pushState({}, '', url);
            switchTabFromHash();
        });
    });

    window.addEventListener('hashchange', switchTabFromHash);
    
    switchTabFromHash();
}

export function loadTab(tab, openId = null) {
    const container = document.getElementById('tab-content-container');
    const records   = isRecordsScreen(tab);
    const template  = document.getElementById(records ? 'tpl-records' : `tpl-${tab}`);
    if (!template) return;

    container.innerHTML = template.innerHTML;

    if (records) setTimeout(() => initRecordsScreen(tab, openId), 0);
    if (tab === 'overview') setTimeout(initOverviewTab, 0);
    if (tab === 'reports') setTimeout(initReportsTab, 0);
    if (tab === 'clients') setTimeout(initClientsTab, 0);
    if (tab === 'store')   setTimeout(initStoreTab, 0);
    if (tab === 'finance') setTimeout(initFinanceTab, 0);
    if (tab === 'classes') setTimeout(initClassesTab, 0);
    if (tab === 'notifications') setTimeout(initNotificationsTab, 0);
    if (tab === 'approvals') setTimeout(initApprovalsTab, 0);
    if (tab === 'settings') setTimeout(initSettingsTab, 0);
    if (tab === 'testimonials') setTimeout(initTestimonialsTab, 0);
}

export async function updateGlobalStats(date = '') {
    const container = document.getElementById('quick-stats-currency-list');
    if (!container) return;

    container.innerHTML = '<p class="text-sm text-slate-400">' + window.__('operations_ui.common.initializing') + '</p>';

    try {
        const result = await OperationsAPI.getDailyBalance(date, []);
        OperationsUI.renderDailySnapshot(result.data);
    } catch (e) {
        console.error('Failed to load global stats:', e);
        container.innerHTML = `<p class="text-rose-500 text-sm">${window.__('operations_ui.finance.load_failed')} <button onclick="window.updateGlobalStats()" class="underline">${window.__('operations_ui.approvals.retry')}</button></p>`;
    }
}

export function renderShimmerRows(tbodyId, colCount = 6, rowCount = 6) {
    const tbody = document.getElementById(tbodyId);
    if (!tbody) return;

    const widths = ['w-50','w-30','w-20','w-15'];
    tbody.innerHTML = Array.from({ length: rowCount }, () => `
        <tr class="shimmer-row border-b border-slate-100 dark:border-slate-800/50">
            ${Array.from({ length: colCount }, (_, i) => `
                <td><div class="shimmer-cell ${widths[i % widths.length]}"></div></td>
            `).join('')}
        </tr>`).join('');
}
