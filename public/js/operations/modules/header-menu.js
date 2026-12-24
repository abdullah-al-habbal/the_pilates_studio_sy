// public/js/operations/modules/header-menu.js

/** <details> menus in the header: only one open at a time, closed by a click elsewhere or Esc. */
export function initHeaderMenus() {
    const open = () => document.querySelectorAll('details[data-header-menu][open]');

    document.addEventListener('click', (event) => {
        open().forEach((menu) => {
            // A button inside may have been redrawn by its own click: then it is no longer in the page.
            if (event.target.isConnected && !menu.contains(event.target)) menu.open = false;
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        open().forEach((menu) => {
            const hadFocus = menu.contains(document.activeElement);
            menu.open = false;
            if (hadFocus) menu.querySelector('summary').focus();
        });
    });
}
