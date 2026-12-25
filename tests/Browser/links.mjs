// Started by run.sh as links:en-desktop, links:ar-phone…; links:en-desktop-records visits the records screens.
// The address says where someone is. Every dialog and every step is opened the way staff open it, and then has to be the
// same after a refresh, in a new tab (a copied link), and by Back and Forward.
import { BASE, start } from "./harness.mjs";

const [locale = "en", size = "desktop", part = ""] = (process.argv[2] ?? "").split("-");
const isPhone = size === "phone";
const { context, page, check, shot, signIn, finish } = await start("links", { width: isPhone ? 375 : 1440, height: isPhone ? 800 : 1000, timeout: 12_000 });
const M = "#modal";
const D = "dialog[open]";

// ─── What someone sees ────────────────────────────────────────────────

/** Where the page is and what it says: two of these are equal when nobody could tell the difference. */
const look = () => {
    const shown = (el) => el.getClientRects().length > 0;
    const read = (el) => [...el.querySelectorAll("input, select, textarea")].filter((control) => shown(control) && control.type !== "file")
        .map((control) => (["checkbox", "radio"].includes(control.type) ? control.checked : control.value)).join("|");
    // The overview says when it was read, and what was selected is not a place.
    const written = (el) => el.innerText.replace(/\s+/g, " ").trim();
    const all = [...document.querySelectorAll("dialog[open]")];
    const behind = document.querySelector("#tab-content-container");

    return {
        address: location.hash,
        dialogs: all.map((dialog) => `${written(dialog)} ${read(dialog)}`),
        screen: document.querySelector("#nav-panel [aria-current]")?.dataset.tab ?? "",
        behind: behind ? (behind.querySelector("#overview-body") ? "overview" : `${all.length ? "" : written(behind)}`) : "",
        hasFocus: !all.length || all.at(-1).contains(document.activeElement),
    };
};
const isBusy = () => document.querySelector("#tab-content-container [aria-busy=true], dialog[open] [aria-busy=true], dialog[open] [role=status].empty, .toasting") !== null;
// Requests are counted: waiting for a silent network would cost half a second at each look.
await context.addInitScript(() => {
    const ask = window.fetch;
    window.waiting = 0;
    window.quietSince = Infinity;
    addEventListener("load", () => { window.quietSince = performance.now(); });
    window.fetch = (...request) => {
        window.waiting++;
        return ask(...request).finally(() => { window.waiting--; window.quietSince = performance.now(); });
    };
});
const settled = async (tab = page) => {
    await tab.waitForLoadState("load");
    await tab.waitForFunction(`window.waiting === 0 && performance.now() - window.quietSince > 120 && !(${isBusy})()`);
};
const now = async (tab = page) => {
    await settled(tab);
    return tab.evaluate(look);
};
/** The first difference, or nothing. Waits for it: history arrives a moment later. */
const difference = async (expected, tab = page) => {
    await tab.waitForFunction(`JSON.stringify((${look})()) === ${JSON.stringify(JSON.stringify(expected))} && !(${isBusy})()`, null, { timeout: 5000 }).catch(() => {});
    const found = await tab.evaluate(look);
    const key = Object.keys(expected).find((name) => JSON.stringify(expected[name]) !== JSON.stringify(found[name]));

    return key ? `${key}: ${JSON.stringify(expected[key]).slice(0, 700)} ≠ ${JSON.stringify(found[key]).slice(0, 700)}` : "";
};
const same = async (expected, what, tab = page) => {
    const found = await difference(expected, tab);
    check(!found, `${what} ${found}`);
};

// ─── The four ways back to a place ────────────────────────────────────

const typed = [];
/**
 * Opens something with `act` and proves the place it leads to. isDraft: the step needs what was typed before, which
 * stays in this tab: a copied link then opens the step before it, and says so. isFold: part of the same place, so Back
 * does not close it but leaves the place. isTyped: something was typed behind it, which a copied link does not have.
 */
