import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Banknote, Briefcase, ChevronDown, GraduationCap, Landmark, Lock, Palmtree, Phone, UserRound, type LucideIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { DatePicker } from '@/components/ui/date-picker';
import InputError from '@/components/ui/input-error';
import { useEmployeeStatusLabel } from '../../Components/StatusBadge';
import { useLocalizedName } from '../../Components/LocalizedName';
import { formatMoney, type EmployeePayload, type FormOptions, type Opt } from './types';

/** Fields that are hidden, read-only and never sent without the view-hra-sensitive-data permission. */
const SENSITIVE_KEYS = ['qid_number', 'iban', 'account_number', 'basic_salary', 'contract_salary', 'old_salary', 'increment_amount', 'accommodation_allowance', 'transport_allowance', 'other_allowance', 'mobile_allowance'];

type FormValues = Record<string, string | boolean>;

const text = (v: unknown) => (v === null || v === undefined ? '' : String(v));

function initialData(e: EmployeePayload | undefined, generatedNo: string | undefined, sensitive: boolean): FormValues {
    const money = (v: unknown) => (sensitive ? text(v) : '');
    return {
        employee_no: e ? e.identity.employee_no : generatedNo ?? '',
        name: text(e?.identity.name), name_ar: text(e?.identity.name_ar), file_no: text(e?.identity.file_no), salary_no: text(e?.identity.salary_no),
        gender: text(e?.identity.gender), date_of_birth: text(e?.identity.date_of_birth), qid_number: money(e?.identity.qid_number), nationality_id: text(e?.identity.nationality_id),
        establishment_id: text(e?.placement.establishment_id), work_location_id: text(e?.placement.work_location_id), job_title_id: text(e?.placement.job_title_id),
        id_profession_id: text(e?.placement.id_profession_id), grade_id: text(e?.placement.grade_id), branch_id: text(e?.placement.branch_id),
        department_id: text(e?.placement.department_id), designation_id: text(e?.placement.designation_id), superior_employee_id: text(e?.placement.superior_employee_id),
        date_of_joining: text(e?.placement.date_of_joining), status: e?.placement.status ?? 'working', exit_permission: text(e?.placement.exit_permission), notes: text(e?.placement.notes),
        basic_salary: money(e?.salary.basic_salary), accommodation_allowance: money(e?.salary.accommodation_allowance), transport_allowance: money(e?.salary.transport_allowance),
        other_allowance: money(e?.salary.other_allowance), mobile_allowance: money(e?.salary.mobile_allowance), contract_salary: money(e?.salary.contract_salary),
        salary_as_per_contract: e?.salary.salary_as_per_contract ?? true, last_contract_date: text(e?.salary.last_contract_date), probation_end_date: text(e?.salary.probation_end_date), old_salary: money(e?.salary.old_salary),
        last_increment_date: text(e?.salary.last_increment_date), increment_amount: money(e?.salary.increment_amount),
        education: text(e?.education_nda.education), nda_signed: e?.education_nda.nda_signed ?? false, nda_date: text(e?.education_nda.nda_date),
        email: e?.email_is_placeholder ? '' : text(e?.contact.email), mobile_no: text(e?.contact.mobile_no), emergency_contact_name: text(e?.contact.emergency_contact_name),
        emergency_contact_relationship: text(e?.contact.emergency_contact_relationship), emergency_contact_number: text(e?.contact.emergency_contact_number),
        last_vacation_date: text(e?.leave.last_vacation_date), last_rejoin_date: text(e?.leave.last_rejoin_date), annual_leave_days: text(e?.leave.annual_leave_days),
        air_ticket_destination: text(e?.leave.air_ticket_destination), air_ticket_as_per_contract: e?.leave.air_ticket_as_per_contract ?? true,
        iban: money(e?.banking.iban), bank_name: text(e?.banking.bank_name), account_holder_name: text(e?.banking.account_holder_name),
        account_number: money(e?.banking.account_number), bank_identifier_code: text(e?.banking.bank_identifier_code), bank_branch: text(e?.banking.bank_branch),
    };
}

const GROUPS: Record<string, string[]> = {
    identity: ['employee_no', 'name', 'name_ar', 'file_no', 'salary_no', 'gender', 'date_of_birth', 'qid_number', 'nationality_id'],
    placement: ['establishment_id', 'work_location_id', 'job_title_id', 'id_profession_id', 'grade_id', 'branch_id', 'department_id', 'designation_id', 'superior_employee_id', 'date_of_joining', 'status', 'exit_permission', 'notes'],
    salary: ['basic_salary', 'accommodation_allowance', 'transport_allowance', 'other_allowance', 'mobile_allowance', 'contract_salary', 'salary_as_per_contract', 'last_contract_date', 'probation_end_date', 'old_salary', 'last_increment_date', 'increment_amount'],
    education: ['education', 'nda_signed', 'nda_date'],
    contact: ['email', 'mobile_no', 'emergency_contact_name', 'emergency_contact_relationship', 'emergency_contact_number'],
    leave: ['last_vacation_date', 'last_rejoin_date', 'annual_leave_days', 'air_ticket_destination', 'air_ticket_as_per_contract'],
    banking: ['iban', 'bank_name', 'account_holder_name', 'account_number', 'bank_identifier_code', 'bank_branch'],
};

