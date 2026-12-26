export interface RunwayInvoice {
    id: number;
    number: string;
    client: string;
    amount: number;
    /** Days from today to the due date; negative means late. */
    day: number;
    href: string;
    reminder: { channel: 'message' | 'email'; to: string } | null;
    reminded_at: string | null;
}

export interface RunwayBill {
    id: string;
    label: string;
    detail: string;
    amount: number;
    day: number;
    href: string;
}

export interface Runway {
    currency: string;
    today: string;
    days: number;
    balance: number | null;
    unposted: boolean;
    invoices: RunwayInvoice[];
    bills: RunwayBill[];
    payroll_included: boolean;
    monthly_spending: number;
    can_act: boolean;
    unconverted: number;
}

/** Where the user has moved payments to: invoice id → day, or null for "don't count it". */
export type Plan = Record<number, number | null>;

export interface Step {
    key: string;
    day: number;
    /** Positive comes in, negative goes out. */
    amount: number;
    label: string;
    invoice?: RunwayInvoice;
    bill?: RunwayBill;
    /** Balance just before and just after this step. */
    from: number;
    to: number;
}

export interface Projection {
    steps: Step[];
    /** Balance at the end of each day, index 0 = today. */
    closing: number[];
    lowest: { day: number; amount: number };
    /** First day the money is below zero, or null. */
    runsOut: number | null;
}

/** A late invoice counts only once the user says when it will be paid. */
export function payDay(invoice: RunwayInvoice, plan: Plan): number | null {
    if (invoice.id in plan) return plan[invoice.id];
    return invoice.day >= 0 ? invoice.day : null;
}

export function project(runway: Runway, balance: number, plan: Plan, withSpending: boolean): Projection {
    const daily = withSpending ? runway.monthly_spending / 30 : 0;
    const events: Omit<Step, 'from' | 'to'>[] = [
        // Bills before payments on the same day: the cautious order.
        ...runway.bills.map((bill) => ({ key: bill.id, day: bill.day, amount: -bill.amount, label: bill.label, bill })),
        ...runway.invoices.flatMap((invoice) => {
            const day = payDay(invoice, plan);
            return day === null ? [] : [{ key: `inv-${invoice.id}`, day, amount: invoice.amount, label: invoice.client, invoice }];
        }),
    ].filter((e) => e.day <= runway.days);

    const steps: Step[] = [];
    const closing: number[] = [];
    let money = balance;
    for (let day = 0; day <= runway.days; day++) {
        if (day > 0) money -= daily;
        for (const event of events.filter((e) => e.day === day)) {
            steps.push({ ...event, from: money, to: money + event.amount });
            money += event.amount;
        }
        closing.push(money);
    }

    const amount = Math.min(...closing);
    const below = closing.findIndex((value) => value < 0);
    return { steps, closing, lowest: { day: closing.indexOf(amount), amount }, runsOut: below === -1 ? null : below };
}

/**
 * The fewest late invoices that would keep the money above zero if they were paid the day before it runs out.
 * Prefers one invoice, the smallest that is enough. Null when even all of them would not be.
 */
export function rescue(runway: Runway, balance: number, plan: Plan, withSpending: boolean): { invoices: RunwayInvoice[]; plan: Plan } | null {
    const { runsOut } = project(runway, balance, plan, withSpending);
    if (runsOut === null) return null;

    const late = runway.invoices.filter((i) => payDay(i, plan) === null).sort((a, b) => a.amount - b.amount);
    const attempt = (invoices: RunwayInvoice[]) => {
        const next = { ...plan, ...Object.fromEntries(invoices.map((i) => [i.id, Math.max(0, runsOut - 1)])) };
        return project(runway, balance, next, withSpending).runsOut === null ? { invoices, plan: next } : null;
    };

    for (const invoice of late) {
        const found = attempt([invoice]);
        if (found) return found;
    }
    const largestFirst = late.reverse();
    for (let n = 2; n <= largestFirst.length; n++) {
        const found = attempt(largestFirst.slice(0, n));
        if (found) return found;
    }
    return null;
}
