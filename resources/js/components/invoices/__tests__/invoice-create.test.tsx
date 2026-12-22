import { router } from '@inertiajs/react';
import { act, fireEvent, render, screen } from '@testing-library/react';
import { expect, it, vi } from 'vite-plus/test';
import InvoiceCreate from '@/pages/invoices/create';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    router: { post: vi.fn() },
}));
vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: React.ReactNode }) => children,
}));
vi.mock('@/components/currency-converter', () => ({ default: () => null }));

it('posts line items as an array and shows why an invoice was refused', () => {
    render(
        <InvoiceCreate clients={[]} projects={[]} currencies={{}} forex_rates={{}} />,
    );
    fireEvent.change(screen.getByPlaceholderText(/Description of goods/), {
        target: { value: 'Test' },
    });
    fireEvent.change(screen.getByPlaceholderText('0.00'), {
        target: { value: '10' },
    });
    fireEvent.click(screen.getAllByText('Create Invoice')[0]);

    const [url, data, options] = vi.mocked(router.post).mock.calls[0];
    expect(url).toBe('/invoices');
    expect(data).toMatchObject({
        lines: [{ description: 'Test', quantity: '1', unit_price: '10' }],
    });

    act(() => options?.onError?.({ lines: 'The lines field is required.' }));
    expect(screen.getByRole('alert')).toHaveTextContent(
        'The lines field is required.',
    );
});
