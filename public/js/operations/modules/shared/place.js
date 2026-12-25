// public/js/operations/modules/shared/place.js
//
// The address says where in the panel someone is, down to the dialog on top and its step. So refresh, Back, Forward and
// a copied link all show the same place. Everything that opens goes through here; nothing else writes the address.
//
//   #clients/filter=best_seller&page=2/12/refund-order:5
//    screen  how its list was left     | |
//                       the client ────┘ └──── the dialog opened from there
//
// A place is a name, with an id after a colon when it needs one (a bare number is the record itself), and then how it was
// left: `step=review&page=2`. Only positions and ids belong here. Names, phones, amounts and notes never do: what is
// typed is kept by draft.js. An address only ever opens a place. It never does anything.

import { common, problemText } from "./text.js";
import { toast } from "./toast.js";

/** The places that are open: the screen first, the one on top last. */
const open = [];
/** What the address asks for beyond them. Each is opened when the one before has said what it can open. */
let asked = [];
/** { open(place): false when there is no such screen, first, everywhere: routes that work from every place }. */
let panel = null;

const own = (routes, name) => (routes && Object.hasOwn(routes, name) ? routes[name] : null);
/** Gone, or not for this account. */
const isMissing = (error) => [403, 404, 410].includes(error?.status);

const watchers = [];
/** fold.js: runs when Back or Forward has changed how a place that stays open was left. */
export const onRestored = (watcher) => watchers.push(watcher);

export class Place {
    /** What can be opened from here: { name: (place, id) => … }. */
    #routes = null;
    #shown = deferred();
    /** The dialog that shows it, if one does. */
    dialog = null;
    /** Runs when Back or Forward changes how this place was left. */
    onParams = null;
    /** The step of the browser's history that opened it; null when it came with the address. */
    entry = undefined;

    constructor(name, params, parent) {
        Object.assign(this, { name, params, path: parent ? `${parent.path}/${name}` : name });
        const [kind, id] = /^\d+$/.test(name) ? ["id", name] : name.split(":");
        Object.assign(this, { kind, id: id === undefined ? null : Number(id) });
    }

    get isOpen() {
        return open.includes(this);
    }

    /** Settles once it is on the page, or is not going to be. */
    get shown() {
        return this.#shown.promise;
    }

    // ─── What opens from here ────────────────────────────────────────────

    /** Says what can be opened from here, and goes on with the address if it asks for more. */
    opens(routes) {
        this.#routes = routes;
        if (open.at(-1) === this) next();
    }

