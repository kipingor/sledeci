import { Head, Link, useForm, router } from '@inertiajs/react';
import { CalendarClock, Plus, Trash2 } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { ConfirmDialog } from '@/components/ui/confirm-dialog';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { addDays, currentPeriod } from '@/lib/renewals';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Invoices', href: '/invoices' },
    { title: 'Recurring', href: '/invoices/recurring' },
];

interface Recurring {
    id: number;
    name: string;
    client: string | null;
    lines: { description: string; unit_price: number | string }[];
    currency: string;
    tax_rate: number | null;
    notes: string | null;
    months: number;
    price: number;
    expires_on: string;
    days_left: number;
    invoice: { id: number; number: string; sent: boolean } | null;
    dropped: boolean;
    invoice_on: string;
    stopped: boolean;
}

interface Props {
    recurring: Recurring[];
    clients: { id: number; name: string }[];
    currencies: string[];
    frequencies: Record<string, string>;
    vatRegistered: boolean;
    vatRate: number;
    canManage: boolean;
}

const day = (value: string) =>
    new Date(value).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    });
const selectClass =
    'h-9 w-full rounded-md border border-input bg-background px-3 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';

function Field({
    id,
    label,
    error,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    children: ReactNode;
}) {
    return (
        <div className="space-y-1.5">
            <label htmlFor={id} className="text-sm font-medium">
                {label}
            </label>
            {children}
            {error && <p className="text-sm text-destructive">{error}</p>}
        </div>
    );
}

