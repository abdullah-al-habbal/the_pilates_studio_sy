// Started by run.sh as schedule:en or schedule:ar. The Schedule screen: a day, one class, walk-ins, the waitlist, two
// people at the desk, a slow or lost connection, a phone, the keyboard.
import { BASE, start } from "./harness.mjs";

const locale = process.argv[2] ?? "en";
const { browser, context, page, check, shot, overflow, signIn, finish } = await start(`schedule-${locale}`, { timeout: 10_000 });
const M = "#modal";
const D = "dialog[open]";
const rows = "#schedule-list tr";

const words = await (async () => {
    await signIn();
    await page.goto(`${BASE}/locale/${locale}`);
    await page.goto(`${BASE}/admin/operations#schedule`);
    return page.evaluate(() => window.OperationsTranslations);
})();
const t = (key, replace = {}) => Object.entries(replace).reduce((text, [name, value]) => text.replace(`:${name}`, value), words[`operations_ui.schedule.${key}`]);
const quiet = (tab = page) => tab.waitForFunction(() => !document.querySelector("#schedule-list[aria-busy], dialog[open] [aria-busy=true], dialog[open] [role=status].empty"));
const ready = async (tab = page) => {
    await tab.waitForSelector(`${rows} [data-do=open], #schedule-list .empty`);
    await quiet(tab);
};
const text = (css, tab = page) => tab.locator(css).first().innerText();
const go = async (hash, tab = page) => {
    await tab.goto(`${BASE}/admin/operations#${hash}`);
    await tab.reload();
};
const day = (count) => page.evaluate((days) => {
    const [year, month, date] = new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Damascus" }).format(new Date()).split("-").map(Number);
    return new Date(Date.UTC(year, month - 1, date + days)).toISOString().slice(0, 10);
}, count);
const [today, tomorrow, busy] = [await day(0), await day(1), await day(3)];
const title = { en: { now: "Flow Now", full: "Full Tower", beside: "Beside Tower" }, ar: { now: "تدفق الآن", full: "البرج الممتلئ", beside: "بجانب البرج" } }[locale];
const openClass = async (date, name, tab = page) => {
    await go(`schedule/date=${date}`, tab);
    await ready(tab);
    await tab.locator(rows, { hasText: name }).locator("[data-do=open]").click();
    await tab.waitForSelector(`${M} [data-session]`);
    await quiet(tab);
};
const toastOf = (part, tab = page) => tab.locator(".toast", { hasText: part }).first().waitFor().then(() => true, () => false);
const pick = async (person, tab = page) => {
    await tab.click(`${M} [role=combobox]`);
    await tab.fill(`${M} [role=combobox]`, "");
    await tab.locator(`${M} [role=combobox]`).pressSequentially(person);
    await tab.locator(`${M} [role=option]`, { hasText: person }).first().click();
};

// ─── The day ──────────────────────────────────────────────────────────
await ready();
check(page.url().endsWith(`#schedule/date=${today}`), `${locale}: it opens on today, and the address says which day that is`);
check((await text("#schedule-list")).includes(title.now), `${locale}: the class of today is there`);
check(await page.evaluate(() => document.documentElement.dir) === (locale === "ar" ? "rtl" : "ltr"), `${locale}: direction of writing`);
check(await page.locator("[data-filters-reset]").isHidden(), `${locale}: the day is not a filter`);
await shot("day");

await page.click("#schedule-date-display");
await page.waitForSelector(".flatpickr-day[data-marked]");
const marked = await page.evaluate(() => [...document.querySelectorAll(".flatpickr-calendar.open .flatpickr-day[data-marked]")].map((el) => {
    const date = el.dateObj;
    return [date.getFullYear(), String(date.getMonth() + 1).padStart(2, "0"), String(date.getDate()).padStart(2, "0")].join("-");
}));
check(marked.includes(today), `${locale}: days with classes are marked in the calendar ${marked}`);
check(!(await page.locator(".flatpickr-calendar.open .flatpickr-day.flatpickr-disabled").count()), `${locale}: every day can be chosen`);
await shot("calendar");
await page.keyboard.press("Escape");

await go(`schedule/date=${busy}`);
await ready();
check(await page.locator(rows).count() === 10, `${locale}: ten classes a page`);
await page.click("[data-way=next]");
await page.waitForFunction((css) => document.querySelectorAll(css).length === 2, rows);
check(page.url().includes("page=2"), `${locale}: the page is in the address`);
await page.goBack();
await page.waitForFunction((css) => document.querySelectorAll(css).length === 10, rows);
await go(`schedule/date=${busy}&page=9`);
await page.waitForFunction((css) => document.querySelectorAll(css).length === 2, rows);
check(page.url().includes("page=2"), `${locale}: a page too far leads to the last one`);
await page.click("[data-schedule-today]");
await page.waitForFunction((hash) => location.hash === hash, `#schedule/date=${today}`);
await ready();
check((await text("#schedule-list")).includes(title.now), `${locale}: Today leads back`);

