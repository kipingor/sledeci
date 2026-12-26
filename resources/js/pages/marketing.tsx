import { Head, Link, router } from '@inertiajs/react';
import { Megaphone } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Textarea } from '@/components/ui/textarea';
import { useClipboard } from '@/hooks/use-clipboard';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Marketing posts', href: '/marketing' },
];

const day = (value: string) =>
    new Date(value).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'long',
    });

interface Draft {
    id: number;
    body: string;
    created_at: string;
}

function DraftCard({ post }: { post: Draft }) {
    const [body, setBody] = useState(post.body);
    const [busy, setBusy] = useState(false);
    const [copied, copy] = useClipboard();
    const decide = (status: 'posted' | 'skipped') =>
        router.patch(
            `/marketing/${post.id}`,
            { status, body },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );

    return (
        <article className="space-y-3 rounded-xl border bg-card p-5 text-sm">
            <label htmlFor={`post-${post.id}`} className="font-medium">
                Drafted on {day(post.created_at)}
            </label>
            <Textarea
                id={`post-${post.id}`}
                value={body}
                maxLength={3000}
                onChange={(e) => setBody(e.target.value)}
            />
            <div className="flex flex-wrap items-center gap-2">
                <Button
                    size="sm"
                    disabled={!body.trim()}
                    onClick={() => copy(body)}
                >
                    {copied === body ? 'Copied' : 'Copy'}
                </Button>
                <Button
                    size="sm"
                    variant="outline"
                    disabled={busy || !body.trim()}
                    onClick={() => decide('posted')}
                >
                    I posted it
                </Button>
                <Button
                    size="sm"
                    variant="ghost"
                    disabled={busy}
                    onClick={() => decide('skipped')}
                >
                    Skip
                </Button>
            </div>
        </article>
    );
}

export default function Marketing({
    on,
    problem,
    drafts,
    posted,
}: {
    on: boolean;
    problem: string | null;
    drafts: Draft[];
    posted: { id: number; body: string; updated_at: string }[];
}) {
    const [writing, setWriting] = useState(false);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Marketing posts" />
            <div className="mx-auto w-full max-w-4xl space-y-5 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="max-w-2xl text-sm text-muted-foreground">
                        <h1 className="text-lg font-bold text-foreground">
                            Marketing posts
                        </h1>
                        <p>
                            Written from your business profile. Check each one,
                            copy it to LinkedIn, Facebook or WhatsApp, then mark
                            it as posted. Sledeci cannot post for you.
                        </p>
                        <p>
                            {on
                                ? 'A new post is drafted every working day.'
                                : 'Daily drafts are off.'}{' '}
                            <Link
                                href="/agents"
                                className="underline underline-offset-2"
                            >
                                Switch {on ? 'off' : 'on'} under AI agents
                            </Link>
                        </p>
                    </div>
                    <Button
                        size="sm"
                        variant="outline"
                        disabled={writing || !!problem}
                        onClick={() =>
                            router.post(
                                '/marketing',
                                {},
                                {
                                    preserveScroll: true,
                                    onStart: () => setWriting(true),
                                    onFinish: () => setWriting(false),
                                },
                            )
                        }
                    >
                        {writing ? 'Writing…' : 'Write one now'}
                    </Button>
                </div>
                {problem && (
                    <p className="text-sm text-amber-700 dark:text-amber-400">
                        {problem}
                    </p>
                )}
                {drafts.length === 0 ? (
                    <EmptyState
                        icon={Megaphone}
                        title="No posts waiting"
                        description="New drafts appear here."
                    />
                ) : (
                    drafts.map((post) => <DraftCard key={post.id} post={post} />)
                )}
                {posted.length > 0 && (
                    <section className="space-y-2 text-sm">
                        <h2 className="font-semibold">Posted</h2>
                        <ul className="divide-y rounded-xl border bg-card">
                            {posted.map((post) => (
                                <li key={post.id} className="p-4">
                                    <p className="text-muted-foreground">
                                        {day(post.updated_at)}
                                    </p>
                                    <p className="line-clamp-2">{post.body}</p>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
