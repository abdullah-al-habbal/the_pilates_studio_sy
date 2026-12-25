// public/js/operations/modules/shared/links.js
//
// The part of the address after "#" never reaches the server. The ways through it (another language, signing in) carry it
// along: a browser keeps it over a redirect. Also used by the sign-in page.

export function keepPlaceInLinks() {
    // Asked at the moment of the press: the place changes while the page stays.
    document.addEventListener("click", ({ target }) => {
        const link = target.closest?.("a[data-keep-place]");
        if (link) link.hash = location.hash;
    }, true);
    document.addEventListener("submit", ({ target }) => {
        if (target.matches("[data-keep-place]")) target.action = target.action.split("#")[0] + location.hash;
    }, true);
}
