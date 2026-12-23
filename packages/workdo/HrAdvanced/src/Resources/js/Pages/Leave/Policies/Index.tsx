import { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AlertTriangle, Pencil, Plus, ScrollText, Trash2 } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Switch } from '@/components/ui/switch';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Pagination } from '@/components/ui/pagination';
import { EmptyList, FilterSelect, IconTile, ListToolbar, Metric, Pill, RowActions, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Field, Opt, Paginator, selectClass, useLocalName } from '../../../Components/hra-kit';
import { Notice, PolicyRow, num, useKindLabels, useTicketLabels } from '../../../Components/leave-kit';

interface Props {
    policies: Paginator<PolicyRow>;
    filters: { kind: string | null; only_unconfirmed: string | number | boolean | null; per_page: number };
    unconfirmed_count: number;
    options: { kinds: string[]; paid: string[]; accruals: string[]; day_bases: string[]; ticket_modes: string[]; grades: Opt[]; establishments: Opt[]; leave_types: Array<{ id: number; name: string }> };
    permissions?: Record<string, boolean>;
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)_110px_110px_110px_minmax(0,1fr)_88px]';
const toStr = (v: number | null | undefined) => (v === null || v === undefined ? '' : String(v));

function usePolicyLabels() {
    const { t } = useTranslation();
    return {
        paid: { yes: t('Paid'), no: t('Unpaid'), per_hr: t('Decided by HR') } as Record<string, string>,
        accrual: { none: t('No accrual'), monthly: t('Monthly'), yearly: t('Yearly') } as Record<string, string>,
        basis: { calendar: t('Calendar days'), working: t('Working days') } as Record<string, string>,
    };
}

function NotSet() {
    const { t } = useTranslation();
    return <span className="inline-flex items-center gap-1 text-xs font-medium text-amber-700 dark:text-amber-300"><AlertTriangle className="h-3 w-3" />{t('Not confirmed')}</span>;
}

