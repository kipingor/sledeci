import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'AI agents', href: '/agents' },
];

interface Agent {
    key: string;
    name: string;
    job: string;
    limit: string;
    href: string;
    on: boolean;
    waiting: number | null;
    problem: string | null;
    settings: string | null;
    did: string[];
    switchable: boolean;
}

function AgentRow({ agent: a }: { agent: Agent }) {
    const [busy, setBusy] = useState(false);

    return (
        <li
            className={`rounded-xl border bg-card p-5 text-sm ${a.problem ? 'border-destructive' : ''}`}
        >
            <div className="flex items-start justify-between gap-4">
                <h2 className="text-base font-semibold">
                    <Link
                        href={a.href}
                        className="underline-offset-2 hover:underline"
                    >
                        {a.name}
                    </Link>
                </h2>
                {a.switchable ? (
                    <label className="flex items-center gap-2">
                        {a.on ? 'On' : 'Off'}
                        <Switch
                            aria-label={a.name}
                            checked={a.on}
                            disabled={busy}
                            onCheckedChange={(on) =>
                                router.patch(
                                    `/agents/${a.key}`,
                                    { on },
                                    {
                                        preserveScroll: true,
                                        onStart: () => setBusy(true),
                                        onFinish: () => setBusy(false),
                                    },
                                )
                            }
                        />
                    </label>
                ) : (
                    <Badge variant="secondary">
                        {a.on ? 'On' : 'Off'}, set per person
                    </Badge>
                )}
            </div>
            <p className="max-w-2xl">{a.job}</p>
            <p className="max-w-2xl text-muted-foreground">{a.limit}</p>
            {a.problem && <p className="mt-2 text-destructive">{a.problem}</p>}
            <p className="mt-2 flex flex-wrap gap-x-4 gap-y-1">
                {!!a.waiting && (
                    <Link
                        href={a.href}
                        className="font-medium underline underline-offset-2"
                    >
                        {a.waiting} waiting for you
                    </Link>
                )}
                {a.did.length > 0 && <span>Last 7 days: {a.did.join(', ')}</span>}
                {a.settings && (
                    <Link
                        href={a.settings}
                        className="underline underline-offset-2"
                    >
                        Settings
                    </Link>
                )}
            </p>
        </li>
    );
}

export default function Agents({ agents }: { agents: Agent[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="AI agents" />
            <div className="mx-auto w-full max-w-4xl space-y-5 p-4 md:p-6">
                <div>
                    <h1 className="text-lg font-bold">AI agents</h1>
                    <p className="max-w-2xl text-sm text-muted-foreground">
                        Each one does a single job. Nothing they write reaches a
                        customer until a person presses Send, and every send is
                        in the{' '}
                        <Link
                            href="/audit-logs"
                            className="underline underline-offset-2"
                        >
                            audit log
                        </Link>
                        .
                    </p>
                </div>
                <ul className="space-y-3">
                    {agents.map((a) => (
                        <AgentRow key={a.key} agent={a} />
                    ))}
                </ul>
            </div>
        </AppLayout>
    );
}
