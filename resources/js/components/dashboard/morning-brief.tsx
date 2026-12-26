import { Link, router } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { useState } from 'react';
import { Switch } from '@/components/ui/switch';
import { cn } from '@/lib/utils';

interface BriefLine {
    key: string;
    text: string;
    detail: string | null;
    href: string | null;
    urgent: boolean;
    why?: string;
}

type SectionKey = 'came_in' | 'closed' | 'at_risk' | 'decide';

export interface MorningBriefData {
    since: string;
    sections: Record<SectionKey, BriefLine[]>;
    first: BriefLine | null;
    email_enabled: boolean;
}

const SECTIONS: { key: SectionKey; title: string; empty: string }[] = [
    { key: 'came_in', title: 'Came in', empty: 'Nothing new yet.' },
    { key: 'closed', title: 'Closed', empty: 'Nothing closed.' },
    { key: 'at_risk', title: 'At risk', empty: 'Nothing at risk that Sledeci can see.' },
    { key: 'decide', title: 'Needs your decision', empty: 'Nothing is waiting on you.' },
];

/** The owner's brief: one thing to start with, then the whole business in four short lists. */
export function MorningBrief({ brief }: { brief: MorningBriefData }) {
    const [saving, setSaving] = useState(false);
    const { first } = brief;
    const since = new Date(brief.since).toLocaleString('en-GB', { weekday: 'long', hour: '2-digit', minute: '2-digit', timeZone: 'Africa/Nairobi' });

    const setEmail = (enabled: boolean) =>
        router.patch(
            '/dashboard/morning-brief',
            { enabled },
            { only: ['briefing', 'flash'], preserveScroll: true, onStart: () => setSaving(true), onFinish: () => setSaving(false) },
        );

    return (
        <section aria-labelledby="morning-brief" className="rounded-2xl border bg-card shadow-sm">
            <header className="flex flex-wrap items-center justify-between gap-x-6 gap-y-2 p-5">
                <div>
                    <h2 id="morning-brief" className="text-lg font-semibold tracking-tight">Morning brief</h2>
                    <p className="text-sm text-muted-foreground">Since {since}</p>
                </div>
                <label className="flex items-center gap-2 text-sm text-muted-foreground">
                    <Switch checked={brief.email_enabled} disabled={saving} onCheckedChange={setEmail} />
                    Email it to the owner at 07:00
                </label>
            </header>

            {first && (
                <div className="mx-5 rounded-xl bg-primary/10 p-4">
                    <p className="text-sm font-medium">Start here</p>
                    <div className="mt-1 flex flex-wrap items-center justify-between gap-x-6 gap-y-3">
                        <div className="max-w-3xl">
                            <p className="text-lg font-semibold">{first.text}</p>
                            {(first.why || first.detail) && <p className="mt-0.5 text-sm text-muted-foreground">{first.why ?? first.detail}</p>}
                        </div>
                        {first.href && (
                            <Link
                                href={first.href}
                                className="inline-flex items-center gap-1.5 rounded-lg bg-primary px-4 py-2 text-sm font-medium text-primary-foreground hover:bg-primary/90"
                            >
                                Open <ArrowRight className="size-4" aria-hidden />
                            </Link>
                        )}
                    </div>
                </div>
            )}

            <div className="grid gap-x-8 gap-y-6 p-5 sm:grid-cols-2 xl:grid-cols-4">
                {SECTIONS.map(({ key, title, empty }) => (
                    <div key={key}>
                        <h3 className="border-b pb-2 text-sm font-semibold">{title}</h3>
                        {brief.sections[key].length === 0 ? (
                            <p className="pt-3 text-sm text-muted-foreground">{empty}</p>
                        ) : (
                            <ul className="divide-y">
                                {brief.sections[key].map((line) => (
                                    <li key={line.key}>
                                        <Line line={line} />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                ))}
            </div>
        </section>
    );
}

function Line({ line }: { line: BriefLine }) {
    const body = (
        <>
            <span className={cn('block text-sm font-medium', line.href && 'group-hover:underline', line.urgent && 'text-red-700 dark:text-red-400')}>
                {line.text}
            </span>
            {line.detail && <span className="mt-0.5 block text-sm break-words text-muted-foreground">{line.detail}</span>}
        </>
    );

    return line.href ? (
        <Link href={line.href} className="group block py-3">{body}</Link>
    ) : (
        <div className="py-3">{body}</div>
    );
}
