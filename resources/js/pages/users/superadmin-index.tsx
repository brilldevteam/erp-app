import { useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { usePageButtons } from '@/hooks/usePageButtons';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { PerPageSelector } from '@/components/ui/per-page-selector';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { DataTable } from "@/components/ui/data-table";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogDescription, DialogBody } from "@/components/ui/dialog";
import { Label } from "@/components/ui/label";
import { InputError } from "@/components/ui/input-error";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Plus, Edit, Trash2, Key, Users as UsersIcon, User as UserIcon, UserCheck, History, Lock, Building2, Crown, Package, Check, Users, HardDrive, Layers, CheckCircle2, AlertCircle, CalendarClock, Mail, ShieldCheck, ShieldOff } from "lucide-react";
import { Checkbox } from "@/components/ui/checkbox";
import { Badge } from "@/components/ui/badge";
import { getImagePath, formatAdminCurrency, getPackageFavicon, getPackageAlias, formatDate, formatDateTime } from '@/utils/helpers';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { FilterButton } from '@/components/ui/filter-button';
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import { ListGridToggle } from '@/components/ui/list-grid-toggle';
import Create from './create';
import EditUser from './edit';
import ChangePassword from './change-password';
import NoRecordsFound from '@/components/no-records-found';
import { User, UsersIndexProps, UserFilters, UserModalState } from './types';

