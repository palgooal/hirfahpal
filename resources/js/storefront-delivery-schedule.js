/**
 * FE-DEL-01: the checkout's requested delivery schedule — one date and one preferred time slot for the parent order,
 * inherited by every vendor sub-order. Draws the month calendar, the slot availability and the summaries
 * ([data-selected-schedule], [data-vendor-schedule]); storefront-checkout.js asks it to validate before confirming.
 *
 * The configuration is the section's data-schedule-config (storefront/checkout/index.blade.php):
 *   mode 'live'    — backend data; the fields are named and submitted, and `required` is enforced on confirm.
 *   mode 'preview' — local environment only: the dates come from the temporary mock module (loaded on demand, never in
 *                    live mode), nothing is submitted and nothing blocks the order.
 *
 * Dates are local calendar days as 'YYYY-MM-DD' strings; the backend remains the authority for every date.
 */

export const SLOT_KEYS = ['morning', 'afternoon', 'evening'];

const COPY = {
    ar: {
        none: 'لم يتم الاختيار بعد',
        pickSlot: 'اختر الفترة المفضلة',
        pickDate: 'اختر يوم التوصيل',
        inherit: 'يتبع موعد الطلب',
        error: 'اختر يوم التوصيل والفترة المفضلة قبل تأكيد الطلب.',
        errorDate: 'اختر يوم التوصيل قبل تأكيد الطلب.',
        errorSlot: 'اختر الفترة المفضلة للتوصيل قبل تأكيد الطلب.',
        unavailable: 'غير متاح',
        selected: 'مختار',
        slots: { morning: 'صباحاً', afternoon: 'بعد الظهر', evening: 'مساءً' },
    },
    en: {
        none: 'Not selected yet',
        pickSlot: 'Choose a preferred time slot',
        pickDate: 'Choose a delivery day',
        inherit: 'Follows the order schedule',
        error: 'Choose a delivery day and a preferred time slot before confirming the order.',
        errorDate: 'Choose a delivery day before confirming the order.',
        errorSlot: 'Choose a preferred time slot before confirming the order.',
        unavailable: 'Unavailable',
        selected: 'Selected',
        slots: { morning: 'Morning', afternoon: 'Afternoon', evening: 'Evening' },
    },
};

const DAY_BASE = 'relative flex aspect-square min-h-9 w-full items-center justify-center rounded-xl border text-sm font-semibold leading-5 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-olive/40';
const DAY_CLASSES = {
    available: `${DAY_BASE} cursor-pointer border-line bg-surface text-ink hover:border-olive/60 hover:bg-olive/5`,
    selected: `${DAY_BASE} cursor-pointer border-olive bg-olive text-surface shadow-card`,
    unavailable: `${DAY_BASE} cursor-not-allowed border-dashed border-muted/40 bg-transparent text-muted/70 line-through`,
    outside: `${DAY_BASE} cursor-not-allowed border-transparent bg-transparent text-muted/40`,
};

const pad = (value) => String(value).padStart(2, '0');
const toIso = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
const fromIso = (iso) => {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso || '');
    // Noon avoids a daylight-saving shift moving the day.
    return match ? new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]), 12) : null;
};
const addDays = (date, days) => new Date(date.getFullYear(), date.getMonth(), date.getDate() + days, 12);
const monthKey = (date) => date.getFullYear() * 12 + date.getMonth();

