// public/js/operations/modules/shared/format.js
//
// How dates, times, money and numbers look. Digits are Latin in both languages, as in everything the server writes.

import { isArabic } from "./text.js";

const dates = (options) => new Intl.DateTimeFormat(isArabic() ? "ar-u-nu-latn" : "en-GB", options);

/** Keeps "5:48 AM" and "12.00 USD" in this order inside Arabic text, which would turn them around. */
const inOrder = (text) => (isArabic() ? `\u2066${text}\u2069` : text);

/** A date without a time belongs to no time zone: it is read as a local day, never as midnight in London. */
const parse = (value) => new Date(/^\d{4}-\d{2}-\d{2}$/.test(value) ? `${value}T00:00:00` : value);

const written = (value, options) => {
    const date = value ? parse(value) : null;

    return date && !Number.isNaN(date.getTime()) ? dates(options).format(date) : "—";
};

/** 25 Dec 2026 */
export const dateText = (value) => written(value, { day: "numeric", month: "short", year: "numeric" });

/** Friday, 25 December 2026 */
export const longDateText = (value) => written(value, { weekday: "long", day: "numeric", month: "long", year: "numeric" });

/** 25 Dec 2026, 9:05 AM */
export const dateTimeText = (value) => {
    const date = value ? parse(value) : null;

    return date && !Number.isNaN(date.getTime()) ? `${dateText(value)}${isArabic() ? "،" : ","} ${inOrder(timeText(`${date.getHours()}:${date.getMinutes()}`))}` : "—";
};

/** "09:05:00" as 9:05 AM. Some answers of the server are written like that already. */
export function timeText(value) {
    if (/[AP]M$/.test(value)) return value;
    const [hours, minutes = 0] = String(value ?? "").split(":").map(Number);
    if (!value || Number.isNaN(hours)) return "—";

    return `${hours % 12 || 12}:${String(minutes).padStart(2, "0")} ${hours >= 12 ? "PM" : "AM"}`;
}

export const timeRange = (from, to) => inOrder(`${timeText(from)} – ${timeText(to)}`);
export const dateRange = (from, to) => `${dateText(from)} – ${dateText(to)}`;

/** 45 days as "1 month, 2 weeks, 1 day", in the right plural of each language. */
export function daysText(total) {
    const language = isArabic() ? "ar-u-nu-latn" : "en";
    const parts = [["month", Math.floor(total / 30)], ["week", Math.floor((total % 30) / 7)], ["day", (total % 30) % 7]]
        .filter(([, count]) => count > 0)
        .map(([unit, count]) => new Intl.NumberFormat(language, { style: "unit", unit, unitDisplay: "long" }).format(count));

    return new Intl.ListFormat(language, { type: "unit" }).format(parts);
}

/** Today, or a given Date, as YYYY-MM-DD: what date fields hold. */
export const dayValue = (date = new Date()) =>
    [date.getFullYear(), String(date.getMonth() + 1).padStart(2, "0"), String(date.getDate()).padStart(2, "0")].join("-");

// ─── Numbers and money ───────────────────────────────────────────────────

/** "15000.5" as 15,000.5 */
export const grouped = (value) => {
    const [whole, fraction] = String(value ?? "").split(".");

    return whole.replace(/\B(?=(\d{3})+(?!\d))/g, ",") + (fraction ? `.${fraction}` : "");
};

/** "15000.00000000" as 15000, "0.90000000" as 0.9. For showing: what is stored and sent keeps every digit. */
export const plainRate = (rate) => {
    const text = String(rate ?? "");

    return text.includes(".") ? text.replace(/\.?0+$/, "") : text;
};

/** Arabic keyboards type ٠-٩ or ۰-۹. */
export const latinDigits = (text) => text.replace(/[٠-٩۰-۹]/g, (digit) => String(digit.charCodeAt(0) & 0xf));

/** Whole units only: anything that is not a digit is dropped while typing. */
export const wholeNumber = (text) => latinDigits(String(text)).replace(/\D/g, "");

const currencies = () => window.OperationsCurrencies ?? [];

/** 1,234.00 USD. A calculated amount keeps the decimals and the "≈" it has. In PHP: MoneyText. */
export function money(amount, code, decimals = currencies().find((currency) => currency.code === code)?.decimal_places ?? 0) {
    const [whole, fraction = ""] = String(amount).split(".");
    const isExact = /^-?[\d,]+$/.test(whole);

    return inOrder(`${grouped([whole, isExact ? fraction.padEnd(Number(decimals ?? 0), "0") : fraction].filter(Boolean).join("."))} ${code ?? ""}`.trim());
}

export const currencyById = (id) => currencies().find((currency) => currency.id === Number(id)) ?? null;
export const defaultCurrencyId = () => currencies()[0]?.id ?? null;

export const moneyIn = (amount, currencyId) => {
    const currency = currencyById(currencyId) ?? currencies()[0];

    return currency ? money(amount, currency.code, currency.decimal_places) : String(amount);
};

/** "Syrian pound — SYP (ل.س)" */
function currencyLabel(currency) {
    if (!currency) return "—";
    const name = currency.display_name || (typeof currency.name === "string" ? currency.name : currency.code);
    const identifier = `${currency.code} (${currency.symbol})`;

    return name === currency.code ? identifier : `${name} — ${identifier}`;
}

/** The options of a currency dropdown. */
export const currencyOptions = () => currencies().map((currency) => ({ value: currency.id, label: currencyLabel(currency) }));

/** A price in the base currency, in another one, at the current rate. */
export function fromBase(baseAmount, currencyId) {
    const rate = Number(currencyById(currencyId)?.exchange_rate ?? 0);
    const base = Number(baseAmount ?? 0);

    return rate > 0 && base > 0 ? Math.round(base * rate) : 0;
}
