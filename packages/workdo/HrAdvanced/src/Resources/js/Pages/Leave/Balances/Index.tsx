import { useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Eye, Scale } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Pagination } from '@/components/ui/pagination';
import { EmptyList, FilterSelect, IconTile, ListToolbar, Metric, RowActions, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Field, Opt, Paginator, selectClass, useLiveSearch, useLocalName } from '../../../Components/hra-kit';
import { BalanceSummary, NamePair, Notice, num } from '../../../Components/leave-kit';

interface Row {
    employee_id: number; employee_no: string | null; name: string | null; establishment: NamePair | null;
    annual: BalanceSummary; annual_entitlement: number | null;
}

interface Props {
    rows: Paginator<Row>;
    filters: { year: number; establishment_id: string | number | null; q: string | null; per_page: number };
    options: { establishments: Opt[]; years: number[] };
    policy_unconfirmed: boolean;
    permissions: { adjust: boolean };
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_repeat(5,90px)_60px]';

function AccrualDialog({ year, years, onDone }: { year: number; years: number[]; onDone: () => void }) {
    const { t } = useTranslation();
    const { data, setData, post, processing, errors } = useForm({ mode: 'accrual', year: String(year), month: String(new Date().getMonth() + 1) });
    const monthly = data.mode === 'accrual';
    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Run accrual')}</DialogTitle>
                <DialogDescription>{t('Adds the leave earned to every employee. Running it twice for the same period does nothing the second time.')}</DialogDescription>
            </DialogHeader>
            <form className="space-y-4" onSubmit={e => { e.preventDefault(); post(route('hra.leave.balances.accrual'), { preserveScroll: true, onSuccess: onDone }); }}>
                <div className="grid gap-4 sm:grid-cols-3">
                    <Field label={t('Action')} required error={errors.mode}>
                        <select className={selectClass} value={data.mode} onChange={e => setData('mode', e.target.value)}>
                            <option value="accrual">{t('Monthly accrual')}</option>
                            <option value="carry_forward">{t('Carry forward to next year')}</option>
                        </select>
                    </Field>
                    <Field label={t('Year')} required error={errors.year}>
                        <select className={selectClass} value={data.year} onChange={e => setData('year', e.target.value)}>
                            {years.map(y => <option key={y} value={y}>{y}</option>)}
                        </select>
                    </Field>
                    {monthly && (
                        <Field label={t('Month')} required error={errors.month}>
                            <select className={selectClass} value={data.month} onChange={e => setData('month', e.target.value)}>
                                {Array.from({ length: 12 }, (_, i) => i + 1).map(m => <option key={m} value={m}>{m}</option>)}
                            </select>
                        </Field>
                    )}
                </div>
                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" onClick={onDone}>{t('Cancel')}</Button>
                    <Button type="submit" disabled={processing}>{processing ? t('Running...') : t('Run')}</Button>
                </div>
            </form>
        </DialogContent>
    );
}