    route(kind) {
        return own(this.#routes, kind) ?? own(panel.everywhere, kind);
    }

    get isReady() {
        return this.#routes !== null;
    }

    /** What a button does that opens something: go("refund"), go(12), go("bulk-delete", { ids: "4,7" }). */
    go(name, params = {}) {
        if (!this.isOpen) return Promise.resolve();
        const above = open[open.indexOf(this) + 1];
        if (above?.name === String(name)) return above.shown; // Pressed twice.
        if (above) drop(open.indexOf(above));
        asked = [{ name: String(name), params: clean(params), isNew: true }];
        next();
        const top = open.at(-1);

        return top === this ? Promise.resolve() : top.shown;
    }

    // ─── How it was left ─────────────────────────────────────────────────

    /** Changes some of it; an empty value takes it out. `push` leaves a step for Back. */
    set(changes, { push = false } = {}) {
        this.params = clean({ ...this.params, ...changes });
        if (this.isOpen) write(push);
    }

    /** All of it at once, except what is unfolded: for a list, whose filters come and go. */
    replace(params, options) {
        const { folds } = this.params;
        this.params = {};
        this.set({ ...params, folds }, options);
    }

    /** To an earlier step: Back itself, when that is where it leads. */
    back(changes) {
        const before = this.params;
        this.params = clean({ ...before, ...changes });
        const hash = hashOf(wanted());
        this.params = before;
        if (step.before === hash) return history.back();
        this.set(changes, { push: true });
        this.onParams?.(this.params);
    }

    // ─── Leaving ─────────────────────────────────────────────────────────

    /** Back to where it was opened from. */
    close() {
        const at = open.indexOf(this);
        if (at > 0) goUp(at);
    }

    /** Comes back to this place, drawn anew: something in it was changed. */
    refresh() {
        const at = open.indexOf(this);
        if (at < 1) return;
        if (open[at + 1]) goUp(at + 1, false);
        redraw();
    }

    /** It cannot be shown: a calm word, and what is behind it still works. */
    fail(error = null) {
        if (!this.isOpen) return;
        this.close();
        toast(error && !isMissing(error) ? problemText(error, common("load_failed")) : common("place_missing"), "info");
    }

    /** Loads what it shows. Undefined when that is no longer wanted. `onFailed` can offer to try again. */
    async load(request, onFailed = null) {
        try {
            const answer = await request();
            return this.isOpen ? answer : undefined;
        } catch (error) {
            if (!this.isOpen) return undefined;
            if (onFailed && !isMissing(error)) onFailed(error);
            else this.fail(error);
            return undefined;
        }
    }

    /** Told by the dialog that shows it, or by a screen that has drawn itself. */
    isShownBy(dialog) {
        this.dialog = dialog;
        this.#shown.resolve();
    }

    /** Only for the functions below. */
    settle() {
        this.#shown.resolve();
    }
}

function deferred() {
    const all = {};
    all.promise = new Promise((resolve) => { all.resolve = resolve; });

    return all;
}

const clean = (params) => Object.fromEntries(Object.entries(params).map(([name, value]) => [name, String(value ?? "")]).filter(([, value]) => value !== ""));

/** The one on top: what opens from "everywhere" opens above it. */
export const topPlace = () => open.at(-1);
export const openPlaces = () => [...open];

/** What the address should say: also what is still being opened, so that a refresh meanwhile loses nothing. */
const wanted = () => [...open, ...asked.filter(({ isNew }) => !isNew)];

// ─── Opening ─────────────────────────────────────────────────────────────

/** The next place the address asks for, once the one on top can open it. */
function next() {
    const parent = open.at(-1);
    if (!asked.length || (parent && !parent.isReady)) return;
    const { name, params, isNew = false, entry = null } = asked.shift();
    const place = new Place(name, params, parent);
    const show = parent ? parent.route(place.kind) : panel.open;
    if (!isNew) place.entry = entry;
    if (show) open.push(place);
    if (show && isNew) write(true);
    if (show && show(place, place.id) !== false) return;

    // An old link, or one to something this account may not open.
    asked = [];
    if (show) open.pop();
    toast(common("place_missing"), "info");
    if (open.length) return write();
    asked = [{ name: panel.first, params: {} }];
    next();
    write();
}

/** Its content was replaced by what is closed now, or is out of date. */
function redraw() {
    const { name, params, entry } = open.pop();
    asked = [{ name, params, entry }, ...asked];
    next();
}

/** Takes away everything from `at` up. Answers whether the place that is on top now has to be drawn again. */
function drop(at) {
    const gone = open.splice(at);
    asked = [];
    const left = new Set(open.map(({ dialog }) => dialog));
    gone.reverse().forEach((place) => {
        place.settle();
        if (place.dialog && !left.has(place.dialog)) place.dialog.close();
    });
    if (at > 0 && gone.length) document.dispatchEvent(new CustomEvent("operations:left", { detail: gone.at(-1) }));
    const { dialog = null } = open.at(-1) ?? {};

    return Boolean(dialog) && gone.some((place) => place.dialog === dialog);
}

function goUp(at, mayRedraw = true) {
    const [lowest] = open.slice(at);
    const isReplaced = drop(at);
    const places = wanted();
    const hash = hashOf(places);
    settled(() => {
        // Back to before it was opened, so that closing leaves no trace. A place that came with the address has no before.
        if (Number.isInteger(lowest.entry) && lowest.entry > 0 && lowest.entry <= step.index) travel(lowest.entry - 1, lowest.entry - 1 - step.index, hash);
        else put(hash, places, false);
    });
    if (isReplaced && mayRedraw) redraw();
}

/** Told by a dialog that was closed. When its content is discarded for another place, that place is on its way. */
export function dialogClosed(dialog, isOnTheWay) {
    const at = open.findIndex((place) => place.dialog === dialog);
    if (at < 1) return;
    isOnTheWay ? drop(at) : goUp(at);
}

/** Opens a screen as new, also when it is the one already open. */
export function visit(name) {
    if (location.hash !== `#${name}`) return settled(() => { location.hash = name; });
    if (!leave(0, () => visit(name)).isDone) return;
    asked = [{ name, params: {} }];
    next();
}

// ─── The address ─────────────────────────────────────────────────────────

const written = ({ name, params }) => [name, new URLSearchParams(params).toString()].filter(Boolean).join("/");
const hashOf = (places) => {
    const text = places.map(written).filter(Boolean).join("/");

    return text && `#${text}`;
};

function readAddress() {
    // A page of its own (one class) has no screen in its address: the page is the first place.
    const places = panel.first ? [] : [{ name: "", params: {} }];
    location.hash.slice(1).split("/").filter(Boolean).forEach((part) => {
        if (!part.includes("=")) places.push({ name: decoded(part), params: {} });
        else if (places.length) Object.assign(places.at(-1).params, clean(Object.fromEntries(new URLSearchParams(part))));
    });

    return places.length ? places : [{ name: panel.first, params: {} }];
}

function decoded(text) {
    try {
        return decodeURIComponent(text);
    } catch {
        return text;
    }
}

/**
 * What the browser remembers with each step of its history: `index` counts them; `trail` says which one opened each
 * place, so that closing can go back to before it; `before` is the address one step back.
 */
let step = { index: 0, trail: [], before: null };

const write = (push = false) => {
    const places = wanted();
    const hash = hashOf(places);
    settled(() => put(hash, places, push));
};

function put(hash, places, push) {
    const trail = () => places.map(({ entry }) => entry ?? null);
    if (push && hash !== location.hash) {
        const index = step.index + 1;
        places.forEach((place) => { if (place instanceof Place && place.entry === undefined) place.entry = index; });
        step = { index, trail: trail(), before: location.hash };
        history.pushState(step, "", hash || location.pathname + location.search);
    } else {
        step = { ...step, trail: trail() };
        history.replaceState(step, "", hash || location.pathname + location.search);
    }
}

// history.go() arrives later. Until then nothing else may touch the address.
let travelling = null;
const waiting = [];

/** Runs `then` once the address says what is on the page. */
export function settled(then) {
    travelling ? waiting.push(then) : then();
}

function travel(index, distance, hash) {
    travelling = { hash, index, link: null, timer: setTimeout(arrive, 1000) };
    history.go(distance);
}

/** A link pressed meanwhile would be undone by the arrival: it is followed after it. */
function onTheWay() {
    if (history.state?.trail && history.state.index === travelling.index) arrive();
    else travelling.link = location.hash;
}

function arrive() {
    const { hash, timer, link } = travelling;
    clearTimeout(timer);
    travelling = null;
    step = history.state?.trail ? history.state : step;
    // The list behind may have changed meanwhile: what is on the page counts.
    if (location.hash !== hash) history.replaceState(step, "", hash || location.pathname + location.search);
    while (!travelling && waiting.length) waiting.shift()();
    if (link !== null) settled(() => { location.hash = link; });
}

/**
 * Closes everything from `keep` up, the one on top first. It stops where something typed would be lost: the form asks,
 * and `proceed` runs if the person discards it. isReplaced: what is on top now has to be drawn again.
 */
function leave(keep, proceed) {
    let isReplaced = false;
    while (open.length > keep) {
        const { dialog } = open.at(-1);
        if (dialog && !dialog.mayLeave(proceed)) return { isDone: false, isReplaced };
        isReplaced = drop(open.length - 1);
    }

    return { isDone: true, isReplaced };
}

/** Back, Forward, a link or an address typed by hand. */
function follow() {
    // A step this page has not made itself comes after the one we are on.
    if (!history.state?.trail) history.replaceState({ index: step.index + 1, trail: [], before: hashOf(open) }, "");
    const landed = history.state;
    const distance = landed.index - step.index;
    const target = readAddress().map((place, at) => ({ ...place, entry: landed.trail[at] ?? null }));
    let keep = 0;
    while (keep < open.length && keep < target.length && open[keep].name === target[keep].name) keep++;

    const { isDone, isReplaced } = leave(keep, () => (distance ? history.go(distance) : follow()));
    if (!isDone) {
        // Unsaved work: the address goes back to where it was, and the form asks first.
        if (distance) travel(step.index, -distance, hashOf(open));
        return;
    }
    step = landed;
    open.forEach((place, at) => {
        if (JSON.stringify(place.params) === JSON.stringify(target[at].params)) return;
        place.params = target[at].params;
        if (isReplaced && at === open.length - 1) return;
        place.onParams?.(place.params);
        watchers.forEach((watcher) => watcher(place));
    });
    asked = target.slice(keep);
    isReplaced ? redraw() : next();
}

export function startPlaces(options) {
    panel = { everywhere: {}, first: null, ...options };
    // A refresh keeps what the browser remembers; a new address has nothing to go back to.
    step = history.state?.trail ? history.state : { index: 0, trail: [], before: null };
    addEventListener("popstate", () => (travelling ? onTheWay() : follow()));
    // Some browsers do not tell the first one about a link within the page.
    addEventListener("hashchange", () => travelling || location.hash === hashOf(wanted()) || follow());
    asked = readAddress().map((place, at) => ({ ...place, entry: step.trail[at] ?? null }));
    next();
    write();
}
