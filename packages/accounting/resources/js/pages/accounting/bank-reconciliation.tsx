import AppLayout from '@/layouts/app-layout';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { CheckCircle2, Landmark, Upload } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { cn } from '@/lib/utils';
import { format } from 'date-fns';
import type { BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Accounting', href: '/accounting' },
    { title: 'Bank reconciliation', href: '/accounting/bank' },
];

interface Line { id: number; date: string; text: string; reference: string | null; amount: number; entry_id?: number; expense?: string | null }
interface Match { id: number; automatic: boolean; posted: boolean; statement: Line[]; ledger: Line[] }
interface Summary {
    starts_on: string; ends_on: string; bank: number; books: number; difference: number;
    opening: number; not_in_books: number; not_on_statement: number; booked_later: number;
}
interface Props {
    accounts: { id: number; code: string; name: string }[];
    account_id: number | null;
    currency: string;
    summary: Summary | null;
    statement_lines: Line[];
    ledger_lines: Line[];
    matches: Match[];
    last_statement: { id: number; file_name: string | null; lines_count: number } | null;
    other_accounts: { id: number; code: string; name: string; is_ap_account: boolean; is_cash_account: boolean; is_bank_account: boolean }[];
}

const money = (n: number) => new Intl.NumberFormat('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(n || 0);
const day = (d: string) => format(new Date(`${d}T00:00:00`), 'MMM d, yyyy');
const total = (lines: Line[]) => Math.round(lines.reduce((sum, l) => sum + l.amount * 100, 0)) / 100;

function ImportForm({ accountId, summary, onDone }: { accountId: number; summary: Summary | null; onDone: () => void }) {
    const { data, setData, post, processing, errors } = useForm<{
        file: File | null; starts_on: string; opening_balance: string; ends_on: string; closing_balance: string;
    }>({ file: null, starts_on: '', opening_balance: '', ends_on: '', closing_balance: '' });

    function submit(e: FormEvent) {
        e.preventDefault();
        post(`/accounting/bank/${accountId}/statements`, {
            preserveScroll: true,
            // A refused file comes back as an error message, so keep the form open for another try.
            onSuccess: (page) => { if (!(page.props as { flash?: { error?: string } }).flash?.error) onDone(); },
        });
    }

    const field = (name: 'starts_on' | 'opening_balance' | 'ends_on' | 'closing_balance', label: string, type: string) => (
        <div className="space-y-1">
            <Label htmlFor={name}>{label}</Label>
            <Input id={name} type={type} step={type === 'number' ? '0.01' : undefined} required value={data[name]}
                onChange={e => setData(name, e.target.value)} className="h-9 w-44" />
            {errors[name] && <p className="text-xs text-red-700 dark:text-red-400">{errors[name]}</p>}
        </div>
    );

    return (
        <form onSubmit={submit} className="bg-card border border-border rounded-lg p-4 space-y-4">
            <div>
                <h2 className="text-sm font-semibold">Import a statement</h2>
                <p className="text-sm text-muted-foreground">
                    Download it from your bank as CSV or Excel; PDF does not work.{' '}
                    {summary
                        ? `Include every day after ${day(summary.ends_on)}. It is fine if some days overlap.`
                        : 'Start from the first month you want to check.'}
                </p>
            </div>
            <div className="flex flex-wrap items-start gap-4">
                <div className="space-y-1">
                    <Label htmlFor="file">Statement file</Label>
                    <Input id="file" type="file" accept=".csv,.xls,.xlsx" required className="h-9 w-64"
                        onChange={e => setData('file', e.target.files?.[0] ?? null)} />
                    {errors.file && <p className="text-xs text-red-700 dark:text-red-400">{errors.file}</p>}
                </div>
                {!summary && field('starts_on', 'Statement start date', 'date')}
                {!summary && field('opening_balance', 'Opening balance', 'number')}
                {field('ends_on', 'Statement end date', 'date')}
                {field('closing_balance', 'Closing balance', 'number')}
            </div>
            <Button type="submit" size="sm" disabled={processing}>{processing ? 'Importing…' : 'Import and match'}</Button>
        </form>
    );
}

function SummaryCard({ summary, currency }: { summary: Summary; currency: string }) {
    const row = (label: ReactNode, amount: number, strong = false) => (
        <div className={cn('flex items-baseline justify-between gap-6 px-4 py-2.5 text-sm', strong && 'font-semibold')}>
            <dt>{label}</dt><dd className="tabular-nums whitespace-nowrap">{money(amount)}</dd>
        </div>
    );
    const parts = [summary.opening, summary.not_in_books, summary.not_on_statement, summary.booked_later];

    return (
        <section aria-labelledby="summary" className="bg-card border border-border rounded-lg">
            <h2 id="summary" className="px-4 py-3 text-sm font-semibold border-b border-border">On {day(summary.ends_on)} ({currency})</h2>
            <dl className="divide-y divide-border/50">
                {row('Balance on the bank statement', summary.bank)}
                {row('Balance in your books', summary.books)}
                {row('Difference', summary.difference, true)}
            </dl>
            {parts.some(p => p !== 0) ? (
                <div className="border-t border-border">
                    <p className="px-4 pt-3 text-xs font-semibold text-muted-foreground">What makes up the difference</p>
                    <dl className="divide-y divide-border/50">
                        {summary.not_in_books !== 0 && row('On the statement, not in your books', summary.not_in_books)}
                        {summary.not_on_statement !== 0 && row('In your books, not on the statement', -summary.not_on_statement)}
                        {summary.booked_later !== 0 && row('Matched, but dated later in your books', summary.booked_later)}
                        {summary.opening !== 0 && row(<>
                            Already different before {day(summary.starts_on)}
                            <span className="block text-xs text-muted-foreground">
                                Usually an opening balance that was never entered.{' '}
                                <Link href="/accounting/journal/create" className="underline">Add a journal entry</Link> dated before {day(summary.starts_on)}.
                            </span>
                        </>, summary.opening)}
                    </dl>
                </div>
            ) : (
                <p className="border-t border-border px-4 py-3 text-sm text-emerald-700 dark:text-emerald-400 flex items-center gap-2">
                    <CheckCircle2 className="h-4 w-4" /> Your books agree with the bank.
                </p>
            )}
        </section>
    );
}

function Lines({ title, empty, lines, selected, onToggle, note }: {
    title: string; empty: string; lines: Line[]; selected: Set<number>; onToggle: (line: Line) => void; note: (line: Line) => ReactNode;
}) {
    return (
        <section aria-label={title} className="bg-card border border-border rounded-lg min-w-0">
            <h2 className="px-4 py-3 text-sm font-semibold border-b border-border">{title} ({lines.length})</h2>
            {lines.length === 0 && <p className="px-4 py-6 text-sm text-muted-foreground">{empty}</p>}
            <ul className="divide-y divide-border/50 max-h-[32rem] overflow-y-auto">
                {lines.map(line => (
                    <li key={line.id}>
                        <label className={cn('flex items-start gap-3 px-4 py-2.5 text-sm cursor-pointer hover:bg-muted/30', selected.has(line.id) && 'bg-primary/5')}>
                            <Checkbox checked={selected.has(line.id)} onCheckedChange={() => onToggle(line)} className="mt-0.5" />
                            <span className="flex-1 min-w-0">
                                <span className="block break-words">{line.text}</span>
                                <span className="block text-xs text-muted-foreground">{day(line.date)}{line.reference && ` · ${line.reference}`}</span>
                                {note(line)}
                            </span>
                            <span className="tabular-nums whitespace-nowrap">{money(line.amount)}</span>
                        </label>
                    </li>
                ))}
            </ul>
        </section>
    );
}

export default function BankReconciliation({
    accounts, account_id, currency, summary, statement_lines, ledger_lines, matches, last_statement, other_accounts,
}: Props) {
    const [importing, setImporting] = useState(false);
    const [picked, setPicked] = useState<{ statement: Set<number>; ledger: Set<number> }>({ statement: new Set(), ledger: new Set() });
    const [other, setOther] = useState('');
    const [busy, setBusy] = useState(false);

    const bankSide = statement_lines.filter(l => picked.statement.has(l.id));
    const bookSide = ledger_lines.filter(l => picked.ledger.has(l.id));
    const difference = Math.round((total(bankSide) - total(bookSide)) * 100) / 100;
    const anyPicked = bankSide.length + bookSide.length > 0;
    // Entries with no bank transaction can only move to where the money really was.
    const moving = bankSide.length === 0;
    const choices = moving ? other_accounts.filter(a => a.is_cash_account || a.is_bank_account) : other_accounts;
    const chosen = choices.some(a => String(a.id) === other) ? other : '';
    const owed = other_accounts.find(a => a.is_ap_account);
    const options = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };

    function clear() {
        setPicked({ statement: new Set(), ledger: new Set() });
        setOther('');
    }

    function toggle(side: 'statement' | 'ledger', line: Line) {
        const next = new Set(picked[side]);
        if (!next.delete(line.id)) next.add(line.id);
        setPicked({ ...picked, [side]: next });
        if (line.expense && next.has(line.id) && !other && owed) setOther(String(owed.id));
    }

    function match() {
        router.post(`/accounting/bank/${account_id}/matches`, {
            statement_lines: bankSide.map(l => l.id),
            ledger_lines: bookSide.map(l => l.id),
            other_account_id: difference !== 0 ? chosen : null,
        }, { ...options, onSuccess: clear });
    }

    function undo(m: Match) {
        if (m.posted && !confirm('Undo this match? The ledger entry posted with it will be reversed.')) return;
        router.delete(`/accounting/bank/matches/${m.id}`, options);
    }

    function removeStatement() {
        if (!last_statement || !confirm('Remove the latest statement? Its matches are undone, and ledger entries posted with them are reversed.')) return;
        router.delete(`/accounting/bank/statements/${last_statement.id}`, options);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Bank reconciliation" />
            <div className="flex flex-col h-full">
                <div className="bg-card border-b border-border flex flex-wrap items-center justify-between gap-3 px-6 py-3.5">
                    <div className="flex items-center gap-3">
                        <div className="h-8 w-8 rounded-md bg-primary/10 flex items-center justify-center">
                            <Landmark className="h-4 w-4 text-primary" />
                        </div>
                        <div>
                            <h1 className="text-base font-bold tracking-tight">Bank reconciliation</h1>
                            <p className="text-xs text-muted-foreground">Check your books against the bank's own statement</p>
                        </div>
                    </div>
                    {account_id && (
                        <div className="flex flex-wrap items-center gap-2">
                            <select aria-label="Account" value={account_id} className="h-8 text-sm rounded-md border border-input bg-background px-2"
                                onChange={e => { clear(); setImporting(false); router.get('/accounting/bank', { account: e.target.value }); }}>
                                {accounts.map(a => <option key={a.id} value={a.id}>{a.code} {a.name}</option>)}
                            </select>
                            {summary && (
                                <>
                                    <Button size="sm" variant="outline" disabled={busy}
                                        onClick={() => router.post(`/accounting/bank/${account_id}/auto-match`, {}, { ...options, onSuccess: clear })}>
                                        Find matches
                                    </Button>
                                    <Button size="sm" onClick={() => setImporting(!importing)}>
                                        <Upload className="h-3.5 w-3.5" /> Import statement
                                    </Button>
                                </>
                            )}
                        </div>
                    )}
                </div>

                <div className="flex-1 overflow-auto bg-background p-6 space-y-6">
                    {!account_id && (
                        <p className="text-sm text-muted-foreground">
                            No bank account in the <Link href="/accounting/chart" className="underline">chart of accounts</Link> yet.
                        </p>
                    )}
                    {account_id && (importing || !summary) && (
                        <ImportForm key={`${account_id}-${last_statement?.id}`} accountId={account_id} summary={summary} onDone={() => setImporting(false)} />
                    )}

                    {summary && (
                        <>
                            <SummaryCard summary={summary} currency={currency} />

                            <div className="grid gap-6 lg:grid-cols-2">
                                <Lines title="On the statement, not in your books" empty="Every bank transaction is in your books."
                                    lines={statement_lines} selected={picked.statement} onToggle={l => toggle('statement', l)}
                                    note={l => l.expense && (
                                        <span className="block text-xs text-amber-700 dark:text-amber-400">May be paying an expense already in your books as money owed: {l.expense}</span>
                                    )} />
                                <Lines title="In your books, not on the statement" empty="Every entry in your books was found on the statement."
                                    lines={ledger_lines} selected={picked.ledger} onToggle={l => toggle('ledger', l)}
                                    note={l => (
                                        <span className="block text-xs text-muted-foreground">
                                            {l.date > summary.ends_on && 'After this statement'}
                                            {l.date < summary.starts_on && `Before ${day(summary.starts_on)}, so it may be in the opening balance`}
                                        </span>
                                    )} />
                            </div>

                            {anyPicked && (
                                <div role="region" aria-label="Selected lines" className="sticky bottom-0 bg-card border border-border rounded-lg shadow-lg px-4 py-3 flex flex-wrap items-center gap-x-6 gap-y-3 text-sm">
                                    <span>Bank <strong className="tabular-nums">{money(total(bankSide))}</strong></span>
                                    <span>Books <strong className="tabular-nums">{money(total(bookSide))}</strong></span>
                                    <span>Difference <strong className="tabular-nums">{money(difference)}</strong></span>
                                    {difference !== 0 && (
                                        <>
                                            <select aria-label="Account for the difference" value={chosen} onChange={e => setOther(e.target.value)}
                                                className="h-8 max-w-xs rounded-md border border-input bg-background px-2">
                                                <option value="">{moving ? 'Not from this account? Move to…' : `Add ${money(Math.abs(difference))} to your books as…`}</option>
                                                {choices.map(a => <option key={a.id} value={a.id}>{a.code} {a.name}{a.is_ap_account ? ' (pays an expense already entered)' : ''}</option>)}
                                            </select>
                                            <span className="text-xs text-muted-foreground max-w-sm">
                                                {moving ? 'Pick the bank transaction it belongs to, or move it if it was paid in cash or by M-Pesa.' : difference > 0
                                                    ? <>If a customer paid this, record it on <Link href="/invoices" className="underline">their invoice</Link> instead, then click Find matches.</>
                                                    : 'For a new cost, pick what it was for, such as Bank Charges.'}
                                            </span>
                                        </>
                                    )}
                                    <span className="ml-auto flex gap-2">
                                        <Button size="sm" variant="outline" onClick={clear}>Clear</Button>
                                        <Button size="sm" onClick={match} disabled={busy || (difference !== 0 && !chosen)}>
                                            {difference === 0 ? 'Match' : moving ? 'Move' : 'Add and match'}
                                        </Button>
                                    </span>
                                </div>
                            )}

                            {matches.length > 0 && (
                                <details className="bg-card border border-border rounded-lg">
                                    <summary className="px-4 py-3 text-sm font-semibold cursor-pointer">
                                        Matched {matches.length === 100 ? '(latest 100)' : `(${matches.length})`}
                                    </summary>
                                    <ul className="divide-y divide-border/50 border-t border-border">
                                        {matches.map(m => (
                                            <li key={m.id} className="grid gap-x-6 gap-y-1 px-4 py-2.5 text-sm sm:grid-cols-[1fr_1fr_auto_auto] items-start">
                                                <div className="min-w-0">
                                                    {m.statement.map(l => <p key={l.id} className="break-words">{day(l.date)} · {l.text}</p>)}
                                                    {m.statement.length === 0 && <p className="text-muted-foreground">{m.posted ? 'Moved to another account' : 'Entries that cancel out, never at the bank'}</p>}
                                                </div>
                                                <div className="min-w-0">
                                                    {m.ledger.map(l => (
                                                        <p key={l.id} className="break-words">
                                                            {day(l.date)} · <Link href={`/accounting/journal/${l.entry_id}`} className="underline">{l.reference}</Link> {l.text}
                                                        </p>
                                                    ))}
                                                    <p className="text-xs text-muted-foreground">{m.automatic ? 'Matched automatically' : 'Matched by a person'}</p>
                                                </div>
                                                <span className="tabular-nums">{money(total(m.statement.length ? m.statement : m.ledger))}</span>
                                                <Button size="sm" variant="ghost" className="h-7" disabled={busy} onClick={() => undo(m)}>Undo</Button>
                                            </li>
                                        ))}
                                    </ul>
                                </details>
                            )}

                            {last_statement && (
                                <p className="text-sm text-muted-foreground">
                                    Latest statement: {last_statement.file_name ?? 'unnamed file'}, {last_statement.lines_count} transactions.{' '}
                                    <button type="button" onClick={removeStatement} disabled={busy} className="underline hover:text-foreground">Remove it</button>
                                </p>
                            )}
                        </>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