export default function Index() {
    const { t } = useTranslation();
    const { rows, filters, options, policy_unconfirmed, permissions } = usePage<Props>().props;
    const name = useLocalName();
    const [showFilters, setShowFilters] = useState(Boolean(filters.establishment_id));
    const [accrual, setAccrual] = useState(false);
    useFlashMessages();

    const current = { year: filters.year, establishment_id: filters.establishment_id ?? '', q: filters.q ?? '', per_page: filters.per_page };
    const { q, setQ, searching } = useLiveSearch('hra.leave.balances.index', current, ['rows', 'filters']);
    const navigate = (extra: Record<string, unknown>) =>
        router.get(route('hra.leave.balances.index'), { ...current, q: q.trim(), ...extra }, { preserveState: true, replace: true });

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Leave balances') }]}
            pageTitle={t('Leave balances')}
            pageActions={permissions.adjust ? <Button size="sm" onClick={() => setAccrual(true)}>{t('Run accrual')}</Button> : undefined}
        >
            <Head title={t('Leave balances')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                {policy_unconfirmed && <Notice>{t('Policy values not confirmed. The annual leave entitlement has not been set, so accrual and balance checks cannot work yet.')}{' '}
                    <Link href={route('hra.leave.policies.index')} className="font-medium underline">{t('Open leave policies')}</Link></Notice>}
                <ListToolbar
                    searchValue={q}
                    onSearchChange={setQ}
                    onSubmit={() => navigate({ page: 1 })}
                    searching={searching}
                    searchPlaceholder={t('Search by employee name or number')}
                    filterCount={filters.establishment_id ? 1 : 0}
                    showFilters={showFilters}
                    onToggleFilters={() => setShowFilters(v => !v)}
                    filtersClassName="sm:grid-cols-2 lg:grid-cols-4"
                    leading={
                        <label className="flex items-center gap-2 text-sm">
                            <span className="text-muted-foreground">{t('Year')}</span>
                            <select className="h-10 rounded-md border bg-background px-3 text-sm" value={filters.year} onChange={e => navigate({ year: e.target.value, page: 1 })}>
                                {options.years.map(y => <option key={y} value={y}>{y}</option>)}
                            </select>
                        </label>
                    }
                    filters={<>
                        <FilterSelect label={t('Establishment')} value={String(filters.establishment_id ?? '')} anyLabel={t('Any establishment')}
                            options={options.establishments.map(e => [String(e.id), name(e.name_en, e.name_ar)] as [string, string])} onChange={v => navigate({ establishment_id: v, page: 1 })} />
                        <Button variant="ghost" className="self-end text-muted-foreground" disabled={!filters.establishment_id} onClick={() => navigate({ establishment_id: '', page: 1 })}>{t('Clear filters')}</Button>
                    </>}
                />
                <p className="text-sm text-muted-foreground">{t('Annual leave balance per employee. Open an employee to see every leave type and the full ledger.')}</p>
                <TableCard
                    gridClass={GRID}
                    headers={[
                        { label: t('Employee') }, { label: t('Establishment') }, { label: t('Entitlement'), right: true }, { label: t('Opening'), right: true }, { label: t('Accrued'), right: true },
                        { label: t('Taken'), right: true }, { label: t('Closing'), right: true }, { label: '' },
                    ]}
                    isEmpty={!rows.data.length}
                    empty={<EmptyList icon={Scale} title={t('No balances found')} description={q || filters.establishment_id ? t('Adjust your search or filters.') : t('Employees will appear here once they are added.')} />}
                    footer={rows.total > 0 ? <Pagination data={rows} onPageChange={page => navigate({ page })} /> : undefined}
                >
                    {rows.data.map(row => (
                        <TableRow key={row.employee_id} gridClass={GRID} onClick={() => router.visit(route('hra.leave.balances.show', { employee: row.employee_id, year: filters.year }))}>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <IconTile icon={Scale} tone={row.annual.closing < 0 ? 'rose' : 'blue'} />
                                <RowTitle title={row.name || '-'} subtitle={row.employee_no ?? undefined} />
                            </div>
                            <p className="text-sm">{row.establishment ? name(row.establishment.name_en, row.establishment.name_ar) || '-' : <span className="text-slate-400">-</span>}</p>
                            <Metric label={t('Entitlement')}>{row.annual_entitlement === null ? <span className="text-xs font-normal text-amber-700 dark:text-amber-300">{t('Not set')}</span> : num(row.annual_entitlement)}</Metric>
                            <Metric label={t('Opening')}>{num(row.annual.opening)}</Metric>
                            <Metric label={t('Accrued')}>{num(row.annual.accrued)}</Metric>
                            <Metric label={t('Taken')}>{num(row.annual.taken)}</Metric>
                            <Metric label={t('Closing')}><span className={row.annual.closing < 0 ? 'text-rose-600 dark:text-rose-300' : ''}>{num(row.annual.closing)}</span></Metric>
                            <RowActions>
                                <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View')} asChild>
                                    <Link href={route('hra.leave.balances.show', { employee: row.employee_id, year: filters.year })}><Eye className="h-4 w-4" /></Link>
                                </Button>
                            </RowActions>
                        </TableRow>
                    ))}
                </TableCard>
            </div>
            <Dialog open={accrual} onOpenChange={setAccrual}>
                {accrual && <AccrualDialog year={filters.year} years={options.years} onDone={() => setAccrual(false)} />}
            </Dialog>
        </AuthenticatedLayout>
    );
}
