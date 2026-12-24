import AppLayout from '@/layouts/app-layout';
import { Head, router, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { AlertTriangle, FileText, Printer } from 'lucide-react';
import { useState } from 'react';
import { cn } from '@/lib/utils';
import { format, parseISO } from 'date-fns';

interface Line { label: string; amount: number; value: number | null; hint: string | null; total: boolean; field: string | null }
interface Row { date: string; reference: string | null; name: string | null; pin: string | null; net: number; vat: number }
interface Props {
    title: string;
    path: string;
    period: string;
    periods: { value: string; label: string }[];
    data: {
        lines: Line[];
        notes: string[];
        dates: { label: string; date: string }[];
        lists: { title: string; rows: Row[] }[];
    };
}

const fmt = (n: number) =>
    new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(n);

/** VAT and income tax worksheets: figures from the books plus boxes for what Sledeci doesn't hold. */
export default function TaxReturn(props: Props) {
    // A different return or period starts with its own figures.
    return <Worksheet key={`${props.path}|${props.period}`} {...props} />;
}

function Worksheet({ title, path, period, periods, data }: Props) {
    const { errors } = usePage().props;
    const [entered, setEntered] = useState<Record<string, string>>(() =>
        Object.fromEntries(data.lines.filter(l => l.field && l.amount).map(l => [l.field, String(l.amount)])),
    );
    const periodLabel = periods.find(p => p.value === period)?.label ?? period;
    const hasValues = data.lines.some(l => l.value !== null);

    function recalculate(e: React.FormEvent) {
        e.preventDefault();
        router.get(path, { period, ...Object.fromEntries(Object.entries(entered).filter(([, v]) => v !== '')) },
            { preserveScroll: true, preserveState: true });
    }

    return (
        <AppLayout breadcrumbs={[{ title: 'Accounting', href: '/accounting' }, { title, href: path }]}>
            <Head title={title} />
            <div className="flex flex-col h-full">
                <div className="bg-card border-b border-border flex flex-wrap items-center justify-between gap-3 px-6 py-3.5">
                    <div className="flex items-center gap-3">
                        <div className="h-8 w-8 rounded-md bg-primary/10 flex items-center justify-center">
                            <FileText className="h-4 w-4 text-primary" />
                        </div>
                        <div>
                            <h1 className="text-base font-bold tracking-tight">{title} worksheet</h1>
                            <p className="text-xs text-muted-foreground">
                                {periodLabel}
                                {data.dates.map(d => ` · ${d.label} ${format(parseISO(d.date), 'd MMMM yyyy')}`)}
                            </p>
                        </div>
                    </div>
                    <div className="flex items-center gap-2 print:hidden">
                        <select
                            aria-label="Period"
                            value={period}
                            onChange={e => router.get(path, { period: e.target.value })}
                            className="h-8 rounded-md border border-input bg-background px-2 text-xs"
                        >
                            {!periods.some(p => p.value === period) && <option value={period}>{period}</option>}
                            {periods.map(p => <option key={p.value} value={p.value}>{p.label}</option>)}
                        </select>
                        <Button variant="outline" size="sm" className="h-8 text-xs gap-1.5" onClick={() => window.print()}>
                            <Printer className="h-3.5 w-3.5" /> Print
                        </Button>
                    </div>
                </div>

                <div className="flex-1 overflow-auto bg-background p-6">
                    <div className="max-w-3xl mx-auto space-y-5">
                        <p className="text-sm text-muted-foreground">
                            Use these figures to fill in your return, and check them with your accountant first. Sledeci does not file
                            anything or send it to the tax authority, and it does not keep what you type here, so print a copy.
                        </p>

                        {data.notes.length > 0 && (
                            <div className="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200">
                                <p className="flex items-center gap-2 font-semibold"><AlertTriangle className="h-4 w-4" /> Check before you file</p>
                                <ul className="mt-2 list-disc space-y-1 pl-5">{data.notes.map(n => <li key={n}>{n}</li>)}</ul>
                            </div>
                        )}

                        <form onSubmit={recalculate} className="bg-card border border-border rounded-lg p-5">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="text-xs text-muted-foreground">
                                        <th className="pb-2 text-left font-medium">Line</th>
                                        {hasValues && <th className="pb-2 text-right font-medium">Value before VAT</th>}
                                        <th className="pb-2 text-right font-medium">{hasValues ? 'VAT (KES)' : 'Amount (KES)'}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.lines.map((l, i) => (
                                        <tr key={i} className={cn('border-t border-border', l.total && 'bg-muted/30 font-semibold')}>
                                            <td className="px-2 py-2">
                                                {l.field ? <label htmlFor={l.field}>{l.label}</label> : l.label}
                                                {l.hint && <p className="text-xs font-normal text-muted-foreground">{l.hint}</p>}
                                                {l.field && errors[l.field] && <p role="alert" className="text-xs text-destructive">{errors[l.field]}</p>}
                                            </td>
                                            {hasValues && <td className="px-2 py-2 text-right tabular-nums">{l.value !== null && fmt(l.value)}</td>}
                                            <td className="px-2 py-2 text-right tabular-nums">
                                                {l.field ? (
                                                    <Input
                                                        id={l.field} type="number" step="0.01" min="0" placeholder="0.00"
                                                        value={entered[l.field] ?? ''}
                                                        onChange={e => setEntered(p => ({ ...p, [l.field!]: e.target.value }))}
                                                        className="ml-auto h-8 w-36 text-right"
                                                    />
                                                ) : fmt(l.amount)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            <div className="mt-4 flex justify-end print:hidden">
                                <Button type="submit" size="sm">Recalculate</Button>
                            </div>
                        </form>

                        {data.lists.map(list => (
                            <div key={list.title} className="bg-card border border-border rounded-lg p-5">
                                <h2 className="mb-3 text-sm font-semibold">{list.title}</h2>
                                {list.rows.length === 0 ? <p className="text-sm text-muted-foreground">None in this period.</p> : (
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="text-left text-xs text-muted-foreground">
                                                <th className="pb-2 font-medium">Date</th>
                                                <th className="pb-2 font-medium">Record</th>
                                                <th className="pb-2 font-medium">Name</th>
                                                <th className="pb-2 text-right font-medium">Before VAT</th>
                                                <th className="pb-2 text-right font-medium">VAT</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {list.rows.map((r, i) => (
                                                <tr key={i} className="border-t border-border">
                                                    <td className="py-1.5 pr-3 whitespace-nowrap">{r.date}</td>
                                                    <td className="py-1.5 pr-3">{r.reference}</td>
                                                    <td className="py-1.5 pr-3">{r.name}{r.pin && <span className="block text-xs text-muted-foreground">PIN {r.pin}</span>}</td>
                                                    <td className="py-1.5 text-right tabular-nums">{fmt(r.net)}</td>
                                                    <td className="py-1.5 pl-3 text-right tabular-nums">{fmt(r.vat)}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                )}
                            </div>
                        ))}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
