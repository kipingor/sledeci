import {
    Activity,
    Banknote,
    Boxes,
    Briefcase,
    Building2,
    CalendarDays,
    ClipboardCheck,
    Clock,
    FileBarChart,
    Folder,
    Handshake,
    Inbox,
    Landmark,
    LayoutGrid,
    type LucideIcon,
    MapPin,
    Megaphone,
    Package,
    PiggyBank,
    Receipt,
    ScrollText,
    Settings,
    Shield,
    ShoppingCart,
    Store,
    Target,
    UserCog,
    Users,
    Wallet,
    Workflow,
} from 'lucide-react';
import web from '@/routes/web';

/** One page. `module` is the config/access.php module (first route-name segment after "web."). */
export interface NavPage {
    title: string;
    href: string;
    module: string;
}

/** A sidebar link. Its first page is where it goes; all pages show as tabs on each other. */
export interface NavItem {
    title: string;
    icon: LucideIcon;
    pages: NavPage[];
}

export interface NavGroup {
    label: string;
    items: NavItem[];
}

export type NavAccess = Record<string, boolean>;

const page = (title: string, href: string, module: string): NavPage => ({ title, href, module });

export const navGroups: NavGroup[] = [
    {
        label: 'Home',
        items: [
            { title: 'Dashboard', icon: LayoutGrid, pages: [page('Dashboard', web.dashboard().url, 'dashboard')] },
            {
                title: 'Inbox',
                icon: Inbox,
                pages: [
                    page('Conversations', web.conversations.index().url, 'conversations'),
                    page('Emails', web.emails.index().url, 'emails'),
                ],
            },
            { title: 'Approvals', icon: ClipboardCheck, pages: [page('Approvals', web.approvals.index().url, 'approvals')] },
            { title: 'Follow-ups', icon: CalendarDays, pages: [page('Follow-ups', web.followUps.index().url, 'follow-ups')] },
        ],
    },
    {
        label: 'Sales',
        items: [
            {
                title: 'Leads',
                icon: Target,
                pages: [
                    page('Leads', web.leads.index().url, 'leads'),
                    page('Lead analytics', web.analytics.leads().url, 'analytics'),
                    page('Pipeline health', web.ai.pipelineHealth().url, 'ai'),
                ],
            },
            {
                title: 'Deals',
                icon: Handshake,
                pages: [
                    page('Opportunities', web.opportunities.index().url, 'opportunities'),
                    page('Pipelines', web.pipelines.index().url, 'pipelines'),
                    page('Performance', web.analytics.performance().url, 'analytics'),
                ],
            },
            {
                title: 'Clients',
                icon: Building2,
                pages: [
                    page('Clients', web.clients.index().url, 'clients'),
                    page('Contacts', web.contacts.index().url, 'contacts'),
                    page('Client reports', web.clientReports.index().url, 'client-reports'),
                ],
            },
            { title: 'Activities', icon: Activity, pages: [page('Activities', web.activities.index().url, 'activities')] },
            {
                title: 'Tenders',
                icon: ScrollText,
                pages: [
                    page('Tenders', web.tenders.index().url, 'tenders'),
                    page('RFPs', web.rfps.index().url, 'rfps'),
                    page('Trade documents', web.tradeDocuments.index().url, 'trade-documents'),
                ],
            },
        ],
    },
    {
        label: 'Work',
        items: [
            {
                title: 'Projects',
                icon: Folder,
                pages: [
                    page('All projects', web.projects.index().url, 'projects'),
                    page('At risk', web.projects.atRisk().url, 'projects'),
                    page('Milestones', web.milestones.index().url, 'milestones'),
                ],
            },
            { title: 'Time', icon: Clock, pages: [page('Time logs', web.timeLogs.index().url, 'time-logs')] },
            {
                title: 'Field team',
                icon: MapPin,
                pages: [
                    page('Agents', web.fieldAgents.index().url, 'field-agents'),
                    page('My visits', web.fieldAgents.myDashboard().url, 'field-agents'),
                    page('Territory report', web.fieldAgents.territoryReport().url, 'field-agents'),
                ],
            },
            { title: 'Workflows', icon: Workflow, pages: [page('Workflows', web.workflows.index().url, 'workflows')] },
        ],
    },
    {
        label: 'Money',
        items: [
            { title: 'Invoices', icon: Receipt, pages: [page('Invoices', web.invoices.index().url, 'invoices')] },
            { title: 'Payments', icon: Banknote, pages: [page('Payments', web.payments.index().url, 'payments')] },
            { title: 'Expenses', icon: Wallet, pages: [page('Expenses', web.expenses.index().url, 'expenses')] },
            {
                title: 'Accounting',
                icon: Landmark,
                pages: [
                    page('Overview', web.accounting.index().url, 'accounting'),
                    page('Journal entries', web.journalEntries.index().url, 'journal-entries'),
                    page('Chart of accounts', web.chartOfAccounts.index().url, 'chart-of-accounts'),
                    page('Periods', web.accountingPeriods.index().url, 'accounting-periods'),
                    page('Exchange rates', web.exchangeRates.index().url, 'exchange-rates'),
                    page('eTIMS codes', web.etims.standardCodes().url, 'etims'),
                    page('eTIMS connection', web.etims.testConnection().url, 'etims'),
                ],
            },
            {
                title: 'Reports',
                icon: FileBarChart,
                pages: [
                    page('Overview', web.reports.index().url, 'reports'),
                    page('Profit & loss', web.accountingReports.profitLoss().url, 'accounting-reports'),
                    page('Balance sheet', web.accountingReports.balanceSheet().url, 'accounting-reports'),
                    page('Cash flows', web.accountingReports.cashFlows().url, 'accounting-reports'),
                    page('Trial balance', web.accountingReports.trialBalance().url, 'accounting-reports'),
                    page('Financing', web.financing.report().url, 'financing'),
                ],
            },
            { title: 'SACCO', icon: PiggyBank, pages: [page('SACCO', web.sacco.index().url, 'sacco')] },
        ],
    },
    {
        label: 'Stock',
        items: [
            { title: 'Products', icon: Package, pages: [page('Products', web.products.index().url, 'products')] },
            {
                title: 'Inventory',
                icon: Boxes,
                pages: [
                    page('Stock', web.inventory.index().url, 'inventory'),
                    page('Valuation', web.inventory.valuation().url, 'inventory'),
                    page('Lookup', web.inventory.lookup().url, 'inventory'),
                ],
            },
            {
                title: 'Purchasing',
                icon: ShoppingCart,
                pages: [
                    page('Purchase orders', web.purchaseOrders.index().url, 'purchase-orders'),
                    page('Suppliers', web.suppliers.index().url, 'suppliers'),
                    page('Deliveries', web.deliveries.index().url, 'deliveries'),
                ],
            },
            {
                title: 'Point of sale',
                icon: Store,
                pages: [
                    page('Sell', web.pos.index().url, 'pos'),
                    page('History', web.pos.history().url, 'pos'),
                ],
            },
        ],
    },
    {
        label: 'People',
        items: [
            {
                title: 'Employees',
                icon: Users,
                pages: [
                    page('Overview', web.hr.index().url, 'hr'),
                    page('Staff', web.hr.staff.index().url, 'hr'),
                ],
            },
            { title: 'Leave', icon: CalendarDays, pages: [page('Leave', web.hr.leave.index().url, 'hr')] },
            {
                title: 'Payroll',
                icon: Briefcase,
                pages: [
                    page('Payroll runs', web.payroll.index().url, 'payroll'),
                    page('Payroll employees', web.payroll.employees().url, 'payroll'),
                ],
            },
            {
                title: 'Hiring',
                icon: Megaphone,
                pages: [
                    page('Job postings', web.hr.jobs.index().url, 'hr'),
                    page('Applications', web.hr.applications.index().url, 'hr'),
                ],
            },
        ],
    },
    {
        label: 'Admin',
        items: [
            { title: 'Users', icon: UserCog, pages: [page('Users', web.users.index().url, 'users')] },
            { title: 'Audit log', icon: Shield, pages: [page('Audit log', web.auditLogs.index().url, 'audit-logs')] },
            // Company settings are admin-only by route middleware, not by the module map.
            { title: 'Company settings', icon: Settings, pages: [page('Company settings', '/settings/company', '@admin')] },
        ],
    },
];

