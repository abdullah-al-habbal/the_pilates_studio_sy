// What every browser script needs: a Chrome page with the CSS and pictures of this run, checks, screenshots, sign-in.
import { createHash } from "node:crypto";
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

export const { BASE, BUILD, STORAGE, PLAYWRIGHT_DIR, CHROME, SHOTS } = process.env;
const { chromium } = createRequire(path.resolve(PLAYWRIGHT_DIR) + "/")("playwright-core");

/** Starts Chrome. `name` begins the names of the screenshots; `fullPage` can depend on the screenshot's name. */
export async function start(name, { width = 1440, height = 1000, timeout = 20_000, fullPage = false } = {}) {
    const browser = await chromium.launch({ executablePath: CHROME, headless: true });
    const context = await browser.newContext({ viewport: { width, height } });

    // The CSS of this working tree and the pictures of the temporary storage, instead of the project's own.
    const assets = path.join(BUILD, "assets");
    const css = fs.readFileSync(path.join(assets, fs.readdirSync(assets).find((file) => /^operations-.*\.css$/.test(file))));
    await context.route("**/build/assets/operations-*.css", (route) => route.fulfill({ contentType: "text/css", body: css }));
    await context.route("**/storage/**", (route) => {
        const file = path.join(STORAGE, decodeURIComponent(new URL(route.request().url()).pathname.replace("/storage/", "")));
        return fs.existsSync(file) ? route.fulfill({ body: fs.readFileSync(file) }) : route.fulfill({ status: 404 });
    });

    // Fonts, the calendar and the website's pictures come from outside: each is asked for once per run, not once per page
    // (OUTSIDE: a folder that keeps them for the next run, when those servers are slow or away).
    await context.route(/^https:/, async (route) => {
        const kept = path.join(process.env.OUTSIDE || BUILD, `outside-${createHash("md5").update(route.request().url()).digest("hex")}`);
        if (!fs.existsSync(kept)) {
            const ask = () => route.fetch({ timeout: 8_000 }).catch(() => null);
            const response = await ask() ?? await ask();
            if (!response?.ok()) return route.continue().catch(() => {});
            // Written aside first: another script may be reading it.
            const aside = `${kept}.${process.pid}.${Math.random()}`;
            fs.writeFileSync(aside, JSON.stringify({ contentType: response.headers()["content-type"], body: (await response.body()).toString("base64") }));
            fs.renameSync(aside, kept);
        }
        const { contentType, body } = JSON.parse(fs.readFileSync(kept, "utf8"));
        return route.fulfill({ contentType, headers: { "access-control-allow-origin": "*" }, body: Buffer.from(body, "base64") }).catch(() => {});
    });

    const page = await context.newPage();
    page.setDefaultTimeout(timeout);
    const pageErrors = [];
    page.on("pageerror", (error) => pageErrors.push(error.message));
    // A text without a translation shows its key: remembered by whatever puts it on the page.
    await context.addInitScript(() => {
        const look = () => {
            const key = document.body?.innerText.match(/(dashboard|operations_ui)\.[\w.]+/)?.[0];
            if (key) console.debug(`untranslated ${key}`);
            const broken = document.body?.innerText.match(/.{0,20}(?:\bNaN\b|\bundefined\b|Invalid Date|\[object |\bnull\b).{0,20}/)?.[0];
            if (broken) console.debug(`broken ${location.href} ${document.contentType} ${broken}`);
        };
        addEventListener("DOMContentLoaded", () => { look(); setInterval(look, 300); });
    });
    const untranslated = new Set();
    const broken = new Set();
    page.on("console", (message) => message.text().startsWith("broken ") && broken.add(message.text().slice(7)));
    page.on("console", (message) => message.text().startsWith("untranslated ") && untranslated.add(message.text().slice(13)));

    let passed = 0;
    let failed = 0;
    const check = (condition, text) => {
        condition ? passed++ : failed++;
        console.log(`${condition ? "ok  " : "FAIL"} ${text}`);
    };

    return {
        browser,
        context,
        page,
        check,
        shot: async (shotName) => SHOTS && page.screenshot({
            path: path.join(SHOTS, `${name}-${shotName}.png`),
            fullPage: typeof fullPage === "function" ? fullPage(shotName) : fullPage,
        }),

        /** Elements that stick out of the open dialog, or of the page's content when no dialog is open. */
        overflow: () => page.evaluate(() => {
            const root = document.querySelector("dialog[open]") ?? document.querySelector("#tab-content-container");
            const box = root.getBoundingClientRect();
            return [...root.querySelectorAll("*")].filter((el) => {
                const r = el.getBoundingClientRect();
                return !el.closest(".overflow-x-auto, .sr-only") && r.width > 1 && (r.right > box.right + 1 || r.left < box.left - 1);
            }).length;
        }),

        /** Shows an error message the way every module does. */
        toast: (message) => page.evaluate(async (text) => (await import("/js/operations/modules/shared/toast.js")).toast(text, "error"), message),

        async signIn(email = "main@example.test", tab = page) {
            await tab.goto(`${BASE}/admin/login`, { timeout: 40_000 }); // The first page also waits for the files from outside.
            // Says what came instead, when it is not the sign-in page.
            await tab.fill("input[type=email]", email).catch(async () => { throw new Error(`No sign-in page: ${(await tab.locator("body").innerText()).slice(0, 400)}`); });
            await tab.fill("input[type=password]", "password");
            await tab.click("button[type=submit]");
            await tab.waitForURL((url) => !url.pathname.includes("login"));
        },

        /** The last line of every script. The exit code is 1 if anything failed. */
        async finish() {
            check(untranslated.size === 0, `every text is translated ${[...untranslated].join(", ")}`);
            check(broken.size === 0, `no value is broken ${[...broken].join(" | ")}`);
            check(pageErrors.length === 0, `no script errors ${pageErrors.join(" | ")}`);
            await browser.close();
            console.log(`${name}: ${passed} passed, ${failed} failed`);
            process.exit(failed ? 1 : 0);
        },
    };
}
