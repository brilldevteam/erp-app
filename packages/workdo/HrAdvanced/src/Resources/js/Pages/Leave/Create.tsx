import { useEffect, useState } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Plus, Trash2 } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Field, Opt, selectClass, useLocalName } from '../../Components/hra-kit';
import { BalanceSummary, Notice, PersonOpt, PolicyRow, Section, num, useKindLabels, useTicketLabels, useWarningLabel } from '../../Components/leave-kit';

interface Props {
    options: {
        kinds: string[];
        employees: Array<PersonOpt & { gender: string | null }>;
        airports: Opt[];
        ticket_options: string[];
        policies: PolicyRow[];
        conditions_required_kinds: string[];
        handover_required_kinds: string[];
    };
    defaults: { employee_id: number | null };
    permissions: { create: boolean };
    [key: string]: unknown;
}

interface Preview {
    ok: boolean;
    errors: Record<string, string>;
    policy: PolicyRow | null;
    days: number;
    excess_annual_days: number;
    available: number | null;
    annual_available: number | null;
    balance: BalanceSummary | null;
    warnings: string[];
    handover_candidates: PersonOpt[];
}

const TRAVEL_KINDS = ['annual', 'business', 'emergency', 'hajj', 'omrah', 'maternity', 'unpaid'];
const TICKET_KINDS = ['annual', 'business', 'hajj', 'omrah'];

