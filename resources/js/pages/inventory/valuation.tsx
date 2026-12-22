import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inventory', href: '/inventory' },
    { title: 'Valuation', href: '/inventory/valuation' },
];

interface Row {
    id: number;
    name: string;
    sku: string | null;
    category: string | null;
    supplier: string | null;
    stock_qty: number;
    unit_cost: number;
    stock_value: number;
    currency: string | null;
}

interface Props {
    products: Row[];
    total_by_currency: Record<string, number>;
}

const money = (amount: number, currency: string | null) =>
    new Intl.NumberFormat('en-KE', { style: 'currency', currency: currency || 'KES', maximumFractionDigits: 2 }).format(amount);

export default function Valuation({ products, total_by_currency }: Props) {
    const [query, setQuery] = useState('');
    const [category, setCategory] = useState('');

    const categories = useMemo(() => [...new Set(products.map((p) => p.category ?? 'Uncategorised'))], [products]);
    const rows = useMemo(() => {
        const q = query.trim().toLowerCase();
        return products
            .filter((p) => !category || (p.category ?? 'Uncategorised') === category)
            .filter((p) => !q || `${p.name} ${p.sku ?? ''} ${p.supplier ?? ''}`.toLowerCase().includes(q))
            .sort((a, b) => b.stock_value - a.stock_value);
    }, [products, query, category]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Stock valuation" />
            <div className="space-y-6 p-6">
                <div>
                    <h1 className="text-lg font-bold">Stock valuation</h1>
                    <p className="text-sm text-muted-foreground">Active products in stock, valued at unit cost × quantity on hand.</p>
                </div>

                <div className="grid gap-4 sm:grid-cols-3">
                    {Object.entries(total_by_currency).map(([currency, total]) => (
                        <div key={currency} className="rounded-xl border bg-card p-4">
                            <p className="text-xs text-muted-foreground">Total stock value ({currency || 'KES'})</p>
                            <p className="text-2xl font-bold">{money(total, currency)}</p>
                        </div>
                    ))}
                    <div className="rounded-xl border bg-card p-4">
                        <p className="text-xs text-muted-foreground">Products in stock</p>
                        <p className="text-2xl font-bold">{products.length}</p>
                    </div>
                </div>

                <div className="flex flex-wrap gap-2">
                    <input
                        value={query}
                        onChange={(e) => setQuery(e.target.value)}
                        placeholder="Search name, SKU or supplier"
                        className="h-9 w-64 rounded-md border bg-background px-3 text-sm"
                    />
                    <select value={category} onChange={(e) => setCategory(e.target.value)} className="h-9 rounded-md border bg-background px-2 text-sm" aria-label="Category">
                        <option value="">All categories</option>
                        {categories.map((c) => (
                            <option key={c}>{c}</option>
                        ))}
                    </select>
                </div>

                <div className="overflow-x-auto rounded-xl border bg-card">
                    <table className="w-full text-sm">
                        <thead>
                            <tr className="border-b text-left text-xs text-muted-foreground">
                                <th className="px-4 py-2">Product</th>
                                <th className="px-4 py-2">Category</th>
                                <th className="px-4 py-2">Supplier</th>
                                <th className="px-4 py-2 text-right">Qty</th>
                                <th className="px-4 py-2 text-right">Unit cost</th>
                                <th className="px-4 py-2 text-right">Value</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {rows.map((p) => (
                                <tr key={p.id}>
                                    <td className="px-4 py-2">
                                        <p className="font-medium">{p.name}</p>
                                        <p className="font-mono text-xs text-muted-foreground">{p.sku}</p>
                                    </td>
                                    <td className="px-4 py-2">{p.category ?? 'Uncategorised'}</td>
                                    <td className="px-4 py-2">{p.supplier ?? '—'}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">{p.stock_qty}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">{money(p.unit_cost, p.currency)}</td>
                                    <td className="px-4 py-2 text-right font-medium tabular-nums">{money(p.stock_value, p.currency)}</td>
                                </tr>
                            ))}
                            {rows.length === 0 && (
                                <tr>
                                    <td colSpan={6} className="px-4 py-8 text-center text-muted-foreground">
                                        {products.length ? 'No products match.' : 'No active products with stock on hand yet.'}
                                    </td>
                                </tr>
                            )}
                        </tbody>
                    </table>
                </div>
            </div>
        </AppLayout>
    );
}
