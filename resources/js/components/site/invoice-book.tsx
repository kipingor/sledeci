import { Link, useForm } from '@inertiajs/react';
import { type FormEvent, type ReactNode, useRef, useState } from 'react';
import { cn } from '@/lib/utils';
import { register } from '@/routes';
import * as contactRoutes from '@/routes/contact';

/** Shown in the book until the visitor types their own. */
const example = {
    business: 'Amani Interiors',
    customer: 'Baraka Dental Clinic',
    job: 'Reception fit-out',
    price: '85000',
};

type Entry = typeof example;

const fields: { key: keyof Entry; label: string; maxLength: number }[] = [
    { key: 'business', label: 'Your business', maxLength: 40 },
    { key: 'customer', label: 'Your customer', maxLength: 40 },
    { key: 'job', label: 'What you did', maxLength: 60 },
    { key: 'price', label: 'Price in KES', maxLength: 9 },
];

// White, yellow, pink: the three copies in a paper invoice book.
const copies = [
    { label: 'Invoice', paper: 'bg-white' },
    { label: 'Receipt', paper: 'bg-[#ffe27a]' },
    { label: 'Books', paper: 'bg-[#ffc9d6]' },
];

const blank =
    'w-full min-w-0 rounded-none border-0 border-b-2 border-white/40 bg-transparent px-1 pt-1 pb-0.5 text-white outline-none placeholder:text-white/60 focus-visible:border-[#ffe27a] focus-visible:ring-0';
const action =
    'inline-flex min-h-12 items-center justify-center rounded-md bg-[#ffe27a] px-6 text-base font-semibold text-[#1b2559] outline-none transition-colors hover:bg-white focus-visible:ring-4 focus-visible:ring-white disabled:opacity-60';
const quiet =
    'rounded-sm text-sm text-white/85 underline underline-offset-4 outline-none hover:text-white focus-visible:ring-2 focus-visible:ring-white';

function Ink({ children, className }: { children: ReactNode; className?: string }) {
    return <span className={cn('font-hand text-[#2438a6] [overflow-wrap:anywhere]', className)}>{children}</span>;
}

