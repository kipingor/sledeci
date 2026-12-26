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
    Radar,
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
    /** Business module it belongs to (see moduleAreas); items without one are always shown. */
    area?: ModuleArea;
}

export interface NavGroup {
    label: string;
    items: NavItem[];
}

export type NavAccess = Record<string, boolean>;

/** Modules a business can turn off. Keys must match ModulesController::MODULES. */
export const moduleAreas = [
    { key: 'sales', label: 'Sales & CRM', description: 'Leads, deals, clients and follow-ups' },
    { key: 'tenders', label: 'Tenders', description: 'Tenders, RFPs and trade documents' },
    { key: 'projects', label: 'Projects', description: 'Projects, milestones and time logs' },
    { key: 'field', label: 'Field team', description: 'Field agents, visits and territories' },
    { key: 'finance', label: 'Money', description: 'Invoices, payments, expenses, accounting and reports' },
    { key: 'sacco', label: 'SACCO', description: 'Member savings and loans' },
    { key: 'stock', label: 'Stock', description: 'Products, inventory, suppliers and purchase orders' },
    { key: 'pos', label: 'Point of sale', description: 'Selling at the counter' },
    { key: 'hr', label: 'HR', description: 'Employees, leave and hiring' },
    { key: 'payroll', label: 'Payroll', description: 'Payroll runs and statutory deductions' },
] as const;

export type ModuleArea = (typeof moduleAreas)[number]['key'];

const page = (title: string, href: string, module: string): NavPage => ({ title, href, module });

