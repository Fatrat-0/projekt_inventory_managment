import { test } from 'node:test';
import assert from 'node:assert/strict';
import { planningInstant, budapestLocalMinute } from '../../resources/js/components/planning-time.js';
import { formatBusinessTime } from '../../resources/js/components/business-time.js';

for (const zone of ['UTC', 'Europe/Budapest', 'America/New_York']) {
    test(`Hungarian timestamps are independent of process timezone ${zone}`, () => {
        const previous = process.env.TZ;
        process.env.TZ = zone;
        try {
            assert.equal(formatBusinessTime('2026-01-05T07:03:00Z'), '2026.01.05. 08:03');
            assert.equal(formatBusinessTime('2026-07-15T22:30:00Z'), '2026.07.16. 00:30');
            assert.equal(formatBusinessTime('2026-03-29T00:59:59Z'), '2026.03.29. 01:59');
            assert.equal(formatBusinessTime('2026-03-29T01:00:00Z'), '2026.03.29. 03:00');
            assert.equal(formatBusinessTime('2026-10-25T00:30:00Z'), '2026.10.25. 02:30');
            assert.equal(formatBusinessTime('2026-10-25T01:30:00Z'), '2026.10.25. 02:30');
            assert.equal(formatBusinessTime('2026-07-16T00:30:00+02:00'), '2026.07.16. 00:30');
            assert.equal(planningInstant('2026-03-29T02:30'), null);
            assert.equal(planningInstant('2026-10-25T02:30'), null);
            assert.equal(planningInstant('2026-01-05T08:03'), '2026-01-05T08:03:00+01:00');
            assert.equal(planningInstant('2026-07-16T00:30'), '2026-07-16T00:30:00+02:00');
            assert.equal(budapestLocalMinute('2026-10-25T00:30:00Z'), '2026-10-25T02:30');
            assert.equal(budapestLocalMinute('2026-10-25T01:30:00Z'), '2026-10-25T02:30');

        } finally { if (previous === undefined) delete process.env.TZ; else process.env.TZ = previous; }
    });
}
test('missing, invalid, DATE and offsetless values are not interpreted as browser-local instants', () => {
    for (const value of [null, '', 'not-a-date', '2026-13-15T08:00:00Z', '2026-01-05', '2026-01-05 08:03:00']) {
        assert.equal(formatBusinessTime(value), '—');
    }
    assert.equal(formatBusinessTime(null, ''), '');
});