/** Adds a new one, or edits the price and wording of an existing one. */
function RecurringForm({
    editing,
    onDone,
    clients,
    currencies,
    frequencies,
    vatRegistered,
    vatRate,
}: Omit<Props, 'recurring' | 'canManage'> & {
    editing: Recurring | null;
    onDone: () => void;
}) {
    const today = new Date().toISOString().slice(0, 10);
    const [billNow, setBillNow] = useState(true);
    const form = useForm({
        client_id: '',
        months: '12',
        starts_on: today,
        first_due: addDays(today, 14),
        name: editing?.name ?? '',
        currency: editing?.currency ?? 'KES',
        tax_rate: String(editing?.tax_rate ?? vatRate),
        notes: editing?.notes ?? '',
        lines: editing?.lines ?? [{ description: '', unit_price: '' }],
    });
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const period = data.starts_on
        ? currentPeriod(data.starts_on, Number(data.months), today)
        : null;
    const setLine = (i: number, change: Partial<Recurring['lines'][number]>) =>
        setData(
            'lines',
            data.lines.map((l, n) => (n === i ? { ...l, ...change } : l)),
        );

    function submit(e: React.FormEvent) {
        e.preventDefault();
        form.transform((d) => ({
            ...d,
            first_due: billNow ? d.first_due : null,
        }));
        const options = { preserveScroll: true, onSuccess: onDone };
        if (editing) form.put(`/invoices/recurring/${editing.id}`, options);
        else form.post('/invoices/recurring', options);
    }

    return (
        <form
            onSubmit={submit}
            className="space-y-4 rounded-xl border bg-card p-5"
        >
            <h2 className="font-semibold">
                {editing ? `Change ${editing.name}` : 'New recurring invoice'}
            </h2>
            <div className="grid gap-4 md:grid-cols-2">
                {!editing && (
                    <Field
                        id="client_id"
                        label="Client"
                        error={errors.client_id}
                    >
                        <select
                            id="client_id"
                            required
                            className={selectClass}
                            value={data.client_id}
                            onChange={(e) =>
                                setData('client_id', e.target.value)
                            }
                        >
                            <option value="">Choose a client</option>
                            {clients.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.name}
                                </option>
                            ))}
                        </select>
                    </Field>
                )}
                <Field
                    id="name"
                    label="What the client is renewing"
                    error={errors.name}
                >
                    <Input
                        id="name"
                        required
                        maxLength={150}
                        placeholder="example.co.ke domain and hosting"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                    />
                </Field>
                {!editing && (
                    <>
                        <Field
                            id="starts_on"
                            label="Registration day"
                            error={errors.starts_on}
                        >
                            <Input
                                id="starts_on"
                                type="date"
                                required
                                value={data.starts_on}
                                onChange={(e) =>
                                    setData('starts_on', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            id="months"
                            label="Renews"
                            error={errors.months}
                        >
                            <select
                                id="months"
                                className={selectClass}
                                value={data.months}
                                onChange={(e) =>
                                    setData('months', e.target.value)
                                }
                            >
                                {Object.entries(frequencies).map(([m, l]) => (
                                    <option key={m} value={m}>
                                        {l}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    </>
                )}
            </div>

            <fieldset className="space-y-2">
                <legend className="mb-1.5 text-sm font-medium">
                    What it costs each time{vatRegistered && ', before VAT'}
                </legend>
                {data.lines.map((line, i) => (
                    <div key={i} className="flex gap-2">
                        <Input
                            required
                            aria-label={`Item ${i + 1}`}
                            placeholder={
                                i ? 'Hosting, one year' : 'Domain name'
                            }
                            value={line.description}
                            onChange={(e) =>
                                setLine(i, { description: e.target.value })
                            }
                        />
                        <Input
                            required
                            type="number"
                            min="0"
                            step="0.01"
                            className="w-28 shrink-0 sm:w-36"
                            aria-label={`Price of item ${i + 1}`}
                            placeholder="Price"
                            value={line.unit_price}
                            onChange={(e) =>
                                setLine(i, { unit_price: e.target.value })
                            }
                        />
                        {data.lines.length > 1 && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                aria-label={`Remove item ${i + 1}`}
                                onClick={() =>
                                    setData(
                                        'lines',
                                        data.lines.filter((_, n) => n !== i),
                                    )
                                }
                            >
                                <Trash2 className="h-4 w-4" />
                            </Button>
                        )}
                    </div>
                ))}
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() =>
                        setData('lines', [
                            ...data.lines,
                            { description: '', unit_price: '' },
                        ])
                    }
                >
                    <Plus className="h-4 w-4" /> Add item
                </Button>
            </fieldset>

            <div className="grid gap-4 md:grid-cols-2">
                <Field id="currency" label="Currency" error={errors.currency}>
                    <select
                        id="currency"
                        className={selectClass}
                        value={data.currency}
                        onChange={(e) => setData('currency', e.target.value)}
                    >
                        {currencies.map((c) => (
                            <option key={c}>{c}</option>
                        ))}
                    </select>
                </Field>
                {vatRegistered && (
                    <Field
                        id="tax_rate"
                        label="VAT rate (%)"
                        error={errors.tax_rate}
                    >
                        <Input
                            id="tax_rate"
                            type="number"
                            min="0"
                            max="100"
                            step="0.01"
                            value={data.tax_rate}
                            onChange={(e) =>
                                setData('tax_rate', e.target.value)
                            }
                        />
                    </Field>
                )}
            </div>
            <Field
                id="notes"
                label="Note on the invoice (optional)"
                error={errors.notes}
            >
                <Textarea
                    id="notes"
                    maxLength={1000}
                    value={data.notes}
                    onChange={(e) => setData('notes', e.target.value)}
                />
            </Field>

            {!editing && period && (
                <div className="space-y-3 rounded-lg bg-muted/50 p-4 text-sm">
                    <p>
                        Expires on <strong>{day(period.end)}</strong>. The
                        renewal invoice is drafted{' '}
                        {data.months === '1' ? 'two weeks' : 'a month'} before
                        that.
                    </p>
                    <label className="flex items-start gap-2">
                        <input
                            type="checkbox"
                            className="mt-0.5 h-4 w-4"
                            checked={billNow}
                            onChange={(e) => setBillNow(e.target.checked)}
                        />
                        <span>
                            Also make an invoice now for {day(period.start)} to{' '}
                            {day(addDays(period.end, -1))}. Untick this if the
                            client has already been billed for it.
                        </span>
                    </label>
                    {billNow && (
                        <Field
                            id="first_due"
                            label="Payment due"
                            error={errors.first_due}
                        >
                            <Input
                                id="first_due"
                                type="date"
                                required
                                min={today}
                                className="max-w-48 bg-background"
                                value={data.first_due}
                                onChange={(e) =>
                                    setData('first_due', e.target.value)
                                }
                            />
                        </Field>
                    )}
                </div>
            )}

            <div className="flex gap-2">
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? 'Saving…' : 'Save'}
                </Button>
                <Button type="button" variant="ghost" onClick={onDone}>
                    Close
                </Button>
            </div>
        </form>
    );
}

