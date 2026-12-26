import AppLayout from '@/layouts/app-layout';
import { Head, useForm } from '@inertiajs/react';
import { format } from 'date-fns';
import { type BreadcrumbItem } from '@/types';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import InputError from '@/components/input-error';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Contacts', href: '/contacts' },
    { title: 'Add Contact', href: '/contacts/create' },
];
const SOURCES = [
    { value: 'networking_event', label: 'Networking Event' },
    { value: 'conference',       label: 'Conference / Summit' },
    { value: 'referral',         label: 'Referral' },
    { value: 'cold_outreach',    label: 'Cold Outreach' },
    { value: 'social_media',     label: 'Social Media' },
    { value: 'other',            label: 'Other' },
];

interface Contact {
    id: number;
    name: string;
    email?: string | null;
    phone?: string | null;
    company?: string | null;
    role?: string | null;
    event_name?: string | null;
    event_location?: string | null;
    met_at?: string | null;
    source?: string | null;
    talking_points?: string | null;
    notes?: string | null;
}

function Field({ id, label, required, error, children }: {
    id: string; label: string; required?: boolean; error?: string; children: React.ReactNode;
}) {
    return (
        <div className="space-y-1.5">
            <Label htmlFor={id}>
                {label}{required && <span className="text-destructive ml-0.5">*</span>}
            </Label>
            {children}
            <InputError message={error} />
        </div>
    );
}

// ── Page ──────────────────────────────────────────────────────────────────────
export default function ContactCreate({ contact }: { contact?: Contact }) {
    const isEditing = Boolean(contact);
    const { data, setData, post, patch, processing, errors, transform } = useForm({
        name: contact?.name ?? '',
        email: contact?.email ?? '',
        phone: contact?.phone ?? '',
        company: contact?.company ?? '',
        role: contact?.role ?? '',
        event_name: contact?.event_name ?? '',
        event_location: contact?.event_location ?? '',
        met_at: contact ? (contact.met_at?.slice(0, 10) ?? '') : format(new Date(), 'yyyy-MM-dd'),
        source: contact?.source ?? '',
        talking_points: contact?.talking_points ?? '',
        notes: contact?.notes ?? '',
    });
    transform(d => ({ ...d, source: d.source || (d.event_name.trim() ? 'networking_event' : 'other') }));

    const detailErrors = ['company', 'role', 'event_location', 'met_at', 'source', 'notes'].some(k => k in errors);

    const field = (key: keyof typeof data) => ({
        id: key,
        value: data[key],
        onChange: (e: React.ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => setData(key, e.target.value),
    });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={isEditing ? `Edit ${contact?.name}` : 'I met someone'} />

            <form
                className="mx-auto w-full max-w-xl space-y-5 p-4 pb-28 sm:p-6 sm:pb-28"
                onSubmit={e => {
                    e.preventDefault();
                    if (contact) {
                        patch(`/contacts/${contact.id}`);
                    } else {
                        post('/contacts');
                    }
                }}
            >
                <div>
                    <h1 className="text-xl font-bold tracking-tight">{isEditing ? `Edit ${contact?.name}` : 'I met someone'}</h1>
                    {!isEditing && (
                        <p className="mt-1 text-sm text-muted-foreground">
                            Only a name is needed. With an email address, Sledeci writes a follow-up for you to approve.
                        </p>
                    )}
                </div>

                <Field id="name" label="Name" required error={errors.name}>
                    <Input {...field('name')} required autoFocus={!isEditing} autoCapitalize="words" autoComplete="off" className="h-11" />
                </Field>
                <Field id="email" label="Email" error={errors.email}>
                    <Input {...field('email')} type="email" autoComplete="off" className="h-11" />
                </Field>
                <Field id="phone" label="Phone" error={errors.phone}>
                    <Input {...field('phone')} type="tel" autoComplete="off" className="h-11" />
                </Field>
                <Field id="event_name" label="Where did you meet?" error={errors.event_name}>
                    <Input {...field('event_name')} placeholder="An event or a place, if it matters" autoComplete="off" className="h-11" />
                </Field>
                <Field id="talking_points" label="Note" error={errors.talking_points}>
                    <Textarea {...field('talking_points')} rows={3} placeholder="Might be looking for a website" />
                    <p className="text-xs text-muted-foreground">Sledeci uses this to write the follow-up email.</p>
                </Field>

                <details className="group rounded-lg border border-border bg-card" open={isEditing || detailErrors || undefined}>
                    <summary className="cursor-pointer px-4 py-3 text-sm font-medium">More details</summary>
                    <div className="grid gap-4 border-t border-border p-4 sm:grid-cols-2">
                        <Field id="company" label="Company" error={errors.company}>
                            <Input {...field('company')} autoComplete="off" />
                        </Field>
                        <Field id="role" label="Role" error={errors.role}>
                            <Input {...field('role')} autoComplete="off" />
                        </Field>
                        <Field id="event_location" label="Town or venue" error={errors.event_location}>
                            <Input {...field('event_location')} autoComplete="off" />
                        </Field>
                        <Field id="met_at" label="Date you met" error={errors.met_at}>
                            <Input {...field('met_at')} type="date" />
                        </Field>
                        <Field id="source" label="How you met" error={errors.source}>
                            <Select value={data.source} onValueChange={v => setData('source', v)}>
                                <SelectTrigger id="source"><SelectValue placeholder="Choose" /></SelectTrigger>
                                <SelectContent>
                                    {SOURCES.map(s => (
                                        <SelectItem key={s.value} value={s.value}>{s.label}</SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </Field>
                        <div className="sm:col-span-2">
                            <Field id="notes" label="Private notes (never used in emails)" error={errors.notes}>
                                <Textarea {...field('notes')} rows={2} />
                            </Field>
                        </div>
                    </div>
                </details>

                <div className="fixed inset-x-0 bottom-0 z-10 border-t border-border bg-card p-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] md:static md:border-0 md:bg-transparent md:p-0">
                    <Button type="submit" size="lg" disabled={processing} className="w-full">
                        {processing ? 'Saving…' : isEditing ? 'Save changes' : data.email.trim() ? 'Save and write the follow-up' : 'Save'}
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
