import { useState, useEffect } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { usePageButtons } from '@/hooks/usePageButtons';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Card, CardContent } from "@/components/ui/card";
import { Button } from "@/components/ui/button";
import { Dialog } from "@/components/ui/dialog";
import { SearchInput } from "@/components/ui/search-input";
import { ListGridToggle } from "@/components/ui/list-grid-toggle";
import { PerPageSelector } from "@/components/ui/per-page-selector";
import { FilterButton } from "@/components/ui/filter-button";
import { DataTable } from "@/components/ui/data-table";
import { Pagination } from "@/components/ui/pagination";

import { ConfirmationDialog } from "@/components/ui/confirmation-dialog";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Input } from "@/components/ui/input";

import { Plus, Edit as EditIcon, Trash2, RotateCcw, Clock, CheckCircle, Eye, User, Calendar, Tag, Hash, ClipboardList, AlertTriangle, XCircle, FileImage } from "lucide-react";
import { DateRangePicker } from '@/components/ui/date-range-picker';
import { cn } from '@/lib/utils';
import { useTranslation } from 'react-i18next';
import { formatDate, getImagePath } from '@/utils/helpers';
import Create from './Create';
import EditAssetAssignment from './Edit';
import ReturnAsset from './ReturnAsset';
import ViewAssetAssignment from './View';
import { AssetAssignmentsIndexProps, AssetAssignmentModalState, AssetAssignmentFilters, AssetAssignment, AssignmentStats } from './types';
import axios from 'axios';

// ── Sparkline (recharts AreaChart) ────────────────────────────────────────────────
import { AreaChart as RechartsAreaChart, Area, ResponsiveContainer as RC } from 'recharts';

const sparkData = [30, 45, 35, 55, 42, 60, 50, 70, 58, 75].map((v, i) => ({ i, v }));

const Sparkline = ({ color }: { color: string }) => (
    <RC width={80} height={36}>
        <RechartsAreaChart data={sparkData} margin={{ top: 2, right: 0, bottom: 2, left: 0 }}>
            <defs>
                <linearGradient id={`sg-${color.replace('#', '')}`} x1="0" y1="0" x2="0" y2="1">
                    <stop offset="5%" stopColor={color} stopOpacity={0.3} />
                    <stop offset="95%" stopColor={color} stopOpacity={0} />
                </linearGradient>
            </defs>
            <Area type="monotone" dataKey="v" stroke={color} strokeWidth={2} fill={`url(#sg-${color.replace('#', '')})`} dot={false} isAnimationActive={false} />
        </RechartsAreaChart>
    </RC>
);

// ── Circular progress ring (recharts RadialBarChart) ────────────────────────
import { RadialBarChart, RadialBar, ResponsiveContainer } from 'recharts';

const RingProgress = ({ pct, color }: { pct: number; color: string }) => {
    const coloredEnd = 90 - (pct / 100) * 360;
    return (
        <div style={{ width: 72, height: 72, position: 'relative' }}>
            {/* Gray full ring (background) */}
            <svg width={72} height={72} style={{ position: 'absolute', top: 0, left: 0 }}>
                <circle cx={36} cy={36} r={30} fill="none" className="stroke-gray-200 dark:stroke-gray-700" strokeWidth={8} />
            </svg>
            {/* Colored arc (progress) */}
            <ResponsiveContainer width={72} height={72}>
                <RadialBarChart cx={36} cy={36} innerRadius={27} outerRadius={34} startAngle={90} endAngle={coloredEnd} data={[{ value: pct, fill: color }]} barSize={8}>
                    <RadialBar dataKey="value" cornerRadius={4} />
                </RadialBarChart>
            </ResponsiveContainer>
            <span style={{ position: 'absolute', inset: 0, display: 'flex', alignItems: 'center', justifyContent: 'center', fontSize: 11, fontWeight: 700, color }}>
                {pct}%
            </span>
        </div>
    );
};

