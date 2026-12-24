import AppLayout from '@/layouts/app-layout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Lock, CheckCircle2, Calendar } from 'lucide-react';
import { useState } from 'react';
import { cn } from '@/lib/utils';
import { format } from 'date-fns';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Accounting', href: '/accounting' },
    { title: 'Periods', href: '/accounting/periods' },
];

const STATUS_PILL: Record<string, string> = {
    open:    'bg-emerald-50 text-emerald-700 ring-emerald-200',
    closing: 'bg-amber-50 text-amber-700 ring-amber-200',
    closed:  'bg-slate-50 text-slate-600 ring-slate-200',
    locked:  'bg-red-50 text-red-700 ring-red-200',
};

interface Period {
    id: number; name: string; type: string; fiscal_year: number;
    period_number: number; starts_on: string; ends_on: string;
    status: string; closed_at: string | null;
    closed_by: { name: string } | null;
    is_adjustment_period: boolean;
}

interface NextYear {
    starts_on: string; ends_on: string; has_ended: boolean;
    profit: number; drafts: number; not_in_ledger: number;
}
interface LastYear { name: string; ends_on: string; entry_id: number | null }

const fmtMoney = (n: number) =>
    new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(n);
const fmtD = (d: string) => format(new Date(d), 'MMM d, yyyy');

function YearEnd({ next, last }: { next: NextYear | null; last: LastYear | null }) {
    const [busy, setBusy] = useState(false);

    function send(path: string, ends_on: string, question: string) {
        if (!confirm(question)) return;
        router.post(`/accounting/periods/${path}`, { ends_on }, {
            preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false),
        });
    }

    if (!next && !last) return null;

    return (
        <section aria-labelledby="year-end" className="bg-card border border-border rounded-lg divide-y divide-border">
            <h2 id="year-end" className="px-4 py-3 text-sm font-semibold">Year-end close</h2>
            {next && (
                <div className="px-4 py-3 flex items-start justify-between gap-4 flex-wrap">
                    <div className="text-sm space-y-1">
                        <p className="font-medium">{fmtD(next.starts_on)} to {fmtD(next.ends_on)}</p>
                        <p className="text-muted-foreground">
                            {next.profit < 0 ? 'Loss' : 'Profit'} {next.has_ended ? 'to carry forward' : 'so far'}: <span className="tabular-nums">{fmtMoney(Math.abs(next.profit))}</span>
                        </p>
                        {!next.has_ended && <p className="text-muted-foreground">You can close this year after it ends.</p>}
                        {next.has_ended && next.drafts > 0 && (
                            <p className="text-red-700">
                                {next.drafts} draft journal {next.drafts === 1 ? 'entry is' : 'entries are'} dated in this year. Post or delete first.
                            </p>
                        )}
                        {next.has_ended && next.not_in_ledger > 0 && (
                            <p className="text-amber-700">
                                {next.not_in_ledger} {next.not_in_ledger === 1 ? 'record from this year is' : 'records from this year are'} not in the ledger and would be left out.{' '}
                                <Link href="/accounting/journal" className="underline">Post them first</Link>
                            </p>
                        )}
                    </div>
                    {next.has_ended && (
                        <Button size="sm" disabled={busy || next.drafts > 0}
                            onClick={() => send('close-year', next.ends_on,
                                `Close the year ending ${fmtD(next.ends_on)}? Its ${next.profit < 0 ? 'loss' : 'profit'} of ${fmtMoney(Math.abs(next.profit))} moves to Retained Earnings and no more entries can be dated in it.`
                                + (next.not_in_ledger ? ` ${next.not_in_ledger} record(s) not in the ledger will be left out.` : ''))}>
                            Close year
                        </Button>
                    )}
                </div>
            )}
            {last && (
                <div className="px-4 py-3 flex items-center justify-between gap-4 flex-wrap">
                    <p className="text-sm">
                        {last.name} is closed.{' '}
                        {last.entry_id && <Link href={`/accounting/journal/${last.entry_id}`} className="underline">View closing entry</Link>}
                    </p>
                    <Button size="sm" variant="outline" disabled={busy}
                        onClick={() => send('reopen-year', last.ends_on,
                            `Reopen ${last.name}? The closing entry is reversed and all its months open again, except locked ones.`)}>
                        Reopen year
                    </Button>
                </div>
            )}
        </section>
    );
}

