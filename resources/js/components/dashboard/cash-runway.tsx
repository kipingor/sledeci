import { Deferred, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Skeleton } from '@/components/ui/skeleton';
import { payDay, project, rescue, type Plan, type Projection, type Runway, type RunwayInvoice, type Step } from '@/lib/cash-runway';
import { cn } from '@/lib/utils';

const HEIGHT = 340;
const PAD = { top: 36, right: 16, bottom: 28, left: 52 };
const IN = '#0f8a5f';
const OUT = '#c2571a';

/** The dashboard's opening: the next 60 days of money, which the user can rearrange. */
export function CashRunway({ runway }: { runway?: Runway }) {
    return (
        <Deferred data="runway" fallback={<RunwaySkeleton />}>
            {runway ? <Timeline runway={runway} /> : <RunwaySkeleton />}
        </Deferred>
    );
}

function Timeline({ runway }: { runway: Runway }) {
    const { auth } = usePage<{ auth: { user: { id: number } } }>().props;
    // Kept for this tab only: a typed balance is true today, not next week.
    const storageKey = `runway-balance:${auth.user.id}:${runway.today}`;
    const [typed, setTyped] = useState<number | null>(() => {
        const saved = sessionStorage.getItem(storageKey);
        return saved === null ? null : Number(saved);
    });
    const [plan, setPlan] = useState<Plan>({});
    const [spending, setSpending] = useState(true);
    const [selected, setSelected] = useState<string | null>(null);

    const picture = useRef<HTMLDivElement>(null);

    const balance = typed ?? runway.balance;
    const projection = useMemo(() => project(runway, balance ?? 0, plan, spending), [runway, balance, plan, spending]);
    const fix = useMemo(() => (balance === null ? null : rescue(runway, balance, plan, spending)), [runway, balance, plan, spending]);

    const money = (n: number) => formatMoney(n, runway.currency);
    const date = (day: number, weekday = true) => formatDay(runway.today, day, weekday);
    const late = runway.invoices.filter((i) => i.day < 0);
    const lateTotal = late.reduce((sum, i) => sum + i.amount, 0);
    const empty = runway.invoices.length === 0 && runway.bills.length === 0;

    const changed = Object.keys(plan).length > 0;

    const saveBalance = (value: number | null) => {
        if (value === null) sessionStorage.removeItem(storageKey);
        else sessionStorage.setItem(storageKey, String(value));
        setTyped(value);
    };
    const move = (id: number, day: number | null) => setPlan((p) => ({ ...p, [id]: day }));

    const headline =
        balance === null ? 'How much money do you have today?'
        : projection.runsOut === 0 ? 'You are out of money today'
        : projection.runsOut !== null ? `${changed ? 'With your changes, your' : 'Your'} money runs out on ${date(projection.runsOut)}`
        : `${changed ? 'With your changes, your' : 'Your'} money lasts the next ${runway.days} days`;

    const chosen = runway.invoices.find((i) => `inv-${i.id}` === selected);
    const chosenBill = runway.bills.find((b) => b.id === selected);

    return (
        <section aria-label="Your money for the next 60 days">
            <h1 className="max-w-3xl text-3xl font-semibold tracking-tight text-balance md:text-5xl">{headline}</h1>

            <div className="mt-3 max-w-2xl space-y-2 text-base text-muted-foreground">
                {balance === null ? (
                    <p>Your books have no bank or cash balance yet. Type it in to see how long it lasts.</p>
                ) : projection.runsOut !== null ? (
                    <p>
                        At the lowest point, on {date(projection.lowest.day)}, you are {money(-projection.lowest.amount)} short.
                        {lateTotal > 0 && ` Customers are late paying you ${money(lateTotal)}.`}
                    </p>
                ) : (
                    <p>The lowest it gets is {money(projection.lowest.amount)}, on {date(projection.lowest.day)}.</p>
                )}
                {fix && (
                    <p className="flex flex-wrap items-center gap-3 text-foreground">
                        <span>
                            If {names(fix.invoices)} {fix.invoices.length === 1 ? `pays the ${money(fix.invoices[0].amount)} they owe` : 'pay'} by {date(fix.plan[fix.invoices[0].id]!)}, it lasts.
                        </span>
                        <Button size="sm" onClick={() => {
                            setPlan(fix.plan);
                            setSelected(`inv-${fix.invoices[0].id}`);
                            picture.current?.scrollIntoView({ block: 'nearest' }); // it is below the fold on a phone
                        }}>
                            Show me
                        </Button>
                    </p>
                )}
            </div>

            <BalanceLine runway={runway} typed={typed} balance={balance} money={money} onSave={saveBalance} />

            <div className="mt-6 grid gap-6 lg:grid-cols-[13rem_1fr]">
                {late.length > 0 && (
                    <LateShelf invoices={late} plan={plan} selected={selected} money={money} date={date} onSelect={setSelected} />
                )}
                <div ref={picture} className={cn('min-w-0', late.length === 0 && 'lg:col-span-2')}>
                    {empty ? (
                        <div className="rounded-xl bg-muted/50 p-8">
                            <p className="max-w-md">No unpaid invoices or bills in the next {runway.days} days. Send an invoice and it shows up here on the day it is due.</p>
                            <Button asChild className="mt-4"><Link href="/invoices/create">Create an invoice</Link></Button>
                        </div>
                    ) : (
                        <Chart
                            runway={runway} projection={projection} known={balance !== null} selected={selected}
                            onSelect={setSelected} onMove={move} money={money} date={date}
                        />
                    )}
                </div>
            </div>

            {chosen && (
                <InvoicePanel key={chosen.id} invoice={chosen} runway={runway} day={payDay(chosen, plan)} money={money} date={date} onMove={(day) => move(chosen.id, day)} />
            )}
            {chosenBill && (
                <div className="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border p-5">
                    <p><strong className="font-semibold">{chosenBill.label}</strong>, {money(chosenBill.amount)} on {date(chosenBill.day)}. {chosenBill.detail}.</p>
                    <Button asChild variant="outline" size="sm"><Link href={chosenBill.href}>Open</Link></Button>
                </div>
            )}

            <Footnotes runway={runway} spending={spending} setSpending={setSpending} money={money} changed={changed} reset={() => setPlan({})} />
            {!empty && balance !== null && <StepTable projection={projection} money={money} date={date} />}
        </section>
    );
}

