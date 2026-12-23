import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowLeft, ArrowRight, UserCheck } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Pagination } from '@/components/ui/pagination';
import { EmptyList, FilterSelect, IconTile, ListToolbar, Pill, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { Opt, Paginator, useLiveSearch, useLocalName } from '../../Components/hra-kit';

interface MissingRow {
    employee_id: number;
    employee_no: string | null;
    name: string | null;
    establishment: { name_en: string | null; name_ar: string | null } | null;
    missing: Array<{ id: number; code: string; name_en: string; name_ar: string | null }>;
}

interface Props {
    rows: Paginator<MissingRow>;
    filters: { establishment_id: string | number | null; q: string | null };
    options: { establishments: Opt[] };
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_minmax(0,2fr)]';

export default function Missing() {
    const { t, i18n } = useTranslation();
    const { rows, filters, options } = usePage<Props>().props;
    const name = useLocalName();
    const rtl = Boolean(i18n.language && i18n.language.startsWith('ar'));
    const Back = rtl ? ArrowRight : ArrowLeft;
    const [showFilters, setShowFilters] = useState(Boolean(filters.establishment_id));

    const current = { establishment_id: filters.establishment_id ?? '', q: filters.q ?? '' };
    const { q, setQ, searching } = useLiveSearch('hra.documents.missing', current, ['rows', 'filters']);
    const navigate = (extra: Record<string, unknown>) =>
        router.get(route('hra.documents.missing'), { ...current, q: q.trim(), ...extra }, { preserveState: true, replace: true });

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Employee Documents'), url: route('hra.documents.index') }, { label: t('Missing documents') }]}
            pageTitle={t('Missing documents')}
            pageActions={<Button size="sm" variant="outline" asChild><Link href={route('hra.documents.index')}><Back className="me-2 h-4 w-4" />{t('Back to documents')}</Link></Button>}
        >
            <Head title={t('Missing documents')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <p className="text-sm text-muted-foreground">{t('Active employees who have no current copy of a core document. Core documents are set in Document Types.')}</p>
                <ListToolbar
                    searchValue={q}
                    onSearchChange={setQ}
                    onSubmit={() => navigate({ page: 1 })}
                    searching={searching}
                    searchPlaceholder={t('Search by employee name or number')}
                    filterCount={filters.establishment_id ? 1 : 0}
                    showFilters={showFilters}
                    onToggleFilters={() => setShowFilters(v => !v)}
                    filtersClassName="sm:grid-cols-2 lg:grid-cols-[1fr_auto]"
                    filters={<>
                        <FilterSelect label={t('Establishment')} value={String(filters.establishment_id ?? '')} anyLabel={t('Any establishment')}
                            options={options.establishments.map(e => [String(e.id), name(e.name_en, e.name_ar)] as [string, string])} onChange={v => navigate({ establishment_id: v, page: 1 })} />
                        <Button variant="ghost" className="self-end text-muted-foreground" disabled={!filters.establishment_id} onClick={() => navigate({ establishment_id: '', page: 1 })}>{t('Clear filters')}</Button>
                    </>}
                />
                <TableCard
                    gridClass={GRID}
                    headers={[{ label: t('Employee') }, { label: t('Establishment') }, { label: t('Missing documents') }]}
                    isEmpty={!rows.data.length}
                    empty={<EmptyList icon={UserCheck} title={t('Nobody is missing a core document')} description={q || filters.establishment_id ? t('Adjust your search or filters.') : t('Every active employee has all core documents.')} />}
                    footer={rows.total > 0 ? <Pagination data={rows} onPageChange={page => navigate({ page })} /> : undefined}
                >
                    {rows.data.map(row => (
                        <TableRow key={row.employee_id} gridClass={GRID}>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <IconTile icon={UserCheck} tone="amber" />
                                <RowTitle title={row.name || '-'} subtitle={row.employee_no ?? undefined} />
                            </div>
                            <p className="text-sm">{row.establishment ? name(row.establishment.name_en, row.establishment.name_ar) || '-' : <span className="text-slate-400">-</span>}</p>
                            <div className="flex flex-wrap gap-1.5">
                                {row.missing.map(m => <Pill key={m.id} tone="rose">{name(m.name_en, m.name_ar)}</Pill>)}
                            </div>
                        </TableRow>
                    ))}
                </TableCard>
            </div>
        </AuthenticatedLayout>
    );
}
