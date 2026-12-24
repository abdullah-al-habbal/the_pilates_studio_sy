// public/js/operations/guest.js: the sign-in page.
import { initTheme } from './modules/theme.js';
import { initHeaderMenus } from './modules/header-menu.js';
import { initPasswordToggles } from './modules/password-toggle.js';

initTheme();
initHeaderMenus();
initPasswordToggles();

// One click, one try. A page restored by the Back button must be usable again.
const form = document.getElementById('login-form');
const submit = form?.querySelector('[type="submit"]');
form?.addEventListener('submit', () => { submit.disabled = true; });
window.addEventListener('pageshow', () => { if (submit) submit.disabled = false; });