// ── Counter Cards ────────────────────────────────────────────────────────────
interface StatsCardsProps { stats?: AssignmentStats; total: number; }

const StatsCards = ({ stats, total }: StatsCardsProps) => {
    const { t } = useTranslation();
    const s = stats ?? { total: 0, active: 0, returned: 0, overdue: 0 };
    const safeTotal = s.total || total || 1;
    const activePct = Math.round((s.active / safeTotal) * 100);
    const returnPct = Math.round((s.returned / safeTotal) * 100);
    const overduePct = Math.round((s.overdue / safeTotal) * 100);

    const cards = [
        {
            title: t('Total Assignments'),
            value: s.total,
            desc: t('All time assignments'),
            badge: null,
            iconClass: 'text-blue-600 bg-blue-100 dark:bg-blue-950/60 dark:text-blue-400',
            Icon: ClipboardList,
            visual: <Sparkline color="#3B82F6" />,
            badgeColor: 'text-blue-600 dark:text-blue-400',
        },
        {
            title: t('Active Assignments'),
            value: s.active,
            desc: t('Currently active'),
            badge: `↑ ${activePct}% ${t('of total')}`,
            iconClass: 'text-green-600 bg-green-100 dark:bg-green-950/60 dark:text-green-400',
            Icon: CheckCircle,
            visual: <RingProgress pct={activePct} color="#22C55E" />,
            badgeColor: 'text-green-600 dark:text-green-400',
        },
        {
            title: t('Returned Assets'),
            value: s.returned,
            desc: t('Successfully returned'),
            badge: `↑ ${returnPct}% ${t('of total')}`,
            iconClass: 'text-orange-600 bg-orange-100 dark:bg-orange-950/60 dark:text-orange-400',
            Icon: RotateCcw,
            visual: <RingProgress pct={returnPct} color="#F97316" />,
            badgeColor: 'text-orange-500 dark:text-orange-400',
        },
        {
            title: t('Overdue Assignments'),
            value: s.overdue,
            desc: t('Require attention'),
            badge: overduePct > 0 ? `↑ ${overduePct}% ${t('of total')}` : null,
            iconClass: 'text-red-600 bg-red-100 dark:bg-red-950/60 dark:text-red-400',
            Icon: AlertTriangle,
            visual: <RingProgress pct={overduePct} color="#EF4444" />,
            badgeColor: 'text-red-600 dark:text-red-400',
        },
    ];

    return (
        <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3 mb-5">
            {cards.map((c, i) => (
                <div key={i} className="text-left rounded-lg border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-4">
                    <div className="flex items-start justify-between gap-3">
                        <div className="flex items-start gap-3">
                            <span className={`relative h-9 w-9 rounded-md flex items-center justify-center shrink-0 ${c.iconClass}`}>
                                {i === 3 && s.overdue > 0 && (
                                    <span className="absolute inset-0 rounded-md bg-red-400/40 animate-ping" />
                                )}
                                <c.Icon className={cn('h-4 w-4 relative', i === 3 && s.overdue > 0 && 'animate-pulse')} />
                            </span>
                            <div>
                                <p className="text-xs font-medium text-gray-500 dark:text-gray-400">{c.title}</p>
                                <p className="text-2xl font-bold text-gray-900 dark:text-gray-100 mt-1">{c.value}</p>
                                <p className="text-xs text-gray-400 dark:text-gray-500 mt-1">{c.desc}</p>
                                {c.badge && (
                                    <p className={`text-xs font-semibold mt-1 ${c.badgeColor}`}>{c.badge}</p>
                                )}
                            </div>
                        </div>
                        <div className="shrink-0 flex items-center self-stretch">{c.visual}</div>
                    </div>
                </div>
            ))}
        </div>
    );
};

