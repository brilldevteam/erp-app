import { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AlertTriangle, CheckCircle2 } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Field, selectClass } from '../../Components/hra-kit';
import { ApprovalNav, SectionCard } from '../../Components/approval-kit';

interface S { value: string | null; is_confirmed: boolean }

interface Props {
    settings: {
        approval_gm_leave_days: S;
        approval_gm_loan_amount: S;
        approval_escalation_working_days: S;
        approval_escalation_user_id: S;
    };
    departments: Array<{ id: number; name: string; head_user_id: number | null; head_name: string | null }>;
    users: Array<{ id: number; name: string }>;
    permissions: { manage: boolean };
    [key: string]: unknown;
}

function ConfirmState({ confirmed }: { confirmed: boolean }) {
    const { t } = useTranslation();
    return confirmed
        ? <span className="inline-flex items-center gap-1 text-xs font-medium text-emerald-700 dark:text-emerald-300"><CheckCircle2 className="h-3 w-3" />{t('Confirmed')}</span>
        : <span className="inline-flex items-center gap-1 text-xs font-medium text-amber-700 dark:text-amber-300"><AlertTriangle className="h-3 w-3" />{t('Not confirmed by HR')}</span>;
}

export default function Settings() {
    const { t } = useTranslation();
    const { settings, departments, users } = usePage<Props>().props;
    useFlashMessages();

    const form = useForm({
        approval_gm_leave_days: settings.approval_gm_leave_days.value ?? '',
        approval_gm_loan_amount: settings.approval_gm_loan_amount.value ?? '',
        approval_escalation_working_days: settings.approval_escalation_working_days.value ?? '',
        approval_escalation_user_id: settings.approval_escalation_user_id.value ?? '',
    });
    const err = form.errors as Record<string, string | undefined>;
    const save = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform(d => ({ ...d, approval_escalation_user_id: d.approval_escalation_user_id || null }));
        form.put(route('hra.approvals.settings.update'), { preserveScroll: true });
    };

    const [heads, setHeads] = useState<Record<number, string>>(() => Object.fromEntries(departments.map(d => [d.id, d.head_user_id ? String(d.head_user_id) : ''])));
    const [savingHeads, setSavingHeads] = useState(false);
    const [headErrors, setHeadErrors] = useState<string | null>(null);
    const saveHeads = () => {
        setSavingHeads(true);
        setHeadErrors(null);
        router.put(route('hra.approvals.settings.heads'), {
            heads: departments.map(d => ({ department_id: d.id, user_id: heads[d.id] ? Number(heads[d.id]) : null })),
        }, {
            preserveScroll: true,
            onError: errors => setHeadErrors(Object.values(errors).join(' ')),
            onFinish: () => setSavingHeads(false),
        });
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Approval settings') }]}
            pageTitle={t('Approval settings')}
        >
            <Head title={t('Approval settings')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <ApprovalNav current="settings" manage />

                <SectionCard>
                    <h2 className="text-sm font-semibold">{t('Limits and escalation')}</h2>
                    <p className="mb-4 mt-1 text-sm text-muted-foreground">{t('These values are placeholders until HR confirms them. Saving marks all of them as confirmed.')}</p>
                    <form onSubmit={save} className="space-y-4">
                        <div className="grid gap-4 sm:grid-cols-[repeat(2,minmax(0,1fr))]">
                            <Field label={t('General manager signs leave longer than (days)')} required error={err.approval_gm_leave_days}>
                                <Input type="number" min="0" max="3650" step="any" inputMode="decimal" value={form.data.approval_gm_leave_days} onChange={e => form.setData('approval_gm_leave_days', e.target.value)} />
                                <ConfirmState confirmed={settings.approval_gm_leave_days.is_confirmed} />
                            </Field>
                            <Field label={t('General manager signs loans above (amount)')} required error={err.approval_gm_loan_amount}>
                                <Input type="number" min="0" step="any" inputMode="decimal" value={form.data.approval_gm_loan_amount} onChange={e => form.setData('approval_gm_loan_amount', e.target.value)} />
                                <ConfirmState confirmed={settings.approval_gm_loan_amount.is_confirmed} />
                            </Field>
                            <Field label={t('Working days before a reminder and again before escalation')} required error={err.approval_escalation_working_days} hint={t('From 1 to 30 working days.')}>
                                <Input type="number" min="1" max="30" step="1" inputMode="numeric" value={form.data.approval_escalation_working_days} onChange={e => form.setData('approval_escalation_working_days', e.target.value)} />
                                <ConfirmState confirmed={settings.approval_escalation_working_days.is_confirmed} />
                            </Field>
                            <Field label={t('Default escalation person')} error={err.approval_escalation_user_id} hint={t('Used when a step has no escalation person of its own.')}>
                                <select className={selectClass} value={form.data.approval_escalation_user_id} onChange={e => form.setData('approval_escalation_user_id', e.target.value)}>
                                    <option value="">{t('Not set')}</option>
                                    {users.map(u => <option key={u.id} value={u.id}>{u.name}</option>)}
                                </select>
                                <ConfirmState confirmed={settings.approval_escalation_user_id.is_confirmed} />
                            </Field>
                        </div>
                        <div className="flex justify-end"><Button type="submit" disabled={form.processing}>{form.processing ? t('Saving...') : t('Save')}</Button></div>
                    </form>
                </SectionCard>

                <SectionCard>
                    <h2 className="text-sm font-semibold">{t('Department heads')}</h2>
                    <p className="mb-4 mt-1 text-sm text-muted-foreground">{t('Steps that go to the department head use this list. A department without a head sends the step to the company account.')}</p>
                    {departments.length === 0 ? (
                        <p className="text-sm text-muted-foreground">{t('No departments found.')}</p>
                    ) : (
                        <div className="divide-y rounded-xl border">
                            {departments.map(d => (
                                <div key={d.id} className="grid gap-2 p-3.5 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] sm:items-center">
                                    <label htmlFor={`head-${d.id}`} className="min-w-0 break-words text-sm font-medium">{d.name}</label>
                                    <select id={`head-${d.id}`} className={selectClass} value={heads[d.id] ?? ''} onChange={e => setHeads(h => ({ ...h, [d.id]: e.target.value }))}>
                                        <option value="">{t('Not set')}</option>
                                        {users.map(u => <option key={u.id} value={u.id}>{u.name}</option>)}
                                    </select>
                                </div>
                            ))}
                        </div>
                    )}
                    {headErrors && <p className="mt-2 text-sm text-destructive">{headErrors}</p>}
                    {departments.length > 0 && (
                        <div className="mt-4 flex justify-end"><Button type="button" disabled={savingHeads} onClick={saveHeads}>{savingHeads ? t('Saving...') : t('Save department heads')}</Button></div>
                    )}
                </SectionCard>
            </div>
        </AuthenticatedLayout>
    );
}
