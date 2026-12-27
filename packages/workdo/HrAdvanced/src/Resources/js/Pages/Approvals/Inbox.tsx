import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Bell, CheckCheck, CheckCircle2, ExternalLink, Inbox as InboxIcon } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Pagination } from '@/components/ui/pagination';
import { EmptyList, Pill } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Paginator, useLocalName } from '../../Components/hra-kit';
import { Notice } from '../../Components/leave-kit';
import {
    ApprovalNav, FallbackNote, OverduePill, Person, SectionCard, Stamp, StepStatusPill, Summary,
} from '../../Components/approval-kit';

interface InboxRow {
    step_id: number;
    approval_request_id: number;
    round: number;
    step_name_en: string;
    step_name_ar: string | null;
    kind: 'approve' | 'checklist';
    form_section: string | null;
    step_status: string;
    request_status: string;
    assigned_at: string | null;
    due_at: string | null;
    overdue: boolean;
    escalated: boolean;
    is_fallback: boolean;
    on_behalf_of: Person | null;
    acted_at: string | null;
    comment: string | null;
    summary: Summary;
}

interface NotificationRow {
    id: number;
    type: string;
    approval_request_id: number;
    request_step_id: number | null;
    read_at: string | null;
    created_at: string | null;
    title_en: string | null;
    title_ar: string | null;
    number: string | null;
}

interface Props {
    tab: 'todo' | 'done';
    rows: Paginator<InboxRow>;
    counts: { todo: number; unread: number };
    notifications: NotificationRow[];
    has_stored_signature: boolean;
    permissions: { view_all: boolean; manage_chains: boolean; manage_delegations: boolean };
    [key: string]: unknown;
}

function useNotificationLabels(): Record<string, string> {
    const { t } = useTranslation();
    return {
        assigned: t('New approval for you'), reminder: t('Reminder'), escalated: t('Escalated to you'),
        returned: t('Returned for changes'), approved: t('Approved'), rejected: t('Rejected'),
    };
}

