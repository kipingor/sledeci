import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vite-plus/test';

const { post } = vi.hoisted(() => ({ post: vi.fn() }));

vi.mock('@inertiajs/react', async () => {
    const { useState } = await import('react');

    return {
        Head: () => null,
        usePage: () => ({ props: {} }),
        Link: ({ children, ...props }: any) => <a {...props}>{children}</a>,
        useForm: (initial: any) => {
            const [data, set] = useState(initial);
            let change = (values: any) => values;

            return {
                data,
                errors: {},
                setData: (key: string, value: string) =>
                    set({ ...data, [key]: value }),
                transform: (fn: any) => (change = fn),
                post: (url: string) => post(url, change(data)),
            };
        },
    };
});
vi.mock('@/components/site/public-layout', () => ({
    default: ({ children }: any) => <div>{children}</div>,
}));

import Welcome from '@/pages/welcome';

const type = (label: string, value: string) =>
    fireEvent.change(screen.getByLabelText(label), { target: { value } });
const press = (name: string) =>
    fireEvent.click(screen.getByRole('button', { name }));

describe('Homepage invoice book', () => {
    beforeEach(() => {
        post.mockClear();
        Element.prototype.scrollIntoView = vi.fn(); // jsdom has none
    });

    it('carries one entry through to the books and sends it with the enquiry', () => {
        render(<Welcome canRegister />);

        type('Your business', 'Wanjiku Electricals');
        type('Your customer', 'Mwangaza School');
        type('What you did', 'Wiring');
        type('Price in KES', '142,500 bob');
        expect(screen.getAllByText('KES 142,500')).toHaveLength(2);

        press('Record the payment');
        expect(screen.getByText('Paid')).toBeInTheDocument();

        press('Open the books');
        expect(screen.getByText('-142,500')).toBeInTheDocument();

        type('Your name', 'Wanjiku');
        type('Your email', 'w@example.com');
        press('Show me how');

        const [, sent] = post.mock.calls[0];
        expect(sent).toMatchObject({
            name: 'Wanjiku',
            email: 'w@example.com',
            company: 'Wanjiku Electricals',
            website: '',
        });
        expect(sent.message).toContain('"Wiring" at KES 142,500');
        // The form does not say the customer's name is sent, so it must not be.
        expect(JSON.stringify(sent)).not.toContain('Mwangaza');
    });

    it('offers an account only when registration is open', () => {
        const { unmount } = render(<Welcome canRegister={false} />);
        press('Books');
        expect(
            screen.queryByRole('link', { name: 'Create an account' }),
        ).not.toBeInTheDocument();
        unmount();

        render(<Welcome canRegister />);
        press('Books');
        expect(
            screen.getByRole('link', { name: 'Create an account' }),
        ).toBeInTheDocument();
    });
});

describe('Company homepage quote request', () => {
    const company = {
        name: 'Jua Solar',
        services: ['Rooftop solar', 'Battery backup'],
        industries: [],
        regions: ['Nairobi'],
    };

    beforeEach(() => post.mockClear());

    it.each(['business', 'spotlight'] as const)(
        'sends the chosen services from the %s template',
        (template) => {
            render(<Welcome template={template} company={company} />);

            fireEvent.click(screen.getByLabelText('Rooftop solar'));
            fireEvent.click(screen.getByLabelText('Battery backup'));
            fireEvent.click(screen.getByLabelText('Rooftop solar')); // changed their mind
            type('Your name', 'Otieno');
            type('Your email', 'o@example.com');
            type('Anything we should know', 'Three bedrooms');
            press('Send request');

            const [, sent] = post.mock.calls[0];
            expect(sent).toMatchObject({
                name: 'Otieno',
                email: 'o@example.com',
                subject: 'Quote request: Battery backup',
            });
            expect(sent.message).toContain('Services: Battery backup\n');
            expect(sent.message).toContain('Three bedrooms');
        },
    );

    it('sends the letter from the minimal template', () => {
        render(<Welcome template="minimal" company={company} />);

        type('What you need', 'Rooftop solar');
        type('Where', 'Nairobi');
        press('Send request');

        expect(post.mock.calls[0][1].message).toContain(
            'Services: Rooftop solar\nWhere: Nairobi',
        );
    });

    it.each(['business', 'spotlight', 'minimal'] as const)(
        'lets visitors ask on the %s template when no services are listed',
        (template) => {
            render(
                <Welcome
                    template={template}
                    company={{ ...company, services: [], regions: [] }}
                />,
            );
            press('Send request');

            expect(post.mock.calls[0][1].subject).toBe('Quote request');
        },
    );
});
