// Started by run.sh. A class page: sessions and photos really can be managed from it, and toasts stay text.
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
const shot = async (name) => SHOTS && page.screenshot({ path: path.join(SHOTS, `classes-${name}.png`), fullPage: true });
const reloaded = (action) => Promise.all([page.waitForEvent("load"), action()]);
const rows = page.locator("#class-detail tbody tr");
const photos = page.locator("#class-detail ul img");

await page.goto(`${BASE}/admin/login`);
await page.fill("input[type=email]", "main@example.test");
await page.fill("input[type=password]", "password");
await page.click("button[type=submit]");
await page.waitForURL((url) => !url.pathname.includes("login"));

// ─── From the list to the class page ──────────────────────────────────
await page.goto(`${BASE}/locale/en`);
await page.goto(`${BASE}/admin/operations#classes`);
const row = page.locator("#classes-table-body tr", { hasText: "Reformer Foundations" });
await row.locator("summary").click();
await row.getByRole("link", { name: "View" }).click();
await page.waitForSelector("#class-detail");
const before = await rows.count();

// ─── Sessions: add, change, delete ────────────────────────────────────
await page.click("[data-session-add]");
await page.waitForSelector("#modal-container form");
await shot("session-form");
await reloaded(() => page.click("#modal-container [type=submit]"));
check((await rows.count()) === before + 1, "a session can be added");

await page.locator("[data-session-edit]").first().click();
await page.fill("#modal-container [name=total_spots]", "7");
await page.selectOption("#modal-container [name=status]", "completed");
await reloaded(() => page.click("#modal-container [type=submit]"));
const edited = page.locator("#class-detail tbody tr", { hasText: "Completed" });
check((await edited.count()) === 1 && (await edited.innerText()).includes("7"), "a session can be changed, to any status");

await edited.locator("[data-session-edit]").click();
check((await page.inputValue("#modal-container [name=status]")) === "completed", "the form keeps the stored status");
await page.evaluate(() => OperationsUI.closeModal());
await page.waitForSelector("#modal", { state: "hidden" });

await edited.locator("[data-session-delete]").click();
await reloaded(() => page.click("dialog:has(#confirm-title) [type=submit]"));
check((await rows.count()) === before, "a session can be deleted");

// ─── Photos: add two, choose the main one, delete ─────────────────────
const png = Buffer.from("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhWmMIQAAAABJRU5ErkJggg==", "base64");
for (const name of ["one.png", "two.png"]) {
    await reloaded(() => page.setInputFiles("[data-image-upload]", { name, mimeType: "image/png", buffer: png }));
}
check((await photos.count()) === 2, "two photos can be added");
await reloaded(() => page.click("[data-image-primary]"));
check((await page.locator("[data-image-primary]").count()) === 1, "another photo can be made the main one");
await page.locator("[data-image-delete]").first().click();
await reloaded(() => page.click("dialog:has(#confirm-title) [type=submit]"));
check((await photos.count()) === 1, "a photo can be deleted");

// ─── Phones, Arabic ───────────────────────────────────────────────────
await page.setViewportSize({ width: 390, height: 844 });
await page.goto(`${BASE}/locale/ar`);
await page.goBack();
await page.reload();
await page.waitForSelector("#class-detail");
check((await page.getAttribute("html", "dir")) === "rtl", "the class page is right to left in Arabic");
check(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), "it fits a phone");
await shot("ar-phone");

// ─── Messages are text ────────────────────────────────────────────────
await page.evaluate(() => OperationsUI.toast('<img src="x" onerror="window.injected = 1">', "error"));
await page.waitForTimeout(300);
check(await page.evaluate(() => !window.injected && !document.querySelector("#toast-container img")), "a message is never read as markup");

check(pageErrors.length === 0, `no script errors ${pageErrors.join(" | ")}`);
await browser.close();
console.log(failed ? `${failed} failed` : "classes: all passed");
process.exit(failed ? 1 : 0);
