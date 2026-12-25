// public/js/operations/guest.js: the sign-in page.
import { initTheme } from './modules/theme.js';
import { initMenus } from './modules/menu.js';
import { initPasswordToggles } from './modules/password-toggle.js';
import { keepPlaceInLinks } from './modules/shared/links.js';

initTheme();
initMenus();
initPasswordToggles();
keepPlaceInLinks();

// One click, one try. A page restored by the Back button must be usable again.
const form = document.getElementById('login-form');
const submit = form?.querySelector('[type="submit"]');
form?.addEventListener('submit', (event) => {
    if (submit.getAttribute('aria-busy') === 'true') event.preventDefault();
    submit.setAttribute('aria-busy', 'true');
});
window.addEventListener('pageshow', () => submit?.removeAttribute('aria-busy'));
