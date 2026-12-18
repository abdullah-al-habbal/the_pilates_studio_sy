// Started by run.sh. Each check() is one behaviour an admin can see; the exit code is 1 if any fails.
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

const { BASE, BUILD, STORAGE, PLAYWRIGHT_DIR, CHROME, SHOTS } = process.env;
const { chromium } = createRequire(path.resolve(PLAYWRIGHT_DIR) + "/")("playwright-core");

const browser = await chromium.launch({ executablePath: CHROME, headless: true });
const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
const page = await context.newPage();
page.setDefaultTimeout(10_000);

const pageErrors = [];
page.on("pageerror", (error) => pageErrors.push(error.message));

// The CSS of this working tree and the pictures of the temporary storage, instead of the project's own.
const css = fs.readFileSync(path.join(BUILD, "assets", fs.readdirSync(path.join(BUILD, "assets")).find((f) => /^operations-.*\.css$/.test(f))));
await context.route("**/build/assets/operations-*.css", (route) => route.fulfill({ contentType: "text/css", body: css }));
await context.route("**/storage/**", (route) => {
    const file = path.join(STORAGE, decodeURIComponent(new URL(route.request().url()).pathname.replace("/storage/", "")));
    return fs.existsSync(file) ? route.fulfill({ body: fs.readFileSync(file) }) : route.fulfill({ status: 404 });
});

let failed = 0;
let passed = 0;
const check = (condition, text) => {
    condition ? passed++ : failed++;
    console.log(`${condition ? "ok  " : "FAIL"} ${text}`);
};
const shot = async (name) => SHOTS && page.screenshot({ path: path.join(SHOTS, `${name}.png`) });
const section = (name) => console.log(`\n# ${name}`);

const D = "#settings-dialog";
const login = async (tab) => {
    await tab.goto(`${BASE}/admin/login`);
    await tab.fill("input[type=email]", "browser@example.test");
    await tab.fill("input[type=password]", "password");
    await tab.click("button[type=submit]");
    await tab.waitForURL((url) => !url.pathname.includes("login"));
};
const open = async (locale) => {
    await page.goto(`${BASE}/locale/${locale}`);
    await page.goto(`${BASE}/admin/operations#settings`);
    await page.waitForSelector("[data-setting-edit]");
};
const idle = () => page.waitForFunction(() => document.querySelector("#settings-list") && !document.querySelector("#settings-list[aria-busy]"));
const group = async (name) => {
    await page.click(`[data-settings-group=${name}]`);
    await page.waitForSelector(`[data-settings-group=${name}][aria-current]`);
    await idle();
};
const row = (name) => page.locator("#settings-list li", { has: page.locator("[data-setting-view]", { hasText: new RegExp(`^\\s*${name.replace(/[()]/g, "\\$&")}\\s*$`) }) });
const edit = async (name) => {
    await row(name).locator("[data-setting-edit]").click();
    await page.waitForSelector(`${D} form`);
};
const save = () => page.click(`${D} [type=submit]`);
const closed = () => page.waitForFunction((d) => !document.querySelector(d)?.open, D);
const isOpen = () => page.locator(D).evaluate((el) => el.open);
const focusedOn = () => page.evaluate(() => {
    const el = document.activeElement;
    return el === document.body ? "body" : Object.keys(el.dataset)[0] + ":" + (el.closest("li")?.querySelector("[data-setting-view]")?.textContent.trim() ?? "");
});
// The browser reports `close` a moment after the dialog is gone; the focus moves then.
const focusReturnsTo = async (expected) => {
    for (let i = 0; i < 20 && (await focusedOn()) !== expected; i++) await page.waitForTimeout(50);
    return (await focusedOn()) === expected;
};
const api = (method, ...args) => page.evaluate(([m, a]) => OperationsAPI[m](...a), [method, args]);
const find = async (groupName, key) => (await api("getSettings", { group: groupName })).data.find((item) => item.key === key);
const listText = () => page.innerText("#settings-list");
const announced = async (region, text) => {
    try {
        await page.waitForFunction(([r, x]) => document.getElementById(r).textContent.includes(x), [region, text], { timeout: 3000 });
        return true;
    } catch { return false; }
};

await login(page);
await open("en");

