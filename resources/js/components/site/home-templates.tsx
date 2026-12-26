import { Link, usePage } from '@inertiajs/react';
import { Check, Mail, MapPin, Phone } from 'lucide-react';
import { QuoteFields, QuoteForm, QuoteInput, QuoteSelect, ServicePicker, useQuoteRequest } from '@/components/site/quote-request';
import { cn } from '@/lib/utils';
import * as careers from '@/routes/careers';

/** Company content for the public pages. Built by App\Support\PublicSite. */
export type SiteCompany = {
    name: string;
    headline?: string | null;
    intro?: string | null;
    description?: string | null;
    services: string[];
    differentiators?: string | null;
    industries: string[];
    regions: string[];
    email?: string | null;
    phone?: string | null;
    address?: string | null;
};

type Props = { company: SiteCompany; openRoles: number };

const headlineOf = (c: SiteCompany) => c.headline || `Welcome to ${c.name}`;
const introOf = (c: SiteCompany) => c.intro || 'Tell visitors what you do, who you serve and why they should get in touch.';

function useLogo() {
    return (usePage().props as { brand?: { logo_url?: string | null } }).brand?.logo_url ?? null;
}

function ContactDetails({ company }: { company: SiteCompany }) {
    const rows = [
        { icon: Mail, value: company.email, href: company.email ? `mailto:${company.email}` : undefined },
        { icon: Phone, value: company.phone, href: company.phone ? `tel:${company.phone.replace(/\s+/g, '')}` : undefined },
        { icon: MapPin, value: company.address },
    ].filter((row) => row.value);

    if (rows.length === 0) return null;

    return (
        <ul className="grid gap-3 text-sm">
            {rows.map(({ icon: Icon, value, href }) => (
                <li key={value} className="flex items-center gap-3">
                    <Icon className="h-4 w-4 shrink-0" aria-hidden />
                    {href ? (
                        <a href={href} className="hover:underline">
                            {value}
                        </a>
                    ) : (
                        <span>{value}</span>
                    )}
                </li>
            ))}
        </ul>
    );
}

export function ServiceGrid({ services }: { services: string[] }) {
    return (
        <ul className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            {services.map((service) => (
                <li key={service} className="flex items-start gap-3 rounded-xl border border-border bg-card p-5">
                    <Check className="mt-0.5 h-5 w-5 shrink-0 text-primary" aria-hidden />
                    <span className="min-w-0 font-medium break-words">{service}</span>
                </li>
            ))}
        </ul>
    );
}

/** Why clients choose the company, who it serves and where, plus open roles. Empty answers are left out. */
function Facts({ company, openRoles }: Props) {
    const lists = [
        { title: 'Who we work with', items: company.industries },
        { title: 'Where we work', items: company.regions },
    ].filter((list) => list.items.length > 0);

    if (!company.differentiators && lists.length === 0 && openRoles === 0) return null;

    return (
        <section className="mx-auto grid max-w-6xl gap-x-16 gap-y-10 px-4 py-16 sm:px-6 md:grid-cols-[1.4fr_1fr]">
            {company.differentiators && (
                <div>
                    <h2 className="text-lg font-semibold">Why clients choose {company.name}</h2>
                    <p className="mt-3 max-w-2xl text-2xl leading-snug whitespace-pre-line">{company.differentiators}</p>
                </div>
            )}
            <div className="grid content-start gap-6">
                {lists.map(({ title, items }) => (
                    <div key={title}>
                        <h2 className="text-lg font-semibold">{title}</h2>
                        <p className="mt-1 text-lg text-muted-foreground">{items.join(', ')}</p>
                    </div>
                ))}
                {openRoles > 0 && (
                    <Link href={careers.index().url} className="w-fit text-lg font-semibold underline underline-offset-4">
                        See {openRoles} open {openRoles === 1 ? 'role' : 'roles'}
                    </Link>
                )}
            </div>
        </section>
    );
}

/** Headline beside a quote form in the main colour. */
export function BusinessHome({ company, openRoles }: Props) {
    const request = useQuoteRequest();

    return (
        <>
            <section className="lg:grid lg:min-h-[calc(100vh-4rem)] lg:grid-cols-2">
                <div className="flex flex-col justify-center gap-6 px-4 py-14 sm:px-6 lg:ml-auto lg:w-full lg:max-w-[36rem] lg:pr-14">
                    <h1 className="text-4xl leading-[1.08] font-semibold tracking-tight text-balance sm:text-6xl">{headlineOf(company)}</h1>
                    <p className="text-lg text-muted-foreground">{introOf(company)}</p>
                    <ContactDetails company={company} />
                </div>
                <div className="flex flex-col justify-center bg-primary px-4 py-14 text-primary-foreground sm:px-6 lg:pl-14">
                    <div className="lg:max-w-[33rem]">
                        <h2 className="mb-5 text-3xl font-semibold tracking-tight">Ask {company.name} for a quote</h2>
                        <QuoteForm request={request} company={company} onBrand className="grid gap-6">
                            <ServicePicker request={request} services={company.services} className="flex flex-wrap gap-2" itemClassName="rounded-md border-2 px-4 py-2.5 font-medium" />
                            <QuoteFields request={request} />
                        </QuoteForm>
                    </div>
                </div>
            </section>
            <Facts company={company} openRoles={openRoles} />
        </>
    );
}

