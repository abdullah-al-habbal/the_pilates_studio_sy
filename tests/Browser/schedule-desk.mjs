// Started by run.sh as schedule-desk:en or schedule-desk:ar. The Schedule screen when things go wrong or happen at once:
// a lost connection, somebody else at the same moment, a long list, and the ways that lead to a class from elsewhere.
import { BASE, start } from "./harness.mjs";

const locale = process.argv[2] ?? "en";
const { page, check, shot, signIn, finish } = await start(`schedule-desk-${locale}`, { timeout: 10_000 });
const M = "#modal";
const D = "dialog[open]";
await signIn();
await page.goto(`${BASE}/locale/${locale}`);
await page.goto(`${BASE}/admin/operations#schedule`);
const words = await page.evaluate(() => window.OperationsTranslations);
const t = (key, replace = {}) => Object.entries(replace).reduce((text, [name, value]) => text.replace(`:${name}`, value), words[`operations_ui.schedule.${key}`]);
const ready = () => page.waitForFunction(() => document.querySelector("#schedule-list [data-do=open], #schedule-list .empty") && !document.querySelector("#schedule-list[aria-busy], dialog[open] [aria-busy=true], dialog[open] [role=status].empty"));
const toastOf = (part) => page.locator(".toast", { hasText: part }).first().waitFor().then(() => true, () => false);
await ready();
const today = page.url().match(/date=([\d-]+)/)[1];
const dayAfter = (count) => new Date(Date.parse(today) + count * 86_400_000).toISOString().slice(0, 10);
const NAMES = { en: { long: "Long Now", spot: "Spot Open", full: "Full Tower", now: "Flow Now" }, ar: { long: "حصة طويلة", spot: "مقعد شاغر", full: "البرج الممتلئ", now: "تدفق الآن" } }[locale];
const row = (name) => page.locator("#schedule-list tr", { hasText: name });
const show = async (date, name) => {
    await page.goto("about:blank");
    await page.goto(`${BASE}/admin/operations#schedule/date=${date}`);
    await ready();
    await row(name).locator("[data-do=open]").click();
    await page.waitForSelector(`${M} [data-session]`);
    await ready();

    return page.locator(`${M} [data-session]`).getAttribute("data-session").then(Number);
};
/** Several requests at the same moment. Answers what came of each: "ok" or the status. */
const together = (method, calls) => page.evaluate(([name, all]) => Promise.all(all.map((call) => OperationsAPI[name](...call).then(() => "ok", (error) => error.status))), [method, calls]);
const peopleFor = (id, search) => page.evaluate(async ([session, text]) => (await OperationsAPI.findSchedulePeople(session, { for: "walkin", search: text })).data.map((user) => user.id), [id, search]);

// ─── A long class: the place on the screen stays ──────────────────────
await page.setViewportSize({ width: 390, height: 700 });
const long = await show(today, NAMES.long);
const scroller = () => page.evaluate(() => [...document.querySelectorAll("#modal, #modal *")].reduce((most, el) => Math.max(most, el.scrollTop), 0));
await page.locator(`${M} [data-seat]`, { hasText: "Long Guest F" }).scrollIntoViewIfNeeded();
const before = await scroller();
await page.locator(`${M} [data-seat]`, { hasText: "Long Guest F" }).locator("[data-do=attended]").click();
await toastOf(t("marked_attended", { name: "Long Guest F" }));
await ready();
check(before > 100 && Math.abs(await scroller() - before) < 80, `${locale}: marking does not move the list ${before} → ${await scroller()}`);
await page.setViewportSize({ width: 1440, height: 1000 });

// ─── Two at the same moment ───────────────────────────────────────────
const [one, two] = await peopleFor(long, "Paged Client");
const last = await together("addWalkIns", [[long, [one]], [long, [two]]]);
check([...last].sort().join() === "422,ok", `${locale}: the last spot is given once, also at the same moment ${last}`);
const marks = await page.evaluate(async (id) => (await OperationsAPI.getScheduleSession(id)).data, long);
check(marks.reserved === 9 && marks.free_spots === 0, `${locale}: never more than the capacity ${marks.reserved}`);
const seat = marks.seats.find((guest) => !guest.attendance).id;
const turned = await together("markAttendance", [[long, seat, "attended"], [long, seat, "missed"]]);
check([...turned].sort().join() === "422,ok", `${locale}: one seat is marked once ${turned}`);
const flow = await show(today, NAMES.now);
const twin = { fullname: "Twin Client", phone_number: "0988111222" };
const twins = await together("addNewWalkIn", [[flow, twin], [flow, twin]]);
check([...twins].sort().join() === "422,ok", `${locale}: the same new client is registered once ${twins}`);
check((await peopleFor(long, "0988111222")).length === 1, `${locale}: and is there once`);

