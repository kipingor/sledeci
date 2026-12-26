import { Head, Link, router } from '@inertiajs/react';
import { Mail } from 'lucide-react';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { type BreadcrumbItem } from '@/types';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Settings', href: '/settings/profile' },
    { title: 'Email', href: '/settings/email' },
];

interface Props {
    connected: boolean;
    address: string | null;
    fromServer: boolean;
    available: boolean;
    isAdmin: boolean;
    redirectUri: string;
}

export default function EmailSettings({
    connected,
    address,
    fromServer,
    available,
    isAdmin,
    redirectUri,
}: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Email" />
            <SettingsLayout>
                <div className="space-y-5 text-sm">
                    <div>
                        <h1 className="flex items-center gap-2 text-lg font-bold">
                            <Mail className="h-5 w-5 text-primary" />
                            Your mailbox
                        </h1>
                        <p className="mt-1 text-muted-foreground">
                            Connect your own Zoho mailbox to see your unread
                            mail on the dashboard and to spot{' '}
                            <Link href="/email-leads" className="underline">
                                leads in your email
                            </Link>
                            , and to send the follow-up emails you approve.
                            Nobody else in Sledeci can read it.
                        </p>
                    </div>

                    <section className="space-y-3 rounded-xl border bg-card p-5">
                        <p className="font-semibold break-words">
                            {connected
                                ? `Connected: ${address ?? 'your Zoho mailbox'}`
                                : 'Not connected yet'}
                        </p>
                        {fromServer && (
                            <p className="text-muted-foreground">
                                This is the mailbox set up on the server.
                                Outreach emails are sent from it.
                            </p>
                        )}
                        {!available && !connected && !isAdmin && (
                            <p className="text-muted-foreground">
                                Ask your admin to switch on connecting
                                mailboxes.
                            </p>
                        )}
                        <div className="flex flex-wrap gap-2">
                            {available && (
                                <Button
                                    size="sm"
                                    variant={connected ? 'outline' : 'default'}
                                    onClick={() =>
                                        router.post('/settings/email/connect')
                                    }
                                >
                                    {connected
                                        ? 'Connect a different mailbox'
                                        : 'Connect my Zoho mailbox'}
                                </Button>
                            )}
                            {connected && !fromServer && (
                                <Button
                                    size="sm"
                                    variant="ghost"
                                    onClick={() =>
                                        router.delete('/settings/email', {
                                            preserveScroll: true,
                                        })
                                    }
                                >
                                    Disconnect
                                </Button>
                            )}
                        </div>
                    </section>

                    {isAdmin && (
                        <details
                            className="rounded-xl border bg-card p-5"
                            open={!available}
                        >
                            <summary className="cursor-pointer font-medium">
                                Admins: let everyone connect their own mailbox
                            </summary>
                            <ol className="mt-2 list-decimal space-y-1 pl-5 text-muted-foreground">
                                <li>
                                    Open{' '}
                                    <a
                                        href="https://api-console.zoho.com"
                                        target="_blank"
                                        rel="noreferrer"
                                        className="underline"
                                    >
                                        api-console.zoho.com
                                    </a>{' '}
                                    and add a “Server-based Application”. Keep
                                    the Self Client you already have.
                                </li>
                                <li>
                                    Use this as its authorized redirect URI:{' '}
                                    <code className="break-all">
                                        {redirectUri}
                                    </code>
                                </li>
                                <li>
                                    Put its client ID and secret in the server's
                                    .env file as{' '}
                                    <code className="break-all">
                                        ZOHO_CONNECT_CLIENT_ID
                                    </code>{' '}
                                    and{' '}
                                    <code className="break-all">
                                        ZOHO_CONNECT_CLIENT_SECRET
                                    </code>
                                    , then run{' '}
                                    <code>php artisan config:cache</code> and{' '}
                                    <code>php artisan queue:restart</code>.
                                </li>
                            </ol>
                        </details>
                    )}
                </div>
            </SettingsLayout>
        </AppLayout>
    );
}