function Section({ title, icon: Icon, open, onToggle, errorCount, children }: { title: string; icon: LucideIcon; open: boolean; onToggle: () => void; errorCount: number; children: ReactNode }) {
    const { t } = useTranslation();
    return (
        <Card className="overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
            <button type="button" onClick={onToggle} aria-expanded={open} className="flex w-full items-center gap-3 px-5 py-4 text-start focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary">
                <span className="rounded-lg bg-primary/10 p-2 text-primary"><Icon className="h-4 w-4" /></span>
                <span className="flex-1 font-semibold">{title}</span>
                {errorCount > 0 && <span className="rounded-full bg-rose-100 dark:bg-rose-950/50 px-2 py-0.5 text-xs font-semibold text-rose-700 dark:text-rose-300">{errorCount} {t('errors')}</span>}
                <ChevronDown className={`h-4 w-4 text-muted-foreground transition-transform ${open ? 'rotate-180' : ''}`} />
            </button>
            {open && <div className="grid gap-4 border-t p-5 sm:grid-cols-2 xl:grid-cols-3">{children}</div>}
        </Card>
    );
}

interface InputOptions { required?: boolean; type?: string; readOnly?: boolean; original?: unknown; ltr?: boolean; step?: string }

export default function EmployeeForm({ mode, employee, options, sensitive, generatedEmployeeNo }: {
    mode: 'create' | 'edit'; employee?: EmployeePayload; options: FormOptions; sensitive: boolean; generatedEmployeeNo?: string;
}) {
    const { t } = useTranslation();
    const name = useLocalizedName();
    const statusLabel = useEmployeeStatusLabel();
    const form = useForm<FormValues>(initialData(employee, generatedEmployeeNo, sensitive));
    const { data, setData, errors, processing } = form;
    const [open, setOpen] = useState<Record<string, boolean>>(() => Object.fromEntries(Object.keys(GROUPS).map(g => [g, true])));
    const err = errors as Record<string, string | undefined>;
    const str = (key: string) => String(data[key] ?? '');
    const bool = (key: string) => Boolean(data[key]);
    const errorCount = (group: string) => GROUPS[group].filter(key => err[key]).length;

    // A section with a validation error opens by itself so the message is never hidden.
    useEffect(() => {
        const withErrors = Object.keys(GROUPS).filter(group => errorCount(group) > 0);
        if (withErrors.length) setOpen(prev => ({ ...prev, ...Object.fromEntries(withErrors.map(g => [g, true])) }));
    }, [errors]);
    const toggle = (group: string) => setOpen(prev => ({ ...prev, [group]: !prev[group] }));

    // Masked value shown (read-only) when the user may not see sensitive data.
    const lockedValue = (key: string, original: unknown) => (!sensitive && SENSITIVE_KEYS.includes(key) ? text(original) : null);

    const field = (key: string, label: string, content: ReactNode, required = false, wide = false) => (
        <div className={`space-y-1.5 ${wide ? 'sm:col-span-2 xl:col-span-3' : ''}`}>
            <Label htmlFor={key} required={required}>{label}</Label>
            {content}
            <InputError message={err[key]} />
        </div>
    );
    const input = (key: string, label: string, opts: InputOptions = {}) => {
        const locked = lockedValue(key, opts.original);
        return field(key, label, (
            <div className="relative">
                <Input id={key} type={opts.type ?? 'text'} step={opts.step} min={opts.type === 'number' ? 0 : undefined} dir={opts.ltr ? 'ltr' : undefined}
                    value={locked ?? str(key)} readOnly={opts.readOnly} disabled={locked !== null} onChange={e => setData(key, e.target.value)}
                    aria-invalid={Boolean(err[key])} className={`${opts.ltr ? 'text-start' : ''} ${locked !== null ? 'pe-9' : ''}`} />
                {locked !== null && <Lock className="pointer-events-none absolute end-3 top-3 h-4 w-4 text-muted-foreground" aria-hidden />}
            </div>
        ), opts.required);
    };
    const money = (key: string, label: string, original: unknown) => input(key, label, { type: 'number', step: '0.01', original, ltr: true });
    const date = (key: string, label: string) => field(key, label, <DatePicker id={key} value={str(key)} onChange={v => setData(key, v)} placeholder={t('Select date')} showYearDropdown showMonthDropdown />);
    const select = (key: string, label: string, list: Array<[string, string]>, opts: { required?: boolean; none?: boolean } = {}) => field(key, label, (
        <select id={key} value={str(key)} onChange={e => setData(key, e.target.value)} aria-invalid={Boolean(err[key])} className="h-10 w-full rounded-md border border-input bg-background px-3 text-sm focus:border-primary focus:outline-none">
            {opts.none !== false && <option value="">{t('Not set')}</option>}
            {list.map(([value, optionLabel]) => <option key={value} value={value}>{optionLabel}</option>)}
        </select>
    ), opts.required);
    const toOptions = (list: Opt[]): Array<[string, string]> => list.map(o => [String(o.id), name(o)]);
    const toggleField = (key: string, label: string) => (
        <div className="space-y-1.5">
            <div className="flex h-10 items-center justify-between gap-3 rounded-md border px-3 sm:mt-[1.375rem]">
                <Label htmlFor={key}>{label}</Label>
                <Switch id={key} checked={bool(key)} onCheckedChange={v => setData(key, v)} />
            </div>
            <InputError message={err[key]} />
        </div>
    );

    // Dependent dropdowns: work location by establishment, department by branch, designation by department.
    const establishment = str('establishment_id');
    const locations = options.masters.work_location.filter(o => !establishment || !o.establishment_id || String(o.establishment_id) === establishment);
    const departments = options.departments.filter(d => !str('branch_id') || String(d.branch_id) === str('branch_id'));
    const designations = options.designations.filter(d => !str('department_id') || String(d.department_id) === str('department_id'));
    const superiors = options.employees.filter(e => !employee || e.id !== employee.id);

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.transform(values => {
            const out = { ...values };
            if (!sensitive) SENSITIVE_KEYS.forEach(key => { delete out[key]; });
            if (mode === 'edit') delete out.employee_no;
            return out;
        });
        if (mode === 'create') form.post(route('hra.employees.store'));
        else if (employee) form.put(route('hra.employees.update', employee.id));
    };

    const total = ['basic_salary', 'accommodation_allowance', 'transport_allowance', 'other_allowance', 'mobile_allowance'].reduce((sum, key) => sum + (Number(data[key]) || 0), 0);
    const cancel = () => router.visit(employee ? route('hra.employees.show', employee.id) : route('hra.employees.index'));

    return (
        <form onSubmit={submit} className="space-y-4" noValidate>
            {!sensitive && <p className="flex items-center gap-2 rounded-xl border border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 px-4 py-3 text-sm text-amber-800 dark:text-amber-200"><Lock className="h-4 w-4 shrink-0" />{t('You do not have permission to see or change identity numbers, bank details and salary figures. They are hidden.')}</p>}
            {mode === 'edit' && employee?.email_is_placeholder && <p className="rounded-xl border border-blue-200 dark:border-blue-800/60 bg-blue-50/70 dark:bg-blue-950/40 px-4 py-3 text-sm text-blue-800 dark:text-blue-200">{t('This employee has no real email yet. Enter one to replace the placeholder address.')}</p>}

            <Section title={t('Identity')} icon={UserRound} open={open.identity} onToggle={() => toggle('identity')} errorCount={errorCount('identity')}>
                {input('employee_no', t('Employee no'), { required: true, readOnly: mode === 'edit', ltr: true })}
                {input('name', t('Name (English)'), { required: true })}
                {input('name_ar', t('Name (Arabic)'))}
                {input('file_no', t('File no'), { ltr: true })}
                {input('salary_no', t('Salary no'), { ltr: true })}
                {select('gender', t('Gender'), [['Male', t('Male')], ['Female', t('Female')]])}
                {date('date_of_birth', t('Date of birth'))}
                {input('qid_number', t('QID number'), { original: employee?.identity.qid_number, ltr: true })}
                {select('nationality_id', t('Nationality'), toOptions(options.masters.nationality))}
            </Section>

            <Section title={t('Placement')} icon={Briefcase} open={open.placement} onToggle={() => toggle('placement')} errorCount={errorCount('placement')}>
                {select('establishment_id', t('Establishment'), toOptions(options.establishments))}
                {select('work_location_id', t('Work location'), toOptions(locations))}
                {select('job_title_id', t('Job title'), toOptions(options.masters.job_title))}
                {select('id_profession_id', t('Profession on ID card'), toOptions(options.masters.id_profession))}
                {select('grade_id', t('Grade'), toOptions(options.masters.grade))}
                {select('branch_id', t('Branch'), options.branches.map(b => [String(b.id), b.branch_name]))}
                {select('department_id', t('Department'), departments.map(d => [String(d.id), d.department_name]))}
                {select('designation_id', t('Designation'), designations.map(d => [String(d.id), d.designation_name]))}
                {select('superior_employee_id', t('Direct superior'), superiors.map(e => [String(e.id), `${e.employee_no} - ${e.name ?? ''}`]))}
                {date('date_of_joining', t('Joining date'))}
                {select('status', t('Status'), options.statuses.map(s => [s, statusLabel(s)]), { none: false })}
                {input('exit_permission', t('Exit permission'))}
                {field('notes', t('Notes'), <Textarea id="notes" rows={3} value={str('notes')} onChange={e => setData('notes', e.target.value)} />, false, true)}
            </Section>

            <Section title={t('Salary')} icon={Banknote} open={open.salary} onToggle={() => toggle('salary')} errorCount={errorCount('salary')}>
                {money('basic_salary', t('Basic salary'), employee?.salary.basic_salary)}
                {money('accommodation_allowance', t('Accommodation allowance'), employee?.salary.accommodation_allowance)}
                {money('transport_allowance', t('Transport allowance'), employee?.salary.transport_allowance)}
                {money('other_allowance', t('Other allowance'), employee?.salary.other_allowance)}
                {money('mobile_allowance', t('Mobile allowance'), employee?.salary.mobile_allowance)}
                <div className="space-y-1.5">
                    <Label>{t('Total salary')}</Label>
                    <div className="flex h-10 items-center rounded-md border bg-muted/40 px-3 text-sm font-semibold tabular-nums"><bdi>{sensitive ? formatMoney(total) : formatMoney(employee?.salary.total_salary ?? null)}</bdi></div>
                </div>
                {money('contract_salary', t('Contract salary'), employee?.salary.contract_salary)}
                {toggleField('salary_as_per_contract', t('Salary as per contract'))}
                {date('last_contract_date', t('Last contract date'))}
                {date('probation_end_date', t('Probation end date'))}
                {money('old_salary', t('Old salary'), employee?.salary.old_salary)}
                {date('last_increment_date', t('Last increment date'))}
                {money('increment_amount', t('Increment amount'), employee?.salary.increment_amount)}
                {mode === 'edit' && (
                    <div className="space-y-1.5">
                        <Label>{t('Increment %')}</Label>
                        <div className="flex h-10 items-center rounded-md border bg-muted/40 px-3 text-sm tabular-nums">{sensitive && employee?.salary.increment_percentage != null ? <span dir="ltr">{employee.salary.increment_percentage}%</span> : '-'}</div>
                    </div>
                )}
            </Section>

            <Section title={t('Education and NDA')} icon={GraduationCap} open={open.education} onToggle={() => toggle('education')} errorCount={errorCount('education')}>
                {input('education', t('Education'))}
                {toggleField('nda_signed', t('NDA signed'))}
                {date('nda_date', t('NDA date'))}
            </Section>

            <Section title={t('Contact')} icon={Phone} open={open.contact} onToggle={() => toggle('contact')} errorCount={errorCount('contact')}>
                {input('email', t('Email'), { type: 'email', ltr: true })}
                {input('mobile_no', t('Mobile'), { ltr: true })}
                {input('emergency_contact_name', t('Emergency contact name'))}
                {input('emergency_contact_relationship', t('Emergency contact relationship'))}
                {input('emergency_contact_number', t('Emergency contact number'), { ltr: true })}
            </Section>

            <Section title={t('Leave settings')} icon={Palmtree} open={open.leave} onToggle={() => toggle('leave')} errorCount={errorCount('leave')}>
                {date('last_vacation_date', t('Last vacation date'))}
                {date('last_rejoin_date', t('Last re-joining date'))}
                {input('annual_leave_days', t('Annual leave days'), { type: 'number', ltr: true })}
                {input('air_ticket_destination', t('Air ticket destination'))}
                {toggleField('air_ticket_as_per_contract', t('Air ticket as per contract'))}
            </Section>

            <Section title={t('Banking')} icon={Landmark} open={open.banking} onToggle={() => toggle('banking')} errorCount={errorCount('banking')}>
                {input('iban', t('IBAN'), { original: employee?.banking.iban, ltr: true })}
                {input('bank_name', t('Bank name'))}
                {input('account_holder_name', t('Account holder name'))}
                {input('account_number', t('Account number'), { original: employee?.banking.account_number, ltr: true })}
                {input('bank_identifier_code', t('Bank identifier code'), { ltr: true })}
                {input('bank_branch', t('Bank branch'))}
            </Section>

            <div className="flex flex-wrap justify-end gap-2">
                <Button type="button" variant="outline" onClick={cancel}>{t('Cancel')}</Button>
                <Button type="submit" disabled={processing}>{mode === 'create' ? t('Create employee') : t('Save changes')}</Button>
            </div>
        </form>
    );
}