function BalanceLine({ runway, typed, balance, money, onSave }: {
    runway: Runway; typed: number | null; balance: number | null; money: (n: number) => string; onSave: (value: number | null) => void;
}) {
    const [editing, setEditing] = useState(false);

    if (editing || balance === null) {
        return (
            <form
                className="mt-4 flex max-w-md items-center gap-2"
                onSubmit={(e) => {
                    e.preventDefault();
                    const value = Number(String(new FormData(e.currentTarget).get('balance')).replace(/[,\s]/g, ''));
                    if (Number.isFinite(value)) { onSave(value); setEditing(false); }
                }}
            >
                <label htmlFor="runway-balance" className="shrink-0 text-sm">{runway.currency}</label>
                <Input id="runway-balance" name="balance" inputMode="decimal" required pattern="-?[\d,\s]+(\.\d+)?" title="Numbers only, for example 250,000"
                    defaultValue={balance ?? ''} autoFocus={editing} aria-label="Money you have today" />
                <Button type="submit">Use this</Button>
            </form>
        );
    }

    return (
        <p className="mt-4 text-sm">
            Starting from <strong className="font-semibold">{money(balance)}</strong> today, {typed === null ? 'the balance in your books' : 'the figure you typed'}.{' '}
            <button type="button" className="font-medium underline underline-offset-4" onClick={() => setEditing(true)}>Change</button>
            {typed !== null && runway.balance !== null && (
                <> <button type="button" className="font-medium underline underline-offset-4" onClick={() => onSave(null)}>Use my books</button></>
            )}
            {typed === null && runway.unposted && (
                <span className="block text-muted-foreground">Some payments or expenses are not in your books yet, so this may be out of date.</span>
            )}
        </p>
    );
}