/** The services are the headline: visitors tap the ones they need, in type as big as the screen allows. */
export function SpotlightHome({ company, openRoles }: Props) {
    const request = useQuoteRequest();
    const count = request.services.length;

    return (
        <>
            <section className="bg-primary text-primary-foreground">
                <div className="mx-auto flex min-h-[calc(100vh-4rem)] max-w-6xl flex-col justify-between gap-12 px-4 py-12 sm:px-6">
                    <div className="grid gap-x-16 gap-y-4 md:grid-cols-2">
                        <h1 className="text-2xl font-semibold text-balance sm:text-3xl">{headlineOf(company)}</h1>
                        <p className="text-lg">{introOf(company)}</p>
                    </div>
                    <ServicePicker
                        request={request}
                        services={company.services}
                        className="-mx-3 flex flex-col items-start"
                        itemClassName={cn(
                            'rounded-md px-3 py-1 leading-tight font-semibold tracking-tight hover:opacity-85',
                            company.services.length > 6 ? 'text-2xl sm:text-4xl' : 'text-4xl sm:text-7xl',
                        )}
                    />
                    <a href="#quote" className="flex min-h-12 w-fit items-center rounded-md bg-primary-foreground px-6 font-semibold text-primary outline-none focus-visible:ring-4 focus-visible:ring-current/40">
                        {count === 0 ? 'Ask for a quote' : `Ask for a quote on ${count} ${count === 1 ? 'service' : 'services'}`}
                    </a>
                </div>
            </section>

            <section id="quote" className="scroll-mt-16 border-b border-border">
                <div className="mx-auto grid max-w-6xl gap-x-16 gap-y-8 px-4 py-16 sm:px-6 md:grid-cols-[1fr_1.4fr]">
                    <div className="grid content-start gap-6">
                        <h2 className="text-3xl font-semibold tracking-tight text-balance" aria-live="polite">
                            {count === 0 ? `Tell ${company.name} what you need` : `Ask for a quote on ${request.services.join(', ')}`}
                        </h2>
                        <ContactDetails company={company} />
                    </div>
                    <QuoteForm request={request} company={company} className="grid gap-6">
                        <QuoteFields request={request} />
                    </QuoteForm>
                </div>
            </section>

            <Facts company={company} openRoles={openRoles} />
        </>
    );
}

/** One quiet screen: a letter to the company with the blanks left for the visitor. */
export function MinimalHome({ company }: Props) {
    const logo = useLogo();
    const request = useQuoteRequest();
    const blank = 'field-sizing-content h-[1.5em] min-w-40 max-w-full border-primary px-0 py-0 align-baseline leading-none font-semibold';

    return (
        <section className="mx-auto flex min-h-[calc(100vh-4rem)] max-w-3xl flex-col justify-center gap-10 px-4 py-14 sm:px-6">
            <div>
                {logo && <img src={logo} alt={`${company.name} logo`} className="mb-6 h-14 w-auto max-w-60 object-contain" />}
                <h1 className="text-xl font-semibold">{headlineOf(company)}</h1>
                <p className="mt-1 max-w-xl text-lg text-muted-foreground">{introOf(company)}</p>
            </div>
            <QuoteForm request={request} company={company} className="grid gap-8">
                <div className="grid gap-6 text-2xl leading-[1.7] sm:text-3xl sm:leading-[1.7]">
                    <p>Hello {company.name},</p>
                    <p>
                        I need{' '}
                        {company.services.length > 0 ? (
                            <select
                                aria-label="What you need"
                                value={request.services[0] ?? ''}
                                onChange={(e) => request.setServices(e.target.value ? [e.target.value] : [])}
                                className={cn('cursor-pointer border-b-2 bg-transparent outline-none *:text-base *:text-black focus-visible:bg-primary/10', blank)}
                            >
                                <option value="">some help</option>
                                {company.services.map((service) => (
                                    <option key={service}>{service}</option>
                                ))}
                            </select>
                        ) : (
                            <QuoteInput request={request} name="details" aria-label="What you need" placeholder="some help" className={blank} />
                        )}
                        {company.regions.length > 0 && (
                            <>
                                {' '}
                                in <QuoteSelect request={request} name="place" options={company.regions} blank="my area" aria-label="Where" className={cn('*:text-base', blank)} />
                            </>
                        )}
                        . My name is <QuoteInput request={request} name="name" aria-label="Your name" placeholder="your name" required className={blank} /> and you can reach
                        me at <QuoteInput request={request} name="email" aria-label="Your email" placeholder="your email" required className={blank} />.
                    </p>
                </div>
            </QuoteForm>
            <ContactDetails company={company} />
        </section>
    );
}
