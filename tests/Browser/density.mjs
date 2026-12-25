// Started by run.sh. What is needed at once comes first; the rest waits in folds, and a long list is one press away.
import { BASE, start } from "./harness.mjs";

const HEIGHT = 900;
const { page, check, shot, overflow, signIn, finish } = await start("density", { height: HEIGHT, fullPage: (name) => name.startsWith("page") });
const M = "dialog[open]";
const settled = async () => {
    await page.waitForLoadState("networkidle");
    await page.waitForFunction(() => !document.querySelector("#tab-content-container [aria-busy=true], dialog[open] [role=status].empty"));
};
const open = async (address) => {
    await page.goto(`${BASE}/admin/operations#${address}`);
    await page.reload();
    await settled();
};
/** How many screens high the open dialog, or else the page, is. */
const screens = () => page.evaluate((height) => {
    const root = document.querySelector("dialog[open]") ?? document.querySelector("#tab-content-container");
    return Math.round(root.scrollHeight / height * 10) / 10;
}, HEIGHT);
const close = async () => {
    await page.keyboard.press("Escape");
    await page.waitForFunction(() => !document.querySelector("dialog[open]"));
};
const visible = (css) => page.locator(css).filter({ visible: true }).count();
const fold = (key) => page.locator(`[data-fold="${key}"] > summary`);

await signIn();

// ─── Every page, its details and its forms ────────────────────────────
await open("overview");
const tabs = await page.locator("[data-tab]").evaluateAll((all) => [...new Set(all.map((el) => el.dataset.tab))]);
for (const tab of tabs) {
    await open(tab);
    const high = await screens();
    // Twenty records under each other are a list, with search and pages; everything else is read at once.
    check(high <= (await page.locator("#records-list").count() ? 4 : 2.1), `${tab}: ${high} screens`);
    await shot(`page-${tab}`);
    for (const act of ["view", "open", "add", "edit"]) {
        // Only on the records screens "add" opens a dialog.
        const button = page.locator(`${act === "add" ? "#records-root" : "#tab-content-container"} [data-do=${act}]:not(:disabled)`).filter({ visible: true }).first();
        if (!await button.count()) continue;
        await button.click();
        await page.waitForSelector(M);
        await settled();
        const high = await screens();
        check(high <= 1.5, `${tab}, ${act}: ${high} screens`);
        await shot(`dialog-${tab}-${act}`);
        await close();
    }
}

// ─── A client of many years ───────────────────────────────────────────
await open("users/search=Regular");
await page.locator("[data-do=view]").first().click();
await page.waitForSelector(M);
check(await screens() <= 1 && await visible(`${M} table`) === 0, "the account of a client of many years fits the screen");
await shot("users-folded");
await fold("users.list-1").focus();
await page.keyboard.press("Enter");
await page.waitForURL(/folds=users\.list-1/);
check(await visible(`${M} tbody tr`) === 5, "the keyboard opens the bookings: the newest five");
check((await page.innerText(`${M} [data-fold="users.list-1"]`)).includes("See all 24"), "it says how many there are");
await shot("users-open");
await close();
await page.locator("[data-do=view]").first().click();
await page.waitForSelector(M);
check(await visible(`${M} tbody tr`) === 5 && await visible(`${M} table`) === 1, "a fold stays as it was left");
await page.locator(`${M} [data-see-all]`).filter({ visible: true }).click();
await page.waitForFunction(() => !document.querySelector("dialog[open]") && location.hash.startsWith("#bookings/person="));
await settled();
check((await page.innerText("#records-summary")).includes("24"), "see all: the list with the bookings of this client");
check(await page.locator('[data-filter-field] input[value="Regular Client"], [data-filter-field] input').evaluateAll((all) => all.some((el) => el.value === "Regular Client")), "the filter says whose they are");
await shot("see-all");
await page.goBack();
await settled();
check((await page.evaluate(() => location.hash)).startsWith("#users"), "Back leads to the users again");

// ─── The same client among the clients, on a phone and in Arabic ──────
await open("clients/search=Regular");
await page.locator("#clients-list [data-do=open]").first().click();
await page.waitForSelector(`${M} [data-do=order]`);
check(await screens() <= 1 && await visible(`${M} table`) === 0, "the client fits the screen");
await fold("client.bookings").click();
check((await page.innerText(M)).includes("See all 24"), "all packages are one press away");
await page.locator(`${M} [data-do=sessions]`).first().click();
await page.waitForSelector(`${M} form`);
await settled();
check(await visible(`${M} [data-fold="sessions.add"]`) === 1 && await visible(`${M} tbody tr`) === 8, "of many classes the first eight are shown");
await page.click(`${M} [data-all-rows]`);
check(await visible(`${M} tbody tr`) === 12 && await page.evaluate(() => document.activeElement.localName === "tr"), "then all of them, and the keyboard goes on there");
await close();

await page.setViewportSize({ width: 375, height: 800 });
await page.goto(`${BASE}/locale/ar`);
for (const [address, action] of [["users/search=Regular", "view"], ["clients/search=Regular", "open"]]) {
    await open(address);
    await page.locator(`#tab-content-container [data-do=${action}]`).first().click();
    await page.waitForSelector(`${M} [data-fold]`);
    await settled();
    await shot(`phone-ar-${action}`);
    await page.locator(`${M} [data-fold]:not([open]) > summary`).first().click();
    check(await overflow() === 0, `${address}: the open fold fits a phone`);
    await shot(`phone-ar-${action}-open`);
    await close();
}
await open("overview");
await page.locator("[data-fold^='overview.']").last().locator("summary").click();
await page.click("[data-refresh]");
await settled();
check(await page.locator("[data-fold^='overview.']").last().evaluate((el) => el.open), "refreshing the figures keeps what is unfolded");

await finish();
