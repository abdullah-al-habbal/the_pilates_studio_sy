// public/js/operations/modules/theme.js
//
// The theme itself is set before the first paint (components/operations/head); this only changes and remembers it.
export function initTheme() {
    document.getElementById('theme-toggle')?.addEventListener('click', () => {
        const dark = document.documentElement.classList.toggle('dark');
        localStorage.setItem('operations-theme', dark ? 'dark' : 'light');
    });
}
