import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, ExternalLink, Radar, Send } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Prospects', href: '/prospects' },
];

const STATUS: Record<string, string> = {
    ready: 'Ready to contact',
    contacted: 'Contacted',
    replied: 'Replied',
    researching: 'Being researched',
    converted: 'Turned into leads',
    dismissed: 'Dismissed',
    bounced: 'Address not working',
    opted_out: 'Opted out',
};

interface ProspectEmail {
    id: number;
    step: number;
    subject: string;
    body: string;
    status: 'draft' | 'unconfirmed' | 'sent';
    due_at: string | null;
    sent_at: string | null;
}

interface Prospect {
    id: number;
    lead_id: number | null;
    company: string;
    website: string;
    source: 'osm' | 'manual';
    status: string;
    fit_score: number | null;
    fit_reasons: string[] | null;
    signals: string[] | null;
    contact_name: string | null;
    contact_role: string | null;
    email: string | null;
    personal_address: boolean;
    emails: ProspectEmail[];
}

interface Props {
    prospects: {
        data: Prospect[];
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    status: string | null;
    counts: Record<string, number>;
    sentToday: number;
    dailyLimit: number;
    zohoConnected: boolean;
    agentEnabled: boolean;
    footers: Record<number, string>;
}

const date = (value: string) =>
    new Date(value).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
    });

const keep = { preserveScroll: true };

function EmailDraft({
    email,
    prospect,
    canSend,
    footer,
}: {
    email: ProspectEmail;
    prospect: Prospect;
    canSend: boolean;
    footer: string;
}) {
    const form = useForm({ subject: email.subject, body: email.body });
    const [sending, setSending] = useState(false);
    const [sendError, setSendError] = useState<string | null>(null);
    const open = ['ready', 'contacted'].includes(prospect.status);
    const previousSent = prospect.emails.every(
        (e) => e.step >= email.step || e.status === 'sent',
    );
    const due = !email.due_at || new Date(email.due_at) <= new Date();
    const title =
        email.step === 1 ? 'First email' : `Follow-up ${email.step - 1}`;
    const id = `email-${email.id}`;

    const send = () => {
        const post = () =>
            router.post(
                `/prospect-emails/${email.id}/send`,
                {},
                {
                    ...keep,
                    onStart: () => {
                        setSending(true);
                        setSendError(null);
                    },
                    // Shown by the button too: a toast fades, and stays silent when a message repeats.
                    onSuccess: (page) =>
                        setSendError(
                            (page.props as unknown as SharedData).flash
                                ?.error ?? null,
                        ),
                    onFinish: () => setSending(false),
                },
            );
        // What is on screen is what goes out, so unsaved edits are saved first.
        if (form.isDirty) {
            form.patch(`/prospect-emails/${email.id}`, {
                ...keep,
                onSuccess: post,
            });
        } else {
            post();
        }
    };

    if (email.status === 'sent') {
        return (
            <details className="rounded-lg border p-3 text-sm">
                <summary className="cursor-pointer">
                    {title} sent {email.sent_at && date(email.sent_at)}:{' '}
                    {email.subject}
                </summary>
                <p className="mt-2 whitespace-pre-wrap text-muted-foreground">
                    {email.body}
                </p>
            </details>
        );
    }

    if (email.status === 'unconfirmed') {
        const answer = (sent: boolean) =>
            router.post(`/prospect-emails/${email.id}/confirm`, { sent }, keep);

        return (
            <div className="space-y-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
                <p>
                    Zoho did not confirm whether “{email.subject}” was sent.
                    Look in your Zoho Sent folder. Is it there?
                </p>
                <div className="flex gap-2">
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => answer(true)}
                    >
                        Yes, it was sent
                    </Button>
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => answer(false)}
                    >
                        No, let me try again
                    </Button>
                </div>
            </div>
        );
    }

    return (
        <details
            className="rounded-lg border p-3"
            open={open && previousSent && due}
        >
            <summary className="cursor-pointer text-sm font-medium">
                {title}: {email.subject}
                {open && email.due_at && !due && (
                    <span className="font-normal text-muted-foreground">
                        {' '}
                        (ready to send on {date(email.due_at)})
                    </span>
                )}
            </summary>
            <div className="mt-3 space-y-3">
                <div className="space-y-1.5">
                    <Label htmlFor={`${id}-subject`}>Subject</Label>
                    <Input
                        id={`${id}-subject`}
                        value={form.data.subject}
                        disabled={!open}
                        onChange={(e) =>
                            form.setData('subject', e.target.value)
                        }
                    />
                </div>
                <div className="space-y-1.5">
                    <Label htmlFor={`${id}-body`}>Message</Label>
                    <Textarea
                        id={`${id}-body`}
                        rows={9}
                        value={form.data.body}
                        disabled={!open}
                        onChange={(e) => form.setData('body', e.target.value)}
                    />
                    {Object.values(form.errors).map((error) => (
                        <p key={error} className="text-xs text-red-600">
                            {error}
                        </p>
                    ))}
                </div>
                <div className="text-xs text-muted-foreground">
                    <p className="font-medium">Added below your message:</p>
                    <p className="break-words whitespace-pre-wrap">{footer}</p>
                </div>
                {sendError && (
                    <p role="alert" className="text-sm text-red-600">
                        {sendError}
                    </p>
                )}
                {open && (
                    <div className="flex flex-wrap gap-2">
                        {previousSent && due && (
                            <Button
                                size="sm"
                                onClick={send}
                                disabled={
                                    !canSend ||
                                    !prospect.email ||
                                    sending ||
                                    form.processing
                                }
                            >
                                <Send className="h-4 w-4" />
                                {sending ? 'Sending…' : 'Send'}
                            </Button>
                        )}
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={!form.isDirty || form.processing}
                            onClick={() =>
                                form.patch(`/prospect-emails/${email.id}`, {
                                    ...keep,
                                    onSuccess: () => form.setDefaults(),
                                })
                            }
                        >
                            Save changes
                        </Button>
                    </div>
                )}
            </div>
        </details>
    );
}

