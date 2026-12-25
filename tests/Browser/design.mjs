// Started by run.sh as design:en and design:ar. One product: every screen and dialog is made of the shared parts only
// (resources/css/operations), and behaves the same.
import { BASE, start } from "./harness.mjs";

const locale = process.argv[2] ?? "en";
const { page, check, shot, overflow, signIn, finish } = await start("design", { timeout: 12_000, fullPage: (name) => !name.startsWith("dialog") });
const settled = async () => {
    await page.waitForLoadState("networkidle");
    await page.waitForFunction(() => !document.querySelector("#tab-content-container [aria-busy=true]"));
};

/** What is not a shared part, in the open dialog or on the whole page. */
const strangers = () => page.evaluate(() => {
    const root = [...document.querySelectorAll("dialog[open]")].at(-1) ?? document.body;
    const seen = (el) => el.getClientRects().length > 0;
    const name = (el) => `${el.localName}.${el.className}`.slice(0, 80);
    const all = (css) => [...root.querySelectorAll(css)].filter((el) => seen(el) && !el.closest(".flatpickr-calendar"));
    const lost = [];
    const expect = (css, is, what) => all(css).forEach((el) => is(el) || lost.push(`${what}: ${name(el)}`));

    expect("button, summary", (el) => el.matches(".btn, .link, .nav-item, .nav-heading, .menu-item, .disclosure, #nav-toggle, [role=option], [contenteditable] *, .tab"), "button");
    expect("a[href]", (el) => el.matches(".btn, .link, .nav-item, .menu-item, .brand") || el.closest(".prose, header, .notice"), "link");
    expect("input:not([type=hidden], [type=checkbox], [type=radio], .sr-only), select, textarea", (el) => el.matches(".input"), "field");
    expect("input:is([type=checkbox], [type=radio]):not(.sr-only)", (el) => el.matches(".check, .switch"), "check");
    expect("table", (el) => el.matches(".data-table"), "table");
    // A control has a name: its label, aria-label or text.
    expect("input:not([type=hidden]), select, textarea, button", (el) => el.labels?.length || el.getAttribute("aria-label") || el.getAttribute("aria-labelledby") || el.textContent.trim(), "no name");
    // One look per kind: a second radius or font size would be a variant.
    const looks = new Set(all(".btn:not(.btn-sm, .btn-icon)").map((el) => { const style = getComputedStyle(el); return `${style.borderRadius} ${style.fontSize} ${style.fontWeight} ${style.minHeight}`; }));
    if (looks.size > 1) lost.push(`buttons look different: ${[...looks].join(" / ")}`);
    all("button, a.btn, select, .input").forEach((el) => { const { height } = el.getBoundingClientRect(); if (height < 24) lost.push(`too small to press: ${name(el)}`); });
    root.querySelectorAll("[onclick], [onchange], [onsubmit]").forEach((el) => lost.push(`inline handler: ${name(el)}`));
    const ids = [...document.querySelectorAll("[id]")].map((el) => el.id);
    ids.filter((id, index) => ids.indexOf(id) !== index).forEach((id) => lost.push(`id twice: ${id}`));

    return [...new Set(lost)];
});
const isClean = async (what) => {
    const found = await strangers();
    check(!found.length, `${what}: only shared parts ${found.slice(0, 6).join(" | ")}`);
};