export default function Index() {
    const { assetAssignments, auth, stats } = usePage<AssetAssignmentsIndexProps>().props;
    const { t } = useTranslation();
    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState<AssetAssignmentFilters>({
        asset_name: urlParams.get('asset_name') || '',
        user_name: urlParams.get('user_name') || 'all',
        status: urlParams.get('status') || 'all',
        date_range: urlParams.get('date_range') || '',
    });
    const [pendingDateRange, setPendingDateRange] = useState(urlParams.get('date_range') || '');

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'asc');
    const [viewMode, setViewMode] = useState<'list' | 'grid'>(urlParams.get('view') as 'list' | 'grid' || 'grid');
    const [modalState, setModalState] = useState<AssetAssignmentModalState & { mode: string }>({
        isOpen: false,
        mode: '',
        data: null
    });
    const [users, setUsers] = useState<any[]>([]);
    const [isInitialMount, setIsInitialMount] = useState(true);

    useFlashMessages();

    useEffect(() => {
        if (isInitialMount) { setIsInitialMount(false); return; }
        handleFilter();
    }, [filters.user_name, filters.status, filters.condition]); // eslint-disable-line react-hooks/exhaustive-deps

    useEffect(() => {
        const fetchUsers = async () => {
            try {
                const response = await axios.get(route('assets.asset-assignments.users'));
                setUsers(response.data);
            } catch (error) {
                console.error('Error fetching users:', error);
            }
        };
        fetchUsers();
    }, []);

    const pageButtons = usePageButtons('assetAssignmentBtn', 'Asset Assignment data');

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'assets.asset-assignments.destroy',
        defaultMessage: 'Are you sure you want to delete this asset assignment?'
    });

    const handleFilter = () => {
        const updatedFilters = { ...filters, date_range: pendingDateRange };
        setFilters(updatedFilters);
        router.get(route('assets.asset-assignments.index'), {
            ...updatedFilters,
            per_page: perPage,
            sort: sortField,
            direction: sortDirection,
            view: viewMode
        }, {
            preserveState: true,
            replace: true
        });
    };

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        router.get(route('assets.asset-assignments.index'), {
            ...filters,
            per_page: perPage,
            sort: field,
            direction,
            view: viewMode
        }, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setPendingDateRange('');
        setFilters({ asset_name: '', user_name: 'all', status: 'all', condition: 'all', date_range: '' });
        router.get(route('assets.asset-assignments.index'), { per_page: perPage, view: viewMode });
    };

    const openModal = (mode: 'add' | 'edit' | 'return' | 'view', data: AssetAssignment | null = null) => {
        setModalState({ isOpen: true, mode, data });
    };

    const closeModal = () => {
        setModalState({ isOpen: false, mode: '', data: null });
    };

    const getStatusBadge = (status: string) => {
        const statusConfig = {
            active: { class: 'bg-blue-100 dark:bg-blue-950/40 text-blue-800 dark:text-blue-300', icon: Clock },
            returned: { class: 'bg-red-100 dark:bg-red-950/40 text-red-800 dark:text-red-300', icon: CheckCircle },
        };

        const config = statusConfig[status as keyof typeof statusConfig];
        const Icon = config?.icon || Clock;

        return (
            <span className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold ${config?.class}`}>
                {t(status.charAt(0).toUpperCase() + status.slice(1))}
            </span>
        );
    };

    const getConditionBadge = (condition: string) => {
        if (!condition) return '-';

        const conditionConfig = {
            excellent: 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300',
            good: 'bg-blue-100 dark:bg-blue-950/40 text-blue-800 dark:text-blue-300',
            fair: 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300',
            poor: 'bg-red-100 dark:bg-red-950/40 text-red-800 dark:text-red-300'
        };

        return (
            <span className={`inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold ${conditionConfig[condition as keyof typeof conditionConfig]}`}>
                {t(condition.charAt(0).toUpperCase() + condition.slice(1))}
            </span>
        );
    };

    const tableColumns = [
        {
            key: 'asset.image',
            header: t('Image'),
            sortable: false,
            render: (_: any, assignment: AssetAssignment) => (
                <div className="w-10 h-10 rounded-lg overflow-hidden bg-gray-100 dark:bg-white/5 border flex items-center justify-center cursor-pointer" onClick={() => openModal('view', assignment)}>
                    {assignment.asset.image ? (
                        <img src={getImagePath(assignment.asset.image)} alt={assignment.asset.name} className="w-full h-full object-cover hover:opacity-80 transition-opacity" />
                    ) : (
                        <FileImage className="w-5 h-5 text-gray-400" />
                    )}
                </div>
            )
        },
        {
            key: 'asset.name',
            header: t('Asset'),
            sortable: false,
            render: (_: any, assignment: AssetAssignment) => (
                <div>
                    <div onClick={() => openModal('view', assignment)} className="text-blue-600 dark:text-blue-300 cursor-pointer ">{assignment.asset.name}</div>
                </div>
            )
        },
        {
            key: 'user.name',
            header: t('Assigned To'),
            sortable: false,
            render: (_: any, assignment: AssetAssignment) => (
                <div>
                    <div>{assignment.user.name}</div>
                </div>
            )
        },
        {
            key: 'assigned_date',
            header: t('Assigned Date'),
            sortable: true,
            render: (value: string) => value ? formatDate(value) : '-'
        },
        {
            key: 'expected_return_date',
            header: t('Expected Return'),
            sortable: true,
            render: (value: string, assignment: AssetAssignment) => {
                if (!value) return '-';
                const isOverdue = assignment.status === 'active' && new Date(value) < new Date();
                return (
                    <div>
                        <span className={isOverdue ? 'text-red-600 dark:text-red-300 font-medium' : ''}>{formatDate(value)}</span>
                        {isOverdue && <p className="text-[12px] font-semibold text-red-500">Overdue</p>}
                    </div>
                );
            }
        },
        {
            key: 'status',
            header: t('Status'),
            sortable: false,
            render: (value: string) => getStatusBadge(value)
        },
        {
            key: 'condition',
            header: t('Condition'),
            render: (_: any, assignment: AssetAssignment) => {
                const condition = assignment.status === 'returned' ? assignment.condition_on_return : assignment.condition_on_assignment;
                return getConditionBadge(condition);
            }
        },
        ...(auth.user?.permissions?.some((p: string) => ['edit-asset-assignments', 'delete-asset-assignments', 'view-asset-assignments', 'return-assets'].includes(p)) ? [{
            key: 'actions',
            header: t('Actions'),
            render: (_: any, assignment: AssetAssignment) => (
                <div className="flex gap-1">
                    <TooltipProvider>
                        {auth.user?.permissions?.includes('return-assets') && assignment.status === 'active' && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => openModal('return', assignment)} className="h-8 w-8 p-0 text-orange-600 dark:text-orange-300 hover:text-orange-700 dark:hover:text-orange-300">
                                        <RotateCcw className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Return')}</p></TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('view-asset-assignments') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => openModal('view', assignment)} className="h-8 w-8 p-0 text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300">
                                        <Eye className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('View')}</p></TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('edit-asset-assignments') && assignment.status === 'active' && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="ghost" size="sm" onClick={() => openModal('edit', assignment)} className="h-8 w-8 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                        <EditIcon className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                            </Tooltip>
                        )}

                        {auth.user?.permissions?.includes('delete-asset-assignments') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => openDeleteDialog(assignment.id)}
                                        className="h-8 w-8 p-0 text-destructive hover:text-destructive"
                                    >
                                        <Trash2 className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                            </Tooltip>
                        )}
                    </TooltipProvider>
                </div>
            )
        }] : [])
    ];

    return (
        <AuthenticatedLayout

            breadcrumbs={[
                { label: t('Assets'), url: route('assets.assets.index') },
                { label: t('Assignments') }
            ]}
            pageTitle={t('Manage Assignments')}
            pageActions={
                <div className="flex gap-2">
                    <TooltipProvider>
                        {auth.user?.permissions?.includes('create-asset-assignments') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button size="sm" onClick={() => openModal('add')}>
                                        <Plus className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Create')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {pageButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                    </TooltipProvider>
                </div>
            }
        >
            <Head title="Asset Assignments" />

            <StatsCards stats={stats} total={assetAssignments.total ?? assetAssignments.data.length} />

            <Card className="shadow-sm">
                <CardContent className="p-4 border-b bg-gray-50/50 dark:bg-gray-800/50">
                    <div className="flex flex-wrap items-center gap-3">
                        <div className="w-full sm:flex-1 sm:min-w-[180px] sm:max-w-xs">
                            <SearchInput
                                value={filters.asset_name}
                                onChange={(value) => setFilters({ ...filters, asset_name: value })}
                                onSearch={handleFilter}
                                placeholder={t('Search by asset name...')}
                            />
                        </div>
                        {auth.user?.permissions?.includes('manage-users') && (
                            <Select value={filters.user_name || 'all'} onValueChange={(value) => setFilters({ ...filters, user_name: value })}>
                                <SelectTrigger className="w-full sm:w-40 text-sm font-normal">
                                    <SelectValue placeholder={t('All Users')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('All Users')}</SelectItem>
                                    {users.map((user: any) => (
                                        <SelectItem key={user.id} value={user.id.toString()}>{user.name}</SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        )}
                        <Select value={filters.status} onValueChange={(value) => setFilters({ ...filters, status: value })}>
                            <SelectTrigger className="w-full sm:w-36 text-sm font-normal">
                                <SelectValue placeholder={t('All Statuses')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{t('All Statuses')}</SelectItem>
                                <SelectItem value="active">{t('Active')}</SelectItem>
                                <SelectItem value="returned">{t('Returned')}</SelectItem>
                            </SelectContent>
                        </Select>
                        <Select value={filters.condition || 'all'} onValueChange={(value) => setFilters({ ...filters, condition: value })}>
                            <SelectTrigger className="w-full sm:w-36 text-sm font-normal">
                                <SelectValue placeholder={t('All Conditions')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{t('All Conditions')}</SelectItem>
                                <SelectItem value="excellent">{t('Excellent')}</SelectItem>
                                <SelectItem value="good">{t('Good')}</SelectItem>
                                <SelectItem value="fair">{t('Fair')}</SelectItem>
                                <SelectItem value="poor">{t('Poor')}</SelectItem>
                            </SelectContent>
                        </Select>
                        <div className="w-full sm:w-56">
                            <DateRangePicker
                                value={pendingDateRange}
                                onChange={(val) => setPendingDateRange(val)}
                                placeholder={t('Assigned date range')}
                            />
                        </div>
                        <TooltipProvider>
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button size="sm" onClick={handleFilter}>
                                        <CheckCircle className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Apply')}</p></TooltipContent>
                            </Tooltip>
                            {filters.date_range && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button size="sm" variant="outline" onClick={() => {
                                            setPendingDateRange('');
                                            setFilters(f => ({ ...f, date_range: '' }));
                                            router.get(route('assets.asset-assignments.index'), {
                                                ...filters,
                                                date_range: '',
                                                per_page: perPage,
                                                sort: sortField,
                                                direction: sortDirection,
                                                view: viewMode
                                            }, { preserveState: true, replace: true });
                                        }}>
                                            <XCircle className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent><p>{t('Clear')}</p></TooltipContent>
                                </Tooltip>
                            )}
                        </TooltipProvider>
                        <div className="w-full sm:w-auto sm:ms-auto flex items-center gap-2">
                            <ListGridToggle
                                currentView={viewMode}
                                routeName="assets.asset-assignments.index"
                                filters={{ ...filters, per_page: perPage }}
                            />
                            <PerPageSelector
                                routeName="assets.asset-assignments.index"
                                filters={{ ...filters, view: viewMode }}
                            />
                        </div>
                    </div>
                </CardContent>

                <CardContent className="p-0">
                    {viewMode === 'list' ? (
                        <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 max-h-[70vh] rounded-none w-full">
                            <div className="min-w-[800px]">
                                <DataTable
                                    data={assetAssignments.data}
                                    columns={tableColumns}
                                    onSort={handleSort}
                                    sortKey={sortField}
                                    sortDirection={sortDirection as 'asc' | 'desc'}
                                    className="rounded-none" emptyState={
                                        <div className="text-center py-8">
                                            <Clock className="h-12 w-12 mx-auto text-gray-400 mb-4" />
                                            <h3 className="text-lg font-medium text-gray-900 dark:text-gray-100 mb-2">{t('No asset assignments found')}</h3>
                                            <p className="text-gray-500 dark:text-gray-400 mb-4">{t('Get started by creating your first asset assignment.')}</p>
                                            {auth.user?.permissions?.includes('create-asset-assignments') && (
                                                <Button onClick={() => openModal('add')}>
                                                    <Plus className="h-4 w-4" />
                                                    {t('Create Assignments')}
                                                </Button>
                                            )}
                                        </div>
                                    }
                                />
                            </div>
                        </div>
                    ) : (
                        <div className="p-4">
                            {assetAssignments.data.length > 0 ? (
                                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-5 gap-4">
                                    {assetAssignments.data.map((assignment) => {
                                        const condition = assignment.status === 'returned' ? assignment.condition_on_return : assignment.condition_on_assignment;
                                        const isOverdue = assignment.status === 'active' && assignment.expected_return_date && new Date(assignment.expected_return_date) < new Date();
                                        return (
                                            <Card key={assignment.id} className="bg-card text-card-foreground shadow-sm p-0 group hover:shadow-lg transition-all duration-200 flex flex-col overflow-hidden border border-gray-200 dark:border-gray-700 rounded-xl">
                                                {/* Header */}
                                                <div className="px-4 pt-4 pb-3">
                                                    <div className="flex items-center gap-3 min-w-0">
                                                        <div onClick={() => openModal('view', assignment)} className="w-10 h-10 rounded-lg overflow-hidden bg-gray-100 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 flex-shrink-0 flex items-center justify-center cursor-pointer">
                                                            {assignment.asset.image ? (
                                                                <img src={getImagePath(assignment.asset.image)} alt={assignment.asset.name} className="w-full h-full object-cover hover:opacity-80 transition-opacity" />
                                                            ) : (
                                                                <FileImage className="w-5 h-5 text-gray-400" />
                                                            )}
                                                        </div>
                                                        <h3 onClick={() => openModal('view', assignment)} className="font-medium text-sm text-blue-600 dark:text-blue-300 truncate leading-tight cursor-pointer ">{assignment.asset.name}</h3>
                                                    </div>
                                                </div>

                                                {/* Divider */}
                                                <div className="mx-4 border-t border-dashed border-gray-300 dark:border-gray-600" />

                                                {/* Body */}
                                                <div className="px-4 py-3 flex-1 space-y-2.5">
                                                    <div className="flex items-center gap-2">
                                                        <User className="h-3.5 w-3.5 text-blue-600 dark:text-blue-300 flex-shrink-0" />
                                                        <div className="min-w-0 flex-1 flex justify-between items-center">
                                                            <span className="text-[10px] text-gray-500 dark:text-gray-400 font-semibold uppercase tracking-wide">{t('Assigned To')}</span>
                                                            <span className="text-xs font-semibold text-gray-700 dark:text-gray-200 truncate ml-2">{assignment.user.name}</span>
                                                        </div>
                                                    </div>
                                                    <div className="flex items-center gap-2">
                                                        <Tag className="h-3.5 w-3.5 text-purple-600 dark:text-purple-300 flex-shrink-0" />
                                                        <div className="min-w-0 flex-1 flex justify-between items-center">
                                                            <span className="text-[10px] text-gray-500 dark:text-gray-400 font-semibold uppercase tracking-wide">{t('Category')}</span>
                                                            <span className="text-xs font-semibold text-gray-700 dark:text-gray-200 truncate ml-2">{assignment.asset.category?.name || '-'}</span>
                                                        </div>
                                                    </div>
                                                    <div className="flex items-center gap-2">
                                                        <Hash className="h-3.5 w-3.5 text-rose-600 dark:text-rose-300 flex-shrink-0" />
                                                        <div className="min-w-0 flex-1 flex justify-between items-center">
                                                            <span className="text-[10px] text-gray-500 dark:text-gray-400 font-semibold uppercase tracking-wide">{t('Serial Code')}</span>
                                                            <span className="text-xs font-semibold text-gray-700 dark:text-gray-200 truncate ml-2">{assignment.asset.serial_code || '-'}</span>
                                                        </div>
                                                    </div>
                                                    <div className="flex items-center gap-2">
                                                        <Calendar className="h-3.5 w-3.5 text-green-600 dark:text-green-300 flex-shrink-0" />
                                                        <div className="min-w-0 flex-1 flex justify-between items-center">
                                                            <span className="text-[10px] text-gray-500 dark:text-gray-400 font-semibold uppercase tracking-wide">{t('Assigned Date')}</span>
                                                            <span className="text-xs font-semibold text-gray-700 dark:text-gray-200">{formatDate(assignment.assigned_date)}</span>
                                                        </div>
                                                    </div>
                                                    <div className="flex items-center gap-2">
                                                        <RotateCcw className="h-3.5 w-3.5 text-orange-600 dark:text-orange-300 flex-shrink-0" />
                                                        <div className="min-w-0 flex-1 flex justify-between items-center">
                                                            <span className="text-[10px] text-gray-500 dark:text-gray-400 font-semibold uppercase tracking-wide">{t('Expected Return')}</span>
                                                            <div className="flex flex-col items-end ml-2">
                                                                <span className={`text-xs font-semibold ${isOverdue ? 'text-red-600 dark:text-red-300' : 'text-gray-700 dark:text-gray-200'}`}>
                                                                    {assignment.expected_return_date ? formatDate(assignment.expected_return_date) : '-'}
                                                                </span>
                                                                {isOverdue && <span className="text-[12 px] font-semibold text-red-500">Overdue</span>}
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                {/* Status & Condition Section */}
                                                <div className="bg-gradient-to-br m-3 from-slate-50 to-slate-100/50 dark:from-gray-700 dark:to-gray-700/50 rounded-xl overflow-hidden border border-slate-200 dark:border-gray-600 shadow-sm">
                                                    <div className="flex items-center justify-between px-3 py-2.5 border-b border-slate-200 dark:border-gray-600">
                                                        <span className="text-[10px] font-bold text-gray-600 dark:text-gray-300 uppercase tracking-wide">{t('Status')}</span>
                                                        {getStatusBadge(assignment.status)}
                                                    </div>
                                                    <div className="flex items-center justify-between px-3 py-2.5 bg-white/50 dark:bg-gray-600/30">
                                                        <span className="text-[10px] font-bold text-gray-600 dark:text-gray-300 uppercase tracking-wide">{t('Condition')}</span>
                                                        {getConditionBadge(condition)}
                                                    </div>
                                                </div>

                                                {/* Actions Footer */}
                                                <div className="flex justify-end gap-0.5 p-3 border-t bg-gray-50/50 dark:bg-gray-800/50 dark:border-gray-700 flex-shrink-0 mt-auto">
                                                    <TooltipProvider>
                                                        {auth.user?.permissions?.includes('return-assets') && assignment.status === 'active' && (
                                                            <Tooltip delayDuration={300}>
                                                                <TooltipTrigger asChild>
                                                                    <Button variant="ghost" size="sm" onClick={() => openModal('return', assignment)} className="h-8 w-8 sm:h-7 sm:w-7 p-0 text-orange-600 dark:text-orange-300 hover:text-orange-700 dark:hover:text-orange-300">
                                                                        <RotateCcw className="h-3.5 w-3.5" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent><p>{t('Return')}</p></TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                        {auth.user?.permissions?.includes('view-asset-assignments') && (
                                                            <Tooltip delayDuration={300}>
                                                                <TooltipTrigger asChild>
                                                                    <Button variant="ghost" size="sm" onClick={() => openModal('view', assignment)} className="h-8 w-8 sm:h-7 sm:w-7 p-0 text-green-600 dark:text-green-300 hover:text-green-700 dark:hover:text-green-300">
                                                                        <Eye className="h-3.5 w-3.5" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent><p>{t('View')}</p></TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                        {auth.user?.permissions?.includes('edit-asset-assignments') && assignment.status === 'active' && (
                                                            <Tooltip delayDuration={300}>
                                                                <TooltipTrigger asChild>
                                                                    <Button variant="ghost" size="sm" onClick={() => openModal('edit', assignment)} className="h-8 w-8 sm:h-7 sm:w-7 p-0 text-blue-600 dark:text-blue-300 hover:text-blue-700 dark:hover:text-blue-300">
                                                                        <EditIcon className="h-3.5 w-3.5" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                        {auth.user?.permissions?.includes('delete-asset-assignments') && (
                                                            <Tooltip delayDuration={300}>
                                                                <TooltipTrigger asChild>
                                                                    <Button
                                                                        variant="ghost"
                                                                        size="sm"
                                                                        onClick={() => openDeleteDialog(assignment.id)}
                                                                        className="h-8 w-8 sm:h-7 sm:w-7 p-0 text-destructive hover:text-destructive"
                                                                    >
                                                                        <Trash2 className="h-3.5 w-3.5" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                    </TooltipProvider>
                                                </div>
                                            </Card>
                                        );
                                    })}
                                </div>
                            ) : (
                                <div className="text-center py-8">
                                    <Clock className="h-12 w-12 mx-auto text-gray-400 mb-4" />
                                    <h3 className="text-lg font-medium text-gray-900 dark:text-gray-100 mb-2">{t('No assignments found')}</h3>
                                    <p className="text-gray-500 dark:text-gray-400 mb-4">{t('Get started by creating your first asset assignment.')}</p>
                                    {auth.user?.permissions?.includes('create-asset-assignments') && (
                                        <Button onClick={() => openModal('add')}>
                                            <Plus className="h-4 w-4 mr-2" />
                                            {t('Create')}
                                        </Button>
                                    )}
                                </div>
                            )}
                        </div>
                    )}
                </CardContent>

                <CardContent className="px-4 py-2 border-t bg-gray-50/30 dark:bg-gray-800/30">
                    <Pagination
                        data={assetAssignments}
                        routeName="assets.asset-assignments.index"
                        filters={{ ...filters, per_page: perPage, view: viewMode }}
                    />
                </CardContent>
            </Card>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && (
                    <Create onSuccess={closeModal} />
                )}
                {modalState.mode === 'edit' && modalState.data && (
                    <EditAssetAssignment
                        assetAssignment={modalState.data}
                        onSuccess={closeModal}
                    />
                )}
                {modalState.mode === 'return' && modalState.data && (
                    <ReturnAsset
                        assetAssignment={modalState.data}
                        onSuccess={closeModal}
                    />
                )}
                {modalState.mode === 'view' && modalState.data && (
                    <ViewAssetAssignment
                        assignment={modalState.data}
                    />
                )}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Asset Assignment')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
