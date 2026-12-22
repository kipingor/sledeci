import { Head, Link, router, useForm } from '@inertiajs/react';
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
    { title: 'Outreach agent', href: '/settings/outreach-agent' },
];

interface Props {
    settings: {
        outreach_enabled: boolean;
        ideal_client: string | null;
        target_industries: string[] | null;
        target_regions: string[] | null;
        buying_signals: string | null;
        tone_of_voice: string | null;
        email_signature: string | null;
        do_not_contact: string[] | null;
        outreach_daily_prospects: number;
        outreach_daily_sends: number;
    };
    missing: string[];
    aiConfigured: boolean;
    zohoConnected: boolean;
}

const MISSING_LABELS: Record<string, string> = {
    onboarding: 'Finish the onboarding interview first.',
    business_name: 'Add your business name in the business profile.',
    services: 'Add what you sell in the business profile.',
    ideal_client: 'Describe your ideal client below.',
    target_regions: 'Add at least one region below.',
    tone_of_voice: 'Describe your tone of voice below.',
    email_signature: 'Add an email signature below.',
};

const TEXT_FIELDS = [
    {
        name: 'ideal_client',
        label: 'Your ideal client',
        help: 'Companies are searched for and scored against this.',
        rows: 3,
    },
    {
        name: 'target_industries',
        label: 'Industries to look in (one per line)',
        help: 'For example: hotels, private clinics, schools.',
        rows: 3,
    },
    {
        name: 'target_regions',
        label: 'Regions to look in (one per line)',
        help: 'County or town names as they appear on a map, such as Nairobi or Kiambu.',
        rows: 3,
    },
    {
        name: 'buying_signals',
        label: 'Signs that a company needs you',
        help: 'For example: opening a new branch, or no online booking.',
        rows: 2,
    },
    {
        name: 'tone_of_voice',
        label: 'Tone of voice',
        help: 'How your emails should sound.',
        rows: 2,
    },
    {
        name: 'email_signature',
        label: 'Email signature',
        help: 'Added to every email, followed by your business details and an opt-out link.',
        rows: 3,
    },
    {
        name: 'do_not_contact',
        label: 'Never contact (one per line)',
        help: 'Emails, domains or company names. Anyone who opts out is blocked automatically.',
        rows: 3,
    },
] as const;

const LISTS = [
    'target_industries',
    'target_regions',
    'do_not_contact',
] as const;

const NUMBERS = [
    {
        name: 'outreach_daily_prospects',
        label: 'Companies to research per day',
        help: 'Caps AI cost: up to two AI calls per company.',
    },
    {
        name: 'outreach_daily_sends',
        label: 'Most emails to send per day',
        help: 'Keep this low. Zoho can pause mailboxes that send a lot of cold email.',
    },
] as const;

const toLines = (v: string[] | null) => (v ?? []).join('\n');
const fromLines = (v: string) =>
    v
        .split('\n')
        .map((s) => s.trim())
        .filter(Boolean);

