// filePath: public/js/operations/modules/notifications.js
import { esc as _esc } from './shared/records.js';
import { clientSource, lookupHtml, wireLookup } from './shared/lookup.js';

const OperationsNotifications = (() => {
    const state = { selectedUsers: new Map() };

    function init() {
        state.selectedUsers.clear();
        _bindCharCounters();
        _bindTargetToggle();
        _bindUserSearch();
    }

    function _bindCharCounters() {
        document.getElementById('notif-title')?.addEventListener('input', (e) => {
            document.getElementById('notif-title-count').textContent = e.target.value.length;
        });
        document.getElementById('notif-body')?.addEventListener('input', (e) => {
            document.getElementById('notif-body-count').textContent = e.target.value.length;
        });
    }

    function _bindTargetToggle() {
        document.querySelectorAll('input[name="notif-target"]').forEach((radio) => {
            radio.addEventListener('change', () => {
                const picker = document.getElementById('notif-user-picker');
                picker?.classList.toggle('hidden', radio.value !== 'specific');
                if (radio.value !== 'specific') {
                    state.selectedUsers.clear();
                    _renderSelectedUsers();
                }
            });
        });
    }

    /** Clients are chosen one after another; each choice is added below the field. */
    function _bindUserSearch() {
        const holder = document.getElementById('notif-user-field');
        if (!holder) return;
        holder.innerHTML = lookupHtml({ id: 'notif-user-search', placeholder: window.__('operations_ui.notifications.user_search_placeholder') });
        wireLookup(holder.querySelector('[data-lookup]'), clientSource({ onlyClients: true }), {
            keep: false,
            onPick: (item) => {
                if (!item) return;
                state.selectedUsers.set(item.value, { id: item.value, fullname: item.label });
                _renderSelectedUsers();
            },
        });
        document.getElementById('notif-selected-users').addEventListener('click', (event) => {
            const button = event.target.closest('[data-remove-user]');
            if (!button) return;
            state.selectedUsers.delete(Number(button.dataset.removeUser));
            _renderSelectedUsers();
            document.getElementById('notif-user-search').focus();
        });
    }

    function _renderSelectedUsers() {
        const container = document.getElementById('notif-selected-users');
        if (!container) return;

        if (state.selectedUsers.size === 0) {
            container.innerHTML = '<p class="text-sm text-slate-600 dark:text-slate-300">' + window.__('operations_ui.notifications.no_users_selected') + '</p>';
            return;
        }

        container.innerHTML = Array.from(state.selectedUsers.values()).map((u) => `
            <span class="inline-flex items-center gap-1 rounded-full bg-primary-100 ps-4 text-sm font-medium text-primary-900 dark:bg-primary-900/40 dark:text-primary-100">
                <bdi>${_esc(u.fullname)}</bdi>
                <button type="button" data-remove-user="${Number(u.id)}" aria-label="${_esc(`${window.__('operations_ui.records.remove_row')}: ${u.fullname}`)}" class="h-9 w-9 rounded-full text-lg leading-none hover:bg-primary-200 dark:hover:bg-primary-800">&times;</button>
            </span>
        `).join('');
    }

    async function send() {
        const title  = document.getElementById('notif-title')?.value.trim();
        const body   = document.getElementById('notif-body')?.value.trim();
        const target = document.querySelector('input[name="notif-target"]:checked')?.value ?? 'all';

        if (!title || !body) {
            OperationsUI.toast(window.__('operations_ui.notifications.title_body_required'), 'error');
            return;
        }

        if (target === 'specific' && state.selectedUsers.size === 0) {
            OperationsUI.toast(window.__('operations_ui.notifications.select_user_required'), 'error');
            return;
        }

        const payload = {
            title,
            body,
            target,
            ...(target === 'specific' && {
                user_ids: Array.from(state.selectedUsers.keys()),
            }),
        };

        _setResultsPanel('loading');
        try {
            const result = await OperationsAPI.sendNotification(payload);
            _setResultsPanel('success', result.data);
            _appendHistory(payload, result.data);
            OperationsUI.toast(`${window.__('operations_ui.notifications.dispatched_to')} ${result.data?.dispatched ?? 0} ${window.__('operations_ui.notifications.users_suffix')}`, 'success');
        } catch (e) {
            _setResultsPanel('error', e.message);
            OperationsUI.toast(e.message, 'error');
        }
    }

    function _setResultsPanel(status, data = null) {
        const panel = document.getElementById('notif-results-panel');
        if (!panel) return;

        if (status === 'loading') {
            panel.innerHTML = `
                <div class="flex flex-col items-center gap-3 text-primary-500">
                    <div class="w-8 h-8 border-2 border-primary-500 border-t-transparent rounded-full animate-spin"></div>
                    <p class="text-sm font-medium">${window.__('operations_ui.notifications.dispatching')}</p>
                </div>`;
            return;
        }

        if (status === 'error') {
            panel.innerHTML = `
                <div class="flex flex-col items-center gap-2 text-rose-600 dark:text-rose-400">
                    <span class="text-3xl">❌</span>
                    <p class="text-sm font-bold">${window.__('operations_ui.notifications.dispatch_failed')}</p>
                    <p class="text-xs text-slate-600 dark:text-slate-300">${_esc(data)}</p>
                </div>`;
            return;
        }

        const metrics = [
            { label: window.__('operations_ui.notifications.dispatched_metric'),  value: data?.dispatched  ?? 0, color: 'text-emerald-600' },
            { label: window.__('operations_ui.notifications.users_found_metric'), value: data?.total_users ?? 0, color: 'text-primary-600' },
            { label: window.__('operations_ui.notifications.failed_metric'),      value: data?.failed      ?? 0, color: 'text-rose-600 dark:text-rose-400' },
        ];

        panel.innerHTML = `
            <div class="space-y-4 w-full px-4">
                <div class="flex items-center gap-2 text-emerald-600">
                    <span class="text-2xl">✅</span>
                    <p class="font-bold">${window.__('operations_ui.notifications.dispatch_complete')}</p>
                </div>
                <div class="grid grid-cols-3 gap-3">
                    ${metrics.map((m) => `
                        <div class="bg-slate-50 dark:bg-slate-800 rounded-xl p-3 text-center">
                            <p class="text-2xl font-black ${m.color}">${m.value}</p>
                            <p class="text-xs text-slate-600 dark:text-slate-300 font-medium">${m.label}</p>
                        </div>
                    `).join('')}
                </div>
                ${data?.reason ? `<p class="text-xs text-amber-700 dark:text-amber-400 bg-amber-50 dark:bg-amber-900/20 px-3 py-2 rounded-lg">${_esc(data.reason)}</p>` : ''}
            </div>`;
    }

    function _appendHistory(payload, result) {
        const container = document.getElementById('notif-history');
        if (!container) return;

        const entry = document.createElement('div');
        entry.className = 'flex items-center justify-between px-3 py-2 rounded-lg bg-slate-50 dark:bg-slate-800 text-xs';
        entry.innerHTML = `
            <div class="space-y-0.5 min-w-0">
                <p class="font-bold truncate">${_esc(payload.title)}</p>
                <p class="text-slate-600 dark:text-slate-300 truncate">${_esc(payload.body)}</p>
            </div>
            <div class="text-end shrink-0 ms-3 space-y-0.5">
                <p class="font-bold text-emerald-600">${result?.dispatched ?? 0} ${window.__('operations_ui.notifications.sent')}</p>
                <p class="text-slate-600 dark:text-slate-300">${new Date().toLocaleTimeString()}</p>
            </div>`;
        container.prepend(entry);
    }

    return { init, send };
})();

window.OperationsNotifications = OperationsNotifications;

export function initNotificationsTab() {
    OperationsNotifications.init();
}