async function step(name, act, { isDraft = false, isFold = false, isTyped = false } = {}) {
    const what = `${locale} ${size} ${name}`;
    try {
        if (typeof act === "string") await reveal(act, "details:not([open], [data-menu])");
        const before = await now();
        if (typeof act === "string") {
            await reveal(act, "details:not([open])");
            await page.locator(act).locator("visible=true").first().click();
        } else await act();
        await page.waitForFunction((hash) => location.hash !== hash, before.address);
        const here = await now();
        check(here.hasFocus, `${what}: the keyboard is in it`);
        const leaked = typed.find((text) => decodeURIComponent(here.address).includes(text));
        check(!leaked, `${what}: nothing typed is in the address ${leaked ?? ""}`);

        await page.reload();
        await same(here, `${what}: refresh`);
        const tab = await context.newPage();
        await tab.goto(page.url());
        if (isDraft) {
            const other = await now(tab);
            check(other.address !== here.address && other.dialogs.length > 0 && await tab.locator(".toast").count() > 0, `${what}: a copied link opens the step before, and says why ${other.address}`);
        } else if (isTyped) {
            const other = await now(tab);
            check(other.address === here.address && other.dialogs.length === here.dialogs.length && other.dialogs.at(-1) === here.dialogs.at(-1), `${what}: copied link ${other.address}`);
        } else await same(here, `${what}: copied link`, tab);
        await tab.close();
        if (isFold) return;
        await page.goBack();
        await same(before, `${what}: Back`);
        await page.goForward();
        await same(here, `${what}: Forward`);
        await shot(`${locale}-${size}-${name.replace(/\W+/g, "-")}`);
    } catch (error) {
        check(false, `${what}: ${error.message.split("\n")[0]} at ${await page.evaluate(() => location.hash)}`);
    }
}
/** Folds and the menus of rows hide buttons: they are opened on the way. */
async function reveal(css, closed) {
    await settled();
    if (await page.locator(css).locator("visible=true").count()) return;
    await page.locator(css).first().evaluate((el, folded) => {
        for (let box = el.closest(folded); box; box = box.parentElement.closest(folded)) box.open = true;
    }, closed);
    await page.waitForTimeout(100);
}
const open = async (address) => {
    await page.goto(`${BASE}/admin/operations#${address}`);
    await page.reload();
    await settled();
};
const go = (name) => () => page.evaluate((more) => { location.hash += `/${more}`; }, name);
const type = async (css, text) => {
    await page.fill(css, text);
    typed.push(text);
};
const day = (name, value) => page.evaluate(([css, date]) => document.querySelector(css)._flatpickr.setDate(date, true), [`${M} [name=${name}]`, value]);
const dayIn = (count) => new Date(Date.now() + count * 86_400_000).toISOString().slice(0, 10);
const discard = async () => {
    await page.keyboard.press("Escape");
    if (await page.locator(`${D} [data-discard]`).last().isVisible().catch(() => false)) await page.locator(`${D} [data-discard]`).last().click();
};
const client = async (name) => {
    await open("clients");
    await page.fill("#clients-search", name);
    await page.waitForFunction(() => document.querySelectorAll("#clients-list tr").length === 1 && !document.querySelector("#clients-list[aria-busy]"));
    await settled();
};

await signIn();
await page.goto(`${BASE}/locale/${locale}`);

if (part === "records") await records();
else {
    await clientPlaces();
    await otherPlaces();
    await schedulePlaces();
    await classPlaces();
    await oddLinks();
}
await finish();

// ─── Clients ──────────────────────────────────────────────────────────

