import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowLeft, Calculator, Check, CornerUpLeft, FileDown, History, Landmark, Pencil, Plus, Printer, Send, Trash2, X } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Pill } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Field, selectClass, useLocalName } from '../../Components/hra-kit';
import DateText from '../../Components/DateText';
import { Info, Notice, Section } from '../../Components/leave-kit';
import { Person, Stamp, StepStatusPill, TimelineDialog } from '../../Components/approval-kit';
import { Money } from '../../Components/loan-kit';
import { ActionDialog, SettlementStatusPill, useExitTypeLabels } from '../../Components/exit-kit';
import { NetAmount, SettlementLine, SettlementView, kindDirection, sumLines, useLineKindLabels } from '../../Components/settlement-kit';

interface TimelineStepLite {
    id: number; position: number; name_en: string; name_ar: string | null; kind: string; status: string; assignees: Person[]; acted_by: Person | null;
    on_behalf_of: Person | null; acted_at: string | null; comment: string | null; is_fallback: boolean; overdue: boolean;
}

interface TimelineLite {
    request: { id: number; status: string; round: number };
    rounds: Array<{ round: number; steps: TimelineStepLite[] }>;
    actions: Array<{ id: number; round: number; action: string; comment: string | null; actor: Person | null; created_at: string }>;
}

interface Props {
    settlement: SettlementView;
    case: { id: number; status: string; exit_type: string; last_working_day: string | null; url: string };
    employee: { id: number; employee_no: string | null; name: string | null; job_title: string | null; department: string | null; joining_date: string | null };
    approval: TimelineLite | null;
    viewer: {
        can_manage: boolean; can_override_eos: boolean; can_override_close: boolean; can_submit: boolean; can_post: boolean; can_approve: boolean;
        actionable_steps: Array<{ id: number; name_en: string; name_ar: string | null; kind: string }>; can_print: boolean; can_download: boolean;
    };
    options: { manual_kinds: string[] };
    urls: { print: string; pdf: string };
    [key: string]: unknown;
}

type Dialog =
    | null
    | { kind: 'add'; preset?: { kind: string; label: string } }
    | { kind: 'edit'; line: SettlementLine }
    | { kind: 'eos' }
    | { kind: 'submit_early' }
    | { kind: 'act'; action: 'approve' | 'reject' | 'return'; step: { id: number; name_en: string; name_ar: string | null } };

type Confirm = null | { kind: 'submit' } | { kind: 'post' } | { kind: 'recalculate' } | { kind: 'remove'; line: SettlementLine };

