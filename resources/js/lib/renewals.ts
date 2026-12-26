/** Dates are 'YYYY-MM-DD' and worked out in UTC. Mirrors RecurringInvoice::expiryFrom, which has the last word. */
const iso = (d: Date) => d.toISOString().slice(0, 10);

export function addDays(date: string, days: number): string {
    const d = new Date(date);
    d.setUTCDate(d.getUTCDate() + days);
    return iso(d);
}

function addMonths(date: string, months: number): string {
    const [y, m, day] = date.split('-').map(Number);
    const last = new Date(Date.UTC(y, m + months, 0)).getUTCDate();
    return iso(new Date(Date.UTC(y, m - 1 + months, Math.min(day, last))));
}

/** The period that is running today, for something that renews every `months` from `start`. */
export function currentPeriod(start: string, months: number, today: string) {
    let n = 1;
    while (addMonths(start, n * months) < today) n++;
    return {
        start: addMonths(start, (n - 1) * months),
        end: addMonths(start, n * months),
    };
}