async function clientPlaces() {
    await open("clients");
    await step("clients: page 2", "#clients-pages [data-way=next]");
    await step("clients: ranking", "[data-filter=most_attended]");
    await step("new client", "[data-client-add]");

    await client("Linked");
    await step("client", "#clients-list [data-do=open]");
    await step("client: fold", async () => { await page.locator(`${M} [data-fold] > summary`).last().click(); }, { isFold: true });
    await step("client: dates", `${M} [data-do=dates]`);
    await page.goBack();
    await settled();
    await step("client: sessions", `${M} [data-do=sessions]`);
    await page.goBack();
    await settled();
    await step("client: freeze", `${M} [data-do=freeze]`);
    await page.goBack();
    await settled();
    await step("client: refund", `${M} [data-do=refund]`);
    await step("client: refund: rates", `${M} [data-do=rates]`);
    await page.goBack();
    await page.goBack();
    await settled();
    await step("client: refund an order", `${M} [data-do=refund-order]`);
    await page.goBack();
    await settled();
    await step("client: waiting lists", `${M} [data-do=waitlists]`);
    await step("client: leave a waiting list", `${M} [data-do=remove]`);
    await page.goBack();
    await page.goBack();
    await settled();
    await step("client: order", `${M} [data-do=order]`);
    await step("client: order: item", `${M} [data-do=choose]:not(:disabled)`);

    await client("Frozen");
    await step("frozen client", "#clients-list [data-do=open]");
    await step("client: unfreeze", `${M} [data-do=unfreeze]`);
    await client("Pending");
    await step("pending client", "#clients-list [data-do=open]");
    await step("client: cancel the request", `${M} [data-do=cancel-pending]`);

    await client("Paged Client AAAA");
    await page.click("#clients-list [data-do=open]");
    await settled();
    await step("client: packages", `${M} [data-do=assign]`);
    await step("client: new package", `${M} [data-do=add]`);
    await page.goBack();
    await settled();
    await step("client: change a package", `${M} [data-do=edit]`);
    await page.goBack();
    await settled();
    await step("client: buy a package", `${M} [data-do=choose]:not(:disabled)`);
    await step("client: bought before", `${M} [data-past]`);
    await day("purchased_at", dayIn(-20));
    await step("client: bought before: classes", `${M} [type=submit]`, { isDraft: true });
    await page.locator(`${M} [data-mark=attended]`).first().click();
    await step("client: bought before: review", `${M} [type=submit]`, { isDraft: true });
    check(await page.locator(`${M} li bdi`).count() > 0, "what was marked is still there after the refresh");
}

// ─── Store, money, settings… ──────────────────────────────────────────

async function otherPlaces() {
    await open("overview");
    await step("rates", isPhone ? go("rates") : "[data-action=update-rates]");
    await open("overview");
    await step("overview: fold", async () => { await page.locator("[data-fold^='overview.'] > summary").last().click(); }, { isFold: true });

    await open("store");
    await step("store: sale", "#store-list [data-do=sell]:not(:disabled)");

    await open("finance");
    await step("finance: a day", async () => page.evaluate((value) => document.querySelector("#balance-date")._flatpickr.setDate(value, true), dayIn(-3)));
    await step("finance: in one currency", "label:has(#convert-to-base), #convert-to-base");
    await open("reports");
    for (const period of ["monthly", "yearly", "custom"]) {
        if (await page.locator(`#report-filters [name=period][value=${period}]`).count()) await step(`reports: ${period}`, `label:has([name=period][value=${period}])`);
    }
    await step("reports: in one currency", "label:has(#report-filters [name=convert]), #report-filters [name=convert]");

    await open("approvals");
    await step("approvals: refuse", "#approvals-list [data-do=reject]");

    await open("testimonials");
    await step("testimonials: new", "[data-testimonial-add]");
    await open("testimonials");
    await step("testimonials: edit", "#testimonials-list [data-do=edit]");
    await open("testimonials");
    await step("testimonials: delete", "#testimonials-list [data-do=delete]");
    await open("testimonials");
    await page.locator("#testimonials-list [data-select]").first().check();
    await step("testimonials: delete several", "#testimonials-bulk [data-bulk=delete]");

    await open("settings");
    await step("settings: group", "[data-settings-group]:not([aria-current]) >> nth=1");
    await step("setting", "#settings-list [data-do=view]");
    await step("setting: history", `${D} [data-fold="settings.history"] > summary`, { isFold: true });
    await step("setting: edit", `${D} [data-do=start]`);
    await open("settings");
    await step("setting: edit from the list", "#settings-list [data-do=edit]");
}

// ─── The schedule ─────────────────────────────────────────────────────

