// Started by run.sh. What a design has to survive: the longest name, a missing picture, an empty list, a staff member who
// may do less, a second dialog, and nobody touching the mouse.
import { BASE, start } from "./harness.mjs";

const { page, check, shot, overflow, signIn, finish } = await start("edges", { timeout: 12_000 });
const settled = async () => {
    await page.waitForLoadState("networkidle");
    await page.waitForFunction(() => !document.querySelector("#tab-content-container [aria-busy=true]"));
};
const open = async (address) => {
    await page.goto(`${BASE}/admin/operations#${address}`);
    await page.reload();
    await settled();
};
const LONG = "Alexandrina-Wilhelmina ".repeat(5) + "x".repeat(60);
const change = (part, edit) => page.route(part, async (route) => {
    const response = await route.fetch();
    const json = await response.json();
    edit(json);
    await route.fulfill({ response, json });
});

await signIn();
for (const locale of ["en", "ar"]) {
    await page.goto(`${BASE}/locale/${locale}`);
    for (const width of [1440, 375]) {
        await page.setViewportSize({ width, height: 900 });
        const where = `${locale} ${width}`;

        await change("**/operations/clients?**", (json) => json.data.forEach((row) => { row.fullname = LONG; }));
        await open("clients");
        check((await overflow()) === 0, `${where}: a very long name stays inside`);
        await shot(`long-${locale}-${width}`);
        await page.unroute("**/operations/clients?**");

        await change("**/operations/testimonials?**", (json) => json.data.forEach((row) => Object.keys(row).filter((key) => /photo|image|avatar/.test(key)).forEach((key) => { row[key] = typeof row[key] === "string" ? "/storage/gone.webp" : row[key]; })));
        await open("testimonials");
        check((await overflow()) === 0, `${where}: a picture that is gone breaks nothing`);
        await shot(`gone-${locale}-${width}`);
        await page.unroute("**/operations/testimonials?**");

        for (const list of ["clients", "store", "classes", "testimonials", "packages"]) {
            await open(list);
            const field = page.locator("[data-search] input, input[type=search]").first();
            await field.fill("zzzz-nothing");
            await page.waitForTimeout(400);
            await settled();
            const text = await page.locator("#tab-content-container [data-list]").first().innerText();
            check(text.trim().length > 3 && (await overflow()) === 0, `${where}: ${list} says that nothing was found: ${text.trim().slice(0, 40)}`);
        }
    }
}

// ─── Keyboard only ────────────────────────────────────────────────────
await page.setViewportSize({ width: 1440, height: 900 });
await page.goto(`${BASE}/locale/en`);
await open("clients");
const focused = () => page.evaluate(() => {
    const el = document.activeElement;
    const style = getComputedStyle(el);
    return { tag: el.localName, text: (el.getAttribute("aria-label") ?? el.textContent).trim(), ring: style.outlineStyle !== "none" && parseFloat(style.outlineWidth) >= 2, inDialog: Boolean(el.closest("dialog[open]")) };
});
await page.evaluate(() => document.activeElement.blur());
const rings = [];
for (let i = 0; i < 60; i++) {
    await page.keyboard.press("Tab");
    const now = await focused();
    if (now.tag !== "body") rings.push(now);
    if (now.text.startsWith("View:")) break;
}
check(rings.at(-1).text.startsWith("View:"), "Tab alone reaches the actions of the first client");
check(rings.every((stop) => stop.ring), `every stop on the way is visible ${JSON.stringify(rings.find((stop) => !stop.ring) ?? "")}`);
await page.keyboard.press("Enter");
await page.waitForSelector("#modal [data-do=order]");
let isInside = true;
for (let i = 0; i < 25; i++) {
    await page.keyboard.press("Tab");
    const now = await focused();
    isInside &&= now.inDialog || now.tag === "body";
}
check(isInside, "Tab never leaves the open dialog for the page behind it");

// ─── A dialog over a dialog ───────────────────────────────────────────
await page.keyboard.press("Escape");
await page.waitForURL(/#clients$/);
await open("store");
await page.locator("#store-list [data-do=sell]:not(:disabled)").first().click();
await page.waitForSelector("#modal [data-do=rates]");
await page.fill("#sale-quantity", "2");
await page.click("#modal [data-do=rates]");
await page.waitForSelector("#rate-dialog form");
await page.keyboard.press("Escape");
await page.waitForFunction(() => !document.querySelector("#rate-dialog")?.open);
check(await page.evaluate(() => document.querySelector("#modal").open && document.querySelector("#sale-quantity").value === "2"), "Esc closes only the dialog on top; what was typed below is still there");

// ─── The language, asked for without saying from where ───────────────
await open("clients");
await page.goto(`${BASE}/locale/en`);
check(new URL(page.url()).pathname === "/admin/operations", `switching the language comes back to the panel, not to the data behind it: ${page.url()}`);

// ─── A staff member who may do less ───────────────────────────────────
const tab = await page.context().browser().newContext({ viewport: { width: 1440, height: 900 } }).then((context) => context.newPage());
await signIn("browser@example.test", tab);
await tab.goto(`${BASE}/admin/operations`);
await tab.waitForLoadState("networkidle");
const menu = await tab.evaluate(() => [...document.querySelectorAll("#nav-panel [data-tab]")].map((el) => el.dataset.tab));
check(menu.includes("clients") && !menu.includes("reports") && !menu.includes("approvals"), `the menu of a staff member has no reports and approvals: ${menu.join(", ")}`);
check(await tab.evaluate(() => [...document.querySelectorAll("#nav-panel .nav-heading")].every((heading) => (heading.closest("details, section, li, div")?.querySelectorAll(".nav-item").length ?? 0) > 0)), "no heading of the menu stands above nothing");
for (const screen of menu) {
    await tab.goto(`${BASE}/admin/operations#${screen}`);
    await tab.reload();
    await tab.waitForLoadState("networkidle");
    const state = await tab.evaluate(() => {
        const root = document.querySelector("#tab-content-container");
        // A box that is there but has nothing in it: what a hidden button would leave.
        const holes = [...root.querySelectorAll(".card, .toolbar, .actions, .well")].filter((el) => el.getClientRects().length && !el.textContent.trim() && !el.querySelector("input, select, img, svg")).length;
        return { holes, isEmpty: !root.textContent.trim(), refused: Boolean(root.querySelector("[data-retry]")) || /not allowed/i.test(root.textContent) };
    });
    check(!state.holes && !state.isEmpty && !state.refused, `staff, ${screen}: opens, without holes ${JSON.stringify(state)}`);
}
await finish();