export default function Create() {
    const { t } = useTranslation();
    const { options, defaults } = usePage<Props>().props;
    const name = useLocalName();
    const kinds = useKindLabels();
    const tickets = useTicketLabels();
    const warningLabel = useWarningLabel();
    useFlashMessages();

    const { data, setData, post, processing, errors, transform } = useForm<{
        employee_id: string; kind: string; start_date: string; end_date: string; is_half_day: boolean; half_day_type: string; undertime_hours: string;
        with_permission: boolean; reason: string; handover_to_employee_id: string; handover_items: Array<{ label: string; department: string }>;
        last_working_day: string; destination_country: string; destination_airport_id: string; address_abroad: string; phone_abroad: string;
        address_local: string; phone_local: string; ticket_option: string; ticket_allowance_amount: string; conditions_accepted: boolean;
        medical_certificate: File | null;
    }>({
        employee_id: defaults.employee_id ? String(defaults.employee_id) : '',
        kind: options.kinds.includes('annual') ? 'annual' : (options.kinds[0] ?? ''),
        start_date: '', end_date: '', is_half_day: false, half_day_type: 'before', undertime_hours: '',
        with_permission: false, reason: '', handover_to_employee_id: '', handover_items: [],
        last_working_day: '', destination_country: '', destination_airport_id: '', address_abroad: '', phone_abroad: '',
        address_local: '', phone_local: '', ticket_option: '', ticket_allowance_amount: '', conditions_accepted: false,
        medical_certificate: null,
    });

    const [preview, setPreview] = useState<Preview | null>(null);
    const [loading, setLoading] = useState(false);

    // Ask the server what the rules say whenever employee, kind, dates or hours change.
    useEffect(() => {
        if (!data.employee_id || !data.kind) { setPreview(null); return; }
        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            setLoading(true);
            try {
                const query = new URLSearchParams({
                    employee_id: data.employee_id, kind: data.kind, start_date: data.start_date, end_date: data.end_date,
                    is_half_day: data.is_half_day ? '1' : '0', undertime_hours: data.undertime_hours,
                });
                const res = await fetch(`${route('hra.leave.preview')}?${query.toString()}`, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: controller.signal,
                });
                if (res.ok) setPreview(await res.json());
            } catch { /* aborted or offline: keep the last preview */ }
            setLoading(false);
        }, 350);
        return () => { controller.abort(); window.clearTimeout(timer); };
    }, [data.employee_id, data.kind, data.start_date, data.end_date, data.is_half_day, data.undertime_hours]);

    const kind = data.kind;
    const policy = preview?.policy ?? options.policies.find(p => p.kind === kind && p.is_default) ?? null;
    const needsHandover = options.handover_required_kinds.includes(kind);
    const needsConditions = options.conditions_required_kinds.includes(kind);
    const isUndertime = kind === 'undertime';
    const singleDay = isUndertime || data.is_half_day;
    const showTravel = TRAVEL_KINDS.includes(kind);
    const showTicket = TICKET_KINDS.includes(kind);
    const showCertificate = Boolean(policy?.requires_attachment) || kind === 'sick' || kind === 'maternity';
    const err = (field: string) => (errors as Record<string, string | undefined>)[field] ?? preview?.errors?.[field];
    const unconfirmed = Boolean(policy?.values_unconfirmed) || Boolean(preview?.warnings.includes('policy_not_set'));
    const otherWarnings = (preview?.warnings ?? []).filter(w => w !== 'policy_not_set');
    const candidates = preview?.handover_candidates ?? [];

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        transform(d => ({
            ...d,
            end_date: singleDay ? d.start_date : d.end_date,
            handover_items: needsHandover ? d.handover_items.filter(i => i.label.trim() !== '') : [],
        }));
        post(route('hra.leave.store'), { forceFormData: true, preserveScroll: true });
    };

    const setItem = (index: number, field: 'label' | 'department', value: string) =>
        setData('handover_items', data.handover_items.map((item, i) => (i === index ? { ...item, [field]: value } : item)));

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Leave requests'), url: route('hra.leave.index') }, { label: t('New leave request') }]} pageTitle={t('New leave request')}>
            <Head title={t('New leave request')} />
            <form onSubmit={submit} className="mx-auto grid max-w-[1600px] gap-5 pb-8 lg:grid-cols-[minmax(0,1fr)_340px]">
                <div className="space-y-5">
                    <Section title={t('Request')}>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label={t('Employee')} required error={err('employee_id')}>
                                <select className={selectClass} value={data.employee_id} onChange={e => setData('employee_id', e.target.value)} required>
                                    <option value="">{t('Select an employee')}</option>
                                    {options.employees.map(emp => <option key={emp.id} value={emp.id}>{`${emp.employee_no ? `${emp.employee_no} - ` : ''}${emp.name ?? ''}`}</option>)}
                                </select>
                            </Field>
                            <Field label={t('Leave type')} required error={err('kind')}>
                                <select className={selectClass} value={data.kind} onChange={e => setData('kind', e.target.value)} required>
                                    {options.kinds.map(k => <option key={k} value={k}>{kinds[k] ?? k}</option>)}
                                </select>
                            </Field>
                            <Field label={singleDay ? t('Date') : t('Start date')} required error={err('start_date')}>
                                <Input type="date" value={data.start_date} onChange={e => setData('start_date', e.target.value)} required />
                            </Field>
                            {!singleDay && (
                                <Field label={t('End date')} required error={err('end_date')}>
                                    <Input type="date" value={data.end_date} min={data.start_date || undefined} onChange={e => setData('end_date', e.target.value)} required />
                                </Field>
                            )}
                            {!isUndertime && (policy?.half_day_allowed ?? false) && (
                                <div className="flex items-center gap-2 self-end pb-2">
                                    <Checkbox id="half-day" checked={data.is_half_day} onCheckedChange={v => setData('is_half_day', Boolean(v))} />
                                    <Label htmlFor="half-day" className="cursor-pointer">{t('Half day')}</Label>
                                </div>
                            )}
                            {data.is_half_day && !isUndertime && (
                                <Field label={t('Which half')} error={err('half_day_type')}>
                                    <select className={selectClass} value={data.half_day_type} onChange={e => setData('half_day_type', e.target.value)}>
                                        <option value="before">{t('First half of the day')}</option>
                                        <option value="after">{t('Second half of the day')}</option>
                                    </select>
                                </Field>
                            )}
                            {isUndertime && (
                                <Field label={t('Hours')} required error={err('undertime_hours')}>
                                    <Input type="number" min="0.5" max="8" step="0.5" value={data.undertime_hours} onChange={e => setData('undertime_hours', e.target.value)} required />
                                </Field>
                            )}
                            {kind === 'local' && (
                                <div className="flex items-center gap-2 self-end pb-2">
                                    <Checkbox id="with-permission" checked={data.with_permission} onCheckedChange={v => setData('with_permission', Boolean(v))} />
                                    <Label htmlFor="with-permission" className="cursor-pointer">{t('Taken with permission')}</Label>
                                </div>
                            )}
                            <Field label={t('Reason')} required={Boolean(policy?.requires_reason)} error={err('reason')} className="sm:col-span-2">
                                <Textarea rows={2} value={data.reason} onChange={e => setData('reason', e.target.value)} />
                            </Field>
                        </div>
                    </Section>

                    {showCertificate && (
                        <Section title={t('Medical certificate')}>
                            <Field label={t('Certificate file')} required={Boolean(policy?.requires_attachment)} error={err('medical_certificate')} hint={t('PDF or image. Only HR can open it later.')}>
                                <Input type="file" accept=".pdf,.jpg,.jpeg,.png" onChange={e => setData('medical_certificate', e.target.files?.[0] ?? null)} />
                            </Field>
                        </Section>
                    )}

                    {needsHandover && (
                        <Section title={t('Handover')}>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field label={t('Handing over to')} required error={err('handover_to_employee_id')} hint={candidates.length ? undefined : t('Choose the employee and dates first to see who can cover.')}>
                                    <select className={selectClass} value={data.handover_to_employee_id} onChange={e => setData('handover_to_employee_id', e.target.value)} required>
                                        <option value="">{t('Select an employee')}</option>
                                        {candidates.map(c => <option key={c.id} value={c.id}>{`${c.employee_no ? `${c.employee_no} - ` : ''}${c.name ?? ''}`}</option>)}
                                    </select>
                                </Field>
                                <Field label={t('Last working day')} error={err('last_working_day')}>
                                    <Input type="date" value={data.last_working_day} onChange={e => setData('last_working_day', e.target.value)} />
                                </Field>
                            </div>
                            <div className="mt-4 space-y-2">
                                <div className="flex items-center justify-between">
                                    <Label>{t('Handover items')}</Label>
                                    <Button type="button" variant="outline" size="sm" onClick={() => setData('handover_items', [...data.handover_items, { label: '', department: '' }])}>
                                        <Plus className="me-1.5 h-4 w-4" />{t('Add item')}
                                    </Button>
                                </div>
                                {data.handover_items.length === 0 && <p className="text-sm text-muted-foreground">{t('List the tasks, files or equipment being handed over.')}</p>}
                                {data.handover_items.map((item, index) => (
                                    <div key={index} className="grid grid-cols-[minmax(0,1fr)_auto] gap-2 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto]">
                                        <Input placeholder={t('What is handed over')} value={item.label} onChange={e => setItem(index, 'label', e.target.value)} aria-label={t('What is handed over')} />
                                        <Input className="col-start-1 row-start-2 sm:col-start-auto sm:row-start-auto" placeholder={t('Department')} value={item.department} onChange={e => setItem(index, 'department', e.target.value)} aria-label={t('Department')} />
                                        <Button type="button" variant="ghost" size="icon" className="text-destructive hover:text-destructive" title={t('Remove')} aria-label={t('Remove')}
                                            onClick={() => setData('handover_items', data.handover_items.filter((_, i) => i !== index))}><Trash2 className="h-4 w-4" /></Button>
                                    </div>
                                ))}
                                {err('handover_items') && <p className="text-xs text-destructive">{err('handover_items')}</p>}
                            </div>
                        </Section>
                    )}

                    {showTravel && (
                        <Section title={t('Travel and contact')}>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field label={t('Destination country')} error={err('destination_country')}>
                                    <Input value={data.destination_country} onChange={e => setData('destination_country', e.target.value)} />
                                </Field>
                                <Field label={t('Destination airport')} error={err('destination_airport_id')}>
                                    <select className={selectClass} value={data.destination_airport_id} onChange={e => setData('destination_airport_id', e.target.value)}>
                                        <option value="">{t('Not specified')}</option>
                                        {options.airports.map(a => <option key={a.id} value={a.id}>{name(a.name_en, a.name_ar)}</option>)}
                                    </select>
                                </Field>
                                <Field label={t('Address abroad')} error={err('address_abroad')}>
                                    <Input value={data.address_abroad} onChange={e => setData('address_abroad', e.target.value)} />
                                </Field>
                                <Field label={t('Phone abroad')} error={err('phone_abroad')}>
                                    <Input dir="ltr" className="text-start" value={data.phone_abroad} onChange={e => setData('phone_abroad', e.target.value)} />
                                </Field>
                                <Field label={t('Local address during leave')} error={err('address_local')}>
                                    <Input value={data.address_local} onChange={e => setData('address_local', e.target.value)} />
                                </Field>
                                <Field label={t('Local phone during leave')} error={err('phone_local')}>
                                    <Input dir="ltr" className="text-start" value={data.phone_local} onChange={e => setData('phone_local', e.target.value)} />
                                </Field>
                                {showTicket && (
                                    <Field label={t('Air ticket')} error={err('ticket_option')} hint={policy?.ticket_mode && policy.ticket_mode !== 'employee_choice' ? t('The policy decides the ticket for this leave.') : undefined}>
                                        <select className={selectClass} value={data.ticket_option} onChange={e => setData('ticket_option', e.target.value)}>
                                            <option value="">{policy?.ticket_mode === 'none' ? t('No ticket for this leave') : t('Choose a ticket option')}</option>
                                            {options.ticket_options
                                                .filter(o => {
                                                    const mode = policy?.ticket_mode;
                                                    if (mode === 'none') return false;
                                                    if (mode === 'company') return o === 'company' || o === 'not_required';
                                                    if (mode === 'allowance') return o === 'allowance' || o === 'not_required';
                                                    return o !== 'none';
                                                })
                                                .map(o => <option key={o} value={o}>{tickets[o] ?? o}</option>)}
                                        </select>
                                    </Field>
                                )}
                                {showTicket && data.ticket_option === 'allowance' && (
                                    <Field label={t('Ticket allowance amount')} error={err('ticket_allowance_amount')}>
                                        <Input type="number" min="0" step="0.01" value={data.ticket_allowance_amount} onChange={e => setData('ticket_allowance_amount', e.target.value)} />
                                    </Field>
                                )}
                            </div>
                        </Section>
                    )}

                    {needsConditions && (
                        <Section title={t('Conditions')}>
                            <div className="flex items-start gap-2">
                                <Checkbox id="conditions" className="mt-0.5" checked={data.conditions_accepted} onCheckedChange={v => setData('conditions_accepted', Boolean(v))} />
                                <Label htmlFor="conditions" className="cursor-pointer leading-snug">{t('The employee has read and accepted the leave conditions.')}</Label>
                            </div>
                            {err('conditions_accepted') && <p className="mt-1 text-xs text-destructive">{err('conditions_accepted')}</p>}
                        </Section>
                    )}

                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="outline" asChild><Link href={route('hra.leave.index')}>{t('Cancel')}</Link></Button>
                        <Button type="submit" disabled={processing}>{processing ? t('Saving...') : t('Submit request')}</Button>
                    </div>
                </div>

                <aside className="space-y-4 lg:sticky lg:top-4 lg:self-start">
                    <Section title={t('What the rules say')} actions={loading ? <span className="text-xs text-muted-foreground">{t('Checking...')}</span> : undefined}>
                        {!preview && !policy && <p className="text-sm text-muted-foreground">{t('Choose an employee, leave type and dates to see the balance and rules.')}</p>}
                        <div className="space-y-3">
                            {unconfirmed && <Notice>{t('Policy values not confirmed. HR has not confirmed the entitlement for this leave, so the balance cannot be checked.')}</Notice>}
                            {otherWarnings.map(w => <Notice key={w} tone={w.startsWith('expiry_overlap') ? 'rose' : 'amber'}>{warningLabel(w)}</Notice>)}
                            {preview && Object.entries(preview.errors).length > 0 && (
                                <Notice tone="rose"><ul className="space-y-0.5">{Object.entries(preview.errors).map(([field, message]) => <li key={field}>{message}</li>)}</ul></Notice>
                            )}
                            {preview && (
                                <dl className="grid grid-cols-2 gap-3">
                                    <div><dt className="text-xs text-muted-foreground">{t('Days requested')}</dt><dd className="text-lg font-semibold tabular-nums">{num(preview.days)}</dd></div>
                                    <div><dt className="text-xs text-muted-foreground">{t('Available')}</dt><dd className="text-lg font-semibold tabular-nums">{preview.available === null ? t('Not set') : num(preview.available)}</dd></div>
                                    {preview.excess_annual_days > 0 && (
                                        <div className="col-span-2"><dt className="text-xs text-muted-foreground">{t('Taken from annual leave')}</dt><dd className="font-semibold tabular-nums">{num(preview.excess_annual_days)}</dd></div>
                                    )}
                                    {preview.annual_available !== null && kind !== 'annual' && (
                                        <div className="col-span-2"><dt className="text-xs text-muted-foreground">{t('Annual leave available')}</dt><dd className="font-semibold tabular-nums">{num(preview.annual_available)}</dd></div>
                                    )}
                                </dl>
                            )}
                            {preview?.balance && (
                                <dl className="grid grid-cols-2 gap-x-3 gap-y-1.5 border-t pt-3 text-sm">
                                    {([['Opening', preview.balance.opening], ['Accrued', preview.balance.accrued], ['Taken', preview.balance.taken], ['Adjusted', preview.balance.adjusted], ['Closing', preview.balance.closing]] as Array<[string, number]>).map(([label, value]) => (
                                        <div key={label} className="flex justify-between gap-2"><dt className="text-muted-foreground">{t(label)}</dt><dd className="font-medium tabular-nums">{num(value)}</dd></div>
                                    ))}
                                </dl>
                            )}
                            {policy && (
                                <ul className="space-y-1 border-t pt-3 text-xs text-muted-foreground">
                                    {policy.max_days_per_request !== null && <li>{t('Maximum days per request')}: {num(policy.max_days_per_request)}</li>}
                                    {policy.max_requests_per_year !== null && <li>{t('Maximum requests per year')}: {num(policy.max_requests_per_year)}</li>}
                                    {policy.once_in_service && <li>{t('Allowed once during service.')}</li>}
                                    {policy.female_only && <li>{t('For female employees only.')}</li>}
                                    {policy.excess_from_annual && <li>{t('Days above the limit are taken from annual leave.')}</li>}
                                    {policy.requires_attachment && <li>{t('A medical certificate is required.')}</li>}
                                </ul>
                            )}
                        </div>
                    </Section>
                </aside>
            </form>
        </AuthenticatedLayout>
    );
}