async function schedulePlaces() {
    const choose = (count) => () => page.evaluate((value) => document.querySelector("#schedule-date")._flatpickr.setDate(value, true), dayIn(count));
    const inClass = async (name, tab = "") => {
        await open(`schedule/date=${dayIn(2)}`);
        await page.locator("#schedule-list tr", { hasText: name }).locator("[data-do=open]").click();
        await settled();
        if (tab) await page.click(`${M} [data-tab-key=${tab}]`);
        await settled();
    };
    const names = locale === "ar" ? ["قائمة مفتوحة", "مقعد شاغر"] : ["Queue Open", "Spot Open"];

    await open("schedule");
    await step("schedule: a day", choose(3));
    await step("schedule: page 2", "#schedule-pages [data-way=next]");
    await step("schedule: instructor", async () => page.selectOption("#schedule-instructor_id", { label: locale === "ar" ? "دانا" : "Dana" }));
    await open("schedule");
    await step("schedule: class", "#schedule-list [data-do=open]");
    await step("schedule: waitlist", `${M} [data-tab-key=waitlist]`);
    await page.goBack();
    await settled();
    await step("schedule: capacity", `${M} [data-do=capacity]`);
    await page.goBack();
    await settled();
    await step("schedule: walk-ins", `${M} [data-do=walkin]`);
    await step("schedule: new client", `${M} [data-do=new]`);
    await inClass(names[0], "waitlist");
    await step("schedule: join", `${M} [data-do=join]`);
    await page.goBack();
    await settled();
    await step("schedule: remove", `${M} [data-do=remove]`);
    await inClass(names[1], "waitlist");
    await step("schedule: assign", `${M} [data-do=assign]`);
    await page.goBack();
    await settled();
    await step("schedule: assign the next", `${M} [data-do=assign-next]`);
}

// ─── Classes, and the page of one class ───────────────────────────────

async function classPlaces() {
    await open("classes");
    await step("class: new", "#classes-create-button");
    await type(`${M} [data-name="title.en"]`, "Linkable");
    await type(`${M} [data-name="title.ar"]`, "رابط");
    await page.click("#class-class_category_id");
    await page.locator(`${M} [role=option]`).first().click();
    await step("class: new: a link in the text", `${M} [data-command=createLink]`, { isTyped: true });
    await page.goBack();
    await settled();
    await step("class: new: instructor", `${M} [data-add-instructor]`, { isTyped: true });
    await page.goBack();
    await settled();
    await step("class: new: schedule", `${M} [type=submit]`, { isDraft: true });
    await page.locator(`${M} [name=weekdays]`).first().check();
    await step("class: new: dates", `${M} [type=submit]`, { isDraft: true });
    await day("start_date", dayIn(30));
    await day("end_date", dayIn(60));
    await step("class: new: capacity", `${M} [type=submit]`, { isDraft: true });
    await step("class: new: review", `${M} [type=submit]`, { isDraft: true });
    await discard();
    await page.waitForFunction(() => !document.querySelector("dialog[open]"));

    await open("classes/search=Reformer");
    await step("class: edit", "#classes-list [data-do=edit]");
    for (const number of [1, 2, 3, 4]) await step(`class: edit: step ${number + 1}`, `${M} [data-go="${number}"]`);
    await open("classes/search=Morning");
    await step("class: delete", "#classes-list [data-do=delete]");
    await open("classes/search=Morning");
    await page.locator("#classes-list [data-select]").first().check();
    await step("classes: delete several", "#classes-bulk [data-bulk=delete]");
    for (const [name, css] of [["restore", "[data-do=restore]"], ["delete for good", "[data-do=force]"]]) {
        await open("classes/deleted=deleted");
        await step(`class: ${name}`, `#classes-list ${css}`);
    }
    for (const key of ["restore", "force"]) {
        await open("classes/deleted=deleted");
        await page.locator("#classes-list [data-select]").first().check();
        await step(`classes: ${key} several`, `#classes-bulk [data-bulk=${key}]`);
    }

    await open("classes/search=Foundations");
    const url = await page.locator("#classes-list a[href*='/view']").first().getAttribute("href");
    const png = Buffer.from("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhWmMIQAAAABJRU5ErkJggg==", "base64");
    await page.goto(`${BASE}${url}`);
    await Promise.all([page.waitForEvent("load"), page.setInputFiles("[data-image-upload]", { name: "one.png", mimeType: "image/png", buffer: png })]);
    for (const action of ["edit", "delete", "capacity", "session-add", "session-edit", "session-delete", "photo-delete"]) {
        await page.goto(`${BASE}${url}`);
        await settled();
        await step(`class page: ${action}`, `#class-detail [data-do=${action}]`);
    }
}

