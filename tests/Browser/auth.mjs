// Started by run.sh. Signing in and out, the way to the scheduler, the bell and the account page, on a phone and a desktop.
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

const { BASE, BUILD, PLAYWRIGHT_DIR, CHROME, SHOTS } = process.env;
const { chromium } = createRequire(path.resolve(PLAYWRIGHT_DIR) + "/")("playwright-core");

const browser = await chromium.launch({ executablePath: CHROME, headless: true });
const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
const page = await context.newPage();
page.setDefaultTimeout(20_000);
const pageErrors = [];
page.on("pageerror", (error) => pageErrors.push(error.message));

const css = fs.readFileSync(path.join(BUILD, "assets", fs.readdirSync(path.join(BUILD, "assets")).find((f) => /^operations-.*\.css$/.test(f))));
await context.route("**/build/assets/operations-*.css", (route) => route.fulfill({ contentType: "text/css", body: css }));

let failed = 0;
const check = (condition, text) => {
    if (!condition) failed++;
    console.log(`${condition ? "ok  " : "FAIL"} ${text}`);
};
const shot = async (name) => SHOTS && page.screenshot({ path: path.join(SHOTS, `auth-${name}.png`) });
const fits = () => page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth);
const size = (width) => page.setViewportSize({ width, height: width < 500 ? 800 : 900 });
const signIn = async (password) => {
    await page.fill("#email", "browser@example.test");
    await page.fill("#password", password);
    await Promise.all([page.waitForEvent("load"), page.click("#login-form [type=submit]")]);
};
const panel = () => page.waitForFunction(() => document.querySelector("#alerts-empty") && document.querySelectorAll("[data-tab]").length > 0);

// ─── The sign-in page, both languages ─────────────────────────────────
await page.goto(`${BASE}/admin/operations`);
check(page.url().endsWith("/admin/login"), "a visitor is sent to the sign-in page");
for (const locale of ["ar", "en"]) {
    await page.goto(`${BASE}/locale/${locale}`);
    for (const [width, label] of [[375, "phone"], [1440, "desktop"]]) {
        await size(width);
        await page.goto(`${BASE}/admin/login`);
        check(await fits(), `${locale}: the sign-in page fits a ${label}`);
        await shot(`login-${locale}-${label}`);
    }
}
await page.fill("#password", "abc");
await page.click("[data-password-toggle=password]");
check((await page.getAttribute("#password", "type")) === "text", "the password can be shown");
await page.click("[data-password-toggle=password]");
check((await page.getAttribute("#password", "type")) === "password", "and hidden again");
await page.click("#theme-toggle");
await page.waitForTimeout(400); // the colours fade
const light = await page.locator("nav summary, #theme-toggle").evaluateAll((all) => all.every((element) => {
    const canvas = document.createElement("canvas").getContext("2d");
    canvas.fillStyle = getComputedStyle(element).color;
    canvas.fillRect(0, 0, 1, 1);
    return canvas.getImageData(0, 0, 1, 1).data[0] > 150;
}));
check(light, "the header is readable in the dark theme");
await shot("login-dark");
await page.click("#theme-toggle");

await signIn("wrong");
check(await page.locator("#email-error").isVisible(), "a wrong password is explained");
check((await page.inputValue("#email")) === "browser@example.test" && (await page.inputValue("#password")) === "", "the email stays, the password does not");
check((await page.evaluate(() => document.activeElement.id)) === "email", "the marked field has the focus");
await shot("login-error");
await signIn("password");
await panel();
check(new URL(page.url()).pathname === "/admin/operations", "signing in opens the page asked for");

