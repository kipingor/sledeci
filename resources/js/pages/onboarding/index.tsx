import { Head, router, useForm } from '@inertiajs/react';
import axios from 'axios';
import { useEffect, useRef, useState } from 'react';

type Profile = {
    business_name: string;
    description: string;
    services: string;
    differentiators: string;
    ideal_client: string;
    target_industries: string;
    target_regions: string;
    buying_signals: string;
    pricing_currency: string;
    pricing_min: string;
    pricing_max: string;
    typical_project_size: string;
    tone_of_voice: string;
    email_signature: string;
    sending_domain: string;
    do_not_contact: string;
    competitors: string;
    tenders_enabled: boolean;
    tender_sources: string;
    certifications: string;
    tender_min_value: string;
    tender_max_value: string;
    bid_notes: string;
};

type Field = {
    name: keyof Profile;
    label: string;
    type: 'text' | 'textarea' | 'list' | 'number' | 'checkbox';
    help?: string;
    required?: boolean;
};

type Step = { key: string; title: string; intro: string; fields: Field[] };

const STEPS: Step[] = [
    {
        key: 'business',
        title: 'Your business',
        intro: 'What you do, in your own words. Agents use this to describe you accurately.',
        fields: [
            { name: 'business_name', label: 'Business name', type: 'text', required: true },
            { name: 'description', label: 'What does your business do?', type: 'textarea', required: true },
            { name: 'services', label: 'Services you offer', type: 'list', required: true, help: 'One per line.' },
            { name: 'differentiators', label: 'Why do clients choose you over others?', type: 'textarea' },
        ],
    },
    {
        key: 'clients',
        title: 'Ideal clients',
        intro: 'Who the prospecting agent should look for.',
        fields: [
            { name: 'ideal_client', label: 'Describe your ideal client', type: 'textarea', required: true, help: 'Size, type of organisation, the problem they have.' },
            { name: 'target_industries', label: 'Industries to target', type: 'list', help: 'One per line.' },
            { name: 'target_regions', label: 'Regions or towns to target', type: 'list', required: true, help: 'One per line. Include local areas if you want local businesses found.' },
            { name: 'buying_signals', label: 'Signs a business needs your services', type: 'textarea', help: 'For example: outdated website, no online booking, manual spreadsheets.' },
        ],
    },
    {
        key: 'offer',
        title: 'Offer and pricing',
        intro: 'Helps agents qualify leads and avoid quoting nonsense.',
        fields: [
            { name: 'pricing_currency', label: 'Currency (3 letters)', type: 'text', required: true },
            { name: 'pricing_min', label: 'Smallest project you take on', type: 'number' },
            { name: 'pricing_max', label: 'Largest project you take on', type: 'number' },
            { name: 'typical_project_size', label: 'What does a typical project look like?', type: 'textarea' },
        ],
    },
    {
        key: 'voice',
        title: 'Voice and outreach rules',
        intro: 'How emails should sound, and who must never be contacted.',
        fields: [
            { name: 'tone_of_voice', label: 'How should your emails sound?', type: 'textarea', required: true, help: 'For example: friendly and direct, no jargon, short paragraphs.' },
            { name: 'email_signature', label: 'Email signature', type: 'textarea', required: true },
            { name: 'sending_domain', label: 'Domain emails are sent from', type: 'text' },
            { name: 'do_not_contact', label: 'Never contact these emails or domains', type: 'list', help: 'One per line.' },
            { name: 'competitors', label: 'Competitors', type: 'list', help: 'One per line. Agents will avoid them as leads.' },
        ],
    },
    {
        key: 'tenders',
        title: 'Tenders',
        intro: 'Optional. Turn this on if you want the tender agent to look for RFPs, RFQs and tenders.',
        fields: [
            { name: 'tenders_enabled', label: 'Look for tenders and RFPs', type: 'checkbox' },
            { name: 'tender_sources', label: 'Where to look', type: 'list', help: 'Portal names or web addresses, one per line.' },
            { name: 'certifications', label: 'Certifications and registrations you hold', type: 'list', help: 'One per line.' },
            { name: 'tender_min_value', label: 'Smallest tender worth bidding on', type: 'number' },
            { name: 'tender_max_value', label: 'Largest tender you can deliver', type: 'number' },
            { name: 'bid_notes', label: 'Anything else agents should know about bidding', type: 'textarea' },
        ],
    },
];

