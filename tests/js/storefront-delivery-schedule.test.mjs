import { test } from 'node:test';
import assert from 'node:assert/strict';
import { initDeliverySchedule } from '../../resources/js/storefront-delivery-schedule.js';

class Element {
    constructor() { this.dataset = {}; this.classList = { add() {}, remove() {}, toggle() {} }; this.children = []; this.handlers = {}; }
    setAttribute() {}
    addEventListener(name, handler) { this.handlers[name] = handler; }
    replaceChildren(...children) { this.children = children; }
    append(...children) { this.children.push(...children); }
    querySelector() { return null; }
    focus() {}
    scrollIntoView() {}
}

test('calendar loads without time slots and accepts the first available delivery date', () => {
    const hooks = Object.fromEntries(['month', 'prev', 'next', 'weekdays', 'nav', 'grid'].map(name => [`data-calendar-${name}`, new Element()]));
    for (const name of ['loading', 'empty', 'date', 'error']) hooks[`data-schedule-${name}`] = new Element();
    hooks['data-calendar-legend'] = new Element();
    const section = new Element();
    section.dataset.scheduleConfig = JSON.stringify({ mode: 'live', required: true, earliestDate: '2026-12-25', latestDate: '2027-02-23', calendarStartDate: '2026-12-22', unavailableDates: ['2026-12-22', '2026-12-23', '2026-12-24'] });
    section.querySelector = selector => hooks[selector.slice(1, -1)];
    globalThis.document = { documentElement: { lang: 'en' }, createElement: () => new Element(), querySelectorAll: () => [] };
    globalThis.getComputedStyle = () => ({ direction: 'ltr' });
    globalThis.window = { matchMedia: () => ({ matches: true }) };
    const schedule = initDeliverySchedule(section);
    const days = hooks['data-calendar-grid'].children;
    const blocked = days.find(day => day.dataset.date === '2026-12-24');
    const available = days.find(day => day.dataset.date === '2026-12-25');
    assert.equal(blocked.disabled, true);
    assert.ok(available && !available.disabled);
    assert.equal(schedule.validate(), false);
    available.closest = () => available;
    hooks['data-calendar-grid'].handlers.click({ target: available });
    assert.equal(schedule.validate(), true);
    assert.equal(hooks['data-schedule-date'].value, '2026-12-25');
});
