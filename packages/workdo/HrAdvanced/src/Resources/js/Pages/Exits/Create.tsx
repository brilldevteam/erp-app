import { useMemo, useState } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Checkbox } from '@/components/ui/checkbox';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Field, Opt, selectClass, todayIso, useLocalName } from '../../Components/hra-kit';
import { Notice, Section } from '../../Components/leave-kit';
import { SignaturePad, SignatureValue, initialSignature, signaturePayload, signatureReady } from '../../Components/form-kit';
import { ExitEmployeeOpt, personLabel, useExitTypeLabels, useOutcomeLabels } from '../../Components/exit-kit';

interface ResignationOpt { id: number; employee_id: number; employee_no: string | null; employee_name: string | null; last_working_date: string | null; reason: string | null }
interface TerminationOpt { id: number; employee_id: number; employee_no: string | null; employee_name: string | null; termination_date: string | null; reason: string | null }

interface Props {
    options: { employees: ExitEmployeeOpt[]; airports: Opt[]; types: string[]; outcomes: string[]; resignations: ResignationOpt[]; terminations: TerminationOpt[] };
    defaults: { employee_id: number | null; exit_type: string | null; request_date: string; last_working_day: string | null; reason: string | null; resignation_id: number | null; termination_id: number | null };
    has_stored_signature: boolean;
    settings: { clearance_open_days_before: number | null; clearance_sla_days: number | null };
    [key: string]: unknown;
}

