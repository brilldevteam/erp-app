import { useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Check, CheckCircle2, Download, LogIn, Pencil, X } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Pill } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Field, Opt, useLocalName } from '../../Components/hra-kit';
import DateText from '../../Components/DateText';
import {
    BalanceSummary, Info, Notice, PersonOpt, PolicyRow, Section, StatePill, num, useEntryLabels, useKindLabels, useTicketLabels, useWarningLabel,
} from '../../Components/leave-kit';

interface LeaveDetail {
    id: number; kind: string; state: string; hrm_status: string | null; start_date: string | null; end_date: string | null; days: number;
    is_half_day: boolean; half_day_type: string | null; reason: string | null; reason_hidden?: boolean; approver_comment: string | null; approved_at: string | null;
    approved_by_name: string | null; last_working_day: string | null; destination_country: string | null; destination_airport: Opt | null;
    address_abroad: string | null; phone_abroad: string | null; address_local: string | null; phone_local: string | null; ticket_option: string | null;
    ticket_allowance_amount: number | null; conditions_accepted_at: string | null; has_medical_certificate: boolean; undertime_hours: number | null;
    with_permission: boolean | null; excess_annual_days: number;
    hr: { paid_days: number | null; unpaid_days: number | null; unpaid_hours: number | null; eligible_paid_days: number | null };
    override: { reason: string | null; by_name: string | null; at: string | null } | null;
    expiry_snapshot: Record<string, { document_id: number | null; number: string | null; expiry_date: string | null } | null>;
    is_imported: boolean;
    return: { actual_return_date: string | null; delay_days: number | null; delay_treatment: string | null; returned_at: string | null; recorded_by_name: string | null; notes: string | null; override_reason: string | null } | null;
    cancelled: { at: string | null; by_name: string | null; reason: string | null } | null;
}

interface Props {
    leave: LeaveDetail;
    employee: { id: number; employee_no: string | null; name: string | null; establishment: Opt | null };
    policy: PolicyRow | null;
    handover: { employee: PersonOpt | null; confirmed_at: string | null; items: Array<{ id: number; label: string; department: string | null; confirmed_at: string | null; notes: string | null }> };
    checklist: Array<{ item: string; status: string; confirmed_at: string | null; notes: string | null }>;
    ledger: Array<{ id: number; bucket: string; entry_type: string; source: string | null; days: number; effective_date: string | null; reason: string | null }>;
    payroll_items: Array<{ id: number; kind: string; quantity: number; amount?: number | null; period_date: string | null; status: string }>;
    balance: BalanceSummary | null;
    warnings: string[];
    expiry_conflicts: Array<{ code: string; expiry_date: string | null }>;
    permissions: { approve: boolean; reject: boolean; cancel: boolean; edit_hr: boolean; override_expiry: boolean; record_rejoin: boolean; confirm_handover: boolean; download_certificate: boolean };
    [key: string]: unknown;
}

type Dialogs = null | 'approve' | 'reject' | 'cancel' | 'hr';

const numField = (v: number | null | undefined) => (v === null || v === undefined ? '' : String(v));

function HrFields({ data, setData, errors }: {
    data: { hr_paid_days: string; hr_unpaid_days: string; hr_unpaid_hours: string; hr_eligible_paid_days: string };
    setData: (key: 'hr_paid_days' | 'hr_unpaid_days' | 'hr_unpaid_hours' | 'hr_eligible_paid_days', value: string) => void;
    errors: Record<string, string | undefined>;
}) {
    const { t } = useTranslation();
    return (
        <div className="grid gap-4 sm:grid-cols-2">
            <Field label={t('Paid days')} error={errors.hr_paid_days}><Input type="number" min="0" step="0.5" value={data.hr_paid_days} onChange={e => setData('hr_paid_days', e.target.value)} /></Field>
            <Field label={t('Unpaid days')} error={errors.hr_unpaid_days}><Input type="number" min="0" step="0.5" value={data.hr_unpaid_days} onChange={e => setData('hr_unpaid_days', e.target.value)} /></Field>
            <Field label={t('Unpaid hours')} error={errors.hr_unpaid_hours}><Input type="number" min="0" step="0.5" value={data.hr_unpaid_hours} onChange={e => setData('hr_unpaid_hours', e.target.value)} /></Field>
            <Field label={t('Eligible paid days')} error={errors.hr_eligible_paid_days}><Input type="number" min="0" step="0.5" value={data.hr_eligible_paid_days} onChange={e => setData('hr_eligible_paid_days', e.target.value)} /></Field>
        </div>
    );
}