// ─── Links that lead nowhere, drafts, signing in and out ──────────────

async function oddLinks() {
    const says = () => page.waitForSelector(".toast", { timeout: 4000 }).then(() => true, () => false);
    for (const address of ["clients/999999", "clients/zzz", "nowhere", "clients/1/nothing", "classes/edit:999999", "store/sell:999999", "settings/edit:999999", "approvals/reject:999999", "users/999999", "schedule/999999", "schedule/zzz", "classes/bulk-delete/ids=999999", "testimonials/bulk-delete", "clients/page=abc"]) {
        await page.goto("about:blank"); // Else it is the same page, whose address is corrected before it is loaded again.
        await page.goto(`${BASE}/admin/operations#${address}`);
        const isSaid = await says();
        const state = await now();
        const isRight = address === "clients/1/nothing" ? state.address === "#clients/1" && state.dialogs.length === 1 : !state.dialogs.length && state.behind.length > 20;
        check(isSaid && isRight, `${locale} ${size} #${address}: says so, and the page behind it works ${JSON.stringify(state).slice(0, 200)}`);
    }

    // What is typed survives a refresh and another language, in this tab only, until signing out.
    await open("clients/new");
    await type(`${M} [name=fullname]`, "Draft Person");
    await page.fill(`${M} [name=password]`, "draft-secret");
    page.once("dialog", (dialog) => dialog.accept());
    await page.reload();
    await settled();
    check(await page.inputValue(`${M} [name=fullname]`) === "Draft Person", "a refresh keeps what was typed");
    check(await page.evaluate(() => !JSON.stringify({ ...sessionStorage }).includes("draft-secret") && !JSON.stringify({ ...localStorage }).includes("Draft Person")), "a password is never kept, and nothing outlives the tab");
    await page.goto(`${BASE}/locale/${locale === "ar" ? "en" : "ar"}#clients/new`);
    await settled();
    check(page.url().endsWith("/admin/operations#clients/new") && await page.inputValue(`${M} [name=fullname]`) === "Draft Person", `another language keeps the place and the text ${page.url()}`);
    await page.goto(`${BASE}/locale/${locale}#clients/new`);
    await settled();
    await discard();

    await open("notifications");
    await type("#notification-form [name=title]", "Draft title");
    await type("#notification-form [name=body]", "Draft body");
    await page.locator("#notification-form label:has([name=target][value=specific])").click().catch(() => page.selectOption("#notification-form [name=target]", "specific"));
    await page.click("#notif-user-search");
    await page.locator("#notif-user-search-list [role=option]").first().click();
    const recipient = await page.innerText("#notif-selected-users");
    await page.reload();
    await settled();
    check(await page.inputValue("#notification-form [name=title]") === "Draft title" && await page.inputValue("#notification-form [name=body]") === "Draft body"
        && await page.innerText("#notif-selected-users") === recipient, `a notification that is not sent yet survives a refresh: ${recipient}`);
    check(!decodeURIComponent(page.url()).includes("Draft"), "and is not in the address");

    await refreshWhilePaying();

    // The session ends while a link is open: signing in leads to it.
    await open("clients/page=2");
    const left = await page.evaluate(() => location.hash);
    await context.clearCookies();
    await page.goto("about:blank");
    await page.goto(`${BASE}/admin/operations${left}`);
    await page.waitForSelector("input[type=password]");
    await page.fill("input[type=email]", "main@example.test");
    await page.fill("input[type=password]", "wrong");
    await page.click("button[type=submit]");
    await page.waitForSelector("#email-error");
    await page.fill("input[type=password]", "password");
    await page.click("button[type=submit]");
    await page.waitForURL(/\/admin\/operations/);
    await settled();
    check((await page.evaluate(() => location.hash)) === left, `signing in, also at the second try, leads to the link: ${await page.evaluate(() => location.hash)}`);

    await page.goto(`${BASE}/locale/${locale}`);
    await open("clients/new");
    await page.fill(`${M} [name=fullname]`, "Gone With Sign-out");
    await page.waitForFunction(() => JSON.stringify({ ...sessionStorage }).includes("Gone With"));
    await page.evaluate(() => document.querySelector("[data-sign-out]").requestSubmit());
    await page.waitForSelector("input[type=password]");
    check(await page.evaluate(() => !JSON.stringify({ ...sessionStorage }).includes("Gone With")), "signing out forgets what was typed");
}