// ─── Only some could be added ─────────────────────────────────────────
await page.route("**/walk-ins", (route) => route.fulfill({ status: 200, contentType: "application/json", body: JSON.stringify({ success: true, data: { added: [{ id: 1, name: "Fine" }], refused: [{ id: 2, name: "Blocked Person", reason: "Frozen." }] } }) }));
await page.click(`${M} [data-do=walkin]`);
await page.click(`${M} [role=combobox]`);
await page.locator(`${M} [role=option]`).first().click();
await page.click(`${M} [type=submit]`);
check(await toastOf("Blocked Person: Frozen."), `${locale}: who could not be added is named with the reason`);
await page.unroute("**/walk-ins");

// ─── A class that does not load ───────────────────────────────────────
await page.goto(`${BASE}/admin/operations#schedule/date=${today}`);
await page.reload();
await ready();
await page.route(`**/operations/schedule/${flow}`, (route) => route.abort());
await row(NAMES.now).locator("[data-do=open]").click();
await page.waitForSelector(`${D} [data-retry]`);
await page.unroute(`**/operations/schedule/${flow}`);
await page.click(`${D} [data-retry]`);
await page.waitForSelector(`${M} [data-session="${flow}"]`);
check(true, `${locale}: a class that did not load can be tried again`);

// ─── The filters ──────────────────────────────────────────────────────
await page.goto(`${BASE}/admin/operations#schedule/date=${today}`);
await page.reload();
await ready();
await page.selectOption("#schedule-category_id", { index: 1 });
await ready();
check(page.url().includes("category_id=") && await row(NAMES.now).count() === 1, `${locale}: filtered by category`);
await page.route("**/classes/options", (route) => route.abort());
await page.reload();
check(await toastOf(words["operations_ui.common.unreachable"]), `${locale}: filters that did not load say so`);
await page.unroute("**/classes/options");

// ─── The queue changes under someone ──────────────────────────────────
await page.goto(`${BASE}/admin/operations#schedule/date=${dayAfter(2)}`);
await page.reload();
await ready();
check((await row(NAMES.spot).innerText()).includes(t("urgent")) && (await row(NAMES.spot).innerText()).includes(t("waiting", { count: 1 })), `${locale}: an urgent spot and who waits are in the list`);
const spot = await show(dayAfter(2), NAMES.spot);
await page.click(`${M} [data-tab-key=waitlist]`);
await page.waitForSelector(`${M} ol > li`);
check((await page.innerText(`${M} [role=tabpanel]`)).includes(t("urgent")), `${locale}: and in the class`);
await shot("urgent");
await page.click(`${M} [data-do=remove]`);
await page.waitForSelector(`${D} [type=submit]`);
const entry = Number(page.url().match(/remove:(\d+)/)[1]);
await page.evaluate(([id, queued]) => OperationsAPI.removeFromWaitlist(id, queued), [spot, entry]);
await page.locator(`${D} [type=submit]`).last().click();
await page.waitForFunction((word) => [...document.querySelectorAll("dialog[open], .toast")].some((el) => el.innerText.includes(word)), await page.evaluate(async ([id, queued]) => OperationsAPI.removeFromWaitlist(id, queued).catch((error) => error.message), [spot, entry]));
check(true, `${locale}: somebody who was removed meanwhile: the reason is said`);
await page.keyboard.press("Escape");
await page.waitForFunction(() => !document.querySelector("#modal ol > li"));
check((await page.innerText(`${M} [role=tabpanel]`)).includes(t("waitlist_empty")), `${locale}: and the queue is read again`);

// ─── The ways that lead here ──────────────────────────────────────────
await page.goto(`${BASE}/admin/operations#clients/search=Waiting First`);
await page.reload();
await page.waitForFunction(() => document.querySelectorAll("#clients-list tr").length === 1);
await page.click("#clients-list [data-do=open]");
await page.locator(`${M} [data-do=waitlists]`).first().click();
await page.click(`${M} a[href*='#schedule/']`);
await page.waitForSelector(`${M} [data-session] ol`);
check((await page.innerText(M)).includes("Waiting First") && (await page.innerText(M)).includes(NAMES.full), `${locale}: a client's waitlist leads to the queue of that class`);

for (const [old, place] of [[`?date=${today}&session=${flow}`, `schedule/date=${today}/${flow}`], [`?date=${dayAfter(2)}&session=${spot}&tab=waitlist`, `schedule/date=${dayAfter(2)}/${spot}/tab=waitlist`], [`?date=${today}&session=${flow}&tab=walkin`, `schedule/date=${today}/${flow}/walkin`], ["", `schedule/date=${today}`]]) {
    await page.goto("about:blank");
    await page.goto(`${BASE}/admin/scheduler${old}`);
    await page.waitForFunction((hash) => location.hash === `#${hash}`, place).catch(() => {});
    await page.waitForSelector(old ? `${M} h2, ${M} h1, ${M} [data-session], ${M} form` : "#schedule-list [data-do=open]");
    check(page.url().endsWith(`/admin/operations#${place}`), `${locale}: the old address ${old || "/"} leads to ${page.url().split("#")[1]}`);
}

await finish();
