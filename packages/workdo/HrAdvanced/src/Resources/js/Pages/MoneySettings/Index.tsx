import { Head, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AlertTriangle, CheckCircle2 } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Notice, Section } from '../../Components/leave-kit';

interface S { value: string | null; is_confirmed: boolean; default: string | null }
interface Meta { group: string; type: 'number' | 'integer' | 'flag' | 'select'; min: number | null; max: number | null; nullable: boolean; options?: string[] | null }

interface Props {
    settings: Record<string, S>;
    meta: Record<string, Meta>;
    groups: string[];
    permissions: { manage: boolean };
    [key: string]: unknown;
}

const isOn = (value: string | null | undefined) => ['1', 'true', 'on'].includes(String(value ?? ''));

export default function Index() {
    const { t } = useTranslation();
    const { settings, meta, groups } = usePage<Props>().props;
    useFlashMessages();

    // Title and one short explanation per setting. The keys are the setting keys of the server.
    const labels: Record<string, [string, string]> = {
        loan_max_amount: [t('Largest loan amount'), t('No loan above this amount can be approved. Leave blank for no limit.')],
        loan_max_basic_multiple: [t('Largest loan as a multiple of basic salary'), t('For example 3 means up to three times the basic salary. Leave blank for no limit.')],
        loan_max_eos_share_percent: [t('Largest loan as a share of end of service (%)'), t('A loan may not exceed this percentage of the end-of-service estimate. Leave blank for no limit.')],
        loan_max_instalments: [t('Most instalments per loan'), t('The longest repayment period, in months.')],
        loan_one_open_at_a_time: [t('Only one open loan at a time'), t('When on, an employee with an open loan cannot get a new one.')],
        loan_min_service_months: [t('Minimum service before a loan (months)'), t('An employee must have worked this many months. 0 means no minimum.')],
        eos_days_per_year: [t('End of service: days of pay per year'), t('Days of basic salary paid for each year of service.')],
        eos_month_days: [t('End of service: days in a month'), t('Basic salary is divided by this number to get one day of pay.')],
        eos_year_days: [t('End of service: days in a year'), t('Used to turn the service period into years.')],
        eos_min_service_days: [t('End of service: minimum service (days)'), t('Below this service period nothing is due. This is the legal minimum, to be confirmed by HR.')],
        leave_payout_enabled: [t('Pay out unused annual leave'), t('When on, unused annual leave from the leave ledger is paid in the final settlement.')],
        leave_payout_month_days: [t('Leave payout: days in a month'), t('One unused leave day is paid as basic salary divided by this number.')],
        clearance_open_days_before: [t('Open clearance before the last day (days)'), t('How many days before the last working day the exit clearance can start.')],
        clearance_sla_days: [t('Clearance reply time (days)'), t('Days a department has to answer a clearance request before it is flagged late.')],
        probation_months: [t('Probation length (months)'), t('Probation ends this many months after the joining date. Leave blank to alert only employees that have their own probation end date.')],
        probation_alert_days: [t('Probation alert (days before the end)'), t('HR and the direct superior are warned this many days before an employee probation ends.')],
        payroll_hours_per_day: [t('Working hours per day'), t('Used to turn undertime hours into a part of a day in payroll.')],
        ticket_pay_timing: [t('Ticket allowance payment'), t('When an annual-leave ticket allowance is paid: with the first salary after the leave starts, or at once with the current payroll.')],
    };
    const groupTitles: Record<string, [string, string]> = {
        loans: [t('Loans'), t('Limits checked when a loan form is created and approved.')],
        eos: [t('End of service'), t('The numbers behind the end-of-service amount in the final settlement.')],
        settlement: [t('Final settlement'), t('What else is added to or taken from the final settlement.')],
        exit: [t('Exit clearance'), t('When clearance starts and how long departments have to reply.')],
        probation: [t('Probation'), t('When probation ends and how early HR is warned.')],
        payroll: [t('Payroll'), t('Settings used when payroll is calculated.')],
    };

    const initial: Record<string, string | boolean> = {};
    for (const [key, setting] of Object.entries(settings)) {
        initial[key] = meta[key]?.type === 'flag' ? isOn(setting.value) : (setting.value ?? '');
    }
    const form = useForm<Record<string, string | boolean>>(initial);
    const err = form.errors as Record<string, string | undefined>;

    const save = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform(d => Object.fromEntries(Object.entries(d).map(([key, value]) => [key, typeof value === 'boolean' ? (value ? 1 : 0) : value])));
        form.put(route('hra.money-settings.update'), { preserveScroll: true });
    };

    const optionLabels: Record<string, string> = { next_salary: t('With the next salary'), advance: t('In advance') };
    const range = (m: Meta) => {
        if (m.type === 'flag' || m.type === 'select') return null;
        if (m.min !== null && m.max !== null) return t('From :min to :max.').replace(':min', String(m.min)).replace(':max', String(m.max));
        if (m.min !== null) return t('At least :min.').replace(':min', String(m.min));
        return null;
    };
    const defaultText = (key: string, m: Meta, s: S) => {
        if (s.default === null || s.default === undefined) return t('Default: no limit');
        return `${t('Default')}: ${m.type === 'flag' ? (isOn(s.default) ? t('On') : t('Off')) : (m.type === 'select' ? (optionLabels[s.default] ?? s.default) : s.default)}`;
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Loan and settlement settings') }]}
            pageTitle={t('Loan and settlement settings')}
        >
            <Head title={t('Loan and settlement settings')} />
            <form onSubmit={save} className="mx-auto max-w-[1100px] space-y-5 pb-8">
                <Notice tone="amber" icon={AlertTriangle}>{t('These values are placeholders until HR confirms them. Saving this page marks every value on it as confirmed.')}</Notice>

                {groups.map(group => {
                    const keys = Object.keys(meta).filter(k => meta[k]?.group === group);
                    if (!keys.length) return null;
                    const [title, description] = groupTitles[group] ?? [group, ''];
                    return (
                        <Section key={group} title={title}>
                            {description && <p className="-mt-1 mb-4 text-sm text-muted-foreground">{description}</p>}
                            <div className="grid gap-x-6 gap-y-5 md:grid-cols-2">
                                {keys.map(key => {
                                    const m = meta[key];
                                    const s = settings[key];
                                    const [label, help] = labels[key] ?? [key, ''];
                                    const id = `money-${key}`;
                                    const hint = [defaultText(key, m, s), range(m)].filter(Boolean).join(' ');
                                    return (
                                        <div key={key} className="space-y-1.5">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <Label htmlFor={id}>{label}</Label>
                                                {s.is_confirmed
                                                    ? <span className="inline-flex items-center gap-1 text-xs font-medium text-emerald-700 dark:text-emerald-300"><CheckCircle2 className="h-3 w-3" />{t('Confirmed')}</span>
                                                    : <span className="inline-flex items-center gap-1 text-xs font-medium text-amber-700 dark:text-amber-300"><AlertTriangle className="h-3 w-3" />{t('Placeholder, not confirmed by HR')}</span>}
                                            </div>
                                            {m.type === 'flag' ? (
                                                <div className="flex h-10 items-center gap-3">
                                                    <Switch id={id} checked={Boolean(form.data[key])} onCheckedChange={v => form.setData(key, Boolean(v))} aria-label={label} />
                                                    <span className="text-sm">{form.data[key] ? t('On') : t('Off')}</span>
                                                </div>
                                            ) : m.type === 'select' ? (
                                                <select
                                                    id={id} value={String(form.data[key] ?? '')} onChange={e => form.setData(key, e.target.value)}
                                                    className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                                                >
                                                    {(m.options ?? []).map(o => <option key={o} value={o}>{optionLabels[o] ?? o}</option>)}
                                                </select>
                                            ) : (
                                                <Input
                                                    id={id} type="number" inputMode={m.type === 'integer' ? 'numeric' : 'decimal'}
                                                    min={m.min ?? undefined} max={m.max ?? undefined} step={m.type === 'integer' ? 1 : 'any'}
                                                    placeholder={m.nullable ? t('No limit') : undefined}
                                                    required={!m.nullable} value={String(form.data[key] ?? '')} onChange={e => form.setData(key, e.target.value)}
                                                />
                                            )}
                                            <p className="text-xs text-muted-foreground">{help}</p>
                                            <p className="text-xs text-muted-foreground">{hint}</p>
                                            <InputError message={err[key]} />
                                        </div>
                                    );
                                })}
                            </div>
                        </Section>
                    );
                })}

                <div className="flex justify-end"><Button type="submit" disabled={form.processing}>{form.processing ? t('Saving...') : t('Save')}</Button></div>
            </form>
        </AuthenticatedLayout>
    );
}
