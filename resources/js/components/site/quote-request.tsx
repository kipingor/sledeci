import { useForm } from '@inertiajs/react';
import { type ComponentProps, type FormEvent, type ReactNode, useState } from 'react';
import type { SiteCompany } from '@/components/site/home-templates';
import { cn } from '@/lib/utils';
import * as contactRoutes from '@/routes/contact';

const timings = ['As soon as possible', 'This month', 'In the next few months', 'No date yet'];

/** Colours come from the text around it, so the fields work on the page and on the brand colour. */
const field =
    'min-w-0 rounded-none border-0 border-b-2 border-current/40 bg-transparent px-1 py-1.5 outline-none placeholder:text-current/75 focus-visible:border-current';

/** The visitor's quote request, sent through the contact form endpoint. */
export function useQuoteRequest() {
    const [services, setServices] = useState<string[]>([]);
    const form = useForm({
        name: '',
        email: '',
        phone: '',
        place: '',
        timing: '',
        details: '',
        website: '', // honeypot: must stay empty
    });

    form.transform(({ name, email, phone, place, timing, details, website }) => ({
        name,
        email,
        phone,
        website,
        subject: `Quote request${services.length ? `: ${services.join(', ')}` : ''}`.slice(0, 190),
        message: [
            'Quote request from the homepage.',
            `Services: ${services.join(', ') || 'not chosen'}`,
            place && `Where: ${place}`,
            timing && `When: ${timing}`,
            details && `\n${details}`,
        ]
            .filter(Boolean)
            .join('\n')
            .slice(0, 5000),
    }));

    return {
        form,
        services,
        setServices,
        toggle: (service: string) => setServices(services.includes(service) ? services.filter((s) => s !== service) : [...services, service]),
        submit: (e: FormEvent) => {
            e.preventDefault();
            form.post(contactRoutes.store().url, { preserveScroll: true, preserveState: true });
        },
    };
}

type Request = ReturnType<typeof useQuoteRequest>;
type Key = keyof Request['form']['data'];

/** Wraps the fields: thanks after sending, honeypot, errors and the send button. */
export function QuoteForm({ request, company, onBrand = false, className, children }: { request: Request; company: SiteCompany; onBrand?: boolean; className?: string; children: ReactNode }) {
    const { form } = request;

    if (form.wasSuccessful) {
        return (
            <p role="status" className="text-2xl font-semibold text-balance">
                Thanks, {form.data.name}. {company.name} has your request.
            </p>
        );
    }

    return (
        <form onSubmit={request.submit} className={className} noValidate>
            {children}
            <div className="absolute -left-[9999px] h-0 w-0 overflow-hidden" aria-hidden="true">
                <label>
                    Leave this field empty
                    <input type="text" tabIndex={-1} autoComplete="off" value={form.data.website} onChange={(e) => form.setData('website', e.target.value)} />
                </label>
            </div>
            {form.hasErrors && (
                <div role="alert" className="font-medium">
                    {Object.values(form.errors).map((error) => (
                        <p key={error}>{error}</p>
                    ))}
                </div>
            )}
            <button
                type="submit"
                disabled={form.processing}
                className={cn(
                    'min-h-12 w-fit rounded-md px-6 text-base font-semibold outline-none focus-visible:ring-4 focus-visible:ring-current/40 disabled:opacity-60',
                    onBrand ? 'bg-primary-foreground text-primary' : 'bg-primary text-primary-foreground',
                )}
            >
                {form.processing ? 'Sending…' : 'Send request'}
            </button>
        </form>
    );
}

/** A bare input for one answer. Give it a visible label or an aria-label. */
export function QuoteInput({ request, name, className, ...props }: { request: Request; name: Key } & ComponentProps<'input'>) {
    const { form } = request;

    return (
        <input
            maxLength={name === 'phone' ? 50 : 120}
            autoComplete={name === 'phone' ? 'tel' : name === 'name' || name === 'email' ? name : 'off'}
            type={name === 'email' ? 'email' : name === 'phone' ? 'tel' : 'text'}
            value={form.data[name]}
            onChange={(e) => form.setData(name, e.target.value)}
            aria-invalid={!!form.errors[name]}
            className={cn(field, className)}
            {...props}
        />
    );
}

export function QuoteSelect({ request, name, options, blank, className, ...props }: { request: Request; name: Key; options: string[]; blank: string } & ComponentProps<'select'>) {
    return (
        <select value={request.form.data[name]} onChange={(e) => request.form.setData(name, e.target.value)} className={cn(field, 'max-w-full cursor-pointer px-0 *:text-black', className)} {...props}>
            <option value="">{blank}</option>
            {options.map((option) => (
                <option key={option}>{option}</option>
            ))}
        </select>
    );
}

export const TimingSelect = (props: { request: Request; blank: string; className?: string; 'aria-label'?: string }) => <QuoteSelect name="timing" options={timings} {...props} />;

/** Timing, details and contact fields, stacked with labels. */
export function QuoteFields({ request }: { request: Request }) {
    return (
        <>
            <div className="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                <label className="grid text-sm">
                    Your name
                    <QuoteInput request={request} name="name" required className="text-lg" />
                </label>
                <label className="grid text-sm">
                    Your email
                    <QuoteInput request={request} name="email" required className="text-lg" />
                </label>
                <label className="grid text-sm">
                    Phone, if you prefer a call
                    <QuoteInput request={request} name="phone" className="text-lg" />
                </label>
                <label className="grid text-sm">
                    When you need it
                    <TimingSelect request={request} blank="Choose a time" className="text-lg" />
                </label>
            </div>
            <label className="grid text-sm">
                Anything we should know
                <textarea
                    rows={2}
                    maxLength={3000}
                    value={request.form.data.details}
                    onChange={(e) => request.form.setData('details', e.target.value)}
                    className={cn(field, 'resize-y text-lg')}
                />
            </label>
        </>
    );
}

/** Each service is a checkbox; `className` decides how loud it looks. */
export function ServicePicker({ request, services, className, itemClassName }: { request: Request; services: string[]; className?: string; itemClassName?: string }) {
    if (services.length === 0) return null;

    return (
        <fieldset>
            <legend className="mb-3">Choose what you need</legend>
            <div className={className}>
                {services.map((service) => (
                    <label
                        key={service}
                        className={cn(
                            'cursor-pointer border-current transition-colors [overflow-wrap:anywhere] has-[:checked]:border-primary-foreground has-[:checked]:bg-primary-foreground has-[:checked]:text-primary has-[:focus-visible]:ring-4 has-[:focus-visible]:ring-current/50 motion-reduce:transition-none',
                            itemClassName,
                        )}
                    >
                        <input type="checkbox" className="sr-only" checked={request.services.includes(service)} onChange={() => request.toggle(service)} />
                        {service}
                    </label>
                ))}
            </div>
        </fieldset>
    );
}
