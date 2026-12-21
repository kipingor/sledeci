import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { moduleAreas } from '@/lib/navigation';

type Props = {
    heading?: string;
    intro?: string;
};

const allKeys: string[] = moduleAreas.map((m) => m.key);

/** Pick the parts of the app this business uses. Turned-off modules disappear from the sidebar and search. */
export default function ModulesCard({
    heading = 'What does your business use?',
    intro = 'Pick the modules you need. The rest stay out of the menu so it is easier to find your way. You can turn them on any time in Settings, Company, Modules.',
}: Props) {
    const disabled = usePage<{ disabledModules?: string[] }>().props.disabledModules ?? [];
    const [enabled, setEnabled] = useState<string[]>(() => allKeys.filter((k) => !disabled.includes(k)));
    const [busy, setBusy] = useState(false);
    const selectAll = useRef<HTMLInputElement>(null);

    const allOn = enabled.length === allKeys.length;
    const noneOn = enabled.length === 0;
    const changed = allKeys.some((k) => enabled.includes(k) === disabled.includes(k));

    useEffect(() => {
        if (selectAll.current) {
            selectAll.current.indeterminate = !allOn && !noneOn;
        }
    }, [allOn, noneOn]);

    const toggle = (key: string) =>
        setEnabled((current) => (current.includes(key) ? current.filter((k) => k !== key) : [...current, key]));

    const save = () =>
        router.post(
            '/onboarding/modules',
            { enabled },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
            },
        );

    return (
        <section className="mt-8 rounded-md border border-border p-4" aria-labelledby="modules-heading">
            <h2 id="modules-heading" className="text-sm font-medium">
                {heading}
            </h2>
            <p className="mt-1 text-sm text-muted-foreground">{intro}</p>

            <label className="mt-4 flex items-center gap-2 border-b border-border pb-3 text-sm font-medium">
                <input
                    ref={selectAll}
                    type="checkbox"
                    checked={allOn}
                    onChange={() => setEnabled(allOn ? [] : allKeys)}
                    className="h-4 w-4 accent-primary"
                />
                Select all
            </label>

            <div className="mt-3 grid gap-3 sm:grid-cols-2">
                {moduleAreas.map((m) => (
                    <label key={m.key} className="flex items-start gap-2 text-sm">
                        <input
                            type="checkbox"
                            checked={enabled.includes(m.key)}
                            onChange={() => toggle(m.key)}
                            className="mt-0.5 h-4 w-4 shrink-0 accent-primary"
                        />
                        <span>
                            <span className="font-medium">{m.label}</span>
                            <span className="block text-muted-foreground">{m.description}</span>
                        </span>
                    </label>
                ))}
            </div>

            <div className="mt-4 flex items-center gap-3">
                <button
                    type="button"
                    onClick={save}
                    disabled={busy || !changed}
                    className="rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground disabled:opacity-50"
                >
                    Save modules
                </button>
                {noneOn && (
                    <p className="text-sm text-muted-foreground">With nothing selected, people only see the dashboard and inbox.</p>
                )}
            </div>
        </section>
    );
}
