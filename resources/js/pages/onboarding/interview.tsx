import { Head, Link, useForm } from '@inertiajs/react';
import { type FormEvent, type KeyboardEvent, useEffect, useRef } from 'react';

import AiKeySetup from '@/components/onboarding/ai-key-setup';
import { HomepageCard, type SavedHomepage } from '@/components/homepage-settings';
import BrandingCard, { type Branding } from '@/components/onboarding/branding-card';
import ModulesCard from '@/components/onboarding/modules-card';
import { useBrandTheme } from '@/hooks/use-brand-theme';

type Message = { role: 'user' | 'assistant'; content: string };

type Props = {
    messages: Message[];
    missing: string[];
    labels: Record<string, string>;
    ready: boolean;
    branding: Branding;
    homepage: SavedHomepage;
    ai_available: boolean;
};

const inputClass =
    'w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring';

export default function Interview({ messages, missing, labels, ready, branding, homepage, ai_available }: Props) {
    useBrandTheme();
    const chat = useForm({ message: '' });
    const finishForm = useForm({ install_templates: true });
    const bottomRef = useRef<HTMLDivElement>(null);
    const started = useRef(false);

    const errors = { ...chat.errors, ...finishForm.errors } as Record<string, string | undefined>;

    // Ask for the greeting once when the chat is empty.
    useEffect(() => {
        if (ai_available && messages.length === 0 && !started.current) {
            started.current = true;
            chat.post('/onboarding/message', { preserveScroll: true });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [ai_available]);

    useEffect(() => {
        bottomRef.current?.scrollIntoView({ behavior: 'smooth', block: 'end' });
    }, [messages.length, chat.processing]);

    const send = (e?: FormEvent) => {
        e?.preventDefault();
        if (!chat.data.message.trim() || chat.processing) return;
        chat.post('/onboarding/message', {
            preserveScroll: true,
            onSuccess: () => chat.reset('message'),
        });
    };

    const onKeyDown = (e: KeyboardEvent<HTMLTextAreaElement>) => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            send();
        }
    };

    const retryGreeting = () => chat.post('/onboarding/message', { preserveScroll: true });

    const finish = () => finishForm.post('/onboarding/complete', { preserveScroll: true });

    return (
        <>
            <Head title="Set up your business" />
            <main className="mx-auto w-full max-w-2xl px-4 py-10">
                <h1 className="text-2xl font-semibold">Tell Sledeci about your business</h1>
                <p className="mt-2 text-sm text-muted-foreground">
                    Answer a few questions in your own words. Agents use your answers to decide who to contact, what to
                    write, and which tenders to pursue.
                </p>
                <p className="mt-1 text-sm">
                    <Link href="/onboarding?form=1" className="text-muted-foreground underline underline-offset-4">
                        Prefer a form? Fill it in step by step instead.
                    </Link>
                </p>

                {!ai_available ? (
                    <AiKeySetup />
                ) : (
                    <>
                    <section
                        aria-live="polite"
                        aria-label="Interview conversation"
                        className="mt-6 grid max-h-[28rem] gap-3 overflow-y-auto rounded-md border border-border p-4"
                    >
                        {messages.length === 0 && !chat.processing && (
                            <p className="text-sm text-muted-foreground">Starting the interview…</p>
                        )}

                        {messages.map((m, i) => (
                            <div key={i} className={`flex ${m.role === 'user' ? 'justify-end' : 'justify-start'}`}>
                                <p
                                    className={`max-w-[85%] whitespace-pre-wrap rounded-lg px-3 py-2 text-sm ${
                                        m.role === 'user' ? 'bg-primary text-primary-foreground' : 'bg-muted text-foreground'
                                    }`}
                                >
                                    {m.content}
                                </p>
                            </div>
                        ))}

                        {chat.processing && <p className="text-sm text-muted-foreground">Thinking…</p>}
                        <div ref={bottomRef} />
                    </section>

                    {errors.message && (
                        <div className="mt-3 flex items-center gap-3">
                            <p className="text-sm text-destructive">{errors.message}</p>
                            {messages.length === 0 && (
                                <button
                                    type="button"
                                    onClick={retryGreeting}
                                    disabled={chat.processing}
                                    className="rounded-md border border-input px-3 py-1 text-sm disabled:opacity-50"
                                >
                                    Try again
                                </button>
                            )}
                        </div>
                    )}

                    <form onSubmit={send} className="mt-4 grid gap-2">
                        <label htmlFor="interview-message" className="sr-only">
                            Your answer
                        </label>
                        <textarea
                            id="interview-message"
                            rows={3}
                            value={chat.data.message}
                            onChange={(e) => chat.setData('message', e.target.value)}
                            onKeyDown={onKeyDown}
                            disabled={chat.processing || messages.length === 0}
                            placeholder="Type your answer. Enter sends, Shift+Enter adds a new line."
                            className={inputClass}
                        />
                        <div className="flex justify-end">
                            <button
                                type="submit"
                                disabled={chat.processing || !chat.data.message.trim()}
                                className="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                            >
                                Send
                            </button>
                        </div>
                    </form>
                    </>
                )}

                <BrandingCard branding={branding} />
                <HomepageCard saved={homepage} />
                <ModulesCard />

                <section className="mt-8 rounded-md border border-border p-4">
                    {ready ? (
                        <>
                            <p className="text-sm font-medium">I have everything required.</p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                You can keep chatting to add more detail, or finish setup now. You can change any of this
                                later.
                            </p>
                            <label htmlFor="install-templates" className="mt-3 flex items-center gap-2 text-sm">
                                <input
                                    id="install-templates"
                                    type="checkbox"
                                    checked={finishForm.data.install_templates}
                                    onChange={(e) => finishForm.setData('install_templates', e.target.checked)}
                                />
                                Install starter project templates (you can delete them later)
                            </label>
                            {errors.complete && <p className="mt-2 text-sm text-destructive">{errors.complete}</p>}
                            <button
                                type="button"
                                onClick={finish}
                                disabled={finishForm.processing}
                                className="mt-3 rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                            >
                                Finish setup
                            </button>
                        </>
                    ) : (
                        <>
                            <p className="text-sm font-medium">Still needed before you can finish:</p>
                            <ul className="mt-2 flex flex-wrap gap-2 text-sm text-muted-foreground">
                                {missing.map((key) => (
                                    <li key={key} className="rounded-full border border-border px-2.5 py-0.5">
                                        {labels[key] ?? key}
                                    </li>
                                ))}
                            </ul>
                        </>
                    )}
                </section>
            </main>
        </>
    );
}