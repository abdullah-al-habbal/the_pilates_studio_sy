// Started by run.sh. A class page: sessions and photos really can be managed from it, and toasts stay text.
import { BASE, start } from "./harness.mjs";

const { page, check, shot, toast, signIn, finish } = await start("classes", { fullPage: true });
const reloaded = (action) => Promise.all([page.waitForEvent("load"), action()]);
const rows = page.locator("#class-detail tbody tr");
const photos = page.locator("#class-detail ul img");

await signIn();

// ─── From the list to the class page ──────────────────────────────────
await page.goto(`${BASE}/locale/en`);
await page.goto(`${BASE}/admin/operations#classes`);
const row = page.locator("#classes-list tr", { hasText: "Reformer Foundations" });
await row.locator("summary").click();
await row.getByRole("link", { name: "View" }).click();
await page.waitForSelector("#class-detail");
await page.waitForLoadState("load");
const before = await rows.count();

// ─── Sessions: add, change, delete ────────────────────────────────────
await page.click("[data-do=session-add]");
await page.waitForSelector("#modal form");
await shot("session-form");
await reloaded(() => page.click("#modal [type=submit]"));
check((await rows.count()) === before + 1, "a session can be added");

await page.locator("[data-do=session-edit]").first().click();
await page.fill("#modal [name=total_spots]", "7");
await page.selectOption("#modal [name=status]", "completed");
await reloaded(() => page.click("#modal [type=submit]"));
const edited = page.locator("#class-detail tbody tr", { hasText: "Completed" });
check((await edited.count()) === 1 && (await edited.innerText()).includes("7"), "a session can be changed, to any status");

await edited.locator("[data-do=session-edit]").click();
check((await page.inputValue("#modal [name=status]")) === "completed", "the form keeps the stored status");
await page.keyboard.press("Escape");
await page.waitForSelector("#modal", { state: "hidden" });

await edited.locator("[data-do=session-delete]").click();
await reloaded(() => page.click("#confirm [type=submit]"));
check((await rows.count()) === before, "a session can be deleted");

// ─── Photos: add two, choose the main one, delete ─────────────────────
const png = Buffer.from("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhWmMIQAAAABJRU5ErkJggg==", "base64");
await page.click('[data-fold="class.photos"] > summary');
for (const name of ["one.png", "two.png"]) {
    await reloaded(() => page.setInputFiles("[data-image-upload]", { name, mimeType: "image/png", buffer: png }));
}
check((await photos.count()) === 2 && await photos.first().isVisible(), "two photos can be added, and they stay unfolded");
await reloaded(() => page.click("[data-do=photo-main]"));
check((await page.locator("[data-do=photo-main]").count()) === 1, "another photo can be made the main one");
await page.locator("[data-do=photo-delete]").first().click();
await reloaded(() => page.click("#confirm [type=submit]"));
check((await photos.count()) === 1, "a photo can be deleted");

// ─── Phones, Arabic ───────────────────────────────────────────────────
await page.setViewportSize({ width: 390, height: 844 });
await page.goto(`${BASE}/locale/ar`);
await page.waitForURL(/#folds=/); // The unfolded photos, written into the address once they are shown.
await page.goBack();
await page.reload();
await page.waitForSelector("#class-detail");
check((await page.getAttribute("html", "dir")) === "rtl", "the class page is right to left in Arabic");
check(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), "it fits a phone");
await shot("ar-phone");

// ─── Messages are text ────────────────────────────────────────────────
await toast('<img src="x" onerror="window.injected = 1">');
await page.waitForTimeout(300);
check(await page.evaluate(() => !window.injected && !document.querySelector("[data-toasts] img")), "a message is never read as markup");

await finish();