function status(r: Recurring): ReactNode {
    if (r.stopped) return 'Stopped. No more invoices or reminders.';
    if (r.dropped)
        return 'The renewal invoice was cancelled or deleted. Stop this if the client is not renewing.';
    if (!r.invoice)
        return `The renewal invoice will be drafted on ${day(r.invoice_on)}.`;

    return (
        <>
            <Link
                href={`/invoices/${r.invoice.id}`}
                className="underline underline-offset-2"
            >
                {r.invoice.number}
            </Link>{' '}
            {r.invoice.sent
                ? 'is with the client and not paid yet.'
                : 'is drafted and not sent yet.'}
        </>
    );
}

export default function RecurringInvoices({
    recurring,
    canManage,
    ...options
}: Props) {
    const [open, setOpen] = useState<Recurring | 'new' | null>(null);
    const [stopping, setStopping] = useState<Recurring | null>(null);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Recurring invoices" />
            <div className="mx-auto w-full max-w-4xl space-y-5 p-4 md:p-6">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="max-w-2xl">
                        <h1 className="text-lg font-bold">
                            Recurring invoices
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Domains, hosting and anything else a client renews.
                            Renewal invoices and reminders are drafted for you,
                            and wait in{' '}
                            <Link
                                href="/invoices/reminders"
                                className="underline underline-offset-2"
                            >
                                Reminders
                            </Link>{' '}
                            until you press Send.
                        </p>
                    </div>
                    {canManage && (
                        <Button size="sm" onClick={() => setOpen('new')}>
                            <Plus className="h-4 w-4" /> New
                        </Button>
                    )}
                </div>

                {open && (
                    <RecurringForm
                        key={open === 'new' ? 'new' : open.id}
                        editing={open === 'new' ? null : open}
                        onDone={() => setOpen(null)}
                        {...options}
                    />
                )}

                {recurring.length === 0 && !open && (
                    <EmptyState
                        icon={CalendarClock}
                        title="No recurring invoices yet"
                        description="Add a domain or hosting package once, and its renewal invoice comes up every year."
                    />
                )}
                <ul className="space-y-3">
                    {recurring.map((r) => {
                        const expired =
                            !r.stopped && r.days_left <= 0 && !!r.invoice;
                        return (
                            <li
                                key={r.id}
                                className={`flex flex-wrap items-start justify-between gap-x-6 gap-y-2 rounded-xl border bg-card p-5 text-sm ${expired ? 'border-destructive' : ''} ${r.stopped ? 'opacity-70' : ''}`}
                            >
                                <div className="min-w-0">
                                    <h2 className="flex flex-wrap items-center gap-2 text-base font-semibold">
                                        {r.name}
                                        {expired && (
                                            <Badge variant="destructive">
                                                Expired, not paid
                                            </Badge>
                                        )}
                                    </h2>
                                    <p>
                                        {r.client ?? 'Unknown client'}
                                        {!r.stopped && (
                                            <>
                                                {', '}
                                                {r.days_left < 0
                                                    ? 'expired on'
                                                    : 'expires on'}{' '}
                                                {day(r.expires_on)}
                                            </>
                                        )}
                                    </p>
                                    <p className="text-muted-foreground">
                                        {status(r)}
                                    </p>
                                </div>
                                <div className="flex flex-col gap-1 sm:items-end">
                                    <p className="font-semibold tabular-nums">
                                        {r.currency}{' '}
                                        {r.price.toLocaleString('en-KE')}{' '}
                                        <span className="font-normal text-muted-foreground">
                                            {options.frequencies[
                                                r.months
                                            ]?.toLowerCase()}
                                        </span>
                                    </p>
                                    {canManage && !r.stopped && (
                                        <div className="-ml-3 flex sm:-mr-3 sm:ml-0">
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() => {
                                                    setOpen(r);
                                                    window.scrollTo({ top: 0 });
                                                }}
                                            >
                                                Change
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() => setStopping(r)}
                                            >
                                                Stop
                                            </Button>
                                        </div>
                                    )}
                                </div>
                            </li>
                        );
                    })}
                </ul>
            </div>
            <ConfirmDialog
                open={stopping !== null}
                onOpenChange={(o) => !o && setStopping(null)}
                variant="warning"
                title={`Stop ${stopping?.name}?`}
                description="No more invoices or renewal reminders are made for it, and a renewal invoice that was not sent yet is deleted. This cannot be undone, but you can add it again."
                confirmLabel="Stop it"
                onConfirm={() => {
                    router.post(
                        `/invoices/recurring/${stopping?.id}/stop`,
                        {},
                        { preserveScroll: true },
                    );
                    setStopping(null);
                }}
            />
        </AppLayout>
    );
}
