// Started by run.sh as screens:en and screens:ar. Every records screen, its form and its details fit a phone and a desktop.
import { BASE, start } from "./harness.mjs";

const locale = process.argv[2] ?? "en";
const { page, check, shot, overflow, signIn, finish } = await start("screens", { fullPage: (name) => !name.includes("dialog") });

const D = "#records-dialog";
const idle = () => page.waitForFunction(() => document.querySelector("#records-summary")?.textContent && !document.querySelector("#records-list[aria-busy]"));
const closed = () => page.waitForFunction((d) => !document.querySelector(d)?.open, D);

await signIn();

const open = async (locale, screen) => {
    await page.goto(`${BASE}/locale/${locale}`);
    await page.goto(`${BASE}/admin/operations#${screen}`);
    await page.reload();
    await idle();
};

await page.setViewportSize({ width: 375, height: 800 });
await open(locale, "instructors");
const screens = await page.locator("[data-tab][data-records]").evaluateAll((buttons) => buttons.map((button) => button.dataset.tab));
check(screens.length > 10, `${screens.length} screens to visit`);
for (const screen of screens) {
    await open(locale, screen);
    check((await overflow()) === 0, `${locale} ${screen}: the list fits a phone`);
    await shot(`phone-${locale}-${screen}`);
    if (await page.locator("[data-do=add]").count()) {
        await page.click("[data-do=add]");
        await page.waitForSelector(`${D} form`);
        check((await overflow()) === 0, `${locale} ${screen}: the form fits a phone`);
        await page.click(`${D} [data-close]`);
        await closed();
    }
    if (await page.locator("[data-do=view]").count()) {
        await page.locator("[data-do=view]").first().click();
        await page.waitForSelector(`${D} [data-close]`);
        check((await overflow()) === 0, `${locale} ${screen}: the details fit a phone`);
        await page.locator(`${D} [data-close]`).first().click();
        await closed();
    }
}

await page.setViewportSize({ width: 1440, height: 1000 });
for (const screen of screens) {
    await open(locale, screen);
    check((await overflow()) === 0, `${locale} ${screen}: fits a desktop`);
    await shot(`desktop-${locale}-${screen}`);
}

await finish();
