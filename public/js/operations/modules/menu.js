// public/js/operations/modules/menu.js

/** <details data-menu>, in the header and in rows: one open at a time, closed by a press elsewhere or Esc. */
export function initMenus() {
    const open = () => document.querySelectorAll('details[data-menu][open]');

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
