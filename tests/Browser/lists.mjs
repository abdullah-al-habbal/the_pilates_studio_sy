// Started by run.sh. Lists are searched, filtered and paged by the server; pickers, dialogs and the menu work by keyboard.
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
const shot = async (name) => SHOTS && page.screenshot({ path: path.join(SHOTS, `lists-${name}.png`), fullPage: true });
await page.goto(`${BASE}/admin/login`);
await page.fill("input[type=email]", "main@example.test");
await page.fill("input[type=password]", "password");
await page.click("button[type=submit]");
await page.waitForURL((url) => !url.pathname.includes("login"));


const requests = [];
page.on("request", (request) => {
    const url = new URL(request.url());
    if (request.resourceType() === "fetch") requests.push(url.pathname + decodeURIComponent(url.search.replaceAll("+", " ")));
});
const last = () => requests.at(-1) ?? "";
const settled = async () => {
    await page.waitForTimeout(450); // Longer than the pause before a search is sent.
    await page.waitForLoadState("networkidle");
};
const open = async (tab, locale = "en") => {
    await page.goto(`${BASE}/locale/${locale}`);
    await page.goto(`${BASE}/admin/operations#${tab}`);
    await settled();
};
const focusInside = (selector) => page.evaluate((css) => document.querySelector(css).contains(document.activeElement), selector);

// ─── Clients: search, pages, page size, ranking ───────────────────────
await open("clients");
const clients = page.locator("#client-table-body tr");
await page.selectOption("#client-pagination [data-page-size]", "10");
await settled();
check((await clients.count()) === 10 && last().includes("per_page=10"), "the server sends as many clients as chosen");
const first = await clients.first().innerText();
await page.click("#client-pagination [data-way=next]");
await settled();
check(last().includes("page=2") && (await clients.first().innerText()) !== first, "the next page comes from the server");
check(await focusInside("#client-pagination"), "the keyboard stays on the pages");
await page.fill("#client-search", "Paged Client GGGG");
await settled();
check((await clients.count()) === 1 && last().includes("search=Paged Client GGGG&page=1"), "a search starts at the first page");
await page.fill("#client-search", "onerror");
await settled();
check((await clients.count()) === 1 && await page.evaluate(() => !window.injected && !document.querySelector("#client-table-body img")), "a client's name is never read as markup");
await page.fill("#client-search", "");
await page.click("[data-filter=most_attended]");
await settled();
check(last().includes("filter=most_attended") && (await page.getAttribute("[data-filter=most_attended]", "aria-pressed")) === "true", "a ranking is asked from the server");

// ─── The shared dialog ────────────────────────────────────────────────
await page.fill("#client-search", "Nour Alexandra");
await settled();
await clients.first().locator("button").click();
await page.waitForSelector("#modal-container h2");
check(await focusInside("#modal"), "the keyboard moves into the dialog");
await page.click("#modal-container [onclick*=handleFreeze]");
check(await page.evaluate(() => document.activeElement.matches("[data-confirm-no]")), "a question starts on the safe answer");
await page.keyboard.press("Escape");
await page.waitForSelector("#confirm-title", { state: "detached" });
check((await page.locator("#modal").isVisible()) && (await page.locator("#confirm-title").count()) === 0, "Esc closes the question only");
await page.keyboard.press("Escape");
await page.waitForSelector("#modal", { state: "hidden" });
check(await focusInside("#client-table-body"), "the keyboard returns to where it was");

// ─── Store: a sale with the client picker, by keyboard ────────────────
await open("store");
await page.fill("#store-search", "Grip");
await settled();
check((await page.locator("#store-grid article").count()) === 1 && last().includes("store/items?search=Grip"), "items are searched by the server");
await page.locator("#store-grid button").click();
await page.locator("#sale-customer-search").pressSequentially("Paged Client LLLL");
await settled();
await page.keyboard.press("ArrowDown");
await page.keyboard.press("Enter");
check((await page.inputValue("#sale-customer-search")) === "Paged Client LLLL" && Number(await page.inputValue("#sale-customer-id")) > 0, "a client is chosen with the arrow keys");
await page.keyboard.press("ArrowDown");
await settled();
await page.keyboard.press("Escape");
check(await page.locator("#modal").isVisible(), "Esc in the picker closes the picker only");
await shot("sale");

// ─── Folded filters, a filter chosen from the server, a link with a filter ─
await open("booking-sessions");
check(!(await page.locator("#records-filters").isVisible()), "the less used filters are folded");
await page.click("[data-filters-toggle]");
const picker = page.locator("#records-filters [role=combobox]").first();
await picker.click();
await page.locator("#records-filters [role=option]").first().click();
await settled();
check(/filters\[class\]=\d+/.test(last()) && (await page.innerText("[data-filters-toggle]")).includes("1"), "a chosen filter is sent and counted");
await page.click("[data-filters-reset]");
await settled();
check(!last().includes("filters[class]") && (await picker.inputValue()) === "", "resetting clears it");
await open("booking-sessions/class=1");
check((await page.locator("#records-filters [role=combobox]").first().inputValue()).includes("Reformer"), "a link's filter shows its name");

// ─── Menu ─────────────────────────────────────────────────────────────
await page.click("#nav-width");
await page.click("[data-nav-section=people] h2 button");
await page.reload();
await settled();
check((await page.locator("#nav-panel").evaluate((el) => el.offsetWidth)) < 90, "a narrow menu stays narrow");
check(!(await page.locator("[data-tab=users]").isVisible()), "a folded section stays folded");
await open("users");
check((await page.locator("[data-tab=users]").isVisible()) && (await page.getAttribute("[data-tab=users]", "aria-current")) === "page", "opening its page unfolds and marks it");
await shot("menu");

// ─── Phones, Arabic ───────────────────────────────────────────────────
await page.setViewportSize({ width: 375, height: 800 });
for (const tab of ["clients", "store", "classes", "approvals", "finance", "notifications"]) {
    await open(tab, "ar");
    check(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), `ar ${tab}: fits a phone`);
    await shot(`ar-phone-${tab}`);
}
await open("classes", "ar");
await page.locator("#classes-table-body summary").first().click();
check(await page.locator("#classes-table-body details[open] > div").evaluate((el) => {
    const box = el.getBoundingClientRect();
    return box.left >= 0 && box.right <= innerWidth;
}), "the menu of a class opens on the screen");

check(pageErrors.length === 0, `no script errors ${pageErrors.join(" | ")}`);
await browser.close();
console.log(failed ? `${failed} failed` : "lists: all passed");
process.exit(failed ? 1 : 0);