export const navGroups: NavGroup[] = [
    {
        label: 'Home',
        items: [
            { title: 'Dashboard', icon: LayoutGrid, pages: [page('Dashboard', web.dashboard().url, 'dashboard'), page('AI agents', '/agents', '@admin')] },
            {
                title: 'Inbox',
                icon: Inbox,
                pages: [
                    page('Conversations', web.conversations.index().url, 'conversations'),
                    page('Emails', web.emails.index().url, 'emails'),
                ],
            },
            { title: 'Approvals', icon: ClipboardCheck, pages: [page('Approvals', web.approvals.index().url, 'approvals')] },
            { title: 'Follow-ups', area: 'sales', icon: CalendarDays, pages: [page('Follow-ups', web.followUps.index().url, 'follow-ups')] },
        ],
    },
    {
        label: 'Sales',
        items: [
            {
                title: 'Leads', area: 'sales',
                icon: Target,
                pages: [
                    page('Leads', web.leads.index().url, 'leads'),
                    page('Email leads', web.emailLeads.index().url, 'email-leads'),
                    page('Lead analytics', web.analytics.leads().url, 'analytics'),
                    page('Pipeline health', web.ai.pipelineHealth().url, 'ai'),
                ],
            },
            {
                title: 'Prospects', area: 'sales',
                icon: Radar,
                pages: [
                    page('Prospects', web.prospects.index().url, 'prospects'),
                    page('Marketing posts', '/marketing', 'marketing'),
                    page('Outreach settings', '/settings/outreach-agent', '@admin'),
                ],
            },
            {
                title: 'Deals', area: 'sales',
                icon: Handshake,
                pages: [
                    page('Opportunities', web.opportunities.index().url, 'opportunities'),
                    page('Proposals', '/proposals', 'proposals'),
                    page('Pipelines', web.pipelines.index().url, 'pipelines'),
                    page('Performance', web.analytics.performance().url, 'analytics'),
                ],
            },
            {
                title: 'Clients', area: 'sales',
                icon: Building2,
                pages: [
                    page('Clients', web.clients.index().url, 'clients'),
                    page('Gone quiet', '/clients/quiet', 'clients'),
                    page('Contacts', web.contacts.index().url, 'contacts'),
                    page('Client reports', web.clientReports.index().url, 'client-reports'),
                ],
            },
            { title: 'Activities', area: 'sales', icon: Activity, pages: [page('Activities', web.activities.index().url, 'activities')] },
            {
                title: 'Tenders', area: 'tenders',
                icon: ScrollText,
                pages: [
                    page('Tenders', web.tenders.index().url, 'tenders'),
                    page('RFPs', web.rfps.index().url, 'rfps'),
                    page('Trade documents', web.tradeDocuments.index().url, 'trade-documents'),
                    // Admin-only by route middleware, like Company settings.
                    page('Agent settings', '/settings/tender-agent', '@admin'),
                ],
            },
        ],
    },
    {
        label: 'Work',
        items: [
            {
                title: 'Projects', area: 'projects',
                icon: Folder,
                pages: [
                    page('All projects', web.projects.index().url, 'projects'),
                    page('At risk', web.projects.atRisk().url, 'projects'),
                    page('Client updates', '/projects/updates', 'projects'),
                    page('Milestones', web.milestones.index().url, 'milestones'),
                ],
            },
            { title: 'Time', area: 'projects', icon: Clock, pages: [page('Time logs', web.timeLogs.index().url, 'time-logs')] },
            {
                title: 'Field team', area: 'field',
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
            { title: 'Invoices', area: 'finance', icon: Receipt, pages: [page('Invoices', web.invoices.index().url, 'invoices'), page('Recurring', '/invoices/recurring', 'invoices'), page('Reminders', '/invoices/reminders', 'invoices')] },
            { title: 'Payments', area: 'finance', icon: Banknote, pages: [page('Payments', web.payments.index().url, 'payments')] },
            { title: 'Expenses', area: 'finance', icon: Wallet, pages: [page('Expenses', web.expenses.index().url, 'expenses')] },
            {
                title: 'Accounting', area: 'finance',
                icon: Landmark,
                pages: [
                    page('Overview', web.accounting.index().url, 'accounting'),
                    page('Journal entries', web.journalEntries.index().url, 'journal-entries'),
                    page('Bank reconciliation', web.bankReconciliation.index().url, 'bank-reconciliation'),
                    page('Chart of accounts', web.chartOfAccounts.index().url, 'chart-of-accounts'),
                    page('Periods', web.accountingPeriods.index().url, 'accounting-periods'),
                    page('Exchange rates', web.exchangeRates.index().url, 'exchange-rates'),
                ],
            },
            {
                title: 'Reports', area: 'finance',
                icon: FileBarChart,
                pages: [
                    page('Overview', web.reports.index().url, 'reports'),
                    page('Profit & loss', web.accountingReports.profitLoss().url, 'accounting-reports'),
                    page('Balance sheet', web.accountingReports.balanceSheet().url, 'accounting-reports'),
                    page('Cash flows', web.accountingReports.cashFlows().url, 'accounting-reports'),
                    page('Trial balance', web.accountingReports.trialBalance().url, 'accounting-reports'),
                    page('VAT return', web.accountingReports.vatReturn().url, 'accounting-reports'),
                    page('Income tax return', web.accountingReports.incomeTaxReturn().url, 'accounting-reports'),
                    page('Financing', web.financing.report().url, 'financing'),
                ],
            },
            { title: 'SACCO', area: 'sacco', icon: PiggyBank, pages: [page('SACCO', web.sacco.index().url, 'sacco')] },
        ],
    },
    {
        label: 'Stock',
        items: [
            { title: 'Products', area: 'stock', icon: Package, pages: [page('Products', web.products.index().url, 'products')] },
            {
                title: 'Inventory', area: 'stock',
                icon: Boxes,
                pages: [
                    page('Stock', web.inventory.index().url, 'inventory'),
                    page('Valuation', web.inventory.valuation().url, 'inventory'),
                    page('Lookup', web.inventory.lookup().url, 'inventory'),
                ],
            },
            {
                title: 'Purchasing', area: 'stock',
                icon: ShoppingCart,
                pages: [
                    page('Purchase orders', web.purchaseOrders.index().url, 'purchase-orders'),
                    page('Suppliers', web.suppliers.index().url, 'suppliers'),
                    page('Deliveries', web.deliveries.index().url, 'deliveries'),
                ],
            },
            {
                title: 'Point of sale', area: 'pos',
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
                title: 'Employees', area: 'hr',
                icon: Users,
                pages: [
                    page('Overview', web.hr.index().url, 'hr'),
                    page('Staff', web.hr.staff.index().url, 'hr'),
                ],
            },
            { title: 'Leave', area: 'hr', icon: CalendarDays, pages: [page('Leave', web.hr.leave.index().url, 'hr')] },
            {
                title: 'Payroll', area: 'payroll',
                icon: Briefcase,
                pages: [
                    page('Payroll runs', web.payroll.index().url, 'payroll'),
                    page('Payroll employees', web.payroll.employees().url, 'payroll'),
                ],
            },
            {
                title: 'Hiring', area: 'hr',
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

/** The groups without turned-off modules or pages the user would be refused, and empty items/groups dropped. */
export function visibleNavGroups(access: NavAccess, disabled: string[] = [], groups: NavGroup[] = navGroups): NavGroup[] {
    return groups
        .map((group) => ({
            ...group,
            items: group.items
                .filter((item) => !item.area || !disabled.includes(item.area))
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
