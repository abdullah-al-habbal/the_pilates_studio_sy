const OperationsUI = {
    /**
     * Reads a message to screen readers without moving the focus. `urgent` interrupts. The regions exist from page load
     * and are emptied afterwards, so each message is read once and the same one can be read again later.
     */
    announce(message, urgent = false) {
        // While the dialog is open, the rest of the page is out of reach of a screen reader.
        const place = document.getElementById("modal")?.open ? "modal-announce" : "announce";
        const region = document.getElementById(`${place}-${urgent ? "assertive" : "polite"}`);
        if (!region) return;
        region.textContent = "";
        clearTimeout(region.clearTimer);
        // A short wait keeps the message from being lost when the focus moves at the same moment.
        setTimeout(() => {
            region.textContent = message;
            region.clearTimer = setTimeout(() => (region.textContent = ""), 5000);
        }, 200);
    },

    toast(message, type = "info") {
        // Behind an open dialog a message would not be seen: it is shown inside, and moves out when the dialog closes.
        const container = document.getElementById(document.getElementById("modal")?.open ? "modal-toasts" : "toast-container");
        const colors = {
            success: "bg-emerald-700",
            error: "bg-rose-600",
            info: "bg-primary-700",
            warning: "bg-amber-800",
        };
        const toast = document.createElement("div");
        toast.className = `${colors[type]} text-white px-6 py-4 rounded-2xl shadow-xl flex items-center gap-3 animate-in duration-300`;
        toast.innerHTML = `<span class="font-medium"></span>
            <button onclick="this.parentElement.remove()" aria-label="${window.__("operations_ui.settings.close")}" class="ms-auto min-h-6 min-w-6 opacity-80 hover:opacity-100">&times;</button>`;
        // Messages can carry names staff typed (a class in a conflict, say): always text.
        toast.querySelector("span").textContent = message;
        container.appendChild(toast);
        this.announce(toast.querySelector("span").textContent, type === "error" || type === "warning");
        setTimeout(() => {
            toast.classList.remove("animate-in");
            toast.classList.add(
                "opacity-0",
                "transition-all",
                "duration-300",
            );
            setTimeout(() => toast.remove(), 300);
        }, 5000);
    },

    /**
     * The panel's shared dialog. Opening it again replaces what it shows; the keyboard then stays on the same control
     * when it still exists, or goes to the title. `title` is text, `content` is markup built by the caller.
     */
    openModal(title, content) {
        const modal = document.getElementById("modal");
        const heading = document.getElementById("modal-title");
        const container = document.getElementById("modal-container");
        const focusedId = container.contains(document.activeElement) ? document.activeElement.id : "";

        heading.textContent = title;
        container.innerHTML = content;
        this.modalVersion += 1;
        if (!modal.open) modal.showModal();

        if (!container.contains(document.activeElement)) {
            const same = focusedId ? document.getElementById(focusedId) : null;
            (same && !same.disabled ? same : heading).focus({ preventScroll: true });
        }

        return this.modalVersion;
    },

    /** Changes each time the dialog shows something else or closes: a late answer can tell it is no longer wanted. */
    modalVersion: 0,

    closeModal() {
        document.getElementById("modal").close();
    },

    /**
     * Asks before something is done. Answers true or false; with `fields` (markup) and `collect(form)`, answers what
     * collect returns, and stays open with the reason when collect throws an Error.
     */
    confirm({ title, text = "", action, danger = true, fields = "", collect = () => true }) {
        const word = (key) => window.__(`operations_ui.records.${key}`);
        const dialog = document.createElement("dialog");
        dialog.className = "rate-dialog glass-card rounded-2xl shadow-2xl w-[calc(100%-2rem)] max-w-md p-0 text-slate-900 dark:text-slate-100";
        dialog.setAttribute("aria-labelledby", "confirm-title");
        if (text) dialog.setAttribute("aria-describedby", "confirm-text");
        dialog.innerHTML = `<form method="dialog" novalidate class="space-y-4 p-6">
            <h1 id="confirm-title" class="text-lg font-bold break-words"></h1>
            <p id="confirm-text" class="text-sm text-slate-600 dark:text-slate-300"></p>
            ${fields}
            <p data-confirm-error role="alert" class="text-sm text-rose-700 dark:text-rose-400"></p>
            <div class="flex flex-wrap justify-end gap-2">
                <button type="button" data-confirm-no class="min-h-11 rounded-xl bg-slate-100 px-4 py-2 text-sm font-semibold hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700"></button>
                <button type="submit" class="min-h-11 rounded-xl px-4 py-2 text-sm font-bold text-white ${danger ? "bg-rose-600 hover:bg-rose-700" : "bg-primary-600 hover:bg-primary-700"}"></button>
            </div></form>`;
        dialog.querySelector("h1").textContent = title;
        dialog.querySelector("#confirm-text").textContent = text;
        dialog.querySelector("#confirm-text").hidden = !text;
        dialog.querySelector("[data-confirm-no]").textContent = word("cancel");
        dialog.querySelector("[type=submit]").textContent = action;
        document.body.append(dialog);

        return new Promise((resolve) => {
            let answer = false;
            dialog.addEventListener("close", () => {
                dialog.remove();
                resolve(answer);
            });
            dialog.querySelector("[data-confirm-no]").addEventListener("click", () => dialog.close());
            dialog.querySelector("form").addEventListener("submit", (event) => {
                event.preventDefault();
                try {
                    answer = collect(event.currentTarget);
                    dialog.close();
                } catch (error) {
                    dialog.querySelector("[data-confirm-error]").textContent = error.message;
                    dialog.querySelector("input,textarea")?.focus();
                }
            });
            dialog.showModal();
            // The first field, or the safe answer.
            dialog.querySelector(fields ? "input,textarea,select" : "[data-confirm-no]").focus();
        });
    },

    formatCurrencyBlock(amount, decimals, code) {
        return new Intl.NumberFormat("en-US", {
            style: "currency",
            currency: code,
            minimumFractionDigits: decimals,
        }).format(amount);
    },

    getCurrencyById(currencyId) {
        return (
            (window.OperationsCurrencies || []).find(
                (currency) => currency.id === Number(currencyId),
            ) || null
        );
    },

    currencyLabel(currency) {
        if (!currency) return "";

        const name =
            currency.display_name ||
            (typeof currency.name === "string" ? currency.name : currency.code);
        const identifier = `${currency.code} (${currency.symbol})`;

        return name === currency.code ? identifier : `${name} — ${identifier}`;
    },

    formatCurrency(amount, currencyId = null) {
        let decimals;
        let code;

        if (currencyId != null) {
            const currency = this.getCurrencyById(currencyId);
            if (currency) {
                decimals = Number(currency.decimal_places);
                code = currency.code;
            }
        }

        if (decimals === undefined || code === undefined) {
            const fallbackCurrency = window.OperationsCurrencies?.[0];
            if (fallbackCurrency) {
                decimals = Number(fallbackCurrency.decimal_places);
                code = fallbackCurrency.code;
            }
        }

        return this.formatCurrencyBlock(amount, decimals, code);
    },

    computeAmountFromBase(baseAmount, targetCurrencyId) {
        const currency = this.getCurrencyById(targetCurrencyId);
        if (!currency || typeof baseAmount !== "number" || baseAmount <= 0) {
            return 0;
        }
        const exchangeRate = Number(currency.exchange_rate || 0);
        if (exchangeRate <= 0) {
            return 0;
        }
        return Math.round(baseAmount * exchangeRate);
    },

    renderBalanceShimmer() {
        const container = document.getElementById("balance-container");
        if (!container) return;
        const shimmerBlock = () => `
            <div class="glass-card rounded-2xl p-6 space-y-4 border border-slate-200 dark:border-slate-800">
                <div class="shimmer-cell w-20" style="height:10px;border-radius:4px;"></div>
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                    ${Array(4)
                        .fill("")
                        .map(
                            () => `
                        <div class="space-y-2">
                            <div class="shimmer-cell w-30" style="height:10px;"></div>
                            <div class="shimmer-cell w-50" style="height:24px;border-radius:6px;"></div>
                        </div>`,
                        )
                        .join("")}
                </div>
            </div>`;
        container.innerHTML = shimmerBlock() + shimmerBlock();
    },

    renderStoreShimmer() {
        const grid = document.getElementById("store-grid");
        if (!grid) return;
        const card = () => `
            <div class="glass-card rounded-2xl p-6 space-y-4 border-b-4 border-slate-200 dark:border-slate-700">
                <div class="flex justify-between items-start gap-4">
                    <div class="space-y-2 flex-1">
                        <div class="shimmer-cell w-20" style="height:10px;"></div>
                        <div class="shimmer-cell w-50" style="height:20px;border-radius:4px;"></div>
                    </div>
                    <div class="shimmer-cell w-15" style="height:20px;border-radius:4px;"></div>
                </div>
                <div class="shimmer-cell w-30" style="height:12px;"></div>
                <div class="shimmer-cell" style="width:100%;height:44px;border-radius:12px;"></div>
            </div>`;
        grid.innerHTML = Array(6).fill("").map(card).join("");
    },

    renderBalance(data) {
        const container = document.getElementById("balance-container");
        if (!container) return;

        if (!Array.isArray(data) || data.length === 0) {
            container.innerHTML = `
                <div class="glass-card rounded-2xl p-8 text-center text-slate-600 dark:text-slate-300">
                    ${window.__('operations_ui.finance.no_data')}
                </div>`;
            return;
        }

        const fmt = (amount, decimals, code) =>
            this.formatCurrencyBlock(amount, decimals, code);

        container.innerHTML = data
            .map(
                (c) => `
            <div class="glass-card rounded-2xl p-6 space-y-4 mb-4 border border-slate-200 dark:border-slate-800">
                <button type="button" aria-expanded="true" onclick="this.setAttribute('aria-expanded', String(this.nextElementSibling.classList.toggle('hidden') === false))"
                        class="group flex items-center gap-2 w-full text-start">
                    <span class="text-xs font-black uppercase tracking-widest text-primary-500 bg-primary-50 dark:bg-primary-900/30 px-3 py-1 rounded-full">
                        ${c.currency_code}
                    </span>
                    <span class="text-xs text-slate-600 dark:text-slate-300">${c.currency_symbol}</span>
                    <svg aria-hidden="true" class="w-4 h-4 ms-auto transition-transform group-aria-expanded:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path>
                    </svg>
                </button>
                <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4 mt-4">
                    <div class="glass-card rounded-xl p-4 border-b-2 border-primary-400">
                        <p class="text-[10px] font-bold text-slate-600 dark:text-slate-300 uppercase mb-1">${window.__('operations_ui.finance.total_revenue')}</p>
                        <p class="text-lg font-black text-slate-900 dark:text-white truncate">
                            ${fmt(c.total_revenue, c.currency_decimals, c.currency_code)}
                        </p>
                    </div>
                    <div class="glass-card rounded-xl p-4 border-b-2 border-sky-400">
                        <p class="text-[10px] font-bold text-slate-600 dark:text-slate-300 uppercase mb-1">${window.__('operations_ui.finance.packages')}</p>
                        <p class="text-lg font-black text-sky-600 truncate">
                            ${fmt(c.package_revenue, c.currency_decimals, c.currency_code)}
                        </p>
                    </div>
                    <div class="glass-card rounded-xl p-4 border-b-2 border-gold-400">
                        <p class="text-[10px] font-bold text-slate-600 dark:text-slate-300 uppercase mb-1">${window.__('operations_ui.finance.merchandise')}</p>
                        <p class="text-lg font-black text-gold-600 truncate">
                            ${fmt(c.merchandise_revenue, c.currency_decimals, c.currency_code)}
                        </p>
                    </div>
                    <div class="glass-card rounded-xl p-4 border-b-2 border-rose-400">
                        <p class="text-[10px] font-bold text-slate-600 dark:text-slate-300 uppercase mb-1">${window.__('operations_ui.finance.expenses')}</p>
                        <p class="text-lg font-black text-rose-600 dark:text-rose-400 truncate">
                            ${fmt(c.total_expenses, c.currency_decimals, c.currency_code)}
                        </p>
                    </div>
                    <div class="glass-card rounded-xl p-4 border-b-2 border-amber-400">
                        <p class="text-[10px] font-bold text-slate-600 dark:text-slate-300 uppercase mb-1">${window.__('operations_ui.finance.refunds')}</p>
                        <p class="text-lg font-black text-amber-500 truncate">
                            ${fmt(c.total_refunds, c.currency_decimals, c.currency_code)}
                        </p>
                    </div>
                    <div class="glass-card rounded-xl p-4 border-b-2 border-emerald-400 bg-emerald-50/10">
                        <p class="text-[10px] font-bold text-emerald-600 uppercase mb-1">${window.__('operations_ui.finance.true_balance')}</p>
                        <p class="text-lg font-black ${c.true_balance >= 0 ? "text-emerald-600" : "text-rose-600"} truncate">
                            ${fmt(c.true_balance, c.currency_decimals, c.currency_code)}
                        </p>
                    </div>
                </div>
            </div>`,
            )
            .join("");
    },

    renderDailySnapshot(data) {
        const container = document.getElementById("quick-stats-currency-list");
        if (!container) return;

        if (!Array.isArray(data) || data.length === 0) {
            container.innerHTML =
                '<p class="text-sm text-slate-500">' + window.__('operations_ui.finance.no_today_data') + '</p>';
            return;
        }

        const fmt = (amount, decimals, code) =>
            this.formatCurrencyBlock(amount, decimals, code);

        container.innerHTML = data
            .map(
                (c) => `
            <div class="flex justify-between items-center gap-3 rounded-xl bg-slate-100/70 px-3 py-2 dark:bg-slate-800/60">
                <span class="text-sm font-medium text-slate-600 dark:text-slate-300">
                    ${c.currency_code} ${c.currency_symbol}
                </span>
                <span class="text-sm font-bold ${c.true_balance >= 0 ? "text-emerald-600" : "text-rose-600"}">
                    ${fmt(c.true_balance, c.currency_decimals, c.currency_code)}
                </span>
            </div>
        `,
            )
            .join("");
    },
};

