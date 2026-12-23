import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AlertTriangle, Clock, Loader2 } from 'lucide-react';
import { Pill } from '@/components/list-kit';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useLocalName } from './hra-kit';
import { Notice } from './leave-kit';

/* Shared types, labels and the timeline dialog for the HR Advanced approval pages (Release 3). */

export interface Person { id: number; name: string | null }

export interface Summary {
    title_en: string | null;
    title_ar: string | null;
    number: string | null;
    employee_name: string | null;
    employee_no: string | null;
    url: string | null;
    act_url: string | null;
    requires_signature: boolean;
}

type Tone = 'blue' | 'emerald' | 'amber' | 'rose' | 'slate';

export function useRequestStatusLabels(): Record<string, string> {
    const { t } = useTranslation();
    return { pending: t('Pending'), approved: t('Approved'), rejected: t('Rejected'), returned: t('Returned'), cancelled: t('Cancelled') };
}

export function useStepStatusLabels(): Record<string, string> {
    const { t } = useTranslation();
    return {
        waiting: t('Waiting'), pending: t('Pending'), approved: t('Approved'), rejected: t('Rejected'),
        returned: t('Returned'), skipped: t('Skipped'), cancelled: t('Cancelled'),
    };
}

export function useActionLabels(): Record<string, string> {
    const { t } = useTranslation();
    return {
        submit: t('Submitted'), approve: t('Approved'), reject: t('Rejected'), return: t('Returned'), resubmit: t('Resubmitted'),
        cancel: t('Cancelled'), remind: t('Reminder sent'), escalate: t('Escalated'), skip: t('Skipped'),
    };
}

export const statusTone = (status: string): Tone =>
    ({ pending: 'amber', approved: 'emerald', rejected: 'rose', returned: 'blue', cancelled: 'slate', waiting: 'slate', skipped: 'slate' } as Record<string, Tone>)[status] ?? 'slate';

export function RequestStatusPill({ status }: { status: string }) {
    const labels = useRequestStatusLabels();
    return <Pill tone={statusTone(status)}>{labels[status] ?? status}</Pill>;
}

export function StepStatusPill({ status }: { status: string }) {
    const labels = useStepStatusLabels();
    return <Pill tone={statusTone(status)}>{labels[status] ?? status}</Pill>;
}

/** A date-time value from the server, kept left-to-right in Arabic. */
export function Stamp({ value }: { value?: string | null }) {
    if (!value) return <span className="text-slate-400">-</span>;
    return <bdi dir="ltr" className="tabular-nums">{value.slice(0, 16).replace('T', ' ')}</bdi>;
}

export function OverduePill() {
    const { t } = useTranslation();
    return <Pill tone="rose"><Clock className="h-3 w-3" />{t('Overdue')}</Pill>;
}

export function FallbackNote() {
    const { t } = useTranslation();
    return (
        <p className="flex items-start gap-1.5 text-xs text-amber-700 dark:text-amber-300">
            <AlertTriangle className="mt-0.5 h-3.5 w-3.5 shrink-0" />{t('Approver not set: sent to the company account')}
        </p>
    );
}

/* ---------------------------------------------------------------- timeline */

interface TimelineStep {
    id: number; position: number; name_en: string; name_ar: string | null; kind: string; form_section: string | null; status: string;
    assignees: Person[]; acted_by: Person | null; on_behalf_of: Person | null; acted_at: string | null; comment: string | null;
    is_fallback: boolean; due_at: string | null; overdue: boolean; reminded_at: string | null; escalated_at: string | null; escalated_to: Person | null;
}

interface Timeline {
    request: { id: number; status: string; round: number; chain_code: string; submitted_at: string | null; completed_at: string | null };
    summary: Summary;
    rounds: Array<{ round: number; steps: TimelineStep[] }>;
    actions: Array<{ id: number; round: number; request_step_id: number | null; action: string; actor: Person | null; on_behalf_of: Person | number | null; comment: string | null; created_at: string }>;
}

function StepCard({ step }: { step: TimelineStep }) {
    const { t } = useTranslation();
    const name = useLocalName();
    return (
        <div className="min-w-0 space-y-1.5 rounded-xl border bg-background p-3 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="min-w-0 break-words font-medium">{name(step.name_en, step.name_ar)}</p>
                <div className="flex flex-wrap gap-1">
                    {step.kind === 'checklist' && <Pill tone="slate">{t('Checklist')}</Pill>}
                    <StepStatusPill status={step.status} />
                    {step.overdue && step.status === 'pending' && <OverduePill />}
                </div>
            </div>
            {step.assignees.length > 0 && (
                <p className="text-xs text-muted-foreground">{t('Assigned to')}: {step.assignees.map(a => a.name ?? '-').join(', ')}</p>
            )}
            {step.is_fallback && <FallbackNote />}
            {step.acted_by && (
                <p className="text-xs text-muted-foreground">
                    {step.acted_by.name}{step.on_behalf_of ? ` (${t('on behalf of')} ${step.on_behalf_of.name ?? '-'})` : ''} {step.acted_at && <> - <Stamp value={step.acted_at} /></>}
                </p>
            )}
            {step.status === 'pending' && step.due_at && <p className="text-xs text-muted-foreground">{t('Due')}: <Stamp value={step.due_at} /></p>}
            {step.reminded_at && <p className="text-xs text-muted-foreground">{t('Reminder sent')}: <Stamp value={step.reminded_at} /></p>}
            {step.escalated_at && <p className="text-xs text-muted-foreground">{t('Escalated')}: <Stamp value={step.escalated_at} />{step.escalated_to?.name ? ` - ${step.escalated_to.name}` : ''}</p>}
            {step.comment && <p className="rounded-lg bg-slate-50 p-2 text-xs dark:bg-white/5">{step.comment}</p>}
        </div>
    );
}