/** The page is refreshed after the money was sent and before the answer came: sending it again must not sell twice. */
async function refreshWhilePaying() {
    const sold = [];
    page.on("response", async (response) => {
        if (response.request().method() === "POST" && response.url().includes("/store/")) sold.push(await response.json().catch(() => null));
    });
    await open("store/search=Grip");
    const stock = () => page.innerText("#store-list");
    const before = await stock();
    await page.locator("#store-list [data-do=sell]").first().click();
    await page.locator(`${M} label`, { has: page.locator("[value=walkin]") }).click();
    await type(`${M} [name=fullname]`, "Twice Payer");
    await type(`${M} [name=phone_number]`, "+963933777888");
    await page.locator(`${M} [data-do=close]`).first().click();
    await page.waitForSelector(`${M} [type=submit]:not(:disabled)`);
    // The server gets it; the browser never hears about it.
    let isReached;
    const reached = new Promise((resolve) => { isReached = resolve; });
    await page.route("**/store/walk-in-order", async (route) => {
        await route.fetch();
        isReached();
    }, { times: 1 });
    await page.click(`${M} [type=submit]`);
    await reached;
    page.once("dialog", (dialog) => dialog.accept());
    await page.reload();
    await page.waitForSelector(`${M} [type=submit]:not(:disabled)`);
    check(await page.inputValue(`${M} [name=fullname]`) === "Twice Payer", "a refresh during a payment keeps the form");
    await page.click(`${M} [type=submit]`);
    await page.waitForFunction(() => !document.querySelector("dialog[open]"));
    await settled();
    const after = await stock();
    const count = (text) => Number(text.match(/\d+/g).at(-1));
    check(count(before) - count(after) === 1, `and sending it again sells once: ${before.replace(/\s+/g, " ")} → ${after.replace(/\s+/g, " ")}`);
    await page.unroute("**/store/walk-in-order");
}

// ─── The records screens ──────────────────────────────────────────────

async function records() {
    await open("overview");
    const screens = await page.locator("[data-tab][data-records]").evaluateAll((all) => all.map((el) => el.dataset.tab));
    check(screens.length > 10, `${screens.length} records screens`);
    for (const screen of screens) {
        await open(screen);
        const has = (css) => page.locator(css).count();
        if (await has("[data-do=add]")) await step(`${screen}: new`, "[data-do=add]");
        await open(screen);
        if (await has("#records-list [data-do=edit]")) await step(`${screen}: edit`, "#records-list [data-do=edit]");
        for (const key of await page.locator("#records-bulk [data-bulk]").evaluateAll((all) => all.map((el) => el.dataset.bulk))) {
            await open(screen);
            await page.locator("#records-list [data-select]").first().check();
            await step(`${screen}: ${key} several`, `#records-bulk [data-bulk="${key}"]`);
        }
        await open(screen);
        if (!await has("#records-list [data-do=view]")) continue;
        await step(`${screen}: one`, "#records-list [data-do=view]");
        const address = (await page.evaluate(() => location.hash)).slice(1);
        const actions = await page.locator(`${D} [data-record-action]`).evaluateAll((all) => all.map((el) => el.dataset.recordAction));
        if (await has(`${D} [data-record-start-edit]`)) await step(`${screen}: one: edit`, `${D} [data-record-start-edit]`);
        for (const action of actions) {
            await open(address);
            await step(`${screen}: one: ${action}`, `${D} [data-record-action="${action}"]`);
        }
    }
}
