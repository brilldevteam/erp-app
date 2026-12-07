import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent } from "@/components/ui/card";
import { DataTable } from "@/components/ui/data-table";
import { BarChart3 } from "lucide-react";
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import { PerPageSelector } from '@/components/ui/per-page-selector';
import NoRecordsFound from '@/components/no-records-found';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { usePageButtons } from '@/hooks/usePageButtons';
interface BudgetMonitoring {
    id: number;
    budget?: { budget_name: string; };
    monitoring_date: string;
    total_allocated: number;
    total_spent: number;
    total_remaining: number;
    variance_amount: number;
    variance_percentage: number;
}

export default function Index() {
    const { t } = useTranslation();
    const { budgetMonitorings } = usePage<any>().props;
    const urlParams = new URLSearchParams(window.location.search);

    const [search, setSearch] = useState(urlParams.get('search') || '');
    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'asc');

    useFlashMessages();
    const googleDriveBtn = usePageButtons('googleDriveBtn', { module: 'Budget Monitoring', settingKey: 'GoogleDrive Budget Monitoring' });
    const oneDriveBtn = usePageButtons('oneDriveBtn', { module: 'Budget Monitoring', settingKey: 'OneDrive Budget Monitoring' });

    const handleSearch = () => {
        router.get(route('budget-planner.budget-monitorings.index'), {
            search: search,
            per_page: perPage,
            sort: sortField,
            direction: sortDirection
        }, {
            preserveState: true,
            replace: true
        });
    };

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);

        router.get(route('budget-planner.budget-monitorings.index'), {
            search: search,
            per_page: perPage,
            sort: field,
            direction: direction
        }, {
            preserveState: true,
            replace: true
        });
    };

    const tableColumns = [
        {
            key: 'budget_id',
            header: t('Budget'),
            sortable: true,
            render: (value: any, row: BudgetMonitoring) => row.budget?.budget_name || '-'
        },
        {
            key: 'monitoring_date',
            header: t('Date'),
            sortable: true,
             render: (value: string) => value ? formatDate(value) : '-'
        },
        {
            key: 'total_allocated',
            header: t('Allocated'),
            sortable: false,
            render: (value: number) => formatCurrency(value)
        },
        {
            key: 'total_spent',
            header: t('Spent'),
            sortable: false,
            render: (value: number) => formatCurrency(value)
        },
        {
            key: 'total_remaining',
            header: t('Remaining'),
            sortable: false,
            render: (value: number) => formatCurrency(value)
        },
        {
            key: 'variance_percentage',
            header: t('Variance %'),
            sortable: false,
            render: (value: any) => `${Number(value || 0).toFixed(2)}%`
        }
    ];

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('Budget Planner')},
                {label: t('Budget Monitoring')}
            ]}
            pageTitle={t('Budget Monitoring')}
            pageActions={
                <div className="flex gap-2">
                    {googleDriveBtn.map((button) => (
                        <div key={button.id}>{button.component}</div>
                    ))}
                    {oneDriveBtn.map((button) => (
                        <div key={button.id}>{button.component}</div>
                    ))}
                </div>
            }
        >
            <Head title={t('Budget Monitoring')} />

            <Card className="shadow-sm">
                <CardContent className="p-6 border-b bg-gray-50/50">
                    <div className="flex items-center justify-between gap-4">
                        <div className="flex-1 max-w-md">
                            <SearchInput
                                value={search}
                                onChange={(value) => setSearch(value)}
                                onSearch={handleSearch}
                                placeholder={t('Search Budget Monitoring...')}
                            />
                        </div>
                        <div className="flex items-center gap-3">
                            <PerPageSelector
                                routeName="budget-planner.budget-monitorings.index"
                                filters={{ search, per_page: perPage }}
                            />
                        </div>
                    </div>
                </CardContent>

                <CardContent className="p-0">
                    <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 max-h-[70vh] rounded-none w-full">
                        <div className="min-w-[800px]">
                            <DataTable
                                data={budgetMonitorings?.data || []}
                                columns={tableColumns}
                                onSort={handleSort}
                                sortKey={sortField}
                                sortDirection={sortDirection as 'asc' | 'desc'}
                                className="rounded-none"
                                emptyState={
                                    <NoRecordsFound
                                        icon={BarChart3}
                                        title={t('No Budget Monitoring found')}
                                        description={t('Budget monitoring data will appear here.')}
                                        hasFilters={!!search}
                                        className="h-auto"
                                    />
                                }
                            />
                        </div>
                    </div>
                </CardContent>

                <CardContent className="px-4 py-2 border-t bg-gray-50/30">
                    <Pagination
                        data={budgetMonitorings || { data: [], links: [], meta: {} }}
                        routeName="budget-planner.budget-monitorings.index"
                        filters={{ search, per_page: perPage }}
                    />
                </CardContent>
            </Card>
        </AuthenticatedLayout>
    );
}
