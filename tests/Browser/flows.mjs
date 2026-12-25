// Started by run.sh. What staff do all day, from the button to the saved result: clients, sales, refunds, money, classes.
import { BASE, start } from "./harness.mjs";

const { page, check, shot, signIn, finish } = await start("flows", { timeout: 12_000 });
const M = "#modal";
const open = async (address) => {
    await page.goto(`${BASE}/admin/operations#${address}`);
    await page.reload();
    await settled();
};
const settled = async () => {
    await page.waitForLoadState("networkidle");
    await page.waitForFunction(() => !document.querySelector("[data-list][aria-busy]"));
};
const sent = [];
page.on("request", (request) => request.method() !== "GET" && sent.push(`${request.method()} ${new URL(request.url()).pathname.replace("/admin/operations/", "")}`));
const count = (path) => sent.filter((line) => line.endsWith(path)).length;
const toastSays = (text) => page.waitForFunction((x) => [...document.querySelectorAll(".toast")].some((el) => el.textContent.includes(x)), text).then(() => true, () => false);
const closed = (selector) => page.waitForFunction((css) => !document.querySelector(css)?.open, selector);
const ready = (selector) => page.waitForSelector(`${selector} [type=submit]:not(:disabled)`);
const search = async (list, text) => {
    await page.fill(`#${list}-search`, text);
    await page.waitForTimeout(400);
    await settled();
};
/** The whole amount, as the payment itself offers it. */
const payAll = async (root) => {
    await page.locator(`${root} [data-do=close]`).first().click();
    await ready(root);
};

await signIn();
await page.goto(`${BASE}/locale/en`);

// ─── A new client, and errors where they belong ───────────────────────
await open("clients");
await page.click("[data-client-add]");
await page.click(`${M} [type=submit]`);
check((await page.locator(`${M} [aria-invalid=true]`).count()) === 2, "an empty new client marks the name and the phone");
check(await page.evaluate(() => document.activeElement.name === "fullname"), "and the first of them has the focus");
await page.fill(`${M} [name=fullname]`, "Rima Flow");
await page.fill(`${M} [name=phone_number]`, "+963933111222");
await page.locator(`${M} [type=submit]`).dblclick();
await settled();
check(count("clients") === 1, "a double click adds one client");
await page.keyboard.press("Escape");
await closed(M);

// ─── Selling a package ────────────────────────────────────────────────
const workspace = async (name) => {
    await open("clients");
    await search("clients", name);
    await page.locator("#clients-list [data-do=open]").first().click();
    await page.waitForSelector(`${M} [data-do=order]`);
};
await workspace("Rima Flow");
await page.locator(`${M} [data-do=assign]`).first().click();
await page.waitForSelector(`${M} [data-do=choose]`);
await shot("packages");
await page.locator(`${M} [data-do=choose]:not(:disabled)`).first().click();
await page.waitForSelector(`${M} [data-summary][data-state=empty]`);
check(await page.locator(`${M} [type=submit]`).isDisabled(), "a package cannot be sold before it is paid");
await payAll(M);
await shot("package-payment");
await page.click(`${M} [type=submit]`);
await page.waitForSelector(`${M} [data-do=freeze]`);
check(await toastSays("Package assigned"), "it is sold, and the client is shown again");
await shot("client");

// ─── Freeze, unfreeze, dates, sessions ────────────────────────────────
await page.click(`${M} [data-do=freeze]`);
await page.click("#confirm [type=submit]");
await page.waitForSelector(`${M} [data-do=unfreeze]`);
check(true, "the package can be frozen");
await page.click(`${M} [data-do=unfreeze]`);
await page.click("#confirm [type=submit]");
await page.waitForSelector(`${M} [data-do=freeze]`);
check(true, "and unfrozen");
await page.click(`${M} [data-fold="client.bookings"] > summary`);
await page.locator(`${M} [data-do=dates]`).first().click();
await page.waitForSelector(`${M} [name=purchased_at]`, { state: "attached" });
await page.click(`${M} [type=submit]`);
await page.waitForSelector(`${M} [data-do=order]`);
check(await page.locator(`${M} [data-do=sessions]`).first().isVisible(), "its dates can be saved, and the packages are still unfolded");
await page.locator(`${M} [data-do=sessions]`).first().click();
await page.waitForSelector(`${M} form`);
await settled();
check(!/NaN/.test(await page.innerText(M)), "the classes that can be added show their time");
await shot("sessions");
await page.click(`${M} [data-back]`);
await page.waitForSelector(`${M} [data-do=order]`);
check(true, "the way back leads to the client");

