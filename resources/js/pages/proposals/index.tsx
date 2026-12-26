import { Head, Link, router } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Proposals', href: '/proposals' },
];

const day = (value: string) =>
    new Date(value).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'long',
    });

interface Call {
    id: number;
    lead_id: number;
    lead: string;
    type: string;
    at: string;
    notes: string;
}
interface Draft {
    id: number;
    lead_id: number;
    lead: string;
    title: string;
    content: string;
    email: string;
    at: string;
}

function DraftCard({ draft }: { draft: Draft }) {
    const [title, setTitle] = useState(draft.title);
    const [content, setContent] = useState(draft.content);
    const [email, setEmail] = useState(draft.email);
    const [busy, setBusy] = useState(false);
    const options = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };
    const gaps = [...new Set(content.match(/\[[^\]\n]+\](?!\()/g) ?? [])];
    const changed = title !== draft.title || content !== draft.content;

    return (
        <form
            className="space-y-4 rounded-xl border bg-card p-5 text-sm"
            onSubmit={(e) => {
                e.preventDefault();
                router.post(
                    `/proposals/${draft.id}/send`,
                    { title, content, email },
                    options,
                );
            }}
        >
            <p className="text-muted-foreground">
                Drafted on {day(draft.at)} for{' '}
                <Link
                    href={`/leads/${draft.lead_id}`}
                    className="underline underline-offset-2"
                >
                    {draft.lead}
                </Link>
            </p>
            <div className="space-y-1.5">
                <label htmlFor={`title-${draft.id}`} className="font-medium">
                    Title
                </label>
                <Input
                    id={`title-${draft.id}`}
                    value={title}
                    maxLength={255}
                    required
                    onChange={(e) => setTitle(e.target.value)}
                />
            </div>
            <div className="space-y-1.5">
                <label htmlFor={`text-${draft.id}`} className="font-medium">
                    Proposal
                </label>
                <Textarea
                    id={`text-${draft.id}`}
                    value={content}
                    maxLength={50000}
                    required
                    className="max-h-96"
                    onChange={(e) => setContent(e.target.value)}
                />
                {gaps.length > 0 && (
                    <p className="text-amber-700 dark:text-amber-400">
                        Fill in or remove before sending: {gaps.join(', ')}
                    </p>
                )}
            </div>
            <div className="space-y-1.5">
                <label htmlFor={`email-${draft.id}`} className="font-medium">
                    Send to
                </label>
                <Input
                    id={`email-${draft.id}`}
                    type="email"
                    value={email}
                    required
                    placeholder="Client's email address"
                    onChange={(e) => setEmail(e.target.value)}
                />
            </div>
            <div className="flex flex-wrap items-center gap-2">
                <Button
                    size="sm"
                    type="submit"
                    disabled={busy || gaps.length > 0}
                >
                    {busy ? 'Working…' : 'Send as PDF'}
                </Button>
                <Button
                    size="sm"
                    type="button"
                    variant="outline"
                    disabled={busy || !changed}
                    onClick={() =>
                        router.patch(
                            `/proposals/${draft.id}`,
                            { title, content },
                            options,
                        )
                    }
                >
                    Save
                </Button>
                {!changed && (
                    <Button size="sm" variant="outline" asChild>
                        <a
                            href={`/proposals/${draft.id}/pdf`}
                            target="_blank"
                            rel="noreferrer"
                        >
                            See the PDF
                        </a>
                    </Button>
                )}
                <Button
                    size="sm"
                    type="button"
                    variant="ghost"
                    disabled={busy}
                    onClick={() =>
                        confirm('Discard this proposal?') &&
                        router.delete(`/proposals/${draft.id}`, options)
                    }
                >
                    Discard
                </Button>
            </div>
        </form>
    );
}

function CallRow({ call, disabled }: { call: Call; disabled: boolean }) {
    const [busy, setBusy] = useState(false);

    return (
        <li className="flex flex-wrap items-start justify-between gap-3 p-4">
            <div className="min-w-0 max-w-2xl">
                <Link
                    href={`/leads/${call.lead_id}`}
                    className="font-medium underline-offset-2 hover:underline"
                >
                    {call.lead}
                </Link>
                <p className="line-clamp-2 text-muted-foreground">
                    {call.type === 'meeting' ? 'Meeting' : 'Call'},{' '}
                    {day(call.at)}: {call.notes}
                </p>
            </div>
            <Button
                size="sm"
                variant="outline"
                disabled={busy || disabled}
                onClick={() =>
                    router.post(
                        '/proposals',
                        { activity_id: call.id },
                        {
                            preserveScroll: true,
                            onStart: () => setBusy(true),
                            onFinish: () => setBusy(false),
                        },
                    )
                }
            >
                {busy ? 'Writing…' : 'Draft proposal'}
            </Button>
        </li>
    );
}

export default function Proposals({
    on,
    problem,
    calls,
    drafts,
    sent,
}: {
    on: boolean;
    problem: string | null;
    calls: Call[];
    drafts: Draft[];
    sent: { id: number; title: string; at: string }[];
}) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Proposals" />
            <div className="mx-auto w-full max-w-4xl space-y-5 p-4 md:p-6">
                <div className="max-w-2xl text-sm text-muted-foreground">
                    <h1 className="text-lg font-bold text-foreground">
                        Proposals
                    </h1>
                    <p>
                        Written from the notes you log on a call or meeting. You
                        set the price and fill the gaps, then press Send.
                    </p>
                    <p>
                        {on
                            ? 'A draft appears here within half an hour of logging a call.'
                            : 'Automatic drafts are off. An administrator can switch them on under AI agents.'}
                    </p>
                </div>
                {problem && (
                    <p className="text-sm text-amber-700 dark:text-amber-400">
                        {problem}
                    </p>
                )}
                {drafts.length + calls.length === 0 && (
                    <EmptyState
                        icon={FileText}
                        title="No proposals waiting"
                        description="Log a call or meeting on a lead, with notes on what the client needs."
                    />
                )}
                {drafts.map((d) => (
                    <DraftCard key={`${d.id}-${d.title}-${d.content}`} draft={d} />
                ))}
                {calls.length > 0 && (
                    <section className="space-y-2 text-sm">
                        <h2 className="font-semibold">
                            Calls without a proposal
                        </h2>
                        <ul className="divide-y rounded-xl border bg-card">
                            {calls.map((call) => (
                                <CallRow
                                    key={call.id}
                                    call={call}
                                    disabled={!!problem}
                                />
                            ))}
                        </ul>
                    </section>
                )}
                {sent.length > 0 && (
                    <section className="space-y-2 text-sm">
                        <h2 className="font-semibold">Sent</h2>
                        <ul className="divide-y rounded-xl border bg-card">
                            {sent.map((p) => (
                                <li key={p.id} className="p-4">
                                    <a
                                        href={`/proposals/${p.id}/pdf`}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="underline underline-offset-2"
                                    >
                                        {p.title}
                                    </a>
                                    , {day(p.at)}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
