import { useMemo, useRef, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { DataTable } from '@/components/ui/data-table';
import { Badge } from '@/components/ui/badge';
import { SearchInput } from '@/components/ui/search-input';
import NoRecordsFound from '@/components/no-records-found';
import { formatCurrency } from '@/utils/helpers';
import { ChefHat, Pencil, Upload } from 'lucide-react';

interface RecipeRow {
    id: number;
    name: string;
    sku: string | null;
    category: string | null;
    sale_price: number;
    has_recipe: boolean;
    ingredients: number;
    cost: number | null;
    margin: number | null;
    margin_percent: number | null;
}

interface Props {
    items: RecipeRow[];
    auth: { user: { permissions: string[] } };
    [key: string]: unknown;
}

export default function Index() {
    const { t } = useTranslation();
    const { items, auth } = usePage<Props>().props;
    const [search, setSearch] = useState('');
    const [onlyRecipes, setOnlyRecipes] = useState(false);
    const [uploading, setUploading] = useState(false);
    const fileInput = useRef<HTMLInputElement>(null);

    useFlashMessages();

    const rows = useMemo(
        () =>
            items.filter(
                (i) =>
                    (!onlyRecipes || i.has_recipe) &&
                    `${i.name} ${i.sku ?? ''} ${i.category ?? ''}`.toLowerCase().includes(search.toLowerCase()),
            ),
        [items, search, onlyRecipes],
    );

    const canEdit = auth.user?.permissions?.includes('edit-products');
    const canImport = auth.user?.permissions?.includes('create-products');

    const upload = (file: File | undefined) => {
        if (!file) return;
        setUploading(true);
        router.post(route('product-service.recipes.import'), { file }, {
            forceFormData: true,
            onFinish: () => {
                setUploading(false);
                if (fileInput.current) fileInput.current.value = '';
            },
        });
    };

    const columns = [
        { key: 'name', header: t('Menu Item'), render: (_: unknown, r: RecipeRow) => (
            <div>
                <div className="font-medium">{r.name}</div>
                <div className="text-xs text-muted-foreground">{[r.sku, r.category].filter(Boolean).join(' · ')}</div>
            </div>
        ) },
        { key: 'sale_price', header: t('Selling Price'), render: (v: number) => formatCurrency(v) },
        { key: 'has_recipe', header: t('Recipe'), render: (_: unknown, r: RecipeRow) =>
            r.has_recipe
                ? <Badge variant="secondary">{r.ingredients} {t('ingredients')}</Badge>
                : <Badge variant="outline" className="text-muted-foreground">{t('No recipe')}</Badge> },
        { key: 'cost', header: t('Cost / Portion'), render: (v: number | null) => (v === null ? '-' : formatCurrency(v)) },
        { key: 'margin', header: t('Margin'), render: (_: unknown, r: RecipeRow) =>
            r.margin === null ? '-' : (
                <span className={r.margin < 0 ? 'text-red-600' : 'text-green-700'}>
                    {formatCurrency(r.margin)} ({r.margin_percent}%)
                </span>
            ) },
        ...(canEdit ? [{ key: 'actions', header: t('Action'), render: (_: unknown, r: RecipeRow) => (
            <Button asChild variant="ghost" size="sm" className="h-8 w-8 p-0 text-blue-600">
                <Link href={route('product-service.recipes.edit', r.id)} title={r.has_recipe ? t('Edit recipe') : t('Add recipe')}>
                    <Pencil className="h-4 w-4" />
                </Link>
            </Button>
        ) }] : []),
    ];

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Product & Service') }, { label: t('Recipes (BoM)') }]}
            pageTitle={t('Recipes (Bill of Materials)')}
        >
            <Head title={t('Recipes (BoM)')} />
            <Card className="shadow-sm">
                <CardContent className="p-6 space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex flex-wrap items-center gap-3">
                            <div className="w-72">
                                <SearchInput value={search} onChange={setSearch} onSearch={() => {}} placeholder={t('Search menu items...')} />
                            </div>
                            <label className="flex items-center gap-2 text-sm">
                                <input type="checkbox" checked={onlyRecipes} onChange={(e) => setOnlyRecipes(e.target.checked)} />
                                {t('Only items with a recipe')}
                            </label>
                        </div>
                        {canImport && (
                            <>
                                <input ref={fileInput} type="file" accept=".xlsx,.xls" className="hidden" onChange={(e) => upload(e.target.files?.[0])} />
                                <Button size="sm" variant="outline" disabled={uploading} onClick={() => fileInput.current?.click()}>
                                    <Upload className="h-4 w-4 mr-2" />
                                    {uploading ? t('Importing...') : t('Import products & BoM (Excel)')}
                                </Button>
                            </>
                        )}
                    </div>

                    <div className="overflow-y-auto max-h-[75vh] w-full">
                        <div className="min-w-[700px]">
                            <DataTable
                                data={rows}
                                columns={columns}
                                emptyState={
                                    <NoRecordsFound
                                        icon={ChefHat}
                                        title={t('No menu items found')}
                                        description={t('Import your product list and recipes, or add items with a selling price first.')}
                                        className="h-auto"
                                    />
                                }
                            />
                        </div>
                    </div>
                </CardContent>
            </Card>
        </AuthenticatedLayout>
    );
}
