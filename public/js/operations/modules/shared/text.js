// public/js/operations/modules/shared/text.js
//
// Words and safe markup. Texts come from resources/lang/*/dashboard.php; the ones every screen shares are in `records`.

export const esc = (value) =>
    String(value ?? "").replace(/[&<>"']/g, (c) => ({
        "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;",
    })[c]);

/** t = translator("store"); t("total") or t("results", { count: 3 }). */
export const translator = (section) => (key, replace = {}) =>
    Object.entries(replace).reduce(
        (text, [name, value]) => text.replace(`:${name}`, () => value),
        window.__(`operations_ui.${section}.${key}`),
    );

/** Save, cancel, delete, loading…: one text for one action, on every screen. */
export const common = translator("records");

export const isArabic = () => document.documentElement.lang.startsWith("ar");

/** The text in the page's language of a { en, ar } value. */
export const localized = (texts) => texts?.[isArabic() ? "ar" : "en"] || texts?.en || texts?.ar || "";

export const joined = (names) => names.join(isArabic() ? "، " : ", ");

/** 401, 419 and 403 need another action than "try again". Null for every other error. */
export function accessProblemHtml(error) {
    const link = ` <a href="/admin/login" target="_blank" rel="noopener" class="underline">${esc(common("sign_in"))}</a>`;

    return { 401: esc(common("session_expired")) + link, 419: esc(common("page_expired")), 403: esc(common("forbidden")) }[error?.status] ?? null;
}

/** One readable sentence for a failed request. */
export function problemText(error, fallback = common("errors.failed")) {
    const access = { 401: "session_expired", 419: "page_expired", 403: "forbidden" }[error?.status];
    const first = Object.values(error?.errors ?? {}).flat().find((message) => typeof message === "string");

    return access ? common(access) : first || error?.message || fallback;
}
