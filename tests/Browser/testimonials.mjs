// Started by run.sh. Operations → Testimonials on a phone and a desktop, in English and Arabic.
import { BASE, start } from "./harness.mjs";

const { page, check, shot, overflow, signIn, finish } = await start("testimonials", { timeout: 20_000, fullPage: (name) => !name.includes("dialog") });

const D = "#testimonials-dialog";
const cards = page.locator("#testimonials-list li");
const idle = () => page.waitForFunction(() => document.querySelector("#testimonials-list li, #testimonials-list p") && !document.querySelector("#testimonials-list[aria-busy]"));
const closed = () => page.waitForFunction((d) => !document.querySelector(d)?.open, D);
const names = () => page.locator("#testimonials-list h3").allInnerTexts();
const waitNames = (expected) => page.waitForFunction((x) => [...document.querySelectorAll("#testimonials-list h3")].map((el) => el.textContent).join("|") === x, expected.join("|"));

await signIn("browser@example.test");

const open = async (locale) => {
    await page.goto(`${BASE}/locale/${locale}`);
    await page.goto(`${BASE}/admin/operations#testimonials`);
    await page.reload();
    await page.waitForSelector("#testimonials-list li");
};

await open("en");
check((await cards.count()) === 3, "the three seeded testimonials are listed");
check(await page.locator("[data-do=up]").first().isDisabled(), "the first one cannot move up");
await shot("desktop-en");

const [first, second] = await names();
await page.locator("[data-do=down]").first().click();
await waitNames([second, first, (await names())[2]]);
check(true, "Move down changes the order");

await page.fill("#testimonials-search", "credit system");
await page.waitForFunction(() => document.querySelectorAll("#testimonials-list li").length === 1);
check((await page.locator("[data-do=up]").count()) === 0, "no order buttons while searching");
await page.fill("#testimonials-search", "");
await page.waitForFunction(() => document.querySelectorAll("#testimonials-list li").length === 3);

await page.click("[data-testimonial-add]");
await page.click(`${D} [type=submit]`);
check((await page.locator(`${D} [aria-invalid=true]`).count()) === 4, "empty name and quote are marked in both languages");
await page.fill(`${D} [data-name="name.en"]`, "Nour");
await page.keyboard.press("Escape");
check((await page.locator(D).evaluate((el) => el.open)) && (await page.locator(`${D} [data-discard]`).isVisible()), "Esc asks before losing typed text");
await page.fill(`${D} [data-name="name.ar"]`, "نور");
await page.fill(`${D} [data-name="quote.en"]`, "Friendly coaches.");
await page.fill(`${D} [data-name="quote.ar"]`, "مدربون لطفاء.");
await shot("dialog-desktop-en");
await page.click(`${D} [type=submit]`);
await closed();
check((await names()).at(-1) === "Nour", "the new testimonial is last");

const nour = page.locator("#testimonials-list li", { hasText: "Nour" });
await nour.locator("[data-do=toggle]").click();
await page.waitForFunction(() => document.querySelector("#testimonials-list li:last-child").textContent.includes("Hidden"));
check(true, "Hide takes it off the website");

await nour.locator("[data-do=edit]").click();
await page.fill(`${D} [data-name="role.en"]`, "Member since 2026");
await page.click(`${D} [type=submit]`);
await closed();
check((await nour.innerText()).includes("Member since 2026"), "an edit is saved");

await nour.locator("[data-do=delete]").click();
await page.waitForSelector("#confirm");
check(await page.evaluate(() => document.activeElement.hasAttribute("data-close")), "delete starts on Cancel");
await page.click("#confirm [type=submit]");
await page.waitForFunction(() => document.querySelectorAll("#testimonials-list li").length === 3);
check(true, "it is deleted");

await page.selectOption("#testimonials-sort", "newest");
await idle();
check((await page.locator("[data-do=up]").count()) === 0, "no order buttons when sorted by date");
await page.selectOption("#testimonials-sort", "order");
await idle();

await page.locator("#testimonials-list [data-select]").first().check();
await page.locator("[data-bulk=delete]").click();
check(await page.evaluate(() => document.activeElement.hasAttribute("data-close")), "deleting several starts on Cancel");
await page.click("#confirm [data-confirm-no]");
await page.waitForSelector("#confirm", { state: "detached" });
check((await cards.count()) === 3, "Cancel keeps them");
await page.locator("[data-select-all]").check();
check((await page.locator("#testimonials-list [data-select]:checked").count()) === 3, "Select all marks the page");
await page.locator("[data-select-all]").uncheck();
check((await page.locator("[data-bulk]").count()) === 0, "unselecting hides the actions");

await page.setViewportSize({ width: 375, height: 800 });
for (const locale of ["en", "ar"]) {
    await open(locale);
    await idle();
    check((await page.getAttribute("html", "dir")) === (locale === "ar" ? "rtl" : "ltr"), `${locale}: page direction`);
    check((await overflow()) === 0, `${locale}: the list fits a phone`);
    await shot(`phone-${locale}`);
    await page.locator("[data-do=edit]").first().click();
    await page.waitForSelector(`${D} form`);
    check((await overflow()) === 0, `${locale}: the form fits a phone`);
    await shot(`dialog-phone-${locale}`);
    await page.click(`${D} [data-close]`);
    await closed();
}

await page.setViewportSize({ width: 1440, height: 1000 });
await open("ar");
await shot("desktop-ar");
await page.click("[data-tab=settings]");
await page.waitForSelector("#settings-list [data-do=edit]");
check(true, "the Settings tab still opens after Testimonials");
for (const tab of ["clients", "store", "classes", "testimonials"]) {
    await page.click(`[data-tab=${tab}]`);
    await page.waitForTimeout(400);
}
await page.waitForSelector("#testimonials-list li");

await page.goto(`${BASE}/`, { waitUntil: "domcontentloaded" });
check((await page.locator("#testimonials blockquote").count()) === 3, "the website still shows the testimonials");
await finish();