section("List");
let all = "";
for (const name of ["studio", "website", "branding", "social", "bookings", "system"]) {
    await group(name);
    all += await listText();
    await shot(`list-${name}`);
}
check(!/\{"|\btrue\b|\bfalse\b|_[a-z]+_|app-settings\//.test(all), "no stored JSON, true/false, keys or paths are shown");
check(all.includes("Not in use"), "a setting without an effect says so");
check(all.includes("Mobile App Maintenance Notice"), "maintenance is described as a mobile app notice");
check((await page.innerText("#settings-missing")) === "", "no warning about missing settings");

section("Search and IME (B1)");
const requests = [];
page.on("request", (r) => /operations\/settings\?search/.test(r.url()) && requests.push(new URL(r.url()).searchParams.get("search")));
await page.locator("#settings-search").pressSequentially("logo", { delay: 40 });
await page.waitForTimeout(700);
check(requests.join() === "logo", `normal typing sends one request: ${requests}`);
await page.fill("#settings-search", "");
await page.waitForTimeout(700);
requests.length = 0;
const cdp = await context.newCDPSession(page);
await page.focus("#settings-search");
for (const text of ["ش", "شع", "شعا", "شعار"]) {
    await cdp.send("Input.imeSetComposition", { text, selectionStart: text.length, selectionEnd: text.length });
    await page.waitForTimeout(400);
}
check(requests.length === 0, "nothing is sent while a word is being composed");
await cdp.send("Input.insertText", { text: "شعار" });
await page.waitForTimeout(800);
await idle();
check(requests.join() === "شعار", `one request when the word is committed: ${requests}`);
check((await listText()).includes("Studio Logo"), "the composed word finds the setting");
await page.fill("#settings-search", "email");
await page.waitForTimeout(700);
await idle();
check((await listText()).includes("Contact Email") && !(await listText()).includes("Studio Logo"), "ordinary search still works");

section("Focus returns to the button that opened the dialog (E1)");
await group("studio");
const back = "settingEdit:Contact Email";
await edit("Contact Email");
await page.keyboard.press("Escape");
await closed();
check(await focusReturnsTo(back), "Escape");
await edit("Contact Email");
await page.click(`${D} [aria-label=Close]`);
await closed();
check(await focusReturnsTo(back), "close button");
await edit("Contact Email");
await page.click(`${D} form [data-setting-close]`);
await closed();
check(await focusReturnsTo(back), "Cancel");
await edit("Contact Email");
await page.fill(`${D} [name=value]`, "x@example.com");
await page.keyboard.press("Escape");
check((await isOpen()) && (await page.evaluate(() => "settingDiscard" in document.activeElement.dataset)), "Escape with a change asks first");
await shot("unsaved");
await page.keyboard.press("Enter");
await closed();
check(await focusReturnsTo(back), "discard");
await edit("Contact Email");
await page.fill(`${D} [name=value]`, "new@example.com");
await save();
await closed();
check(await focusReturnsTo(back), "successful save");
await row("Contact Email").locator("[data-setting-view]").click();
await page.waitForSelector("[data-setting-start-edit]");
await page.keyboard.press("Escape");
await closed();
check(await focusReturnsTo("settingView:Contact Email"), "details");

section("Announcements (E3)");
check(await page.evaluate(() => document.getElementById("announce-polite").getAttribute("aria-live") === "polite" && document.getElementById("announce-assertive").getAttribute("aria-live") === "assertive"), "one polite and one assertive region");
await edit("Contact Email");
await page.fill(`${D} [name=value]`, "again@example.com");
await save();
await closed();
check(await announced("announce-polite", "saved"), "a save is announced politely");
check((await page.evaluate(() => document.getElementById("announce-assertive").textContent)) === "", "and not interrupted by a second announcement");
await page.evaluate(() => OperationsUI.toast("Broken", "error"));
check(await announced("announce-assertive", "Broken"), "an error toast of any tab is announced at once");
await edit("Contact Email");
await page.fill(`${D} [name=value]`, "nobody");
await save();
await page.waitForSelector(`${D} [name=value][aria-invalid=true]`);
check((await page.innerText(`${D}-alert`)).length > 0 && (await page.getAttribute(`${D}-alert`, "role")) === "alert", "a validation error is an alert inside the dialog");
check(await page.evaluate((d) => document.activeElement.name === "value" && document.querySelector(d + "-error-value").textContent !== "", D), "the field with the error has the focus and its message");
await page.keyboard.press("Escape");
await page.click("[data-setting-discard]");
await closed();

section("Only changed fields are sent (B2)");
let body = null;
page.on("request", (r) => r.method() === "PUT" && (body = r.postDataJSON()));
await group("branding");
await edit("Main Color");
await page.click(`${D} [data-help-text] summary`);
await page.fill(`${D} [name="description.en"]`, "Buttons and links");
await save();
await closed();
check(!("value" in body) && Object.keys(body.description).join() === "en" && Object.keys(body.versions).join() === "description_en", `help text only: ${JSON.stringify(Object.keys(body))}`);
await edit("Main Color");
await page.locator(`${D} [data-color-picker]`).evaluate((el) => { el.value = "#336699"; el.dispatchEvent(new Event("input", { bubbles: true })); });
check((await page.inputValue(`${D} [name=value]`)) === "#336699", "the picker fills in the color code");
await page.fill(`${D} [name=value]`, "#abc");
await save();
await closed();
check((await listText()).includes("#AABBCC") && !("description" in body), "a short color is saved as six digits");

section("Invalid stored values");
await page.route("**/operations/settings/*", async (route) => {
    if (route.request().method() !== "GET") return route.continue();
    const response = await route.fetch();
    const json = await response.json();
    Object.assign(json.data, { value: null, invalid_value: "not a color" });
    return route.fulfill({ response, json });
});
await edit("Main Color");
check((await page.innerText(D)).includes("not valid: not a color"), "an unreadable color is named, not shown as black");
check((await page.inputValue(`${D} [name=value]`)) === "", "and its field is empty");
await shot("invalid");
await page.click(`${D} [data-help-text] summary`);
await page.fill(`${D} [name="description.en"]`, "Still only help text");
await save();
await closed();
check(!("value" in body), "editing its help text does not send a color");
await edit("Main Color");
await page.locator(`${D} [data-color-picker]`).evaluate((el) => { el.value = "#000000"; el.dispatchEvent(new Event("input", { bubbles: true })); });
await save();
await closed();
check(body.value === "#000000", "black can be chosen to replace it");
await page.unroute("**/operations/settings/*");

section("Conflicts (C3)");
await group("bookings");
await edit("Required Travel Time Before Class");
let other = await find("bookings", "waitlist_travel_buffer_minutes");
await api("updateSetting", other.id, { versions: other.versions, value: 75 });
await page.fill(`${D} [name=value]`, "90");
await save();
await page.waitForSelector("[data-setting-use-theirs]");
const conflict = await page.innerText(`${D}-alert`);
check(conflict.includes("Value") && conflict.includes("75 minutes"), `the field and its new value are named: ${conflict.replace(/\s+/g, " ")}`);
check((await page.inputValue(`${D} [name=value]`)) === "90", "what was typed is kept");
await shot("conflict");
await page.click("[data-setting-use-theirs]");
check((await page.inputValue(`${D} [name=value]`)) === "75", "their version can be loaded");
await page.fill(`${D} [name=value]`, "80");
await save();
await closed();
check((await row("Required Travel Time Before Class").innerText()).includes("80 minutes"), "and then changed and saved");
await edit("Required Travel Time Before Class");
other = await find("bookings", "waitlist_travel_buffer_minutes");
await api("updateSetting", other.id, { versions: other.versions, value: 100 });
await page.click(`${D} [data-help-text] summary`);
await page.fill(`${D} [name="description.en"]`, "My help text");
await save();
await closed();
check((await row("Required Travel Time Before Class").innerText()).includes("100 minutes"), "editing another field is no conflict and keeps their value");
await edit("Required Travel Time Before Class");
other = await find("bookings", "waitlist_travel_buffer_minutes");
await api("updateSetting", other.id, { versions: other.versions, value: 110 });
await page.fill(`${D} [name=value]`, "120");
await save();
await page.waitForSelector("[data-setting-use-theirs]");
await save();
await closed();
check((await row("Required Travel Time Before Class").innerText()).includes("120 minutes"), "saving a second time replaces it knowingly");

const start = await find("bookings", "waitlist_max_active_per_user");
const parallel = await page.evaluate(([id, versions]) => Promise.all([11, 12, 13, 14, 15, 16].map((value) =>
    OperationsAPI.updateSetting(id, { versions, value }).then(() => value, (error) => error.status))), [start.id, start.versions]);
const winners = parallel.filter((result) => result < 100);
const ended = (await find("bookings", "waitlist_max_active_per_user")).value;
check(winners.length === 1 && winners[0] === ended && parallel.filter((result) => result === 409).length === 5, `six saves at once: one wins, five conflicts (${parallel})`);
const changes = (await api("getSettingHistory", start.id)).data.length;
check(changes === 1, "and one history entry");

section("History (D1)");
await row("Required Travel Time Before Class").locator("[data-setting-view]").click();
await page.click(`${D} [data-setting-history] summary`);
await page.waitForSelector(`${D} [data-setting-history] li`);
const history = await page.innerText(`${D} [data-setting-history]`);
check(history.includes("Browser Admin") && history.includes("110") && history.includes("120"), "who, before and after");
await shot("history");
await page.click("[data-setting-history-more]");
await page.waitForFunction((d) => document.querySelectorAll(`${d} [data-setting-history] li`).length > 5, D);
check(true, "older changes load on request");
await page.keyboard.press("Escape");
await closed();

section("Social links can be cleared (B5)");
await group("social");
const social = (await page.locator("[data-setting-view]").first().innerText()).trim();
await edit(social);
await page.fill(`${D} [name=value]`, "");
await save();
await closed();
check((await row(social).innerText()).includes("Not set"), "an empty link is saved");

section("Images");
await group("studio");
await edit("Studio Logo");
check(/up to [0-9.]+ MB/.test(await page.innerText(D)), `the real limit is shown: ${(await page.innerText(D)).match(/up to [0-9.]+ MB/)}`);
const limit = (await find("studio", "site_logo")).max_bytes;
await page.setInputFiles(`${D} [name=image]`, { name: "big.png", mimeType: "image/png", buffer: Buffer.alloc(limit + 1) });
check(/larger than [0-9.]+ MB/.test(await page.innerText(D)), "a file over it is refused with the same number");
await page.setInputFiles(`${D} [name=image]`, { name: "a.svg", mimeType: "image/svg+xml", buffer: Buffer.from("<svg/>") });
check((await page.innerText(`${D}-error-image`)).includes("JPG"), "SVG is refused");
const png = Buffer.from("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==", "base64");
await page.setInputFiles(`${D} [name=image]`, { name: "a.png", mimeType: "image/png", buffer: png });
await save();
await closed();
await page.waitForFunction(() => [...document.querySelectorAll("#settings-list img")].some((img) => img.naturalWidth === 1));
check(true, "a valid picture replaces the logo");

section("Leaving the tab with an open dialog (E2)");
await page.evaluate(() => { document.querySelector('[data-tab="classes"]').click(); setTimeout(() => document.querySelector('[data-tab="settings"]').click(), 5); });
await page.waitForTimeout(1000);
check((await page.evaluate(() => location.hash)) === "#settings", "a quick switch through Classes keeps the address right");
await page.click('[data-tab="classes"]');
await page.waitForSelector("#classes-search");
await page.click('[data-tab="settings"]');
await page.waitForSelector("[data-setting-edit]");
await edit("Contact Email");
await page.goBack();
await closed();
await page.waitForSelector("#settings-list", { state: "detached" });
check((await page.evaluate(() => location.hash)) === "#classes", "Back with nothing typed closes the dialog and changes the tab");
await page.goForward();
await page.waitForSelector("[data-setting-edit]");
await edit("Contact Email");
await page.fill(`${D} [name=value]`, "typed@example.com");
await page.goBack();
await page.locator("[data-setting-discard]").waitFor();
check((await page.evaluate(() => location.hash)) === "#settings" && (await isOpen()) && (await page.inputValue(`${D} [name=value]`)) === "typed@example.com", "Back with unsaved text stays and keeps it");
check(await page.locator("[data-setting-discard]").isVisible(), "and asks");
await page.click("[data-setting-discard]");
await page.waitForSelector("#settings-list", { state: "detached" });
check((await page.evaluate(() => location.hash)) === "#classes" && !(await isOpen()), "discarding continues to the other tab");
await page.evaluate(() => { location.hash = "settings"; });
await page.waitForSelector("[data-setting-edit]");
await edit("Contact Email");
await page.fill(`${D} [name=value]`, "typed@example.com");
await page.evaluate(() => { location.hash = "finance"; });
await page.locator("[data-setting-discard]").waitFor();
check((await isOpen()) && (await page.evaluate(() => location.hash)) === "#settings", "a changed address asks too");
await page.fill(`${D} [name=value]`, "kept@example.com");
await save();
await closed();
check((await page.evaluate(() => location.hash)) === "#settings" && (await listText()).includes("kept@example.com"), "typing again means staying, and saving works");
let asked = 0;
page.on("dialog", (dialog) => { asked++; dialog.accept(); });
await edit("Contact Email");
await page.fill(`${D} [name=value]`, "lost@example.com");
await page.reload();
check(asked === 1, "reloading with unsaved text asks");
await page.waitForSelector("[data-setting-edit]");
await page.reload();
check(asked === 1, "reloading without changes does not");
await page.waitForSelector("[data-setting-edit]");

section("Session and permission problems (B4)");
await edit("Contact Email");
await page.fill(`${D} [name=value]`, "after-login@example.com");
const cookies = await context.cookies();
await context.clearCookies();
await save();
await page.waitForFunction((d) => document.querySelector(`${d}-alert`)?.innerText.includes("signed out"), D);
check((await page.inputValue(`${D} [name=value]`)) === "after-login@example.com", "signed out: says so and keeps the text");
check((await page.getAttribute(`${D}-alert a`, "target")) === "_blank", "with a sign-in link in a new tab");
await shot("signed-out");
const second = await context.newPage();
await login(second);
await second.close();
await save();
await closed();
check((await listText()).includes("after-login@example.com"), "after signing in elsewhere the same form saves");
for (const [status, text] of [[419, "too old"], [403, "no longer allowed"], [500, "not saved"]]) {
    await page.route("**/operations/settings/*", (route) => route.request().method() === "PUT" ? route.fulfill({ status, json: { success: false, message: "x" } }) : route.continue());
    await edit("Contact Email");
    await page.fill(`${D} [name=value]`, `status${status}@example.com`);
    await save();
    await page.waitForFunction((d) => document.querySelector(`${d}-alert`)?.innerText.trim(), D);
    const alert = await page.innerText(`${D}-alert`);
    check(status === 500 ? !/too old|signed out|no longer/.test(alert) : alert.includes(text), `${status}: ${alert.trim()}`);
    await page.keyboard.press("Escape");
    await page.click("[data-setting-discard]");
    await closed();
    await page.unroute("**/operations/settings/*");
}

section("Arabic, small screens, dark mode");
await open("ar");
check((await page.evaluate(() => document.documentElement.dir)) === "rtl", "Arabic is right to left");
check((await listText()).includes("الأحد") || (await listText()).includes("الإثنين"), "opening hours use Arabic day names");
check(!/operations_ui\./.test(await page.innerText("body")), "no missing translations");
await shot("ar-list");
for (const [width, height] of [[390, 844], [820, 1100]]) {
    await page.setViewportSize({ width, height });
    for (const locale of ["ar", "en"]) {
        await open(locale);
        check(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${locale} ${width}px: no sideways scrolling`);
        await page.locator("#settings-list").evaluate((el) => el.scrollIntoView());
        await shot(`${locale}-${width}`);
        await group("branding");
        await page.locator("[data-setting-edit]").first().click();
        await page.waitForSelector(`${D} form`);
        check(await page.evaluate((d) => { const el = document.querySelector(d); return el.scrollWidth <= el.clientWidth; }, D), `${locale} ${width}px: the color form fits`);
        await shot(`${locale}-${width}-edit`);
        await page.keyboard.press("Escape");
        await closed();
    }
}
await page.setViewportSize({ width: 1440, height: 1000 });
await open("en");
await page.click("#theme-toggle");
await group("bookings");
await page.locator("[data-setting-edit]").nth(3).click();
await page.waitForSelector(`${D} form`);
await shot("dark");
await page.keyboard.press("Escape");
await closed();

section("Website (A1, A2)");
const name = await find("studio", "site_name");
await api("updateSetting", name.id, { versions: name.versions, value: { en: "Studio</script><script>window.injected = 1</script>" } });
const site = await context.newPage();
await site.goto(`${BASE}/`, { waitUntil: "domcontentloaded" });
check((await site.evaluate(() => window.injected)) === undefined, "a script typed in the studio name does not run");
check((await site.evaluate(() => JSON.parse(document.querySelector('script[type="application/ld+json"]').textContent).name)).includes("</script>"), "and search engines still read the exact name");
await site.evaluate(() => {
    const button = Object.assign(document.createElement("button"), { id: "try", textContent: "x" });
    button.dataset.deepLink = "my-app://sessions/7";
    document.body.prepend(button);
});
const opened = new Promise((resolve) => context.newCDPSession(site).then(async (session) => {
    await session.send("Page.enable");
    session.on("Page.frameRequestedNavigation", (event) => resolve(event.url));
    // Not a mouse click: the fixed page header covers this added button.
    await site.evaluate(() => document.getElementById("try").click());
}));
const link = await Promise.race([opened, new Promise((resolve) => setTimeout(() => resolve("nothing"), 3000))]);
check(link === "my-app://sessions/7", `the app button opens its link: ${link}`);
await site.close();

check(pageErrors.length === 0, `no JavaScript errors: ${pageErrors}`);
console.log(`\n${passed} passed, ${failed} failed`);
await browser.close();
process.exit(failed ? 1 : 0);