export function canOpen(access: NavAccess, module: string): boolean {
    return access[module] ?? access['*'] ?? false;
}

/** The groups with every page the user would be refused removed, and empty items/groups dropped. */
export function visibleNavGroups(access: NavAccess, groups: NavGroup[] = navGroups): NavGroup[] {
    return groups
        .map((group) => ({
            ...group,
            items: group.items
                .map((item) => ({ ...item, pages: item.pages.filter((p) => canOpen(access, p.module)) }))
                .filter((item) => item.pages.length > 0),
        }))
        .filter((group) => group.items.length > 0);
}

export function normalizePath(path: string): string {
    const pathname = path.split(/[?#]/, 1)[0] || '/';

    return pathname.length > 1 ? pathname.replace(/\/+$/, '') : pathname;
}

/** The page whose path is the longest prefix of the current URL, so /hr/leave wins over /hr. */
export function findActive(groups: NavGroup[], url: string): { item: NavItem; page: NavPage } | null {
    const current = normalizePath(url);
    let best: { item: NavItem; page: NavPage; length: number } | null = null;

    for (const group of groups) {
        for (const item of group.items) {
            for (const p of item.pages) {
                const path = normalizePath(p.href);
                const matches = current === path || current.startsWith(`${path}/`);

                if (matches && (!best || path.length > best.length)) {
                    best = { item, page: p, length: path.length };
                }
            }
        }
    }

    return best ? { item: best.item, page: best.page } : null;
}
