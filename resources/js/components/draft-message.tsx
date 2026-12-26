import { useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';

/** A drafted message to a customer that a person can edit, then send. Give it a key that changes with the text. */
export function DraftMessage({
    id,
    draft,
    route,
    canSend,
    busy,
    onSend,
    hint,
    children,
}: {
    id: number | string;
    draft: string;
    route: { channel: 'message' | 'email'; to: string };
    canSend: boolean;
    busy: boolean;
    onSend: (text: string) => void;
    hint: string;
    children?: ReactNode;
}) {
    const [text, setText] = useState(draft);

    return (
        <div className="space-y-1.5">
            <label htmlFor={`draft-${id}`} className="font-medium">
                {route.channel === 'email' ? 'Email' : 'WhatsApp or SMS'} to{' '}
                {route.to}
            </label>
            <Textarea
                id={`draft-${id}`}
                value={text}
                maxLength={1500}
                readOnly={!canSend}
                onChange={(e) => setText(e.target.value)}
            />
            <p className="text-muted-foreground">{hint}</p>
            {canSend && (
                <div className="flex flex-wrap items-center gap-2 pt-2">
                    <Button
                        size="sm"
                        disabled={busy || !text.trim()}
                        onClick={() => onSend(text)}
                    >
                        {busy ? 'Working…' : 'Send'}
                    </Button>
                    {children}
                </div>
            )}
        </div>
    );
}
