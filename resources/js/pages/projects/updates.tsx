import { Head, Link, router } from '@inertiajs/react';
import { Send } from 'lucide-react';
import { useState } from 'react';
import { DraftMessage } from '@/components/draft-message';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import AppLayout from '@/layouts/app-layout';
import { AGENT_OFF } from '@/lib/agents';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Projects', href: '/projects' },
    { title: 'Client updates', href: '/projects/updates' },
];

interface Update {
    id: number;
    name: string;
    client: string;
    client_id: number | null;
    since: string;
    last_sent: string | null;
    text: string;
    late_tasks: number;
    ends_on: string | null;
    past_end: boolean;
    route: { channel: 'message' | 'email'; to: string } | null;
}

const day = (value: string) =>
    new Date(value).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'long',
        timeZone: 'UTC',
    });

/** What the message leaves out, so the sender can decide whether to say it. */
function unsaid(u: Update): string | null {
    const facts = [
        u.late_tasks > 0 &&
            `${u.late_tasks} ${u.late_tasks === 1 ? 'task is' : 'tasks are'} late`,
        u.past_end &&
            u.ends_on &&
            `the planned end date was ${day(u.ends_on)}`,
    ].filter(Boolean);

    return facts.length
        ? `Not in the message: ${facts.join(', and ')}. Add it if the client should know.`
        : null;
}

function UpdateCard({ update: u }: { update: Update }) {
    const [busy, setBusy] = useState(false);
    const post = (action: 'send' | 'skip', data = {}) =>
        router.post(`/projects/${u.id}/updates/${action}`, data, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });
    const note = unsaid(u);
    const skip = (
        <Button
            size="sm"
            variant="ghost"
            disabled={busy}
            onClick={() => post('skip')}
        >
            Skip this week
        </Button>
    );

    return (
        <article className="space-y-4 rounded-xl border bg-card p-5 text-sm">
            <div>
                <h2 className="text-base font-semibold">
                    <Link
                        href={`/projects/${u.id}`}
                        className="underline-offset-2 hover:underline"
                    >
                        {u.name}
                    </Link>
                </h2>
                <p>
                    For {u.client}.{' '}
                    {u.last_sent
                        ? `Last update sent on ${day(u.last_sent)}.`
                        : 'No update sent yet.'}
                </p>
                {note && (
                    <p className="text-amber-700 dark:text-amber-400">{note}</p>
                )}
            </div>
            {u.route ? (
                <DraftMessage
                    id={u.id}
                    draft={u.text}
                    route={u.route}
                    canSend
                    busy={busy}
                    onSend={(text) => post('send', { text })}
                    hint={
                        u.text
                            ? 'Taken from the tasks and milestones recorded. Sledeci adds the greeting and your company name.'
                            : `No work was recorded on this project since ${day(u.since)}. Write what happened, or skip this week.`
                    }
                >
                    {skip}
                </DraftMessage>
            ) : (
                <>
                    <p>
                        There is no phone number or email for this client.
                        {u.client_id && (
                            <>
                                {' '}
                                <Link
                                    href={`/clients/${u.client_id}`}
                                    className="underline underline-offset-2"
                                >
                                    Open the client
                                </Link>
                            </>
                        )}
                    </p>
                    {skip}
                </>
            )}
        </article>
    );
}

export default function ProjectUpdates({
    updates,
    off,
}: {
    updates: Update[];
    off: boolean;
}) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Client updates" />
            <div className="mx-auto w-full max-w-4xl space-y-5 p-4 md:p-6">
                <div>
                    <h1 className="text-lg font-bold">Client updates</h1>
                    <p className="max-w-2xl text-sm text-muted-foreground">
                        A weekly update for the client of each active project.
                        Check it, change it if you like, then press Send.
                    </p>
                </div>
                {updates.length === 0 ? (
                    <EmptyState
                        icon={Send}
                        title={off ? AGENT_OFF.title : 'No updates to send'}
                        description={
                            off
                                ? AGENT_OFF.description
                                : 'Each active project with a client gets a draft here a week after its last update.'
                        }
                    />
                ) : (
                    updates.map((u) => (
                        <UpdateCard key={`${u.id}-${u.text}`} update={u} />
                    ))
                )}
            </div>
        </AppLayout>
    );
}
