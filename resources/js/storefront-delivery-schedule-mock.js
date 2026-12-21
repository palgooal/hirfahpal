/**
 * FE-DEL-01 — TEMPORARY MOCK DATA. Delete this file once the backend passes $deliveryScheduling to the checkout view.
 *
 * Loaded only by storefront-delivery-schedule.js in 'preview' mode, which the checkout view enables only in the local
 * environment and only while the backend sends no schedule data. Nothing here is real availability, and the preview
 * never submits the schedule or blocks the order.
 *
 * The sample window starts at today + the longest *specified* preparation time + 1 sample delivery day, and lasts 30
 * days. It does NOT model the real rule (preparation start policy, per-vendor preparation, delivery duration, products
 * without a preparation time): that is the backend's earliest_date. A product without a preparation time cannot be
 * placed in a sample, so the checkout states beside the calendar that the specified time is not the order's maximum.
 *
 * Local query parameter ?schedule_preview= shows one state for review:
 *   loading      the skeleton stays (as while availability is being fetched)
 *   empty        no selectable day in the window
 *   unavailable  some days and the evening slot are unavailable
 *   required     the confirm button refuses an incomplete schedule (the live validation)
 */

const pad = (value) => String(value).padStart(2, '0');
const toIso = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
const addDays = (date, days) => new Date(date.getFullYear(), date.getMonth(), date.getDate() + days, 12);

export function mockScheduleData(config) {
    const state = config.previewState;
    if (state === 'loading') return null;

    const now = new Date();
    const today = new Date(now.getFullYear(), now.getMonth(), now.getDate(), 12);
    // Sample only: specified preparation days (null when none is specified) + 1 sample delivery day.
    const specifiedDays = config.preparationDays == null ? 0 : Math.max(0, Number(config.preparationDays));
    const earliest = addDays(today, specifiedDays + 1);
    const latest = addDays(earliest, 30);

    const data = {
        earliestDate: toIso(earliest),
        latestDate: toIso(latest),
        unavailableDates: [],
        slots: [
            { key: 'morning', available: true },
            { key: 'afternoon', available: true },
            { key: 'evening', available: true },
        ],
        required: state === 'required',
        selectedDate: null,
    };

    if (state === 'empty') {
        data.latestDate = data.earliestDate;
        data.unavailableDates = [data.earliestDate];
    }

    if (state === 'unavailable') {
        data.unavailableDates = [2, 5, 6, 12].map((offset) => toIso(addDays(earliest, offset)));
        data.slots[2].available = false;
    }

    return data;
}
