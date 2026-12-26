import { Deferred, Link, router, usePage } from '@inertiajs/react';
import { formatDistanceToNow } from 'date-fns';
import {
    AlertTriangle,
    ArrowRight,
    Bot,
    CheckCircle2,
    Cloud,
    CloudDrizzle,
    CloudFog,
    CloudLightning,
    CloudRain,
    CloudSnow,
    CloudSun,
    Droplets,
    Inbox,
    Mail,
    Newspaper,
    Radar,
    RefreshCw,
    Sparkles,
    Star,
    Sun,
    Wind,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { MorningBrief, type MorningBriefData } from '@/components/dashboard/morning-brief';
import { Skeleton } from '@/components/ui/skeleton';
import { cn } from '@/lib/utils';

export interface Briefing {
    brief: MorningBriefData | null;
    weather: {
        city: string;
        temperature: number;
        feels_like: number;
        humidity: number | null;
        wind: number;
        high: number;
        low: number;
        rain_chance: number | null;
        code: number;
        condition: string;
    } | null;
    news: { title: string; url: string; source: string; published_at: string | null }[];
    mail: {
        unread: number;
        more: boolean;
        inbox_url: string;
        messages: { subject: string; from: string; summary: string; received_at: string | null; important: boolean }[];
    } | null;
    attention: { key: string; tone: 'urgent' | 'soon'; count: number; label: string; href: string }[];
    tenders: { tone: 'found' | 'none' | 'info' | 'problem'; text: string; href: string | null } | null;
    agents: { key: string; label: string; count: number; href: string; tone?: 'urgent' }[];
}

function greeting(hour: number) {
    if (hour < 5) return 'Working late';
    if (hour < 12) return 'Good morning';
    if (hour < 17) return 'Good afternoon';
    return 'Good evening';
}

function WeatherIcon({ code, className }: { code: number; className?: string }) {
    const Icon =
        code === 0 ? Sun
        : code <= 2 ? CloudSun
        : code === 3 ? Cloud
        : code <= 48 ? CloudFog
        : code <= 57 ? CloudDrizzle
        : code <= 67 || (code >= 80 && code <= 82) ? CloudRain
        : code <= 86 ? CloudSnow
        : CloudLightning;
    return <Icon className={className} aria-hidden />;
}

function ago(iso: string | null) {
    return iso ? formatDistanceToNow(new Date(iso), { addSuffix: true }) : '';
}

/** One quiet line of date and weather, for when the money timeline is the headline. */
export function DayLine({ briefing }: { briefing?: Briefing }) {
    const { auth } = usePage<{ auth: { user: { name: string } | null } }>().props;
    const now = new Date();
    const weather = briefing?.weather;

    return (
        <p className="flex flex-wrap items-center gap-x-2 text-sm text-muted-foreground">
            {greeting(now.getHours())}, {auth.user?.name?.split(' ')[0] ?? 'there'}. It is{' '}
            {now.toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long' }).replace(',', '')}
            {weather && (
                <span className="flex items-center gap-1.5">
                    <WeatherIcon code={weather.code} className="size-4" /> {weather.temperature}°C in {weather.city}
                </span>
            )}
        </p>
    );
}

/** Personal briefing shown on the dashboard, with its own banner unless something else opens the page. */
export function DailyBriefing({ briefing, banner = true }: { briefing?: Briefing; banner?: boolean }) {
    const { auth } = usePage<{ auth: { user: { name: string } | null } }>().props;
    const firstName = auth.user?.name?.split(' ')[0] ?? 'there';
    const now = new Date();
    const [refreshing, setRefreshing] = useState(false);

    const refresh = () =>
        router.reload({ only: ['briefing'], onStart: () => setRefreshing(true), onFinish: () => setRefreshing(false) });

    const waiting = briefing?.attention.reduce((sum, item) => sum + item.count, 0) ?? 0;
    const summary = !briefing
        ? 'Gathering your briefing…'
        : waiting > 0
          ? `${waiting} ${waiting === 1 ? 'thing needs' : 'things need'} you today. Here is where to start.`
          : 'Nothing is waiting on you. A good day to chase new business.';

    return (
        <section className="space-y-4" aria-label="Your daily briefing">
            {/* Hero */}
            {banner && <div className="relative overflow-hidden rounded-2xl bg-gradient-to-br from-primary via-primary/90 to-primary/70 p-6 text-primary-foreground shadow-lg md:p-8">
                <div className="pointer-events-none absolute -right-16 -top-16 size-64 rounded-full bg-white/10 blur-2xl" />
                <div className="pointer-events-none absolute -bottom-24 left-1/3 size-72 rounded-full bg-white/5 blur-3xl" />
                <div className="relative flex flex-col gap-6 md:flex-row md:items-end md:justify-between">
                    <div className="animate-in fade-in slide-in-from-bottom-2 duration-500">
                        <p className="text-sm font-medium opacity-80">
                            {now.toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'long' })}
                        </p>
                        <h1 className="mt-1 text-3xl font-bold tracking-tight md:text-4xl">
                            {greeting(now.getHours())}, {firstName} <Sparkles className="inline size-7 align-baseline opacity-90" aria-hidden />
                        </h1>
                        <p className="mt-2 max-w-xl text-base opacity-90">{summary}</p>
                    </div>

                    <div className="flex items-center gap-3">
                        {briefing?.weather && (
                            <div className="flex items-center gap-4 rounded-xl bg-white/15 px-4 py-3 backdrop-blur-sm">
                                <WeatherIcon code={briefing.weather.code} className="size-10" />
                                <div>
                                    <p className="text-2xl font-semibold leading-none">{briefing.weather.temperature}°C</p>
                                    <p className="mt-1 text-xs opacity-90">
                                        {briefing.weather.condition} in {briefing.weather.city}
                                    </p>
                                    <p className="mt-0.5 flex gap-3 text-xs opacity-75">
                                        <span>H {briefing.weather.high}° · L {briefing.weather.low}°</span>
                                        {briefing.weather.rain_chance !== null && (
                                            <span className="flex items-center gap-0.5">
                                                <Droplets className="size-3" aria-hidden /> {briefing.weather.rain_chance}%
                                            </span>
                                        )}
                                        <span className="flex items-center gap-0.5">
                                            <Wind className="size-3" aria-hidden /> {briefing.weather.wind} km/h
                                        </span>
                                    </p>
                                </div>
                            </div>
                        )}
                        <button
                            type="button"
                            onClick={refresh}
                            disabled={refreshing}
                            className="rounded-full bg-white/15 p-2.5 transition hover:bg-white/25 disabled:opacity-60"
                            aria-label="Refresh briefing"
                        >
                            <RefreshCw className={cn('size-4', refreshing && 'animate-spin')} />
                        </button>
                    </div>
                </div>
            </div>}

            <Deferred data="briefing" fallback={<BriefingSkeleton />}>
                {briefing ? <BriefingCards briefing={briefing} /> : <BriefingSkeleton />}
            </Deferred>
        </section>
    );
}

