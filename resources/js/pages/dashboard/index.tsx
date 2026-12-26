import { Head } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Dashboard } from '@/components/dashboard';
import { CashRunway } from '@/components/dashboard/cash-runway';
import { DailyBriefing, DayLine, type Briefing } from '@/components/dashboard/daily-briefing';
import type { Runway } from '@/lib/cash-runway';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];

export default function DashboardPage({ briefing, showRunway, runway }: { briefing?: Briefing; showRunway?: boolean; runway?: Runway }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex-1 space-y-8 overflow-auto p-4 md:p-6">
                {showRunway && (
                    <div className="space-y-4 pt-2">
                        <DayLine briefing={briefing} />
                        <CashRunway runway={runway} />
                    </div>
                )}
                <DailyBriefing briefing={briefing} banner={!showRunway} />
                <Dashboard showForecast={!showRunway} />
            </div>
        </AppLayout>
    );
}
