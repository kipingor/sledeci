import { router, usePage } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

export type SavedHomepage = {
    homepage_template?: string | null;
    homepage_match_theme?: boolean | null;
    homepage_headline?: string | null;
    homepage_intro?: string | null;
};

// Keys match CompanySetting::HOMEPAGE_TEMPLATES. Each thumbnail is a rough sketch of the layout.
const TEMPLATES: { key: string; name: string; text: string; sketch: React.ReactNode }[] = [
    {
        key: 'default',
        name: 'Product',
        text: 'The standard Sledeci pages about the platform, not your business.',
        sketch: (
            <div className="flex h-full flex-col items-center justify-center gap-1.5">
                <div className="h-1.5 w-2/3 rounded bg-foreground/50" />
                <div className="flex gap-1">{[0, 1, 2].map((i) => <div key={i} className="h-2 w-5 rounded-full bg-primary/50" />)}</div>
                <div className="mt-1 grid w-3/4 grid-cols-3 gap-1">{[0, 1, 2].map((i) => <div key={i} className="h-3 rounded bg-muted-foreground/20" />)}</div>
            </div>
        ),
    },
    {
        key: 'business',
        name: 'Business',
        text: 'Your headline beside a quote form in your main colour.',
        sketch: (
            <div className="grid h-full grid-cols-2">
                <div className="grid content-center gap-1 p-2">
                    <div className="h-2 w-full rounded bg-foreground/50" />
                    <div className="h-1 w-3/4 rounded bg-muted-foreground/40" />
                </div>
                <div className="grid content-center gap-2 bg-primary p-2">
                    <div className="flex gap-1">{[0, 1, 2].map((i) => <div key={i} className="h-2 flex-1 rounded-sm bg-primary-foreground/70" />)}</div>
                    <div className="h-px bg-primary-foreground/60" />
                    <div className="h-px bg-primary-foreground/60" />
                </div>
            </div>
        ),
    },
    {
        key: 'spotlight',
        name: 'Spotlight',
        text: 'Your services in very large type. Visitors tap the ones they need, then ask for a quote.',
        sketch: (
            <div className="flex h-full flex-col justify-center gap-1.5 bg-primary px-3">
                <div className="h-2.5 w-1/2 rounded-sm bg-primary-foreground/50" />
                <div className="h-2.5 w-3/4 rounded-sm bg-primary-foreground" />
                <div className="h-2.5 w-2/5 rounded-sm bg-primary-foreground/50" />
            </div>
        ),
    },
    {
        key: 'minimal',
        name: 'Minimal',
        text: 'One short letter to you, with blanks the visitor fills in.',
        sketch: (
            <div className="mx-auto flex h-full w-3/4 flex-col justify-center gap-2">
                <div className="h-1.5 w-1/3 rounded bg-foreground/50" />
                <div className="flex items-end gap-1.5">
                    <div className="h-1.5 w-1/4 rounded bg-foreground/50" />
                    <div className="h-0.5 flex-1 bg-primary" />
                </div>
                <div className="h-2 w-1/4 rounded bg-primary" />
            </div>
        ),
    },
];

/** Picks the public homepage template, its text and whether it uses the theme colours. */
export function HomepageSettings({ saved }: { saved: SavedHomepage }) {
    const { errors = {} } = usePage().props as { errors?: Record<string, string> };
    const [form, setForm] = useState({
        homepage_template: saved.homepage_template || 'default',
        homepage_match_theme: saved.homepage_match_theme !== false,
        homepage_headline: saved.homepage_headline ?? '',
        homepage_intro: saved.homepage_intro ?? '',
    });
    const [busy, setBusy] = useState(false);

    const save = () => {
        setBusy(true);
        router.patch('/settings/company/homepage', form, { preserveScroll: true, onFinish: () => setBusy(false) });
    };

    return (
        <div className="grid gap-5">
            <fieldset>
                <legend className="mb-2 text-sm font-medium">Template</legend>
                <div className="grid gap-3 sm:grid-cols-2">
                    {TEMPLATES.map((t) => (
                        <label
                            key={t.key}
                            className={cn(
                                'cursor-pointer rounded-lg border p-3 transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring',
                                form.homepage_template === t.key ? 'border-primary bg-primary/5' : 'border-border hover:border-primary/40',
                            )}
                        >
                            <input
                                type="radio"
                                name="homepage-template"
                                value={t.key}
                                checked={form.homepage_template === t.key}
                                onChange={() => setForm({ ...form, homepage_template: t.key })}
                                className="sr-only"
                            />
                            <div className="mb-2 h-20 overflow-hidden rounded border border-border bg-background" aria-hidden>
                                {t.sketch}
                            </div>
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-sm font-medium">{t.name}</span>
                                <a
                                    href={`/?preview=${t.key}`}
                                    target="_blank"
                                    rel="noreferrer"
                                    onClick={(e) => e.stopPropagation()}
                                    className="inline-flex items-center gap-1 text-xs text-muted-foreground hover:text-foreground"
                                >
                                    Preview <ExternalLink className="h-3 w-3" />
                                </a>
                            </div>
                            <p className="mt-0.5 text-xs text-muted-foreground">{t.text}</p>
                        </label>
                    ))}
                </div>
                {errors.homepage_template && <p className="mt-1 text-xs text-destructive">{errors.homepage_template}</p>}
            </fieldset>

            {form.homepage_template !== 'default' && (
                <div className="grid gap-3">
                    <label className="grid gap-1 text-sm">
                        <span className="font-medium">Headline</span>
                        <Input
                            value={form.homepage_headline}
                            maxLength={120}
                            placeholder="Welcome to your company"
                            onChange={(e) => setForm({ ...form, homepage_headline: e.target.value })}
                        />
                        {errors.homepage_headline && <span className="text-xs text-destructive">{errors.homepage_headline}</span>}
                    </label>
                    <label className="grid gap-1 text-sm">
                        <span className="font-medium">Short introduction</span>
                        <textarea
                            value={form.homepage_intro}
                            maxLength={500}
                            rows={3}
                            placeholder="Leave empty to use your business description."
                            onChange={(e) => setForm({ ...form, homepage_intro: e.target.value })}
                            className="rounded-md border border-input bg-background px-3 py-2 text-sm"
                        />
                        {errors.homepage_intro && <span className="text-xs text-destructive">{errors.homepage_intro}</span>}
                    </label>
                    <p className="text-xs text-muted-foreground">Contact details come from Settings, Company.</p>
                </div>
            )}

            <label className="flex items-center gap-2 text-sm">
                <input
                    type="checkbox"
                    checked={form.homepage_match_theme}
                    onChange={(e) => setForm({ ...form, homepage_match_theme: e.target.checked })}
                />
                Use my theme colours and logo on the public website
            </label>

            <div>
                <Button type="button" onClick={save} disabled={busy}>
                    Save homepage
                </Button>
            </div>
        </div>
    );
}

/** The same picker as a card on the onboarding pages. */
export function HomepageCard({ saved }: { saved: SavedHomepage }) {
    return (
        <section className="mt-8 rounded-md border border-border p-4" aria-labelledby="homepage-heading">
            <h2 id="homepage-heading" className="text-sm font-medium">
                Your public website
            </h2>
            <p className="mt-1 mb-4 text-sm text-muted-foreground">
                Pick a template. The home, services, about, careers and contact pages are filled in from your answers: your business name, what you do, your services, why clients choose
                you, and the industries and regions you work in. Everything else you tell us stays private.
            </p>
            <HomepageSettings saved={saved} />
        </section>
    );
}