function Panel({ icon: Icon, title, action, children, className }: {
    icon: typeof Inbox;
    title: string;
    action?: ReactNode;
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('flex flex-col rounded-2xl border bg-card p-5 shadow-sm animate-in fade-in slide-in-from-bottom-3 duration-500', className)}>
            <div className="mb-4 flex items-center justify-between">
                <h2 className="flex items-center gap-2 text-sm font-semibold">
                    <span className="flex size-7 items-center justify-center rounded-lg bg-primary/10 text-primary">
                        <Icon className="size-4" aria-hidden />
                    </span>
                    {title}
                </h2>
                {action}
            </div>
            <div className="flex-1">{children}</div>
        </div>
    );
}

function BriefingCards({ briefing }: { briefing: Briefing }) {
    const { attention, agents, brief, mail, news, tenders } = briefing;
    const TenderIcon = tenders?.tone === 'problem' ? AlertTriangle : Radar;

    return (
        <>
            {brief && <MorningBrief brief={brief} />}
            {tenders && (
                <div
                    className={cn(
                        'flex items-center gap-3 rounded-2xl border bg-card p-4 text-sm shadow-sm',
                        tenders.tone === 'problem' && 'border-amber-500/40 bg-amber-500/10',
                        tenders.tone === 'found' && 'border-emerald-500/40 bg-emerald-500/10',
                    )}
                >
                    <TenderIcon
                        className={cn('size-4 shrink-0', tenders.tone === 'problem' ? 'text-amber-600 dark:text-amber-400' : 'text-primary')}
                        aria-hidden
                    />
                    <p className="flex-1">{tenders.text}</p>
                    {tenders.href && (
                        <Link href={tenders.href} className="shrink-0 font-medium text-primary hover:underline">
                            {tenders.href.startsWith('/settings') ? 'Fix in settings' : 'See tenders'}
                        </Link>
                    )}
                </div>
            )}
            <div className={cn('grid gap-4', brief ? 'lg:grid-cols-2' : 'lg:grid-cols-3')}>
                {!brief && <Panel icon={CheckCircle2} title="Needs your attention">
                    {attention.length === 0 ? (
                        <p className="flex items-center gap-2 rounded-xl bg-emerald-500/10 p-4 text-sm text-emerald-700 dark:text-emerald-400">
                            <CheckCircle2 className="size-4" aria-hidden /> You are all caught up.
                        </p>
                    ) : (
                        <ul className="space-y-2">
                            {attention.map((item) => (
                                <li key={item.key}>
                                    <Link
                                        href={item.href}
                                        className="group flex items-center gap-3 rounded-xl border p-3 transition hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-md"
                                    >
                                        <span
                                            className={cn(
                                                'flex size-9 shrink-0 items-center justify-center rounded-lg text-sm font-bold',
                                                item.tone === 'urgent'
                                                    ? 'bg-red-500/10 text-red-600 dark:text-red-400'
                                                    : 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
                                            )}
                                        >
                                            {item.count}
                                        </span>
                                        <span className="flex-1 text-sm">{item.label}</span>
                                        <ArrowRight className="size-4 text-muted-foreground transition group-hover:translate-x-0.5 group-hover:text-primary" aria-hidden />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </Panel>}

                <Panel
                    icon={Mail}
                    title="Inbox"
                    action={mail && (
                        <a href={mail.inbox_url} target="_blank" rel="noreferrer" className="text-xs font-medium text-primary hover:underline">
                            Open Zoho Mail
                        </a>
                    )}
                >
                    {!mail ? (
                        <p className="text-sm text-muted-foreground">
                            Connect your mailbox to see which emails need a reply.{' '}
                            <Link href="/settings/email" className="font-medium text-primary hover:underline">
                                Connect it
                            </Link>
                        </p>
                    ) : mail.unread === 0 ? (
                        <p className="flex items-center gap-2 text-sm text-muted-foreground">
                            <Inbox className="size-4" aria-hidden /> Inbox zero. No unread mail.
                        </p>
                    ) : (
                        <>
                            <p className="mb-3 text-sm">
                                <span className="text-2xl font-bold">{mail.unread}{mail.more && '+'}</span>{' '}
                                <span className="text-muted-foreground">unread {mail.unread === 1 ? 'email' : 'emails'} to review</span>
                            </p>
                            <ul className="divide-y">
                                {mail.messages.map((m, i) => (
                                    <li key={i} className="py-2">
                                        <p className="flex items-center gap-1.5 text-sm font-medium">
                                            {m.important && <Star className="size-3.5 shrink-0 fill-amber-400 text-amber-400" aria-label="Important" />}
                                            <span className="truncate">{m.subject}</span>
                                        </p>
                                        <p className="truncate text-xs text-muted-foreground">
                                            {m.from} · {ago(m.received_at)}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                </Panel>

                <Panel icon={Bot} title="While you were away">
                    {agents.length === 0 ? (
                        <p className="text-sm text-muted-foreground">No AI or automation activity in the last 24 hours.</p>
                    ) : (
                        <ul className="space-y-2">
                            {agents.map((a) => (
                                <li key={a.key}>
                                    <Link href={a.href} className="flex items-center justify-between rounded-lg px-2 py-1.5 text-sm transition hover:bg-muted">
                                        <span>{a.label}</span>
                                        <span className={cn('font-semibold tabular-nums', a.tone === 'urgent' ? 'text-red-600 dark:text-red-400' : 'text-primary')}>
                                            {a.count}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                    <p className="mt-3 text-xs text-muted-foreground">Last 24 hours</p>
                </Panel>
            </div>

            {news.length > 0 && (
                <Panel icon={Newspaper} title="Business news">
                    <div className="-mx-1 flex snap-x gap-3 overflow-x-auto px-1 pb-2">
                        {news.map((n) => (
                            <a
                                key={n.url}
                                href={n.url}
                                target="_blank"
                                rel="noreferrer noopener"
                                className="group w-72 shrink-0 snap-start rounded-xl border p-4 transition hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-md"
                            >
                                <p className="text-xs font-medium text-primary">{n.source}</p>
                                <p className="mt-1 line-clamp-3 text-sm font-medium group-hover:underline">{n.title}</p>
                                <p className="mt-2 text-xs text-muted-foreground">{ago(n.published_at)}</p>
                            </a>
                        ))}
                    </div>
                </Panel>
            )}
        </>
    );
}

function BriefingSkeleton() {
    return (
        <div className="grid gap-4 lg:grid-cols-3">
            {[0, 1, 2].map((i) => (
                <div key={i} className="space-y-3 rounded-2xl border bg-card p-5">
                    <Skeleton className="h-5 w-40" />
                    <Skeleton className="h-12 w-full" />
                    <Skeleton className="h-12 w-full" />
                </div>
            ))}
        </div>
    );
}