await page.selectOption("#schedule-instructor_id", { label: locale === "ar" ? "سارة" : "Sarah" });
await page.waitForSelector("#schedule-list .empty");
check(page.url().includes("instructor_id=") && page.url().includes(today), `${locale}: filtered by instructor, on the same day`);
await page.click("[data-filters-reset]");
await ready();
check(page.url().endsWith(`#schedule/date=${today}`), `${locale}: reset keeps the day`);
await go(`schedule/date=${tomorrow}&instructor_id=999999`);
await ready();
check(page.url().endsWith(`date=${tomorrow}`) && (await text("#schedule-list")).includes(title.full), `${locale}: an instructor who is gone is left out, the day stays`);

// Only the newest day counts, however slow the ones before it are.
await page.route("**/operations/schedule?*", async (route) => {
    if (route.request().url().includes(busy)) await new Promise((resolve) => { setTimeout(resolve, 900); });
    await route.continue();
});
const choose = (date) => page.evaluate((value) => document.getElementById("schedule-date")._flatpickr.setDate(value, true), date);
await choose(busy);
await choose(today);
await page.waitForTimeout(1300);
check((await text("#schedule-list")).includes(title.now) && page.url().includes(today), `${locale}: a slow answer never replaces a newer day`);
await page.unroute("**/operations/schedule?*");
await page.route("**/operations/schedule?*", (route) => route.abort());
await choose(tomorrow);
await page.waitForSelector("#schedule-list [data-retry]");
await page.unroute("**/operations/schedule?*");
await page.click("#schedule-list [data-retry]");
await ready();
check((await text("#schedule-list")).includes(title.full), `${locale}: a lost connection can be tried again`);
await page.route("**/schedule/days?*", (route) => route.abort());
await page.click("[data-schedule-refresh]");
await toastOf(t("loaded"));
await page.click("#schedule-date-display");
await page.waitForFunction((word) => document.querySelector(".flatpickr-calendar.open")?.innerText.includes(word), t("days_failed"));
check(true, `${locale}: the calendar says when the marks are missing`);
await page.unroute("**/schedule/days?*");
await page.keyboard.press("Escape");

// ─── One class: attendance ────────────────────────────────────────────
await openClass(today, title.now);
check((await text(`${M} [data-head]`)).includes(t("seats_taken", { reserved: 2, capacity: 4 })), `${locale}: seats of the class`);
check(await page.locator(`${M} [data-seat]`).count() === 2, `${locale}: who has booked`);
await shot("class");
// Somebody else at the desk has the same class open.
const other = await context.newPage();
await openClass(today, title.now, other);
let sent = 0;
page.on("request", (request) => request.method() === "POST" && request.url().includes("/attendance/") && sent++);
await page.locator(`${M} [data-seat]`, { hasText: "Seat One" }).locator("[data-do=attended]").dblclick();
await toastOf(t("marked_attended", { name: "Seat One" }));
await quiet();
const first = page.locator(`${M} [data-seat]`, { hasText: "Seat One" });
check((await first.innerText()).includes(t("attended")) && await first.locator("button").count() === 0, `${locale}: marked as attended, without buttons`);
check(sent === 1, `${locale}: a double press is sent once ${sent}`);
check(await page.evaluate(() => document.activeElement.closest("[data-seat]")?.innerText.includes("Seat Two")), `${locale}: the keyboard goes on with the next one`);
check((await text(`${M} [data-head]`)).includes(t("checked_in", { count: 1 })), `${locale}: counted at once`);
await other.locator(`${M} [data-seat]`, { hasText: "Seat One" }).locator("[data-do=missed]").click();
check(await toastOf(t("errors.already_recorded", { status: t("attended") }), other), `${locale}: the second desk reads what was recorded`);
await quiet(other);
check(await other.locator(`${M} [data-seat]`, { hasText: "Seat One" }).locator("button").count() === 0, `${locale}: and sees it`);
await page.route("**/attendance/*", (route) => route.abort());
await page.locator(`${M} [data-seat]`, { hasText: "Seat Two" }).locator("[data-do=missed]").click();
await page.locator(".toast[data-tone=danger], .toast[data-tone=error], .toast").first().waitFor();
await page.unroute("**/attendance/*");
await quiet();
await page.locator(`${M} [data-seat]`, { hasText: "Seat Two" }).locator("[data-do=missed]").click();
await toastOf(t("marked_missed", { name: "Seat Two" }));
await quiet();
check((await page.locator(`${M} [data-seat]`, { hasText: "Seat Two" }).innerText()).includes(t("missed")), `${locale}: marked as missed after a lost connection`);

