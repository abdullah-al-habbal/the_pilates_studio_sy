// What every browser script needs: a Chrome page with the CSS and pictures of this run, checks, screenshots, sign-in.
import { createRequire } from "node:module";
import fs from "node:fs";
import path from "node:path";

export const { BASE, BUILD, STORAGE, PLAYWRIGHT_DIR, CHROME, SHOTS } = process.env;
const { chromium } = createRequire(path.resolve(PLAYWRIGHT_DIR) + "/")("playwright-core");

/** Starts Chrome. `name` begins the names of the screenshots; `fullPage` can depend on the screenshot's name. */
export async function start(name, { width = 1440, height = 1000, timeout = 20_000, fullPage = false } = {}) {
    const browser = await chromium.launch({ executablePath: CHROME, headless: true });
    const context = await browser.newContext({ viewport: { width, height } });

    // The CSS and fonts of this working tree and the pictures of the temporary storage, instead of the project's own.
    const assets = path.join(BUILD, "assets");
    const css = fs.readFileSync(path.join(assets, fs.readdirSync(assets).find((file) => /^operations-.*\.css$/.test(file))));
    await context.route("**/build/assets/*", (route) => {
        const name = path.basename(new URL(route.request().url()).pathname);
        if (/^operations-.*\.css$/.test(name)) return route.fulfill({ contentType: "text/css", body: css });
        return fs.existsSync(path.join(assets, name)) ? route.fulfill({ path: path.join(assets, name) }) : route.continue();
    });
    await context.route("**/storage/**", (route) => {
        const file = path.join(STORAGE, decodeURIComponent(new URL(route.request().url()).pathname.replace("/storage/", "")));
        return fs.existsSync(file) ? route.fulfill({ body: fs.readFileSync(file) }) : route.fulfill({ status: 404 });
    });

    // Nothing outside is asked for: the panel needs nothing from another server (checked in finish()), and the website's
    // fonts and scripts would only make these scripts as slow as those servers.
    const outside = new Set();
    await context.route((url) => !url.href.startsWith(BASE) && /^https?:$/.test(url.protocol), (route) => {
        if (route.request().frame().url().match(/\/admin(?!\/scheduler)/)) outside.add(new URL(route.request().url()).host);
        return route.abort();
    });

    const pageErrors = [];
    const untranslated = new Set();
    const broken = new Set();
    // Every tab is watched, also one a script opens later.
    context.on("page", (tab) => {
        tab.setDefaultTimeout(timeout);
        tab.on("pageerror", (error) => tab.url().includes("/admin") && pageErrors.push(error.message)); // The website misses its blocked scripts.
        tab.on("console", (message) => message.text().startsWith("broken ") && broken.add(message.text().slice(7)));
        tab.on("console", (message) => message.text().startsWith("untranslated ") && untranslated.add(message.text().slice(13)));
    });
    const page = await context.newPage();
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
            await tab.goto(`${BASE}/admin/login`);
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
            check(outside.size === 0, `the panel asks no other server ${[...outside].join(", ")}`);
            check(pageErrors.length === 0, `no script errors ${pageErrors.join(" | ")}`);
            await browser.close();
            console.log(`${name}: ${passed} passed, ${failed} failed`);
            process.exit(failed ? 1 : 0);
        },
    };
}
