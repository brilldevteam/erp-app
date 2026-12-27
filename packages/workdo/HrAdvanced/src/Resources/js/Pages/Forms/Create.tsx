import { useEffect, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Loader2 } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Field, selectClass, useLocalName } from '../../Components/hra-kit';
import { Info, Notice, Section } from '../../Components/leave-kit';
import { BiPair, EmployeeOpt, FormatBox, FormatInfo, AirportOpt, LeaveOpt, LookupMap, SectionDef, SectionValues, SectionView, sectionErrors } from '../../Components/form-kit';
import DateText from '../../Components/DateText';

interface TemplateOpt {
    code: string;
    name_en: string;
    name_ar: string | null;
    number_prefix: string;
    request_section: SectionDef | null;
    conditions_en: string | null;
    conditions_ar: string | null;
    format: FormatInfo | null;
    links_leave: boolean;
    creates_leave: boolean;
}

interface Props {
    templates: TemplateOpt[];
    options: { employees: EmployeeOpt[]; airports: AirportOpt[]; handover_candidates: EmployeeOpt[] };
    defaults: { template: string | null; employee_id: number | null };
    has_stored_signature: boolean;
    permissions: { create: boolean; create_own: boolean };
    [key: string]: unknown;
}

interface LookupReply { lookup: LookupMap; leaves: LeaveOpt[] }

const personLabel = (e: EmployeeOpt) => `${e.employee_no ? `${e.employee_no} - ` : ''}${e.name ?? ''}`;