// The shared dialog closes with Esc (the browser does that), its button, or a press outside it.
document.addEventListener("DOMContentLoaded", () => {
    const modal = document.getElementById("modal");
    if (!modal) return;
    let opener = null;
    let pressedOutside = false;

    // Remembered before the dialog takes the focus: a list may be drawn again while it is open.
    document.addEventListener("focusin", (event) => {
        if (!modal.open && event.target instanceof HTMLElement) opener = event.target;
    });
    // Letting go outside after selecting text inside is not a press outside.
    modal.addEventListener("pointerdown", (event) => { pressedOutside = event.target === modal; });
    modal.addEventListener("click", (event) => {
        if (event.target === modal && pressedOutside) modal.close();
    });
    modal.addEventListener("close", () => {
        if (modal.open) return; // Closed and opened again at once: the new content is what counts.
        OperationsUI.modalVersion += 1;
        document.getElementById("toast-container").append(...document.getElementById("modal-toasts").childNodes);
        const onclick = opener?.getAttribute?.("onclick");
        const back = opener?.isConnected && !opener.disabled ? opener
            : onclick ? document.querySelector(`[onclick="${CSS.escape(onclick)}"]:not(:disabled)`) : null;
        if ([document.body, null].includes(document.activeElement)) {
            (back ?? document.getElementById("tab-content-container"))?.focus({ preventScroll: true });
        }
    });
});
