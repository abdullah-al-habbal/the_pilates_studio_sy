// public/js/operations/modules/shared/tablist.js
//
// Parts of one place, one shown at a time. The arrow keys move between the tabs; Enter, Space or a press opens one,
// because opening writes the address and may ask the server. All tabs share one panel, which is drawn anew.

import { esc } from "./text.js";

/** tabs: [{ key, label, count? }]. The panel is named after the tab that is open. */
export const tablistHtml = (name, label, tabs, selected) => `
    <div role="tablist" id="${name}-tabs" aria-label="${esc(label)}" class="tabs">${tabs.map(({ key, label: text, count = null }) => `
        <button type="button" role="tab" id="${name}-tab-${key}" data-tab-key="${key}" aria-selected="${key === selected}" tabindex="${key === selected ? 0 : -1}" class="tab">
            ${esc(text)}<span data-tab-count class="badge" data-tone="muted" ${count === null ? "hidden" : ""}>${count ?? ""}</span></button>`).join("")}</div>
    <div role="tabpanel" id="${name}-panel" aria-labelledby="${name}-tab-${selected}"></div>`;

/** Answers { panel, select(key), count(key, number) }. onSelect(key) runs when somebody opens another tab. */
export function wireTablist(root, name, onSelect) {
    const list = root.querySelector(`#${name}-tabs`);
    const panel = root.querySelector(`#${name}-panel`);
    const tabs = [...list.children];

    const select = (key) => {
        tabs.forEach((tab) => {
            const isOn = tab.dataset.tabKey === key;
            tab.setAttribute("aria-selected", String(isOn));
            tab.tabIndex = isOn ? 0 : -1;
            if (!isOn) return;
            panel.setAttribute("aria-labelledby", tab.id);
            tab.scrollIntoView({ block: "nearest", inline: "nearest" });
        });
    };
    list.addEventListener("click", ({ target }) => {
        const tab = target.closest("[role=tab]");
        if (!tab || tab.getAttribute("aria-selected") === "true") return;
        select(tab.dataset.tabKey);
        onSelect(tab.dataset.tabKey);
    });
    list.addEventListener("keydown", (event) => {
        const at = tabs.indexOf(event.target.closest("[role=tab]"));
        const forward = getComputedStyle(list).direction === "rtl" ? "ArrowLeft" : "ArrowRight";
        const to = { [forward]: at + 1, [forward === "ArrowLeft" ? "ArrowRight" : "ArrowLeft"]: at - 1, Home: 0, End: tabs.length - 1 }[event.key];
        if (to === undefined) return;
        event.preventDefault();
        tabs.at(to % tabs.length).focus();
    });
    return {
        panel,
        select,
        count: (key, number) => {
            const badge = tabs.find((tab) => tab.dataset.tabKey === key).querySelector("[data-tab-count]");
            badge.textContent = number;
            badge.hidden = false;
        },
    };
}
