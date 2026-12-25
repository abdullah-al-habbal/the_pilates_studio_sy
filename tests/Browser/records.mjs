// Started by run.sh. Instructors end to end, formatted text, the menu on a phone, overview, reports, a class page.
import { BASE, start } from "./harness.mjs";

const { page, check, shot, overflow, signIn, finish } = await start("records", { fullPage: (name) => !name.includes("dialog") });

const D = "#records-dialog";
const cards = page.locator("#records-list li");
const idle = () => page.waitForFunction(() => document.querySelector("#records-summary")?.textContent && !document.querySelector("#records-list[aria-busy]"));
const closed = () => page.waitForFunction((d) => !document.querySelector(d)?.open, D);

await signIn();

const open = async (locale, screen) => {
    await page.goto(`${BASE}/locale/${locale}`);
    await page.goto(`${BASE}/admin/operations#${screen}`);
    await page.reload();
    await idle();
};

// ─── Instructors, end to end ──────────────────────────────────────────
await open("en", "instructors");
check((await cards.count()) === 2, "both seeded instructors are listed");
await page.click("[data-do=add]");
await page.waitForSelector(`${D} form`);
await page.click(`${D} [type=submit]`);
check((await page.locator(`${D} [aria-invalid=true]`).count()) === 2, "both names are asked for at once");
await page.fill(`${D} [data-name="name.en"]`, "Nour");
await page.keyboard.press("Escape");
check(await page.locator(`${D} [data-discard]`).isVisible(), "Esc asks before losing typed text");
await page.fill(`${D} [data-name="name.ar"]`, "نور");
await page.click(`${D} [data-row-add]`);
await page.selectOption(`${D} [data-name="social_links.1000.platform"], ${D} [data-name="social_links.1001.platform"]`, "instagram");
await page.fill(`${D} [data-row] input[type=text]`, "https://instagram.com/nour");
await shot("dialog-form");
await page.click(`${D} [type=submit]`);
await closed();
await idle();
check((await page.locator("#records-list h3", { hasText: "Nour" }).count()) === 1, "the new one is listed");

const nour = page.locator("#records-list li", { hasText: "Nour" });
await nour.locator("[data-do=view]").click();
await page.waitForSelector(`${D} [data-record-action=delete]`);
check((await page.locator(D).innerText()).includes("instagram.com/nour"), "details show the link");
await shot("dialog-detail");
await page.click(`${D} [data-record-action=delete]`);
await page.click(`${D} [type=submit]`);
await closed();
await idle();
check((await cards.count()) === 2, "deleted ones leave the list");
await page.selectOption('[data-control=deleted]', "deleted");
await page.waitForFunction(() => document.querySelectorAll("#records-list li").length === 1);
await page.locator("[data-select-all]").check();
await page.click("[data-bulk=restore]");
await page.click(`${D} [type=submit]`);
await closed();
await page.waitForFunction(() => document.querySelectorAll("#records-list li").length === 0);
check(true, "restoring the selection empties the deleted list");
await page.fill("#records-search", "zzzz");

// ─── Website pages: formatted text ────────────────────────────────────
await open("en", "static-pages");
await page.locator("[data-do=edit]").first().click();
await page.waitForSelector(`${D} [contenteditable]`);
await page.locator(`${D} [contenteditable]`).first().click();
await page.keyboard.press("Control+A");
await page.keyboard.type("Our studio");
await page.keyboard.press("Control+A");
await page.locator(`${D} [data-command=bold]`).first().click();
await shot("dialog-richtext");
await page.click(`${D} [type=submit]`);
await closed();
await idle();
await page.locator("[data-do=view]").first().click();
await page.waitForSelector(`${D} .prose`);
check((await page.locator(`${D} .prose b, ${D} .prose strong`).first().innerText()).includes("Our studio"), "formatted text is saved");
await page.locator(`${D} [data-close]`).first().click();
await closed();

// ─── The menu on a phone ─────────────────
await page.setViewportSize({ width: 375, height: 800 });
await open("en", "instructors");
const menu = page.locator("#nav-toggle");
check(await menu.isVisible() && !(await page.locator("#nav-panel").isVisible()), "on a phone the menu is folded");
await menu.click();
await page.click('[data-tab="users"]');
await idle();
check(!(await page.locator("#nav-panel").isVisible()) && (await menu.innerText()).includes("Users"), "choosing a screen folds the menu and names it");
// ─── Overview, reports and classes ────────────────────────────────────
const ready = {
    overview: () => page.waitForSelector("#overview-body dl"),
    reports: () => page.waitForSelector("#report-body dl"),
    classes: () => page.waitForLoadState("networkidle"),
};
for (const [width, label] of [[375, "phone"], [1440, "desktop"]]) {
    await page.setViewportSize({ width, height: 900 });
    for (const locale of ["en", "ar"]) {
        for (const [tab, wait] of Object.entries(ready)) {
            await page.goto(`${BASE}/locale/${locale}`);
            await page.goto(`${BASE}/admin/operations#${tab}`);
            await page.reload();
            await wait();
            check((await overflow()) === 0, `${locale} ${tab}: fits a ${label}`);
            await shot(`${label}-${locale}-${tab}`);
        }
    }
}
await page.goto(`${BASE}/admin/operations#reports`);
await page.reload();
await ready.reports();
await page.locator("#report-filters label", { has: page.locator("[value=custom]") }).click();
await page.waitForFunction(() => !document.querySelector("#report-body dl"));
check(await page.locator("#report-filters [data-period=custom]").first().isVisible(), "a custom range asks for both ends");
await page.locator("#report-filters label", { has: page.locator("[value=yearly]") }).click();
await ready.reports();
check(true, "the yearly report loads");

// ─── A class page: capacity of upcoming sessions ─────────────────────
await page.setViewportSize({ width: 375, height: 900 });
await page.goto(`${BASE}/locale/en`);
await page.goto(`${BASE}/admin/operations/classes/1/view`);
await page.click("[data-do=capacity]");
await page.fill("#modal [name=capacity]", "7");
await page.fill("#modal [name=reason]", "Bigger room");
await shot("phone-class-capacity");
await Promise.all([page.waitForEvent("load"), page.click("#modal [type=submit]")]);
await page.click("[data-do=capacity]");
check((await page.locator("#modal [name=capacity]").inputValue()) === "7", "the new capacity is applied");

// ─── The account page and the scheduler still open ────────────────────
for (const url of ["/admin", "/admin/profile", "/admin/scheduler"]) {
    const response = await page.goto(`${BASE}${url}`);
    check(response.status() === 200, `${url} opens`);
    await page.waitForLoadState("networkidle");
    await shot(`page-${url.split("/").pop()}`);
}


await finish();