const inputClass =
    'w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring';

type ChatMessage = { role: 'user' | 'assistant'; content: string };

const GREETING =
    "Hi! I'll ask a few quick questions so Sledeci's agents know your business. To start, what's your business called, and what does it do?";

function AiKeySetup({ onUseForm }: { onUseForm: () => void }) {
    const keyForm = useForm({ gemini_key: '' });

    return (
        <section className="mt-6 grid gap-4 rounded-lg border border-border p-5">
            <h2 className="text-lg font-medium">Turn on the AI assistant for free</h2>
            <p className="text-sm text-muted-foreground">
                The interview uses Google Gemini. Its free tier is more than enough for setup and needs no credit card.
            </p>
            <ol className="list-decimal space-y-1 pl-5 text-sm">
                <li>
                    Open{' '}
                    <a href="https://aistudio.google.com/apikey" target="_blank" rel="noreferrer" className="underline">
                        Google AI Studio
                    </a>{' '}
                    and sign in with any Google account.
                </li>
                <li>Press "Create API key" and copy the key.</li>
                <li>Paste it below. You can change it later under Settings, AI.</li>
            </ol>
            <form
                className="grid gap-1.5"
                onSubmit={(e) => {
                    e.preventDefault();
                    keyForm.post('/onboarding/ai-key', {
                        preserveScroll: true,
                        onSuccess: () => keyForm.reset(),
                    });
                }}
            >
                <label htmlFor="gemini_key" className="text-sm font-medium">
                    Gemini API key
                </label>
                <div className="flex gap-2">
                    <input
                        id="gemini_key"
                        type="password"
                        autoComplete="off"
                        value={keyForm.data.gemini_key}
                        onChange={(e) => keyForm.setData('gemini_key', e.target.value)}
                        className={inputClass}
                    />
                    <button
                        type="submit"
                        disabled={keyForm.processing || !keyForm.data.gemini_key}
                        className="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                    >
                        {keyForm.processing ? 'Checking…' : 'Save'}
                    </button>
                </div>
                {keyForm.errors.gemini_key && <p className="text-xs text-destructive">{keyForm.errors.gemini_key}</p>}
            </form>
            <p className="text-sm text-muted-foreground">
                Rather not use AI?{' '}
                <button type="button" onClick={onUseForm} className="underline">
                    Fill in the form instead
                </button>
                .
            </p>
        </section>
    );
}

