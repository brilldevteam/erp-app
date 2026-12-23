import { useState } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Ban, CalendarClock, FileText, HandCoins, Landmark, SkipForward, Trash2 } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { Input } from '@/components/ui/input';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Pill } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Field, selectClass, useLocalName } from '../../Components/hra-kit';
import DateText from '../../Components/DateText';
import { Info, Notice, Section, SummaryCard } from '../../Components/leave-kit';
import { EmployeeLoanBalance, InstalmentPill, LoanProgress, LoanStatusPill, Money, monthOf, useEventLabels } from '../../Components/loan-kit';

interface Instalment {
    id: number;
    sequence: number;
    due_month: string;
    amount: number;
    kind: 'regular' | 'early_settlement';
    status: string;
    paid_at: string | null;
    skip_reason: string | null;
    payroll_item: { id: number; status: string; period_date: string } | null;
}

interface Props {
    loan: {
        id: number; status: string; approved_amount: number; requested_amount: number | null; monthly_instalment: number; instalment_count: number;
        start_month: string; approved_on: string | null; balance: number; paid_amount: number; written_off_amount: number; reason: string | null;
        notes: string | null; approver_notes: string | null; consent_at: string | null; is_imported: boolean; closed_at: string | null;
        settlement_id: number | null; created_at: string | null;
    };
    employee: { id: number; employee_no: string | null; name: string | null; establishment: { id: number; name_en: string; name_ar?: string | null } | null };
    form: { id: number; number: string } | null;
    instalments: Instalment[];
    events: Array<{ id: number; action: string; amount: number | null; reason: string | null; actor_name: string | null; created_at: string }>;
    employee_balance: Omit<EmployeeLoanBalance, 'two_years_count' | 'two_years_total'> & { two_years_count: number; two_years_total: number };
    permissions: { skip: boolean; reschedule: boolean; early_settle: boolean; write_off: boolean; cancel: boolean; move_to_settlement: boolean; view_form: boolean };
    [key: string]: unknown;
}

type Action =
    | { kind: 'skip'; instalment: Instalment }
    | { kind: 'reschedule'; instalment: Instalment }
    | { kind: 'early_settle' }
    | { kind: 'write_off' }
    | { kind: 'cancel' }
    | { kind: 'move' };

const thisMonth = () => new Date().toISOString().slice(0, 7);