function Line({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex items-baseline gap-3 border-b border-[#1b2559]/25 pt-2.5 pb-1">
            <dt className="shrink-0 text-sm text-[#1b2559]/80">{label}</dt>
            <dd className="min-w-0 flex-1 text-right">
                <Ink className="text-lg leading-tight sm:text-xl">{children}</Ink>
            </dd>
        </div>
    );
}

/** One copy in the book. Torn-off copies slide out to the left; the ones still to come wait on the right. */
function Sheet({ index, step, title, business, children }: { index: number; step: number; title: string; business: string; children: ReactNode }) {
    const offset = index - step;

    return (
        <div
            aria-hidden={offset !== 0}
            className={cn(
                'col-start-1 row-start-1 flex min-h-[25rem] flex-col rounded-[3px] px-5 pt-5 pb-6 text-[#1b2559] shadow-[0_18px_30px_-12px_rgb(8_12_40/0.55)] transition-transform duration-500 ease-out motion-reduce:transition-none sm:px-8 sm:pt-7',
                copies[index].paper,
            )}
            style={{
                zIndex: 10 - Math.abs(offset),
                transform: `translate(${offset * 5}%, ${Math.abs(offset) * -2.5}%) rotate(${offset * 3.5}deg)`,
            }}
        >
            {/* Only the front copy shows its writing, so no stray letters peek out behind it. */}
            <div className={cn('flex flex-1 flex-col transition-opacity duration-300 motion-reduce:transition-none', offset !== 0 && 'opacity-0')}>
                <div className="flex items-start justify-between gap-4 border-b-2 border-[#1b2559] pb-3">
                    <Ink className="text-2xl leading-tight sm:text-3xl">{business}</Ink>
                    <p className="shrink-0 text-right text-lg leading-tight font-semibold">
                        {title}
                        <span className="block text-base font-medium text-[#c4122f]">No. 0001</span>
                    </p>
                </div>
                {children}
            </div>
        </div>
    );
}

function Enquiry({ entry, canRegister }: { entry: Entry; canRegister: boolean }) {
    const { data, setData, post, processing, errors, wasSuccessful, transform } = useForm({
        name: '',
        email: '',
        website: '', // honeypot: must stay empty
    });

    transform((values) => ({
        ...values,
        company: entry.business,
        subject: 'Homepage example',
        message: `I tried the invoice example on your homepage with "${entry.job}" at KES ${money(entry.price)}. Please show me how to set this up.`,
    }));

    function submit(e: FormEvent) {
        e.preventDefault();
        post(contactRoutes.store().url, { preserveScroll: true, preserveState: true });
    }

    if (wasSuccessful) {
        return (
            <p role="status" className="text-lg">
                Thanks, {data.name}. We will reply to {data.email}.
            </p>
        );
    }

    // The rest of the message is written for the visitor, so any other problem is shown under the form.
    const other = Object.entries(errors).find(([key]) => key !== 'name' && key !== 'email')?.[1];

    return (
        <form onSubmit={submit} noValidate>
            <h2 className="text-xl font-semibold">Want this for your real jobs?</h2>
            <p className="mt-1 text-white/85">Leave your details and we will show you how to set it up. Your business name, job and price go with the message.</p>
            <div className="mt-3 grid gap-4 sm:grid-cols-2">
                {(['name', 'email'] as const).map((key) => (
                    <label key={key} className="text-sm text-white/85">
                        {key === 'name' ? 'Your name' : 'Your email'}
                        <input
                            type={key === 'email' ? 'email' : 'text'}
                            autoComplete={key}
                            maxLength={120}
                            required
                            value={data[key]}
                            onChange={(e) => setData(key, e.target.value)}
                            aria-invalid={!!errors[key]}
                            aria-describedby={errors[key] ? `book-${key}-error` : undefined}
                            className={cn(blank, 'text-lg')}
                        />
                        {errors[key] && (
                            <span id={`book-${key}-error`} role="alert" className="mt-1 block text-[#ffc9d6]">
                                {errors[key]}
                            </span>
                        )}
                    </label>
                ))}
            </div>
            <div className="absolute -left-[9999px] h-0 w-0 overflow-hidden" aria-hidden="true">
                <label>
                    Leave this field empty
                    <input type="text" tabIndex={-1} autoComplete="off" value={data.website} onChange={(e) => setData('website', e.target.value)} />
                </label>
            </div>
            {other && (
                <p role="alert" className="mt-3 text-sm text-[#ffc9d6]">
                    {other}
                </p>
            )}
            <div className="mt-5 flex flex-wrap items-center gap-x-5 gap-y-3">
                <button type="submit" disabled={processing} className={action}>
                    {processing ? 'Sending…' : 'Show me how'}
                </button>
                {canRegister && (
                    <Link href={register().url} className={quiet}>
                        Create an account
                    </Link>
                )}
            </div>
        </form>
    );
}

const money = (digits: string) => Number(digits).toLocaleString('en-KE');

/**
 * Homepage hero: a paper invoice book the visitor can use. One entry fills the invoice,
 * the receipt and the books, as recording it in the app does. Nothing leaves the browser
 * unless the visitor sends the form at the end.
 */
export default function InvoiceBook({ canRegister }: { canRegister: boolean }) {
    const [typed, setTyped] = useState<Entry>({ business: '', customer: '', job: '', price: '' });
    const [step, setStep] = useState(0);
    const book = useRef<HTMLDivElement>(null);

    function turnTo(index: number) {
        setStep(index);
        // On a phone the button sits below the book, so bring the new copy back into view.
        book.current?.scrollIntoView({ block: 'nearest' });
    }

    const entry = Object.fromEntries(fields.map(({ key }) => [key, typed[key].trim() || example[key]])) as Entry;
    const amount = money(entry.price);
    const today = new Date().toLocaleDateString('en-KE', { day: 'numeric', month: 'short', year: 'numeric' });

    const postings = [
        { text: 'Invoice sent', rows: [['Customers owe you', `+${amount}`], ['Sales', `+${amount}`]] },
        { text: 'Payment received', rows: [['Bank', `+${amount}`], ['Customers owe you', `-${amount}`]] },
    ];

    return (
        <section className="overflow-hidden bg-[#1b2559] text-white">
            <div className="mx-auto grid max-w-6xl gap-x-16 px-4 py-12 sm:px-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)] lg:grid-rows-[auto_1fr] lg:py-16">
                <div>
                    <h1 className="text-4xl leading-[1.08] font-semibold tracking-tight text-balance sm:text-5xl">
                        Write the invoice. The receipt and the books follow.
                    </h1>
                    <p className="mt-4 text-lg text-balance text-white/85">Try it with a job you did this week. No account needed.</p>
                    <div className="mt-6 grid gap-3">
                        {fields.map(({ key, label, maxLength }) => (
                            <label key={key} className="grid grid-cols-[7.5rem_minmax(0,1fr)] items-baseline gap-3 text-white/85">
                                {label}
                                <input
                                    value={typed[key]}
                                    placeholder={key === 'price' ? money(example.price) : example[key]}
                                    maxLength={maxLength}
                                    inputMode={key === 'price' ? 'numeric' : undefined}
                                    autoComplete="off"
                                    onChange={(e) => setTyped({ ...typed, [key]: key === 'price' ? e.target.value.replace(/\D/g, '') : e.target.value })}
                                    className={cn(blank, 'font-hand text-xl')}
                                />
                            </label>
                        ))}
                    </div>
                </div>

                <div ref={book} className="mt-10 scroll-mt-20 lg:col-start-2 lg:row-span-2 lg:row-start-1 lg:mt-0">
                    <div className="flex gap-1" role="group" aria-label="Copies in the book">
                        {copies.map(({ label }, index) => (
                            <button
                                key={label}
                                type="button"
                                aria-pressed={step === index}
                                onClick={() => turnTo(index)}
                                className="min-h-11 rounded-md px-4 font-medium text-white/85 outline-none hover:text-white focus-visible:ring-2 focus-visible:ring-white aria-pressed:bg-white/15 aria-pressed:text-white"
                            >
                                {label}
                            </button>
                        ))}
                    </div>

                    <div className="mt-14 grid px-3 sm:px-6">
                        <Sheet index={0} step={step} title="Invoice" business={entry.business}>
                            <dl className="mt-2">
                                <Line label="Date">{today}</Line>
                                <Line label="To">{entry.customer}</Line>
                                <Line label="For">{entry.job}</Line>
                            </dl>
                            <p className="mt-auto flex items-baseline justify-between gap-4 pt-6 font-semibold">
                                Total due <Ink className="text-3xl font-normal">KES {amount}</Ink>
                            </p>
                        </Sheet>
                        <Sheet index={1} step={step} title="Receipt" business={entry.business}>
                            <dl className="mt-2">
                                <Line label="Date">{today}</Line>
                                <Line label="Received from">{entry.customer}</Line>
                                <Line label="Being payment for">{entry.job}</Line>
                            </dl>
                            {step === 1 && (
                                <p className="mx-auto my-4 -rotate-6 animate-[stamp_250ms_ease-in_250ms_backwards] rounded border-4 border-[#c4122f] px-4 text-3xl font-bold text-[#c4122f] motion-reduce:animate-none">
                                    Paid
                                </p>
                            )}
                            <p className="mt-auto flex items-baseline justify-between gap-4 font-semibold">
                                Amount <Ink className="text-3xl font-normal">KES {amount}</Ink>
                            </p>
                        </Sheet>
                        <Sheet index={2} step={step} title="Books" business={entry.business}>
                            {postings.map(({ text, rows }) => (
                                <div key={text} className="mt-4">
                                    <h3 className="font-semibold">{text}</h3>
                                    <dl>
                                        {rows.map(([label, value]) => (
                                            <Line key={label} label={label}>
                                                {value}
                                            </Line>
                                        ))}
                                    </dl>
                                </div>
                            ))}
                            <p className="mt-auto flex items-baseline justify-between gap-4 pt-6 font-semibold">
                                Still owed <Ink className="text-3xl font-normal">KES 0</Ink>
                            </p>
                        </Sheet>
                    </div>
                    <p className="mt-6 text-sm text-white/75">An example, without VAT. Nothing you type is saved unless you send it to us.</p>
                </div>

                <div className="mt-8 lg:col-start-1 lg:row-start-2">
                    {step === 2 ? (
                        <Enquiry entry={entry} canRegister={canRegister} />
                    ) : (
                        <button type="button" onClick={() => turnTo(step + 1)} className={action}>
                            {step === 0 ? 'Record the payment' : 'Open the books'}
                        </button>
                    )}
                </div>
            </div>
        </section>
    );
}
