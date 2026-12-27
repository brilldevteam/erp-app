import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { BookUser, ClipboardPlus, History } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Dialog } from '@/components/ui/dialog';
import { Pagination } from '@/components/ui/pagination';
import { EmptyList, FilterSelect, IconTile, ListToolbar, Pill, RowActions, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Opt, Paginator, useHolderLabels, useLiveSearch, useLocalName } from '../../Components/hra-kit';
import DateText from '../../Components/DateText';
import PassportMovementForm from '../../Components/PassportMovementForm';

interface Row {
    employee_id: number;
    employee_no: string | null;
    name: string | null;
    establishment: { name_en: string | null; name_ar: string | null } | null;
    holder: string | null;
    action: string | null;
    moved_at: string | null;
    passport_expiry: string | null;
}

interface Props {
    rows: Paginator<Row>;
    filters: { holder: string | null; establishment_id: string | number | null; q: string | null; per_page: number };
    options: { holders: string[]; establishments: Opt[] };
    permissions: { record: boolean };
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1fr)_150px_110px_88px]';

export default function Index() {
    const { t } = useTranslation();
    const { rows, filters, options, permissions } = usePage<Props>().props;
    const name = useLocalName();
    const labels = useHolderLabels();
    const [showFilters, setShowFilters] = useState(Boolean(filters.establishment_id));
    const [recording, setRecording] = useState<Row | null>(null);
    useFlashMessages();

    const current = { holder: filters.holder ?? '', establishment_id: filters.establishment_id ?? '', q: filters.q ?? '', per_page: filters.per_page };
    const { q, setQ, searching } = useLiveSearch('hra.passport.index', current, ['rows', 'filters']);
    const navigate = (extra: Record<string, unknown>) =>
        router.get(route('hra.passport.index'), { ...current, q: q.trim(), ...extra }, { preserveState: true, replace: true });

    const holderTabs = [
        { value: '', label: t('All') },
        { value: 'hr_safe', label: labels.hr_safe },
        { value: 'not_in_safe', label: labels.not_in_safe },
        { value: 'unknown', label: labels.unknown },
    ];
    const extraHolders = options.holders.filter(h => h !== 'hr_safe');
    const holderValue = filters.holder ?? '';

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Passport Custody') }]}
            pageTitle={t('Passport Custody')}
        >
            <Head title={t('Passport Custody')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <p className="text-sm text-muted-foreground">{t('Shows who holds each employee passport right now. Record every time a passport leaves or returns to the HR safe.')}</p>
                <ListToolbar
                    searchValue={q}
                    onSearchChange={setQ}
                    onSubmit={() => navigate({ page: 1 })}
                    searching={searching}
                    searchPlaceholder={t('Search by employee name or number')}
                    tabs={holderTabs}
                    activeTab={holderTabs.some(x => x.value === holderValue) ? holderValue : ''}
                    onTab={value => navigate({ holder: value, page: 1 })}
                    tabsLabel={t('Passport holder')}
                    filterCount={(filters.establishment_id ? 1 : 0) + (holderValue && !holderTabs.some(x => x.value === holderValue) ? 1 : 0)}
                    showFilters={showFilters}
                    onToggleFilters={() => setShowFilters(v => !v)}
                    filtersClassName="sm:grid-cols-2 lg:grid-cols-4"
                    filters={<>
                        <FilterSelect label={t('Held by')} value={holderValue} anyLabel={t('Anyone')}
                            options={extraHolders.map(h => [h, labels[h] ?? h] as [string, string])} onChange={v => navigate({ holder: v, page: 1 })} />
                        <FilterSelect label={t('Establishment')} value={String(filters.establishment_id ?? '')} anyLabel={t('Any establishment')}
                            options={options.establishments.map(e => [String(e.id), name(e.name_en, e.name_ar)] as [string, string])} onChange={v => navigate({ establishment_id: v, page: 1 })} />
                        <Button variant="ghost" className="self-end text-muted-foreground" disabled={!filters.establishment_id && !holderValue}
                            onClick={() => navigate({ establishment_id: '', holder: '', page: 1 })}>{t('Clear filters')}</Button>
                    </>}
                />
                <TableCard
                    gridClass={GRID}
                    headers={[
                        { label: t('Employee') }, { label: t('Establishment') }, { label: t('Held by') }, { label: t('Since') }, { label: t('Passport expiry') }, { label: '' },
                    ]}
                    isEmpty={!rows.data.length}
                    empty={<EmptyList icon={BookUser} title={t('No passports found')} description={q || holderValue || filters.establishment_id ? t('Adjust your search or filters.') : t('Employees will appear here once they are added.')} />}
                    footer={rows.total > 0 ? <Pagination data={rows} onPageChange={page => navigate({ page })} /> : undefined}
                >
                    {rows.data.map(row => (
                        <TableRow key={row.employee_id} gridClass={GRID} onClick={() => router.visit(route('hra.passport.history', row.employee_id))}>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <IconTile icon={BookUser} tone={row.holder === 'hr_safe' ? 'emerald' : row.holder ? 'amber' : 'slate'} />
                                <RowTitle title={row.name || '-'} subtitle={row.employee_no ?? undefined} />
                            </div>
                            <p className="text-sm">{row.establishment ? name(row.establishment.name_en, row.establishment.name_ar) || '-' : <span className="text-slate-400">-</span>}</p>
                            <div>
                                <Pill tone={row.holder === 'hr_safe' ? 'emerald' : row.holder ? 'amber' : 'slate'}>{row.holder ? (labels[row.holder] ?? row.holder) : labels.unknown}</Pill>
                            </div>
                            <p className="text-sm tabular-nums"><DateText value={row.moved_at} fallback={<span className="text-slate-400">-</span>} /></p>
                            <p className="text-sm tabular-nums"><DateText value={row.passport_expiry} fallback={<span className="text-slate-400">-</span>} /></p>
                            <RowActions>
                                {permissions.record && (
                                    <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Record movement')} aria-label={t('Record movement')} onClick={() => setRecording(row)}>
                                        <ClipboardPlus className="h-4 w-4" />
                                    </Button>
                                )}
                                <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('History')} aria-label={t('History')} asChild>
                                    <Link href={route('hra.passport.history', row.employee_id)}><History className="h-4 w-4" /></Link>
                                </Button>
                            </RowActions>
                        </TableRow>
                    ))}
                </TableCard>
            </div>

            <Dialog open={Boolean(recording)} onOpenChange={open => !open && setRecording(null)}>
                {recording && (
                    <PassportMovementForm
                        key={recording.employee_id}
                        employee={{ id: recording.employee_id, name: recording.name, employee_no: recording.employee_no }}
                        holders={options.holders}
                        currentHolder={recording.holder}
                        onDone={() => setRecording(null)}
                    />
                )}
            </Dialog>
        </AuthenticatedLayout>
    );
}
