import { Head } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Dashboard } from '@/components/dashboard';
import { DailyBriefing, type Briefing } from '@/components/dashboard/daily-briefing';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];

export default function DashboardPage({ briefing }: { briefing?: Briefing }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex-1 space-y-8 overflow-auto p-4 md:p-6">
                <DailyBriefing briefing={briefing} />
                <Dashboard />
            </div>
        </AppLayout>
    );
}