/** One dialog for every adjustment. A reason is always required; reschedule adds a month, early settlement adds how it is paid. */
function AdjustDialog({ action, loanId, onClose }: { action: Action; loanId: number; onClose: () => void }) {
    const { t } = useTranslation();
    const form = useForm({
        reason: '',
        due_month: action.kind === 'reschedule' ? monthOf(action.instalment.due_month) ?? thisMonth() : '',
        via: 'payroll',
        reference: '',
    });
    const err = form.errors as Record<string, string | undefined>;

    const copy: Record<Action['kind'], { title: string; description: string; submit: string; destructive: boolean }> = {
        skip: { title: t('Skip instalment'), description: t('The instalment is not deducted. One instalment of the same amount is added at the end of the schedule.'), submit: t('Skip instalment'), destructive: false },
        reschedule: { title: t('Reschedule instalment'), description: t('Move the instalment to another month. It cannot be moved before this month.'), submit: t('Reschedule'), destructive: false },
        early_settle: { title: t('Early settlement'), description: t('The whole remaining balance is settled now, through the next payroll or by cash.'), submit: t('Record early settlement'), destructive: false },
        write_off: { title: t('Write off balance'), description: t('The remaining balance is written off and the loan is closed. This is recorded in the audit log.'), submit: t('Write off'), destructive: true },
        cancel: { title: t('Cancel loan'), description: t('Only a loan with nothing deducted can be cancelled.'), submit: t('Cancel loan'), destructive: true },
        move: { title: t('Move to settlement'), description: t('The balance is frozen and recovered in the employee final settlement instead of payroll.'), submit: t('Move to settlement'), destructive: false },
    };
    const text = copy[action.kind];

    const url = (() => {
        switch (action.kind) {
            case 'skip': return route('hra.loans.skip', { loan: loanId, instalment: action.instalment.id });
            case 'reschedule': return route('hra.loans.reschedule', { loan: loanId, instalment: action.instalment.id });
            case 'early_settle': return route('hra.loans.early-settle', loanId);
            case 'write_off': return route('hra.loans.write-off', loanId);
            case 'cancel': return route('hra.loans.cancel', loanId);
            case 'move': return route('hra.loans.move-to-settlement', loanId);
        }
    })();

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform(d => ({
            reason: d.reason,
            ...(action.kind === 'reschedule' ? { due_month: d.due_month } : {}),
            ...(action.kind === 'early_settle' ? { via: d.via, reference: d.via === 'cash' ? d.reference : null } : {}),
        }));
        form.post(url, { preserveScroll: true, onSuccess: onClose });
    };

    const missing = !form.data.reason.trim()
        || (action.kind === 'reschedule' && !form.data.due_month)
        || (action.kind === 'early_settle' && form.data.via === 'cash' && !form.data.reference.trim());

    return (
        <Dialog open onOpenChange={open => !open && onClose()}>
            <DialogContent>
                <DialogHeader><DialogTitle>{text.title}</DialogTitle><DialogDescription>{text.description}</DialogDescription></DialogHeader>
                <form className="space-y-4" onSubmit={submit}>
                    {err.instalment && <Notice tone="rose">{err.instalment}</Notice>}
                    {action.kind === 'reschedule' && (
                        <Field label={t('New month')} required error={err.due_month} hint={t('Format YYYY-MM.')}>
                            <Input type="month" min={thisMonth()} value={form.data.due_month} onChange={e => form.setData('due_month', e.target.value)} required />
                        </Field>
                    )}
                    {action.kind === 'early_settle' && (
                        <>
                            <Field label={t('Paid through')} required error={err.via}>
                                <select className={selectClass} value={form.data.via} onChange={e => form.setData('via', e.target.value)}>
                                    <option value="payroll">{t('Next payroll')}</option>
                                    <option value="cash">{t('Cash')}</option>
                                </select>
                            </Field>
                            {form.data.via === 'cash' && (
                                <Field label={t('Receipt or reference number')} required error={err.reference}>
                                    <Input value={form.data.reference} maxLength={120} onChange={e => form.setData('reference', e.target.value)} required />
                                </Field>
                            )}
                        </>
                    )}
                    <Field label={t('Reason')} required error={err.reason}>
                        <Textarea rows={3} value={form.data.reason} maxLength={2000} onChange={e => form.setData('reason', e.target.value)} required />
                    </Field>
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>{t('Cancel')}</Button>
                        <Button type="submit" variant={text.destructive ? 'destructive' : 'default'} disabled={form.processing || missing}>{form.processing ? t('Saving...') : text.submit}</Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Show() {
    const { t } = useTranslation();
    const { loan, employee, form, instalments, events, employee_balance: balance, permissions } = usePage<Props>().props;
    const name = useLocalName();
    const eventLabels = useEventLabels();
    const [action, setAction] = useState<Action | null>(null);
    useFlashMessages();

    const showRowActions = permissions.skip || permissions.reschedule;
    const rowEditable = (i: Instalment) => i.status === 'scheduled' && i.kind === 'regular';
    const loanActions = permissions.early_settle || permissions.write_off || permissions.cancel || permissions.move_to_settlement;
    const label = `${employee.employee_no ? `${employee.employee_no} - ` : ''}${employee.name ?? ''}`;

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Loans'), url: route('hra.loans.index') }, { label: `${t('Loan')} #${loan.id}` }]}
            pageTitle={`${t('Loan')} - ${employee.name ?? ''}`}
            pageActions={
                <div className="flex max-w-[calc(100vw-2rem)] flex-col items-stretch gap-2 sm:flex-row sm:flex-wrap sm:justify-end">
                    {permissions.early_settle && <Button size="sm" onClick={() => setAction({ kind: 'early_settle' })}><HandCoins className="me-1.5 h-4 w-4" />{t('Early settlement')}</Button>}
                    {permissions.move_to_settlement && <Button size="sm" variant="outline" onClick={() => setAction({ kind: 'move' })}><Landmark className="me-1.5 h-4 w-4" />{t('Move to settlement')}</Button>}
                    {permissions.write_off && <Button size="sm" variant="outline" className="text-destructive hover:text-destructive" onClick={() => setAction({ kind: 'write_off' })}><Trash2 className="me-1.5 h-4 w-4" />{t('Write off')}</Button>}
                    {permissions.cancel && <Button size="sm" variant="outline" className="text-destructive hover:text-destructive" onClick={() => setAction({ kind: 'cancel' })}><Ban className="me-1.5 h-4 w-4" />{t('Cancel loan')}</Button>}
                </div>
            }
        >
            <Head title={`${t('Loan')} #${loan.id}`} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                {(loan.is_imported || loan.status === 'moved_to_settlement' || (loan.requested_amount !== null && loan.requested_amount !== loan.approved_amount)) && (
                    <div className="space-y-2">
                        {loan.is_imported && <Notice tone="blue">{t('This loan was imported from existing records. Check the balance against the paper record.')}</Notice>}
                        {loan.status === 'moved_to_settlement' && <Notice>{t('The balance is held for the final settlement and is no longer deducted in payroll.')}</Notice>}
                        {loan.requested_amount !== null && loan.requested_amount !== loan.approved_amount && (
                            <Notice tone="blue">{t('The approved amount is different from the requested amount.')} <Money value={loan.requested_amount} /> {'->'} <Money value={loan.approved_amount} /></Notice>
                        )}
                    </div>
                )}

                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5">
                    <SummaryCard label={t('Approved amount')} value={<Money value={loan.approved_amount} />} />
                    <SummaryCard label={t('Monthly instalment')} value={<Money value={loan.monthly_instalment} />} tone="blue" />
                    <SummaryCard label={t('Paid so far')} value={<Money value={loan.paid_amount} />} tone="emerald" />
                    <SummaryCard label={t('Written off')} value={<Money value={loan.written_off_amount} />} tone={loan.written_off_amount > 0 ? 'rose' : 'slate'} />
                    <SummaryCard label={t('Balance')} value={<Money value={loan.balance} />} tone={loan.balance > 0 ? 'amber' : 'emerald'} />
                </div>

                <div className="grid gap-5 lg:grid-cols-3">
                    <div className="min-w-0 space-y-5 lg:col-span-2">
                        <Section title={t('Loan')} actions={<LoanStatusPill status={loan.status} />}>
                            <dl className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                                <Info label={t('Employee')}><Link href={route('hra.employees.show', employee.id)} className="text-primary hover:underline">{label}</Link></Info>
                                <Info label={t('Establishment')}>{employee.establishment ? name(employee.establishment.name_en, employee.establishment.name_ar) : null}</Info>
                                <Info label={t('Loan form')}>
                                    {form ? (permissions.view_form ? <Link href={route('hra.forms.show', form.id)} className="inline-flex items-center gap-1.5 text-primary hover:underline"><FileText className="h-3.5 w-3.5" /><bdi dir="ltr">{form.number}</bdi></Link> : <bdi dir="ltr">{form.number}</bdi>) : null}
                                </Info>
                                <Info label={t('Approved on')}><DateText value={loan.approved_on} /></Info>
                                <Info label={t('Start month')}><DateText value={monthOf(loan.start_month)} /></Info>
                                <Info label={t('Number of instalments')}><bdi dir="ltr">{loan.instalment_count}</bdi></Info>
                                <Info label={t('Reason')}>{loan.reason}</Info>
                                <Info label={t('Notes')}>{loan.notes}</Info>
                                <Info label={t('Approver notes')}>{loan.approver_notes}</Info>
                                <Info label={t('Employee consent')}><DateText value={loan.consent_at} /></Info>
                                <Info label={t('Closed on')}><DateText value={loan.closed_at} /></Info>
                                {loan.settlement_id !== null && <Info label={t('Final settlement')}><bdi dir="ltr">#{loan.settlement_id}</bdi></Info>}
                            </dl>
                            <LoanProgress approved={loan.approved_amount} balance={loan.balance} className="mt-4 max-w-md" />
                        </Section>

                        <Section title={t('Instalment schedule')}>
                            {instalments.length === 0 ? <p className="text-sm text-muted-foreground">{t('There are no instalments.')}</p> : (
                                <div className="overflow-x-auto">
                                    <table className="w-full min-w-[620px] text-sm">
                                        <thead>
                                            <tr className="border-b text-xs text-muted-foreground">
                                                <th className="py-2 text-start font-medium">#</th>
                                                <th className="py-2 text-start font-medium">{t('Month')}</th>
                                                <th className="py-2 text-end font-medium">{t('Amount')}</th>
                                                <th className="py-2 ps-4 text-start font-medium">{t('Status')}</th>
                                                <th className="py-2 text-start font-medium">{t('Details')}</th>
                                                {showRowActions && <th className="py-2 text-end font-medium"><span className="sr-only">{t('Actions')}</span></th>}
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {instalments.map(row => (
                                                <tr key={row.id}>
                                                    <td className="py-2.5 tabular-nums"><bdi dir="ltr">{row.sequence}</bdi></td>
                                                    <td className="py-2.5 tabular-nums"><DateText value={monthOf(row.due_month)} /></td>
                                                    <td className="py-2.5 text-end font-medium"><Money value={row.amount} /></td>
                                                    <td className="py-2.5 ps-4"><div className="flex flex-wrap items-center gap-1.5"><InstalmentPill status={row.status} />{row.kind === 'early_settlement' && <Pill tone="blue">{t('Early settlement')}</Pill>}</div></td>
                                                    <td className="py-2.5 text-xs text-muted-foreground">
                                                        {row.paid_at && <span className="block">{t('Paid on')} <DateText value={row.paid_at} /></span>}
                                                        {row.payroll_item && <span className="block">{t('Payroll')} <DateText value={row.payroll_item.period_date} /></span>}
                                                        {row.skip_reason && <span className="block">{row.skip_reason}</span>}
                                                    </td>
                                                    {showRowActions && (
                                                        <td className="py-2.5 text-end">
                                                            {rowEditable(row) && (
                                                                <div className="flex justify-end gap-1">
                                                                    {permissions.skip && <Button size="sm" variant="ghost" onClick={() => setAction({ kind: 'skip', instalment: row })}><SkipForward className="me-1 h-3.5 w-3.5" />{t('Skip')}</Button>}
                                                                    {permissions.reschedule && <Button size="sm" variant="ghost" onClick={() => setAction({ kind: 'reschedule', instalment: row })}><CalendarClock className="me-1 h-3.5 w-3.5" />{t('Reschedule')}</Button>}
                                                                </div>
                                                            )}
                                                        </td>
                                                    )}
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                            {loanActions && instalments.some(i => i.status === 'posted') && <p className="mt-3 text-xs text-muted-foreground">{t('An instalment that waits for payroll or was already deducted cannot be changed.')}</p>}
                        </Section>
                    </div>

                    <div className="min-w-0 space-y-5">
                        <Section title={t('Employee loan summary')}>
                            <dl className="space-y-1.5 text-sm">
                                <div className="flex justify-between gap-2"><dt className="text-muted-foreground">{t('Open loan balance')}</dt><dd className="font-medium"><Money value={balance.open_balance} /></dd></div>
                                {balance.frozen_balance > 0 && <div className="flex justify-between gap-2"><dt className="text-muted-foreground">{t('Balance held for the final settlement')}</dt><dd className="font-medium"><Money value={balance.frozen_balance} /></dd></div>}
                                <div className="flex justify-between gap-2"><dt className="text-muted-foreground">{t('Open loans')}</dt><dd className="font-medium"><bdi dir="ltr">{balance.open_loans_count}</bdi></dd></div>
                                <div className="flex justify-between gap-2"><dt className="text-muted-foreground">{t('Next instalment')}</dt><dd className="font-medium">{balance.next_instalment ? <><Money value={balance.next_instalment.amount} /> (<DateText value={monthOf(balance.next_instalment.due_month)} />)</> : '-'}</dd></div>
                                <div className="flex justify-between gap-2"><dt className="text-muted-foreground">{t('Loans in the last two years')}</dt><dd className="font-medium"><bdi dir="ltr">{balance.two_years_count}</bdi> (<Money value={balance.two_years_total} />)</dd></div>
                            </dl>
                            <Button variant="outline" size="sm" className="mt-4" asChild><Link href={route('hra.loans.index', { employee_id: employee.id })}>{t('All loans of this employee')}</Link></Button>
                        </Section>

                        <Section title={t('History')}>
                            {events.length === 0 ? <p className="text-sm text-muted-foreground">{t('No events yet.')}</p> : (
                                <ol className="relative space-y-4 border-s ps-4">
                                    {events.map(event => (
                                        <li key={event.id} className="relative text-sm">
                                            <span className="absolute -start-[21px] top-1.5 h-2.5 w-2.5 rounded-full border-2 border-background bg-primary" aria-hidden />
                                            <p className="font-medium">{eventLabels[event.action] ?? event.action}{event.amount !== null && <> <span className="font-normal text-muted-foreground">-</span> <Money value={event.amount} /></>}</p>
                                            {event.reason && <p className="break-words text-xs text-muted-foreground">{event.reason}</p>}
                                            <p className="text-xs text-muted-foreground"><DateText value={event.created_at} />{event.actor_name ? ` - ${event.actor_name}` : ''}</p>
                                        </li>
                                    ))}
                                </ol>
                            )}
                        </Section>
                    </div>
                </div>
            </div>

            {action && <AdjustDialog key={`${action.kind}-${'instalment' in action ? action.instalment.id : 0}`} action={action} loanId={loan.id} onClose={() => setAction(null)} />}
        </AuthenticatedLayout>
    );
}