// ─── An order for this client, and money back ─────────────────────────
await page.click(`${M} [data-do=order]`);
await page.waitForSelector(`${M} [data-do=choose]:not(:disabled)`);
await page.locator(`${M} [data-do=choose]:not(:disabled)`).first().click();
await page.waitForSelector(`${M} [data-summary][data-state=empty]`);
await payAll(M);
await page.locator(`${M} [type=submit]`).dblclick();
await page.click(`${M} [data-fold="client.store-orders"] > summary`);
await page.waitForSelector(`${M} [data-do=refund-order]`);
check(count("store/orders") === 1, "a double click places one order");
await page.locator(`${M} [data-do=refund-order]`).first().click();
await page.waitForSelector(`${M} [data-summary][data-state=empty]`);
await payAll(M);
await shot("refund");
await page.click(`${M} [type=submit]`);
await page.waitForSelector(`${M} [data-do=order]`);
check(await toastSays("efund"), "the order can be refunded");
await page.locator(`${M} [data-do=refund]`).click();
await page.waitForSelector(`${M} [name=amount]`);
await page.locator(`${M} [name=full]`).check();
await page.waitForSelector(`${M} [data-summary]:not([data-state=loading]) [data-do=close]`);
await payAll(M);
await page.click(`${M} [type=submit]`);
await page.waitForSelector(`${M} [data-do=assign]`);
check(true, "the package can be refunded and closed");

// ─── A purchase from before ───────────────────────────────────────────
await page.locator(`${M} [data-do=assign]`).first().click();
await page.locator(`${M} [data-do=choose]:not(:disabled)`).first().click();
await page.click(`${M} [data-past]`);
await page.waitForSelector(`${M} [aria-current=step]`);
await page.click(`${M} [type=submit]`);
check(await page.locator(`${M} [data-error-for=purchased_at]`).innerText() !== "", "a purchase from before needs its date");
await page.evaluate(() => document.querySelector("#modal [name=purchased_at]")._flatpickr.setDate(new Date(Date.now() - 20 * 86_400_000), true));
await shot("past-1");
await page.click(`${M} [type=submit]`);
await page.waitForSelector(`${M} [data-mark]`);
await settled();
check((await page.innerText(`${M} [data-classes]`)).includes("9:00 AM – 10:00 AM"), "the classes of that time are offered");
await page.locator(`${M} [data-mark=attended]`).first().click();
await shot("past-2");
await page.click(`${M} [type=submit]`);
await page.waitForSelector(`${M} [data-classes]`, { state: "detached" });
await settled();
await shot("past-3");
await page.click(`${M} [data-back]`);
await page.waitForSelector(`${M} [data-mark]`);
await settled();
check((await page.locator(`${M} [data-mark=attended][aria-pressed=true]`).count()) === 1, "the way back keeps what was marked");
await page.click(`${M} [type=submit]`);
await page.waitForSelector(`${M} [data-classes]`, { state: "detached" });
await page.click(`${M} [type=submit]`);
await page.waitForSelector(`${M} [data-do=order]`);
check((await page.innerText(M)).includes("1"), "a purchase from before is recorded");
await shot("past-saved");
await page.keyboard.press("Escape");
await closed(M);

// ─── The store: a visitor ─────────────────────────────────────────────
await open("store");
await search("store", "Grip");
await page.locator("#store-list [data-do=sell]").first().click();
await page.locator(`${M} label`, { has: page.locator("[value=walkin]") }).click();
check(!(await page.locator("#sale-customer_id").isVisible()) && await page.locator(`${M} [name=fullname]`).isVisible(), "a visitor is typed in, not searched");
await page.fill(`${M} [name=fullname]`, "Walk In");
await page.fill(`${M} [name=phone_number]`, "+963933111333");
await page.waitForSelector(`${M} [data-summary][data-state=empty]`);
await payAll(M);
await page.click(`${M} [type=submit]`);
await closed(M);
check(await toastSays("Sale recorded"), "a sale to a visitor is recorded");

// ─── Finance and approvals ────────────────────────────────────────────
await open("finance");
await page.click("#expense-form [type=submit]");
check(await page.locator("#expense-form [data-alert] .notice").isVisible(), "an empty expense says what is missing");
await page.fill("#category-input", "Flow rent");
await page.fill("#expense-payment [data-amount]", "25");
await page.waitForSelector("#expense-payment [data-summary]:not([data-state=loading])");
await page.click("#expense-form [type=submit]");
check(await toastSays("xpense"), "an expense is recorded");
await shot("finance");

// ─── Exchange rates, over a page and over a dialog ────────────────────
await page.click("[data-action=update-rates]");
await page.waitForSelector("#rate-dialog [data-history] ol, #rate-dialog [data-history] p");
await shot("rates");
await page.keyboard.press("Escape");
await closed("#rate-dialog");
check(await page.evaluate(() => document.activeElement.dataset.action === "update-rates"), "closing the rates gives the focus back to the menu");

