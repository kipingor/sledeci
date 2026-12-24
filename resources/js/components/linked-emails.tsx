export interface LinkedEmail {
    id: number;
    from: string | null;
    from_name: string | null;
    to: string | null;
    subject: string;
    body_plain: string | null;
    direction: string;
    private_to: number | null;
    sent_at: string | null;
    received_at: string | null;
    created_at: string;
}

/** The emails attached to a lead or opportunity. Bodies are plain text on purpose: strangers wrote them. */
export function LinkedEmails({ emails }: { emails: LinkedEmail[] }) {
    if (emails.length === 0) {
        return (
            <p className="p-6 text-sm text-muted-foreground">
                No emails you can see are attached. An email from someone's
                own mailbox shows only to them.
            </p>
        );
    }

    return (
        <ul className="space-y-3 p-6">
            {emails.map((email, i) => (
                <li key={email.id}>
                    <details className="rounded-lg border p-4" open={i === 0}>
                        <summary className="cursor-pointer text-sm font-medium break-words">
                            {email.subject}
                            <span className="block text-xs font-normal text-muted-foreground">
                                {email.direction === 'inbound'
                                    ? `Received from ${email.from_name || email.from}`
                                    : `Sent to ${email.to}`}{' '}
                                on{' '}
                                {new Date(
                                    email.received_at ??
                                        email.sent_at ??
                                        email.created_at,
                                ).toLocaleString('en-GB', {
                                    dateStyle: 'medium',
                                    timeStyle: 'short',
                                })}
                                {email.private_to !== null &&
                                    '. Only you can see this email.'}
                            </span>
                        </summary>
                        <p className="mt-3 text-sm break-words whitespace-pre-wrap">
                            {email.body_plain || '(no text)'}
                        </p>
                    </details>
                </li>
            ))}
        </ul>
    );
}
