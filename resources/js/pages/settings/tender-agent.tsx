import { Head, Link, useForm } from '@inertiajs/react';
import { AlertTriangle, Radar } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Settings', href: '/settings/profile' },
    { title: 'Tender agent', href: '/settings/tender-agent' },
];

interface Props {
    settings: {
        tenders_enabled: boolean;
        services: string[] | null;
        target_industries: string[] | null;
        certifications: string[] | null;
        tender_daily_limit: number;
        tender_min_days: number;
        bid_notes: string | null;
    };
    missing: string[];
    aiConfigured: boolean;
}

const MISSING_LABELS: Record<string, string> = {
    onboarding: 'Finish the onboarding interview first.',
    services: 'Add at least one service below.',
    target_regions: 'Add the regions you serve in the business profile.',
};

const toLines = (v: string[] | null) => (v ?? []).join('\n');
const fromLines = (v: string) =>
    v
        .split(/[\n,]/)
        .map((s) => s.trim())
        .filter(Boolean);

export default function TenderAgentSettings({
    settings,
    missing,
    aiConfigured,
}: Props) {
    const form = useForm({
        tenders_enabled: settings.tenders_enabled,
        services: toLines(settings.services),
        target_industries: toLines(settings.target_industries),
        certifications: toLines(settings.certifications),
        tender_daily_limit: settings.tender_daily_limit,
        tender_min_days: settings.tender_min_days,
        bid_notes: settings.bid_notes ?? '',
    });

    const save = () => {
        form.transform((d) => ({
            ...d,
            services: fromLines(d.services),
            target_industries: fromLines(d.target_industries),
            certifications: fromLines(d.certifications),
        }));
        form.patch('/settings/tender-agent', { preserveScroll: true });
    };

    const blockers = missing
        .filter((m) => m !== 'tender_sources')
        .map((m) => MISSING_LABELS[m] ?? `Missing: ${m}`);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Tender agent" />
            <SettingsLayout>
                <div className="mx-auto max-w-3xl space-y-5">
                    <div>
                        <h1 className="flex items-center gap-2 text-lg font-bold">
                            <Radar className="h-5 w-5 text-primary" />
                            Tender agent
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Every morning at 06:00 the agent checks new
                            government tenders on tenders.go.ke, scores them
                            against your business, reads the best matches and
                            asks you to Pursue or Dismiss. It never pays fees or
                            submits a bid.
                        </p>
                    </div>

                    {!aiConfigured && (
                        <div className="flex gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                            <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                            <span>
                                No AI provider is set up, so the agent will
                                pause.{' '}
                                <Link href="/settings/ai" className="underline">
                                    Add an AI key
                                </Link>
                                .
                            </span>
                        </div>
                    )}
                    {form.data.tenders_enabled && blockers.length > 0 && (
                        <div className="flex gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                            <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                            <span>
                                The agent won't run yet. {blockers.join(' ')}
                            </span>
                        </div>
                    )}

                    <section className="space-y-5 rounded-xl border bg-card p-5">
                        <div className="flex items-center justify-between gap-4">
                            <div>
                                <Label
                                    htmlFor="tenders_enabled"
                                    className="text-sm font-semibold"
                                >
                                    Run the tender agent daily
                                </Label>
                                <p className="text-xs text-muted-foreground">
                                    Turn off to stop it finding new tenders.
                                    Reminders for tenders you're working on
                                    continue.
                                </p>
                            </div>
                            <Switch
                                id="tenders_enabled"
                                checked={form.data.tenders_enabled}
                                onCheckedChange={(v) =>
                                    form.setData('tenders_enabled', v)
                                }
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="services">
                                What you sell (one per line)
                            </Label>
                            <Textarea
                                id="services"
                                rows={4}
                                value={form.data.services}
                                onChange={(e) =>
                                    form.setData('services', e.target.value)
                                }
                            />
                            <p className="text-xs text-muted-foreground">
                                Words from these are matched against tender
                                titles before the AI scores them.
                            </p>
                            {form.errors.services && (
                                <p className="text-xs text-red-600">
                                    {form.errors.services}
                                </p>
                            )}
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="target_industries">
                                Sectors you work in (one per line)
                            </Label>
                            <Textarea
                                id="target_industries"
                                rows={3}
                                value={form.data.target_industries}
                                onChange={(e) =>
                                    form.setData(
                                        'target_industries',
                                        e.target.value,
                                    )
                                }
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="certifications">
                                Registrations and certificates (one per line)
                            </Label>
                            <Textarea
                                id="certifications"
                                rows={3}
                                placeholder={
                                    'NCA 4\nAGPO (youth)\nKRA tax compliance'
                                }
                                value={form.data.certifications}
                                onChange={(e) =>
                                    form.setData(
                                        'certifications',
                                        e.target.value,
                                    )
                                }
                            />
                            <p className="text-xs text-muted-foreground">
                                AGPO-reserved tenders are only picked if AGPO is
                                listed here.
                            </p>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="tender_daily_limit">
                                    Tenders to score per day
                                </Label>
                                <Input
                                    id="tender_daily_limit"
                                    type="number"
                                    min={1}
                                    max={50}
                                    value={form.data.tender_daily_limit}
                                    onChange={(e) =>
                                        form.setData(
                                            'tender_daily_limit',
                                            Number(e.target.value),
                                        )
                                    }
                                />
                                <p className="text-xs text-muted-foreground">
                                    Caps AI cost. Scoring is one AI call per
                                    tender; reading a match takes four more, and
                                    drafting a pursued bid another four.
                                </p>
                                {form.errors.tender_daily_limit && (
                                    <p className="text-xs text-red-600">
                                        {form.errors.tender_daily_limit}
                                    </p>
                                )}
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="tender_min_days">
                                    Skip tenders closing within (days)
                                </Label>
                                <Input
                                    id="tender_min_days"
                                    type="number"
                                    min={0}
                                    max={60}
                                    value={form.data.tender_min_days}
                                    onChange={(e) =>
                                        form.setData(
                                            'tender_min_days',
                                            Number(e.target.value),
                                        )
                                    }
                                />
                                {form.errors.tender_min_days && (
                                    <p className="text-xs text-red-600">
                                        {form.errors.tender_min_days}
                                    </p>
                                )}
                            </div>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="bid_notes">
                                Notes for the agent
                            </Label>
                            <Textarea
                                id="bid_notes"
                                rows={3}
                                placeholder="e.g. We only bid in Nairobi and Kiambu; avoid tenders that need a bank guarantee over KES 500,000."
                                value={form.data.bid_notes}
                                onChange={(e) =>
                                    form.setData('bid_notes', e.target.value)
                                }
                            />
                        </div>

                        <Button onClick={save} disabled={form.processing}>
                            Save
                        </Button>
                    </section>
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
