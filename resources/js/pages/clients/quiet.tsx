import { Head, Link, router } from '@inertiajs/react';
import { HeartHandshake } from 'lucide-react';
import { useState } from 'react';
import { DraftMessage } from '@/components/draft-message';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import AppLayout from '@/layouts/app-layout';
import { AGENT_OFF } from '@/lib/agents';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Clients', href: '/clients' },
    { title: 'Gone quiet', href: '/clients/quiet' },
];

interface Customer {
    id: number;
    name: string;
    has_page: boolean;
    purchases: number;
    usual_gap: number | null;
    quiet_for: number;
    last_purchase: string;
    last_item: string | null;
    text: string;
    route: { channel: 'message' | 'email'; to: string } | null;
}

const day = (value: string) =>
    new Date(value).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    });

const rhythm = (c: Customer) =>
    c.usual_gap !== null
        ? `Usually buys about every ${c.usual_gap} days.`
        : c.purchases === 1
          ? 'Bought once.'
          : 'Bought twice.';

const decide = (id: number, choice: 'skipped' | 'stopped' | 'allowed') =>
    router.post(
        `/clients/${id}/check-in/decide`,
        { choice },
        { preserveScroll: true },
    );

function CustomerCard({
    customer: c,
    canSend,
}: {
    customer: Customer;
    canSend: boolean;
}) {
    const [busy, setBusy] = useState(false);
    const leave = canSend && (
        <>
            <Button
                size="sm"
                variant="ghost"
                disabled={busy}
                onClick={() => decide(c.id, 'skipped')}
            >
                Not now
            </Button>
            <Button
                size="sm"
                variant="ghost"
                disabled={busy}
                onClick={() => decide(c.id, 'stopped')}
            >
                Never suggest
            </Button>
        </>
    );

    return (
        <article className="space-y-4 rounded-xl border bg-card p-5 text-sm">
            <div>
                <h2 className="text-base font-semibold">
                    {c.has_page ? (
                        <Link
                            href={`/clients/${c.id}`}
                            className="underline-offset-2 hover:underline"
                        >
                            {c.name}
                        </Link>
                    ) : (
                        c.name
                    )}
                </h2>
                <p>
                    Quiet for {c.quiet_for} days. {rhythm(c)}
                </p>
                <p className="text-muted-foreground">
                    Last bought on {day(c.last_purchase)}
                    {c.last_item && `: ${c.last_item}`}
                </p>
            </div>
            {c.route ? (
                <DraftMessage
                    id={c.id}
                    draft={c.text}
                    route={c.route}
                    canSend={canSend}
                    busy={busy}
                    hint="Sledeci adds the greeting and your company name."
                    onSend={(text) =>
                        router.post(
                            `/clients/${c.id}/check-in`,
                            { text },
                            {
                                preserveScroll: true,
                                onStart: () => setBusy(true),
                                onFinish: () => setBusy(false),
                            },
                        )
                    }
                >
                    {leave}
                </DraftMessage>
            ) : (
                <>
                    <p>
                        There is no phone number or email for this customer.
                    </p>
                    <div className="flex gap-2">{leave}</div>
                </>
            )}
        </article>
    );
}

export default function QuietCustomers({
    customers,
    stopped,
    canSend,
    off,
}: {
    customers: Customer[];
    stopped: { id: number; name: string }[];
    canSend: boolean;
    off: boolean;
}) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Customers gone quiet" />
            <div className="mx-auto w-full max-w-4xl space-y-5 p-4 md:p-6">
                <div>
                    <h1 className="text-lg font-bold">Customers gone quiet</h1>
                    <p className="max-w-2xl text-sm text-muted-foreground">
                        People who used to buy from you and have stopped,
                        compared with how often they normally buy. Nothing is
                        sent until you press Send.
                    </p>
                </div>
                {customers.length === 0 ? (
                    <EmptyState
                        icon={HeartHandshake}
                        title={off ? AGENT_OFF.title : 'No one has gone quiet'}
                        description={
                            off
                                ? AGENT_OFF.description
                                : 'When a customer goes much longer than usual without buying, a check-in will wait for you here.'
                        }
                    />
                ) : (
                    customers.map((c) => (
                        <CustomerCard
                            key={`${c.id}-${c.text}`}
                            customer={c}
                            canSend={canSend}
                        />
                    ))
                )}
                {stopped.length > 0 && (
                    <section className="text-sm">
                        <h2 className="font-semibold">Never suggested</h2>
                        <ul>
                            {stopped.map((c) => (
                                <li
                                    key={c.id}
                                    className="flex items-center gap-2"
                                >
                                    {c.name}
                                    {canSend && (
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            aria-label={`Suggest ${c.name} again`}
                                            onClick={() =>
                                                decide(c.id, 'allowed')
                                            }
                                        >
                                            Suggest again
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
