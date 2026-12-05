import { useEffect, useRef, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ChefHat, ClipboardList, Pencil, Upload, Utensils } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '@/components/summary-cards';
import { Button } from '@/components/ui/button';
import { Pagination } from '@/components/ui/pagination';
import { EmptyList, FilterSelect, IconTile, ListToolbar, Metric, Pill, RowActions, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { formatCurrency } from '@/utils/helpers';

interface RecipeRow {
    id: number;
    name: string;
    sku: string | null;
    category: string | null;
    sale_price: number;
    has_recipe: boolean;
    recipe_active: boolean | null;
    ingredients: number;
    cost: number | null;
    margin: number | null;
    margin_percent: number | null;
}

interface Props {
    items: { data: RecipeRow[]; current_page: number; last_page: number; per_page: number; total: number; from: number; to: number };
    summary: { total: number; with_recipe: number; without_recipe: number };
    filters: { search: string; sort: string; direction: 'asc' | 'desc'; view: string; category_id: string | number };
    categories: Array<{ id: number; name: string }>;
    auth: { user: { permissions: string[] } };
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.6fr)_120px_150px_130px_minmax(0,1fr)_72px]';
const sorts: Array<[string, string]> = [['name', 'Name'], ['sale_price', 'Selling price'], ['updated_at', 'Recently added']];