/** Loads the timeline JSON of one approval request and shows rounds, steps and the action log. */
export function TimelineDialog({ requestId, onClose }: { requestId: number | null; onClose: () => void }) {
    const { t } = useTranslation();
    const name = useLocalName();
    const actionLabels = useActionLabels();
    const [data, setData] = useState<Timeline | null>(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        setData(null);
        setFailed(false);
        if (requestId === null) return;
        let live = true;
        fetch(route('hra.approvals.timeline', requestId), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then(r => (r.ok ? r.json() : Promise.reject(new Error(String(r.status)))))
            .then((json: Timeline) => { if (live) setData(json); })
            .catch(() => { if (live) setFailed(true); });
        return () => { live = false; };
    }, [requestId]);

    const groups = (steps: TimelineStep[]) => {
        const map = new Map<number, TimelineStep[]>();
        steps.forEach(s => map.set(s.position, [...(map.get(s.position) ?? []), s]));
        return [...map.entries()].sort((a, b) => a[0] - b[0]).map(([, list]) => list);
    };
    const rounds = data ? [...data.rounds].sort((a, b) => b.round - a.round) : [];
    const stepName = (id: number | null) => {
        if (!id || !data) return null;
        for (const r of data.rounds) { const s = r.steps.find(x => x.id === id); if (s) return name(s.name_en, s.name_ar); }
        return null;
    };

    return (
        <Dialog open={requestId !== null} onOpenChange={open => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{data ? name(data.summary.title_en, data.summary.title_ar) : t('Approval timeline')}</DialogTitle>
                </DialogHeader>
                {!data && !failed && <div className="flex justify-center py-10 text-muted-foreground"><Loader2 className="h-5 w-5 animate-spin" /><span className="sr-only">{t('Loading...')}</span></div>}
                {failed && <Notice tone="rose">{t('The timeline could not be loaded.')}</Notice>}
                {data && (
                    <div className="space-y-5">
                        <div className="flex flex-wrap items-center gap-2 text-sm">
                            <RequestStatusPill status={data.request.status} />
                            {data.summary.number && <bdi dir="ltr" className="font-medium">{data.summary.number}</bdi>}
                            {data.summary.employee_name && <span className="text-muted-foreground">{data.summary.employee_name}{data.summary.employee_no ? ` (${data.summary.employee_no})` : ''}</span>}
                            {data.summary.url && <a href={data.summary.url} className="ms-auto text-sm font-medium text-primary hover:underline">{t('Open')}</a>}
                        </div>
                        {rounds.map(round => (
                            <section key={round.round} className="space-y-2">
                                <h3 className="text-sm font-semibold">{t('Round')} <bdi>{round.round}</bdi></h3>
                                <div className="space-y-2">
                                    {groups(round.steps).map((list, i) => list.length > 1 ? (
                                        <div key={i} className="space-y-2 rounded-xl border border-dashed p-2.5">
                                            <p className="text-xs font-medium text-muted-foreground">{t('These steps run at the same time')}</p>
                                            <div className="grid gap-2 sm:grid-cols-[repeat(2,minmax(0,1fr))]">{list.map(s => <StepCard key={s.id} step={s} />)}</div>
                                        </div>
                                    ) : <StepCard key={list[0].id} step={list[0]} />)}
                                </div>
                            </section>
                        ))}
                        {data.actions.length > 0 && (
                            <section className="space-y-2">
                                <h3 className="text-sm font-semibold">{t('History')}</h3>
                                <ol className="space-y-2 border-s ps-4">
                                    {[...data.actions].reverse().map(a => (
                                        <li key={a.id} className="text-sm">
                                            <p className="font-medium">{actionLabels[a.action] ?? a.action}{stepName(a.request_step_id) ? <span className="font-normal text-muted-foreground"> - {stepName(a.request_step_id)}</span> : null}</p>
                                            <p className="text-xs text-muted-foreground">{a.actor?.name ?? t('System')} - <Stamp value={a.created_at} /></p>
                                            {a.comment && <p className="mt-1 text-xs">{a.comment}</p>}
                                        </li>
                                    ))}
                                </ol>
                            </section>
                        )}
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}

/** Small link bar between the approval pages. Links to pages the viewer may not open are left out. */
export function ApprovalNav({ current, viewAll = false, manage = false }: { current: 'inbox' | 'requests' | 'chains' | 'settings' | 'delegations'; viewAll?: boolean; manage?: boolean }) {
    const { t } = useTranslation();
    const items: Array<[typeof current, string, string, boolean]> = [
        ['inbox', t('My approvals'), 'hra.approvals.inbox', true],
        ['requests', t('All requests'), 'hra.approvals.requests', viewAll],
        ['chains', t('Approval chains'), 'hra.approvals.chains.index', manage],
        ['settings', t('Approval settings'), 'hra.approvals.settings', manage],
        ['delegations', t('Delegations'), 'hra.approvals.delegations', true],
    ];
    return (
        <nav className="flex gap-1 overflow-x-auto rounded-xl border bg-slate-50/50 p-1 dark:bg-white/5" aria-label={t('Approvals')}>
            {items.filter(i => i[3]).map(([key, label, routeName]) => (
                <Link
                    key={key}
                    href={route(routeName)}
                    aria-current={current === key ? 'page' : undefined}
                    className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${current === key ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200 dark:ring-white/10' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}
                >
                    {label}
                </Link>
            ))}
        </nav>
    );
}

export function SectionCard({ children, className = '' }: { children: ReactNode; className?: string }) {
    return <div className={`rounded-2xl border bg-background p-4 shadow-sm shadow-slate-200/30 sm:p-5 ${className}`}>{children}</div>;
}