function PolicyForm({ item, options, defaultKind, onDone }: { item: PolicyRow | null; options: Props['options']; defaultKind: string; onDone: () => void }) {
    const { t } = useTranslation();
    const name = useLocalName();
    const kinds = useKindLabels();
    const tickets = useTicketLabels();
    const labels = usePolicyLabels();
    const { data, setData, post, put, processing, errors } = useForm({
        kind: item?.kind ?? defaultKind ?? options.kinds[0] ?? 'annual',
        grade_id: item?.grade_id ? String(item.grade_id) : '',
        establishment_id: item?.establishment_id ? String(item.establishment_id) : '',
        leave_type_id: item?.leave_type_id ? String(item.leave_type_id) : '',
        is_paid: item?.is_paid ?? options.paid[0] ?? 'per_hr',
        entitlement_days_per_year: toStr(item?.entitlement_days_per_year),
        accrual: item?.accrual ?? 'none',
        paid_days: toStr(item?.paid_days),
        max_days_per_request: toStr(item?.max_days_per_request),
        max_requests_per_year: toStr(item?.max_requests_per_year),
        day_basis: item?.day_basis ?? 'calendar',
        ticket_mode: item?.ticket_mode ?? 'none',
        half_day_allowed: item?.half_day_allowed ?? false,
        requires_attachment: item?.requires_attachment ?? false,
        requires_reason: item?.requires_reason ?? false,
        once_in_service: item?.once_in_service ?? false,
        female_only: item?.female_only ?? false,
        excess_from_annual: item?.excess_from_annual ?? false,
        counts_holidays_in_delay: item?.counts_holidays_in_delay ?? false,
        is_active: item?.is_active ?? true,
        notes: item?.notes ?? '',
    });
    const err = errors as Record<string, string | undefined>;

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: onDone };
        if (item) put(route('hra.leave.policies.update', item.id), opts);
        else post(route('hra.leave.policies.store'), opts);
    };
    const flags: Array<[keyof typeof data, string]> = [
        ['half_day_allowed', t('Half days allowed')], ['requires_attachment', t('Needs a medical certificate or attachment')], ['requires_reason', t('Needs a reason')],
        ['once_in_service', t('Only once during service')], ['female_only', t('Female employees only')], ['excess_from_annual', t('Days above the limit come from annual leave')],
        ['counts_holidays_in_delay', t('Count holidays as delay days')], ['is_active', t('Active')],
    ];

    return (
        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader><DialogTitle>{item ? t('Edit leave policy') : t('Add leave policy')}</DialogTitle></DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                {(!data.entitlement_days_per_year || (data.accrual === 'none' && !data.paid_days)) && (
                    <Notice>{t('Policy values not confirmed. Leave a number empty until HR has confirmed it. Empty means "not set", it never means zero.')}</Notice>
                )}
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label={t('Leave type')} required error={err.kind}>
                        <select className={selectClass} value={data.kind} disabled={Boolean(item)} onChange={e => setData('kind', e.target.value)}>
                            {options.kinds.map(k => <option key={k} value={k}>{kinds[k] ?? k}</option>)}
                        </select>
                    </Field>
                    <Field label={t('Linked Hrm leave type')} error={err.leave_type_id}>
                        <select className={selectClass} value={data.leave_type_id} onChange={e => setData('leave_type_id', e.target.value)}>
                            <option value="">{t('Default for this type')}</option>
                            {options.leave_types.map(l => <option key={l.id} value={l.id}>{l.name}</option>)}
                        </select>
                    </Field>
                    <Field label={t('Grade')} error={err.grade_id} hint={item ? t('Grade and establishment cannot be changed. Add a new policy instead.') : t('Leave empty for all grades.')}>
                        <select className={selectClass} value={data.grade_id} disabled={Boolean(item)} onChange={e => setData('grade_id', e.target.value)}>
                            <option value="">{t('All grades')}</option>
                            {options.grades.map(g => <option key={g.id} value={g.id}>{name(g.name_en, g.name_ar)}</option>)}
                        </select>
                    </Field>
                    <Field label={t('Establishment')} error={err.establishment_id} hint={item ? undefined : t('Leave empty for all establishments.')}>
                        <select className={selectClass} value={data.establishment_id} disabled={Boolean(item)} onChange={e => setData('establishment_id', e.target.value)}>
                            <option value="">{t('All establishments')}</option>
                            {options.establishments.map(g => <option key={g.id} value={g.id}>{name(g.name_en, g.name_ar)}</option>)}
                        </select>
                    </Field>
                    <Field label={t('Paid or unpaid')} required error={err.is_paid}>
                        <select className={selectClass} value={data.is_paid} onChange={e => setData('is_paid', e.target.value)}>
                            {options.paid.map(p => <option key={p} value={p}>{labels.paid[p] ?? p}</option>)}
                        </select>
                    </Field>
                    <Field label={t('Entitlement days per year')} error={err.entitlement_days_per_year} hint={data.entitlement_days_per_year === '' ? t('Not confirmed') : undefined}>
                        <Input type="number" min="0" step="0.5" value={data.entitlement_days_per_year} onChange={e => setData('entitlement_days_per_year', e.target.value)} />
                    </Field>
                    <Field label={t('Accrual')} required error={err.accrual}>
                        <select className={selectClass} value={data.accrual} onChange={e => setData('accrual', e.target.value)}>
                            {options.accruals.map(a => <option key={a} value={a}>{labels.accrual[a] ?? a}</option>)}
                        </select>
                    </Field>
                    <Field label={t('Paid days')} error={err.paid_days} hint={data.paid_days === '' ? t('Not confirmed') : undefined}>
                        <Input type="number" min="0" step="0.5" value={data.paid_days} onChange={e => setData('paid_days', e.target.value)} />
                    </Field>
                    <Field label={t('Maximum days per request')} error={err.max_days_per_request}>
                        <Input type="number" min="0" step="0.5" value={data.max_days_per_request} onChange={e => setData('max_days_per_request', e.target.value)} />
                    </Field>
                    <Field label={t('Maximum requests per year')} error={err.max_requests_per_year}>
                        <Input type="number" min="0" step="1" value={data.max_requests_per_year} onChange={e => setData('max_requests_per_year', e.target.value)} />
                    </Field>
                    <Field label={t('Counting days')} required error={err.day_basis}>
                        <select className={selectClass} value={data.day_basis} onChange={e => setData('day_basis', e.target.value)}>
                            {options.day_bases.map(b => <option key={b} value={b}>{labels.basis[b] ?? b}</option>)}
                        </select>
                    </Field>
                    <Field label={t('Air ticket')} required error={err.ticket_mode}>
                        <select className={selectClass} value={data.ticket_mode} onChange={e => setData('ticket_mode', e.target.value)}>
                            {options.ticket_modes.map(m => <option key={m} value={m}>{tickets[m] ?? m}</option>)}
                        </select>
                    </Field>
                </div>
                <div className="grid gap-3 sm:grid-cols-2">
                    {flags.map(([key, label]) => (
                        <div key={key} className="flex items-center gap-2">
                            <Switch id={`policy-${key}`} checked={Boolean(data[key])} onCheckedChange={v => setData(key, Boolean(v) as never)} />
                            <Label htmlFor={`policy-${key}`} className="cursor-pointer">{label}</Label>
                        </div>
                    ))}
                </div>
                <Field label={t('Notes')} error={err.notes}><Textarea rows={2} value={data.notes} onChange={e => setData('notes', e.target.value)} /></Field>
                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" onClick={onDone}>{t('Cancel')}</Button>
                    <Button type="submit" disabled={processing}>{processing ? t('Saving...') : t('Save')}</Button>
                </div>
            </form>
        </DialogContent>
    );
}