function ProspectCard({
    prospect,
    canSend,
    footer,
}: {
    prospect: Prospect;
    canSend: boolean;
    footer: string;
}) {
    const form = useForm({ email: prospect.email ?? '' });
    const editable = ['ready', 'contacted'].includes(prospect.status);
    const url = `/prospects/${prospect.id}`;
    const addressId = `address-${prospect.id}`;

    return (
        <article className="space-y-4 rounded-xl border bg-card p-5">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="flex flex-wrap items-center gap-2 font-semibold">
                        {prospect.company}
                        <Badge variant="secondary">
                            {STATUS[prospect.status] ?? prospect.status}
                        </Badge>
                        {prospect.fit_score !== null && (
                            <Badge variant="outline">
                                Fit {prospect.fit_score}/100
                            </Badge>
                        )}
                    </h2>
                    <a
                        href={prospect.website}
                        target="_blank"
                        rel="noreferrer"
                        className="inline-flex items-center gap-1 text-sm break-all text-muted-foreground underline"
                    >
                        {prospect.website}
                        <ExternalLink className="h-3 w-3 shrink-0" />
                    </a>
                    {prospect.contact_name && (
                        <p className="text-sm">
                            Likely decision maker: {prospect.contact_name}
                            {prospect.contact_role &&
                                `, ${prospect.contact_role}`}
                        </p>
                    )}
                </div>
                <div className="flex flex-wrap gap-2">
                    {['ready', 'contacted', 'replied'].includes(
                        prospect.status,
                    ) && (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() => router.post(`${url}/convert`)}
                        >
                            Turn into lead
                        </Button>
                    )}
                    {prospect.lead_id && (
                        <Button size="sm" variant="outline" asChild>
                            <Link href={`/leads/${prospect.lead_id}`}>
                                Open lead
                            </Link>
                        </Button>
                    )}
                    {prospect.status === 'contacted' && (
                        <Button
                            size="sm"
                            variant="outline"
                            onClick={() =>
                                router.patch(url, { status: 'replied' }, keep)
                            }
                        >
                            They replied
                        </Button>
                    )}
                    {editable && (
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={() =>
                                router.patch(url, { status: 'dismissed' }, keep)
                            }
                        >
                            Dismiss
                        </Button>
                    )}
                </div>
            </div>

            {[
                { title: 'Fit', items: prospect.fit_reasons },
                { title: 'Signals on their website', items: prospect.signals },
            ].map(
                ({ title, items }) =>
                    items &&
                    items.length > 0 && (
                        <div key={title} className="text-sm">
                            <h3 className="font-medium">{title}</h3>
                            <ul className="list-disc pl-5 text-muted-foreground">
                                {items.map((item) => (
                                    <li key={item}>{item}</li>
                                ))}
                            </ul>
                        </div>
                    ),
            )}

            {editable && (
                <form
                    className="space-y-1.5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.patch(url, {
                            ...keep,
                            onSuccess: () => form.setDefaults(),
                        });
                    }}
                >
                    <Label htmlFor={addressId}>Send to</Label>
                    <div className="flex gap-2">
                        <Input
                            id={addressId}
                            type="email"
                            required
                            placeholder="No address found. Add one to send."
                            value={form.data.email}
                            onChange={(e) =>
                                form.setData('email', e.target.value)
                            }
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={!form.isDirty || form.processing}
                        >
                            Save
                        </Button>
                    </div>
                    {form.errors.email && (
                        <p className="text-xs text-red-600">
                            {form.errors.email}
                        </p>
                    )}
                    {prospect.personal_address && (
                        <p className="text-xs text-amber-700">
                            This looks like one person's own address. Kenya's
                            data protection law generally expects their consent
                            before marketing emails, so a shared address such as
                            info@ is safer.
                        </p>
                    )}
                </form>
            )}

            {prospect.emails.length > 0 && (
                <div className="space-y-2">
                    {prospect.emails.map((email) => (
                        <EmailDraft
                            key={email.id}
                            email={email}
                            prospect={prospect}
                            canSend={canSend && !form.isDirty}
                            footer={footer}
                        />
                    ))}
                </div>
            )}
        </article>
    );
}

