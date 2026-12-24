// filePath: public/js/operations/modules/insights.js
// The overview and report tabs: the server renders the figures, this asks for them.

let timer = null;

async function load(body, path, signal) {
    body.setAttribute('aria-busy', 'true');
    try {
        const response = await fetch(`/admin/operations/insights/${path}`, {
            headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
            signal,
        });
        if (!response.ok) throw new Error(String(response.status));
        // Markup rendered by our own Blade views, with every value escaped there.
        const open = [...body.querySelectorAll('details')].map((item) => item.open);
        body.innerHTML = await response.text();
        body.querySelectorAll('details').forEach((item, index) => { item.open = Boolean(open[index]); });
    } catch (error) {
        if (error.name === 'AbortError') return;
        const note = document.createElement('p');
        note.className = 'glass-card rounded-2xl p-8 text-center text-rose-600';
        note.setAttribute('role', 'alert');
        note.textContent = window.__('operations_ui.insights.load_failed');
        body.replaceChildren(note);
    }
    body.removeAttribute('aria-busy');
}

export function initOverviewTab() {
    const body = document.getElementById('overview-body');
    if (!body) return;

    const refresh = () => load(body, 'overview');
    body.parentElement.querySelector('[data-refresh]').addEventListener('click', refresh);
    refresh();

    clearInterval(timer);
    timer = setInterval(() => {
        if (!body.isConnected) clearInterval(timer);
        else if (!document.hidden) refresh();
    }, 30000);
}

export function initReportsTab() {
    const form = document.getElementById('report-filters');
    if (!form) return;

    const body = document.getElementById('report-body');
    let request = null;

    const run = () => {
        const data = new FormData(form);
        const period = data.get('period');
        form.querySelectorAll('[data-period]').forEach((field) => { field.hidden = field.dataset.period !== period; });

        if (!data.getAll('currencies[]').length) {
            // No currency ticked means all of them, so say so by ticking them.
            form.querySelectorAll('[name="currencies[]"]').forEach((box) => { box.checked = true; });
        }

        const query = new URLSearchParams([...new FormData(form)].filter(([, value]) => value !== ''));
        request?.abort();
        request = new AbortController();
        load(body, `report?${query}`, request.signal);
    };

    // Each end of a custom range limits the other, so a range cannot be typed backwards.
    const { from, to } = form.elements;
    const today = to.max;
    const limit = () => {
        to.min = from.value;
        from.max = to.value || today;
    };

    form.addEventListener('change', () => { limit(); run(); });
    form.addEventListener('submit', (event) => event.preventDefault());
    run();
}