export default function OutreachAgentSettings({
    settings,
    missing,
    aiConfigured,
    zohoConnected,
}: Props) {
    const form = useForm({
        outreach_enabled: settings.outreach_enabled,
        ideal_client: settings.ideal_client ?? '',
        target_industries: toLines(settings.target_industries),
        target_regions: toLines(settings.target_regions),
        buying_signals: settings.buying_signals ?? '',
        tone_of_voice: settings.tone_of_voice ?? '',
        email_signature: settings.email_signature ?? '',
        do_not_contact: toLines(settings.do_not_contact),
        outreach_daily_prospects: settings.outreach_daily_prospects,
        outreach_daily_sends: settings.outreach_daily_sends,
    });

    const save = () => {
        form.transform((d) => ({
            ...d,
            ...Object.fromEntries(LISTS.map((l) => [l, fromLines(d[l])])),
        }));
        form.patch('/settings/outreach-agent', { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Outreach agent" />
            <SettingsLayout>
                <div className="mx-auto max-w-3xl space-y-5">
                    <div>
                        <h1 className="flex items-center gap-2 text-lg font-bold">
                            <Radar className="h-5 w-5 text-primary" />
                            Outreach agent
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Every weekday at 06:30 the agent looks for companies
                            like your ideal client, reads their websites and
                            drafts a first email and two follow-ups. You read
                            them under{' '}
                            <Link href="/prospects" className="underline">
                                Prospects
                            </Link>{' '}
                            and press Send. It never sends anything by itself.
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
                    {settings.outreach_enabled && missing.length > 0 && (
                        <div className="flex gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                            <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                            <span>
                                The agent won't run yet.{' '}
                                {missing
                                    .map(
                                        (m) =>
                                            MISSING_LABELS[m] ??
                                            `Missing: ${m}`,
                                    )
                                    .join(' ')}
                            </span>
                        </div>
                    )}

                    <section className="space-y-3 rounded-xl border bg-card p-5 text-sm">
                        <h2 className="font-semibold">Zoho Mail</h2>
                        {zohoConnected ? (
                            <>
                                <p className="text-muted-foreground">
                                    Your Zoho details are filled in. Send
                                    yourself a test email to check that sending
                                    is allowed.
                                </p>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        router.post(
                                            '/settings/outreach-agent/test',
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Send me a test email
                                </Button>
                            </>
                        ) : (
                            <p>Not connected yet.</p>
                        )}
                        <details open={!zohoConnected}>
                            <summary className="cursor-pointer font-medium">
                                How to let Sledeci send with Zoho
                            </summary>
                            <ol className="mt-2 list-decimal space-y-1 pl-5 text-muted-foreground">
                                <li>
                                    Open{' '}
                                    <a
                                        href="https://api-console.zoho.com"
                                        target="_blank"
                                        rel="noreferrer"
                                        className="underline"
                                    >
                                        api-console.zoho.com
                                    </a>{' '}
                                    and choose your Self Client (or create one).
                                </li>
                                <li>
                                    Generate a code with this scope:{' '}
                                    <code className="break-all">
                                        ZohoMail.messages.READ,ZohoMail.messages.CREATE,ZohoMail.accounts.READ
                                    </code>
                                </li>
                                <li>
                                    Swap the code for a refresh token, the same
                                    way as for the inbox card on your dashboard.
                                </li>
                                <li>
                                    Put the new token in{' '}
                                    <code>ZOHO_MAIL_REFRESH_TOKEN</code> in the
                                    server's .env file, then run{' '}
                                    <code>php artisan config:cache</code> and{' '}
                                    <code>php artisan queue:restart</code>.
                                </li>
                            </ol>
                        </details>
                        <p className="text-xs text-muted-foreground">
                            Zoho Mail's policy bars bulk, promotional and
                            automated email. Sending a few personal emails by
                            hand lowers the risk, but Zoho may still pause your
                            mailbox.
                        </p>
                    </section>

                    <section className="space-y-5 rounded-xl border bg-card p-5">
                        <div className="flex items-center justify-between gap-4">
                            <Label
                                htmlFor="outreach_enabled"
                                className="text-sm font-semibold"
                            >
                                Look for new companies every weekday
                            </Label>
                            <Switch
                                id="outreach_enabled"
                                checked={form.data.outreach_enabled}
                                onCheckedChange={(v) =>
                                    form.setData('outreach_enabled', v)
                                }
                            />
                        </div>

                        {TEXT_FIELDS.map((f) => (
                            <div key={f.name} className="space-y-1.5">
                                <Label htmlFor={f.name}>{f.label}</Label>
                                <Textarea
                                    id={f.name}
                                    rows={f.rows}
                                    value={form.data[f.name]}
                                    onChange={(e) =>
                                        form.setData(f.name, e.target.value)
                                    }
                                />
                                <p className="text-xs text-muted-foreground">
                                    {f.help}
                                </p>
                                {form.errors[f.name] && (
                                    <p className="text-xs text-red-600">
                                        {form.errors[f.name]}
                                    </p>
                                )}
                            </div>
                        ))}

                        <div className="grid gap-4 sm:grid-cols-2">
                            {NUMBERS.map((f) => (
                                <div key={f.name} className="space-y-1.5">
                                    <Label htmlFor={f.name}>{f.label}</Label>
                                    <Input
                                        id={f.name}
                                        type="number"
                                        min={1}
                                        max={30}
                                        value={form.data[f.name]}
                                        onChange={(e) =>
                                            form.setData(
                                                f.name,
                                                Number(e.target.value),
                                            )
                                        }
                                    />
                                    <p className="text-xs text-muted-foreground">
                                        {f.help}
                                    </p>
                                    {form.errors[f.name] && (
                                        <p className="text-xs text-red-600">
                                            {form.errors[f.name]}
                                        </p>
                                    )}
                                </div>
                            ))}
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