export default function ProspectsIndex({
    prospects,
    status,
    counts,
    sentToday,
    dailyLimit,
    zohoConnected,
    agentEnabled,
    footers,
}: Props) {
    const form = useForm({ company: '', website: '' });

    const add = (e: FormEvent) => {
        e.preventDefault();
        form.post('/prospects', { ...keep, onSuccess: () => form.reset() });
    };

    const settingsLink = (
        <Link href="/settings/outreach-agent" className="underline">
            Outreach settings
        </Link>
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Prospects" />
            <div className="mx-auto w-full max-w-4xl space-y-5 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h1 className="flex items-center gap-2 text-lg font-bold">
                            <Radar className="h-5 w-5 text-primary" />
                            Prospects
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Companies that may need what you sell, with emails
                            drafted for you. Nothing is sent until you press
                            Send.
                        </p>
                    </div>
                    <p className="text-sm text-muted-foreground">
                        {sentToday} of {dailyLimit} emails sent today
                    </p>
                </div>

                {(!zohoConnected || !agentEnabled) && (
                    <div className="flex gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                        <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                        <span>
                            {!agentEnabled &&
                                'The daily search is off, so only companies you add appear here. '}
                            {!zohoConnected &&
                                "Zoho Mail isn't connected, so emails can't be sent yet. "}
                            See {settingsLink}.
                        </span>
                    </div>
                )}

                <form
                    onSubmit={add}
                    className="flex flex-wrap items-end gap-3 rounded-xl border bg-card p-4"
                >
                    <div className="min-w-48 flex-1 space-y-1.5">
                        <Label htmlFor="company">Add a company yourself</Label>
                        <Input
                            id="company"
                            required
                            placeholder="Company name"
                            value={form.data.company}
                            onChange={(e) =>
                                form.setData('company', e.target.value)
                            }
                        />
                    </div>
                    <div className="min-w-48 flex-1 space-y-1.5">
                        <Label htmlFor="website">Website</Label>
                        <Input
                            id="website"
                            required
                            placeholder="example.co.ke"
                            value={form.data.website}
                            onChange={(e) =>
                                form.setData('website', e.target.value)
                            }
                        />
                    </div>
                    <Button type="submit" disabled={form.processing}>
                        Research
                    </Button>
                    {Object.values(form.errors).map((error) => (
                        <p key={error} className="w-full text-xs text-red-600">
                            {error}
                        </p>
                    ))}
                </form>

                <nav
                    className="flex flex-wrap gap-2"
                    aria-label="Filter prospects"
                >
                    {[['', 'Active'], ...Object.entries(STATUS)].map(
                        ([key, label]) => (
                            <Button
                                key={key}
                                size="sm"
                                asChild
                                variant={
                                    (status ?? '') === key
                                        ? 'default'
                                        : 'outline'
                                }
                            >
                                <Link
                                    href={
                                        key
                                            ? `/prospects?status=${key}`
                                            : '/prospects'
                                    }
                                >
                                    {label}
                                    {key && ` (${counts[key] ?? 0})`}
                                </Link>
                            </Button>
                        ),
                    )}
                </nav>

                {prospects.data.length === 0 ? (
                    <EmptyState
                        icon={Radar}
                        title="No companies here yet"
                        description="The agent searches every weekday morning at 06:30. You can also add a company above."
                    />
                ) : (
                    prospects.data.map((p) => (
                        <ProspectCard
                            key={p.id}
                            prospect={p}
                            canSend={zohoConnected && sentToday < dailyLimit}
                            footer={footers[p.id]}
                        />
                    ))
                )}

                <div className="flex items-center justify-between text-xs text-muted-foreground">
                    <span>
                        Company search data ©{' '}
                        <a
                            href="https://www.openstreetmap.org/copyright"
                            target="_blank"
                            rel="noreferrer"
                            className="underline"
                        >
                            OpenStreetMap contributors
                        </a>
                    </span>
                    <span className="flex gap-3">
                        {prospects.prev_page_url && (
                            <Link
                                href={prospects.prev_page_url}
                                className="underline"
                            >
                                Previous
                            </Link>
                        )}
                        {prospects.next_page_url && (
                            <Link
                                href={prospects.next_page_url}
                                className="underline"
                            >
                                Next
                            </Link>
                        )}
                    </span>
                </div>
            </div>
        </AppLayout>
    );
}