function LateShelf({ invoices, plan, selected, money, date, onSelect }: {
    invoices: RunwayInvoice[]; plan: Plan; selected: string | null; money: (n: number) => string;
    date: (day: number, weekday?: boolean) => string; onSelect: (key: string) => void;
}) {
    return (
        <div className="min-w-0">
            <h2 className="text-sm font-semibold">Late customers</h2>
            <p className="text-xs text-muted-foreground">Not counted until you pick a day</p>
            <ul className="mt-2 flex gap-2 overflow-x-auto pb-1 lg:max-h-80 lg:flex-col lg:overflow-y-auto">
                {[...invoices].sort((a, b) => b.amount - a.amount).map((invoice) => {
                    const day = payDay(invoice, plan);
                    return (
                        <li key={invoice.id} className="shrink-0">
                            <button
                                type="button" aria-pressed={selected === `inv-${invoice.id}`} onClick={() => onSelect(`inv-${invoice.id}`)}
                                className={cn(
                                    'w-44 rounded-lg border border-dashed px-3 py-2 text-left transition-colors hover:border-foreground lg:w-full',
                                    day !== null && 'border-solid border-[#0f8a5f] bg-[#0f8a5f]/10',
                                    selected === `inv-${invoice.id}` && 'ring-2 ring-foreground ring-inset',
                                )}
                            >
                                <span className="block truncate text-sm font-medium">{invoice.client}</span>
                                <span className="block text-sm tabular-nums">{money(invoice.amount)}</span>
                                <span className="block text-xs text-muted-foreground">
                                    {day !== null ? `If paid ${date(day, false)}` : daysLate(invoice)}
                                </span>
                            </button>
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}

function Chart({ runway, projection, known, selected, onSelect, onMove, money, date }: {
    runway: Runway; projection: Projection; known: boolean; selected: string | null; onSelect: (key: string) => void;
    onMove: (id: number, day: number) => void; money: (n: number) => string; date: (day: number, weekday?: boolean) => string;
}) {
    const box = useRef<HTMLDivElement>(null);
    const [width, setWidth] = useState(800);
    const [hover, setHover] = useState<number | null>(null);

    useEffect(() => {
        const observer = new ResizeObserver(([entry]) => setWidth(entry.contentRect.width));
        observer.observe(box.current!);
        return () => observer.disconnect();
    }, []);

    const { closing } = projection;
    // Without a starting balance there is no line to climb, so every payment stands on zero.
    const steps = known ? projection.steps : projection.steps.map((s) => ({ ...s, from: 0, to: s.amount }));
    const values = [0, ...(known ? closing : []), ...steps.flatMap((s) => [s.from, s.to])];
    const ticks = niceTicks(Math.min(...values), Math.max(...values));
    const [low, high] = [ticks[0], ticks[ticks.length - 1]];
    const x = (day: number) => PAD.left + (day / runway.days) * (width - PAD.left - PAD.right);
    const y = (value: number) => PAD.top + ((high - value) / (high - low || 1)) * (HEIGHT - PAD.top - PAD.bottom);
    const dayAt = (clientX: number) => {
        const left = clientX - box.current!.getBoundingClientRect().left;
        return Math.min(runway.days, Math.max(0, Math.round(((left - PAD.left) / (width - PAD.left - PAD.right)) * runway.days)));
    };

    // The line itself is the story: it slopes with daily spending and steps at every payment.
    const line = closing.map((value, day) => {
        const today = steps.filter((s) => s.day === day);
        const start = today[0]?.from ?? value;
        return `${day === 0 ? 'M' : 'L'}${x(day)},${y(start)}${today.map((s) => `V${y(s.to)}`).join('')}`;
    }).join('');
    const area = `${line}V${y(0)}H${x(0)}Z`;
    const labels = placeLabels(steps, known ? closing : [], selected, x, y, width);
    const every = width < 560 ? 14 : 7;

    return (
        <div
            ref={box} className="relative select-none" style={{ height: HEIGHT }}
            onPointerMove={(e) => setHover(dayAt(e.clientX))} onPointerLeave={() => setHover(null)}
        >
            <svg width={width} height={HEIGHT} className="absolute inset-0 overflow-visible" aria-hidden>
                <defs>
                    <clipPath id="runway-above"><rect x={0} y={0} width={width} height={Math.max(0, y(0))} /></clipPath>
                    <clipPath id="runway-below"><rect x={0} y={y(0)} width={width} height={HEIGHT} /></clipPath>
                </defs>
                {ticks.map((tick) => (
                    <g key={tick}>
                        <line x1={PAD.left} x2={width - PAD.right} y1={y(tick)} y2={y(tick)} className={tick === 0 ? 'stroke-foreground/50' : 'stroke-border'} />
                        <text x={PAD.left - 8} y={y(tick) + 4} textAnchor="end" className="fill-muted-foreground text-[11px] tabular-nums">{compact(tick)}</text>
                    </g>
                ))}
                {Array.from({ length: Math.floor(runway.days / every) + 1 }, (_, i) => i * every).map((day) => (
                    <text key={day} x={x(day)} y={HEIGHT - 6} textAnchor={day === 0 ? 'start' : 'middle'} className="fill-muted-foreground text-[11px]">
                        {day === 0 ? 'Today' : date(day, false)}
                    </text>
                ))}
                {known && (
                    <>
                        <path d={area} clipPath="url(#runway-above)" className="fill-foreground/5" />
                        <path d={area} clipPath="url(#runway-below)" className="fill-red-500/20" />
                        <path d={line} fill="none" strokeWidth={2} strokeLinejoin="round" className="stroke-foreground" />
                    </>
                )}
                {hover !== null && <line x1={x(hover)} x2={x(hover)} y1={PAD.top} y2={HEIGHT - PAD.bottom} className="stroke-foreground/30" />}
                {steps.map((s) => (
                    <line key={s.key} x1={x(s.day)} x2={x(s.day)} y1={y(s.from)} y2={y(s.to)} stroke={s.amount > 0 ? IN : OUT}
                        strokeWidth={selected === s.key ? 12 : 7} strokeLinecap="round" />
                ))}
                {labels.map(({ step, left, top, anchor }) => (
                    <text key={step.key} x={left} y={top} textAnchor={anchor} className="fill-foreground text-xs font-medium" paintOrder="stroke" stroke="var(--background)" strokeWidth={4}>
                        {short(step.label)} <tspan className="fill-muted-foreground font-normal">{step.amount > 0 ? '+' : '−'}{compact(Math.abs(step.amount))}</tspan>
                    </text>
                ))}
            </svg>

            {steps.map((step) => (
                <StepHandle key={step.key} step={step} left={x(step.day)} top={Math.min(y(step.from), y(step.to))} height={Math.abs(y(step.to) - y(step.from))}
                    days={runway.days} dayAt={dayAt} onSelect={onSelect} onMove={onMove}
                    name={`${step.label}, ${step.amount > 0 ? 'pays you' : 'you pay'} ${money(Math.abs(step.amount))} on ${date(step.day)}`} />
            ))}

            {hover !== null && known && (
                <div className="pointer-events-none absolute top-0 z-10 w-52 rounded-lg border bg-popover p-3 text-sm shadow-md"
                    style={{ left: Math.min(width - 208, Math.max(0, x(hover) + (x(hover) > width / 2 ? -220 : 12))) }}>
                    <p className="font-semibold tabular-nums">{money(closing[hover])}</p>
                    <p className="text-muted-foreground">{date(hover)}</p>
                    {steps.filter((s) => s.day === hover).map((s) => (
                        <p key={s.key} className="mt-1 flex items-center gap-2">
                            <span className="h-0.5 w-3 shrink-0" style={{ background: s.amount > 0 ? IN : OUT }} />
                            <span className="truncate">{s.label}</span>
                            <span className="ml-auto tabular-nums">{s.amount > 0 ? '+' : '−'}{compact(Math.abs(s.amount))}</span>
                        </p>
                    ))}
                </div>
            )}
        </div>
    );
}

/** Invisible, finger-sized target over a step. Customer payments can be dragged, or moved with the arrow keys. */
function StepHandle({ step, left, top, height, days, dayAt, onSelect, onMove, name }: {
    step: Step; left: number; top: number; height: number; days: number; dayAt: (clientX: number) => number;
    onSelect: (key: string) => void; onMove: (id: number, day: number) => void; name: string;
}) {
    const id = step.invoice?.id;
    const size = Math.max(28, height);

    return (
        <button
            type="button" aria-label={name} onClick={() => onSelect(step.key)}
            className={cn('absolute w-7 -translate-x-1/2 rounded-md focus-visible:outline-2 focus-visible:outline-ring', id && 'cursor-ew-resize touch-none')}
            style={{ left, top: top - (size - height) / 2, height: size }}
            onPointerDown={(e: PointerEvent<HTMLButtonElement>) => {
                onSelect(step.key);
                if (id) e.currentTarget.setPointerCapture(e.pointerId);
            }}
            onPointerMove={(e) => {
                if (id && e.currentTarget.hasPointerCapture(e.pointerId)) onMove(id, dayAt(e.clientX));
            }}
            onKeyDown={(e: KeyboardEvent) => {
                const by = { ArrowLeft: -1, ArrowRight: 1 }[e.key];
                if (id && by) {
                    e.preventDefault();
                    onSelect(step.key);
                    onMove(id, Math.min(days, Math.max(0, step.day + by)));
                }
            }}
        />
    );
}

function InvoicePanel({ invoice, runway, day, money, date, onMove }: {
    invoice: RunwayInvoice; runway: Runway; day: number | null; money: (n: number) => string;
    date: (day: number, weekday?: boolean) => string; onMove: (day: number | null) => void;
}) {
    const [confirming, setConfirming] = useState(false);
    const [sending, setSending] = useState(false);
    const isLate = invoice.day < 0;

    const remind = () => router.post(`/invoices/${invoice.id}/reminder`, {}, {
        only: ['runway', 'flash'], preserveScroll: true, preserveState: true,
        onStart: () => setSending(true), onFinish: () => { setSending(false); setConfirming(false); },
    });

    return (
        <div className="mt-4 grid gap-6 rounded-xl border p-5 md:grid-cols-2 md:items-center">
            <div>
                <p className="text-lg font-semibold">{invoice.client} owes you {money(invoice.amount)}</p>
                <p className="text-sm text-muted-foreground">
                    {invoice.number} {isLate ? `is ${daysLate(invoice)}` : `is due on ${date(invoice.day)}`}
                    {invoice.reminded_at && `. Last reminder sent ${invoice.reminded_at === runway.today ? 'today' : `on ${formatDay(invoice.reminded_at, 0, false)}`}`}.
                </p>
                <div className="mt-4 flex flex-wrap items-center gap-2">
                    {confirming && invoice.reminder ? (
                        <>
                            <p className="w-full text-sm">
                                Send {invoice.client} a reminder {invoice.reminder.channel === 'email' ? 'by email, with the invoice attached,' : 'by WhatsApp or SMS'} to {invoice.reminder.to}?
                            </p>
                            <Button size="sm" onClick={remind} disabled={sending}>{sending ? 'Sending…' : 'Send reminder'}</Button>
                            <Button size="sm" variant="ghost" onClick={() => setConfirming(false)}>Cancel</Button>
                        </>
                    ) : (
                        <>
                            {isLate && runway.can_act && invoice.reminder && <Button size="sm" onClick={() => setConfirming(true)}>Send a reminder</Button>}
                            <Button asChild size="sm" variant="outline"><Link href={invoice.href}>Open invoice</Link></Button>
                        </>
                    )}
                </div>
                {isLate && runway.can_act && !invoice.reminder && (
                    <p className="mt-2 text-sm text-muted-foreground">Add an email address to this client to send reminders from here.</p>
                )}
            </div>
            <div>
                <label htmlFor="runway-day" className="text-sm">
                    {day === null ? 'When do you think they will pay?' : <>Counted on <strong className="font-semibold">{date(day)}</strong></>}
                </label>
                <input id="runway-day" type="range" min={0} max={runway.days} value={day ?? 0} onChange={(e) => onMove(Number(e.target.value))}
                    aria-valuetext={day === null ? 'Not counted' : date(day)} className="mt-3 w-full accent-[#0f8a5f]" />
                <div className="mt-1 flex justify-between text-xs text-muted-foreground">
                    <span>Today</span>
                    {day !== null && <button type="button" className="underline underline-offset-4" onClick={() => onMove(null)}>Don't count it</button>}
                    <span>{date(runway.days, false)}</span>
                </div>
            </div>
        </div>
    );
}

function Footnotes({ runway, spending, setSpending, money, changed, reset }: {
    runway: Runway; spending: boolean; setSpending: (on: boolean) => void; money: (n: number) => string; changed: boolean; reset: () => void;
}) {
    return (
        <div className="mt-4 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm text-muted-foreground">
            {runway.monthly_spending > 0 && (
                <label className="flex items-center gap-2">
                    <input type="checkbox" checked={spending} onChange={(e) => setSpending(e.target.checked)} className="size-4 accent-foreground" />
                    Include usual spending, about {money(runway.monthly_spending)} a month
                </label>
            )}
            {!runway.payroll_included && <span>Salaries are not included, because your role can't see payroll.</span>}
            {runway.unconverted > 0 && (
                <span>{runway.unconverted} foreign-currency {runway.unconverted === 1 ? 'item is' : 'items are'} left out, because there is no exchange rate.</span>
            )}
            {changed && <button type="button" className="font-medium text-foreground underline underline-offset-4" onClick={reset}>Undo my changes</button>}
        </div>
    );
}

function StepTable({ projection, money, date }: { projection: Projection; money: (n: number) => string; date: (day: number) => string }) {
    return (
        <details className="mt-3 text-sm">
            <summary className="cursor-pointer font-medium">See it as a list</summary>
            <div className="mt-2 overflow-x-auto">
                <table className="w-full max-w-3xl tabular-nums">
                    <thead>
                        <tr className="border-b text-left text-muted-foreground"><th className="py-2 font-normal">Date</th><th className="font-normal">Who</th><th className="text-right font-normal">In or out</th><th className="text-right font-normal">Money left</th></tr>
                    </thead>
                    <tbody>
                        {projection.steps.map((s) => (
                            <tr key={s.key} className="border-b">
                                <td className="py-2 pr-4 whitespace-nowrap">{date(s.day)}</td>
                                <td className="pr-4"><Link href={(s.invoice ?? s.bill)!.href} className="hover:underline">{s.label}</Link></td>
                                <td className="pr-4 text-right whitespace-nowrap">{s.amount > 0 ? '+' : '−'}{money(Math.abs(s.amount))}</td>
                                <td className={cn('text-right whitespace-nowrap', s.to < 0 && 'font-semibold text-red-600 dark:text-red-400')}>{money(s.to)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </details>
    );
}

function RunwaySkeleton() {
    return (
        <div className="space-y-4" aria-hidden>
            <Skeleton className="h-12 w-2/3" />
            <Skeleton className="h-5 w-1/2" />
            <Skeleton className="h-80 w-full" />
        </div>
    );
}

function formatMoney(n: number, currency: string) {
    return new Intl.NumberFormat('en-KE', { style: 'currency', currency, currencyDisplay: 'code', maximumFractionDigits: 0 }).format(n);
}

function compact(n: number) {
    return new Intl.NumberFormat('en', { notation: 'compact', maximumFractionDigits: 1 }).format(n);
}

function formatDay(today: string, day: number, weekday: boolean) {
    const [y, m, d] = today.split('-').map(Number);
    return new Date(y, m - 1, d + day).toLocaleDateString('en-GB', { day: 'numeric', month: weekday ? 'long' : 'short', ...(weekday && { weekday: 'long' }) }).replace(',', '');
}

function daysLate(invoice: RunwayInvoice) {
    return `${-invoice.day} ${invoice.day === -1 ? 'day' : 'days'} late`;
}

function names(invoices: RunwayInvoice[]) {
    return new Intl.ListFormat('en', { type: 'conjunction' }).format(invoices.length > 3 ? [`${invoices.length} late customers`] : invoices.map((i) => i.client));
}

function short(label: string) {
    return label.length > 18 ? `${label.slice(0, 17).trimEnd()}…` : label;
}

/** Four or so round numbers covering the range, always including zero. */
function niceTicks(min: number, max: number) {
    const rough = (max - min || 1) / 4;
    const power = 10 ** Math.floor(Math.log10(rough));
    const size = [1, 2, 5, 10].map((n) => n * power).find((n) => n >= rough)!;
    const ticks = [];
    for (let i = Math.floor(min / size); i <= Math.ceil(max / size); i++) ticks.push(i * size);
    return ticks;
}

type Box = [left: number, top: number, right: number, bottom: number];

/** Name the selected step, then the biggest, wherever a label fits clear of the bars, the line and other labels. The rest are in the hover card and the list. */
function placeLabels(steps: Step[], closing: number[], selected: string | null, x: (day: number) => number, y: (value: number) => number, width: number) {
    const taken: Box[] = [
        ...steps.map((s): Box => [x(s.day) - 5, Math.min(y(s.from), y(s.to)) - 4, x(s.day) + 5, Math.max(y(s.from), y(s.to)) + 4]),
        ...closing.slice(1).map((value, i): Box => [x(i), Math.min(y(value), y(closing[i])) - 1, x(i + 1), y(value) + 1]).filter((_, i) => !steps.some((s) => s.day === i + 1)),
    ];
    const free = (box: Box) => box[0] > PAD.left && box[2] < width && box[1] > 0 && box[3] < HEIGHT - PAD.bottom + 4
        && !taken.some((t) => box[0] < t[2] && box[2] > t[0] && box[1] < t[3] && box[3] > t[1]);

    return [...steps]
        .sort((a, b) => Number(b.key === selected) - Number(a.key === selected) || Math.abs(b.amount) - Math.abs(a.amount))
        .flatMap((step) => {
            const textWidth = (short(step.label).length + 6) * 6.6;
            const [high, low] = [Math.min(y(step.from), y(step.to)), Math.max(y(step.from), y(step.to))];
            const spots = [high - 10, high + 12, low + 20, (high + low) / 2, high - 26, low + 36];
            if (step.amount < 0 && step.from === 0) spots.reverse(); // hangs from zero: name it at its free end
            for (const top of spots) {
                for (const anchor of ['start', 'end'] as const) {
                    const left = x(step.day) + (anchor === 'start' ? 9 : -9);
                    const from = anchor === 'start' ? left : left - textWidth;
                    const box: Box = [from, top - 11, from + textWidth, top + 4];
                    if (free(box)) {
                        taken.push(box);
                        return [{ step, left, top, anchor }];
                    }
                }
            }
            return [];
        })
        .slice(0, 10); // more than this is noise
}
