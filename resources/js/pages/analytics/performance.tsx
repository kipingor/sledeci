import { KPICard } from '@/components/ui/kpi-card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { Award, Clock, Timer } from 'lucide-react';
import { PeriodPicker } from './leads';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Performance', href: '/analytics/performance' }];

interface Props {
    period: string;
    metrics: {
        responseHours: number | null;
        conversionDays: number | null;
        leadQuality: { score: number; grade: string };
        topPerformers: { name: string; leads: number; won: number }[];
    };
}

export default function Performance({ period, metrics: m }: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Performance" />
            <div className="space-y-6 p-6">
                <div className="flex items-center justify-between">
                    <h1 className="text-lg font-bold">Sales performance</h1>
                    <PeriodPicker period={period} url="/analytics/performance" />
                </div>

                <div className="grid gap-4 sm:grid-cols-3">
                    <KPICard title="Time to first contact" value={m.responseHours === null ? 'No data' : `${m.responseHours} h`} icon={Clock} />
                    <KPICard title="Time to win" value={m.conversionDays === null ? 'No data' : `${m.conversionDays} days`} icon={Timer} />
                    <KPICard title="Lead quality" value={`${m.leadQuality.grade} (${m.leadQuality.score})`} icon={Award} />
                </div>
                <p className="text-xs text-muted-foreground">
                    For leads created in the last {period}. Lead quality is three times the share of those leads that were won, capped at 100.
                </p>

                {m.topPerformers.length > 0 && (
                    <div className="overflow-hidden rounded-xl border bg-card">
                        <h2 className="border-b px-4 py-3 text-sm font-semibold">Top performers</h2>
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="border-b text-left text-xs text-muted-foreground">
                                    <th className="px-4 py-2">Owner</th>
                                    <th className="px-4 py-2">Leads</th>
                                    <th className="px-4 py-2">Won</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y">
                                {m.topPerformers.map((p) => (
                                    <tr key={p.name}>
                                        <td className="px-4 py-2 font-medium">{p.name}</td>
                                        <td className="px-4 py-2 tabular-nums">{p.leads}</td>
                                        <td className="px-4 py-2 tabular-nums">{p.won}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
