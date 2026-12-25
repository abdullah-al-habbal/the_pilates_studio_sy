// public/js/operations/modules/sidebar.js
//
// The menu: each section folds on its own and, on large screens, the whole menu can shrink to icons. Both choices are
// remembered in this browser. Which entry is the current page is set by tabs.js through markCurrent().

const WIDTH_KEY = "operations-menu";
const FOLDED_KEY = "operations-menu-folded";

const read = () => {
    try {
        const folded = JSON.parse(localStorage.getItem(FOLDED_KEY) ?? "[]");
        return new Set(Array.isArray(folded) ? folded : []);
    } catch {
        return new Set();
    }
};

const setFolded = (section, folded) => {
    section.querySelector("h2 button").setAttribute("aria-expanded", String(!folded));
    section.querySelector("ul").hidden = folded;
};

export function initSidebar() {
    const panel = document.getElementById("nav-panel");
    if (!panel) return;
    const folded = read();

    panel.querySelectorAll("[data-nav-section]").forEach((section) => {
        const name = section.dataset.navSection;
        setFolded(section, folded.has(name));
        section.querySelector("h2 button").addEventListener("click", (event) => {
            const fold = event.currentTarget.getAttribute("aria-expanded") === "true";
            setFolded(section, fold);
            fold ? folded.add(name) : folded.delete(name);
            localStorage.setItem(FOLDED_KEY, JSON.stringify([...folded]));
        });
    });

    // Small screens: a button opens the menu, and it folds again once something in it is chosen.
    const toggle = document.getElementById("nav-toggle");
    const setMenu = (isOpen) => {
        panel.classList.toggle("max-lg:hidden", !isOpen);
        toggle.setAttribute("aria-expanded", String(isOpen));
    };
    toggle.addEventListener("click", () => setMenu(toggle.getAttribute("aria-expanded") !== "true"));
    panel.addEventListener("click", (event) => event.target.closest("[data-tab], [data-action]") && setMenu(false));

    const width = document.getElementById("nav-width");
    const showWidth = () => {
        const narrow = document.documentElement.dataset.menu === "narrow";
        const text = narrow ? width.dataset.widen : width.dataset.narrow;
        width.setAttribute("aria-expanded", String(!narrow));
        width.title = text;
        width.querySelector("[data-nav-label]").textContent = text;
    };
    width.addEventListener("click", () => {
        const narrow = document.documentElement.dataset.menu !== "narrow";
        narrow ? (document.documentElement.dataset.menu = "narrow") : delete document.documentElement.dataset.menu;
        localStorage.setItem(WIDTH_KEY, narrow ? "narrow" : "wide");
        showWidth();
    });
    showWidth();
}

/** Marks the current page and its section, and unfolds that section so the page can be seen in the menu. */
export function markCurrent(tab) {
    document.querySelectorAll("#nav-panel [data-tab]").forEach((entry) => {
        const current = entry.dataset.tab === tab;
        current ? entry.setAttribute("aria-current", "page") : entry.removeAttribute("aria-current");
        if (!current) return;

        const section = entry.closest("[data-nav-section]");
        document.querySelectorAll("[data-nav-section]").forEach((other) => other.toggleAttribute("data-current", other === section));
        setFolded(section, false);
        const name = document.getElementById("nav-current");
        if (name) name.textContent = entry.querySelector("[data-nav-label]").textContent.trim();

        // Only the menu scrolls, never the page.
        const panel = document.getElementById("nav-panel");
        const [box, item] = [panel.getBoundingClientRect(), entry.getBoundingClientRect()];
        if (item.height && (item.top < box.top || item.bottom > box.bottom)) panel.scrollTop += item.top - box.top - box.height / 2;
    });
}
