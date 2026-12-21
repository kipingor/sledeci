import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { type FormEvent, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Inventory', href: '/inventory' },
    { title: 'Lookup', href: '/inventory/lookup' },
];

interface Found {
    id: number;
    name: string;
    sku: string | null;
    barcode: string | null;
    unit_price: number;
    currency: string | null;
    stock_qty: number;
    unit: string | null;
    low_stock: boolean;
}

export default function Lookup() {
    const [q, setQ] = useState('');
    const [product, setProduct] = useState<Found | null>(null);
    const [message, setMessage] = useState('');

    async function search(e: FormEvent) {
        e.preventDefault();
        if (!q.trim()) return;
        // Same JSON endpoint the POS and Products scanners use.
        const res = await fetch(`/inventory/lookup?q=${encodeURIComponent(q.trim())}`, { headers: { Accept: 'application/json' } });
        const body = await res.json().catch(() => ({}));
        setProduct(body.product ?? null);
        setMessage(body.product ? '' : 'No active product has that barcode or SKU.');
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Stock lookup" />
            <div className="max-w-xl space-y-6 p-6">
                <div>
                    <h1 className="text-lg font-bold">Stock lookup</h1>
                    <p className="text-sm text-muted-foreground">Scan or type a barcode or SKU to see price and stock on hand.</p>
                </div>
                <form onSubmit={search} className="flex gap-2">
                    <input autoFocus value={q} onChange={(e) => setQ(e.target.value)} placeholder="Barcode or SKU" className="h-9 flex-1 rounded-md border bg-background px-3 text-sm" />
                    <button type="submit" className="h-9 rounded-md bg-primary px-4 text-sm text-primary-foreground">
                        Look up
                    </button>
                </form>
                {message && <p className="text-sm text-muted-foreground">{message}</p>}
                {product && (
                    <div className="space-y-1 rounded-xl border bg-card p-4 text-sm">
                        <Link href={`/products/${product.id}`} className="text-base font-semibold hover:underline">
                            {product.name}
                        </Link>
                        <p className="font-mono text-xs text-muted-foreground">
                            {product.sku} {product.barcode && `· ${product.barcode}`}
                        </p>
                        <p>
                            In stock: <strong>{product.stock_qty}</strong> {product.unit} {product.low_stock && <span className="text-amber-600">(low)</span>}
                        </p>
                        <p>
                            Price: {new Intl.NumberFormat('en-KE', { style: 'currency', currency: product.currency || 'KES' }).format(product.unit_price)}
                        </p>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