// ─── Walk-ins ─────────────────────────────────────────────────────────
await page.click(`${M} [data-do=walkin]`);
await page.waitForSelector(`${M} [role=combobox]`);
await page.click(`${M} [type=submit]`);
check((await text(`${M} [data-alert]`)).includes(t("walk_ins_none")), `${locale}: nobody chosen is said`);
await page.click(`${M} [role=combobox]`);
await page.locator(`${M} [role=combobox]`).pressSequentially("Seat");
await page.waitForFunction(() => document.querySelector("#modal [data-lookup-message]").textContent && !document.querySelector("#modal [role=option]"));
check(true, `${locale}: who has a seat is not offered`);
await pick("onerror");
await pick("Paged Client AAAA");
check(await page.evaluate(() => window.injected) === undefined && (await text(`${M} [data-chosen]`)).includes("<img"), `${locale}: a name is text`);
check(await page.locator(`${M} [role=combobox]`).isDisabled(), `${locale}: never more than there are free spots`);
check(await page.locator(`${M} [type=submit]`).isEnabled(), `${locale}: the last spot can be given`);
await page.reload();
await page.waitForSelector(`${M} [data-chosen] li`);
check(await page.locator(`${M} [data-chosen] li`).count() === 2, `${locale}: who was chosen is still there after a refresh`);
check(!decodeURIComponent(page.url()).includes("Paged"), `${locale}: no names in the address`);
await page.locator(`${M} [data-chosen] li`, { hasText: "onerror" }).locator("button").click();
await shot("walkin");
await page.click(`${M} [type=submit]`);
await toastOf(t("walk_ins_added", { count: 1 }));
await page.waitForSelector(`${M} [data-session]`);
await quiet();
const added = page.locator(`${M} [data-seat]`, { hasText: "Paged Client AAAA" });
check((await added.innerText()).includes(t("attended")), `${locale}: a walk-in of a class that has begun has attended`);

await page.click(`${M} [data-do=walkin]`);
await page.click(`${M} [data-do=new]`);
await page.waitForSelector(`${M} [name=fullname]`);
await page.fill(`${M} [name=fullname]`, "Fresh Face");
const taken = await page.evaluate(async () => (await (await fetch("/admin/operations/clients?search=Seat One", { headers: { Accept: "application/json" } })).json()).data[0].phone_number);
await page.fill(`${M} [name=phone_number]`, taken);
await page.waitForFunction(() => document.querySelector("#modal [data-error-for=phone_number]").textContent);
check(true, `${locale}: a phone number in use is said while typing`);
await page.fill(`${M} [name=phone_number]`, "0999000777");
await page.dblclick(`${M} [type=submit]`);
await toastOf(t("new_client_added", { name: "Fresh Face" }));
await page.waitForSelector(`${M} [data-session]`);
await quiet();
check((await text(`${M} [data-head]`)).includes(t("seats_taken", { reserved: 4, capacity: 4 })), `${locale}: the class is full`);
check(await page.locator(`${M} [data-do=walkin]`).isDisabled() && (await text(`${M} [role=tabpanel]`)).includes(t("is_full")), `${locale}: a full class says so`);
// The other desk still sees a free spot.
await other.click(`${M} [data-do=walkin]`);
await pick("Paged Client BBBB", other);
await other.click(`${M} [type=submit]`);
await other.waitForSelector(`${M} [data-alert] .notice`);
check((await text(`${M} [data-alert]`, other)).includes(t("errors.not_enough_spots", { available: 0, requested: 1 })), `${locale}: the last spot is given once`);
await other.close();

// ─── Capacity ─────────────────────────────────────────────────────────
await page.click(`${M} [data-do=capacity]`);
await page.fill(`${M} [name=capacity]`, "3");
await page.click(`${M} [type=submit]`);
check((await text(`${M} [data-error-for=reason]`)).length > 0, `${locale}: a reason is needed`);
await page.fill(`${M} [name=reason]`, "Room");
await page.click(`${M} [type=submit]`);
await page.waitForFunction(() => document.querySelector("#modal [data-error-for=capacity]").textContent);
check((await text(`${M} [data-error-for=capacity]`)).includes(t("errors.capacity_reserved", { count: 4 })), `${locale}: less than reserved is refused beside the field`);
await page.fill(`${M} [name=capacity]`, "6");
await page.click(`${M} [type=submit]`);
await toastOf(t("capacity_saved"));
await page.waitForSelector(`${M} [data-session]`);
check((await text(`${M} [data-head]`)).includes(t("seats_taken", { reserved: 4, capacity: 6 })), `${locale}: the new capacity is there`);
await page.keyboard.press("Escape");
await quiet();
check((await page.locator(rows, { hasText: title.now }).innerText()).includes(t("seats_taken", { reserved: 4, capacity: 6 })), `${locale}: the list behind follows`);

