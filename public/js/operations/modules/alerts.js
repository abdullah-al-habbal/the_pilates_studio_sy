// public/js/operations/modules/alerts.js

import { problemText, translator } from './shared/text.js';
import { announce, toast } from './shared/toast.js';

const t = translator('alerts');
const REFRESH_MS = 30_000;

/** The bell: alerts for the signed-in admin (a seat freed too close to its class). */
export function initAlerts() {
    const menu = document.getElementById('alerts-menu');
    if (!menu) return;

    const list = document.getElementById('alerts-list');
    const count = document.getElementById('alerts-count');
    const empty = document.getElementById('alerts-empty');
    const readAll = menu.querySelector('[data-alerts-read]');
    const clear = menu.querySelector('[data-alerts-clear]');
    let unread = null;
    let latest = 0;

    const element = (tag, className, text = '') => {
        const node = document.createElement(tag);
        node.className = className;
        node.textContent = text; // alerts carry class names typed by staff: always text
        return node;
    };

    const row = (alert) => {
        const item = element('li', `flex items-start gap-3 px-4 py-3 text-sm ${alert.read ? '' : 'bg-(--accent-soft)'}`);
        const text = element('div', 'min-w-0 flex-1');
        text.append(element('p', 'font-bold', alert.title), element('p', 'mt-1 text-muted', alert.body));

        // Only pages of this site.
        if (alert.url?.startsWith('/') && !alert.url.startsWith('//')) {
            const link = element('a', 'link link-onward', alert.url_label ?? alert.url);
            link.href = alert.url;
            text.append(link);
        }
        text.append(element('p', 'hint', alert.when ?? ''));

        const dismiss = element('button', 'btn btn-icon btn-sm', '×');
        dismiss.type = 'button';
        dismiss.dataset.alertDismiss = alert.id;
        dismiss.setAttribute('aria-label', `${t('dismiss')}: ${alert.title}`);
        item.append(text, dismiss);
        return item;
    };

    const draw = (data) => {
        // Only news that arrives while the page is open is read out, not what was already there.
        if (unread !== null && data.unread > unread) announce(t('new'), true);
        unread = data.unread;
        count.hidden = unread === 0;
        count.textContent = unread > 99 ? '99+' : String(unread);
        list.replaceChildren(...data.items.map(row));
        empty.hidden = data.items.length > 0;
        clear.hidden = data.items.length === 0;
        readAll.hidden = unread === 0;
    };

    const load = async () => {
        const request = ++latest;
        const { data } = await OperationsAPI.getAlerts();
        if (request === latest) draw(data);
    };

    const change = async (call) => {
        try {
            await call();
            // The button that was pressed may be gone now.
            menu.querySelector('summary').focus();
            await load();
        } catch (error) {
            toast(problemText(error, t('failed')), 'error');
        }
    };

    readAll.addEventListener('click', () => change(() => OperationsAPI.markAlertsRead()));
    clear.addEventListener('click', () => change(() => OperationsAPI.clearAlerts()));
    list.addEventListener('click', (event) => {
        const id = event.target.closest('[data-alert-dismiss]')?.dataset.alertDismiss;
        if (id) change(() => OperationsAPI.dismissAlert(id));
    });

    // A failed refresh is not worth a message: the next one follows.
    const refresh = () => { if (!document.hidden) load().catch(() => {}); };
    refresh();
    setInterval(refresh, REFRESH_MS);
    document.addEventListener('visibilitychange', refresh);
}
