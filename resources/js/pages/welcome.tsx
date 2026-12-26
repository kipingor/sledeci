import { Head, Link } from '@inertiajs/react';
import { BusinessHome, MinimalHome, type SiteCompany, SpotlightHome } from '@/components/site/home-templates';
import InvoiceBook from '@/components/site/invoice-book';
import PublicLayout from '@/components/site/public-layout';
import { Button } from '@/components/ui/button';
import { contact, solutions } from '@/routes';
import * as careers from '@/routes/careers';

interface Props {
    canRegister?: boolean;
    openRoles?: number;
    /** Chosen in Settings > Company > Homepage. 'default' is the page below. */
    template?: 'default' | 'business' | 'spotlight' | 'minimal';
    company?: SiteCompany | null;
}

const templates = { business: BusinessHome, spotlight: SpotlightHome, minimal: MinimalHome };

const areas = [
    { title: 'Sales and clients', text: 'Leads, pipeline, proposals and follow-ups.' },
    { title: 'Accounting', text: 'Invoices, payments, expenses and financial statements.' },
    { title: 'People and payroll', text: 'Staff records, leave, payslips and recruitment.' },
    { title: 'Stock and point of sale', text: 'Inventory, suppliers, purchase orders and a counter POS.' },
    { title: 'Projects and tenders', text: 'Delivery plans, time, risk and tender responses.' },
    { title: 'SACCO', text: 'Members, savings, loans and dividends.' },
];

export default function Welcome({ canRegister = true, openRoles = 0, template = 'default', company }: Props) {
    if (template !== 'default' && company && templates[template]) {
        const Template = templates[template];

        return (
            <PublicLayout>
                <Head title={company.headline || company.name} />
                <Template company={company} openRoles={openRoles} />
            </PublicLayout>
        );
    }

    return (
        <PublicLayout canRegister={canRegister}>
            <Head title="Invoices, receipts and books from one entry" />

            <InvoiceBook canRegister={canRegister} />

            <section className="mx-auto max-w-6xl px-4 py-16 sm:px-6">
                <h2 className="max-w-xl text-3xl font-semibold tracking-tight">The rest of the business works from the same records</h2>
                <dl className="mt-8 grid gap-x-16 sm:grid-cols-2">
                    {areas.map(({ title, text }) => (
                        <div key={title} className="border-t border-border py-4">
                            <dt className="text-lg font-semibold">{title}</dt>
                            <dd className="text-muted-foreground">{text}</dd>
                        </div>
                    ))}
                </dl>
                <Button asChild variant="outline" className="mt-6">
                    <Link href={solutions().url}>Explore solutions</Link>
                </Button>
            </section>

            <section className="border-t border-border bg-muted/30">
                <div className="mx-auto flex max-w-6xl flex-col items-center gap-4 px-4 py-14 text-center sm:px-6">
                    {openRoles > 0 ? (
                        <>
                            <h2 className="text-2xl font-bold tracking-tight">
                                We are hiring: {openRoles} open{' '}
                                {openRoles === 1 ? 'role' : 'roles'}
                            </h2>
                            <p className="max-w-xl text-muted-foreground">
                                Join the team building software for the way
                                African businesses really work.
                            </p>
                            <Button asChild>
                                <Link href={careers.index().url}>
                                    See open roles
                                </Link>
                            </Button>
                        </>
                    ) : (
                        <>
                            <h2 className="text-2xl font-bold tracking-tight">
                                Talk to us
                            </h2>
                            <p className="max-w-xl text-muted-foreground">
                                Tell us how your business runs today and we will
                                show you how it could.
                            </p>
                            <Button asChild>
                                <Link href={contact().url}>Contact us</Link>
                            </Button>
                        </>
                    )}
                </div>
            </section>
        </PublicLayout>
    );
}