export default function Index() {
    const { t } = useTranslation();
    const { policies, filters, unconfirmed_count, options } = usePage<Props>().props;
    const name = useLocalName();
    const kinds = useKindLabels();
    const labels = usePolicyLabels();
    const [form, setForm] = useState<{ open: boolean; item: PolicyRow | null }>({ open: false, item: null });
    const [removing, setRemoving] = useState<PolicyRow | null>(null);
    useFlashMessages();

    const onlyUnconfirmed = Boolean(filters.only_unconfirmed && String(filters.only_unconfirmed) !== '0');
    const current = { kind: filters.kind ?? '', only_unconfirmed: onlyUnconfirmed ? 1 : '', per_page: filters.per_page };
    const navigate = (extra: Record<string, unknown>) => router.get(route('hra.leave.policies.index'), { ...current, ...extra }, { preserveState: true, replace: true });
    const tabs = [{ value: '', label: t('All') }, { value: 'unconfirmed', label: `${t('Not confirmed')} (${unconfirmed_count})` }];
    const close = () => setForm({ open: false, item: null });
    const remove = () => {
        if (!removing) return;
        router.delete(route('hra.leave.policies.destroy', removing.id), { preserveScroll: true, onFinish: () => setRemoving(null) });
    };
    const scope = (p: PolicyRow) => [p.grade ? name(p.grade.name_en, p.grade.name_ar) : null, p.establishment ? name(p.establishment.name_en, p.establishment.name_ar) : null].filter(Boolean).join(' / ') || t('Company default');

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Leave policies') }]}
            pageTitle={t('Leave policies')}
            pageActions={<Button size="sm" onClick={() => setForm({ open: true, item: null })}><Plus className="me-2 h-4 w-4" />{t('Add policy')}</Button>}
        >
            <Head title={t('Leave policies')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                {unconfirmed_count > 0 && (
                    <Notice>
                        <p className="font-medium">{t('Policy values not confirmed')}</p>
                        <p>{`${unconfirmed_count} ${t('policies have no entitlement set. Balances and accrual cannot work for these until HR confirms the numbers.')}`}</p>
                    </Notice>
                )}
                <p className="text-sm text-muted-foreground">{t('One company default per leave type, plus optional policies for a grade or establishment. The most specific match wins.')}</p>
                <ListToolbar
                    hideSearch
                    searchValue="" onSearchChange={() => undefined} searchPlaceholder=""
                    tabs={tabs}
                    activeTab={onlyUnconfirmed ? 'unconfirmed' : ''}
                    onTab={value => navigate({ only_unconfirmed: value === 'unconfirmed' ? 1 : '', page: 1 })}
                    tabsLabel={t('Policy status')}
                    leading={
                        <FilterSelect label={t('Leave type')} value={filters.kind ?? ''} anyLabel={t('Any type')}
                            options={options.kinds.map(k => [k, kinds[k] ?? k] as [string, string])} onChange={v => navigate({ kind: v, page: 1 })} />
                    }
                />
                <TableCard
                    gridClass={GRID}
                    headers={[{ label: t('Leave type') }, { label: t('Applies to') }, { label: t('Entitlement'), right: true }, { label: t('Paid days'), right: true }, { label: t('Accrual') }, { label: t('Status') }, { label: '' }]}
                    isEmpty={!policies.data.length}
                    empty={<EmptyList icon={ScrollText} title={t('No leave policies found')} description={t('Adjust your filters.')} />}
                    footer={policies.total > 0 ? <Pagination data={policies} onPageChange={page => navigate({ page })} /> : undefined}
                >
                    {policies.data.map(p => (
                        <TableRow key={p.id} gridClass={GRID} onClick={() => setForm({ open: true, item: p })}>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <IconTile icon={ScrollText} tone={p.values_unconfirmed ? 'amber' : 'blue'} />
                                <RowTitle title={kinds[p.kind] ?? p.kind} subtitle={labels.paid[p.is_paid] ?? p.is_paid} note={p.leave_type_name ?? undefined} />
                            </div>
                            <p className="text-sm">{scope(p)}</p>
                            <Metric label={t('Entitlement')}>{p.entitlement_days_per_year === null ? <NotSet /> : num(p.entitlement_days_per_year)}</Metric>
                            <Metric label={t('Paid days')}>{p.paid_days === null ? <NotSet /> : num(p.paid_days)}</Metric>
                            <Metric label={t('Accrual')} right={false}>{labels.accrual[p.accrual] ?? p.accrual}</Metric>
                            <div className="flex flex-wrap gap-1">
                                {p.values_unconfirmed && <Pill tone="amber">{t('Values not confirmed')}</Pill>}
                                {!p.is_active && <Pill tone="slate">{t('Inactive')}</Pill>}
                                {p.is_default && !p.values_unconfirmed && p.is_active && <Pill tone="emerald">{t('Default')}</Pill>}
                            </div>
                            <RowActions>
                                <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit')} onClick={() => setForm({ open: true, item: p })}><Pencil className="h-4 w-4" /></Button>
                                {!p.is_default && (
                                    <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg text-destructive hover:text-destructive" title={t('Delete')} aria-label={t('Delete')} onClick={() => setRemoving(p)}><Trash2 className="h-4 w-4" /></Button>
                                )}
                            </RowActions>
                        </TableRow>
                    ))}
                </TableCard>
            </div>

            <Dialog open={form.open} onOpenChange={open => !open && close()}>
                {form.open && <PolicyForm key={form.item?.id ?? 'new'} item={form.item} options={options} defaultKind={filters.kind ?? ''} onDone={close} />}
            </Dialog>
            <ConfirmationDialog
                open={Boolean(removing)}
                onOpenChange={open => !open && setRemoving(null)}
                title={t('Delete policy')}
                message={t('Are you sure you want to delete this policy?')}
                confirmText={t('Delete')}
                onConfirm={remove}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
