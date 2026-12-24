// Started by run.sh. Every records screen opens, fits a phone and a desktop in both languages; Instructors end to end.
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

const { BASE, BUILD, STORAGE, PLAYWRIGHT_DIR, CHROME, SHOTS } = process.env;
const { chromium } = createRequire(path.resolve(PLAYWRIGHT_DIR) + "/")("playwright-core");

const browser = await chromium.launch({ executablePath: CHROME, headless: true });
const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
const page = await context.newPage();
page.setDefaultTimeout(20_000);
const pageErrors = [];
page.on("pageerror", (error) => pageErrors.push(error.message));

const css = fs.readFileSync(path.join(BUILD, "assets", fs.readdirSync(path.join(BUILD, "assets")).find((f) => /^operations-.*\.css$/.test(f))));
await context.route("**/build/assets/operations-*.css", (route) => route.fulfill({ contentType: "text/css", body: css }));
await context.route("**/storage/**", (route) => {
    const file = path.join(STORAGE, decodeURIComponent(new URL(route.request().url()).pathname.replace("/storage/", "")));
    return fs.existsSync(file) ? route.fulfill({ body: fs.readFileSync(file) }) : route.fulfill({ status: 404 });
});

let failed = 0;
const check = (condition, text) => {
    if (!condition) failed++;
    console.log(`${condition ? "ok  " : "FAIL"} ${text}`);
};
const shot = async (name) => SHOTS && page.screenshot({ path: path.join(SHOTS, `records-${name}.png`), fullPage: !name.includes("dialog") });

const D = "#records-dialog";
const cards = page.locator("#records-list li");
const idle = () => page.waitForFunction(() => document.querySelector("#records-summary")?.textContent && !document.querySelector("#records-list[aria-busy]"));
const closed = () => page.waitForFunction((d) => !document.querySelector(d)?.open, D);
const overflow = () => page.evaluate(() => {
    const box = (document.querySelector("dialog[open]") ?? document.querySelector("#tab-content-container"));
    const bounds = box.getBoundingClientRect();
    return [...box.querySelectorAll("*")].filter((el) => {
        const r = el.getBoundingClientRect();
        return !el.closest(".overflow-x-auto") && r.width > 1 && (r.right > bounds.right + 1 || r.left < bounds.left - 1);
    }).length;
});

await page.goto(`${BASE}/admin/login`);
await page.fill("input[type=email]", "main@example.test");
await page.fill("input[type=password]", "password");
await page.click("button[type=submit]");
await page.waitForURL((url) => !url.pathname.includes("login"));

const open = async (locale, screen) => {
    await page.goto(`${BASE}/locale/${locale}`);
    await page.goto(`${BASE}/admin/operations#${screen}`);
    await page.reload();
    await idle();
};

// ─── Instructors, end to end ──────────────────────────────────────────
await open("en", "instructors");
check((await cards.count()) === 2, "both seeded instructors are listed");
await page.click("[data-record-add]");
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
await nour.locator("[data-record-view]").click();
await page.waitForSelector(`${D} [data-record-action=delete]`);
check((await page.locator(D).innerText()).includes("instagram.com/nour"), "details show the link");
await shot("dialog-detail");
await page.click(`${D} [data-record-action=delete]`);
await page.click(`${D} [type=submit]`);
await closed();
await idle();
check((await cards.count()) === 2, "deleted ones leave the list");
await page.selectOption('[data-record-control="filter:deleted"]', "deleted");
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
await page.locator("[data-record-edit]").first().click();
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
await page.locator("[data-record-view]").first().click();
await page.waitForSelector(`${D} .ops-prose`);
check((await page.locator(`${D} .ops-prose b, ${D} .ops-prose strong`).first().innerText()).includes("Our studio"), "formatted text is saved");
await page.locator(`${D} [data-close]`).first().click();
await closed();

// ─── Every screen, both languages, phone and desktop ─────────────────
await page.setViewportSize({ width: 375, height: 800 });
await open("en", "instructors");
const menu = page.locator("#nav-toggle");
check(await menu.isVisible() && !(await page.locator("#nav-panel").isVisible()), "on a phone the menu is folded");
await menu.click();
await page.click('[data-tab="users"]');
await idle();
check(!(await page.locator("#nav-panel").isVisible()) && (await menu.innerText()).includes("Users"), "choosing a screen folds the menu and names it");
const screens = await page.locator("[data-tab][data-records]").evaluateAll((buttons) => buttons.map((button) => button.dataset.tab));
for (const locale of ["en", "ar"]) {
    for (const screen of screens) {
        await open(locale, screen);
        check((await overflow()) === 0, `${locale} ${screen}: the list fits a phone`);
        await shot(`phone-${locale}-${screen}`);
        if (await page.locator("[data-record-add]").count()) {
            await page.click("[data-record-add]");
            await page.waitForSelector(`${D} form`);
            check((await overflow()) === 0, `${locale} ${screen}: the form fits a phone`);
            await page.click(`${D} [data-close]`);
            await closed();
        }
        if (await page.locator("[data-record-view]").count()) {
            await page.locator("[data-record-view]").first().click();
            await page.waitForSelector(`${D} [data-close]`);
            check((await overflow()) === 0, `${locale} ${screen}: the details fit a phone`);
            await page.locator(`${D} [data-close]`).first().click();
            await closed();
        }
    }
}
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
check(await page.locator("#report-filters [name=from]").isVisible(), "a custom range asks for both ends");
await page.locator("#report-filters label", { has: page.locator("[value=yearly]") }).click();
await ready.reports();
check(true, "the yearly report loads");

// ─── A class page: capacity of upcoming sessions ─────────────────────
await page.setViewportSize({ width: 375, height: 900 });
await page.goto(`${BASE}/locale/en`);
await page.goto(`${BASE}/admin/operations/classes/1/view`);
await page.click("details:has(#class-capacity-form) summary");
await page.fill("#class-capacity-form [name=capacity]", "7");
await page.fill("#class-capacity-form [name=reason]", "Bigger room");
await shot("phone-class-capacity");
await Promise.all([page.waitForEvent("load"), page.click("#class-capacity-form [type=submit]")]);
check((await page.locator("#class-capacity-form [name=capacity]").inputValue()) === "7", "the new capacity is applied");

// ─── The account page and the scheduler still open ────────────────────
for (const url of ["/admin", "/admin/profile", "/admin/scheduler"]) {
    const response = await page.goto(`${BASE}${url}`);
    check(response.status() === 200, `${url} opens`);
    await page.waitForLoadState("networkidle");
    await shot(`page-${url.split("/").pop()}`);
}

await page.setViewportSize({ width: 1440, height: 1000 });
for (const screen of screens) {
    await open("ar", screen);
    check((await overflow()) === 0, `ar ${screen}: fits a desktop`);
    await shot(`desktop-ar-${screen}`);
}
check(pageErrors.length === 0, `no script errors ${pageErrors.join(" | ")}`);

await browser.close();
process.exit(failed ? 1 : 0);
