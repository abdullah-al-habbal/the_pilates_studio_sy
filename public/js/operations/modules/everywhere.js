// public/js/operations/modules/everywhere.js
//
// What can be opened above any other place: { name: (place, id) => … }, see shared/place.js.

import { openRates } from "./rate-modal.js";
import { askForLink } from "./shared/richtext.js";

export const everywhere = { rates: openRates, link: askForLink };
