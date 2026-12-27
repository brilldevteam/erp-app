import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Calculator, Check, CircleCheck, ClipboardList, Download, ExternalLink, FileSignature, FileText, ListPlus, Lock, LogOut, Pencil, Search, Send, UserX, XCircle } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Pill } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Field, Opt, selectClass, useLocalName } from '../../Components/hra-kit';
import DateText from '../../Components/DateText';
import StatusBadge from '../../Components/StatusBadge';
import { Info, Notice, Section } from '../../Components/leave-kit';
import { OverduePill, Stamp } from '../../Components/approval-kit';
import { SignaturePad, SignatureValue, initialSignature, signaturePayload, signatureReady } from '../../Components/form-kit';
import { Money } from '../../Components/loan-kit';
import AbscondedDialog from '../../Components/AbscondedDialog';
import {
    ActionDialog, ExitStatusPill, ExitStepper, SettlementStatusPill, useExitEventLabel, useExitTypeLabels, useFinalStatusLabels, useOutcomeLabels,
} from '../../Components/exit-kit';
import type { SettlementView } from '../../Components/settlement-kit';

interface FormRef { id: number; number: string; status: string; url: string | null }

interface TaskRow {
    id: number;
    kind: 'clearance_section' | 'authority_report' | 'handover_note' | 'manual';
    section: string | null;
    title: string;
    due_date: string | null;
    status: 'open' | 'done' | 'cancelled';
    overdue: boolean;
    completed_at: string | null;
    completed_by_name: string | null;
    completed_note: string | null;
}

interface Props {
    case: {
        id: number; status: string; exit_type: string; residence_outcome: string | null; request_date: string | null; last_working_day: string | null;
        reason: string | null; destination: string | null; airport: Opt | null; hr_notes: string | null; clearance_opens_on: string | null;
        absconded_on: string | null; absconded_reason: string | null; final_status: string | null; closed_at: string | null; closed_by_name: string | null;
        closed_note: string | null; cancelled_reason: string | null; settlement_waived_reason: string | null; clearance_override_reason: string | null;
        resignation_id: number | null; termination_id: number | null;
        handover: { text: string | null; signed_at: string | null; signed_by_name: string | null; file_name: string | null; has_file: boolean };
    };
    employee: {
        id: number; employee_no: string | null; name: string | null; profile_status: string | null; establishment_name: string | null;
        job_title: string | null; department: string | null; joining_date: string | null; profile_url: string | null;
    };
    forms: { cancellation: FormRef | null; clearance: FormRef | null };
    tasks: TaskRow[];
    open_orders: {
        available: boolean; count: number; customers: number; total_balance: number; truncated: boolean;
        rows: Array<{ id: number; number: string; customer: string; due_date: string | null; status: string; total: number; paid: number; balance: number; overdue: boolean }>;
    };
    overdue_tasks: number;
    timeline: Array<{ id: number; action: string; actor_name: string | null; note: string | null; created_at: string }>;
    settlement: SettlementView | null;
    settlement_url: string | null;
    actions: {
        can_edit: boolean; can_submit_cancellation: boolean; can_open_clearance: boolean; can_mark_absconded: boolean; can_found: boolean; can_close: boolean; can_override_close: boolean;
        can_cancel: boolean; can_confirm_handover: boolean; can_add_task: boolean; can_complete_tasks: boolean; can_calculate_settlement: boolean; can_download_handover: boolean;
    };
    options: { final_statuses: string[]; default_final_status: string; airports: Opt[] };
    has_stored_signature: boolean;
    permissions: { manage: boolean; view_settlements: boolean; manage_settlements: boolean };
    [key: string]: unknown;
}

type Dialog =
    | null
    | { kind: 'edit' | 'submit_cancellation' | 'open_clearance' | 'absconded' | 'found' | 'close' | 'cancel' | 'add_task' | 'handover' }
    | { kind: 'complete_task'; task: TaskRow };

const MAX_FILE = 5 * 1024 * 1024;

