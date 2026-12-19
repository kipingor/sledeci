import { Link, useForm } from '@inertiajs/react';

const inputClass =
    'w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring';

/** Shown on the interview when no AI provider is configured: a free Gemini key gets a new install going. */
export default function AiKeySetup() {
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
                <Link href="/onboarding?form=1" className="underline">
                    Fill in the form instead
                </Link>
                .
            </p>
        </section>
    );
}