export default function Index() {
    const { t } = useTranslation();
    const { items, summary, filters, categories, auth } = usePage<Props>().props;
    const [search, setSearch] = useState(filters.search || '');
    const [isSearching, setIsSearching] = useState(false);
    const [showFilters, setShowFilters] = useState(Boolean(filters.category_id));
    const [uploading, setUploading] = useState(false);
    const fileInput = useRef<HTMLInputElement>(null);
    useFlashMessages();

    const can = (permission: string) => Boolean(auth?.user?.permissions?.includes(permission));
    const navigate = (extra: Record<string, string | number>) =>
        router.get(route('product-service.recipes.index'), { ...filters, ...extra }, { preserveState: true, replace: true });
    const filterCount = filters.category_id ? 1 : 0;

    // Live search, like the other list pages.
    useEffect(() => {
        const term = search.trim();
        if (term === (filters.search || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('product-service.recipes.index'), { ...filters, search: term, page: 1 }, {
                preserveState: true, preserveScroll: true, replace: true, only: ['items', 'filters'], onFinish: () => setIsSearching(false),
            });
        }, term ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    const upload = (file: File | undefined) => {
        if (!file) return;
        setUploading(true);
        router.post(route('product-service.recipes.import'), { file }, {
            forceFormData: true,
            onFinish: () => { setUploading(false); if (fileInput.current) fileInput.current.value = ''; },
        });
    };

    const importButton = can('create-products') ? (
        <>
            <input ref={fileInput} type="file" accept=".xlsx,.xls" className="hidden" onChange={e => upload(e.target.files?.[0])} />
            <Button size="sm" variant="outline" disabled={uploading} onClick={() => fileInput.current?.click()}>
                <Upload className="mr-2 h-4 w-4" />{uploading ? t('Importing...') : t('Import products & BoM (Excel)')}
            </Button>
        </>
    ) : undefined;

    const edit = (id: number) => router.visit(route('product-service.recipes.edit', id));

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Product & Service') }, { label: t('Recipes (BoM)') }]}
            pageTitle={t('Recipes (Bill of Materials)')}
            pageActions={importButton}
        >
            <Head title={t('Recipes (BoM)')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <SummaryCards label={t('Recipe summary')} cards={[
                    { label: t('Menu items'), value: summary.total, icon: Utensils, tone: 'blue', show: summary.total > 0 },
                    { label: t('With a recipe'), value: summary.with_recipe, icon: ChefHat, tone: 'emerald', show: summary.with_recipe > 0 },
                    { label: t('Still need a recipe'), value: summary.without_recipe, icon: ClipboardList, tone: 'amber', highlight: true, show: summary.without_recipe > 0 },
                ]} />

                <ListToolbar
                    searchValue={search}
                    onSearchChange={setSearch}
                    onSubmit={() => navigate({ search: search.trim(), page: 1 })}
                    searching={isSearching}
                    searchPlaceholder={t('Search menu items by name, code or category')}
                    sorts={sorts}
                    sort={filters.sort}
                    direction={filters.direction}
                    sortLabel={t('Sort menu items')}
                    onSort={value => navigate({ sort: value, page: 1 })}
                    onDirection={() => navigate({ direction: filters.direction === 'desc' ? 'asc' : 'desc' })}
                    filterCount={filterCount}
                    showFilters={showFilters}
                    onToggleFilters={() => setShowFilters(value => !value)}
                    tabs={[
                        { value: 'all', label: t('All menu items') },
                        { value: 'with', label: t('With a recipe') },
                        { value: 'without', label: t('No recipe yet') },
                    ]}
                    activeTab={filters.view}
                    onTab={value => navigate({ view: value, page: 1 })}
                    tabsLabel={t('Recipe views')}
                    filtersClassName="sm:grid-cols-2 lg:grid-cols-[1fr_auto]"
                    filters={<>
                        <FilterSelect label={t('Category')} value={String(filters.category_id || '')} anyLabel={t('Any category')}
                            options={categories.map(c => [String(c.id), c.name] as [string, string])} onChange={value => navigate({ category_id: value, page: 1 })} />
                        <Button variant="ghost" className="self-end text-muted-foreground" disabled={!filterCount} onClick={() => navigate({ category_id: '', page: 1 })}>{t('Clear filters')}</Button>
                    </>}
                />

                <TableCard
                    gridClass={GRID}
                    headers={[
                        { label: t('Menu item') }, { label: t('Selling price'), right: true }, { label: t('Recipe') },
                        { label: t('Cost / portion'), right: true }, { label: t('Margin'), right: true }, { label: '' },
                    ]}
                    isEmpty={!items.data.length}
                    empty={<EmptyList icon={ChefHat} title={t('No menu items found')}
                        description={search || filters.view !== 'all' || filterCount ? t('Adjust your search or filters.') : t('Import your product list and recipes, or add items with a selling price first.')} />}
                    footer={items.total > 0 ? <Pagination data={items} onPageChange={page => navigate({ page })} /> : undefined}
                >
                    {items.data.map(row => (
                        <TableRow key={row.id} gridClass={GRID} onClick={can('edit-products') ? () => edit(row.id) : undefined}>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <IconTile icon={row.has_recipe ? ChefHat : Utensils} tone={row.has_recipe ? 'emerald' : 'slate'} />
                                <RowTitle title={row.name} subtitle={[row.sku, row.category].filter(Boolean).join(' · ') || undefined} />
                            </div>
                            <Metric label={t('Selling price')}>{formatCurrency(row.sale_price)}</Metric>
                            <div>
                                {row.has_recipe
                                    ? <Pill tone={row.recipe_active === false ? 'amber' : 'emerald'}>{row.ingredients} {t('ingredients')}{row.recipe_active === false ? ` · ${t('inactive')}` : ''}</Pill>
                                    : <Pill tone="slate">{t('No recipe')}</Pill>}
                            </div>
                            <Metric label={t('Cost / portion')}>{row.cost === null ? <span className="text-slate-400">-</span> : formatCurrency(row.cost)}</Metric>
                            <div className="flex justify-between text-sm xl:block xl:text-right">
                                <span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Margin')}</span>
                                {row.margin === null
                                    ? <span className="text-slate-400">-</span>
                                    : <span className={`font-semibold tabular-nums ${row.margin < 0 ? 'text-rose-600 dark:text-rose-300' : 'text-emerald-700 dark:text-emerald-300'}`}><bdi>{formatCurrency(row.margin)}</bdi> <span dir="ltr" className="text-xs font-medium">({row.margin_percent}%)</span></span>}
                            </div>
                            <RowActions>
                                {can('edit-products') && (
                                    <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={row.has_recipe ? t('Edit recipe') : t('Add recipe')} aria-label={row.has_recipe ? t('Edit recipe') : t('Add recipe')} onClick={() => edit(row.id)}>
                                        <Pencil className="h-4 w-4" />
                                    </Button>
                                )}
                            </RowActions>
                        </TableRow>
                    ))}
                </TableCard>
            </div>
        </AuthenticatedLayout>
    );
}
