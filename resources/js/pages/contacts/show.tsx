import AppLayout from '@/layouts/app-layout';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { type BreadcrumbItem } from '@/types';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import {
    Mail, Phone, Building2, MapPin, Calendar, Sparkles,
    CheckCircle2, Clock, RotateCcw, TrendingUp, Send,
    Tag, Target, ChevronDown, ChevronUp, Edit, AlertTriangle,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import { format } from 'date-fns';

interface FollowUp {
    id: number; sequence: number; subject: string; body: string;
    status: 'scheduled' | 'sent' | 'replied' | 'skipped';
    scheduled_at: string; sent_at?: string; reply_notes?: string;
}
interface Contact {
    id: number; name: string; email?: string; phone?: string;
    company?: string; role?: string; event_name?: string; event_location?: string;
    met_at?: string; source?: string; talking_points?: string; notes?: string;
    status: string; follow_up_count: number;
    last_contact_at?: string; next_follow_up_at?: string;
    key_topics?: string[];
    ai_email_draft?: string | null;
    ai_email_subject?: string | null;
    email_sent_at?: string | null;
    ai_context_summary?: { summary?: string; pain_points?: string[]; opportunities?: string[]; next_step_suggestion?: string };
    follow_ups: FollowUp[];
    lead?: { id: number; title: string; status: string; opportunity?: { id: number } | null } | null;
}

const STATUS: Record<string, { label: string; dot: string; pill: string }> = {
    new:          { label: 'New',          dot: 'bg-slate-400',   pill: 'bg-slate-50 text-slate-700 ring-slate-200' },
    email_sent:   { label: 'Email Sent',   dot: 'bg-blue-500',    pill: 'bg-blue-50 text-blue-700 ring-blue-200' },
    following_up: { label: 'Following Up', dot: 'bg-amber-500',   pill: 'bg-amber-50 text-amber-700 ring-amber-200' },
    responded:    { label: 'Responded',    dot: 'bg-emerald-500', pill: 'bg-emerald-50 text-emerald-700 ring-emerald-200' },
    converted:    { label: 'Converted',    dot: 'bg-violet-500',  pill: 'bg-violet-50 text-violet-700 ring-violet-200' },
    dropped:      { label: 'Dropped',      dot: 'bg-red-400',     pill: 'bg-red-50 text-red-600 ring-red-200' },
};
const FU_STATUS: Record<string, { label: string; icon: React.ComponentType<any>; pill: string }> = {
    scheduled: { label: 'Draft', icon: Clock,         pill: 'bg-amber-50 text-amber-700 ring-amber-200' },
    sent:      { label: 'Sent',      icon: Send,          pill: 'bg-blue-50 text-blue-700 ring-blue-200' },
    replied:   { label: 'Replied',   icon: CheckCircle2,  pill: 'bg-emerald-50 text-emerald-700 ring-emerald-200' },
    skipped:   { label: 'Skipped',   icon: ChevronDown,   pill: 'bg-gray-50 text-gray-500 ring-gray-200' },
};

function avCls(name: string) {
    const p = ['bg-amber-100 text-amber-800','bg-violet-100 text-violet-800','bg-sky-100 text-sky-800','bg-emerald-100 text-emerald-800'];
    return p[name.charCodeAt(0) % p.length];
}

/** One drafted email: edit it, then approve and send exactly what is on screen. */
function EmailEditor({ contact, followUp, canSend, isOwner, error, onSend, children }: {
    contact: Contact; followUp?: FollowUp; canSend: boolean; isOwner: boolean;
    error?: string; onSend: () => void; children?: React.ReactNode;
}) {
    const [subject, setSubject] = useState(followUp?.subject ?? contact.ai_email_subject ?? 'Good to meet you');
    const [body, setBody] = useState(followUp?.body ?? contact.ai_email_draft ?? '');
    const [busy, setBusy] = useState(false);
    const id = followUp ? `follow-up-${followUp.id}` : 'first-email';
    const options = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };

    function send() {
        onSend();
        router.post(`/contacts/${contact.id}/send-email${followUp ? `/${followUp.id}` : ''}`, { subject, body }, options);
    }

    return (
        <div className="space-y-3">
            <p className="text-sm text-muted-foreground break-all">To {contact.email}</p>
            <div className="space-y-1.5">
                <Label htmlFor={`${id}-subject`}>Subject</Label>
                <Input id={`${id}-subject`} value={subject} onChange={e => setSubject(e.target.value)} maxLength={255} className="bg-card" />
            </div>
            <div className="space-y-1.5">
                <Label htmlFor={`${id}-body`}>Email</Label>
                <Textarea id={`${id}-body`} value={body} onChange={e => setBody(e.target.value)} rows={10} maxLength={5000} className="bg-card" />
            </div>
            {children}
            {error && <p role="alert" className="text-sm text-destructive">{error}</p>}
            {!canSend && isOwner && (
                <p className="text-sm text-muted-foreground">
                    <Link href="/settings/email" className="underline">Connect your mailbox</Link> to send from here with one tap.
                </p>
            )}
            <div className="flex flex-col gap-2 sm:flex-row">
                {canSend && (
                    <Button size="lg" onClick={send} disabled={busy || !subject.trim() || !body.trim()}>
                        <Send /> {busy ? 'Sending…' : 'Approve and send'}
                    </Button>
                )}
                <Button asChild size="lg" variant={canSend ? 'outline' : 'default'}>
                    <a href={`mailto:${contact.email}?subject=${encodeURIComponent(subject)}&body=${encodeURIComponent(body)}`}>
                        <Mail /> Open in my mail app
                    </a>
                </Button>
                <Button
                    size="lg" variant="ghost" disabled={busy}
                    onClick={() => router.post(`/contacts/${contact.id}/${followUp ? `follow-ups/${followUp.id}/send` : 'mark-initial-sent'}`, {}, options)}
                >
                    <CheckCircle2 /> I sent it myself
                </Button>
            </div>
        </div>
    );
}

