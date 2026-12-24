import type { Page } from '@inertiajs/core';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import type { ComponentType } from 'react';
import AuthLayout from '@/layouts/auth-layout';
import { pages } from '@/lib/pages';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

export const resolveInertiaPage = (name: string) =>
    resolvePageComponent<ComponentType>(`./pages/${name}.tsx`, pages);

const isPublicPage = (name: string) =>
    name === 'welcome' || name.startsWith('site/') || name.startsWith('careers/');

/** Public pages of a company site carry that company's name, not the app's. */
export const inertiaPageTitle = (title: string, page: Page) => {
    const company = page.props.company as { name?: string } | null | undefined;
    const site =
        (isPublicPage(page.component) && company?.name) || appName;

    return title && title !== site ? `${title} - ${site}` : site;
};

export function getInertiaLayout(name: string) {
    // Authenticated and settings pages render AppLayout (and SettingsLayout) themselves.
    switch (true) {
        case isPublicPage(name):
            return null;
        case name.startsWith('auth/'):
            return AuthLayout;
        default:
            return null;
    }
}