export default function Show() {
    const { t } = useTranslation();
    const { settlement, case: exit, employee, approval, viewer, options, urls } = usePage<Props>().props;
    const name = useLocalName();
    const types = useExitTypeLabels();
    const kinds = useLineKindLabels();
    const [dialog, setDialog] = useState<Dialog>(null);
    const [confirm, setConfirm] = useState<Confirm>(null);
    const [timelineOpen, setTimelineOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const [submitError, setSubmitError] = useState<string | null>(null);
    useFlashMessages();

    const masked = settlement.masked;
    const payments = settlement.lines.filter(l => l.direction === 'payment');
    const deductions = settlement.lines.filter(l => l.direction === 'deduction');
    const paymentTotal = sumLines(settlement.lines, 'payment');
    const deductionTotal = sumLines(settlement.lines, 'deduction');
    const latestRound = approval ? [...approval.rounds].sort((a, b) => b.round - a.round)[0] : null;
    const lastReturn = approval ? [...approval.actions].reverse().find(a => a.action === 'return') : null;
    const sid = settlement.id;
    const closeDialog = () => setDialog(null);

    const post = (routeName: string, params: number, then?: () => void) => {
        setBusy(true);
        setSubmitError(null);
        router.post(route(routeName, params), {}, { preserveScroll: true, onSuccess: then, onError: errs => setSubmitError(Object.values(errs)[0] ?? null), onFinish: () => { setBusy(false); setConfirm(null); } });
    };
    const runConfirm = () => {
        if (!confirm) return;
        if (confirm.kind === 'submit') post('hra.settlements.submit', sid);
        else if (confirm.kind === 'post') post('hra.settlements.post', sid);
        else if (confirm.kind === 'recalculate') post('hra.settlements.calculate', exit.id);
        else {
            setBusy(true);
            router.delete(route('hra.settlements.lines.destroy', { settlement: sid, line: confirm.line.id }), { preserveScroll: true, onFinish: () => { setBusy(false); setConfirm(null); } });
        }
    };

    const lineDetails = (line: SettlementLine) => {
        const parts: React.ReactNode[] = [];
        if (!line.post_to_payroll) parts.push(<span key="info">{t('Information only. Payroll pays the salary.')}</span>);
        if (line.kind === 'leave' && settlement.leave_balance_days !== null) parts.push(<span key="leave">{t(':n days of unused leave').replace(':n', String(settlement.leave_balance_days))}</span>);
        if (line.kind === 'eos') {
            if (settlement.years_of_service !== null) parts.push(<span key="years">{t(':n years of service').replace(':n', String(settlement.years_of_service))}</span>);
            if (settlement.notes.eos_days_per_year !== null) parts.push(<span key="rule">{t(':n days of basic salary for each year').replace(':n', String(settlement.notes.eos_days_per_year))}</span>);
            if (settlement.eos_is_overridden) parts.push(<span key="ovr" className="font-medium text-amber-700 dark:text-amber-300">{t('Overridden')}{settlement.eos_override_reason ? `: ${settlement.eos_override_reason}` : ''}</span>);
        }
        if (line.notes) parts.push(<span key="notes" className="whitespace-pre-wrap break-words">{line.notes}</span>);
        return parts.length === 0 ? null : <div className="space-y-0.5 text-xs text-muted-foreground">{parts.map((p, i) => <p key={i}>{p}</p>)}</div>;
    };

    const lineTable = (title: string, lines: SettlementLine[], total: number | null, tone: 'emerald' | 'rose') => {
        const defaultKind = tone === 'emerald' ? 'addition' : 'deduction';
        return (
        <Section title={title} actions={viewer.can_manage ? <Button type="button" variant="ghost" size="sm" className="h-9" onClick={() => setDialog({ kind: 'add', preset: { kind: defaultKind, label: '' } })}><Plus className="me-1.5 h-4 w-4" />{t('Add line')}</Button> : undefined}>
            {lines.length === 0 ? <p className="text-sm text-muted-foreground">{t('No lines.')}</p> : (
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[520px] text-sm">
                        <thead>
                            <tr className="border-b text-xs text-muted-foreground">
                                <th className="py-2 text-start font-medium">{t('Item')}</th>
                                <th className="py-2 text-end font-medium">{t('Amount')}</th>
                                {viewer.can_manage || viewer.can_override_eos ? <th className="py-2 text-end font-medium"><span className="sr-only">{t('Actions')}</span></th> : null}
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {lines.map(line => (
                                <tr key={line.id} className="align-top">
                                    <td className="py-2.5 pe-3">
                                        <p className="break-words font-medium">{line.is_manual ? line.label : t(line.label)}</p>
                                        <p className="text-xs text-muted-foreground">{kinds[line.kind] ?? line.kind}</p>
                                        {lineDetails(line)}
                                    </td>
                                    <td className={`py-2.5 text-end font-medium ${line.post_to_payroll ? '' : 'text-muted-foreground'}`}><Money value={line.amount} /></td>
                                    {viewer.can_manage || viewer.can_override_eos ? (
                                        <td className="py-2.5 ps-2 text-end">
                                            <div className="flex justify-end gap-1">
                                                {line.kind === 'eos' && viewer.can_override_eos && <Button type="button" size="sm" variant="ghost" className="h-9" onClick={() => setDialog({ kind: 'eos' })}><Landmark className="me-1 h-3.5 w-3.5" />{t('Override')}</Button>}
                                                {line.is_manual && viewer.can_manage && (
                                                    <>
                                                        <Button type="button" size="icon" variant="ghost" className="h-9 w-9" title={t('Edit')} aria-label={t('Edit')} onClick={() => setDialog({ kind: 'edit', line })}><Pencil className="h-4 w-4" /></Button>
                                                        <Button type="button" size="icon" variant="ghost" className="h-9 w-9 text-destructive hover:text-destructive" title={t('Remove')} aria-label={t('Remove')} onClick={() => setConfirm({ kind: 'remove', line })}><Trash2 className="h-4 w-4" /></Button>
                                                    </>
                                                )}
                                            </div>
                                        </td>
                                    ) : null}
                                </tr>
                            ))}
                        </tbody>
                        <tfoot>
                            <tr className="border-t-2">
                                <td className="py-2.5 font-semibold">{tone === 'emerald' ? t('Total payments') : t('Total deductions')}</td>
                                <td className="py-2.5 text-end font-semibold"><Money value={total} /></td>
                                {viewer.can_manage || viewer.can_override_eos ? <td /> : null}
                            </tr>
                        </tfoot>
                    </table>
                </div>
            )}
        </Section>
        );
    };

    const actOnStep = (action: 'approve' | 'reject' | 'return', step: { id: number; name_en: string; name_ar: string | null }) => setDialog({ kind: 'act', action, step });
    const hasActions = viewer.can_manage || viewer.can_submit || viewer.can_post || viewer.can_approve;
    const editable = settlement.status === 'draft' || settlement.status === 'calculated';

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Exit cases'), url: route('hra.exits.index') }, { label: employee.name ?? '', url: exit.url }, { label: settlement.number }]}
            pageTitle={`${t('Final settlement')} ${settlement.number}`}
            pageActions={
                <div className="flex max-w-[calc(100vw-2rem)] flex-col items-stretch gap-2 sm:flex-row sm:flex-wrap sm:justify-end">
                    <Button size="sm" variant="outline" asChild><Link href={exit.url}><ArrowLeft className="me-1.5 h-4 w-4 rtl:rotate-180" />{t('Exit case')}</Link></Button>
                    {viewer.can_print && <Button size="sm" variant="outline" asChild><Link href={urls.print}><Printer className="me-1.5 h-4 w-4" />{t('Print')}</Link></Button>}
                    {viewer.can_download && <Button size="sm" variant="outline" asChild><a href={urls.pdf}><FileDown className="me-1.5 h-4 w-4" />{t('Download PDF')}</a></Button>}
                </div>
            }
        >
            <Head title={`${t('Final settlement')} ${settlement.number}`} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                {settlement.status === 'void' && <Notice tone="rose">{t('This settlement was voided. Calculate again from the exit case.')}</Notice>}
                {settlement.status === 'calculated' && approval && lastReturn && (
                    <Notice tone="blue"><p className="font-medium">{t('The settlement was returned for changes.')}</p>{lastReturn.comment && <p className="mt-1 whitespace-pre-wrap break-words">{lastReturn.comment}</p>}</Notice>
                )}
                {masked && <Notice tone="blue">{t('Amounts are hidden for your role. You can see the structure of the settlement but not the figures.')}</Notice>}
                {settlement.notes.leave_clamped && <Notice>{t('The leave balance is negative. It is counted as zero in the payout.')}</Notice>}
                {settlement.notes.eos_eligible === false && <Notice>{t('The employee is not eligible for an end-of-service payment under the current rule.')}</Notice>}
                {settlement.unpriced_items.length > 0 && editable && (
                    <Notice>
                        <p className="font-medium">{t('HR must type a charge for these clearance items. They have no value yet.')}</p>
                        <ul className="mt-2 space-y-1.5">
                            {settlement.unpriced_items.map((item, i) => (
                                <li key={i} className="flex flex-wrap items-center justify-between gap-2">
                                    <span className="min-w-0 break-words">{item.label} <Pill tone={item.status === 'missing' ? 'rose' : 'amber'}>{item.status === 'missing' ? t('Missing') : t('Damaged')}</Pill></span>
                                    {viewer.can_manage && <Button type="button" size="sm" variant="outline" className="h-9" onClick={() => setDialog({ kind: 'add', preset: { kind: 'charge', label: item.label } })}>{t('Add a charge')}</Button>}
                                </li>
                            ))}
                        </ul>
                    </Notice>
                )}

                <section className="rounded-2xl border bg-background p-4 shadow-sm shadow-slate-200/30 sm:p-5">
                    <div className="grid gap-5 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                        <div className="min-w-0 space-y-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <bdi dir="ltr" className="text-lg font-semibold">{settlement.number}</bdi>
                                <SettlementStatusPill status={settlement.status} />
                            </div>
                            <p className="text-sm"><span className="font-medium">{employee.name}</span><span className="text-muted-foreground">{[employee.employee_no, employee.job_title, employee.department].filter(Boolean).length ? ` - ${[employee.employee_no, employee.job_title, employee.department].filter(Boolean).join(' - ')}` : ''}</span></p>
                            <dl className="grid grid-cols-[repeat(2,minmax(0,1fr))] gap-3">
                                <Info label={t('Exit type')}>{types[exit.exit_type] ?? exit.exit_type}</Info>
                                <Info label={t('Last working day')}><DateText value={exit.last_working_day} /></Info>
                                <Info label={t('Calculated as of')}><DateText value={settlement.as_of_date} /></Info>
                                <Info label={t('Joining date')}><DateText value={employee.joining_date} /></Info>
                            </dl>
                        </div>
                        <div className="min-w-0 rounded-xl border bg-slate-50/60 p-4 dark:bg-white/5">
                            <p className="text-xs font-medium text-muted-foreground">{t('Net settlement')}</p>
                            <NetAmount value={settlement.net_amount} owes={settlement.employee_owes} className="mt-1" />
                            {masked && <p className="mt-1 text-xs text-muted-foreground">{t('Hidden')}</p>}
                        </div>
                    </div>

                    {submitError && <div className="mt-4"><Notice tone="rose">{submitError}</Notice></div>}

                    {hasActions && (
                        <div className="mt-4 flex flex-wrap gap-2 border-t pt-4">
                            {viewer.can_manage && <Button type="button" variant="outline" className="h-11" disabled={busy} onClick={() => setConfirm({ kind: 'recalculate' })}><Calculator className="me-2 h-4 w-4" />{t('Recalculate')}</Button>}
                            {viewer.can_submit && <Button type="button" className="h-11" disabled={busy} onClick={() => (exit.status !== 'settlement' && viewer.can_override_close ? setDialog({ kind: 'submit_early' }) : setConfirm({ kind: 'submit' }))}><Send className="me-2 h-4 w-4" />{t('Submit for approval')}</Button>}
                            {viewer.can_post && <Button type="button" className="h-11" disabled={busy} onClick={() => setConfirm({ kind: 'post' })}><Check className="me-2 h-4 w-4" />{t('Post settlement')}</Button>}
                            {viewer.can_approve && viewer.actionable_steps.map(step => (
                                <div key={step.id} className="flex w-full flex-wrap items-center gap-2 sm:w-auto">
                                    <span className="text-sm font-medium">{t('Your step')}: {name(step.name_en, step.name_ar)}</span>
                                    <Button type="button" className="h-11" disabled={busy} onClick={() => actOnStep('approve', step)}><Check className="me-2 h-4 w-4" />{t('Approve')}</Button>
                                    <Button type="button" variant="outline" className="h-11" disabled={busy} onClick={() => actOnStep('return', step)}><CornerUpLeft className="me-2 h-4 w-4 rtl:rotate-180" />{t('Return')}</Button>
                                    <Button type="button" variant="outline" className="h-11 text-destructive hover:text-destructive" disabled={busy} onClick={() => actOnStep('reject', step)}><X className="me-2 h-4 w-4" />{t('Reject')}</Button>
                                </div>
                            ))}
                        </div>
                    )}
                </section>

                <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_360px]">
                    <div className="min-w-0 space-y-5">
                        {lineTable(t('Payments'), payments, paymentTotal, 'emerald')}
                        {lineTable(t('Deductions'), deductions, deductionTotal, 'rose')}
                        <section className="rounded-2xl border bg-background p-4 shadow-sm shadow-slate-200/30 sm:p-5">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <p className="text-base font-semibold">{t('Net settlement')}</p>
                                <NetAmount value={settlement.net_amount} owes={settlement.employee_owes} className="text-end" />
                            </div>
                            <p className="mt-2 text-xs text-muted-foreground">{t('Net = unused leave + end of service + ticket + additions - loan recovery - charges - other deductions. The salary line is information: payroll pays it.')}</p>
                        </section>
                    </div>

                    <aside className="min-w-0 space-y-5">
                        <Section
                            title={t('Approval progress')}
                            actions={approval ? <Button type="button" variant="ghost" size="sm" className="h-9" onClick={() => setTimelineOpen(true)}><History className="me-1.5 h-4 w-4" />{t('Timeline')}</Button> : undefined}
                        >
                            {!latestRound && <p className="text-sm text-muted-foreground">{t('The settlement has not been submitted yet.')}</p>}
                            {latestRound && (
                                <ol className="space-y-2.5">
                                    {latestRound.steps.map(step => (
                                        <li key={step.id} className="min-w-0 space-y-1 rounded-xl border p-2.5 text-sm">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <p className="min-w-0 break-words font-medium">{name(step.name_en, step.name_ar)}</p>
                                                <StepStatusPill status={step.status} />
                                            </div>
                                            {step.status === 'pending' && step.assignees.length > 0 && <p className="text-xs text-muted-foreground">{t('Assigned to')}: {step.assignees.map(a => a.name ?? '-').join(', ')}</p>}
                                            {step.acted_by && <p className="text-xs text-muted-foreground">{step.acted_by.name}{step.on_behalf_of ? ` (${t('on behalf of')} ${step.on_behalf_of.name ?? '-'})` : ''} - <Stamp value={step.acted_at} /></p>}
                                            {step.comment && <p className="whitespace-pre-wrap break-words rounded-lg bg-slate-50 p-2 text-xs dark:bg-white/5">{step.comment}</p>}
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </Section>

                        <Section title={t('Calculation basis')}>
                            <dl className="space-y-1.5 text-sm">
                                <div className="flex justify-between gap-2"><dt className="text-muted-foreground">{t('Basic salary')}</dt><dd className="font-medium"><Money value={settlement.basic_salary} /></dd></div>
                                <div className="flex justify-between gap-2"><dt className="text-muted-foreground">{t('Years of service')}</dt><dd className="font-medium"><bdi dir="ltr">{settlement.years_of_service ?? '-'}</bdi></dd></div>
                                <div className="flex justify-between gap-2"><dt className="text-muted-foreground">{t('Unused leave days')}</dt><dd className="font-medium"><bdi dir="ltr">{settlement.leave_balance_days ?? '-'}</bdi></dd></div>
                                <div className="flex justify-between gap-2"><dt className="text-muted-foreground">{t('Unpaid days')}</dt><dd className="font-medium"><bdi dir="ltr">{settlement.unpaid_days ?? '-'}</bdi></dd></div>
                                <div className="flex justify-between gap-2"><dt className="text-muted-foreground">{t('Calculated')}</dt><dd className="font-medium"><Stamp value={settlement.calculated_at} /></dd></div>
                                <div className="flex justify-between gap-2"><dt className="text-muted-foreground">{t('Submitted')}</dt><dd className="font-medium"><Stamp value={settlement.submitted_at} /></dd></div>
                                <div className="flex justify-between gap-2"><dt className="text-muted-foreground">{t('Approved')}</dt><dd className="font-medium"><Stamp value={settlement.approved_at} /></dd></div>
                                <div className="flex justify-between gap-2"><dt className="text-muted-foreground">{t('Posted')}</dt><dd className="font-medium"><Stamp value={settlement.posted_at} /></dd></div>
                            </dl>
                        </Section>
                    </aside>
                </div>
            </div>

            {dialog?.kind === 'add' && (
                <ActionDialog
                    key="add" title={t('Add a line')} url={route('hra.settlements.lines.store', sid)} submitLabel={t('Add line')} onClose={closeDialog}
                    initial={{ kind: dialog.preset?.kind ?? options.manual_kinds[0] ?? 'addition', label: dialog.preset?.label ?? '', amount: '', notes: '' }}
                    transform={d => ({ kind: d.kind, label: d.label, amount: d.amount, notes: String(d.notes).trim() || null })}
                    canSubmit={d => String(d.label).trim() !== '' && Number(d.amount) > 0}
                >
                    {f => (
                        <>
                            <Field label={t('Type')} required error={f.errors.kind} hint={kindDirection(f.data.kind) === 'payment' ? t('Added to what the employee receives.') : t('Subtracted from what the employee receives.')}>
                                <select className={`${selectClass} h-11`} value={f.data.kind} onChange={e => f.setData('kind', e.target.value)}>
                                    {options.manual_kinds.map(k => <option key={k} value={k}>{kinds[k] ?? k}</option>)}
                                </select>
                            </Field>
                            <Field label={t('Description')} required error={f.errors.label}>
                                <Input className="h-11" maxLength={190} value={f.data.label} onChange={e => f.setData('label', e.target.value)} required />
                            </Field>
                            <Field label={t('Amount')} required error={f.errors.amount} hint={t('Always a positive number.')}>
                                <Input type="number" inputMode="decimal" min="0.01" step="0.01" dir="ltr" className="h-11" value={f.data.amount} onChange={e => f.setData('amount', e.target.value)} required />
                            </Field>
                            <Field label={t('Notes')} error={f.errors.notes}>
                                <Textarea rows={2} maxLength={2000} value={f.data.notes} onChange={e => f.setData('notes', e.target.value)} />
                            </Field>
                        </>
                    )}
                </ActionDialog>
            )}

            {dialog?.kind === 'edit' && (
                <ActionDialog
                    key={`edit-${dialog.line.id}`} title={t('Edit line')} url={route('hra.settlements.lines.update', { settlement: sid, line: dialog.line.id })} method="put" submitLabel={t('Save')} onClose={closeDialog}
                    initial={{ label: dialog.line.label, amount: dialog.line.amount === null ? '' : String(dialog.line.amount), notes: dialog.line.notes ?? '' }}
                    transform={d => ({ label: d.label, amount: d.amount, notes: String(d.notes).trim() || null })}
                    canSubmit={d => String(d.label).trim() !== '' && Number(d.amount) > 0}
                >
                    {f => (
                        <>
                            <p className="text-xs text-muted-foreground">{kinds[dialog.line.kind] ?? dialog.line.kind}</p>
                            <Field label={t('Description')} required error={f.errors.label}>
                                <Input className="h-11" maxLength={190} value={f.data.label} onChange={e => f.setData('label', e.target.value)} required />
                            </Field>
                            <Field label={t('Amount')} required error={f.errors.amount} hint={t('Always a positive number.')}>
                                <Input type="number" inputMode="decimal" min="0.01" step="0.01" dir="ltr" className="h-11" value={f.data.amount} onChange={e => f.setData('amount', e.target.value)} required />
                            </Field>
                            <Field label={t('Notes')} error={f.errors.notes}>
                                <Textarea rows={2} maxLength={2000} value={f.data.notes} onChange={e => f.setData('notes', e.target.value)} />
                            </Field>
                        </>
                    )}
                </ActionDialog>
            )}

            {dialog?.kind === 'eos' && (
                <ActionDialog
                    key="eos" title={t('Override the end-of-service amount')}
                    description={t('The calculated amount is kept for the record. Leave the amount empty to go back to the calculated amount.')}
                    url={route('hra.settlements.eos-override', sid)} submitLabel={t('Save')} onClose={closeDialog}
                    initial={{ amount: settlement.eos_override_amount === null ? '' : String(settlement.eos_override_amount), reason: settlement.eos_override_reason ?? '' }}
                    transform={d => ({ amount: d.amount === '' ? '' : d.amount, reason: String(d.reason).trim() || null })}
                    canSubmit={d => d.amount === '' || (Number(d.amount) >= 0 && String(d.reason).trim() !== '')}
                >
                    {f => (
                        <>
                            <Field label={t('End-of-service amount')} error={f.errors.amount}>
                                <Input type="number" inputMode="decimal" min="0" step="0.01" dir="ltr" className="h-11" value={f.data.amount} onChange={e => f.setData('amount', e.target.value)} />
                            </Field>
                            <Field label={t('Reason')} required={f.data.amount !== ''} error={f.errors.reason}>
                                <Textarea rows={3} maxLength={2000} value={f.data.reason} onChange={e => f.setData('reason', e.target.value)} />
                            </Field>
                            {settlement.eos_is_overridden && <Button type="button" variant="outline" className="h-10" onClick={() => { f.setData('amount', ''); f.setData('reason', ''); }}>{t('Clear the override')}</Button>}
                        </>
                    )}
                </ActionDialog>
            )}

            {dialog?.kind === 'submit_early' && (
                <ActionDialog
                    key="submit-early"
                    title={t('Submit for approval?')}
                    description={t('The exit clearance form is not approved yet. Write why the settlement is submitted anyway.')}
                    url={route('hra.settlements.submit', sid)} submitLabel={t('Submit')}
                    onClose={closeDialog}
                    initial={{ override_reason: '' }}
                    transform={d => ({ override_reason: String(d.override_reason).trim() })}
                    canSubmit={d => String(d.override_reason).trim() !== ''}
                >
                    {f => (
                        <Field label={t('Reason')} required error={f.errors.override_reason ?? f.errors.status ?? f.errors.loan}>
                            <Textarea rows={3} maxLength={2000} value={f.data.override_reason} onChange={e => f.setData('override_reason', e.target.value)} />
                        </Field>
                    )}
                </ActionDialog>
            )}

            {dialog?.kind === 'act' && (() => {
                const act = dialog;
                const needsComment = act.action !== 'approve';
                return (
                    <ActionDialog
                        key={`act-${act.action}`}
                        title={act.action === 'approve' ? t('Approve the settlement') : act.action === 'return' ? t('Return for changes') : t('Reject the settlement')}
                        description={act.action === 'approve' ? t('The settlement is posted when the last approver approves.') : act.action === 'return' ? t('HR can change the settlement and send it again.') : t('The settlement is voided. HR must calculate it again.')}
                        url={route('hra.settlements.act', sid)} submitLabel={act.action === 'approve' ? t('Approve') : act.action === 'return' ? t('Return') : t('Reject')}
                        destructive={act.action === 'reject'} onClose={closeDialog}
                        initial={{ comment: '' }}
                        transform={d => ({ request_step_id: act.step.id, action: act.action, comment: String(d.comment).trim() || null })}
                        canSubmit={d => !needsComment || String(d.comment).trim() !== ''}
                    >
                        {f => (
                            <>
                                <p className="text-sm font-medium">{name(act.step.name_en, act.step.name_ar)}</p>
                                <Field label={t('Comment')} required={needsComment} error={f.errors.comment ?? f.errors.request_step_id}>
                                    <Textarea rows={3} maxLength={2000} value={f.data.comment} onChange={e => f.setData('comment', e.target.value)} />
                                </Field>
                            </>
                        )}
                    </ActionDialog>
                );
            })()}

            <ConfirmationDialog
                open={confirm !== null}
                onOpenChange={open => !open && setConfirm(null)}
                title={confirm?.kind === 'submit' ? t('Submit for approval?') : confirm?.kind === 'post' ? t('Post the settlement?') : confirm?.kind === 'remove' ? t('Remove this line?') : t('Recalculate the settlement?')}
                message={
                    confirm?.kind === 'submit' ? t('The settlement is locked while it is in approval. Check every line first.')
                        : confirm?.kind === 'post' ? t('The loan recovery and payments are posted and the employee record is updated. This is done once.')
                            : confirm?.kind === 'remove' ? t('The line is deleted from the settlement.')
                                : t('The calculated lines are rebuilt from the latest data. Manual lines and the end-of-service override are kept.')
                }
                confirmText={confirm?.kind === 'submit' ? t('Submit') : confirm?.kind === 'post' ? t('Post') : confirm?.kind === 'remove' ? t('Remove') : t('Recalculate')}
                variant={confirm?.kind === 'remove' ? 'destructive' : 'default'}
                onConfirm={runConfirm}
            />

            <TimelineDialog requestId={timelineOpen && approval ? approval.request.id : null} onClose={() => setTimelineOpen(false)} />
        </AuthenticatedLayout>
    );
}
