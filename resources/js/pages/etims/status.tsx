import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2 } from 'lucide-react';

interface CodeClass {
    cdCls: string;
    cdClsNm: string;
    dtlList?: { cd: string; cdNm: string }[];
}

interface Props {
    title: string;
    error: string | null;
    // testConnection gives { success, message }; selectCodeList gives KRA's { resultCd, resultMsg, data: { clsList } }.
    result: { success?: boolean; message?: string; resultMsg?: string; data?: { clsList?: CodeClass[] } } | null;
}

export default function EtimsStatus({ title, error, result }: Props) {
    const ok = !error && (result?.success ?? true);
    const classes = result?.data?.clsList ?? [];

    return (
        <AppLayout breadcrumbs={[{ title, href: '#' }]}>
            <Head title={title} />
            <div className="max-w-4xl space-y-6 p-6">
                <h1 className="text-lg font-bold">{title}</h1>

                <div className={`flex items-start gap-3 rounded-xl border p-4 ${ok ? 'border-emerald-300 bg-emerald-50 dark:bg-emerald-950/20' : 'border-red-300 bg-red-50 dark:bg-red-950/20'}`}>
                    {ok ? <CheckCircle2 className="mt-0.5 h-5 w-5 text-emerald-600" /> : <AlertTriangle className="mt-0.5 h-5 w-5 text-red-600" />}
                    <div className="space-y-1 text-sm">
                        <p className="font-medium">{ok ? 'KRA eTIMS answered.' : 'KRA eTIMS could not be reached or refused the request.'}</p>
                        <p className="text-muted-foreground">{error ?? result?.message ?? result?.resultMsg}</p>
                        {!ok && (
                            <p>
                                Check the KRA PIN, branch ID, device serial number and environment (sandbox or production) in{' '}
                                <Link href="/settings/company" className="text-primary underline">
                                    Company settings
                                </Link>
                                .
                            </p>
                        )}
                    </div>
                </div>

                {classes.map((c) => (
                    <div key={c.cdCls} className="overflow-hidden rounded-xl border bg-card">
                        <h2 className="border-b px-4 py-2 text-sm font-semibold">
                            {c.cdClsNm} <span className="text-xs text-muted-foreground">({c.cdCls})</span>
                        </h2>
                        <ul className="divide-y text-sm">
                            {(c.dtlList ?? []).map((d) => (
                                <li key={d.cd} className="flex gap-4 px-4 py-1.5">
                                    <span className="w-16 font-mono text-xs text-muted-foreground">{d.cd}</span>
                                    <span>{d.cdNm}</span>
                                </li>
                            ))}
                        </ul>
                    </div>
                ))}
            </div>
        </AppLayout>
    );
}