export default function Show() {
    const { t } = useTranslation();
    const { case: exit, employee, forms, tasks, open_orders: openOrders, overdue_tasks: overdueTasks, timeline, settlement, settlement_url: settlementUrl, actions, options, has_stored_signature: hasStored, permissions } = usePage<Props>().props;
    const name = useLocalName();
    const types = useExitTypeLabels();
    const outcomes = useOutcomeLabels();
    const finals = useFinalStatusLabels();
    const eventLabel = useExitEventLabel();
    const [dialog, setDialog] = useState<Dialog>(null);
    const [calculating, setCalculating] = useState(false);
    useFlashMessages();

    const close = () => setDialog(null);
    const openTasks = tasks.filter(task => task.status === 'open');
    const isAbsconded = employee.profile_status === 'absconded';
    const taskKinds: Record<TaskRow['kind'], string> = {
        clearance_section: t('Department clearance'), authority_report: t('Report to the authorities'), handover_note: t('Work handover note'), manual: t('Manual task'),
    };
    const calculate = () => {
        setCalculating(true);
        router.post(route('hra.settlements.calculate', exit.id), {}, { preserveScroll: true, onFinish: () => setCalculating(false) });
    };

    const anyAction = actions.can_submit_cancellation || actions.can_open_clearance || actions.can_close || (actions.can_calculate_settlement && !settlement);
    const waivedNeeded = settlement?.status !== 'posted' && actions.can_override_close;

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Exit cases'), url: route('hra.exits.index') }, { label: employee.name ?? `#${exit.id}` }]}
            pageTitle={`${t('Exit case')} - ${employee.name ?? ''}`}
            pageActions={
                <div className="flex max-w-[calc(100vw-2rem)] flex-col items-stretch gap-2 sm:flex-row sm:flex-wrap sm:justify-end">
                    {employee.profile_url && <Button size="sm" variant="outline" asChild><Link href={employee.profile_url}><ExternalLink className="me-1.5 h-4 w-4" />{t('Employee profile')}</Link></Button>}
                    {settlementUrl && <Button size="sm" variant="outline" asChild><Link href={settlementUrl}><Calculator className="me-1.5 h-4 w-4" />{t('Final settlement')}</Link></Button>}
                </div>
            }
        >
            <Head title={`${t('Exit case')} - ${employee.name ?? ''}`} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                {exit.status === 'cancelled' && <Notice tone="rose"><p className="font-medium">{t('This exit case was cancelled.')}</p>{exit.cancelled_reason && <p className="mt-1 whitespace-pre-wrap break-words">{exit.cancelled_reason}</p>}</Notice>}
                {(exit.absconded_on || isAbsconded) && (
                    <Notice tone="rose">
                        <p className="font-medium">{t('The employee is marked as absconded. Pay is frozen.')}{exit.absconded_on && <> <DateText value={exit.absconded_on} /></>}</p>
                        {exit.absconded_reason && <p className="mt-1 whitespace-pre-wrap break-words">{exit.absconded_reason}</p>}
                    </Notice>
                )}
                {exit.status === 'closed' && (
                    <Notice tone="blue">
                        <p className="font-medium">{t('This case is closed.')} {exit.final_status && <span>{finals[exit.final_status] ?? exit.final_status}</span>}</p>
                        <p className="mt-0.5 text-xs">{exit.closed_by_name}{exit.closed_at ? <> - <Stamp value={exit.closed_at} /></> : null}</p>
                        {exit.closed_note && <p className="mt-1 whitespace-pre-wrap break-words">{exit.closed_note}</p>}
                        {exit.settlement_waived_reason && <p className="mt-1 whitespace-pre-wrap break-words">{t('Settlement waived')}: {exit.settlement_waived_reason}</p>}
                        {exit.clearance_override_reason && <p className="mt-1 whitespace-pre-wrap break-words">{t('Closed with open tasks')}: {exit.clearance_override_reason}</p>}
                    </Notice>
                )}

                <section className="rounded-2xl border bg-background p-4 shadow-sm shadow-slate-200/30 sm:p-5">
                    <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                        <div className="min-w-0">
                            <p className="text-lg font-semibold">{employee.name}</p>
                            <p className="mt-0.5 text-sm text-muted-foreground">{[employee.employee_no, employee.job_title, employee.department, employee.establishment_name].filter(Boolean).join(' - ')}</p>
                        </div>
                        <div className="flex flex-wrap items-center gap-1.5">
                            <Pill tone="slate">{types[exit.exit_type] ?? exit.exit_type}</Pill>
                            <ExitStatusPill status={exit.status} />
                            <StatusBadge status={employee.profile_status} />
                        </div>
                    </div>
                    <ExitStepper status={exit.status} />
                    {anyAction && (
                        <div className="mt-4 flex flex-wrap gap-2 border-t pt-4">
                            {actions.can_submit_cancellation && <Button type="button" className="h-11" onClick={() => setDialog({ kind: 'submit_cancellation' })}><Send className="me-2 h-4 w-4" />{t('Submit cancellation request')}</Button>}
                            {actions.can_open_clearance && <Button type="button" variant="outline" className="h-11" onClick={() => setDialog({ kind: 'open_clearance' })}><ClipboardList className="me-2 h-4 w-4" />{t('Open clearance now')}</Button>}
                            {actions.can_calculate_settlement && !settlement && <Button type="button" variant="outline" className="h-11" disabled={calculating} onClick={calculate}><Calculator className="me-2 h-4 w-4" />{calculating ? t('Calculating...') : t('Calculate settlement')}</Button>}
                            {actions.can_close && <Button type="button" variant="outline" className="h-11" onClick={() => setDialog({ kind: 'close' })}><Lock className="me-2 h-4 w-4" />{t('Close case')}</Button>}
                        </div>
                    )}
                </section>

                <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_360px]">
                    <div className="min-w-0 space-y-5">
                        <Section title={t('Details')} actions={actions.can_edit ? <Button type="button" variant="ghost" size="sm" className="h-9" onClick={() => setDialog({ kind: 'edit' })}><Pencil className="me-1.5 h-4 w-4" />{t('Edit')}</Button> : undefined}>
                            <dl className="grid gap-4 sm:grid-cols-[repeat(2,minmax(0,1fr))] xl:grid-cols-[repeat(3,minmax(0,1fr))]">
                                <Info label={t('Exit type')}>{types[exit.exit_type] ?? exit.exit_type}</Info>
                                <Info label={t('Residence permit outcome')}>{exit.residence_outcome ? outcomes[exit.residence_outcome] ?? exit.residence_outcome : null}</Info>
                                <Info label={t('Request date')}><DateText value={exit.request_date} /></Info>
                                <Info label={t('Last working day')}><DateText value={exit.last_working_day} /></Info>
                                <Info label={t('Clearance opens on')}><DateText value={exit.clearance_opens_on} /></Info>
                                <Info label={t('Joining date')}><DateText value={employee.joining_date} /></Info>
                                <Info label={t('Destination')}>{exit.destination}</Info>
                                <Info label={t('Airport')}>{exit.airport ? name(exit.airport.name_en, exit.airport.name_ar) : null}</Info>
                                <Info label={t('Reason')}><span className="whitespace-pre-wrap">{exit.reason}</span></Info>
                                <Info label={t('HR notes')}><span className="whitespace-pre-wrap">{exit.hr_notes}</span></Info>
                            </dl>
                        </Section>

                        <Section title={t('Forms')}>
                            <ul className="grid gap-3 sm:grid-cols-[repeat(2,minmax(0,1fr))]">
                                {([[t('Contract cancellation form'), forms.cancellation], [t('Exit clearance form'), forms.clearance]] as Array<[string, FormRef | null]>).map(([label, ref]) => (
                                    <li key={label} className="min-w-0 rounded-xl border p-3 text-sm">
                                        <p className="text-xs font-medium text-muted-foreground">{label}</p>
                                        {ref ? (
                                            <p className="mt-1 flex flex-wrap items-center gap-2">
                                                {ref.url
                                                    ? <Link href={ref.url} className="inline-flex items-center gap-1.5 font-medium text-primary hover:underline"><FileText className="h-3.5 w-3.5" /><bdi dir="ltr">{ref.number}</bdi></Link>
                                                    : <bdi dir="ltr" className="font-medium">{ref.number}</bdi>}
                                                <Pill tone={ref.status === 'approved' ? 'emerald' : ref.status === 'rejected' || ref.status === 'cancelled' ? 'rose' : ref.status === 'draft' ? 'slate' : 'amber'}>{ref.status.replace(/_/g, ' ')}</Pill>
                                            </p>
                                        ) : <p className="mt-1 text-slate-400">-</p>}
                                    </li>
                                ))}
                            </ul>
                        </Section>

                        {openOrders.available && (
                            <Section title={t('Customers with open orders')}>
                                {openOrders.count === 0 ? <p className="text-sm text-muted-foreground">{t('No unpaid invoices were found for this employee.')}</p> : (
                                    <>
                                        <p className="mb-3 text-sm text-muted-foreground">
                                            <bdi dir="ltr">{openOrders.count}</bdi> {t('unpaid invoices')} - <bdi dir="ltr">{openOrders.customers}</bdi> {t('customers')} - {t('balance')} <Money value={openOrders.total_balance} />
                                        </p>
                                        <ul className="divide-y rounded-xl border">
                                            {openOrders.rows.map(row => (
                                                <li key={row.id} className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm">
                                                    <div className="min-w-0">
                                                        <p className="break-words font-medium">{row.customer}</p>
                                                        <p className="text-xs text-muted-foreground"><bdi dir="ltr">{row.number}</bdi>{row.due_date && <> - {t('Due date')} <DateText value={row.due_date} /></>}</p>
                                                    </div>
                                                    <div className="text-end">
                                                        <Money value={row.balance} className="font-semibold" />
                                                        {row.overdue && <OverduePill />}
                                                    </div>
                                                </li>
                                            ))}
                                        </ul>
                                        {openOrders.truncated && <p className="mt-2 text-xs text-muted-foreground">{t('Only the first 200 invoices are shown.')}</p>}
                                    </>
                                )}
                                <p className="mt-3 text-xs text-muted-foreground">{t('Invoices of this employee as salesperson (or creator) that are posted, partly paid or overdue. The sales module has no delivery status.')}</p>
                            </Section>
                        )}

                        <Section
                            title={t('Clearance tasks')}
                            actions={actions.can_add_task ? <Button type="button" variant="ghost" size="sm" className="h-9" onClick={() => setDialog({ kind: 'add_task' })}><ListPlus className="me-1.5 h-4 w-4" />{t('Add task')}</Button> : undefined}
                        >
                            {tasks.length === 0 ? <p className="text-sm text-muted-foreground">{t('There are no tasks yet. They appear when the clearance is opened.')}</p> : (
                                <>
                                    <p className="mb-3 flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                                        <span><bdi dir="ltr">{tasks.length - openTasks.length}/{tasks.length}</bdi> {t('done')}</span>
                                        {overdueTasks > 0 && <OverduePill />}
                                    </p>
                                    <ul className="divide-y rounded-xl border">
                                        {tasks.map(task => (
                                            <li key={task.id} className="flex flex-wrap items-start justify-between gap-3 p-3 text-sm">
                                                <div className="min-w-0 flex-1 space-y-1">
                                                    <p className="flex flex-wrap items-center gap-2 font-medium">
                                                        {task.status === 'done' ? <CircleCheck className="h-4 w-4 shrink-0 text-emerald-600" aria-hidden /> : task.status === 'cancelled' ? <XCircle className="h-4 w-4 shrink-0 text-slate-400" aria-hidden /> : null}
                                                        <span className="min-w-0 break-words">{t(task.title)}</span>
                                                    </p>
                                                    <p className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                                                        <span>{taskKinds[task.kind]}</span>
                                                        {task.due_date && <span>{t('Due')}: <DateText value={task.due_date} /></span>}
                                                        {task.status === 'done' && task.completed_at && <span>{task.completed_by_name} - <Stamp value={task.completed_at} /></span>}
                                                    </p>
                                                    {task.completed_note && <p className="whitespace-pre-wrap break-words rounded-lg bg-slate-50 p-2 text-xs dark:bg-white/5">{task.completed_note}</p>}
                                                    {task.status === 'open' && task.kind === 'clearance_section' && <p className="text-xs text-muted-foreground">{t('The department completes this by signing its section of the clearance form.')}</p>}
                                                    {task.status === 'open' && task.kind === 'handover_note' && <p className="text-xs text-muted-foreground">{t('Confirm the signed handover note below.')}</p>}
                                                </div>
                                                <div className="flex flex-wrap items-center gap-1.5">
                                                    {task.status === 'open' && task.overdue && <OverduePill />}
                                                    {task.status === 'open' && !task.overdue && <Pill tone="amber">{t('Open')}</Pill>}
                                                    {task.status === 'done' && <Pill tone="emerald">{t('Done')}</Pill>}
                                                    {task.status === 'cancelled' && <Pill tone="slate">{t('Cancelled')}</Pill>}
                                                    {task.status === 'open' && actions.can_complete_tasks && (task.kind === 'authority_report' || task.kind === 'manual') && (
                                                        <Button type="button" size="sm" variant="outline" className="h-10" onClick={() => setDialog({ kind: 'complete_task', task })}><Check className="me-1.5 h-4 w-4" />{t('Mark done')}</Button>
                                                    )}
                                                </div>
                                            </li>
                                        ))}
                                    </ul>
                                </>
                            )}
                        </Section>

                        <Section
                            title={t('Work handover note')}
                            actions={actions.can_confirm_handover ? <Button type="button" variant="ghost" size="sm" className="h-9" onClick={() => setDialog({ kind: 'handover' })}><FileSignature className="me-1.5 h-4 w-4" />{exit.handover.signed_at ? t('Update') : t('Confirm signed note')}</Button> : undefined}
                        >
                            {exit.handover.signed_at ? (
                                <div className="space-y-2 text-sm">
                                    <p className="flex flex-wrap items-center gap-2"><Pill tone="emerald">{t('Confirmed')}</Pill><span className="text-xs text-muted-foreground">{exit.handover.signed_by_name} - <Stamp value={exit.handover.signed_at} /></span></p>
                                    {exit.handover.text && <p className="whitespace-pre-wrap break-words rounded-lg bg-slate-50 p-2.5 dark:bg-white/5">{exit.handover.text}</p>}
                                    {exit.handover.has_file && (
                                        actions.can_download_handover
                                            ? <Button variant="outline" size="sm" className="h-10" asChild><a href={route('hra.exits.handover.file', exit.id)}><Download className="me-1.5 h-4 w-4" />{exit.handover.file_name ?? t('Download')}</a></Button>
                                            : <p className="text-xs text-muted-foreground">{t('A scan is attached. Only HR with access to sensitive data can open it.')}</p>
                                    )}
                                </div>
                            ) : <p className="text-sm text-muted-foreground">{t('The signed work handover note has not been confirmed yet.')}</p>}
                        </Section>
                    </div>

                    <aside className="min-w-0 space-y-5">
                        {permissions.view_settlements && (
                            <Section title={t('Final settlement')}>
                                {settlement ? (
                                    <div className="space-y-3">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <bdi dir="ltr" className="font-medium">{settlement.number}</bdi>
                                            <SettlementStatusPill status={settlement.status} />
                                        </div>
                                        <div>
                                            <p className="text-xs text-muted-foreground">{t('Net amount')}</p>
                                            <p className={`text-2xl font-semibold tabular-nums ${settlement.employee_owes ? 'text-rose-700 dark:text-rose-300' : ''}`}><Money value={settlement.net_amount} /></p>
                                            {settlement.employee_owes && <p className="text-xs font-medium text-rose-700 dark:text-rose-300">{t('The employee owes the company this amount.')}</p>}
                                            {settlement.masked && <p className="mt-1 text-xs text-muted-foreground">{t('Amounts are hidden for your role.')}</p>}
                                        </div>
                                        {settlementUrl && <Button className="h-11 w-full" asChild><Link href={settlementUrl}>{t('Open the settlement')}</Link></Button>}
                                    </div>
                                ) : (
                                    <div className="space-y-3">
                                        <p className="text-sm text-muted-foreground">{t('The settlement has not been calculated yet. It can be calculated once the clearance is open.')}</p>
                                        {actions.can_calculate_settlement && <Button type="button" className="h-11 w-full" disabled={calculating} onClick={calculate}><Calculator className="me-2 h-4 w-4" />{calculating ? t('Calculating...') : t('Calculate settlement')}</Button>}
                                    </div>
                                )}
                            </Section>
                        )}

                        {(actions.can_mark_absconded || actions.can_found) && (
                            <Section title={t('Absconded')}>
                                <p className="mb-3 text-sm text-muted-foreground">{actions.can_found ? t('Pay is frozen. If the employee comes back, mark the employee as found.') : t('If the employee stopped coming to work without notice, mark the employee as absconded. Pay is frozen and the authority report task is created.')}</p>
                                <div className="flex flex-wrap gap-2">
                                    {actions.can_mark_absconded && <Button type="button" variant="outline" className="h-11 text-destructive hover:text-destructive" onClick={() => setDialog({ kind: 'absconded' })}><UserX className="me-2 h-4 w-4" />{t('Mark as absconded')}</Button>}
                                    {actions.can_found && <Button type="button" variant="outline" className="h-11" onClick={() => setDialog({ kind: 'found' })}><Search className="me-2 h-4 w-4" />{t('Mark as found')}</Button>}
                                </div>
                            </Section>
                        )}

                        <Section title={t('Timeline')}>
                            {timeline.length === 0 ? <p className="text-sm text-muted-foreground">{t('No events yet.')}</p> : (
                                <ol className="relative max-h-[28rem] space-y-4 overflow-y-auto border-s ps-4">
                                    {timeline.map(event => (
                                        <li key={event.id} className="relative text-sm">
                                            <span className="absolute -start-[21px] top-1.5 h-2.5 w-2.5 rounded-full border-2 border-background bg-primary" aria-hidden />
                                            <p className="font-medium">{eventLabel(event.action)}</p>
                                            {event.note && <p className="break-words text-xs text-muted-foreground">{event.note}</p>}
                                            <p className="text-xs text-muted-foreground">{event.actor_name ?? t('System')} - <Stamp value={event.created_at} /></p>
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </Section>

                        {actions.can_cancel && (
                            <Button type="button" variant="outline" className="h-11 w-full text-destructive hover:text-destructive" onClick={() => setDialog({ kind: 'cancel' })}><LogOut className="me-2 h-4 w-4" />{t('Cancel this case')}</Button>
                        )}
                    </aside>
                </div>
            </div>

            {dialog?.kind === 'edit' && (
                <ActionDialog
                    title={t('Edit exit case')} url={route('hra.exits.update', exit.id)} method="put" wide submitLabel={t('Save')} onClose={close}
                    initial={{
                        exit_type: exit.exit_type, residence_outcome: exit.residence_outcome ?? '', request_date: exit.request_date ?? '', last_working_day: exit.last_working_day ?? '',
                        reason: exit.reason ?? '', destination: exit.destination ?? '', airport_id: exit.airport ? String(exit.airport.id) : '', hr_notes: exit.hr_notes ?? '',
                    }}
                    transform={d => ({ ...d, residence_outcome: d.residence_outcome || null, airport_id: d.airport_id || null })}
                    canSubmit={d => Boolean(d.exit_type && d.last_working_day)}
                >
                    {f => (
                        <div className="grid gap-4 sm:grid-cols-[repeat(2,minmax(0,1fr))]">
                            <Field label={t('Exit type')} required error={f.errors.exit_type}>
                                <select className={`${selectClass} h-11`} value={f.data.exit_type} onChange={e => f.setData('exit_type', e.target.value)}>
                                    {Object.entries(types).map(([v, label]) => <option key={v} value={v}>{label}</option>)}
                                </select>
                            </Field>
                            <Field label={t('Residence permit outcome')} error={f.errors.residence_outcome}>
                                <select className={`${selectClass} h-11`} value={f.data.residence_outcome} onChange={e => f.setData('residence_outcome', e.target.value)}>
                                    <option value="">{t('Not decided yet')}</option>
                                    {Object.entries(outcomes).map(([v, label]) => <option key={v} value={v}>{label}</option>)}
                                </select>
                            </Field>
                            <Field label={t('Request date')} error={f.errors.request_date}>
                                <Input type="date" className="h-11" value={f.data.request_date} onChange={e => f.setData('request_date', e.target.value)} />
                            </Field>
                            <Field label={t('Last working day')} required error={f.errors.last_working_day}>
                                <Input type="date" className="h-11" value={f.data.last_working_day} onChange={e => f.setData('last_working_day', e.target.value)} required />
                            </Field>
                            <Field label={t('Destination')} error={f.errors.destination}>
                                <Input className="h-11" maxLength={190} value={f.data.destination} onChange={e => f.setData('destination', e.target.value)} />
                            </Field>
                            <Field label={t('Airport')} error={f.errors.airport_id}>
                                <select className={`${selectClass} h-11`} value={f.data.airport_id} onChange={e => f.setData('airport_id', e.target.value)}>
                                    <option value="">{t('Select an airport')}</option>
                                    {options.airports.map(a => <option key={a.id} value={a.id}>{name(a.name_en, a.name_ar)}</option>)}
                                </select>
                            </Field>
                            <Field label={t('Reason')} error={f.errors.reason} className="sm:col-span-2">
                                <Textarea rows={3} maxLength={2000} value={f.data.reason} onChange={e => f.setData('reason', e.target.value)} />
                            </Field>
                            <Field label={t('HR notes')} error={f.errors.hr_notes} className="sm:col-span-2">
                                <Textarea rows={2} maxLength={2000} value={f.data.hr_notes} onChange={e => f.setData('hr_notes', e.target.value)} />
                            </Field>
                        </div>
                    )}
                </ActionDialog>
            )}

            {dialog?.kind === 'submit_cancellation' && (
                <ActionDialog
                    title={t('Submit the cancellation request')}
                    description={t('HR submits on behalf of the employee. The chain starts with the department head. Your signature is attached.')}
                    url={route('hra.exits.submit-cancellation', exit.id)} submitLabel={t('Sign and submit')} onClose={close}
                    initial={{ sig: initialSignature(hasStored) }}
                    transform={d => signaturePayload(d.sig as SignatureValue)}
                    canSubmit={d => signatureReady(d.sig as SignatureValue)}
                >
                    {f => (
                        <>
                            {!exit.residence_outcome && <Notice>{t('The residence permit outcome is not set. It is required to submit.')}</Notice>}
                            <Field label={t('Your signature')} required error={f.errors.signature_data ?? f.errors.use_stored_signature}>
                                <SignaturePad value={f.data.sig} onChange={v => f.setData('sig', v)} hasStored={hasStored} />
                            </Field>
                        </>
                    )}
                </ActionDialog>
            )}

            {dialog?.kind === 'open_clearance' && (
                <ActionDialog
                    title={t('Open the clearance now')}
                    description={t('The exit clearance form and the department tasks are created now instead of waiting for the automatic date.')}
                    url={route('hra.exits.open-clearance', exit.id)} submitLabel={t('Open clearance')} onClose={close}
                    initial={{ submit: false, sig: initialSignature(hasStored) }}
                    transform={d => ({ submit: d.submit ? 1 : 0, ...(d.submit ? signaturePayload(d.sig as SignatureValue) : {}) })}
                    canSubmit={d => !d.submit || signatureReady(d.sig as SignatureValue)}
                >
                    {f => (
                        <>
                            <label className="flex min-h-11 items-start gap-3 text-sm">
                                <input type="checkbox" className="mt-1 h-5 w-5 rounded border" checked={Boolean(f.data.submit)} onChange={e => f.setData('submit', e.target.checked)} />
                                <span>{t('Also submit the clearance form now, with my signature')}</span>
                            </label>
                            {f.data.submit && (
                                <Field label={t('Your signature')} required error={f.errors.signature_data ?? f.errors.use_stored_signature}>
                                    <SignaturePad value={f.data.sig} onChange={v => f.setData('sig', v)} hasStored={hasStored} />
                                </Field>
                            )}
                        </>
                    )}
                </ActionDialog>
            )}

            {dialog?.kind === 'absconded' && <AbscondedDialog employeeId={employee.id} onClose={close} />}

            {dialog?.kind === 'found' && (
                <ActionDialog
                    title={t('Mark as found')} description={t('The previous status is restored and the absconded case is cancelled.')}
                    url={route('hra.exits.found', exit.id)} submitLabel={t('Mark as found')} onClose={close}
                    initial={{ reason: '' }} canSubmit={d => String(d.reason).trim() !== ''}
                >
                    {f => (
                        <Field label={t('Reason')} required error={f.errors.reason}>
                            <Textarea rows={3} maxLength={2000} value={f.data.reason} onChange={e => f.setData('reason', e.target.value)} required />
                        </Field>
                    )}
                </ActionDialog>
            )}

            {dialog?.kind === 'close' && (
                <ActionDialog
                    title={t('Close the case')}
                    description={t('Closing sets the employee status, closes the passport custody and disables sign-in. Employees are never deleted.')}
                    url={route('hra.exits.close', exit.id)} submitLabel={t('Close case')} onClose={close} wide
                    initial={{ final_status: options.default_final_status, note: '', settlement_waived_reason: '', clearance_override_reason: '' }}
                    transform={d => Object.fromEntries(Object.entries(d).filter(([, v]) => String(v).trim() !== ''))}
                    canSubmit={d => (!waivedNeeded || String(d.settlement_waived_reason).trim() !== '') && (openTasks.length === 0 || !actions.can_override_close || String(d.clearance_override_reason).trim() !== '')}
                >
                    {f => (
                        <>
                            <Field label={t('Final status')} error={f.errors.final_status}>
                                <select className={`${selectClass} h-11`} value={f.data.final_status} onChange={e => f.setData('final_status', e.target.value)}>
                                    {options.final_statuses.map(v => <option key={v} value={v}>{finals[v] ?? v}</option>)}
                                </select>
                            </Field>
                            {openTasks.length > 0 && actions.can_override_close && (
                                <Field label={t('Reason for closing with open tasks')} required error={f.errors.clearance_override_reason} hint={t(':n tasks are still open.').replace(':n', String(openTasks.length))}>
                                    <Textarea rows={2} maxLength={2000} value={f.data.clearance_override_reason} onChange={e => f.setData('clearance_override_reason', e.target.value)} required />
                                </Field>
                            )}
                            {waivedNeeded && (
                                <Field label={t('Reason for closing without a posted settlement')} required error={f.errors.settlement_waived_reason} hint={t('The settlement is not posted. Explain why it is not needed.')}>
                                    <Textarea rows={2} maxLength={2000} value={f.data.settlement_waived_reason} onChange={e => f.setData('settlement_waived_reason', e.target.value)} required />
                                </Field>
                            )}
                            {!actions.can_override_close && (f.errors.settlement_waived_reason || f.errors.clearance_override_reason) && (
                                <p className="text-sm text-rose-600 dark:text-rose-400">{f.errors.settlement_waived_reason || f.errors.clearance_override_reason}</p>
                            )}
                            <Field label={t('Note')} error={f.errors.note}>
                                <Textarea rows={2} maxLength={2000} value={f.data.note} onChange={e => f.setData('note', e.target.value)} />
                            </Field>
                        </>
                    )}
                </ActionDialog>
            )}

            {dialog?.kind === 'cancel' && (
                <ActionDialog
                    title={t('Cancel this case')}
                    description={t('The exit is stopped. Forms in progress are cancelled and an unposted settlement is voided. This cannot be undone.')}
                    url={route('hra.exits.cancel', exit.id)} submitLabel={t('Cancel this case')} destructive onClose={close}
                    initial={{ reason: '' }} canSubmit={d => String(d.reason).trim() !== ''}
                >
                    {f => (
                        <Field label={t('Reason')} required error={f.errors.reason}>
                            <Textarea rows={3} maxLength={2000} value={f.data.reason} onChange={e => f.setData('reason', e.target.value)} required />
                        </Field>
                    )}
                </ActionDialog>
            )}

            {dialog?.kind === 'add_task' && (
                <ActionDialog
                    title={t('Add a task')} url={route('hra.exits.tasks.store', exit.id)} submitLabel={t('Add task')} onClose={close}
                    initial={{ title: '', due_date: '' }}
                    transform={d => ({ title: d.title, due_date: d.due_date || null })}
                    canSubmit={d => String(d.title).trim() !== ''}
                >
                    {f => (
                        <>
                            <Field label={t('Task')} required error={f.errors.title}>
                                <Input className="h-11" maxLength={190} value={f.data.title} onChange={e => f.setData('title', e.target.value)} required />
                            </Field>
                            <Field label={t('Due date')} error={f.errors.due_date}>
                                <Input type="date" className="h-11" value={f.data.due_date} onChange={e => f.setData('due_date', e.target.value)} />
                            </Field>
                        </>
                    )}
                </ActionDialog>
            )}

            {dialog?.kind === 'complete_task' && (
                <ActionDialog
                    title={t('Mark the task as done')} description={t(dialog.task.title)}
                    url={route('hra.exits.tasks.complete', { case: exit.id, task: dialog.task.id })} submitLabel={t('Mark done')} onClose={close}
                    initial={{ note: '' }}
                    transform={d => ({ note: String(d.note).trim() || null })}
                    canSubmit={d => dialog.task.kind !== 'authority_report' || String(d.note).trim() !== ''}
                >
                    {f => (
                        <Field label={t('Note')} required={dialog.task.kind === 'authority_report'} error={f.errors.note} hint={dialog.task.kind === 'authority_report' ? t('Write the report number or who received it.') : undefined}>
                            <Textarea rows={3} maxLength={2000} value={f.data.note} onChange={e => f.setData('note', e.target.value)} />
                        </Field>
                    )}
                </ActionDialog>
            )}

            {dialog?.kind === 'handover' && (
                <ActionDialog
                    title={t('Confirm the work handover note')}
                    description={t('Write who signed it and where the paper is kept. You can attach a scan.')}
                    url={route('hra.exits.handover', exit.id)} submitLabel={t('Confirm')} forceFormData onClose={close}
                    initial={{ note: exit.handover.text ?? '', file: null }}
                    transform={d => ({ note: d.note, ...(d.file ? { file: d.file } : {}) })}
                    canSubmit={d => String(d.note).trim() !== '' && (!d.file || (d.file as File).size <= MAX_FILE)}
                >
                    {f => (
                        <>
                            <Field label={t('Note')} required error={f.errors.note}>
                                <Textarea rows={3} maxLength={2000} value={f.data.note} onChange={e => f.setData('note', e.target.value)} required />
                            </Field>
                            <Field
                                label={t('Scan of the signed note')}
                                error={f.data.file && (f.data.file as File).size > MAX_FILE ? t('The file is larger than 5 MB.') : f.errors.file}
                                hint={t('PDF or image, 5 MB at most.')}
                            >
                                <Input type="file" className="h-11" accept=".pdf,.jpg,.jpeg,.png" onChange={e => f.setData('file', e.target.files?.[0] ?? null)} />
                            </Field>
                        </>
                    )}
                </ActionDialog>
            )}
        </AuthenticatedLayout>
    );
}
