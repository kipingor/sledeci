import { KPICard } from '@/components/ui/kpi-card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { Percent, Target, TrendingUp, Wallet } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Lead analytics', href: '/analytics/leads' }];

interface Props {
    period: string;
    analytics: {
        totalLeads: number;
        newLeads: number;
        conversionRate: number;
        averageLeadValue: number;
        leadsByStatus: Record<string, number>;
        leadsBySource: Record<string, number>;
        trendsData: { month: string; leads: number; conversions: number }[];
    };
}

export const periods = ['week', 'month', 'quarter', 'year'] as const;

export function PeriodPicker({ period, url }: { period: string; url: string }) {
    return (
        <select
            aria-label="Period"
            value={period}
            onChange={(e) => router.get(url, { period: e.target.value }, { preserveState: true })}
            className="rounded-md border bg-background px-2 py-1 text-sm"
        >
            {periods.map((p) => (
                <option key={p} value={p}>
                    Last {p}
                </option>
            ))}
        </select>
    );
}

function Breakdown({ title, data }: { title: string; data: Record<string, number> }) {
    const total = Object.values(data).reduce((a, b) => a + b, 0);
    return (
        <div className="rounded-xl border bg-card p-4">
            <h2 className="mb-3 text-sm font-semibold">{title}</h2>
            {total === 0 && <p className="text-sm text-muted-foreground">No leads yet.</p>}
            <ul className="space-y-2">
                {Object.entries(data).map(([label, count]) => (
                    <li key={label}>
                        <div className="flex justify-between text-sm">
                            <span>{label}</span>
                            <span className="tabular-nums text-muted-foreground">{count}</span>
                        </div>
                        <div className="mt-1 h-1.5 overflow-hidden rounded-full bg-muted">
                            <div className="h-full rounded-full bg-primary" style={{ width: `${(count / total) * 100}%` }} />
                        </div>
                    </li>
                ))}
            </ul>
        </div>
    );
}

export default function LeadAnalytics({ period, analytics: a }: Props) {
    const maxLeads = Math.max(1, ...a.trendsData.map((t) => t.leads));
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Lead analytics" />
            <div className="space-y-6 p-6">
                <div className="flex items-center justify-between">
                    <h1 className="text-lg font-bold">Lead analytics</h1>
                    <PeriodPicker period={period} url="/analytics/leads" />
                </div>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <KPICard title="Total leads" value={a.totalLeads} icon={Target} />
                    <KPICard title={`New in the last ${period}`} value={a.newLeads} icon={TrendingUp} />
                    <KPICard title="Won (of new leads)" value={`${a.conversionRate}%`} icon={Percent} />
                    <KPICard title="Average estimated value" value={a.averageLeadValue.toLocaleString()} icon={Wallet} />
                </div>

                <div className="grid gap-4 md:grid-cols-2">
                    <Breakdown title="By status" data={a.leadsByStatus} />
                    <Breakdown title="By source" data={a.leadsBySource} />
                </div>

                <div className="rounded-xl border bg-card p-4">
                    <h2 className="mb-3 text-sm font-semibold">Last 6 months</h2>
                    <div className="flex h-40 items-end gap-3">
                        {a.trendsData.map((t) => (
                            <div key={t.month} className="flex flex-1 flex-col items-center gap-1">
                                <span className="text-xs tabular-nums text-muted-foreground">
                                    {t.leads} / {t.conversions} won
                                </span>
                                <div className="w-full rounded-t bg-primary/70" style={{ height: `${(t.leads / maxLeads) * 100}%`, minHeight: 2 }} />
                                <span className="text-xs">{t.month}</span>
                            </div>
                        ))}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