// ─── The waitlist ─────────────────────────────────────────────────────
await openClass(tomorrow, title.full);
await page.focus(`${M} [role=tab][aria-selected=true]`);
await page.keyboard.press(locale === "ar" ? "ArrowLeft" : "ArrowRight");
await page.keyboard.press("Enter");
await page.waitForSelector(`${M} ol`);
check(page.url().includes("tab=waitlist"), `${locale}: the arrow keys and Enter open the waitlist, and the address says so`);
const queue = async () => (await page.locator(`${M} ol > li`).allInnerTexts()).map((entry) => entry.match(/Waiting \w+|Overlap Client/)?.[0]).join();
check(await queue() === "Waiting Without,Waiting First,Waiting Second", `${locale}: the queue is in order ${await queue()}`);
check(!(await page.locator(`${M} [data-do=assign], ${M} [data-do=join]`).count()), `${locale}: a full class with a full queue offers neither a spot nor a place`);
await shot("waitlist");
await page.locator(`${M} ol > li`, { hasText: "Waiting Second" }).locator("[data-do=remove]").click();
await page.locator(`${D} [type=submit]`).last().click();
await toastOf(t("removed"));
await quiet();
await page.waitForFunction(() => document.querySelectorAll("#modal ol > li").length === 2);
check(await page.evaluate(() => document.activeElement.closest("#modal") !== null), `${locale}: the keyboard stays in the class`);
await page.click(`${M} [data-do=capacity]`);
await page.fill(`${M} [name=capacity]`, "2");
await page.fill(`${M} [name=reason]`, "One more mat");
await page.click(`${M} [type=submit]`);
await toastOf(t("capacity_saved"));
await page.waitForSelector(`${M} [data-do=assign]`);
check(await page.locator(`${M} [data-do=assign]`).count() === 1 && page.url().includes("tab=waitlist"), `${locale}: a free spot can only be given to who can take it, and the tab is still open`);
await page.click(`${M} [data-do=assign-next]`);
await page.locator(`${D} [type=submit]`).last().click();
await toastOf(t("assigned"));
await page.waitForFunction(() => document.querySelectorAll("#modal ol > li").length === 1);
check(await queue() === "Waiting Without", `${locale}: the first one who could take it has the spot`);
await page.click(`${M} [data-do=join]`);
await pick("Overlap Client");
await page.click(`${M} [type=submit]`);
await page.waitForFunction((word) => document.querySelector("#modal [type=submit]").textContent === word, t("replace"));
check((await text(`${M} [data-alert]`)).includes(title.beside), `${locale}: an overlapping waitlist is named`);
await page.click(`${M} [type=submit]`);
await toastOf(t("joined"));
await page.waitForFunction(() => document.querySelectorAll("#modal ol > li").length === 2);
check(await queue() === "Waiting Without,Overlap Client", `${locale}: replaced and added`);
await page.goBack();
await go(`schedule/date=${tomorrow}`);
await ready();
check(!(await text("#schedule-list")).includes(locale === "ar" ? "بار ملغى" : "Cancelled Barre"), `${locale}: a cancelled class is not in the list`);

// ─── A class that changes under someone ───────────────────────────────
await go(`schedule/date=${tomorrow}/99999999`);
await toastOf(words["operations_ui.records.place_missing"]);
await ready();
check(page.url().endsWith(`date=${tomorrow}`), `${locale}: a class that is gone leads back to its day`);

// ─── A phone, and dark ────────────────────────────────────────────────
await page.setViewportSize({ width: 360, height: 760 });
await openClass(today, title.now);
check(await overflow() === 0, `${locale}: a class fits on a phone`);
await shot("phone-class");
await page.click(`${M} [data-do=walkin]`);
await page.waitForSelector(`${M} [role=combobox]`);
check(await overflow() === 0, `${locale}: walk-ins fit on a phone`);
await page.keyboard.press("Escape");
await openClass(tomorrow, title.full);
await page.click(`${M} [data-tab-key=waitlist]`);
await page.waitForSelector(`${M} ol`);
check(await overflow() === 0, `${locale}: the waitlist fits on a phone`);
await shot("phone-waitlist");
await page.evaluate(() => document.documentElement.classList.add("dark"));
await shot("phone-dark");
await page.keyboard.press("Escape");
await ready();
check(await overflow() === 0, `${locale}: the day fits on a phone`);
await shot("phone-day");

// ─── A browser in another part of the world ───────────────────────────
const far = await browser.newContext({ timezoneId: "Pacific/Auckland", storageState: await context.storageState() });
const abroad = await far.newPage();
await abroad.goto(`${BASE}/admin/operations#schedule`);
await ready(abroad);
check(abroad.url().endsWith(`date=${today}`), `${locale}: today is the studio's day, wherever the browser is`);
await far.close();

await finish();
