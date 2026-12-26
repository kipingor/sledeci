import { expect, it } from 'vite-plus/test';
import { addDays, currentPeriod } from '../renewals';

it('finds the period running today, without drifting off the 31st', () => {
    expect(currentPeriod('2026-12-27', 12, '2026-12-27')).toEqual({ start: '2026-12-27', end: '2027-12-27' });
    expect(currentPeriod('2023-03-10', 12, '2026-12-27')).toEqual({ start: '2026-03-10', end: '2027-03-10' });
    expect(currentPeriod('2026-01-31', 1, '2026-03-05')).toEqual({ start: '2026-02-28', end: '2026-03-31' });
    expect(addDays('2026-12-27', 14)).toBe('2027-01-10');
});