/** Opens a dialog, checks what all dialogs share, and closes it with Esc. */
const dialog = async (what, opener) => {
    await opener.click();
    await page.waitForFunction(() => document.querySelector("dialog[open]") && !document.querySelector("dialog[open] [role=status].empty, dialog[open] [aria-busy=true]"));
    await isClean(what);
    // Turning the wheel beside the dialog must not move the page behind it.
    const before = await page.evaluate(() => scrollY);
    await page.mouse.move(3, 3);
    await page.mouse.wheel(0, 300);
    await page.waitForTimeout(80);
    const state = await page.evaluate((top) => {
        const el = [...document.querySelectorAll("dialog[open]")].at(-1);
        const box = el.getBoundingClientRect();
        return {
            isNamed: Boolean(document.getElementById(el.getAttribute("aria-labelledby"))?.textContent.trim()) && el.querySelectorAll("h1").length === 1,
            isInside: el.contains(document.activeElement), fits: box.left >= 0 && box.right <= innerWidth && box.top >= 0 && box.bottom <= innerHeight && el.scrollWidth <= el.clientWidth,
            isLocked: scrollY === top, hasClose: Boolean(el.querySelector(".dialog-head [data-close]")),
        };
    }, before);
    check(Object.values(state).every(Boolean), `${what}: named, focused, fits, page behind locked ${JSON.stringify(state)}`);
    await shot(`dialog-${locale}-${what}`);
    await page.keyboard.press("Escape");
    await page.waitForFunction(() => !document.querySelector("dialog[open]"));
    check(await page.evaluate(() => document.activeElement !== document.body), `${what}: Esc closes it and the keyboard is back on the page`);
};

await signIn();
await page.goto(`${BASE}/locale/${locale}`);
const screens = ["schedule", "overview", "reports", "clients", "store", "finance", "classes", "notifications", "approvals", "testimonials", "settings"];
const first = (css) => page.locator(css).first();
const dialogs = {
    schedule: () => [["session", first("#schedule-list [data-do=open]")]],
    clients: () => [["new client", first("[data-client-add]")], ["client", first("#clients-list [data-do=open]")]],
    store: () => [["sale", first("#store-list [data-do=sell]:not(:disabled)")]],
    finance: () => [["rates", first("[data-action=update-rates]")]],
    classes: () => [["class", first("#classes-create-button")]],
    testimonials: () => [["testimonial", first("#testimonials-list [data-do=edit]")], ["question", first("#testimonials-list [data-do=delete]")]],
    settings: () => [["setting", first("#settings-list [data-do=edit]")], ["setting details", first("#settings-list [data-do=view]")]],
    packages: () => [["record", first("[data-do=view]")], ["record form", first("[data-do=edit]")]],
};

for (const [width, height, size] of [[1440, 900, "desktop"], [375, 800, "phone"]]) {
    await page.setViewportSize({ width, height });
    for (const theme of ["light", "dark"]) {
        await page.evaluate((value) => localStorage.setItem("operations-theme", value), theme);
        for (const screen of [...screens, "packages"]) {
            await page.goto(`${BASE}/admin/operations#${screen}`);
            await page.reload();
            await settled();
            if (await page.evaluate(() => document.documentElement.lang) !== locale) check(false, `${size} ${screen}: is in ${locale}`);
            if (theme === "light") {
                await isClean(`${size} ${screen}`);
                check((await overflow()) === 0, `${size} ${screen}: nothing sticks out`);
            }
            // Amounts read "12.00 USD" from the left in both languages.
            const turned = await page.evaluate(() => [...document.querySelectorAll("dd, bdi, .badge")].flatMap((el) => [...el.childNodes].filter((node) => node.nodeType === 3 && /\d [A-Z]{3}\W*$/.test(node.data)).filter((node) => {
                const at = (from, to) => { const range = document.createRange(); range.setStart(node, from); range.setEnd(node, to); return range.getBoundingClientRect(); };
                const [digit, code] = [node.data.search(/\d/), node.data.search(/[A-Z]{3}/)];
                const [first, last] = [at(digit, digit + 1), at(code, code + 1)];
                return first.width && first.top === last.top && first.left > last.left;
            }).map((node) => node.data)));
            if (turned.length) check(false, `${size} ${screen}: amounts are turned around ${turned.slice(0, 3).join(" | ")}`);
            await shot(`${size}-${locale}-${theme}-${screen}`);
            if (theme === "light") for (const [what, opener] of dialogs[screen]?.() ?? []) {
                if (what === "rates" && size === "phone") continue; // In the menu, which is folded there.
                // A button that is not there is a failure: skipped in silence, a dialog would never be checked.
                if (await opener.waitFor().then(() => true, () => false)) await dialog(`${what} ${size}`, opener);
                else check(false, `${what} ${size}: its button is on the page`);
            }
        }
    }
}
await finish();