// ─── A class: the wizard, the list, its menu ──────────────────────────
await open("classes");
await page.click("#classes-create-button");
await page.waitForSelector(`${M} [data-step="0"]`);
await page.click(`${M} [type=submit]`);
check((await page.locator(`${M} [aria-invalid=true]:not([type=hidden])`).count()) >= 3, "the first step asks for what is missing");
await page.fill(`${M} [data-name="title.en"]`, "Flow Class");
await page.fill(`${M} [data-name="title.ar"]`, "حصة التدفق");
await page.click("#class-class_category_id");
await page.locator(`${M} [role=option]`).first().click();
await shot("class-1");
await page.click(`${M} [type=submit]`);
await page.waitForSelector(`${M} [data-step="1"]:not([hidden])`);
await page.locator(`${M} [name=weekdays]`).first().check();
await shot("class-2");
await page.click(`${M} [type=submit]`);
await page.waitForSelector(`${M} [data-step="2"]:not([hidden])`);
await page.evaluate(() => {
    const days = (count) => new Date(Date.now() + count * 86_400_000).toISOString().slice(0, 10);
    [["start_date", days(30)], ["end_date", days(60)], ["start_time", "15:00"], ["end_time", "16:00"]].forEach(([name, value]) => document.querySelector(`#modal [name=${name}]`)._flatpickr.setDate(value, true));
});
await shot("class-3");
await page.click(`${M} [type=submit]`);
await page.waitForSelector(`${M} [data-step="3"]:not([hidden])`);
await page.click(`${M} [type=submit]`);
await page.waitForSelector(`${M} [data-step="4"]:not([hidden])`);
await shot("class-5");
await page.click(`${M} [type=submit]`);
await closed(M);
await settled();
const row = page.locator("#classes-list tr", { hasText: "Flow Class" });
check((await row.count()) === 1, "the new class is listed");
const choose = async (name) => {
    await row.locator("summary").click();
    await row.locator(".menu").getByRole("button", { name, exact: true }).click();
};
await choose("Edit");
await page.waitForSelector(`${M} form`);
check((await page.inputValue(`${M} [data-name="title.en"]`)) === "Flow Class", "editing opens the same form, filled");
await page.keyboard.press("Escape");
await closed(M);
await row.locator("[data-select]").check();
await page.click("#classes-bulk [data-bulk=delete]");
await page.click("#confirm [type=submit]");
await page.waitForFunction(() => ![...document.querySelectorAll("#classes-list tr")].some((el) => el.textContent.includes("Flow Class")));
check(true, "selected classes are deleted");

// ─── How a list was left: Back, refresh, a copied address ─────────────
await open("clients");
await page.selectOption("#clients-pages [data-page-size]", "10");
await settled();
await page.click("[data-filter=most_attended]");
await settled();
await page.click("#clients-pages [data-way=next]");
await settled();
const left = await page.evaluate(() => [location.hash, document.querySelector("#clients-list").textContent]);
check(["filter=most_attended", "page=2", "per_page=10"].every((part) => left[0].includes(part)), `the address holds the list: ${left[0]}`);
const same = () => page.evaluate(([hash, text]) => location.hash === hash && document.querySelector("#clients-list").textContent === text
    && document.querySelector("[data-filter=most_attended]").getAttribute("aria-pressed") === "true", left);
await page.reload();
await settled();
check(await same(), "a refresh shows the same page of the same list");
await page.click("[data-tab=store]");
await settled();
await page.goBack();
await settled();
check(await same(), "so does Back from another screen");
await page.goBack();
await settled();
check(!(await page.evaluate(() => location.hash)).includes("page=2"), "and Back again turns the page back");

// ─── Slow network, quick typing ───────────────────────────────────────
await page.route("**/operations/clients?**", async (route) => {
    // The first answers are the slowest: they must not win.
    await new Promise((resolve) => setTimeout(resolve, route.request().url().includes("search=Paged") && !route.request().url().includes("GGGG") ? 1200 : 50));
    await route.continue().catch(() => {});
});
await page.fill("#clients-search", "Paged");
await page.waitForTimeout(400);
await page.fill("#clients-search", "Paged Client GGGG");
await page.waitForTimeout(1500);
check((await page.locator("#clients-list tr").count()) === 1, "a late answer to an older search is ignored");
await page.unroute("**/operations/clients?**");

// ─── Something fails, or the session ends ─────────────────────────────
await page.route("**/operations/store/items?**", (route) => route.fulfill({ status: 500, json: { success: false } }));
await page.click("[data-tab=store]");
await page.waitForSelector("#store-list [data-retry]");
await shot("failed");
await page.unroute("**/operations/store/items?**");
await page.click("#store-list [data-retry]");
await page.waitForSelector("#store-list li");
check(true, "a list that failed can be loaded again");
await page.context().clearCookies();
await page.click("[data-tab=classes]");
await page.waitForSelector("#classes-list a[href='/admin/login']");
check((await page.innerText("#classes-list")).includes("signed out"), "a list says when the session has ended, with the way in");

await finish();