export default function Inbox() {
    const { t } = useTranslation();
    const { tab, rows, counts, notifications, has_stored_signature, permissions } = usePage<Props>().props;
    const name = useLocalName();
    const notificationLabels = useNotificationLabels();
    const [confirming, setConfirming] = useState<InboxRow | null>(null);
    const [comment, setComment] = useState('');
    const [sending, setSending] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    useFlashMessages();

    const unread = notifications.filter(n => !n.read_at);
    const go = (extra: Record<string, unknown>) => router.get(route('hra.approvals.inbox'), { tab, ...extra }, { preserveState: true, replace: true });
    const markRead = (ids?: number[]) => router.post(route('hra.approvals.notifications.read'), ids ? { ids } : {}, { preserveScroll: true });
    const signaturePage = route().has('hra.forms.signature') ? route('hra.forms.signature') : null;

    const close = () => { setConfirming(null); setComment(''); setProblem(null); };
    const approve = () => {
        const actUrl = confirming?.summary.act_url;
        if (!confirming || !actUrl) return;
        setSending(true);
        setProblem(null);
        router.post(actUrl, { action: 'approve', use_stored_signature: 1, comment: comment.trim() || null }, {
            preserveScroll: true,
            onSuccess: () => close(),
            onError: errors => setProblem(Object.values(errors).filter(Boolean).join(' ') || t('The approval could not be saved.')),
            onFinish: () => setSending(false),
        });
    };

    const tabs: Array<['todo' | 'done', string]> = [['todo', `${t('To do')} (${counts.todo})`], ['done', t('Done')]];

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('My approvals') }]}
            pageTitle={t('My approvals')}
        >
            <Head title={t('My approvals')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <ApprovalNav current="inbox" viewAll={permissions.view_all} manage={permissions.manage_chains} />

                {unread.length > 0 && (
                    <SectionCard>
                        <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                            <h2 className="flex items-center gap-2 text-sm font-semibold"><Bell className="h-4 w-4" />{t('New notifications')} <bdi>({counts.unread})</bdi></h2>
                            <Button variant="outline" size="sm" className="h-9" onClick={() => markRead()}><CheckCheck className="me-2 h-4 w-4" />{t('Mark all as read')}</Button>
                        </div>
                        <ul className="divide-y">
                            {unread.map(n => (
                                <li key={n.id} className="flex flex-col gap-2 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                                    <div className="min-w-0 text-sm">
                                        <p className="font-medium">{notificationLabels[n.type] ?? n.type}</p>
                                        <p className="break-words text-muted-foreground">
                                            {name(n.title_en, n.title_ar) || '-'}{n.number ? <> - <bdi dir="ltr">{n.number}</bdi></> : null}
                                            {n.created_at ? <> - <Stamp value={n.created_at} /></> : null}
                                        </p>
                                    </div>
                                    <Button variant="ghost" size="sm" className="h-9 self-start sm:self-auto" onClick={() => markRead([n.id])}>{t('Mark as read')}</Button>
                                </li>
                            ))}
                        </ul>
                    </SectionCard>
                )}

                <div className="flex gap-1 rounded-xl border bg-slate-50/50 p-1 dark:bg-white/5" role="tablist" aria-label={t('Approval list')}>
                    {tabs.map(([value, label]) => (
                        <button
                            key={value}
                            role="tab"
                            aria-selected={tab === value}
                            onClick={() => go({ tab: value, page: 1 })}
                            className={`h-10 flex-1 whitespace-nowrap rounded-lg px-3.5 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary sm:flex-none ${tab === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200 dark:ring-white/10' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}
                        >
                            {label}
                        </button>
                    ))}
                </div>

                {tab === 'todo' && !has_stored_signature && rows.data.some(r => r.summary.requires_signature) && (
                    <Notice tone="blue">
                        <p>{t('Save your signature to approve in one tap.')}</p>
                        {signaturePage && <Link href={signaturePage} className="mt-1 inline-block font-medium underline">{t('Save my signature')}</Link>}
                    </Notice>
                )}

                {rows.data.length === 0 ? (
                    <div className="rounded-2xl border bg-background">
                        <EmptyList
                            icon={InboxIcon}
                            title={tab === 'todo' ? t('Nothing is waiting for you') : t('Nothing done yet')}
                            description={tab === 'todo' ? t('Approvals that need your decision will appear here.') : t('Approvals you have decided will appear here.')}
                        />
                    </div>
                ) : (
                    <ul className="grid gap-3 lg:grid-cols-[repeat(2,minmax(0,1fr))]">
                        {rows.data.map(row => {
                            const title = name(row.summary.title_en, row.summary.title_ar) || '-';
                            const canOneTap = tab === 'todo' && row.step_status === 'pending' && has_stored_signature && Boolean(row.summary.act_url) && row.kind === 'approve';
                            return (
                                <li key={row.step_id} className="min-w-0 rounded-2xl border bg-background p-4 shadow-sm shadow-slate-200/30 sm:p-5">
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <p className="break-words font-semibold leading-snug">{title}</p>
                                            <p className="mt-0.5 break-words text-sm text-muted-foreground">
                                                {row.summary.number ? <bdi dir="ltr" className="font-medium">{row.summary.number}</bdi> : null}
                                                {row.summary.number && row.summary.employee_name ? ' - ' : ''}
                                                {row.summary.employee_name ?? ''}{row.summary.employee_no ? <> (<bdi dir="ltr">{row.summary.employee_no}</bdi>)</> : null}
                                            </p>
                                        </div>
                                        {tab === 'todo' && row.overdue && <OverduePill />}
                                        {tab === 'done' && <StepStatusPill status={row.step_status} />}
                                    </div>

                                    <div className="mt-3 flex flex-wrap items-center gap-1.5">
                                        <Pill tone="blue">{name(row.step_name_en, row.step_name_ar)}</Pill>
                                        {row.kind === 'checklist' && <Pill tone="slate">{t('Checklist')}</Pill>}
                                        {row.round > 1 && <Pill tone="slate">{t('Round')} <bdi>{row.round}</bdi></Pill>}
                                        {row.escalated && <Pill tone="amber">{t('Escalated')}</Pill>}
                                    </div>

                                    <div className="mt-3 space-y-1 text-xs text-muted-foreground">
                                        {tab === 'todo' ? (
                                            <>
                                                {row.assigned_at && <p>{t('Waiting since')}: <Stamp value={row.assigned_at} /></p>}
                                                {row.due_at && <p>{t('Due')}: <Stamp value={row.due_at} /></p>}
                                            </>
                                        ) : (
                                            <>
                                                {row.acted_at && <p>{t('Decided on')}: <Stamp value={row.acted_at} /></p>}
                                                {row.comment && <p className="rounded-lg bg-slate-50 p-2 text-foreground dark:bg-white/5">{row.comment}</p>}
                                            </>
                                        )}
                                        {row.on_behalf_of && <p>{t('Via delegation for')} {row.on_behalf_of.name ?? '-'}</p>}
                                    </div>
                                    {row.is_fallback && tab === 'todo' && <div className="mt-2"><FallbackNote /></div>}

                                    <div className="mt-4 flex flex-col gap-2 sm:flex-row">
                                        {row.summary.url && (
                                            <Button variant={canOneTap ? 'outline' : 'default'} className="h-11 sm:h-10" asChild>
                                                <Link href={row.summary.url}><ExternalLink className="me-2 h-4 w-4" />{tab === 'todo' && !canOneTap ? t('Review and approve') : t('Open')}</Link>
                                            </Button>
                                        )}
                                        {canOneTap && (
                                            <Button className="h-11 sm:h-10" onClick={() => { setComment(''); setProblem(null); setConfirming(row); }}>
                                                <CheckCircle2 className="me-2 h-4 w-4" />{t('Approve')}
                                            </Button>
                                        )}
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                )}

                {rows.total > rows.per_page && (
                    <div className="rounded-2xl border bg-background px-3"><Pagination data={rows} onPageChange={page => go({ page })} /></div>
                )}
            </div>

            <Dialog open={Boolean(confirming)} onOpenChange={open => !open && !sending && close()}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{t('Approve with your saved signature?')}</DialogTitle>
                        <DialogDescription>
                            {confirming ? `${name(confirming.summary.title_en, confirming.summary.title_ar)}${confirming.summary.employee_name ? ` - ${confirming.summary.employee_name}` : ''}` : ''}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3">
                        <div className="space-y-1.5">
                            <label htmlFor="approve-comment" className="text-sm font-medium">{t('Comment (optional)')}</label>
                            <Textarea id="approve-comment" rows={3} maxLength={1000} value={comment} onChange={e => setComment(e.target.value)} />
                        </div>
                        {problem && <Notice tone="rose">{problem}</Notice>}
                        <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                            <Button type="button" variant="outline" className="h-11 sm:h-10" disabled={sending} onClick={close}>{t('Cancel')}</Button>
                            <Button type="button" className="h-11 sm:h-10" disabled={sending} onClick={approve}>{sending ? t('Saving...') : t('Approve')}</Button>
                        </div>
                    </div>
                </DialogContent>
            </Dialog>
        </AuthenticatedLayout>
    );
}
