// public/js/operations/modules/pickers.js
//
// The calendar and the clock of every [data-operations-picker] field, also of the ones drawn later. The page keeps the
// value the server wants; the field shows it in the page's language. Without flatpickr the browser's own is used.

import { isArabic } from './shared/text.js';

const PICKER_SELECTOR = '[data-operations-picker]';

const locale = () => (isArabic() && window.flatpickr.l10ns.ar) || window.flatpickr.l10ns.default;
/** Like dateText() of shared/format.js. The Arabic short names of flatpickr are numbers. */
const dateFormat = () => (isArabic() ? 'j F Y' : 'j M Y');

function pickerOptions(type) {
    const common = {
        allowInput: true,
        altInput: true,
        disableMobile: true,
        locale: locale(),
        onReady(_dates, _value, instance) {
            const original = instance.input;
            const display = instance.altInput;
            if (!display) return;

            const describedBy = original.getAttribute('aria-describedby');
            if (original.hasAttribute('aria-label')) display.setAttribute('aria-label', original.getAttribute('aria-label'));
            const label = original.id
                ? document.querySelector(`label[for="${original.id}"]`)
                : null;

            if (original.id) {
                display.id = `${original.id}-display`;
            }

            if (describedBy) {
                display.setAttribute('aria-describedby', describedBy);
            }

            if (label && display.id) {
                label.htmlFor = display.id;
            }
        },
    };

    if (type === 'time') {
        return {
            ...common,
            enableTime: true,
            enableSeconds: false,
            noCalendar: true,
            time_24hr: false,
            dateFormat: 'H:i:S',
            altFormat: 'G:i K',
        };
    }

    if (type === 'datetime') {
        return {
            ...common,
            enableTime: true,
            enableSeconds: false,
            time_24hr: false,
            dateFormat: 'Y-m-d H:i:S',
            altFormat: `${dateFormat()}, G:i K`,
        };
    }

    return {
        ...common,
        enableTime: false,
        dateFormat: 'Y-m-d',
        altFormat: dateFormat(),
    };
}

function applyNativeFallback(input, type) {
    input.type = type === 'datetime' ? 'datetime-local' : type;

    if (type === 'time') {
        input.value = input.value.slice(0, 5);
    }

    if (type === 'datetime' && input.value.includes(' ')) {
        input.value = input.value.replace(' ', 'T').slice(0, 16);
    }
}

function initializePicker(input) {
    if (!(input instanceof HTMLInputElement) || input.dataset.pickerInitialized === 'true') {
        return null;
    }

    const type = input.dataset.operationsPicker;
    if (!['date', 'time', 'datetime'].includes(type)) return null;

    input.dataset.pickerInitialized = 'true';

    if (typeof window.flatpickr !== 'function') {
        applyNativeFallback(input, type);
        return null;
    }

    const options = pickerOptions(type);
    const minDate = input.dataset.minDate || input.min;
    const maxDate = input.dataset.maxDate || input.max;

    if (minDate) options.minDate = minDate;
    if (maxDate) options.maxDate = maxDate;
    // Outside an open dialog nothing can be pressed: there the calendar stays next to its field.
    options.static = input.closest('dialog') !== null;

    // The field is replaced by one that shows the date in words: the keyboard goes along, without opening the calendar.
    const hadFocus = document.activeElement === input;
    const picker = window.flatpickr(input, options);
    if (hadFocus) {
        picker.altInput?.focus({ preventScroll: true });
        picker.close();
    }

    return picker;
}

function initializePickers(root = document) {
    const inputs = [];

    if (root instanceof HTMLInputElement && root.matches(PICKER_SELECTOR)) {
        inputs.push(root);
    }

    if (typeof root.querySelectorAll === 'function') {
        inputs.push(...root.querySelectorAll(PICKER_SELECTOR));
    }

    inputs.forEach(initializePicker);
}

/**
 * Marks days in the calendar of one field. load(from, until) answers the marked days (Y-m-d) of what the calendar shows;
 * `label` says to screen readers what the mark means. Any day can be chosen, also while the marks are loading or when
 * they could not be loaded: then the calendar says so. Answers { forget }: for "Refresh".
 */
export function markDays(input, load, { label, failedText }) {
    initializePicker(input);
    const picker = input._flatpickr;
    if (!picker) return { forget: () => {} };

    const answers = new Map();
    let newest = 0;
    const word = document.createElement('p');
    word.setAttribute('role', 'status');
    word.className = 'hint empty:hidden px-3 pb-2 text-danger';
    picker.calendarContainer.append(word);

    const mark = async () => {
        const days = [...picker.days.children];
        const dayOf = ({ dateObj }) => picker.formatDate(dateObj, 'Y-m-d');
        const [from, until] = [dayOf(days[0]), dayOf(days.at(-1))];
        const request = ++newest;
        word.textContent = '';
        if (!answers.has(from)) answers.set(from, load(from, until));
        try {
            const marked = await answers.get(from);
            // The calendar draws its days anew with every month and choice.
            if (request === newest) [...picker.days.children].filter((day) => marked.includes(dayOf(day)) && !('marked' in day.dataset)).forEach((day) => {
                day.dataset.marked = '';
                day.setAttribute('aria-label', `${day.getAttribute('aria-label')}, ${label}`);
            });
        } catch {
            answers.delete(from);
            if (request === newest) word.textContent = failedText;
        }
    };
    ['onOpen', 'onMonthChange', 'onYearChange', 'onValueUpdate'].forEach((event) => picker.config[event].push(mark));

    return { forget: () => answers.clear() };
}

let observer = null;

export function observePickers() {
    initializePickers(document);

    if (observer !== null) return;

    observer = new MutationObserver((mutations) => {
        mutations.forEach((mutation) => {
            mutation.addedNodes.forEach((node) => {
                if (node instanceof Element) {
                    initializePickers(node);
                }
            });
        });
    });

    observer.observe(document.body, { childList: true, subtree: true });
}
