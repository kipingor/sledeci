import { describe, expect, it } from 'vite-plus/test';
import { project, rescue, type Runway, type RunwayInvoice } from '../cash-runway';

const invoice = (id: number, amount: number, day: number): RunwayInvoice => ({
    id, amount, day, number: `INV-${id}`, client: `Client ${id}`, href: '', reminder: null, reminded_at: null,
});
const runway = (over: Partial<Runway> = {}): Runway => ({
    currency: 'KES', today: '2026-12-26', days: 60, balance: 100, unposted: false, payroll_included: true,
    monthly_spending: 0, can_act: true, unconverted: 0,
    invoices: [invoice(1, 50, 10), invoice(2, 300, -5), invoice(3, 120, -20)],
    bills: [{ id: 'po-1', label: 'Supplier', detail: '', amount: 200, day: 10, href: '' }],
    ...over,
});

describe('cash runway', () => {
    it('counts invoices on their due date and leaves late ones out', () => {
        const p = project(runway(), 100, {}, true);
        expect(p.closing).toHaveLength(61);
        expect(p.closing[9]).toBe(100);
        expect(p.closing[10]).toBe(-50);
        expect(p.runsOut).toBe(10);
        expect(p.lowest).toEqual({ day: 10, amount: -50 });
        expect(p.steps.map((s) => s.key)).toEqual(['po-1', 'inv-1']);
    });

    it('moves a payment to the planned day, or drops it', () => {
        expect(project(runway(), 100, { 2: 3 }, true).runsOut).toBeNull();
        expect(project(runway(), 100, { 1: null }, true).closing[10]).toBe(-100);
    });

    it('spreads usual spending over the days, only when asked', () => {
        const r = runway({ monthly_spending: 30, bills: [], invoices: [] });
        expect(project(r, 100, {}, true).closing[60]).toBeCloseTo(40);
        expect(project(r, 100, {}, false).closing[60]).toBe(100);
    });

    it('suggests the smallest single late invoice that is enough', () => {
        const found = rescue(runway(), 100, {}, true);
        expect(found?.invoices.map((i) => i.id)).toEqual([3]);
        expect(found?.plan).toEqual({ 3: 9 });
    });

    it('combines invoices when one is not enough, and gives up when none are', () => {
        const bills = [{ id: 'po-1', label: 'Supplier', detail: '', amount: 550, day: 10, href: '' }];
        expect(rescue(runway({ bills }), 100, {}, true)?.invoices.map((i) => i.id)).toEqual([2, 3]);
        expect(rescue(runway({ bills: [{ ...bills[0], amount: 5000 }] }), 100, {}, true)).toBeNull();
        expect(rescue(runway({ bills: [] }), 100, {}, true)).toBeNull();
    });
});
