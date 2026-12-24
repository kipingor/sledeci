import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, MailSearch } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Email leads', href: '/email-leads' },
];

interface Suggestion {
    id: number;
    direction: 'inbound' | 'outbound';
    contact_email: string;
    contact_name: string;
    contact_company: string | null;
    contact_phone: string | null;
    subject: string;
    body: string | null;
    title: string;
    summary: string | null;
    reason: string | null;
    message_at: string;
}

interface Props {
    suggestions: {
        data: Suggestion[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    enabled: boolean;
    lastRun: { status: string; at: string; checked?: number } | null;
    mailConnected: boolean;
    aiConfigured: boolean;
}

const PROBLEMS: Record<string, string> = {
    mail_failed:
        'Sledeci could not read your mailbox. Try connecting it again under Settings > Email.',
    incomplete:
        'Some emails could not be checked. Sledeci will try them again within the hour.',
};

const when = (value: string) =>
    new Date(value).toLocaleString('en-GB', {
        dateStyle: 'medium',
        timeStyle: 'short',
    });

const keep = { preserveScroll: true };

function SuggestionCard({ suggestion: s }: { suggestion: Suggestion }) {
    const [busy, setBusy] = useState(false);
    const post = (action: string, data = {}) =>
        router.post(`/email-leads/${s.id}/${action}`, data, {
            ...keep,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });

    return (
        <article className="space-y-3 rounded-xl border bg-card p-5 text-sm">
            <div>
                <h2 className="flex flex-wrap items-center gap-2 text-base font-semibold">
                    {s.title}
                    <Badge variant="secondary">
                        {s.direction === 'inbound'
                            ? 'You received this'
                            : 'You sent this'}
                    </Badge>
                </h2>
                <p className="break-words text-muted-foreground">
                    {[
                        s.contact_name,
                        s.contact_company,
                        s.contact_name !== s.contact_email && s.contact_email,
                        s.contact_phone,
                        when(s.message_at),
                    ]
                        .filter(Boolean)
                        .join(' · ')}
                </p>
            </div>
            {s.summary && <p>{s.summary}</p>}
            {s.reason && (
                <p className="text-muted-foreground">Why: {s.reason}</p>
            )}
            <details className="rounded-lg border p-3">
                <summary className="cursor-pointer break-words">
                    Email: {s.subject}
                </summary>
                <p className="mt-2 max-h-96 overflow-y-auto break-words whitespace-pre-wrap text-muted-foreground">
                    {s.body || '(no text)'}
                </p>
            </details>
            <div className="flex flex-wrap gap-2">
                <Button
                    size="sm"
                    disabled={busy}
                    onClick={() => post('convert', { as: 'lead' })}
                >
                    Turn into lead
                </Button>
                <Button
                    size="sm"
                    variant="outline"
                    disabled={busy}
                    onClick={() => post('convert', { as: 'opportunity' })}
                >
                    Turn into opportunity
                </Button>
                <Button
                    size="sm"
                    variant="ghost"
                    disabled={busy}
                    title="Sledeci won't ask about this person again"
                    onClick={() => post('dismiss')}
                >
                    Not a lead
                </Button>
            </div>
        </article>
    );
}

export default function EmailLeadsIndex({
    suggestions,
    enabled,
    lastRun,
    mailConnected,
    aiConfigured,
}: Props) {
    const problem = !mailConnected ? (
        <>
            Your mailbox isn't connected.{' '}
            <Link href="/settings/email" className="underline">
                Connect it in settings
            </Link>
            .
        </>
    ) : !aiConfigured ? (
        <>
            No AI provider is set up.{' '}
            <Link href="/settings/ai" className="underline">
                Add an AI key
            </Link>
            .
        </>
    ) : (
        enabled && lastRun && PROBLEMS[lastRun.status]
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Email leads" />
            <div className="mx-auto w-full max-w-4xl space-y-5 p-4 md:p-6">
                <div>
                    <h1 className="flex items-center gap-2 text-lg font-bold">
                        <MailSearch className="h-5 w-5 text-primary" />
                        Email leads
                    </h1>
                    <p className="text-sm text-muted-foreground">
                        Emails you received or sent that look like new business.
                        Choose which ones to turn into leads or opportunities.
                        Nothing is created until you do.
                    </p>
                </div>

                {problem && (
                    <div className="flex gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                        <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                        <span>{problem}</span>
                    </div>
                )}

                <section className="flex items-start justify-between gap-4 rounded-xl border bg-card p-4">
                    <div className="space-y-1">
                        <Label
                            htmlFor="email-leads"
                            className="text-sm font-semibold"
                        >
                            Check my email for leads every hour
                        </Label>
                        <p className="text-xs text-muted-foreground">
                            Your AI provider reads the sender, subject and first
                            lines of new emails, and the full text of the
                            promising ones. Only you can see the emails, here
                            and on the lead. Others see the lead itself, with
                            its summary and contact details.
                        </p>
                        {enabled && (
                            <p className="text-xs text-muted-foreground">
                                {lastRun
                                    ? `Last checked ${when(lastRun.at)}.`
                                    : 'The first check has not finished yet.'}
                            </p>
                        )}
                    </div>
                    <Switch
                        id="email-leads"
                        checked={enabled}
                        disabled={
                            !enabled && (!mailConnected || !aiConfigured)
                        }
                        onCheckedChange={(v) =>
                            router.patch(
                                '/email-leads/settings',
                                { enabled: v },
                                keep,
                            )
                        }
                    />
                </section>

                {suggestions.data.length === 0 ? (
                    <EmptyState
                        icon={MailSearch}
                        title="No emails to review"
                        description={
                            enabled
                                ? 'When an email looks like new business, it will show up here and on your dashboard.'
                                : 'Turn on the check above to get started. It begins with your last 7 days of email.'
                        }
                    />
                ) : (
                    suggestions.data.map((s) => (
                        <SuggestionCard key={s.id} suggestion={s} />
                    ))
                )}

                <div className="flex justify-end gap-3 text-xs text-muted-foreground">
                    {suggestions.prev_page_url && (
                        <Link
                            href={suggestions.prev_page_url}
                            className="underline"
                        >
                            Previous
                        </Link>
                    )}
                    {suggestions.next_page_url && (
                        <Link
                            href={suggestions.next_page_url}
                            className="underline"
                        >
                            Next
                        </Link>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