function Interview({ onProfile, completed }: { onProfile: (p: Profile) => void; completed: boolean }) {
    const [messages, setMessages] = useState<ChatMessage[]>([]);
    const [draft, setDraft] = useState('');
    const [sending, setSending] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [ready, setReady] = useState(completed);
    const endRef = useRef<HTMLDivElement>(null);

    useEffect(() => endRef.current?.scrollIntoView({ block: 'nearest' }), [messages, sending]);

    const send = async () => {
        const text = draft.trim();
        if (!text || sending) return;

        const next: ChatMessage[] = [...messages, { role: 'user', content: text }];
        setMessages(next);
        setDraft('');
        setSending(true);
        setError(null);

        try {
            const { data } = await axios.post('/onboarding/chat', {
                messages: next,
            });
            setMessages([...next, { role: 'assistant', content: data.reply }]);
            onProfile(data.profile);
            setReady(data.missing.length === 0);
        } catch (e) {
            const status = axios.isAxiosError(e) ? e.response?.status : undefined;
            if (status === 409) {
                router.reload({ only: ['ai_available'] });
                return;
            }
            setError(
                (axios.isAxiosError(e) && e.response?.data?.message) ||
                    'Something went wrong. Try again, or switch to the form.',
            );
            setMessages(messages);
            setDraft(text);
        } finally {
            setSending(false);
        }
    };

    const bubble = (m: ChatMessage, i: number) => (
        <div key={i} className={m.role === 'user' ? 'flex justify-end' : 'flex'}>
            <p
                className={`max-w-[85%] whitespace-pre-wrap rounded-lg px-3 py-2 text-sm ${
                    m.role === 'user' ? 'bg-primary text-primary-foreground' : 'bg-muted'
                }`}
            >
                {m.content}
            </p>
        </div>
    );

    return (
        <section className="mt-6 grid gap-4">
            <div
                className="grid max-h-[28rem] gap-3 overflow-y-auto rounded-lg border border-border p-4"
                aria-live="polite"
            >
                {bubble({ role: 'assistant', content: GREETING }, -1)}
                {messages.map(bubble)}
                {sending && <p className="text-sm text-muted-foreground">Thinking…</p>}
                <div ref={endRef} />
            </div>

            {error && <p className="text-sm text-destructive">{error}</p>}

            <div className="grid gap-1.5">
                <label htmlFor="interview-reply" className="sr-only">
                    Your answer
                </label>
                <textarea
                    id="interview-reply"
                    rows={3}
                    value={draft}
                    onChange={(e) => setDraft(e.target.value)}
                    onKeyDown={(e) => {
                        if (e.key === 'Enter' && !e.shiftKey) {
                            e.preventDefault();
                            send();
                        }
                    }}
                    placeholder="Type your answer. Enter sends, Shift+Enter adds a line."
                    className={inputClass}
                />
                <p className="text-xs text-muted-foreground">
                    Answers are saved as you go. Switch to the form any time to review or edit them.
                </p>
            </div>

            <div className="flex justify-end gap-2">
                <button
                    type="button"
                    disabled={sending || !draft.trim()}
                    onClick={send}
                    className="rounded-md border border-input px-4 py-2 text-sm disabled:opacity-40"
                >
                    Send
                </button>
                {ready && (
                    <button
                        type="button"
                        onClick={() => router.post('/onboarding/complete', {}, { preserveScroll: true })}
                        className="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground"
                    >
                        {completed ? 'Save changes' : 'Finish setup'}
                    </button>
                )}
            </div>
        </section>
    );
}

