import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Dialog } from '@/components/ui/dialog';
import { SearchInput } from '@/components/ui/search-input';
import { PerPageSelector } from '@/components/ui/per-page-selector';
import { FilterButton } from '@/components/ui/filter-button';
import { Pagination } from '@/components/ui/pagination';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { Plus, Edit, Trash2, Monitor, Eye, ShoppingBag, Tag, Receipt, RotateCcw, Clock, DollarSign, TrendingUp, Hash } from 'lucide-react';
import NoRecordsFound from '@/components/no-records-found';
import { formatCurrency } from '@/utils/helpers';
import Create from './Create';
import EditCounter from './Edit';
import ViewCounter from './View';

interface PosCounter {
    id: number;
    name: string;
    code: string;
    status: boolean;
    description?: string;
    created_at: string;
    orders_count: number;
    total_sales: number;
    total_discount: number;
    total_tax: number;
    return_amount: number;
    today_sales: number;
    today_profit: number;
    opened_at: string | null;
}

interface IndexProps {
    counters: { data: PosCounter[]; links: any[]; meta: any; };
    auth: { user: { permissions: string[] } };
}

interface ModalState {
    isOpen: boolean;
    mode: string;
    data: PosCounter | null;
}

export default function Index() {
    const { t } = useTranslation();
    const { counters, auth } = usePage<IndexProps>().props;
    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState({
        search: urlParams.get('search') || '',
        status: urlParams.get('status') || '',
    });
    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'desc');
    const [showFilters, setShowFilters] = useState(false);
    const [modalState, setModalState] = useState<ModalState>({ isOpen: false, mode: '', data: null });

    useFlashMessages();

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'pos.billing-counters.destroy',
        defaultMessage: t('Are you sure you want to delete this POS Counter?'),
    });

    const handleFilter = () => {
        router.get(route('pos.billing-counters'), { ...filters, per_page: perPage, sort: sortField, direction: sortDirection }, {
            preserveState: true, replace: true,
        });
    };

    const clearFilters = () => {
        setFilters({ search: '', status: '' });
        router.get(route('pos.billing-counters'), { per_page: perPage });
    };

    const openModal = (mode: 'add' | 'edit' | 'view', data: PosCounter | null = null) => {
        setModalState({ isOpen: true, mode, data });
    };

    const closeModal = () => setModalState({ isOpen: false, mode: '', data: null });

    const formatDate = (dateStr: string | null) => {
        if (!dateStr) return '—';
        return new Date(dateStr).toLocaleString('en-GB', {
            day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit'
        });
    };

    return (
        <TooltipProvider>
            <AuthenticatedLayout
                breadcrumbs={[
                    { label: t('POS'), url: route('pos.index') },
                    { label: t('POS Billing Counters') },
                ]}
                pageTitle={t('Manage POS Billing Counters')}
                pageActions={
                    auth.user?.permissions?.includes('create-pos-billing-counters') && (
                        <Button size="sm" onClick={() => openModal('add')}>
                            <Plus className="h-4 w-4" />  
                        </Button>
                    )
                }
            >
                <Head title={t('POS Billing Counters')} />

                <Card className="shadow-sm dark:bg-black dark:border-gray-800">
                    {/* Toolbar */}
                    <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-gray-50/50 dark:bg-black dark:border-gray-800">
                        <div className="flex flex-col gap-3 sm:gap-4">
                            <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-3">
                                <div className="flex-1 min-w-0">
                                    <SearchInput
                                        value={filters.search}
                                        onChange={(value) => setFilters({ ...filters, search: value })}
                                        onSearch={handleFilter}
                                        placeholder={t('Search by name or code...')}
                                        className="w-full"
                                    />
                                </div>
                                <div className="flex items-center gap-2 flex-shrink-0">
                                    <PerPageSelector routeName="pos.billing-counters" filters={{ ...filters }} />
                                    <div className="relative">
                                        <FilterButton showFilters={showFilters} onToggle={() => setShowFilters(!showFilters)} />
                                        {filters.status && (
                                            <span className="absolute -top-2 -right-2 bg-primary text-primary-foreground text-xs rounded-full h-5 w-5 flex items-center justify-center font-medium">1</span>
                                        )}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </CardContent>

                    {/* Filters */}
                    {showFilters && (
                        <CardContent className="p-6 bg-blue-50/30 dark:bg-blue-950/20 border-b dark:border-gray-800">
                            <div className="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-4 gap-4">
                                <div>
                                    <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Status')}</label>
                                    <Select
                                        value={filters.status || 'all'}
                                        onValueChange={(value) => setFilters({ ...filters, status: value === 'all' ? '' : value })}
                                    >
                                        <SelectTrigger><SelectValue placeholder={t('All Statuses')} /></SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">{t('All Statuses')}</SelectItem>
                                            <SelectItem value="active">{t('Active')}</SelectItem>
                                            <SelectItem value="inactive">{t('Inactive')}</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="flex items-end gap-2">
                                    <Button onClick={handleFilter} size="sm">{t('Apply')}</Button>
                                    <Button variant="outline" onClick={clearFilters} size="sm">{t('Clear')}</Button>
                                </div>
                            </div>
                        </CardContent>
                    )}

                    {/* Grid */}
                    <CardContent className="p-4">
                        {counters.data.length > 0 ? (
                            <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 gap-4">
                                {counters.data.map((counter) => (
                                    <div key={counter.id} className="rounded-xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-black shadow-sm hover:shadow-md transition-shadow overflow-hidden flex flex-col">

                                        {/* Card Header */}
                                        <div className="p-4 pb-3 border-b border-gray-100 dark:border-gray-800">
                                            <div className="flex items-start justify-between gap-2">
                                                <div className="flex items-center gap-3 min-w-0">
                                                    <div className="p-2 bg-green-50 dark:bg-green-950 rounded-lg shrink-0">
                                                        <Monitor className="h-5 w-5 text-green-600 dark:text-green-400" />
                                                    </div>
                                                    <div className="min-w-0">
                                                        <h3 className="font-bold text-gray-900 dark:text-white text-base truncate">{counter.name}</h3>
                                                        <div className="flex items-center gap-1.5 mt-0.5">
                                                            <Hash className="h-3 w-3 text-gray-400 dark:text-gray-500" />
                                                            <span className="text-xs text-gray-500 dark:text-gray-400">{counter.code}</span>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div className="flex items-center gap-1.5 shrink-0">
                                                    <span className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium ${counter.status ? 'bg-green-100 dark:bg-green-950 text-green-700 dark:text-green-400' : 'bg-red-100 dark:bg-red-950 text-red-700 dark:text-red-400'}`}>
                                                        <span className={`h-1.5 w-1.5 rounded-full ${counter.status ? 'bg-green-500' : 'bg-red-500'}`} />
                                                        {counter.status ? t('Active') : t('Inactive')}
                                                    </span>
                                                </div>
                                            </div>
                                        </div>

                                        {/* Stats Row — All Time highlight boxes */}
                                        <div className="flex-1 flex flex-col">
                                        <div className="grid grid-cols-2 divide-x divide-gray-100 dark:divide-gray-800 bg-gray-50/50 dark:bg-black/50">
                                            <div className="p-3 text-center">
                                                <p className="text-lg font-bold text-gray-900 dark:text-white">{counter.orders_count ?? 0}</p>
                                                <p className="text-xs text-gray-500 dark:text-gray-400">{t('All Orders')}</p>
                                                <p className="text-xs text-gray-400 dark:text-gray-500">{t('Total Count')}</p>
                                            </div>
                                            <div className="p-3 text-center">
                                                <p className="text-lg font-bold text-gray-900 dark:text-white">{formatCurrency(counter.total_sales ?? 0)}</p>
                                                <p className="text-xs text-gray-500 dark:text-gray-400">{t('All Time Sales')}</p>
                                                <p className="text-xs text-gray-400 dark:text-gray-500">{t('Net Amount')}</p>
                                            </div>
                                        </div>

                                        {/* Detail Rows — Today's data */}
                                        <div className="p-4 space-y-2">
                                            <div className="flex items-center justify-between text-sm">
                                                <span className="flex items-center gap-2 text-gray-500 dark:text-gray-400">
                                                    <Tag className="h-3.5 w-3.5" /> {t("Today's Discount")}
                                                </span>
                                                <span className="font-medium text-gray-800 dark:text-gray-200">{formatCurrency(counter.total_discount ?? 0)}</span>
                                            </div>
                                            <div className="flex items-center justify-between text-sm">
                                                <span className="flex items-center gap-2 text-gray-500 dark:text-gray-400">
                                                    <Receipt className="h-3.5 w-3.5" /> {t("Today's Tax")}
                                                </span>
                                                <span className="font-medium text-gray-800 dark:text-gray-200">{formatCurrency(counter.total_tax ?? 0)}</span>
                                            </div>
                                            <div className="flex items-center justify-between text-sm">
                                                <span className="flex items-center gap-2 text-gray-500 dark:text-gray-400">
                                                    <RotateCcw className="h-3.5 w-3.5" /> {t("Today's Returns")}
                                                </span>
                                                <span className="font-medium text-gray-800 dark:text-gray-200">{formatCurrency(counter.return_amount ?? 0)}</span>
                                            </div>
                                        </div>

                                        {/* Opened At */}
                                        {counter.opened_at && (
                                            <div className="px-4 pb-3">
                                                <div className="flex items-center gap-1.5 text-xs text-gray-400 dark:text-gray-500">
                                                    <Clock className="h-3 w-3" />
                                                    <span>{t('Opened At')}: {formatDate(counter.opened_at)}</span>
                                                </div>
                                            </div>
                                        )}
                                        </div>{/* end flex-1 */}

                                        {/* Today's Stats */}
                                        <div className="grid grid-cols-2 divide-x divide-gray-100 dark:divide-gray-800 bg-green-50/40 dark:bg-green-950/20 border-t border-gray-100 dark:border-gray-800">
                                            <div className="p-3">
                                                <div className="flex items-center gap-1.5 mb-1">
                                                    <DollarSign className="h-3.5 w-3.5 text-green-500" />
                                                    <span className="text-xs text-gray-500 dark:text-gray-400">{t("Today's Total Sales")}</span>
                                                </div>
                                                <p className="text-base font-bold text-green-600 dark:text-green-400">{formatCurrency(counter.today_sales ?? 0)}</p>
                                            </div>
                                            <div className="p-3">
                                                <div className="flex items-center gap-1.5 mb-1">
                                                    <TrendingUp className="h-3.5 w-3.5 text-green-500" />
                                                    <span className="text-xs text-gray-500 dark:text-gray-400">{t("Today's Profit")}</span>
                                                </div>
                                                <p className="text-base font-bold text-green-600 dark:text-green-400">{formatCurrency(counter.today_profit ?? 0)}</p>
                                            </div>
                                        </div>

                                        {/* Card Footer Actions */}
                                        <div className="flex items-center justify-between px-4 py-3 border-t border-gray-100 dark:border-gray-800 bg-white dark:bg-black">
                                            <div className="flex items-center gap-1 ml-auto">
                                            {auth.user?.permissions?.includes('view-pos-billing-counters') && (
                                                <Button variant="ghost" size="sm" onClick={() => openModal('view', counter)} className="h-8 w-8 p-0 text-green-600 dark:text-green-400 hover:text-green-700 dark:hover:text-green-300">
                                                    <Eye className="h-4 w-4" /> 
                                                </Button>
                                            )}
                                                {auth.user?.permissions?.includes('edit-pos-billing-counters') && (
                                                    <Tooltip delayDuration={0}>
                                                        <TooltipTrigger asChild>
                                                            <Button variant="ghost" size="sm" onClick={() => openModal('edit', counter)} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300">
                                                                <Edit className="h-4 w-4" />
                                                            </Button>
                                                        </TooltipTrigger>
                                                        <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                                                    </Tooltip>
                                                )}
                                                {auth.user?.permissions?.includes('delete-pos-billing-counters') && (
                                                    <Tooltip delayDuration={0}>
                                                        <TooltipTrigger asChild>
                                                            <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(counter.id)} className="h-8 w-8 p-0 text-destructive hover:text-destructive">
                                                                <Trash2 className="h-4 w-4" />
                                                            </Button>
                                                        </TooltipTrigger>
                                                        <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                                                    </Tooltip>
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <NoRecordsFound
                                icon={Monitor}
                                title={t('No POS Billing Counters found')}
                                description={t('Get started by creating your first POS Billing Counter.')}
                                hasFilters={!!(filters.search || filters.status)}
                                onClearFilters={clearFilters}
                                createPermission="create-pos-billing-counters"
                                onCreateClick={() => openModal('add')}
                                createButtonText={t('Create Billing Counter')}
                            />
                        )}
                    </CardContent>

                    <CardContent className="px-2 sm:px-4 py-2 border-t dark:border-gray-800 bg-gray-50/30 dark:bg-black overflow-x-auto">
                        <Pagination data={counters} routeName="pos.billing-counters" filters={{ ...filters, per_page: perPage }} />
                    </CardContent>
                </Card>

                <ConfirmationDialog
                    open={deleteState.isOpen}
                    onOpenChange={closeDeleteDialog}
                    title={t('Delete POS Billing Counter')}
                    message={deleteState.message}
                    confirmText={t('Delete')}
                    onConfirm={confirmDelete}
                    variant="destructive"
                />

                <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                    {modalState.mode === 'add' && <Create onSuccess={closeModal} />}
                    {modalState.mode === 'edit' && modalState.data && <EditCounter counter={modalState.data} onSuccess={closeModal} />}
                    {modalState.mode === 'view' && modalState.data && <ViewCounter counter={modalState.data} />}
                </Dialog>
            </AuthenticatedLayout>
        </TooltipProvider>
    );
}