export default function Create() {
    const { t } = useTranslation();
    const { options, defaults, has_stored_signature: hasStored, settings } = usePage<Props>().props;
    const name = useLocalName();
    const types = useExitTypeLabels();
    const outcomes = useOutcomeLabels();
    useFlashMessages();

    const [filter, setFilter] = useState('');
    const [sig, setSig] = useState<SignatureValue>(initialSignature(hasStored));
    const form = useForm({
        employee_id: defaults.employee_id ? String(defaults.employee_id) : '',
        resignation_id: defaults.resignation_id ? String(defaults.resignation_id) : '',
        termination_id: defaults.termination_id ? String(defaults.termination_id) : '',
        exit_type: defaults.exit_type ?? '',
        residence_outcome: '',
        request_date: defaults.request_date || todayIso(),
        last_working_day: defaults.last_working_day ?? '',
        reason: defaults.reason ?? '',
        destination: '',
        airport_id: '',
        hr_notes: '',
        create_form: true,
        submit: false,
    });
    const errors = form.errors as Record<string, string | undefined>;
    const data = form.data;

    const employees = useMemo(() => {
        const needle = filter.trim().toLowerCase();
        const list = needle ? options.employees.filter(e => personLabel(e).toLowerCase().includes(needle)) : options.employees;
        const chosen = options.employees.find(e => String(e.id) === data.employee_id);
        return chosen && !list.includes(chosen) ? [chosen, ...list] : list;
    }, [filter, options.employees, data.employee_id]);

    const prefillValue = data.resignation_id ? `resignation:${data.resignation_id}` : data.termination_id ? `termination:${data.termination_id}` : '';
    const hasPrefill = options.resignations.length > 0 || options.terminations.length > 0;
    const prefill = (value: string) => {
        const [kind, id] = value.split(':');
        const row = kind === 'resignation' ? options.resignations.find(r => String(r.id) === id) : kind === 'termination' ? options.terminations.find(r => String(r.id) === id) : null;
        if (!row) { form.setData(d => ({ ...d, resignation_id: '', termination_id: '' })); return; }
        const day = 'last_working_date' in row ? row.last_working_date : row.termination_date;
        form.setData(d => ({
            ...d, employee_id: String(row.employee_id), exit_type: kind, last_working_day: day ?? d.last_working_day, reason: row.reason ?? d.reason,
            resignation_id: kind === 'resignation' ? String(row.id) : '', termination_id: kind === 'termination' ? String(row.id) : '',
        }));
    };

    const needsOutcome = data.submit;
    const ready = Boolean(data.employee_id && data.exit_type && data.last_working_day)
        && (!needsOutcome || (data.residence_outcome !== '' && signatureReady(sig)));

    const save = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform(d => ({
            ...d,
            employee_id: d.employee_id || null, resignation_id: d.resignation_id || null, termination_id: d.termination_id || null,
            residence_outcome: d.residence_outcome || null, airport_id: d.airport_id || null,
            ...(d.submit ? signaturePayload(sig) : {}),
        }));
        form.post(route('hra.exits.store'), { preserveScroll: true });
    };

    const handled = new Set(['employee_id', 'exit_type', 'residence_outcome', 'request_date', 'last_working_day', 'reason', 'destination', 'airport_id', 'hr_notes', 'signature_data', 'use_stored_signature']);
    const other = Object.entries(errors).filter(([key, value]) => !handled.has(key) && value);

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Exit cases'), url: route('hra.exits.index') }, { label: t('New exit case') }]}
            pageTitle={t('New exit case')}
        >
            <Head title={t('New exit case')} />
            <form onSubmit={save} className="mx-auto grid max-w-[1600px] gap-5 pb-8 lg:grid-cols-[minmax(0,1fr)_340px]">
                <div className="min-w-0 space-y-5">
                    {hasPrefill && (
                        <Section title={t('Start from an existing record')}>
                            <Field label={t('Resignation or termination')} hint={t('Optional. The employee, dates and reason are filled in for you.')}>
                                <select className={`${selectClass} h-11`} value={prefillValue} onChange={e => prefill(e.target.value)}>
                                    <option value="">{t('None')}</option>
                                    {options.resignations.length > 0 && (
                                        <optgroup label={t('Resignations')}>
                                            {options.resignations.map(r => <option key={`r${r.id}`} value={`resignation:${r.id}`}>{personLabel({ employee_no: r.employee_no, name: r.employee_name })}{r.last_working_date ? ` (${r.last_working_date})` : ''}</option>)}
                                        </optgroup>
                                    )}
                                    {options.terminations.length > 0 && (
                                        <optgroup label={t('Terminations')}>
                                            {options.terminations.map(r => <option key={`t${r.id}`} value={`termination:${r.id}`}>{personLabel({ employee_no: r.employee_no, name: r.employee_name })}{r.termination_date ? ` (${r.termination_date})` : ''}</option>)}
                                        </optgroup>
                                    )}
                                </select>
                            </Field>
                        </Section>
                    )}

                    <Section title={t('Employee and exit')}>
                        {other.length > 0 && <div className="mb-4"><Notice tone="rose"><ul className="space-y-0.5">{other.map(([key, message]) => <li key={key}>{message}</li>)}</ul></Notice></div>}
                        <div className="grid gap-4 sm:grid-cols-[repeat(2,minmax(0,1fr))]">
                            <div className="space-y-2 sm:col-span-2">
                                <Field label={t('Employee')} required error={errors.employee_id}>
                                    <Input type="search" className="h-11" value={filter} onChange={e => setFilter(e.target.value)} placeholder={t('Type to find an employee')} aria-label={t('Find an employee')} />
                                    <select className={`${selectClass} h-11`} value={data.employee_id} onChange={e => form.setData('employee_id', e.target.value)} required aria-label={t('Employee')}>
                                        <option value="">{t('Select an employee')}</option>
                                        {employees.map(e => <option key={e.id} value={e.id}>{personLabel(e)}</option>)}
                                    </select>
                                </Field>
                                {options.employees.length === 0 && <p className="text-xs text-muted-foreground">{t('Every active employee already has an open exit case.')}</p>}
                            </div>
                            <Field label={t('Exit type')} required error={errors.exit_type}>
                                <select className={`${selectClass} h-11`} value={data.exit_type} onChange={e => form.setData('exit_type', e.target.value)} required>
                                    <option value="">{t('Select an exit type')}</option>
                                    {options.types.map(v => <option key={v} value={v}>{types[v] ?? v}</option>)}
                                </select>
                            </Field>
                            <Field label={t('Residence permit outcome')} required={data.submit} error={errors.residence_outcome} hint={t('Needed to submit the cancellation request.')}>
                                <select className={`${selectClass} h-11`} value={data.residence_outcome} onChange={e => form.setData('residence_outcome', e.target.value)}>
                                    <option value="">{t('Not decided yet')}</option>
                                    {options.outcomes.map(v => <option key={v} value={v}>{outcomes[v] ?? v}</option>)}
                                </select>
                            </Field>
                            <Field label={t('Request date')} error={errors.request_date}>
                                <Input type="date" className="h-11" value={data.request_date} onChange={e => form.setData('request_date', e.target.value)} />
                            </Field>
                            <Field label={t('Last working day')} required error={errors.last_working_day}>
                                <Input type="date" className="h-11" value={data.last_working_day} onChange={e => form.setData('last_working_day', e.target.value)} required />
                            </Field>
                            <Field label={t('Destination')} error={errors.destination}>
                                <Input className="h-11" maxLength={190} value={data.destination} onChange={e => form.setData('destination', e.target.value)} />
                            </Field>
                            <Field label={t('Airport')} error={errors.airport_id}>
                                <select className={`${selectClass} h-11`} value={data.airport_id} onChange={e => form.setData('airport_id', e.target.value)}>
                                    <option value="">{t('Select an airport')}</option>
                                    {options.airports.map(a => <option key={a.id} value={a.id}>{name(a.name_en, a.name_ar)}</option>)}
                                </select>
                            </Field>
                            <Field label={t('Reason')} error={errors.reason} className="sm:col-span-2">
                                <Textarea rows={3} maxLength={2000} value={data.reason} onChange={e => form.setData('reason', e.target.value)} />
                            </Field>
                            <Field label={t('HR notes')} error={errors.hr_notes} className="sm:col-span-2">
                                <Textarea rows={2} maxLength={2000} value={data.hr_notes} onChange={e => form.setData('hr_notes', e.target.value)} />
                            </Field>
                        </div>
                    </Section>

                    <Section title={t('Contract cancellation form')}>
                        <div className="space-y-3">
                            <label className="flex min-h-11 items-start gap-3 text-sm">
                                <Checkbox className="mt-0.5" checked={data.create_form || data.submit} disabled={data.submit} onCheckedChange={v => form.setData('create_form', Boolean(v))} />
                                <span>{t('Also create the contract cancellation form as a draft')}</span>
                            </label>
                            <label className="flex min-h-11 items-start gap-3 text-sm">
                                <Checkbox className="mt-0.5" checked={data.submit} onCheckedChange={v => form.setData('submit', Boolean(v))} />
                                <span>
                                    {t('Submit the cancellation request now, on behalf of the employee')}
                                    <span className="mt-0.5 block text-xs text-muted-foreground">{t('The chain starts with the department head. Your signature is attached.')}</span>
                                </span>
                            </label>
                            {data.submit && (
                                <div className="space-y-1.5 rounded-xl border p-3">
                                    <p className="text-sm font-medium">{t('Your signature')}</p>
                                    <SignaturePad value={sig} onChange={setSig} hasStored={hasStored} error={errors.signature_data ?? errors.use_stored_signature} />
                                </div>
                            )}
                        </div>
                    </Section>

                    <div className="flex flex-wrap justify-end gap-2">
                        <Button type="button" variant="outline" className="h-11" asChild><Link href={route('hra.exits.index')}>{t('Cancel')}</Link></Button>
                        <Button type="submit" className="h-11" disabled={form.processing || !ready}>{form.processing ? t('Saving...') : data.submit ? t('Create and submit') : t('Create exit case')}</Button>
                    </div>
                </div>

                <aside className="min-w-0 space-y-4 lg:sticky lg:top-4 lg:self-start">
                    <Section title={t('What happens next')}>
                        <ol className="list-decimal space-y-2 ps-5 text-sm text-muted-foreground">
                            <li>{t('The cancellation request is approved.')}</li>
                            <li>{settings.clearance_open_days_before !== null ? t('The clearance opens :n days before the last working day.').replace(':n', String(settings.clearance_open_days_before)) : t('The clearance opens before the last working day.')}</li>
                            <li>{settings.clearance_sla_days !== null ? t('Each department has :n days to finish its checklist.').replace(':n', String(settings.clearance_sla_days)) : t('Each department finishes its checklist.')}</li>
                            <li>{t('HR calculates the final settlement and sends it for approval.')}</li>
                            <li>{t('The case is closed and the employee status is updated.')}</li>
                        </ol>
                    </Section>
                </aside>
            </form>
        </AuthenticatedLayout>
    );
}