export default function Show() {
    const { t } = useTranslation();
    const { leave, employee, policy, handover, checklist, ledger, payroll_items, balance, warnings, expiry_conflicts, permissions } = usePage<Props>().props;
    const name = useLocalName();
    const kinds = useKindLabels();
    const tickets = useTicketLabels();
    const entries = useEntryLabels();
    const warningLabel = useWarningLabel();
    const [dialog, setDialog] = useState<Dialogs>(null);
    useFlashMessages();

    const hrInit = { hr_paid_days: numField(leave.hr.paid_days), hr_unpaid_days: numField(leave.hr.unpaid_days), hr_unpaid_hours: numField(leave.hr.unpaid_hours), hr_eligible_paid_days: numField(leave.hr.eligible_paid_days) };
    const approve = useForm({ ...hrInit, comment: '', override_reason: '' });
    const reject = useForm({ comment: '' });
    const cancel = useForm({ reason: '' });
    const hr = useForm(hrInit);

    const close = () => setDialog(null);
    const blocked = expiry_conflicts.length > 0;
    const docLabel = (code: string) => (code === 'qid' ? t('QID') : code === 'passport' ? t('Passport') : code);
    const isRequested = leave.state === 'requested';
    const canRejoin = permissions.record_rejoin && leave.state === 'approved' && leave.kind !== 'undertime';
    const canCancel = permissions.cancel && (leave.state === 'requested' || leave.state === 'approved');
    const checklistStatus: Record<string, string> = { returned: t('Returned'), not_applicable: t('Not applicable'), outstanding: t('Outstanding') };
    const checklistItem: Record<string, string> = {
        equipment: t('Equipment'), keys: t('Keys'), laptop: t('Laptop'), sim: t('SIM card'), passport: t('Passport'), vehicle: t('Vehicle'),
        accommodation_keys: t('Accommodation keys'), other: t('Other'),
    };
    const bucketLabel = (b: string) => kinds[b] ?? b;
    const treatment: Record<string, string> = { unpaid: t('Unpaid'), annual_balance: t('From annual balance'), none: t('No deduction') };
    const payrollKind: Record<string, string> = { unpaid_days: t('Unpaid days'), delay_days: t('Delay days'), undertime_hours: t('Undertime hours'), ticket_allowance: t('Ticket allowance') };

    const confirmItem = (itemId: number, confirmed: boolean) =>
        router.post(route('hra.leave.handover-items.confirm', { leave: leave.id, item: itemId }), { confirmed }, { preserveScroll: true });

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Leave requests'), url: route('hra.leave.index') }, { label: `${t('Leave')} #${leave.id}` }]}
            pageTitle={`${kinds[leave.kind] ?? leave.kind} - ${employee.name ?? ''}`}
            pageActions={
                <div className="flex flex-wrap justify-end gap-2">
                    {isRequested && permissions.approve && <Button size="sm" onClick={() => setDialog('approve')}><Check className="me-1.5 h-4 w-4" />{t('Approve')}</Button>}
                    {isRequested && permissions.reject && <Button size="sm" variant="outline" onClick={() => setDialog('reject')}><X className="me-1.5 h-4 w-4" />{t('Reject')}</Button>}
                    {canRejoin && <Button size="sm" asChild><Link href={route('hra.leave.rejoin.form', leave.id)}><LogIn className="me-1.5 h-4 w-4" />{t('Record re-joining')}</Link></Button>}
                    {canCancel && <Button size="sm" variant="outline" className="text-destructive hover:text-destructive" onClick={() => setDialog('cancel')}>{t('Cancel leave')}</Button>}
                </div>
            }
        >
            <Head title={`${t('Leave')} #${leave.id}`} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                {(warnings.length > 0 || leave.is_imported) && (
                    <div className="space-y-2">
                        {warnings.map(w => <Notice key={w} tone={w.startsWith('expiry_overlap') || w === 'on_leave_overdue' ? 'rose' : 'amber'}>{warningLabel(w)}</Notice>)}
                        {leave.is_imported && <Notice tone="blue">{t('This leave was imported from existing records.')}</Notice>}
                    </div>
                )}
                {leave.cancelled && (
                    <Notice tone="rose">{t('Cancelled')}{leave.cancelled.by_name ? ` - ${leave.cancelled.by_name}` : ''}{leave.cancelled.reason ? `: ${leave.cancelled.reason}` : ''}</Notice>
                )}

                <div className="grid gap-5 lg:grid-cols-3">
                    <div className="space-y-5 lg:col-span-2">
                        <Section title={t('Request')} actions={<StatePill state={leave.state} />}>
                            <dl className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                                <Info label={t('Employee')}>{employee.employee_no ? `${employee.employee_no} - ` : ''}{employee.name}</Info>
                                <Info label={t('Establishment')}>{employee.establishment ? name(employee.establishment.name_en, employee.establishment.name_ar) : null}</Info>
                                <Info label={t('Leave type')}>{kinds[leave.kind] ?? leave.kind}</Info>
                                <Info label={t('Start date')}><DateText value={leave.start_date} /></Info>
                                <Info label={t('End date')}><DateText value={leave.end_date} /></Info>
                                <Info label={t('Days')}>{num(leave.days)}{leave.is_half_day ? ` (${t('half day')})` : ''}</Info>
                                {leave.undertime_hours !== null && <Info label={t('Hours')}>{num(leave.undertime_hours)}</Info>}
                                {leave.with_permission !== null && <Info label={t('Taken with permission')}>{leave.with_permission ? t('Yes') : t('No')}</Info>}
                                {leave.excess_annual_days > 0 && <Info label={t('Taken from annual leave')}>{num(leave.excess_annual_days)}</Info>}
                                <Info label={t('Last working day')}><DateText value={leave.last_working_day} /></Info>
                                <Info label={t('Approved by')}>{leave.approved_by_name}{leave.approved_at ? <> <DateText value={leave.approved_at} /></> : null}</Info>
                                <Info label={t('Reason')}>{leave.reason_hidden ? <span className="italic text-muted-foreground">{t('Hidden')}</span> : leave.reason}</Info>
                                <Info label={t('Approver comment')}>{leave.approver_comment}</Info>
                                <Info label={t('Conditions accepted')}><DateText value={leave.conditions_accepted_at} /></Info>
                            </dl>
                            {leave.has_medical_certificate && (
                                <div className="mt-4">
                                    {permissions.download_certificate
                                        ? <Button variant="outline" size="sm" asChild><a href={route('hra.leave.certificate', leave.id)}><Download className="me-1.5 h-4 w-4" />{t('Medical certificate')}</a></Button>
                                        : <p className="text-sm text-muted-foreground">{t('A medical certificate is attached. Only users with access to sensitive HR data can open it.')}</p>}
                                </div>
                            )}
                        </Section>

                        {(leave.destination_country || leave.address_abroad || leave.address_local || leave.ticket_option || leave.destination_airport) && (
                            <Section title={t('Travel and contact')}>
                                <dl className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                                    <Info label={t('Destination country')}>{leave.destination_country}</Info>
                                    <Info label={t('Destination airport')}>{leave.destination_airport ? name(leave.destination_airport.name_en, leave.destination_airport.name_ar) : null}</Info>
                                    <Info label={t('Air ticket')}>{leave.ticket_option ? (tickets[leave.ticket_option] ?? leave.ticket_option) : null}{leave.ticket_allowance_amount !== null ? ` (${leave.ticket_allowance_amount})` : ''}</Info>
                                    <Info label={t('Address abroad')}>{leave.address_abroad}</Info>
                                    <Info label={t('Phone abroad')}>{leave.phone_abroad ? <bdi dir="ltr">{leave.phone_abroad}</bdi> : null}</Info>
                                    <Info label={t('Local address during leave')}>{leave.address_local}</Info>
                                    <Info label={t('Local phone during leave')}>{leave.phone_local ? <bdi dir="ltr">{leave.phone_local}</bdi> : null}</Info>
                                </dl>
                            </Section>
                        )}

                        {(handover.employee || handover.items.length > 0) && (
                            <Section
                                title={t('Handover')}
                                actions={permissions.confirm_handover && !handover.confirmed_at
                                    ? <Button size="sm" variant="outline" onClick={() => router.post(route('hra.leave.handover.confirm', leave.id), {}, { preserveScroll: true })}><CheckCircle2 className="me-1.5 h-4 w-4" />{t('Confirm handover')}</Button>
                                    : handover.confirmed_at ? <Pill tone="emerald">{t('Confirmed')}</Pill> : <Pill tone="amber">{t('Not confirmed')}</Pill>}
                            >
                                <p className="mb-3 text-sm">{t('Handing over to')}: <strong>{handover.employee ? `${handover.employee.employee_no ? `${handover.employee.employee_no} - ` : ''}${handover.employee.name ?? ''}` : '-'}</strong></p>
                                {handover.items.length > 0 && (
                                    <ul className="divide-y rounded-xl border">
                                        {handover.items.map(item => (
                                            <li key={item.id} className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm">
                                                <div className="min-w-0">
                                                    <p className="font-medium">{item.label}</p>
                                                    {(item.department || item.notes) && <p className="text-xs text-muted-foreground">{[item.department, item.notes].filter(Boolean).join(' - ')}</p>}
                                                </div>
                                                {item.confirmed_at
                                                    ? <div className="flex items-center gap-2"><Pill tone="emerald">{t('Confirmed')}</Pill>{permissions.confirm_handover && <Button size="sm" variant="ghost" onClick={() => confirmItem(item.id, false)}>{t('Undo')}</Button>}</div>
                                                    : permissions.confirm_handover
                                                        ? <Button size="sm" variant="outline" onClick={() => confirmItem(item.id, true)}>{t('Confirm')}</Button>
                                                        : <Pill tone="amber">{t('Not confirmed')}</Pill>}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </Section>
                        )}

                        {checklist.length > 0 && (
                            <Section title={t('Return checklist')}>
                                <ul className="divide-y rounded-xl border">
                                    {checklist.map(row => (
                                        <li key={row.item} className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm">
                                            <div className="min-w-0"><p className="font-medium">{checklistItem[row.item] ?? row.item}</p>{row.notes && <p className="text-xs text-muted-foreground">{row.notes}</p>}</div>
                                            <Pill tone={row.status === 'returned' ? 'emerald' : row.status === 'outstanding' ? 'amber' : 'slate'}>{checklistStatus[row.status] ?? row.status}</Pill>
                                        </li>
                                    ))}
                                </ul>
                            </Section>
                        )}

                        {leave.return && (
                            <Section title={t('Re-joining')}>
                                <dl className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                                    <Info label={t('Actual return date')}><DateText value={leave.return.actual_return_date} /></Info>
                                    <Info label={t('Delay days')}>{leave.return.delay_days !== null ? num(leave.return.delay_days) : null}</Info>
                                    <Info label={t('Delay treatment')}>{leave.return.delay_treatment ? (treatment[leave.return.delay_treatment] ?? leave.return.delay_treatment) : null}</Info>
                                    <Info label={t('Recorded by')}>{leave.return.recorded_by_name}</Info>
                                    <Info label={t('Notes')}>{leave.return.notes}</Info>
                                    <Info label={t('Override reason')}>{leave.return.override_reason}</Info>
                                </dl>
                            </Section>
                        )}

                        <Section title={t('Leave ledger')}>
                            {ledger.length === 0 ? <p className="text-sm text-muted-foreground">{t('No ledger entries yet. They are created when the leave is approved.')}</p> : (
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[480px] text-sm">
                                        <thead><tr className="border-b text-xs text-muted-foreground"><th className="py-2 text-start font-medium">{t('Date')}</th><th className="py-2 text-start font-medium">{t('Entry')}</th><th className="py-2 text-start font-medium">{t('Bucket')}</th><th className="py-2 text-end font-medium">{t('Days')}</th></tr></thead>
                                        <tbody className="divide-y">
                                            {ledger.map(row => (
                                                <tr key={row.id}>
                                                    <td className="py-2 tabular-nums"><DateText value={row.effective_date} /></td>
                                                    <td className="py-2">{entries[row.entry_type] ?? row.entry_type}{row.reason ? <span className="block text-xs text-muted-foreground">{row.reason}</span> : null}</td>
                                                    <td className="py-2">{bucketLabel(row.bucket)}</td>
                                                    <td className="py-2 text-end font-medium tabular-nums" dir="ltr">{row.days > 0 ? `+${num(row.days)}` : num(row.days)}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </Section>
                    </div>

                    <div className="space-y-5">
                        {policy?.values_unconfirmed && <Notice>{t('Policy values not confirmed. HR has not confirmed the entitlement for this leave, so the balance cannot be checked.')}</Notice>}

                        {balance && (
                            <Section title={`${t('Balance')} - ${bucketLabel(leave.kind)}`}>
                                <dl className="space-y-1.5 text-sm">
                                    {([['Opening', balance.opening], ['Accrued', balance.accrued], ['Taken', balance.taken], ['Adjusted', balance.adjusted], ['Closing', balance.closing]] as Array<[string, number]>).map(([label, value]) => (
                                        <div key={label} className="flex justify-between gap-2"><dt className="text-muted-foreground">{t(label)}</dt><dd className="font-medium tabular-nums">{num(value)}</dd></div>
                                    ))}
                                </dl>
                            </Section>
                        )}

                        <Section title={t('HR section')} actions={permissions.edit_hr && leave.state !== 'rejected' && leave.state !== 'cancelled'
                            ? <Button size="sm" variant="outline" onClick={() => setDialog('hr')}><Pencil className="me-1.5 h-4 w-4" />{t('Edit')}</Button> : undefined}>
                            <dl className="grid grid-cols-2 gap-4">
                                <Info label={t('Paid days')}>{leave.hr.paid_days !== null ? num(leave.hr.paid_days) : null}</Info>
                                <Info label={t('Unpaid days')}>{leave.hr.unpaid_days !== null ? num(leave.hr.unpaid_days) : null}</Info>
                                <Info label={t('Unpaid hours')}>{leave.hr.unpaid_hours !== null ? num(leave.hr.unpaid_hours) : null}</Info>
                                <Info label={t('Eligible paid days')}>{leave.hr.eligible_paid_days !== null ? num(leave.hr.eligible_paid_days) : null}</Info>
                            </dl>
                            {isRequested && <p className="mt-3 text-xs text-muted-foreground">{t('Payroll will not run for approved leave until paid and unpaid days are filled in.')}</p>}
                        </Section>

                        {(Object.values(leave.expiry_snapshot ?? {}).some(Boolean) || leave.override) && (
                            <Section title={t('Document expiry at approval')}>
                                <dl className="space-y-3">
                                    {Object.entries(leave.expiry_snapshot ?? {}).filter(([, v]) => v).map(([code, v]) => (
                                        <Info key={code} label={docLabel(code)}>{v?.number ? `${v.number} - ` : ''}<DateText value={v?.expiry_date ?? null} /></Info>
                                    ))}
                                    {leave.override && <Info label={t('Approved despite expiry')}>{leave.override.reason}{leave.override.by_name ? ` (${leave.override.by_name})` : ''}</Info>}
                                </dl>
                            </Section>
                        )}

                        {payroll_items.length > 0 && (
                            <Section title={t('Payroll items')}>
                                <ul className="divide-y text-sm">
                                    {payroll_items.map(p => (
                                        <li key={p.id} className="flex items-center justify-between gap-2 py-2">
                                            <span>{payrollKind[p.kind] ?? p.kind}: <strong className="tabular-nums">{p.kind === 'ticket_allowance' ? (p.amount != null ? num(p.amount) : '****') : num(p.quantity)}</strong></span>
                                            <Pill tone={p.status === 'posted' ? 'emerald' : 'amber'}>{p.status === 'posted' ? t('Posted') : t('Pending')}</Pill>
                                        </li>
                                    ))}
                                </ul>
                            </Section>
                        )}
                    </div>
                </div>
            </div>

            <Dialog open={dialog === 'approve'} onOpenChange={open => !open && close()}>
                <DialogContent>
                    <DialogHeader><DialogTitle>{t('Approve leave')}</DialogTitle><DialogDescription>{employee.name} - {kinds[leave.kind] ?? leave.kind}</DialogDescription></DialogHeader>
                    <form className="space-y-4" onSubmit={e => { e.preventDefault(); approve.post(route('hra.leave.approve', leave.id), { preserveScroll: true, onSuccess: close }); }}>
                        {blocked && (
                            <Notice tone="rose">
                                <p className="font-medium">{t('Approval is blocked because a document expires before the leave ends.')}</p>
                                <ul className="mt-1 list-disc ps-5">{expiry_conflicts.map(c => <li key={c.code}>{docLabel(c.code)}: <DateText value={c.expiry_date} /></li>)}</ul>
                                {!permissions.override_expiry && <p className="mt-1">{t('Ask a user with override permission, or renew the document first.')}</p>}
                            </Notice>
                        )}
                        {(approve.errors as Record<string, string | undefined>).expiry && <Notice tone="rose">{(approve.errors as Record<string, string | undefined>).expiry}</Notice>}
                        <HrFields data={approve.data} setData={(k, v) => approve.setData(k, v)} errors={approve.errors as Record<string, string | undefined>} />
                        <Field label={t('Comment')} error={approve.errors.comment}><Textarea rows={2} value={approve.data.comment} onChange={e => approve.setData('comment', e.target.value)} /></Field>
                        {blocked && permissions.override_expiry && (
                            <Field label={t('Reason for overriding the expiry block')} required error={approve.errors.override_reason}>
                                <Textarea rows={2} value={approve.data.override_reason} onChange={e => approve.setData('override_reason', e.target.value)} />
                            </Field>
                        )}
                        <div className="flex justify-end gap-2">
                            <Button type="button" variant="outline" onClick={close}>{t('Cancel')}</Button>
                            <Button type="submit" disabled={approve.processing || (blocked && (!permissions.override_expiry || !approve.data.override_reason.trim()))}>{approve.processing ? t('Saving...') : t('Approve')}</Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={dialog === 'reject'} onOpenChange={open => !open && close()}>
                <DialogContent>
                    <DialogHeader><DialogTitle>{t('Reject leave')}</DialogTitle><DialogDescription>{employee.name} - {kinds[leave.kind] ?? leave.kind}</DialogDescription></DialogHeader>
                    <form className="space-y-4" onSubmit={e => { e.preventDefault(); reject.post(route('hra.leave.reject', leave.id), { preserveScroll: true, onSuccess: close }); }}>
                        <Field label={t('Reason for rejecting')} required error={reject.errors.comment}><Textarea rows={3} value={reject.data.comment} onChange={e => reject.setData('comment', e.target.value)} required /></Field>
                        <div className="flex justify-end gap-2">
                            <Button type="button" variant="outline" onClick={close}>{t('Cancel')}</Button>
                            <Button type="submit" variant="destructive" disabled={reject.processing}>{t('Reject')}</Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={dialog === 'cancel'} onOpenChange={open => !open && close()}>
                <DialogContent>
                    <DialogHeader><DialogTitle>{t('Cancel leave')}</DialogTitle><DialogDescription>{t('The leave is reversed on the ledger. This cannot be done once payroll has used it.')}</DialogDescription></DialogHeader>
                    <form className="space-y-4" onSubmit={e => { e.preventDefault(); cancel.post(route('hra.leave.cancel', leave.id), { preserveScroll: true, onSuccess: close }); }}>
                        <Field label={t('Reason for cancelling')} required error={cancel.errors.reason}><Textarea rows={3} value={cancel.data.reason} onChange={e => cancel.setData('reason', e.target.value)} required /></Field>
                        <div className="flex justify-end gap-2">
                            <Button type="button" variant="outline" onClick={close}>{t('Keep leave')}</Button>
                            <Button type="submit" variant="destructive" disabled={cancel.processing}>{t('Cancel leave')}</Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={dialog === 'hr'} onOpenChange={open => !open && close()}>
                <DialogContent>
                    <DialogHeader><DialogTitle>{t('HR section')}</DialogTitle><DialogDescription>{t('Paid and unpaid days feed payroll.')}</DialogDescription></DialogHeader>
                    <form className="space-y-4" onSubmit={e => { e.preventDefault(); hr.put(route('hra.leave.hr.update', leave.id), { preserveScroll: true, onSuccess: close }); }}>
                        <HrFields data={hr.data} setData={(k, v) => hr.setData(k, v)} errors={hr.errors as Record<string, string | undefined>} />
                        <div className="flex justify-end gap-2">
                            <Button type="button" variant="outline" onClick={close}>{t('Cancel')}</Button>
                            <Button type="submit" disabled={hr.processing}>{hr.processing ? t('Saving...') : t('Save')}</Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </AuthenticatedLayout>
    );
}
