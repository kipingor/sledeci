import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, Briefcase, Check, Info, Mail, MapPin, Phone } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { about, contact, solutions } from '@/routes';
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

function CallToAction({ inverted = false }: { inverted?: boolean }) {
    return (
        <div className="flex flex-wrap items-center gap-3">
            <Button asChild size="lg" variant={inverted ? 'secondary' : 'default'}>
                <Link href={contact().url}>
                    Get in touch <ArrowRight className="ml-2 h-4 w-4" />
                </Link>
            </Button>
            <Button
                asChild
                size="lg"
                variant="outline"
                className={inverted ? 'border-primary-foreground/40 bg-transparent text-primary-foreground hover:bg-primary-foreground/10 hover:text-primary-foreground' : ''}
            >
                <Link href={about().url}>About us</Link>
            </Button>
        </div>
    );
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
                    <Icon className="h-4 w-4 shrink-0 text-primary" aria-hidden />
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

function ServicesPreview({ company }: { company: SiteCompany }) {
    if (company.services.length === 0) return null;

    return (
        <section className="mx-auto max-w-6xl px-4 py-16 sm:px-6">
            <div className="mb-8 flex flex-wrap items-end justify-between gap-4">
                <h2 className="text-2xl font-bold tracking-tight">What we do</h2>
                <Link href={solutions().url} className="inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline">
                    All services <ArrowRight className="h-4 w-4" />
                </Link>
            </div>
            <ServiceGrid services={company.services.slice(0, 6)} />
        </section>
    );
}

/** Split hero with the logo, quick links and a contact panel. */
export function BusinessHome({ company, openRoles }: Props) {
    const logo = useLogo();
    const links = [
        { icon: Info, title: 'About us', text: `Who ${company.name} is and how we work.`, href: about().url },
        {
            icon: Briefcase,
            title: 'Careers',
            text: openRoles > 0 ? `${openRoles} open ${openRoles === 1 ? 'role' : 'roles'}. Come work with us.` : 'See how to join the team.',
            href: careers.index().url,
        },
        { icon: Mail, title: 'Contact', text: 'Ask a question or request a quote.', href: contact().url },
    ];

    return (
        <>
            <section className="border-b border-border bg-gradient-to-br from-primary/10 via-background to-background">
                <div className="mx-auto grid max-w-6xl items-center gap-10 px-4 py-20 sm:px-6 md:grid-cols-2 md:py-28">
                    <div>
                        <p className="mb-3 text-sm font-semibold uppercase tracking-wider text-primary">{company.name}</p>
                        <h1 className="text-4xl font-bold tracking-tight sm:text-5xl">{headlineOf(company)}</h1>
                        <p className="mt-5 max-w-xl text-lg text-muted-foreground">{introOf(company)}</p>
                        <div className="mt-8">
                            <CallToAction />
                        </div>
                    </div>
                    <div className="flex aspect-[4/3] items-center justify-center rounded-2xl border border-border bg-card p-10 shadow-sm">
                        {logo ? (
                            <img src={logo} alt={`${company.name} logo`} className="max-h-full max-w-full object-contain" />
                        ) : (
                            <span className="text-5xl font-bold tracking-tight text-primary">{company.name}</span>
                        )}
                    </div>
                </div>
            </section>

            <ServicesPreview company={company} />

            <section className="mx-auto grid max-w-6xl gap-5 px-4 pb-16 sm:px-6 md:grid-cols-3">
                {links.map(({ icon: Icon, title, text, href }) => (
                    <Link key={title} href={href} className="group rounded-xl border border-border bg-card p-6 transition-colors hover:border-primary/50">
                        <div className="mb-3 flex h-10 w-10 items-center justify-center rounded-lg bg-primary/10 text-primary">
                            <Icon className="h-5 w-5" />
                        </div>
                        <h2 className="font-semibold group-hover:text-primary">{title}</h2>
                        <p className="mt-1 text-sm text-muted-foreground">{text}</p>
                    </Link>
                ))}
            </section>

            <ContactBand company={company} />
        </>
    );
}

/** Bold full-width colour hero in the primary colour. */
export function SpotlightHome({ company, openRoles }: Props) {
    return (
        <>
            <section className="bg-primary text-primary-foreground">
                <div className="mx-auto max-w-5xl px-4 py-24 text-center sm:px-6 sm:py-32">
                    <h1 className="text-4xl font-extrabold tracking-tight sm:text-6xl">{headlineOf(company)}</h1>
                    <p className="mx-auto mt-6 max-w-2xl text-lg opacity-90">{introOf(company)}</p>
                    <div className="mt-10 flex justify-center">
                        <CallToAction inverted />
                    </div>
                </div>
            </section>

            <ServicesPreview company={company} />

            {openRoles > 0 && (
                <section className="border-y border-border">
                    <div className="mx-auto flex max-w-5xl flex-col items-center justify-between gap-4 px-4 py-8 sm:flex-row sm:px-6">
                        <p className="font-medium">
                            We are hiring: {openRoles} open {openRoles === 1 ? 'role' : 'roles'}
                        </p>
                        <Button asChild variant="outline">
                            <Link href={careers.index().url}>See open roles</Link>
                        </Button>
                    </div>
                </section>
            )}

            <ContactBand company={company} />
        </>
    );
}

/** Logo, headline and contact details on one quiet screen. */
export function MinimalHome({ company }: Props) {
    const logo = useLogo();

    return (
        <section className="mx-auto flex min-h-[70vh] max-w-2xl flex-col items-center justify-center gap-6 px-4 py-20 text-center sm:px-6">
            {logo && <img src={logo} alt={`${company.name} logo`} className="h-20 w-auto max-w-60 object-contain" />}
            <h1 className="text-3xl font-semibold tracking-tight sm:text-4xl">{headlineOf(company)}</h1>
            <p className="text-lg text-muted-foreground">{introOf(company)}</p>
            <div className="h-px w-16 bg-primary" />
            <ContactDetails company={company} />
            <Button asChild>
                <Link href={contact().url}>Send us a message</Link>
            </Button>
        </section>
    );
}

function ContactBand({ company }: { company: SiteCompany }) {
    return (
        <section className="border-t border-border bg-muted/30">
            <div className="mx-auto grid max-w-6xl gap-8 px-4 py-14 sm:px-6 md:grid-cols-2 md:items-center">
                <div>
                    <h2 className="text-2xl font-bold tracking-tight">Talk to {company.name}</h2>
                    <p className="mt-2 text-muted-foreground">Questions, quotes or partnerships: we would like to hear from you.</p>
                </div>
                <div className="flex flex-col gap-5 md:items-end">
                    <ContactDetails company={company} />
                    <Button asChild>
                        <Link href={contact().url}>Contact us</Link>
                    </Button>
                </div>
            </div>
        </section>
    );
}
