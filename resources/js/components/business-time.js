// Human display only. Machine ISO/epoch values and datetime-local planning inputs stay untouched.
const zone = typeof document === 'undefined' ? 'Europe/Budapest'
    : document.querySelector('meta[name="display-timezone"]')?.content || 'Europe/Budapest';
const formatter = new Intl.DateTimeFormat('hu-HU', {
    timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit',
    hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
});

export function formatBusinessTime(value, unknown = '—') {
    if (value == null || value === '') return unknown;
    // Never interpret a SQL wall-clock string or a DATE using the browser's own timezone.
    if (!(value instanceof Date) && (typeof value !== 'string'
        || !/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d{1,6})?)?(?:Z|[+-]\d{2}:\d{2})$/.test(value))) return unknown;
    const instant = value instanceof Date ? value : new Date(value.replace(' ', 'T'));
    if (!Number.isFinite(instant.getTime())) return unknown;
    const parts = Object.fromEntries(formatter.formatToParts(instant).map(part => [part.type, part.value]));
    return `${parts.year}.${parts.month}.${parts.day}. ${parts.hour}:${parts.minute}`;
}
