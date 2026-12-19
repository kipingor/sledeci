import { router } from '@inertiajs/react';
import { type ChangeEvent, useState } from 'react';

export type Branding = {
    has_logo: boolean;
    logo_url: string | null;
    theme_chosen: boolean;
    theme_from_logo: boolean | null;
    brand_primary: string | null;
    brand_secondary: string | null;
    brand_accent: string | null;
};

const inputClass =
    'h-9 w-14 cursor-pointer rounded-md border border-input bg-background p-1 shadow-xs focus-visible:ring-2 focus-visible:ring-ring';

type Props = {
    branding?: Branding;
    heading?: string;
    intro?: string;
    optional?: boolean;
};

export default function BrandingCard({
    branding,
    heading = 'Logo and colours',
    intro = 'Your logo and colours are used across the app, emails, and every document you send, such as invoices, proposals and delivery notes. You can change them later in Settings, Company.',
    optional = true,
}: Props) {
    const [mode, setMode] = useState<'logo' | 'custom'>(
        branding?.has_logo && branding.theme_from_logo !== false ? 'logo' : 'custom',
    );
    const [primary, setPrimary] = useState(branding?.brand_primary ?? '#F59E0B');
    const [secondary, setSecondary] = useState(branding?.brand_secondary ?? '#111827');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const firstError = (errors: Record<string, string>) => Object.values(errors)[0] ?? 'Something went wrong.';

    const upload = (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        e.target.value = '';
        if (!file) return;

        setError(null);
        router.post(
            '/onboarding/logo',
            { logo: file },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onError: (errors) => setError(firstError(errors)),
                onSuccess: () => setMode('logo'),
            },
        );
    };

    const removeLogo = () => {
        setError(null);
        router.delete('/onboarding/logo', {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onSuccess: () => setMode('custom'),
        });
    };

    const applyTheme = () => {
        setError(null);
        const data =
            mode === 'logo'
                ? { mode }
                : { mode, brand_primary: primary, brand_secondary: secondary, brand_accent: primary };

        router.post('/onboarding/theme', data, {
            preserveScroll: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
            onError: (errors) => setError(firstError(errors)),
        });
    };

    const swatches = [
        ['Main', branding?.brand_primary],
        ['Dark', branding?.brand_secondary],
        ['Accent', branding?.brand_accent],
    ] as const;

    return (
        <section className="mt-8 rounded-md border border-border p-4" aria-labelledby="branding-heading">
            <h2 id="branding-heading" className="text-sm font-medium">
                {heading}
                {optional && <span className="font-normal text-muted-foreground"> (optional)</span>}
            </h2>
            <p className="mt-1 text-sm text-muted-foreground">{intro}</p>

            <div className="mt-4 flex flex-wrap items-center gap-4">
                {branding?.logo_url ? (
                    <img
                        src={branding.logo_url}
                        alt="Your business logo"
                        className="max-h-16 max-w-40 rounded-md border border-border bg-background object-contain p-1"
                    />
                ) : (
                    <p className="text-sm text-muted-foreground">No logo uploaded yet.</p>
                )}

                <label
                    className={`cursor-pointer rounded-md border border-input px-3 py-2 text-sm ${
                        busy ? 'pointer-events-none opacity-50' : ''
                    }`}
                >
                    {branding?.has_logo ? 'Replace logo' : 'Upload logo'}
                    <input type="file" accept="image/png,image/jpeg,image/webp" onChange={upload} className="sr-only" />
                </label>

                {branding?.has_logo && (
                    <button
                        type="button"
                        onClick={removeLogo}
                        disabled={busy}
                        className="text-sm text-muted-foreground underline underline-offset-4 disabled:opacity-50"
                    >
                        Remove
                    </button>
                )}
            </div>
            <p className="mt-1 text-xs text-muted-foreground">PNG, JPG or WebP, up to 2 MB.</p>

            <fieldset className="mt-6 grid gap-3">
                <legend className="text-sm font-medium">
                    Would you like the theme to match your logo colours, or use your own business colours?
                </legend>

                <label className={`flex items-start gap-2 text-sm ${branding?.has_logo ? '' : 'opacity-50'}`}>
                    <input
                        type="radio"
                        name="theme-mode"
                        checked={mode === 'logo'}
                        disabled={!branding?.has_logo}
                        onChange={() => setMode('logo')}
                        className="mt-1"
                    />
                    <span>
                        Match my logo
                        {!branding?.has_logo && (
                            <span className="block text-xs text-muted-foreground">Upload a logo first.</span>
                        )}
                    </span>
                </label>

                <label className="flex items-start gap-2 text-sm">
                    <input
                        type="radio"
                        name="theme-mode"
                        checked={mode === 'custom'}
                        onChange={() => setMode('custom')}
                        className="mt-1"
                    />
                    <span>Use my own business colours</span>
                </label>

                {mode === 'custom' && (
                    <div className="ml-6 flex flex-wrap gap-6">
                        <label className="grid gap-1 text-sm">
                            Main colour
                            <input
                                type="color"
                                value={primary}
                                onChange={(e) => setPrimary(e.target.value)}
                                className={inputClass}
                            />
                        </label>
                        <label className="grid gap-1 text-sm">
                            Dark colour (headers)
                            <input
                                type="color"
                                value={secondary}
                                onChange={(e) => setSecondary(e.target.value)}
                                className={inputClass}
                            />
                        </label>
                    </div>
                )}
            </fieldset>

            {error && (
                <p role="alert" className="mt-3 text-sm text-destructive">
                    {error}
                </p>
            )}

            <div className="mt-4 flex flex-wrap items-center gap-4">
                <button
                    type="button"
                    onClick={applyTheme}
                    disabled={busy || (mode === 'logo' && !branding?.has_logo)}
                    className="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                >
                    Apply theme
                </button>

                {branding?.theme_chosen && (
                    <div className="flex items-center gap-3 text-sm text-muted-foreground">
                        <span>{branding?.theme_from_logo === false ? 'Your colours:' : 'From your logo:'}</span>
                        {swatches.map(([name, colour]) =>
                            colour ? (
                                <span key={name} className="flex items-center gap-1">
                                    <span
                                        aria-hidden="true"
                                        className="inline-block h-4 w-4 rounded-full border border-border"
                                        style={{ backgroundColor: colour }}
                                    />
                                    {name}
                                </span>
                            ) : null,
                        )}
                    </div>
                )}
            </div>
        </section>
    );
}