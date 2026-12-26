import { Head, Link, router } from '@inertiajs/react';
import { BellRing } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { AGENT_OFF } from '@/lib/agents';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Invoices', href: '/invoices' },
    { title: 'Reminders', href: '/invoices/reminders' },
];

interface Reminder {
    id: number;
    number: string;
    client: string;
    client_id: number | null;
    owed: number;
    currency: string;
    days_late: number;
    tone: string;
    renewal: {
        name: string;
        expires_on: string;
        expired: boolean;
        issues: boolean;
    } | null;
    text: string;
    route: { channel: 'message' | 'email'; to: string } | null;
    last_sent: string | null;
    next_on: string | null;
}

const day = (value: string) =>
    new Date(value).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'long',
    });

function timing(r: Reminder): string {
    const days = `${Math.abs(r.days_late)} ${Math.abs(r.days_late) === 1 ? 'day' : 'days'}`;
    if (!r.renewal) return `${days} late`;
    if (r.days_late === 0) return `${r.renewal.name} expires today`;

    return r.days_late > 0
        ? `${r.renewal.name} expired ${days} ago`
        : `${r.renewal.name} expires in ${days}, on ${day(r.renewal.expires_on)}`;
}

function ReminderCard({
    reminder: r,
    canSend,
}: {
    reminder: Reminder;
    canSend: boolean;
}) {
    const [text, setText] = useState(r.text);
    const [busy, setBusy] = useState(false);
    const post = (action: 'send' | 'skip', data = {}) =>
        router.post(`/invoices/${r.id}/reminders/${action}`, data, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });
    const byEmail = r.route?.channel === 'email';

    return (
        <article
            className={`space-y-4 rounded-xl border bg-card p-5 text-sm ${r.renewal?.expired ? 'border-destructive' : ''}`}
        >
            <div className="flex flex-wrap items-start justify-between gap-x-6 gap-y-1">
                <div className="min-w-0 flex-1 basis-64">
                    <h2 className="flex flex-wrap items-center gap-2 text-base font-semibold">
                        {r.client}{' '}
                        <Badge
                            variant={
                                r.renewal?.expired ? 'destructive' : 'secondary'
                            }
                        >
                            {r.tone}
                        </Badge>
                    </h2>
                    <p className="text-muted-foreground">
                        <Link
                            href={`/invoices/${r.id}`}
                            className="underline underline-offset-2"
                        >
                            {r.number}
                        </Link>
                        , {timing(r)}.{' '}
                        {r.last_sent
                            ? `Last reminder sent on ${day(r.last_sent)}.`
                            : 'No reminder sent yet.'}
                    </p>
                </div>
                <p className="text-base font-semibold tabular-nums">
                    {r.currency} {r.owed.toLocaleString('en-KE')}
                </p>
            </div>

            {r.route ? (
                <div className="space-y-1.5">
                    <label htmlFor={`text-${r.id}`} className="font-medium">
                        {byEmail ? 'Email' : 'WhatsApp or SMS'} to {r.route.to}
                    </label>
                    <Textarea
                        id={`text-${r.id}`}
                        value={text}
                        maxLength={1500}
                        readOnly={!canSend}
                        onChange={(e) => setText(e.target.value)}
                    />
                    <p className="text-muted-foreground">
                        {byEmail
                            ? 'Sledeci adds the greeting, your payment details and the invoice as a PDF.'
                            : 'Sledeci adds the greeting, your company name and the online payment link if you have one.'}
                        {r.renewal?.issues &&
                            ` This also issues ${r.number}, which is still a draft.`}
                    </p>
                </div>
            ) : (
                <p>
                    There is no phone number or email for this client, so this
                    reminder cannot be sent.
                    {' '}
                    {r.client_id && (
                        <Link
                            href={`/clients/${r.client_id}/edit`}
                            className="underline underline-offset-2"
                        >
                            Add one
                        </Link>
                    )}
                </p>
            )}

            {canSend && (
                <div className="flex flex-wrap items-center gap-2">
                    {r.route && (
                        <Button
                            size="sm"
                            disabled={busy || !text.trim()}
                            onClick={() => post('send', { text, owed: r.owed })}
                        >
                            {busy ? 'Working…' : 'Send reminder'}
                        </Button>
                    )}
                    <Button
                        size="sm"
                        variant="ghost"
                        disabled={busy}
                        onClick={() => post('skip')}
                    >
                        Skip
                    </Button>
                    <span className="text-muted-foreground">
                        {r.next_on
                            ? `If it stays unpaid, the next draft comes on ${day(r.next_on)}.`
                            : 'This is the last draft. After this, a phone call works better.'}
                    </span>
                </div>
            )}
        </article>
    );
}

export default function InvoiceReminders({
    reminders,
    canSend,
    off,
}: {
    reminders: Reminder[];
    canSend: boolean;
    off: boolean;
}) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Invoice reminders" />
            <div className="mx-auto w-full max-w-4xl space-y-5 p-4 md:p-6">
                <div>
                    <h1 className="text-lg font-bold">Invoice reminders</h1>
                    <p className="text-sm text-muted-foreground">
                        A draft for each late invoice and each renewal coming
                        up. Change the words if you like. Nothing is sent
                        until you press Send.
                    </p>
                </div>
                {reminders.length === 0 ? (
                    <EmptyState
                        icon={BellRing}
                        title={off ? AGENT_OFF.title : 'No reminders to send'}
                        description={
                            off
                                ? AGENT_OFF.description
                                : 'When an invoice is late or a renewal is coming up, a draft will wait for you here.'
                        }
                    />
                ) : (
                    // The text is part of the key so an edited draft gives way when the invoice changes.
                    reminders.map((r) => (
                        <ReminderCard
                            key={`${r.id}-${r.text}`}
                            reminder={r}
                            canSend={canSend}
                        />
                    ))
                )}
            </div>
        </AppLayout>
    );
}
