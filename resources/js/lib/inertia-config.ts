import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import type { ComponentType } from 'react';
import AuthLayout from '@/layouts/auth-layout';
import { pages } from '@/lib/pages';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

export const resolveInertiaPage = (name: string) =>
    resolvePageComponent<ComponentType>(`./pages/${name}.tsx`, pages);

export const inertiaPageTitle = (title: string) =>
    title ? `${title} - ${appName}` : appName;

export function getInertiaLayout(name: string) {
    // Authenticated and settings pages render AppLayout (and SettingsLayout) themselves.
    switch (true) {
        case name === 'welcome' ||
            name.startsWith('site/') ||
            name.startsWith('careers/'):
            return null;
        case name.startsWith('auth/'):
            return AuthLayout;
        default:
            return null;
    }
}