export default function ContactShow() {
    const { contact, isOwner, mailConnected, errors } = usePage<{
        contact: Contact; isOwner: boolean; mailConnected: boolean; errors: { send?: string };
    }>().props;
    const [tone,          setTone]          = useState('warm');
    const [drafting,      setDrafting]      = useState(false);
    const [converting,    setConverting]    = useState(false);
    const [lastSent,      setLastSent]      = useState<number | null>(null);
    const [expandedFU,    setExpandedFU]    = useState<number | null>(null);
    const [activeTab,     setActiveTab]     = useState<'email' | 'followups' | 'insights'>('email');

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Contacts', href: '/contacts' },
        { title: contact.name, href: `/contacts/${contact.id}` },
    ];

    const cfg    = STATUS[contact.status] ?? STATUS.new;
    const isOverdue = contact.next_follow_up_at
        && new Date(contact.next_follow_up_at) < new Date()
        && !['converted', 'dropped'].includes(contact.status);
    const sentCount = contact.follow_ups.filter(f => f.status !== 'scheduled').length;

    function writeDraft() {
        router.post(`/contacts/${contact.id}/regenerate-email`, { tone }, {
            preserveScroll: true,
            onStart: () => setDrafting(true),
            onFinish: () => setDrafting(false),
        });
    }

    // A person just added has no draft yet: ask for it once, now that they are safely saved.
    const asked = useRef(false);
    const needsDraft = isOwner && contact.status === 'new' && Boolean(contact.email) && !contact.ai_email_draft && !contact.email_sent_at;
    useEffect(() => {
        if (needsDraft && !asked.current) {
            asked.current = true;
            writeDraft();
        }
    });

    function convert(as: 'lead' | 'opportunity') {
        router.post(`/contacts/${contact.id}/convert-to-lead`, { as }, {
            onStart: () => setConverting(true),
            onFinish: () => setConverting(false),
        });
    }

    const tabs = [
        { id: 'email',    label: 'Follow-up email' },
        { id: 'followups',label: `If no reply (${sentCount}/${contact.follow_ups.length})` },
        { id: 'insights', label: 'Notes' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={contact.name} />
            <div className="flex flex-col h-full">

                {/* ── Record header ── */}
                <div className="bg-card border-b border-border">
                    <div className="px-4 pt-4 pb-0 md:px-6 md:pt-5">
                        <div className="flex flex-col gap-3 mb-3 md:flex-row md:items-start md:justify-between md:gap-4">
                            <div className="flex items-center gap-3 min-w-0">
                                <Avatar className="h-12 w-12 shrink-0">
                                    <AvatarFallback className={cn('text-lg font-bold', avCls(contact.name))}>
                                        {contact.name.charAt(0).toUpperCase()}
                                    </AvatarFallback>
                                </Avatar>
                                <div className="min-w-0">
                                    <div className="flex items-center gap-2.5 flex-wrap">
                                        <h1 className="text-xl font-bold tracking-tight">{contact.name}</h1>
                                        <span className={cn('inline-flex items-center gap-1.5 text-xs font-medium px-2.5 py-1 rounded-full ring-1', cfg.pill)}>
                                            <span className={cn('h-1.5 w-1.5 rounded-full', cfg.dot)} />
                                            {cfg.label}
                                        </span>
                                        {isOverdue && (
                                            <span className="inline-flex items-center gap-1 text-xs font-medium px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 ring-1 ring-amber-200">
                                                <AlertTriangle className="h-3 w-3" /> Overdue
                                            </span>
                                        )}
                                    </div>
                                    <div className="flex items-center gap-2 mt-0.5 flex-wrap">
                                        {contact.role && <span className="text-xs text-muted-foreground">{contact.role}</span>}
                                        {contact.company && (
                                            <span className="text-xs text-muted-foreground flex items-center gap-1">
                                                <Building2 className="h-3 w-3" />{contact.company}
                                            </span>
                                        )}
                                    </div>
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center gap-1.5 shrink-0">
                                {contact.lead ? (
                                    <Button asChild size="sm" variant="outline"><Link href={`/leads/${contact.lead.id}`}>View lead</Link></Button>
                                ) : (
                                    <Button size="sm" variant="outline" onClick={() => convert('lead')} disabled={converting}>
                                        <TrendingUp /> Make a lead
                                    </Button>
                                )}
                                {contact.lead?.opportunity ? (
                                    <Button asChild size="sm" variant="outline"><Link href={`/opportunities/${contact.lead.opportunity.id}`}>View opportunity</Link></Button>
                                ) : (
                                    <Button size="sm" variant="outline" onClick={() => convert('opportunity')} disabled={converting}>
                                        <Target /> Make an opportunity
                                    </Button>
                                )}
                                <Button asChild size="sm" variant="ghost">
                                    <Link href={`/contacts/${contact.id}/edit`}><Edit /> Edit</Link>
                                </Button>
                            </div>
                        </div>
                    </div>

                    {/* Highlights bar */}
                    <div className="hidden divide-x divide-border/60 border-t border-border bg-muted/20 md:flex">
                        {[
                            { label: 'Email',         value: contact.email ?? '—',    icon: Mail },
                            { label: 'Phone',         value: contact.phone ?? '—',    icon: Phone },
                            { label: 'Event',         value: contact.event_name ?? '—', icon: MapPin },
                            { label: 'Met',           value: contact.met_at ? format(new Date(contact.met_at), 'MMM d, yyyy') : '—', icon: Calendar },
                            { label: 'Emails Sent',   value: `${contact.follow_up_count}`, icon: Send },
                        ].map((cell, i) => (
                            <div key={i} className="flex-1 px-4 py-2.5 min-w-0">
                                <div className="flex items-center gap-1 mb-0.5">
                                    <cell.icon className="h-3 w-3 text-muted-foreground shrink-0" />
                                    <span className="record-field-label">{cell.label}</span>
                                </div>
                                <p className="record-field-value truncate">{cell.value}</p>
                            </div>
                        ))}
                    </div>
                </div>

                {/* ── Body: left tabs + right sidebar ── */}
                <div className="flex flex-1 min-h-0 flex-col md:flex-row md:overflow-hidden">

                    {/* Main tabs */}
                    <div className="flex-1 min-w-0 flex flex-col md:overflow-hidden">
                        <div className="flex overflow-x-auto border-b border-border bg-card">
                            {tabs.map(tab => (
                                <button key={tab.id} onClick={() => setActiveTab(tab.id as any)}
                                    className={cn('px-4 py-3 text-sm font-medium md:px-5 transition-colors whitespace-nowrap',
                                        activeTab === tab.id ? 'border-b-2 border-primary text-foreground' : 'border-b-2 border-transparent text-muted-foreground hover:text-foreground')}>
                                    {tab.label}
                                </button>
                            ))}
                        </div>

                        <div className="flex-1 overflow-y-auto bg-card p-4 md:p-5">

                            {/* First email */}
                            {activeTab === 'email' && (
                                <div className="max-w-2xl">
                                    {contact.email_sent_at ? (
                                        <div className="space-y-3">
                                            <p className="flex items-center gap-2 text-sm font-medium text-emerald-700 dark:text-emerald-400">
                                                <CheckCircle2 className="h-4 w-4" /> Sent {format(new Date(contact.email_sent_at), 'MMM d, yyyy')}
                                            </p>
                                            {contact.ai_email_subject && <p className="text-sm font-semibold">{contact.ai_email_subject}</p>}
                                            <p className="text-sm whitespace-pre-wrap">{contact.ai_email_draft}</p>
                                        </div>
                                    ) : !contact.email ? (
                                        <div className="space-y-3">
                                            <p className="text-sm text-muted-foreground">Add {contact.name}&apos;s email address and Sledeci writes a follow-up for you to approve.</p>
                                            <Button asChild><Link href={`/contacts/${contact.id}/edit`}><Mail /> Add email address</Link></Button>
                                        </div>
                                    ) : drafting && !contact.ai_email_draft ? (
                                        <p role="status" className="flex items-center gap-2 py-6 text-sm text-muted-foreground">
                                            <Sparkles className="h-4 w-4 animate-pulse text-primary" />
                                            {contact.name} is saved. Writing your follow-up email…
                                        </p>
                                    ) : (
                                        <EmailEditor
                                            key={`${contact.ai_email_subject}|${contact.ai_email_draft}`}
                                            contact={contact} isOwner={isOwner} canSend={mailConnected}
                                            error={lastSent === 0 ? errors.send : undefined} onSend={() => setLastSent(0)}
                                        >
                                            <div className="flex items-center gap-2">
                                                <Select value={tone} onValueChange={setTone}>
                                                    <SelectTrigger className="w-40" aria-label="Tone"><SelectValue /></SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem value="warm">Warm</SelectItem>
                                                        <SelectItem value="professional">Professional</SelectItem>
                                                        <SelectItem value="concise">Short and direct</SelectItem>
                                                        <SelectItem value="formal">Formal</SelectItem>
                                                    </SelectContent>
                                                </Select>
                                                <Button variant="outline" onClick={writeDraft} disabled={drafting}>
                                                    <RotateCcw className={cn(drafting && 'animate-spin')} />
                                                    {drafting ? 'Writing…' : 'Write again'}
                                                </Button>
                                            </div>
                                        </EmailEditor>
                                    )}
                                </div>
                            )}

                            {/* Follow-up trail */}
                            {activeTab === 'followups' && (
                                <div className="max-w-2xl space-y-3">
                                    <p className="text-xs text-muted-foreground">
                                        Nothing here goes out on its own. Send one when its date comes and they have not replied.
                                    </p>
                                    {contact.follow_ups.length === 0 && (
                                        <p className="text-sm text-muted-foreground text-center py-10">No later follow-ups drafted yet.</p>
                                    )}
                                    {contact.follow_ups.map((fu, i) => {
                                        const fCfg    = FU_STATUS[fu.status] ?? FU_STATUS.scheduled;
                                        const Icon    = fCfg.icon;
                                        const isExp   = expandedFU === fu.id;
                                        const overdue = fu.status === 'scheduled' && new Date(fu.scheduled_at) < new Date();
                                        return (
                                            <div key={fu.id} className={cn('border rounded-lg overflow-hidden', overdue ? 'border-amber-200' : 'border-border')}>
                                                <button
                                                    className="w-full flex items-center gap-3 p-3 text-left hover:bg-muted/30 transition-colors"
                                                    onClick={() => setExpandedFU(isExp ? null : fu.id)}
                                                >
                                                    <span className={cn(
                                                        'h-6 w-6 rounded-full flex items-center justify-center text-[11px] font-bold shrink-0',
                                                        i < 2 ? 'bg-primary/10 text-primary' : 'bg-muted text-muted-foreground'
                                                    )}>{fu.sequence}</span>
                                                    <div className="flex-1 min-w-0">
                                                        <p className="text-sm font-medium truncate">{fu.subject}</p>
                                                        <p className="text-xs text-muted-foreground">
                                                            {format(new Date(fu.scheduled_at), 'MMM d, yyyy')}
                                                            {overdue && <span className="text-amber-600 ml-1">— overdue</span>}
                                                        </p>
                                                    </div>
                                                    <span className={cn('inline-flex items-center gap-1 text-xs font-medium px-2 py-0.5 rounded-full ring-1', fCfg.pill)}>
                                                        <Icon className="h-3 w-3" />{fCfg.label}
                                                    </span>
                                                    {isExp ? <ChevronUp className="h-3.5 w-3.5 text-muted-foreground" /> : <ChevronDown className="h-3.5 w-3.5 text-muted-foreground" />}
                                                </button>
                                                {isExp && (
                                                    <div className="border-t border-border p-3 bg-muted/20 space-y-3">
                                                        {fu.status === 'scheduled' && contact.email ? (
                                                            <EmailEditor
                                                                contact={contact} followUp={fu} isOwner={isOwner} canSend={mailConnected}
                                                                error={lastSent === fu.id ? errors.send : undefined} onSend={() => setLastSent(fu.id)}
                                                            />
                                                        ) : (
                                                            <p className="text-sm whitespace-pre-wrap">{fu.body}</p>
                                                        )}
                                                    </div>
                                                )}
                                            </div>
                                        );
                                    })}
                                </div>
                            )}

                            {/* AI Insights */}
                            {activeTab === 'insights' && (
                                <div className="max-w-xl space-y-4">
                                    {!contact.ai_context_summary ? (
                                        <p className="text-sm text-muted-foreground text-center py-10">No summary yet.</p>
                                    ) : (
                                        <>
                                            {contact.ai_context_summary.summary && (
                                                <p className="text-sm text-foreground leading-relaxed">{contact.ai_context_summary.summary}</p>
                                            )}
                                            {(contact.ai_context_summary.pain_points ?? []).length > 0 && (
                                                <div>
                                                    <p className="record-field-label mb-2">Pain Points</p>
                                                    <ul className="space-y-1.5">
                                                        {(contact.ai_context_summary.pain_points ?? []).map((p, i) => (
                                                            <li key={i} className="text-sm text-muted-foreground flex gap-2">
                                                                <span className="text-red-400 mt-0.5 shrink-0">•</span>{p}
                                                            </li>
                                                        ))}
                                                    </ul>
                                                </div>
                                            )}
                                            {(contact.ai_context_summary.opportunities ?? []).length > 0 && (
                                                <div>
                                                    <p className="record-field-label mb-2">Opportunities</p>
                                                    <ul className="space-y-1.5">
                                                        {(contact.ai_context_summary.opportunities ?? []).map((o, i) => (
                                                            <li key={i} className="text-sm text-muted-foreground flex gap-2">
                                                                <span className="text-emerald-500 mt-0.5 shrink-0">•</span>{o}
                                                            </li>
                                                        ))}
                                                    </ul>
                                                </div>
                                            )}
                                            {contact.ai_context_summary.next_step_suggestion && (
                                                <div className="p-3.5 rounded-lg bg-primary/5 border border-primary/20">
                                                    <p className="text-xs font-semibold text-primary mb-1">Suggested Next Step</p>
                                                    <p className="text-sm text-foreground">{contact.ai_context_summary.next_step_suggestion}</p>
                                                </div>
                                            )}
                                        </>
                                    )}
                                    {contact.talking_points && (
                                        <div className="pt-4 border-t border-border">
                                            <p className="record-field-label mb-2">Meeting Notes</p>
                                            <p className="text-sm text-muted-foreground whitespace-pre-wrap">{contact.talking_points}</p>
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>
                    </div>

                    {/* Right sidebar */}
                    <div className="shrink-0 border-t border-border bg-muted/20 p-4 space-y-4 md:w-60 md:overflow-y-auto md:border-t-0 md:border-l">
                        <div>
                            <p className="text-[10px] font-semibold uppercase tracking-wider text-muted-foreground mb-2">Contact</p>
                            <div className="space-y-1.5">
                                {contact.email && (
                                    <a href={`mailto:${contact.email}`} className="flex items-center gap-2 text-xs text-muted-foreground hover:text-primary p-1.5 rounded hover:bg-muted/60 transition-colors">
                                        <Mail className="h-3.5 w-3.5 shrink-0" />
                                        <span className="truncate">{contact.email}</span>
                                    </a>
                                )}
                                {contact.phone && (
                                    <a href={`tel:${contact.phone}`} className="flex items-center gap-2 text-xs text-muted-foreground hover:text-primary p-1.5 rounded hover:bg-muted/60 transition-colors">
                                        <Phone className="h-3.5 w-3.5 shrink-0" />
                                        <span className="truncate">{contact.phone}</span>
                                    </a>
                                )}
                            </div>
                        </div>
                        {contact.key_topics && contact.key_topics.length > 0 && (
                            <div>
                                <p className="text-[10px] font-semibold uppercase tracking-wider text-muted-foreground mb-2 flex items-center gap-1">
                                    <Tag className="h-3 w-3" /> Key Topics
                                </p>
                                <div className="flex gap-1.5 flex-wrap">
                                    {contact.key_topics.map(t => (
                                        <span key={t} className="text-xs bg-primary/10 text-primary border border-primary/20 px-2 py-0.5 rounded-full">
                                            {t}
                                        </span>
                                    ))}
                                </div>
                            </div>
                        )}
                        {contact.next_follow_up_at && contact.status !== 'converted' && (
                            <div>
                                <p className="text-[10px] font-semibold uppercase tracking-wider text-muted-foreground mb-1">Next Follow-up</p>
                                <p className={cn('text-sm font-medium', isOverdue ? 'text-amber-600' : 'text-foreground')}>
                                    {format(new Date(contact.next_follow_up_at), 'MMM d, yyyy')}
                                </p>
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}