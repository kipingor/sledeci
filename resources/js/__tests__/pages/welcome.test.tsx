import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vite-plus/test';

vi.mock('@inertiajs/react', () => ({
    Head: () => null,
    Link: ({ children, ...props }: any) => (
        <a href={props.href} {...props}>
            {children}
        </a>
    ),
}));
vi.mock('@/components/site/public-layout', () => ({
    default: ({ children }: any) => <div>{children}</div>,
}));

import Welcome from '@/pages/welcome';

describe('Welcome goal switcher', () => {
    it('starts with Sell more and updates the copy and primary action', () => {
        render(<Welcome canRegister />);

        expect(
            screen.getByRole('button', { name: 'Sell more' }),
        ).toHaveAttribute('aria-pressed', 'true');
        expect(
            screen.getByText('Find, qualify and convert better leads.'),
        ).toBeInTheDocument();

        fireEvent.click(
            screen.getByRole('button', { name: 'Organize operations' }),
        );

        expect(
            screen.getByText(
                'Plan projects, teams and delivery from one shared place.',
            ),
        ).toBeInTheDocument();
        expect(
            screen.getByRole('link', { name: 'Explore solutions' }),
        ).toBeInTheDocument();
    });

    it('uses Explore solutions when registration is unavailable', () => {
        render(<Welcome canRegister={false} />);

        fireEvent.click(screen.getByRole('button', { name: 'Sell more' }));

        expect(
            screen.getByRole('link', { name: 'Explore solutions' }),
        ).toBeInTheDocument();
        expect(
            screen.queryByRole('link', { name: 'Get started' }),
        ).not.toBeInTheDocument();
    });
});
