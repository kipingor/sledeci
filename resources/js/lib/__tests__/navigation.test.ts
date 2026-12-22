import { describe, expect, it } from 'vite-plus/test';
import { findActive, navGroups, visibleNavGroups } from '@/lib/navigation';

const titles = (access: Record<string, boolean>) =>
    visibleNavGroups(access).flatMap((group) => group.items.map((item) => item.title));

describe('navigation', () => {
    it('hides links a role would be refused', () => {
        const sales = titles({ '*': true, '@admin': false, leads: true, payroll: false, invoices: false, hr: false, users: false, 'audit-logs': false });

        expect(sales).toContain('Leads');
        expect(sales).not.toContain('Payroll');
        expect(sales).not.toContain('Invoices');
        expect(sales).not.toContain('Company settings');
    });

    it('shows only the dashboard to a user without a role', () => {
        expect(titles({ '*': false, dashboard: true })).toEqual(['Dashboard']);
    });

    it('picks the longest matching page, so sub-pages get their own link', () => {
        const all = visibleNavGroups({ '*': true, '@admin': true });

        expect(findActive(all, '/hr/leave?page=2')?.item.title).toBe('Leave');
        expect(findActive(all, '/hr/staff/5')?.page.title).toBe('Staff');
        expect(findActive(all, '/projects/at-risk')?.page.title).toBe('At risk');
        expect(findActive(all, '/projects/12')?.page.title).toBe('All projects');
    });

    it('hides modules the business turned off', () => {
        const all = { '*': true, '@admin': true };
        const groups = visibleNavGroups(all, ['payroll', 'stock']);
        const shown = groups.flatMap((group) => group.items.map((item) => item.title));

        expect(shown).not.toContain('Payroll');
        expect(shown).not.toContain('Inventory');
        expect(shown).toContain('Point of sale');
        expect(shown).toContain('Dashboard');
        expect(visibleNavGroups(all, ['stock', 'pos']).map((group) => group.label)).not.toContain('Stock');
    });

    it('keeps the sidebar short', () => {
        expect(navGroups.flatMap((group) => group.items).length).toBeLessThanOrEqual(30);
    });
});