export function initDeliverySchedule(section) {
    if (!section) return null;

    let config;
    try {
        config = JSON.parse(section.dataset.scheduleConfig || '{}');
    } catch {
        return null;
    }

    const lang = (document.documentElement.lang || 'ar').toLowerCase().startsWith('ar') ? 'ar' : 'en';
    const copy = COPY[lang];
    const separator = lang === 'ar' ? '، ' : ', ';
    const isRtl = getComputedStyle(section).direction === 'rtl';
    const locale = `${document.documentElement.lang || 'ar'}-u-ca-gregory-nu-latn`;
    const longDate = new Intl.DateTimeFormat(locale, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    const monthTitle = new Intl.DateTimeFormat(locale, { month: 'long', year: 'numeric' });

    const el = {
        month: section.querySelector('[data-calendar-month]'),
        prev: section.querySelector('[data-calendar-prev]'),
        next: section.querySelector('[data-calendar-next]'),
        weekdays: section.querySelector('[data-calendar-weekdays]'),
        nav: section.querySelector('[data-calendar-nav]'),
        grid: section.querySelector('[data-calendar-grid]'),
        loading: section.querySelector('[data-schedule-loading]'),
        empty: section.querySelector('[data-schedule-empty]'),
        legend: section.querySelector('[data-calendar-legend]'),
        dateInput: section.querySelector('[data-schedule-date]'),
        slots: Array.from(section.querySelectorAll('[data-schedule-slot]')),
        error: section.querySelector('[data-schedule-error]'),
    };

    const state = {
        ready: false,
        earliest: null,
        latest: null,
        unavailable: new Set(),
        slotAvailable: Object.fromEntries(SLOT_KEYS.map((key) => [key, true])),
        required: Boolean(config.required),
        month: null,
        focusIso: null,
        date: null,
        listeners: [],
    };

    const isSelectable = (iso) => Boolean(state.earliest && state.latest)
        && iso >= toIso(state.earliest) && iso <= toIso(state.latest) && !state.unavailable.has(iso);

    const selectedSlot = () => el.slots.find((input) => input.checked && !input.disabled)?.value || '';

    function summaryText() {
        const slot = selectedSlot();
        const date = state.date ? longDate.format(fromIso(state.date)) : '';
        if (date && slot) return `${date} — ${copy.slots[slot]}`;
        if (date) return `${date} — ${copy.pickSlot}`;
        if (slot) return `${copy.slots[slot]} — ${copy.pickDate}`;
        return copy.none;
    }

    function renderSummaries() {
        const text = summaryText();
        document.querySelectorAll('[data-selected-schedule]').forEach((node) => { node.textContent = text; });
        const complete = Boolean(state.date && selectedSlot());
        document.querySelectorAll('[data-vendor-schedule]').forEach((node) => { node.textContent = complete ? text : copy.inherit; });
        if (el.dateInput) el.dateInput.value = state.date || '';
        state.listeners.forEach((listener) => listener(api.getSelection()));
    }

    function renderWeekdays() {
        // Saturday first, as the local week runs.
        const saturday = new Date(2026, 0, 3, 12);
        const short = new Intl.DateTimeFormat(locale, { weekday: 'short' });
        const narrow = new Intl.DateTimeFormat(locale, { weekday: 'narrow' });
        el.weekdays.replaceChildren(...Array.from({ length: 7 }, (_, index) => {
            const day = addDays(saturday, index);
            const cell = document.createElement('span');
            const mobile = document.createElement('span');
            const wide = document.createElement('span');
            // The full names only when the calendar itself is wide enough (container query), else one letter.
            mobile.className = '@md:hidden';
            mobile.textContent = narrow.format(day);
            wide.className = 'hidden @md:inline';
            wide.textContent = short.format(day);
            cell.className = 'min-w-0';
            cell.append(mobile, wide);
            return cell;
        }));
    }

    function dayButton(date) {
        const iso = toIso(date);
        const inRange = iso >= toIso(state.earliest) && iso <= toIso(state.latest);
        const blocked = state.unavailable.has(iso);
        const selected = state.date === iso;
        const button = document.createElement('button');
        button.type = 'button';
        button.dataset.date = iso;
        button.textContent = String(date.getDate());
        const label = longDate.format(date);

        if (selected) {
            button.className = DAY_CLASSES.selected;
            button.setAttribute('aria-pressed', 'true');
            button.setAttribute('aria-label', `${label}${separator}${copy.selected}`);
        } else if (inRange && !blocked) {
            button.className = DAY_CLASSES.available;
            button.setAttribute('aria-pressed', 'false');
            button.setAttribute('aria-label', label);
        } else {
            button.className = blocked && inRange ? DAY_CLASSES.unavailable : DAY_CLASSES.outside;
            button.disabled = true;
            button.setAttribute('aria-label', `${label}${separator}${copy.unavailable}`);
        }
        button.tabIndex = iso === state.focusIso ? 0 : -1;
        return button;
    }

    function renderCalendar() {
        const first = new Date(state.month.getFullYear(), state.month.getMonth(), 1, 12);
        const daysInMonth = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate();
        const leading = (first.getDay() + 1) % 7;

        // The roving tab stop: the selected day in this month, else its first selectable day.
        const monthDays = Array.from({ length: daysInMonth }, (_, index) => toIso(addDays(first, index)));
        if (!monthDays.includes(state.focusIso) || !isSelectable(state.focusIso)) {
            state.focusIso = monthDays.includes(state.date) ? state.date : (monthDays.find(isSelectable) || null);
        }

        const cells = Array.from({ length: leading }, () => {
            const spacer = document.createElement('span');
            spacer.setAttribute('aria-hidden', 'true');
            return spacer;
        });
        monthDays.forEach((iso) => cells.push(dayButton(fromIso(iso))));
        el.grid.replaceChildren(...cells);

        el.month.textContent = monthTitle.format(first);
        el.prev.disabled = monthKey(first) <= monthKey(state.earliest);
        el.next.disabled = monthKey(first) >= monthKey(state.latest);
    }

    function setMonth(date, focusIso = null) {
        state.month = new Date(date.getFullYear(), date.getMonth(), 1, 12);
        if (focusIso) state.focusIso = focusIso;
        renderCalendar();
    }

    function renderSlots() {
        el.slots.forEach((input) => {
            const available = state.slotAvailable[input.value] !== false;
            input.disabled = !available;
            if (!available) input.checked = false;
            const option = input.closest('[data-slot-option]');
            option?.querySelector('[data-slot-unavailable]')?.toggleAttribute('hidden', available);
        });
    }

    function clearError() {
        el.error.classList.add('hidden');
        el.error.textContent = '';
        section.classList.remove('border-[#A13D2B]/40');
    }

    function showError(message) {
        el.error.textContent = message;
        el.error.classList.remove('hidden');
        section.classList.add('border-[#A13D2B]/40');
    }

    function setLoading(loading) {
        el.loading.classList.toggle('hidden', loading === false);
        el.loading.classList.toggle('grid', loading !== false);
        el.grid.classList.toggle('hidden', loading !== false);
        el.grid.classList.toggle('grid', loading === false);
        section.setAttribute('aria-busy', loading ? 'true' : 'false');
    }

    function setEmpty(empty) {
        el.empty.hidden = !empty;
        el.grid.classList.toggle('hidden', empty);
        el.grid.classList.toggle('grid', !empty);
        el.legend.classList.toggle('hidden', empty);
        el.nav.classList.toggle('hidden', empty);
        el.weekdays.classList.toggle('hidden', empty);
        el.slots.forEach((input) => {
            if (empty) {
                input.checked = false;
                input.disabled = true;
            }
        });
    }

    /** Apply schedule data (from the backend in live mode, from the mock in preview) and draw it. */
    function load(data) {
        state.earliest = fromIso(data.earliestDate);
        state.latest = fromIso(data.latestDate);
        state.unavailable = new Set(data.unavailableDates || []);
        state.required = Boolean(data.required);
        (data.slots || []).forEach((slot) => { if (SLOT_KEYS.includes(slot.key)) state.slotAvailable[slot.key] = slot.available !== false; });
        state.ready = true;

        renderWeekdays();
        renderSlots();
        setLoading(false);

        if (!state.earliest || !state.latest || state.latest < state.earliest) {
            setEmpty(true);
            renderSummaries();
            return;
        }

        let firstSelectable = null;
        for (let day = state.earliest; day <= state.latest; day = addDays(day, 1)) {
            if (isSelectable(toIso(day))) { firstSelectable = day; break; }
        }
        if (!firstSelectable) {
            setEmpty(true);
            renderSummaries();
            return;
        }

        setEmpty(false);
        // A date restored from the previous submission is kept only if it is still selectable.
        state.date = isSelectable(data.selectedDate) ? data.selectedDate : null;
        const calendarStart = fromIso(data.calendarStartDate);
        setMonth(state.date ? fromIso(state.date) : (calendarStart || firstSelectable), state.date || toIso(firstSelectable));
        renderSummaries();
    }

    function selectDate(iso) {
        if (!isSelectable(iso)) return;
        state.date = iso;
        state.focusIso = iso;
        renderCalendar();
        el.grid.querySelector(`[data-date="${iso}"]`)?.focus();
        clearError();
        renderSummaries();
    }

    function moveFocus(fromIsoDate, step) {
        // Moves by `step` days to the next selectable day, within the schedule window.
        let day = addDays(fromIso(fromIsoDate), step);
        while (day >= state.earliest && day <= state.latest) {
            const iso = toIso(day);
            if (isSelectable(iso)) {
                if (monthKey(day) !== monthKey(state.month)) setMonth(day, iso);
                state.focusIso = iso;
                renderCalendar();
                el.grid.querySelector(`[data-date="${iso}"]`)?.focus();
                return;
            }
            day = addDays(day, step > 0 ? 1 : -1);
        }
    }

    el.grid.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-date]');
        if (button && !button.disabled) selectDate(button.dataset.date);
    });

    el.grid.addEventListener('keydown', (event) => {
        const button = event.target.closest('button[data-date]');
        if (!button) return;
        const forward = isRtl ? 'ArrowLeft' : 'ArrowRight';
        const backward = isRtl ? 'ArrowRight' : 'ArrowLeft';
        const steps = { [forward]: 1, [backward]: -1, ArrowDown: 7, ArrowUp: -7 };
        if (event.key in steps) {
            event.preventDefault();
            moveFocus(button.dataset.date, steps[event.key]);
        }
    });

    el.prev.addEventListener('click', () => setMonth(new Date(state.month.getFullYear(), state.month.getMonth() - 1, 1, 12)));
    el.next.addEventListener('click', () => setMonth(new Date(state.month.getFullYear(), state.month.getMonth() + 1, 1, 12)));

    el.slots.forEach((input) => input.addEventListener('change', () => {
        clearError();
        renderSummaries();
    }));

    const api = {
        mode: config.mode,
        getSelection: () => ({ date: state.date, slot: selectedSlot() || null }),
        isComplete: () => Boolean(state.date && selectedSlot()),
        summaryText,
        onChange(listener) { state.listeners.push(listener); },
        /** True when the order may be confirmed. Only live mode with `required` ever blocks. */
        validate() {
            if (!state.required || api.isComplete()) return true;
            const message = !state.date && !selectedSlot() ? copy.error : (!state.date ? copy.errorDate : copy.errorSlot);
            showError(message);
            section.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'center' });
            return false;
        },
        setLoading,
        load,
    };

    renderSummaries();

    if (config.mode === 'live') {
        load(config);
    } else if (config.mode === 'preview') {
        // TEMPORARY: preview data only, in its own chunk so it never ships into the live flow.
        import('./storefront-delivery-schedule-mock.js').then(({ mockScheduleData }) => {
            const data = mockScheduleData(config);
            if (data) load(data); // null keeps the loading state (?schedule_preview=loading)
        });
    }

    return api;
}