// ─── Header, scheduler link and bell ──────────────────────────────────
await page.waitForFunction(() => !document.querySelector("#alerts-count").hidden);
check((await page.innerText("#alerts-count")) === "2", "the bell counts the unread alerts");
await page.click("#alerts-menu summary");
check((await page.locator("#alerts-list li").count()) === 2, "both alerts are listed");
check((await page.locator("#alerts-list b, #alerts-list img").count()) === 0 && (await page.innerText("#alerts-list")).includes("<b>"), "markup in an alert stays text");
await shot("bell-desktop");
await page.click("[data-alerts-read]");
await page.waitForFunction(() => document.querySelector("#alerts-count").hidden);
check(await page.locator("#alerts-menu").evaluate((menu) => menu.open), "marking as read keeps the bell open");
await page.locator("[data-alert-dismiss]").first().click();
await page.waitForFunction(() => document.querySelectorAll("#alerts-list li").length === 1);
check(true, "one alert can be removed");
await page.keyboard.press("Escape");
check(!(await page.locator("#alerts-menu").evaluate((menu) => menu.open)), "Esc closes the bell");
await page.click("#alerts-menu summary");
// Its request must be over before the language changes below: it would write the old one back into the session.
await Promise.all([page.waitForResponse((response) => response.url().includes("/clients?")), page.click("[data-tab=clients]")]);
check(!(await page.locator("#alerts-menu").evaluate((menu) => menu.open)), "a click elsewhere closes it too");

for (const locale of ["ar", "en"]) {
    await page.goto(`${BASE}/locale/${locale}`);
    for (const [width, label] of [[320, "small phone"], [375, "phone"], [400, "large phone"], [768, "tablet"], [1440, "desktop"]]) {
        await size(width);
        await page.goto(`${BASE}/admin/operations#overview`);
        await page.reload();
        await page.waitForSelector("#overview-body dl");
        check((await page.getAttribute("html", "dir")) === (locale === "ar" ? "rtl" : "ltr"), `${locale}: the panel is in that language on a ${label}`);
        const header = await page.locator("body > nav").evaluate((nav) => nav.scrollWidth <= nav.clientWidth);
        check(header, `${locale}: the header fits a ${label}`);
        await page.click("#alerts-menu summary");
        await page.waitForSelector("#alerts-list li");
        const box = await page.locator("#alerts-menu > div").boundingBox();
        check(box.width >= 280 && box.x >= 0 && box.x + box.width <= width, `${locale}: the bell fits a ${label}`);
        await shot(`panel-${locale}-${label}`);
    }
}
await page.keyboard.press("Escape");
await page.click("#nav-panel a[href$='/admin/scheduler']");
await page.waitForURL("**/admin/scheduler**");
check(true, "the menu leads to the scheduler");
await shot("scheduler");
await page.click("header a[href$='/admin/operations']");
await page.waitForURL("**/admin/operations**");
check(true, "and the scheduler leads back");

// ─── Own account, signing out ─────────────────────────────────────────
await page.locator("details[data-header-menu] summary").last().click();
await shot("account-menu");
await page.click("a[href$='/admin/profile']");
await page.waitForSelector("#profile-form");
for (const [width, label] of [[320, "small phone"], [375, "phone"], [1440, "desktop"]]) {
    await size(width);
    await page.reload();
    check(await fits(), `the account page fits a ${label}`);
    await shot(`profile-${label}`);
}
await page.fill("#email", "changed@example.test");
await Promise.all([page.waitForEvent("load"), page.click("#profile-form [type=submit]")]);
check(await page.locator("#current_password-error").isVisible(), "a new email asks for the current password");
await page.fill("#email", "browser@example.test");
await page.fill("#fullname", "Browser Renamed");
await Promise.all([page.waitForEvent("load"), page.click("#profile-form [type=submit]")]);
check(await page.locator("p[role=status]", { hasText: "updated" }).isVisible(), "a new name is saved");
await page.fill("#fullname", "Browser Admin"); // the next scripts look for it
await Promise.all([page.waitForEvent("load"), page.click("#profile-form [type=submit]")]);
await page.locator("details[data-header-menu] summary").last().click();
await Promise.all([page.waitForEvent("load"), page.click("form[action$='/admin/logout'] button")]);
check(page.url().endsWith("/admin/login"), "signing out leads to the sign-in page");
await page.goto(`${BASE}/admin/scheduler`);
check(page.url().endsWith("/admin/login"), "and closes both panels");
check(pageErrors.length === 0, `no script errors ${pageErrors.join(" | ")}`);

await browser.close();
process.exit(failed ? 1 : 0);