export default function AccountingPeriods({ periods, next_year, last_year }: {
    periods: Period[]; next_year: NextYear | null; last_year: LastYear | null;
}) {
    const [showCreate, setShowCreate] = useState(false);
    const { data, setData, post, processing, reset } = useForm({
        fiscal_year: new Date().getFullYear().toString(),
    });

    function closePeriod(id: number, lock: boolean) {
        const action = lock ? 'Lock' : 'Close';
        if (!confirm(`${action} this period?${lock ? ' Locked periods cannot be reopened.' : ''}`)) return;
        router.post(`/accounting/periods/${id}/close`, { lock }, { preserveScroll: true });
    }

    const byYear = periods.reduce((acc, p) => {
        if (!acc[p.fiscal_year]) acc[p.fiscal_year] = [];
        acc[p.fiscal_year].push(p);
        return acc;
    }, {} as Record<number, Period[]>);

    const years = Object.keys(byYear).map(Number).sort((a, b) => b - a);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Accounting Periods" />
            <div className="flex flex-col h-full">

                {/* SF header */}
                <div className="bg-card border-b border-border">
                    <div className="flex items-center justify-between px-6 py-3.5">
                        <div className="flex items-center gap-3">
                            <div className="h-8 w-8 rounded-md bg-primary/10 flex items-center justify-center">
                                <Calendar className="h-4 w-4 text-primary" />
                            </div>
                            <div>
                                <h1 className="text-base font-bold tracking-tight">Accounting Periods</h1>
                                <p className="text-xs text-muted-foreground">Manage fiscal years and period statuses (IAS 1)</p>
                            </div>
                        </div>
                        <Button size="sm" className="h-8 text-xs gap-1.5 bg-primary text-primary-foreground hover:bg-primary/90"
                            onClick={() => setShowCreate(!showCreate)}>
                            <Calendar className="h-3.5 w-3.5" /> Create Fiscal Year
                        </Button>
                    </div>
                </div>

                {/* Create form */}
                {showCreate && (
                    <div className="bg-primary/5 border-b border-primary/20 px-6 py-4 shrink-0">
                        <h3 className="text-sm font-semibold mb-3">Create Monthly Periods</h3>
                        <div className="flex items-end gap-3 flex-wrap">
                            <div className="space-y-1">
                                <Label className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">Fiscal Year *</Label>
                                <Input type="number" value={data.fiscal_year} onChange={e => setData('fiscal_year', e.target.value)} className="h-8 text-sm w-28" />
                            </div>
                            <Button size="sm" onClick={() => post('/accounting/periods', { onSuccess: () => { reset(); setShowCreate(false); } })} disabled={processing}>
                                Create 12 Periods
                            </Button>
                            <Button size="sm" variant="outline" onClick={() => setShowCreate(false)}>Cancel</Button>
                        </div>
                        <p className="text-xs text-muted-foreground mt-2">
                            Use the year it ends in. The first month is set under Company settings.
                        </p>
                    </div>
                )}

                {/* Content */}
                <div className="flex-1 overflow-auto bg-background p-6 space-y-6">
                    <YearEnd next={next_year} last={last_year} />

                    {periods.length === 0 && (
                        <div className="flex flex-col items-center justify-center py-20 text-muted-foreground">
                            <Calendar className="h-10 w-10 mb-3 opacity-20" />
                            <p className="font-medium">No accounting periods set up</p>
                            <p className="text-sm mt-1">Create your first fiscal year to start posting journal entries.</p>
                        </div>
                    )}

                    {years.map(year => (
                        <div key={year}>
                            <h2 className="text-sm font-semibold uppercase tracking-wider text-muted-foreground mb-2">
                                Fiscal Year {year}
                            </h2>
                            <div className="bg-card border border-border rounded-lg overflow-hidden">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="bg-muted/30 border-b border-border">
                                            {['Period','Dates','Status','Closed By','Actions'].map(h => (
                                                <th key={h} className="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wider text-muted-foreground">{h}</th>
                                            ))}
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border/50">
                                        {byYear[year].sort((a, b) => a.starts_on.localeCompare(b.starts_on)).map(p => (
                                            <tr key={p.id} className={cn('transition-colors', p.status === 'locked' ? 'opacity-60' : 'hover:bg-muted/20')}>
                                                <td className="px-4 py-2.5 font-medium text-sm">
                                                    {p.name}
                                                    {p.is_adjustment_period && <span className="ml-1.5 text-xs text-muted-foreground">(Adj.)</span>}
                                                </td>
                                                <td className="px-4 py-2.5 text-xs text-muted-foreground">
                                                    {fmtD(p.starts_on)} — {fmtD(p.ends_on)}
                                                </td>
                                                <td className="px-4 py-2.5">
                                                    <span className={cn('inline-flex items-center gap-1.5 text-xs font-medium px-2 py-0.5 rounded-full ring-1 capitalize',
                                                        STATUS_PILL[p.status] ?? STATUS_PILL.open)}>
                                                        {p.status === 'locked' && <Lock className="h-2.5 w-2.5" />}
                                                        {p.status}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-2.5 text-xs text-muted-foreground">
                                                    {p.closed_by?.name ?? '—'}
                                                    {p.closed_at && <span className="ml-1">{fmtD(p.closed_at)}</span>}
                                                </td>
                                                <td className="px-4 py-2.5">
                                                    <div className="flex items-center gap-1.5">
                                                        {p.status === 'open' && (
                                                            <>
                                                                <Button size="sm" variant="outline" className="h-6 text-xs gap-1"
                                                                    onClick={() => closePeriod(p.id, false)}>
                                                                    <CheckCircle2 className="h-3 w-3" /> Close
                                                                </Button>
                                                                <Button size="sm" variant="ghost" className="h-6 text-xs gap-1 text-red-600 hover:text-red-700"
                                                                    onClick={() => closePeriod(p.id, true)}>
                                                                    <Lock className="h-3 w-3" /> Lock
                                                                </Button>
                                                            </>
                                                        )}
                                                        {p.status === 'closed' && (
                                                            <Button size="sm" variant="ghost" className="h-6 text-xs gap-1 text-red-600"
                                                                onClick={() => closePeriod(p.id, true)}>
                                                                <Lock className="h-3 w-3" /> Lock
                                                            </Button>
                                                        )}
                                                        {p.status === 'locked' && (
                                                            <span className="text-xs text-muted-foreground flex items-center gap-1">
                                                                <Lock className="h-3 w-3" /> Immutable
                                                            </span>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    ))}
                </div>
            </div>
        </AppLayout>
    );
}