export default function Create() {
    const { t } = useTranslation();
    const { templates, options, defaults, permissions } = usePage<Props>().props;
    const name = useLocalName();
    useFlashMessages();

    const initialEmployee = defaults.employee_id && options.employees.some(e => e.id === defaults.employee_id)
        ? String(defaults.employee_id)
        : (options.employees.length === 1 ? String(options.employees[0].id) : '');
    const [code, setCode] = useState(defaults.template ?? '');
    const [employeeId, setEmployeeId] = useState(initialEmployee);
    const [values, setValues] = useState<SectionValues>({});
    const [lookup, setLookup] = useState<LookupMap>({});
    const [leaves, setLeaves] = useState<LeaveOpt[]>([]);
    const [loading, setLoading] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const template = templates.find(tpl => tpl.code === code) ?? null;
    const leaveId = String(values.leave_application_id ?? '');
    const returnDate = String(values.actual_return_date ?? '');

    // Fill the employee block (and the leaves to pick from) whenever the form, employee or leave changes.
    useEffect(() => {
        if (!code || !employeeId) { setLookup({}); setLeaves([]); return; }
        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            setLoading(true);
            try {
                const query = new URLSearchParams({ template: code, employee_id: employeeId });
                if (leaveId) query.set('leave_application_id', leaveId);
                if (returnDate) query.set('actual_return_date', returnDate);
                const res = await fetch(`${route('hra.forms.lookup')}?${query.toString()}`, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: controller.signal,
                });
                if (res.ok) {
                    const json: LookupReply = await res.json();
                    setLookup(json.lookup ?? {});
                    setLeaves(json.leaves ?? []);
                } else {
                    setLookup({});
                    setLeaves([]);
                }
            } catch { /* aborted or offline: keep what is shown */ }
            setLoading(false);
        }, 250);
        return () => { controller.abort(); window.clearTimeout(timer); };
    }, [code, employeeId, leaveId, returnDate]);

    const chooseTemplate = (next: string) => { setCode(next); setValues({}); setErrors({}); };
    const chooseEmployee = (next: string) => { setEmployeeId(next); setValues(v => ({ ...v, leave_application_id: '' })); setErrors({}); };

    const save = (e: React.FormEvent) => {
        e.preventDefault();
        if (!template) return;
        setProcessing(true);
        router.post(route('hra.forms.store'), { template: code, employee_id: employeeId || null, data: { request: values } } as never, {
            preserveScroll: true,
            onError: errs => setErrors(errs as Record<string, string>),
            onFinish: () => setProcessing(false),
        });
    };

    const lookupRows: Array<[string, string]> = [
        ['name', t('Name')], ['employee_no', t('Employee number')], ['job_title', t('Job title')], ['department', t('Department')],
        ['establishment', t('Establishment')], ['nationality', t('Nationality')], ['joining_date', t('Joining date')], ['superior_name', t('Direct superior')],
    ];
    const leaveRows: Array<[string, string]> = [['leave_from', t('Leave start')], ['leave_to', t('Leave end')], ['leave_days', t('Leave days')]];
    const shownRows = [...lookupRows, ...(lookup.leave_from ? leaveRows : [])];
    const candidates = options.handover_candidates.filter(c => String(c.id) !== employeeId);
    const handled = new Set(['template', 'employee_id']);
    const otherErrors = Object.entries(errors).filter(([key]) => !handled.has(key) && !key.startsWith('data.'));

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Forms'), url: route('hra.forms.index') }, { label: t('New form') }]}
            pageTitle={t('New form')}
        >
            <Head title={t('New form')} />
            <form onSubmit={save} className="mx-auto grid max-w-[1600px] gap-5 pb-8 lg:grid-cols-[minmax(0,1fr)_340px]">
                <div className="min-w-0 space-y-5">
                    <Section title={t('Which form')}>
                        <div className="grid gap-4 sm:grid-cols-[repeat(2,minmax(0,1fr))]">
                            <Field label={t('Form')} required error={errors.template}>
                                <select className={`${selectClass} h-11`} value={code} onChange={e => chooseTemplate(e.target.value)} required>
                                    <option value="">{t('Select a form')}</option>
                                    {templates.map(tpl => <option key={tpl.code} value={tpl.code}>{name(tpl.name_en, tpl.name_ar)}</option>)}
                                </select>
                            </Field>
                            <Field label={t('Employee')} required error={errors.employee_id}>
                                <select className={`${selectClass} h-11`} value={employeeId} onChange={e => chooseEmployee(e.target.value)} required disabled={!permissions.create && options.employees.length <= 1}>
                                    <option value="">{t('Select an employee')}</option>
                                    {options.employees.map(emp => <option key={emp.id} value={emp.id}>{personLabel(emp)}</option>)}
                                </select>
                            </Field>
                        </div>
                        {otherErrors.length > 0 && (
                            <div className="mt-4"><Notice tone="rose"><ul className="space-y-0.5">{otherErrors.map(([key, message]) => <li key={key}>{message}</li>)}</ul></Notice></div>
                        )}
                    </Section>

                    {template && employeeId && (
                        <Section title={t('Employee details')} actions={loading ? <span className="flex items-center gap-1.5 text-xs text-muted-foreground"><Loader2 className="h-3.5 w-3.5 animate-spin" />{t('Checking...')}</span> : undefined}>
                            <dl className="grid gap-4 sm:grid-cols-[repeat(2,minmax(0,1fr))] lg:grid-cols-[repeat(4,minmax(0,1fr))]">
                                {shownRows.map(([key, label]) => (
                                    <Info key={key} label={label}>
                                        {lookup[key] === null || lookup[key] === undefined || lookup[key] === ''
                                            ? null
                                            : /^\d{4}-\d{2}-\d{2}$/.test(String(lookup[key])) ? <DateText value={String(lookup[key])} /> : <bdi>{String(lookup[key])}</bdi>}
                                    </Info>
                                ))}
                            </dl>
                        </Section>
                    )}

                    {template && template.request_section && (
                        <SectionView
                            section={template.request_section}
                            values={values}
                            ctx={{ employees: candidates, airports: options.airports, leaves, lookup }}
                            editable
                            locked={false}
                            signature={null}
                            errors={sectionErrors(errors, 'request')}
                            onChange={setValues}
                        />
                    )}
                    {template && !template.request_section && <Notice>{t('This form has nothing to fill in yet. Save the draft to continue.')}</Notice>}

                    {template && (
                        <div className="space-y-3">
                            <p className="text-sm text-muted-foreground">
                                {template.creates_leave || template.links_leave
                                    ? t('Save the draft first. On the next page you can attach files, sign and submit the form.')
                                    : t('Save the draft first. On the next page you can sign and submit the form.')}
                            </p>
                            <div className="flex flex-wrap justify-end gap-2">
                                <Button type="button" variant="outline" className="h-11" asChild><Link href={route('hra.forms.index')}>{t('Cancel')}</Link></Button>
                                <Button type="submit" className="h-11" disabled={processing || !employeeId}>{processing ? t('Saving...') : t('Save draft')}</Button>
                            </div>
                        </div>
                    )}
                </div>

                <aside className="min-w-0 space-y-4 lg:sticky lg:top-4 lg:self-start">
                    <Section title={t('About this form')}>
                        {!template && <p className="text-sm text-muted-foreground">{t('Choose a form to see its format and conditions.')}</p>}
                        {template && (
                            <div className="space-y-4">
                                <p className="text-sm font-medium"><BiPair en={template.name_en} ar={template.name_ar} /></p>
                                <p className="text-xs text-muted-foreground">{t('Request numbers start with')} <bdi dir="ltr" className="font-medium">{template.number_prefix}</bdi></p>
                                {template.format && <FormatBox format={template.format} />}
                                {(template.conditions_en || template.conditions_ar) && (
                                    <details className="rounded-xl border p-3 text-sm">
                                        <summary className="min-h-6 cursor-pointer font-medium">{t('Conditions')}</summary>
                                        <div className="mt-3 space-y-3">
                                            {template.conditions_en && <p dir="ltr" className="whitespace-pre-wrap text-start text-xs leading-relaxed">{template.conditions_en}</p>}
                                            {template.conditions_ar && <p dir="rtl" className="whitespace-pre-wrap text-start text-xs leading-relaxed">{template.conditions_ar}</p>}
                                        </div>
                                    </details>
                                )}
                            </div>
                        )}
                    </Section>
                </aside>
            </form>
        </AuthenticatedLayout>
    );
}