export default function SuperAdminUsersIndex() {
    const { t } = useTranslation();
    const { users, roles, plans, activeModules = [], auth, companySummary } = usePage<UsersIndexProps>().props;
    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState<UserFilters>({
        name: urlParams.get('name') || '',
        email: urlParams.get('email') || '',
        role: urlParams.get('role') || '',
        is_enable_login: urlParams.get('is_enable_login') || ''
    });

    const [perPage] = useState(urlParams.get('per_page') || '8');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'asc');

    const [viewMode, setViewMode] = useState<'list' | 'grid'>(urlParams.get('view') as 'list' | 'grid' || 'grid');
    const [modalState, setModalState] = useState<UserModalState>({
        isOpen: false,
        mode: '',
        data: null
    });
    const [upgradeForm, setUpgradeForm] = useState({
        plan_id: '',
        duration: 'Month'
    });
    const [assigningPlanId, setAssigningPlanId] = useState<number | string | null>(null);
    const [upgradeView, setUpgradeView] = useState<'plans' | 'custom'>('plans');
    const [selectedModules, setSelectedModules] = useState<string[]>([]);
    const [customCounters, setCustomCounters] = useState<{
        user_counter: number | '';
        storage_limit: number | '';
    }>({
        user_counter: 5,
        storage_limit: 1
    });
    const [customErrors, setCustomErrors] = useState<{
        user_counter?: string;
        storage_limit?: string;
    }>({})
    const [addonSearch, setAddonSearch] = useState('');

    const validateCustomCounters = () => {
        const errors: { user_counter?: string; storage_limit?: string } = {};
        if (customCounters.user_counter === '' || customCounters.user_counter === null || customCounters.user_counter === undefined) {
            errors.user_counter = t('Max Users is required.');
        }
        if (customCounters.storage_limit === '' || customCounters.storage_limit === null || customCounters.storage_limit === undefined) {
            errors.storage_limit = t('Storage Limit is required.');
        }
        setCustomErrors(errors);
        return Object.keys(errors).length === 0;
    };
    const [showFilters, setShowFilters] = useState(false);

    useFlashMessages();

    // Add hook here
    const pageButtons = usePageButtons('userBtn','Test data');

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'users.destroy',
        defaultMessage: t('Are you sure you want to delete this user?')
    });

    const handleFilter = () => {
        router.get(route('users.index'), {...filters, per_page: perPage, sort: sortField, direction: sortDirection, view: viewMode}, {
            preserveState: true,
            replace: true
        });
    };

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        router.get(route('users.index'), {...filters, per_page: perPage, sort: field, direction, view: viewMode}, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({ name: '', email: '', role: '', is_enable_login: '' });
        router.get(route('users.index'), {per_page: perPage, view: viewMode});
    };

    const openModal = (mode: 'add' | 'edit' | 'change-password' | 'upgrade-plan', data: User | null = null) => {
        setModalState({
            isOpen: true,
            mode,
            data
        });
        if (mode === 'upgrade-plan') {
            const freePlan = plans.find(p => p.free_plan);
            setUpgradeForm({
                plan_id: freePlan ? String(freePlan.id) : '',
                duration: 'Month'
            });
            setUpgradeView('plans');
            setSelectedModules([]);
        }
    };

    const closeModal = () => {
        setModalState({
            isOpen: false,
            mode: '',
            data: null
        });
    };

    const subscriptionBadge = (user: User) => {
        const expiring = user.subscription_status === 'Active' && user.plan_days_remaining != null && user.plan_days_remaining <= 30;
        const status = expiring ? 'Expiring Soon' : user.subscription_status || 'No Plan';
        const colors = status === 'Expired' ? 'bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300'
            : status === 'Trial' ? 'bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-300'
            : status === 'Expiring Soon' ? 'bg-orange-100 text-orange-700 dark:bg-orange-950 dark:text-orange-300'
            : status === 'No Plan' || status === 'Free' ? 'bg-muted text-muted-foreground'
            : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300';
        return <span className={`inline-flex shrink-0 items-center gap-1 whitespace-nowrap rounded-full px-1.5 py-0.5 text-[10px] font-semibold ${colors}`}>{status === 'Active' && <CheckCircle2 className="h-3 w-3" />}{t(status)}</span>;
    };

    const userQuota = (user: User) => `${user.active_users_count ?? 0} / ${Number(user.total_user) === -1 ? t('Unlimited') : user.total_user ?? '-'}`;
    const formatStorage = (bytes: number) => {
        const unit = bytes >= 1024 ** 3 ? 'GB' : bytes >= 1024 ** 2 ? 'MB' : 'KB';
        const divisor = unit === 'GB' ? 1024 ** 3 : unit === 'MB' ? 1024 ** 2 : 1024;
        return `${(bytes / divisor).toLocaleString(undefined, { maximumFractionDigits: 2 })} ${unit}`;
    };
    const storageLimit = (user: User) => {
        if (user.storage_limit == null) return '-';
        const kilobytes = Number(user.storage_limit);
        if (kilobytes === -1) return t('Unlimited');
        return formatStorage(kilobytes * 1024);
    };
    const paymentAmount = (user: User) => {
        if (!user.last_payment) return '—';
        const { amount, currency } = user.last_payment;
        try {
            return new Intl.NumberFormat(undefined, { style: 'currency', currency }).format(Number(amount));
        } catch {
            return `${currency} ${Number(amount).toFixed(2)}`;
        }
    };
    const summaryCards = [
        { label: t('Total Companies'), value: companySummary.total_companies, icon: UsersIcon, color: 'bg-primary/10 text-primary', highlighted: true },
        { label: t('Active Subscriptions'), value: companySummary.active_subscriptions, icon: CheckCircle2, color: 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950 dark:text-emerald-400' },
        { label: t('Expiring in 30 Days'), value: companySummary.expiring_soon, icon: CalendarClock, color: 'bg-orange-50 text-orange-500 dark:bg-orange-950 dark:text-orange-400' },
        { label: t('Expired Plans'), value: companySummary.expired_plans, icon: AlertCircle, color: 'bg-rose-50 text-rose-500 dark:bg-rose-950 dark:text-rose-400' },
    ];

    const tableColumns = [
        {
            key: 'name', header: t('User'), sortable: true,
            render: (_: any, user: User) => (
                <div className="flex min-w-[200px] items-center gap-3">
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-xl border bg-primary/5 text-primary">
                        {user.avatar ? <img src={getImagePath(user.avatar)} alt={user.name} className="h-full w-full object-cover" /> : <UserIcon className="h-5 w-5" />}
                    </div>
                    <div className="min-w-0">
                        <p className="max-w-48 truncate font-semibold text-foreground" title={user.name}>{user.name}</p>
                        <p className="mt-0.5 text-xs text-muted-foreground">#{user.id}</p>
                    </div>
                </div>
            ),
        },
        {
            key: 'email', header: t('Contact'), sortable: true,
            render: (_: any, user: User) => <div className="min-w-[180px] space-y-1"><p className="max-w-56 truncate text-sm text-foreground" title={user.email ?? undefined}>{user.email}</p><p className="text-xs text-muted-foreground">{user.mobile_no || '-'}</p><p className={`text-[11px] ${user.email_verified_at ? 'text-emerald-600 dark:text-emerald-400' : 'text-muted-foreground'}`}>{user.email_verified_at ? t('Verified') : t('Unverified')}</p></div>,
        },
        {
            key: 'plan_expire_date', header: t('Subscription'), sortable: true,
            render: (_: any, user: User) => <div className="min-w-36 space-y-1.5"><div className="font-semibold text-foreground">{user.plan_name || t('No Plan')}</div>{subscriptionBadge(user)}<p className="text-[11px] text-muted-foreground">{t('Plan Expiry')}: {user.plan_expire_date ? formatDate(user.plan_expire_date) : '-'}</p></div>,
        },
        {
            key: 'company_users_count', header: t('Users'),
            render: (_: any, user: User) => <div className="whitespace-nowrap"><p className="font-semibold tabular-nums">{userQuota(user)}</p><p className="mt-1 text-[11px] text-muted-foreground">{user.company_users_count ?? 0} {t('Total Users')}</p></div>,
        },
        {
            key: 'storage_limit', header: t('Storage & Add-ons'), sortable: true,
            render: (_: any, user: User) => <div className="space-y-1 whitespace-nowrap"><p className="font-medium tabular-nums">{storageLimit(user)}</p><p className="text-xs text-muted-foreground">{user.active_addons_count ?? 0} {t('Active Add-ons')}</p></div>,
        },
        {
            key: 'is_enable_login', header: t('Access'), sortable: true,
            render: (_: any, user: User) => <div className="min-w-32 space-y-1.5"><p className={`inline-flex items-center gap-1.5 text-xs font-medium ${user.is_online ? 'text-emerald-600 dark:text-emerald-400' : 'text-muted-foreground'}`}><span className={`h-1.5 w-1.5 rounded-full ${user.is_online ? 'bg-emerald-500' : 'bg-muted-foreground/40'}`} />{user.is_online ? t('Online') : t('Offline')}</p><p className="text-xs text-muted-foreground">{t('Login')}: <span className="text-foreground">{user.is_enable_login ? t('Enabled') : t('Disabled')}</span></p><p className={`text-[11px] ${Number(user.is_disable) === 1 ? 'text-destructive' : 'text-muted-foreground'}`}>{t('Account')}: {Number(user.is_disable) === 1 ? t('Disabled') : t('Enabled')}</p></div>,
        },
        {
            key: 'created_at', header: t('Activity'), sortable: true,
            render: (_: any, user: User) => <div className="min-w-40 space-y-2 text-xs"><div><p className="text-[10px] uppercase tracking-wide text-muted-foreground">{t('Last Login')}</p><p className="mt-0.5 text-foreground">{user.last_login_at ? formatDateTime(user.last_login_at) : t('Never')}</p></div><p className="text-muted-foreground">{t('Created At')}: {formatDate(user.created_at)}</p></div>,
        },
        ...(auth.user?.permissions?.some((p: string) => ['change-password-users', 'edit-users', 'delete-users'].includes(p)) ? [{
            key: 'actions',
            header: t('Actions'),
            render: (_: any, user: User) => (
                <div className="flex gap-1">
                    {user.is_disable === 1 ? (
                        <Tooltip delayDuration={0}>
                            <TooltipTrigger asChild>
                                <div className="h-8 w-8 p-0 flex items-center justify-center text-gray-400">
                                    <Lock className="h-4 w-4" />
                                </div>
                            </TooltipTrigger>
                            <TooltipContent>
                                <p>{t('User is disabled')}</p>
                            </TooltipContent>
                        </Tooltip>
                    ) : (
                        <TooltipProvider>
                        {auth.user?.permissions?.includes('impersonate-users') && user.id !== auth.user?.id && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => router.post(route('users.impersonate', user.id))}
                                            className="h-8 w-8 rounded-lg p-0 text-muted-foreground hover:bg-primary/5 hover:text-primary"
                                        >
                                            <UserCheck className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        <p>{t('Login As User')}</p>
                                    </TooltipContent>
                                </Tooltip>
                            )}
                            {auth.user?.permissions?.includes('view-admin-hub') && user.type === 'company' && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => router.get(route('users.admin-hub', user.id))}
                                            className="h-8 w-8 rounded-lg p-0 text-muted-foreground hover:bg-primary/5 hover:text-primary"
                                        >
                                            <Building2 className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        <p>{t('Admin Hub')}</p>
                                    </TooltipContent>
                                </Tooltip>
                            )}
                            {auth.user?.permissions?.includes('view-upgrade-plan') && user.type === 'company' && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => openModal('upgrade-plan', user)}
                                            className="h-8 w-8 rounded-lg p-0 text-muted-foreground hover:bg-primary/5 hover:text-primary"
                                        >
                                            <Crown className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        <p>{t('Upgrade Plan')}</p>
                                    </TooltipContent>
                                </Tooltip>
                            )}
                            {auth.user?.permissions?.includes('change-password-users') && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button variant="ghost" size="sm" onClick={() => openModal('change-password', user)} className="h-8 w-8 rounded-lg p-0 text-muted-foreground hover:bg-primary/5 hover:text-primary">
                                            <Key className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        <p>{t('Change Password')}</p>
                                    </TooltipContent>
                                </Tooltip>
                            )}
                            {auth.user?.permissions?.includes('edit-users') && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button variant="ghost" size="sm" onClick={() => openModal('edit', user)} className="h-8 w-8 rounded-lg p-0 text-muted-foreground hover:bg-primary/5 hover:text-primary">
                                            <Edit className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        <p>{t('Edit')}</p>
                                    </TooltipContent>
                                </Tooltip>
                            )}
                            {auth.user?.permissions?.includes('delete-users') && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => openDeleteDialog(user.id)}
                                            className="h-8 w-8 rounded-lg p-0 text-muted-foreground hover:bg-destructive/10 hover:text-destructive"
                                        >
                                            <Trash2 className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        <p>{t('Delete')}</p>
                                    </TooltipContent>
                                </Tooltip>
                            )}
                        </TooltipProvider>
                    )}
                </div>
            )
        }] : [])
    ];

    return (
        <AuthenticatedLayout
            breadcrumbs={[{label: t('Users')}]}
            pageTitle={t('Manage Users')}
            pageActions={
                <div className="flex gap-2">
                    <TooltipProvider>
                        {auth.user?.permissions?.includes('view-login-history') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="outline" size="sm" onClick={() => router.get(route('users.login-history'))}>
                                        <History className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('User Login History')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                        {auth.user?.permissions?.includes('create-users') && (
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
            <Head title={t('Users')} />

            <div className="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                {summaryCards.map(({ label, value, icon: Icon, color, highlighted }) => (
                    <Card key={label} className={`rounded-xl shadow-sm ${highlighted ? 'border-primary/60 ring-1 ring-primary/10' : 'border-border/80'}`}>
                        <CardContent className="flex items-center gap-3 p-4">
                            <span className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-lg ${color}`}><Icon className="h-5 w-5" /></span>
                            <div className="min-w-0">
                                <p className="text-2xl font-bold leading-7 tabular-nums text-foreground">{value.toLocaleString()}</p>
                                <p className="mt-0.5 text-xs text-muted-foreground">{label}</p>
                            </div>
                        </CardContent>
                    </Card>
                ))}
            </div>

            {/* Main Content Card */}
            <Card className="overflow-hidden rounded-2xl border-border/80 shadow-sm">
                {/* Search & Controls Header */}
                <CardContent className="border-b bg-card p-3 sm:p-4">
                    <div className="flex flex-col gap-3 sm:gap-4">
                        <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-3">
                            <div className="w-full min-w-0 sm:max-w-sm sm:flex-1">
                            <SearchInput
                                value={filters.name}
                                onChange={(value) => setFilters({...filters, name: value})}
                                onSearch={handleFilter}
                                placeholder={t('Search users...')}
                                className="w-full"
                            />
                        </div>
                        <div className="flex flex-wrap items-center gap-2 sm:ms-auto">
                            <ListGridToggle
                                currentView={viewMode}
                                routeName="users.index"
                                filters={{...filters, per_page: perPage}}
                            />
                            <PerPageSelector
                                routeName="users.index"
                                filters={{...filters, view: viewMode}}
                                defaultValue="8"
                                options={[8, 12, 16, 32].map((n) => ({ value: String(n), label: t('{{count}} per page', { count: n }) }))}
                                className="w-32"
                            />
                            <div className="relative">
                                <FilterButton
                                    showFilters={showFilters}
                                    onToggle={() => setShowFilters(!showFilters)}
                                    className="max-sm:w-10 max-sm:gap-0 max-sm:px-0 max-sm:text-[0px] max-sm:[&>svg:last-child]:hidden"
                                />
                                {(() => {
                                    const activeFilters = [filters.email, filters.role, filters.is_enable_login].filter(Boolean).length;
                                    return activeFilters > 0 && (
                                        <span className="absolute -top-2 -right-2 bg-primary text-primary-foreground text-xs rounded-full h-5 w-5 flex items-center justify-center font-medium">
                                            {activeFilters}
                                        </span>
                                    );
                                })()}
                                </div>
                            </div>
                        </div>
                    </div>
                </CardContent>

                {/* Advanced Filters */}
                {showFilters && (
                    <CardContent className="border-b bg-muted/20 p-3 sm:p-4">
                        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
                            <div>
                                <label className="mb-2 block text-sm font-medium text-foreground">{t('Email')}</label>
                                <Input
                                    placeholder={t('Filter by email')}
                                    value={filters.email}
                                    onChange={(e) => setFilters({...filters, email: e.target.value})}
                                />
                            </div>
                            {auth.user?.permissions?.includes('manage-roles') && (
                                <div>
                                    <label className="mb-2 block text-sm font-medium text-foreground">{t('Role')}</label>
                                    <Select value={filters.role} onValueChange={(value) => setFilters({...filters, role: value})}>
                                        <SelectTrigger>
                                            <SelectValue placeholder={t('Filter by role')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {Object.entries(roles).map(([name, label]) => (
                                                <SelectItem key={name} value={name}>
                                                    {label}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            )}
                            <div>
                                <label className="mb-2 block text-sm font-medium text-foreground">{t('Login Status')}</label>
                                <Select value={filters.is_enable_login} onValueChange={(value) => setFilters({...filters, is_enable_login: value})}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by login status')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="1">{t('Enabled')}</SelectItem>
                                        <SelectItem value="0">{t('Disabled')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="flex flex-col sm:flex-row items-stretch sm:items-end gap-2">
                                <Button onClick={handleFilter} size="sm" className="w-full sm:w-auto">{t('Apply')}</Button>
                                <Button variant="outline" onClick={clearFilters} size="sm" className="w-full sm:w-auto">{t('Clear')}</Button>
                            </div>
                        </div>
                    </CardContent>
                )}

                {/* Table Content */}
                <CardContent className="p-0">
                    {viewMode === 'list' ? (
                        <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 max-h-[70vh] rounded-none w-full">
                            <div className="min-w-[1160px]">
                            <DataTable
                                data={users.data}
                                columns={tableColumns}
                                onSort={handleSort}
                                sortKey={sortField}
                                sortDirection={sortDirection as 'asc' | 'desc'}
                                className="rounded-none"
                                emptyState={
                                    <NoRecordsFound
                                        icon={UsersIcon}
                                        title={t('No users found')}
                                        description={t('Get started by creating your first user.')}
                                        hasFilters={!!(filters.name || filters.email || filters.role || filters.is_enable_login)}
                                        onClearFilters={clearFilters}
                                        createPermission="create-users"
                                        onCreateClick={() => openModal('add')}
                                        createButtonText={t('Create User')}
                                        className="h-auto"
                                    />
                                }
                            />
                            </div>
                        </div>
                    ) : (
                        <div className="p-3 sm:p-5">
                            {users.data.length > 0 ? (
                                <div className="grid grid-cols-[repeat(auto-fill,minmax(min(100%,270px),1fr))] gap-4 2xl:grid-cols-4">
                                    {users.data.map((user) => {
                                        const storageBytes = Number(user.storage_used_bytes ?? 0);
                                        const limitBytes = Number(user.storage_limit ?? 0) * 1024;
                                        const storagePercent = limitBytes > 0 ? Math.round(storageBytes / limitBytes * 100) : null;
                                        const usageColor = storagePercent != null && storagePercent >= 95 ? 'text-rose-500' : storagePercent != null && storagePercent >= 80 ? 'text-orange-400' : 'text-primary';
                                        const loginEnabled = !!Number(user.is_enable_login) && Number(user.is_disable) !== 1;
                                        const daysRemaining = user.plan_days_remaining;
                                        return (
                                        <Card key={user.id} className="flex min-w-0 flex-col overflow-hidden rounded-xl border-border/80 bg-card shadow-sm transition-[border-color,box-shadow] hover:border-primary/40 hover:shadow-md">
                                            <div className="flex min-w-0 items-center gap-3 px-4 pb-4 pt-5">
                                                <div className="relative shrink-0">
                                                    <div className="flex h-12 w-12 items-center justify-center overflow-hidden rounded-xl border border-primary/15 bg-primary/10 text-primary">
                                                        {user.avatar ? <img src={getImagePath(user.avatar)} alt={user.name} className="h-full w-full object-cover" /> : <span className="text-sm font-bold">{user.name.trim().split(/\s+/).slice(0, 2).map(part => part[0]).join('').toUpperCase()}</span>}
                                                    </div>
                                                </div>
                                                <div className="min-w-0 flex-1">
                                                    <h3 className="truncate text-sm font-semibold text-foreground" title={user.name}>{user.name}</h3>
                                                    <p className="mt-1 flex min-w-0 items-center gap-1 text-[11px] text-muted-foreground"><Mail className="h-3 w-3 shrink-0" /><span className="truncate" title={user.email ?? undefined}>{user.email}</span></p>
                                                    <div className="mt-1 flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-[9px] leading-4">
                                                        <span className={`inline-flex items-center gap-1 font-medium ${loginEnabled ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-500 dark:text-rose-400'}`}>
                                                            {loginEnabled ? <ShieldCheck className="h-3 w-3" /> : <ShieldOff className="h-3 w-3" />}
                                                            {loginEnabled ? t('Login Enabled') : t('Login Disabled')}
                                                        </span>
                                                        <span className="text-muted-foreground/50" aria-hidden="true">•</span>
                                                        <time dateTime={user.created_at} className="text-muted-foreground">{t('Since')} {formatDate(user.created_at)}</time>
                                                    </div>
                                                </div>
                                            </div>

                                            <div className="mx-3 overflow-hidden rounded-xl border border-border/70 bg-muted/20">
                                                <div className="flex items-center justify-between gap-2 px-3 py-3">
                                                    <div className="flex min-w-0 items-center gap-2.5">
                                                        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-amber-200/70 bg-amber-50 text-orange-400 dark:border-amber-800/50 dark:bg-amber-950/40"><Crown className="h-4 w-4" /></span>
                                                        <div className="min-w-0">
                                                            <p className="text-[8px] font-semibold uppercase tracking-[0.13em] text-muted-foreground">{t('Current Plan')}</p>
                                                            <p className="mt-0.5 truncate text-xs font-bold text-foreground" title={user.plan_name || t('No Plan')}>{user.plan_name || t('No Plan')}</p>
                                                        </div>
                                                    </div>
                                                    {subscriptionBadge(user)}
                                                </div>
                                                <div className="grid grid-cols-3 divide-x divide-border/60 border-t border-dashed border-border/70 rtl:divide-x-reverse">
                                                    <div className="min-w-0 px-2.5 py-2.5">
                                                        <p className="text-[8px] font-semibold uppercase tracking-wide text-muted-foreground">{t('Last Payment')}</p>
                                                        <p className="mt-1 break-words text-[11px] font-bold tabular-nums text-foreground">{paymentAmount(user)}</p>
                                                        <p className="mt-0.5 text-[9px] text-muted-foreground">{user.last_payment ? formatDate(user.last_payment.date) : t('No payment record')}</p>
                                                    </div>
                                                    <div className="min-w-0 px-2.5 py-2.5">
                                                        <p className="text-[8px] font-semibold uppercase tracking-wide text-muted-foreground">{t('Valid Till')}</p>
                                                        <p className="mt-1 truncate text-[11px] font-bold text-foreground" title={user.plan_expire_date ? formatDate(user.plan_expire_date) : undefined}>{user.plan_name ? (user.plan_expire_date ? formatDate(user.plan_expire_date) : t('No expiry')) : '—'}</p>
                                                        <p className="mt-0.5 text-[9px] text-muted-foreground">{user.plan_name ? t('Plan validity') : t('No active subscription')}</p>
                                                    </div>
                                                    <div className="min-w-0 px-2.5 py-2.5">
                                                        <p className="text-[8px] font-semibold uppercase tracking-wide text-muted-foreground">{t('Remaining')}</p>
                                                        <p className={`mt-1 text-[11px] font-bold ${daysRemaining != null && daysRemaining < 0 ? 'text-rose-500' : daysRemaining != null && daysRemaining <= 30 ? 'text-orange-500' : 'text-emerald-600 dark:text-emerald-400'}`}>
                                                            {daysRemaining == null ? '—' : t('{{count}} days', { count: Math.max(0, daysRemaining) })}
                                                        </p>
                                                        <p className="mt-0.5 text-[9px] text-muted-foreground">{daysRemaining == null ? (user.plan_name ? t('No expiry') : t('No plan')) : daysRemaining < 0 ? t('{{count}} days overdue', { count: Math.abs(daysRemaining) }) : t('until renewal')}</p>
                                                    </div>
                                                </div>
                                            </div>

                                            <div className="grid grid-cols-[0.85fr_1.3fr] items-center gap-3 px-4 py-4">
                                                <div className="min-w-0 border-e border-border/70 pe-3">
                                                    <p className="flex items-center gap-1 text-[9px] font-semibold uppercase text-muted-foreground"><Users className="h-3 w-3" />{t('Users')}</p>
                                                    <p className="mt-1 text-lg font-bold leading-5 tabular-nums text-foreground">{user.active_users_count ?? 0}</p>
                                                    <p className="mt-1 text-[10px] text-muted-foreground">{t('of {{limit}} seats', { limit: Number(user.total_user) === -1 ? t('Unlimited') : user.total_user ?? '—' })}</p>
                                                </div>
                                                <div className="flex min-w-0 items-center gap-2.5">
                                                    <div className={`relative h-12 w-12 shrink-0 ${usageColor}`} role="img" aria-label={storagePercent == null ? t('Storage usage') : t('Storage usage: {{percent}}%', { percent: storagePercent })}>
                                                        <svg className="h-full w-full -rotate-90" viewBox="0 0 48 48" aria-hidden="true">
                                                            <circle cx="24" cy="24" r="20" fill="none" className="stroke-muted" strokeWidth="4" />
                                                            {storagePercent != null && storagePercent > 0 && <circle cx="24" cy="24" r="20" fill="none" stroke="currentColor" strokeWidth="4" strokeLinecap="round" pathLength="100" strokeDasharray={`${Math.min(storagePercent, 100)} 100`} />}
                                                        </svg>
                                                        <span className="absolute inset-0 flex items-center justify-center text-[10px] font-bold tabular-nums text-foreground">{limitBytes === -1024 ? '∞' : storagePercent == null ? '—' : `${storagePercent}%`}</span>
                                                    </div>
                                                    <div className="min-w-0">
                                                        <p className="flex items-center gap-1 text-[9px] font-semibold uppercase text-muted-foreground"><HardDrive className="h-3 w-3 shrink-0" />{t('Storage')}</p>
                                                        <p className="mt-1 break-words text-xs font-bold tabular-nums text-foreground">{formatStorage(storageBytes)}</p>
                                                        <p className="mt-0.5 text-[10px] text-muted-foreground">{t('of {{limit}}', { limit: storageLimit(user) })}</p>
                                                    </div>
                                                </div>
                                            </div>

                                            {/* Sticky Card Footer - Action Buttons */}
                                            <div className="mt-auto flex flex-wrap items-center justify-center gap-1 border-t border-border/70 bg-muted/20 px-3 py-2">
                                                {user.is_disable === 1 ? (
                                                    <TooltipProvider>
                                                        <Tooltip delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <div className="h-8 w-8 flex items-center justify-center text-gray-400 bg-gray-100 rounded-lg">
                                                                    <Lock className="h-4 w-4" />
                                                                </div>
                                                            </TooltipTrigger>
                                                            <TooltipContent><p>{t('User is disabled')}</p></TooltipContent>
                                                        </Tooltip>
                                                    </TooltipProvider>
                                                ) : (
                                                    <TooltipProvider>
                                                        {auth.user?.permissions?.includes('impersonate-users') && user.id !== auth.user?.id && (
                                                            <Tooltip delayDuration={0}>
                                                                <TooltipTrigger asChild>
                                                                    <Button variant="ghost" size="sm" onClick={() => router.post(route('users.impersonate', user.id))} className="h-8 w-8 p-0 text-purple-600 hover:text-purple-700 dark:text-purple-400 dark:hover:text-purple-300 rounded-lg transition-colors">
                                                                        <UserCheck className="h-4 w-4" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent><p>{t('Login As User')}</p></TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                        {auth.user?.permissions?.includes('view-admin-hub') && user.type === 'company' && (
                                                            <Tooltip delayDuration={0}>
                                                                <TooltipTrigger asChild>
                                                                    <Button variant="ghost" size="sm" onClick={() => router.get(route('users.admin-hub', user.id))} className="h-8 w-8 p-0 text-indigo-600 hover:text-indigo-700 dark:text-indigo-400 dark:hover:text-indigo-300 rounded-lg transition-colors">
                                                                        <Building2 className="h-4 w-4" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent><p>{t('Admin Hub')}</p></TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                        {auth.user?.permissions?.includes('view-upgrade-plan') && user.type === 'company' && (
                                                            <Tooltip delayDuration={0}>
                                                                <TooltipTrigger asChild>
                                                                    <Button variant="ghost" size="sm" onClick={() => openModal('upgrade-plan', user)} className="h-8 w-8 rounded-lg p-0 text-orange-400 hover:text-orange-500 dark:text-orange-300 dark:hover:text-orange-200">
                                                                        <Crown className="h-4 w-4" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent><p>{user.plan_name ? t('Upgrade Plan') : t('Assign Plan')}</p></TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                        {auth.user?.permissions?.includes('change-password-users') && (
                                                            <Tooltip delayDuration={0}>
                                                                <TooltipTrigger asChild>
                                                                    <Button variant="ghost" size="sm" onClick={() => openModal('change-password', user)} className="h-8 w-8 p-0 text-orange-600 hover:text-orange-700 dark:text-orange-400 dark:hover:text-orange-300 rounded-lg transition-colors">
                                                                        <Key className="h-4 w-4" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent><p>{t('Change Password')}</p></TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                        {auth.user?.permissions?.includes('edit-users') && (
                                                            <Tooltip delayDuration={0}>
                                                                <TooltipTrigger asChild>
                                                                    <Button variant="ghost" size="sm" onClick={() => openModal('edit', user)} className="h-8 w-8 p-0 text-blue-600 hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300 rounded-lg transition-colors">
                                                                        <Edit className="h-4 w-4" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent><p>{t('Edit')}</p></TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                        {auth.user?.permissions?.includes('delete-users') && (
                                                            <Tooltip delayDuration={0}>
                                                                <TooltipTrigger asChild>
                                                                    <Button variant="ghost" size="sm" onClick={() => openDeleteDialog(user.id)} className="h-8 w-8 p-0 text-red-600 hover:text-red-700 dark:text-red-400 dark:hover:text-red-300 rounded-lg transition-colors">
                                                                        <Trash2 className="h-4 w-4" />
                                                                    </Button>
                                                                </TooltipTrigger>
                                                                <TooltipContent><p>{t('Delete')}</p></TooltipContent>
                                                            </Tooltip>
                                                        )}
                                                    </TooltipProvider>
                                                )}
                                            </div>
                                        </Card>
                                        );
                                    })}
                                </div>
                            ) : (
                                <NoRecordsFound
                                    icon={UsersIcon}
                                    title={t('No users found')}
                                    description={t('Get started by creating your first user.')}
                                    hasFilters={!!(filters.name || filters.email || filters.role || filters.is_enable_login)}
                                    onClearFilters={clearFilters}
                                    createPermission="create-users"
                                    onCreateClick={() => openModal('add')}
                                    createButtonText={t('Create User')}
                                />
                            )}
                        </div>
                    )}
                </CardContent>

                {/* Pagination Footer */}
                <CardContent className="border-t bg-card px-3 py-3 sm:px-5">
                    <Pagination
                        data={users}
                        routeName="users.index"
                        filters={{...filters, per_page: perPage, view: viewMode}}
                    />
                </CardContent>
            </Card>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && (
                    <Create onSuccess={closeModal} roles={roles} />
                )}
                {modalState.mode === 'edit' && modalState.data && (
                    <EditUser
                        user={modalState.data}
                        onSuccess={closeModal}
                        roles={roles}
                    />
                )}
                {modalState.mode === 'change-password' && modalState.data && (
                    <ChangePassword
                        user={modalState.data}
                        onSuccess={closeModal}
                    />
                )}
                {modalState.mode === 'upgrade-plan' && modalState.data && (
                    <DialogContent className="max-w-3xl">
                        <DialogHeader>
                            <DialogTitle className="flex items-center gap-2">
                                <Crown className="h-5 w-5 text-black-500" />
                                {upgradeView === 'plans'
                                    ? t('Upgrade Plan', { name: modalState.data.name })
                                    : t('Custom Add-ons', { name: modalState.data.name })
                                }
                            </DialogTitle>
                            <DialogDescription>
                                {upgradeView === 'plans'
                                    ? t('Select a plan and duration to assign to this company.')
                                    : t('Select add-ons to activate for this company.')
                                }
                            </DialogDescription>
                        </DialogHeader>
                        <DialogBody>
                            {upgradeView === 'plans' ? (
                                <>
                                    {/* Duration Selector */}
                                    <div className="flex items-center justify-center mb-5">
                                        <div className="bg-gray-100 p-1 rounded-lg inline-flex">
                                            {(['Month', 'Year'] as const).map((dur) => (
                                                <button
                                                    key={dur}
                                                    onClick={() => setUpgradeForm({ ...upgradeForm, duration: dur })}
                                                    className={`px-4 py-1.5 rounded-md text-sm font-medium transition-all duration-200 ${
                                                        upgradeForm.duration === dur
                                                            ? 'bg-white text-gray-900 shadow-sm'
                                                            : 'text-gray-600 hover:text-gray-900'
                                                    }`}
                                                >
                                                    {dur === 'Month' ? t('Monthly') : t('Yearly')}
                                                </button>
                                            ))}
                                        </div>
                                    </div>

                                    {/* Plans Grid */}
                                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 max-h-[40vh] overflow-y-auto pr-1">
                                        {plans.filter(p => p.status && !p.custom_plan).map((plan) => (
                                            <div
                                                key={plan.id}
                                                className={`relative group rounded-xl border p-4 hover:shadow-lg transition-all duration-300 ${
                                                    plan.free_plan
                                                        ? 'border-green-200 dark:border-green-900 bg-gradient-to-br from-green-50 to-emerald-50 dark:from-green-950 dark:to-emerald-950 hover:border-green-300 dark:hover:border-green-800'
                                                        : 'border-blue-200 dark:border-blue-900 bg-gradient-to-br from-blue-50 to-indigo-50 dark:from-blue-950 dark:to-indigo-950 hover:border-blue-300 dark:hover:border-blue-800'
                                                }`}
                                            >
                                                {plan.free_plan && (
                                                    <span className="absolute top-2 right-2 bg-green-500 text-white text-[10px] font-bold px-2 py-0.5 rounded-full shadow-sm">
                                                        {t('FREE')}
                                                    </span>
                                                )}
                                                <div className="flex flex-col h-full">
                                                    <div className="flex items-center gap-2 mb-2">
                                                        <div className={`h-8 w-8 rounded-full flex items-center justify-center ${
                                                            plan.free_plan ? 'bg-green-100' : 'bg-blue-100'
                                                        }`}>
                                                            <Package className={`h-4 w-4 ${
                                                                plan.free_plan ? 'text-green-600' : 'text-blue-600'
                                                            }`} />
                                                        </div>
                                                        <h4 className="font-semibold text-sm text-gray-900 line-clamp-1">{plan.name}</h4>
                                                    </div>

                                                    <div className="space-y-1.5 mb-3 flex-1">
                                                        <div className="flex items-center gap-1.5 text-xs text-gray-600">
                                                            <Users className="h-3.5 w-3.5 text-gray-400" />
                                                            <span>{plan.number_of_users === -1 ? t('Unlimited Users') : t('{{count}} Users', { count: plan.number_of_users })}</span>
                                                        </div>
                                                        <div className="flex items-center gap-1.5 text-xs text-gray-600">
                                                            <HardDrive className="h-3.5 w-3.5 text-gray-400" />
                                                            <span>{plan.storage_limit > 0 ? Math.round(plan.storage_limit / (1024 * 1024)) + ' GB' : t('No Storage')}</span>
                                                        </div>
                                                        <div className="flex items-center gap-1.5 text-xs text-gray-600">
                                                            <Layers className="h-3.5 w-3.5 text-gray-400" />
                                                            <span>{Array.isArray(plan.modules) ? plan.modules.length : 0} {t('Add-ons')}</span>
                                                        </div>
                                                        <div className="flex items-center gap-1.5 text-xs font-medium text-gray-700 pt-1">
                                                            <span className={`${plan.free_plan ? 'text-green-600' : 'text-blue-600'}`}>
                                                                {plan.free_plan
                                                                    ? t('Free')
                                                                    : upgradeForm.duration === 'Year'
                                                                    ? formatAdminCurrency(plan.package_price_yearly)
                                                                    : formatAdminCurrency(plan.package_price_monthly)
                                                                }
                                                            </span>
                                                            {!plan.free_plan && (
                                                                <span className="text-gray-400 font-normal">/ {upgradeForm.duration === 'Year' ? t('year') : t('month')}</span>
                                                            )}
                                                        </div>
                                                    </div>

                                                    {modalState.data?.active_plan === plan.id ? (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            className="w-full text-gray-500 border-gray-300 cursor-default"
                                                            disabled
                                                        >
                                                            <span className="flex items-center gap-1">
                                                                <Check className="h-3.5 w-3.5" />
                                                                {t('Already Assigned')}
                                                            </span>
                                                        </Button>
                                                    ) : (
                                                        <Button
                                                            size="sm"
                                                            className={`w-full text-white ${
                                                                plan.free_plan
                                                                    ? 'bg-green-600 hover:bg-green-700'
                                                                    : 'bg-blue-600 hover:bg-blue-700'
                                                            }`}
                                                            disabled={assigningPlanId !== null}
                                                            onClick={() => {
                                                                setAssigningPlanId(plan.id);
                                                                router.post(route('users.assign-plan', modalState.data!.id), {
                                                                    plan_id: plan.id,
                                                                    duration: upgradeForm.duration
                                                                }, {
                                                                    preserveState: true,
                                                                    onFinish: () => {
                                                                        setAssigningPlanId(null);
                                                                        closeModal();
                                                                    }
                                                                });
                                                            }}
                                                        >
                                                            {assigningPlanId === plan.id ? (
                                                                <span className="flex items-center gap-1">
                                                                    <span className="h-3.5 w-3.5 border-2 border-white/30 border-t-white rounded-full animate-spin" />
                                                                    {t('Assigning...')}
                                                                </span>
                                                            ) : (
                                                                <span className="flex items-center gap-1">
                                                                    <Check className="h-3.5 w-3.5" />
                                                                    {t('Assign Plan')}
                                                                </span>
                                                            )}
                                                        </Button>
                                                    )}
                                                </div>
                                            </div>
                                        ))}
                                    </div>

                                    {/* OR Divider */}
                                    <div className="flex items-center gap-4 my-4">
                                        <div className="flex-1 h-px bg-gray-200" />
                                        <span className="text-sm font-medium text-gray-500">{t('OR')}</span>
                                        <div className="flex-1 h-px bg-gray-200" />
                                    </div>

                                    {/* Custom Add-ons Button */}
                                    <div className="pb-2 flex justify-center">
                                        <Button
                                            size="sm"
                                            onClick={() => setUpgradeView('custom')}
                                            className="text-white bg-purple-600 hover:bg-purple-700 px-8"
                                        >
                                            {t('Custom Add-ons')}
                                        </Button>
                                    </div>
                                </>
                            ) : (
                                /* Custom Add-ons View */
                                <div className="space-y-4">

                                    {/* Duration Selector for Custom */}
                                    <div className="flex items-center justify-center mb-3">
                                        <div className="bg-gray-100 p-1 rounded-lg inline-flex">
                                            {(['Month', 'Year'] as const).map((dur) => (
                                                <button
                                                    key={dur}
                                                    onClick={() => setUpgradeForm({ ...upgradeForm, duration: dur })}
                                                    className={`px-4 py-1.5 rounded-md text-sm font-medium transition-all duration-200 ${
                                                        upgradeForm.duration === dur
                                                            ? 'bg-white text-gray-900 shadow-sm'
                                                            : 'text-gray-600 hover:text-gray-900'
                                                    }`}
                                                >
                                                    {dur === 'Month' ? t('Monthly') : t('Yearly')}
                                                </button>
                                            ))}
                                        </div>
                                    </div>

                                    {/* Custom Counters Inputs */}
                                    <Card>
                                        <CardContent className="space-y-4 pt-6">
                                            <div className="grid grid-cols-2 gap-4">
                                                <div>
                                                    <Label>{t('Max Users')}</Label>
                                                    <Input
                                                        type="number"
                                                        placeholder={t('Enter max users')}
                                                        value={customCounters.user_counter || ''}
                                                        onChange={(e) => {
                                                            const value = e.target.value === '' ? '' : parseInt(e.target.value);
                                                            setCustomCounters({ ...customCounters, user_counter: value === '' ? 0 : value });
                                                            if (customErrors.user_counter) {
                                                                setCustomErrors({ ...customErrors, user_counter: undefined });
                                                            }
                                                        }}
                                                    />
                                                    <p className="text-xs text-gray-500 mt-1">{t('Note: "-1" for Unlimited')}</p>
                                                    <InputError message={customErrors.user_counter} />
                                                </div>
                                                <div>
                                                    <Label>{t('Storage Limit (GB)')}</Label>
                                                    <Input
                                                        type="number"
                                                        placeholder={t('Enter storage limit in GB')}
                                                        value={customCounters.storage_limit || ''}
                                                        onChange={(e) => {
                                                            const value = e.target.value === '' ? '' : parseInt(e.target.value);
                                                            setCustomCounters({ ...customCounters, storage_limit: value === '' ? 0 : value });
                                                            if (customErrors.storage_limit) {
                                                                setCustomErrors({ ...customErrors, storage_limit: undefined });
                                                            }
                                                        }}
                                                    />
                                                    <InputError message={customErrors.storage_limit} />
                                                </div>
                                            </div>
                                        </CardContent>
                                    </Card>

                                    <div className="border border-border rounded-xl p-4 bg-gray-50/50 dark:bg-gray-900/50">
                                        <div className="flex items-center justify-between mb-3">
                                            <h4 className="font-medium text-sm text-gray-900 dark:text-gray-100">{t('Select Add-ons')}</h4>
                                            <Badge>{selectedModules.length} {t('selected')}</Badge>
                                        </div>
                                        <div className="mb-3">
                                            <Input
                                                type="text"
                                                placeholder={t('Search add-ons...')}
                                                value={addonSearch}
                                                onChange={(e) => setAddonSearch(e.target.value)}
                                                className="w-full"
                                            />
                                        </div>
                                        <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 max-h-[40vh] overflow-y-auto pr-1">
                                            {activeModules?.filter(mod =>
                                                (getPackageAlias(mod.module) || mod.name).toLowerCase().includes(addonSearch.toLowerCase()) ||
                                                mod.module.toLowerCase().includes(addonSearch.toLowerCase())
                                            ).map((mod) => (
                                                <div
                                                    key={mod.module}
                                                    onClick={() => {
                                                        if (selectedModules.includes(mod.module)) {
                                                            setSelectedModules(selectedModules.filter(m => m !== mod.module));
                                                        } else {
                                                            setSelectedModules([...selectedModules, mod.module]);
                                                        }
                                                    }}
                                                    className={`flex items-center gap-3 p-3 border rounded-lg cursor-pointer transition-all duration-200 ${
                                                        selectedModules.includes(mod.module)
                                                            ? 'border-primary bg-primary/5'
                                                            : 'border-border bg-white dark:bg-gray-950 hover:bg-muted/50 dark:hover:bg-gray-900'
                                                    }`}
                                                >
                                                    <img
                                                        src={getPackageFavicon(mod.module)}
                                                        alt=""
                                                        className="w-8 h-8 border rounded"
                                                        onError={(e) => { (e.target as HTMLImageElement).style.display = 'none'; }}
                                                    />
                                                    <span className="text-sm truncate flex-1">{getPackageAlias(mod.module) || mod.name}</span>
                                                    <Checkbox
                                                        checked={selectedModules.includes(mod.module)}
                                                        onCheckedChange={(checked) => {
                                                            if (checked) {
                                                                setSelectedModules([...selectedModules, mod.module]);
                                                            } else {
                                                                setSelectedModules(selectedModules.filter(m => m !== mod.module));
                                                            }
                                                        }}
                                                    />
                                                </div>
                                            ))}
                                        </div>
                                    </div>

                                    <div className="flex justify-center">
                                        <Button
                                            className="bg-purple-600 hover:bg-purple-700 text-white px-8"
                                            disabled={assigningPlanId !== null || selectedModules.length === 0}
                                        onClick={() => {
                                            if (selectedModules.length === 0) return;
                                            if (!validateCustomCounters()) return;
                                            setAssigningPlanId('custom');
                                            router.post(route('users.assign-plan', modalState.data!.id), {
                                                plan_id: null,
                                                duration: upgradeForm.duration,
                                                modules: selectedModules,
                                                user_counter: customCounters.user_counter,
                                                storage_limit: customCounters.storage_limit
                                            }, {
                                                preserveState: true,
                                                onFinish: () => {
                                                    setAssigningPlanId(null);
                                                    closeModal();
                                                }
                                            });
                                        }}
                                    >
                                        {assigningPlanId === 'custom' ? (
                                            <span>{t('Assigning...')}</span>
                                        ) : (
                                            <span>{t('Assign {{count}} Add-ons', { count: selectedModules.length })}</span>
                                        )}
                                    </Button>
                                </div>
                            </div>
                            )}
                        </DialogBody>
                    </DialogContent>
                )}
            </Dialog>

            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete User')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