export default function Onboarding({
    profile,
    completed,
    ai_available,
}: {
    profile: Profile;
    completed: boolean;
    ai_available: boolean;
}) {
    const form = useForm<Profile>(profile);
    const [index, setIndex] = useState(0);
    const [mode, setMode] = useState<'chat' | 'form'>('chat');

    const step = STEPS[index];
    const isLast = index === STEPS.length - 1;
    const errors = form.errors as Record<string, string | undefined>;

    const onlyCurrentStep = () => {
        const names = step.fields.map((f) => f.name);
        form.transform((data) => Object.fromEntries(names.map((n) => [n, data[n]])));
    };

    const saveStep = (after: () => void) => {
        onlyCurrentStep();
        form.patch(`/onboarding/${step.key}`, { preserveScroll: true, onSuccess: after });
    };

    const next = () => saveStep(() => setIndex(index + 1));

    const finish = () =>
        saveStep(() => {
            form.transform(() => ({}));
            form.post('/onboarding/complete', { preserveScroll: true });
        });

    const renderField = (field: Field) => {
        const id = `field-${field.name}`;
        const error = errors[field.name];

        if (field.type === 'checkbox') {
            return (
                <label key={field.name} htmlFor={id} className="flex items-center gap-2 text-sm">
                    <input
                        id={id}
                        type="checkbox"
                        checked={Boolean(form.data[field.name])}
                        onChange={(e) => form.setData(field.name, e.target.checked as never)}
                    />
                    {field.label}
                </label>
            );
        }

        const value = String(form.data[field.name] ?? '');
        const onChange = (v: string) => form.setData(field.name, v as never);

        return (
            <div key={field.name} className="grid gap-1.5">
                <label htmlFor={id} className="text-sm font-medium">
                    {field.label}
                    {field.required && <span className="text-destructive"> *</span>}
                </label>
                {field.type === 'textarea' || field.type === 'list' ? (
                    <textarea
                        id={id}
                        rows={field.type === 'list' ? 5 : 4}
                        value={value}
                        onChange={(e) => onChange(e.target.value)}
                        className={inputClass}
                    />
                ) : (
                    <input
                        id={id}
                        type={field.type === 'number' ? 'number' : 'text'}
                        step={field.type === 'number' ? '0.01' : undefined}
                        value={value}
                        onChange={(e) => onChange(e.target.value)}
                        className={inputClass}
                    />
                )}
                {field.help && <p className="text-xs text-muted-foreground">{field.help}</p>}
                {error && <p className="text-xs text-destructive">{error}</p>}
            </div>
        );
    };

    return (
        <>
            <Head title="Set up your business" />
            <main className="mx-auto w-full max-w-2xl px-4 py-10">
                <h1 className="text-2xl font-semibold">
                    {completed ? 'Your business profile' : 'Tell Sledeci about your business'}
                </h1>
                <p className="mt-2 text-sm text-muted-foreground">
                    Agents use these answers to decide who to contact, what to write, and which tenders to pursue.
                    You can change them later.
                </p>

                <div
                    className="mt-6 inline-flex rounded-md border border-input p-0.5 text-sm"
                    role="group"
                    aria-label="How to answer"
                >
                    {(['chat', 'form'] as const).map((m) => (
                        <button
                            key={m}
                            type="button"
                            aria-pressed={mode === m}
                            onClick={() => setMode(m)}
                            className={`rounded px-3 py-1.5 ${mode === m ? 'bg-muted font-medium' : 'text-muted-foreground'}`}
                        >
                            {m === 'chat' ? 'Chat with the assistant' : 'Fill in a form'}
                        </button>
                    ))}
                </div>

                {mode === 'chat' &&
                    (ai_available ? (
                        <Interview onProfile={(p) => form.setData(p)} completed={completed} />
                    ) : (
                        <AiKeySetup onUseForm={() => setMode('form')} />
                    ))}

                {mode === 'chat' && errors.complete && <p className="mt-4 text-sm text-destructive">{errors.complete}</p>}

                {mode === 'form' && (
                    <>
                        <nav className="mt-6 flex flex-wrap gap-4 border-b border-border text-sm">
                            {STEPS.map((s, i) => (
                                <button
                                    key={s.key}
                                    type="button"
                                    onClick={() => setIndex(i)}
                                    aria-current={i === index ? 'step' : undefined}
                                    className={`-mb-px border-b-2 pb-2 ${
                                        i === index
                                            ? 'border-foreground font-medium'
                                            : 'border-transparent text-muted-foreground hover:text-foreground'
                                    }`}
                                >
                                    {s.title}
                                </button>
                            ))}
                        </nav>

                        <section className="mt-6 grid gap-5">
                            <p className="text-sm text-muted-foreground">{step.intro}</p>
                            {step.fields.map(renderField)}
                        </section>

                        {errors.complete && <p className="mt-4 text-sm text-destructive">{errors.complete}</p>}

                        <div className="mt-8 flex items-center justify-between">
                            <button
                                type="button"
                                disabled={index === 0 || form.processing}
                                onClick={() => setIndex(index - 1)}
                                className="rounded-md border border-input px-4 py-2 text-sm disabled:opacity-40"
                            >
                                Back
                            </button>
                            {isLast ? (
                                <button
                                    type="button"
                                    disabled={form.processing}
                                    onClick={finish}
                                    className="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                                >
                                    {completed ? 'Save changes' : 'Finish setup'}
                                </button>
                            ) : (
                                <button
                                    type="button"
                                    disabled={form.processing}
                                    onClick={next}
                                    className="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                                >
                                    Save and continue
                                </button>
                            )}
                        </div>
                    </>
                )}
            </main>
        </>
    );
}