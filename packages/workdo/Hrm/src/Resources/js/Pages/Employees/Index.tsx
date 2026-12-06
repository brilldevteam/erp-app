import { useState, useEffect } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from '@/components/ui/button';
import { Card, CardContent } from "@/components/ui/card";
import { DataTable } from "@/components/ui/data-table";
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Plus, Edit as EditIcon, Trash2, Eye, Users as UsersIcon, User as UserIcon, Lock } from "lucide-react";
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from "@/components/ui/tooltip";
import { FilterButton } from '@/components/ui/filter-button';
import { Pagination } from "@/components/ui/pagination";
import { SearchInput } from "@/components/ui/search-input";
import { ListGridToggle } from '@/components/ui/list-grid-toggle';
import { PerPageSelector } from '@/components/ui/per-page-selector';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import NoRecordsFound from '@/components/no-records-found';
import { Employee, EmployeesIndexProps, EmployeeFilters } from './types';
import { formatDate, getImagePath } from '@/utils/helpers'; 
import { usePageButtons } from '@/hooks/usePageButtons';


export default function Index() {
    const { t } = useTranslation();
    const { employees, auth, users, branches, departments, designations } = usePage<EmployeesIndexProps>().props;
    const urlParams = new URLSearchParams(window.location.search);

    const [filters, setFilters] = useState<EmployeeFilters>({
        employee_id: urlParams.get('employee_id') || '',
        user_name: urlParams.get('user_name') || '',
        branch_id: urlParams.get('branch_id') || 'all',
        department_id: urlParams.get('department_id') || 'all',
        employment_type: urlParams.get('employment_type') || '',
        gender: urlParams.get('gender') || '',
    });

    const [perPage] = useState(urlParams.get('per_page') || '10');
    const [sortField, setSortField] = useState(urlParams.get('sort') || '');
    const [sortDirection, setSortDirection] = useState(urlParams.get('direction') || 'asc');
    const [viewMode, setViewMode] = useState<'list' | 'grid'>(urlParams.get('view') as 'list' | 'grid' || 'grid');


    const [filteredBranches, setFilteredBranches] = useState(branches || []);
    const [filteredDepartments, setFilteredDepartments] = useState(departments || []);
    const [filteredDesignations, setFilteredDesignations] = useState(designations || []);
    const [showFilters, setShowFilters] = useState(false);

    // Handle dependent dropdown for department filters
    useEffect(() => {
        if (filters.branch_id && filters.branch_id !== 'all') {
            const branchDepartments = departments.filter(dept => dept.branch_id.toString() === filters.branch_id);
            setFilteredDepartments(branchDepartments);
            // Clear department if it doesn't belong to selected branch
            if (filters.department_id && filters.department_id !== 'all') {
                const departmentExists = branchDepartments.find(dept => dept.id.toString() === filters.department_id);
                if (!departmentExists) {
                    setFilters(prev => ({ ...prev, department_id: 'all' }));
                }
            }
        } else {
            setFilteredDepartments(departments || []);
            setFilters(prev => ({ ...prev, department_id: 'all' }));
        }
    }, [filters.branch_id]);

    // Handle dependent dropdown for designation filters
    useEffect(() => {
        if (filters.department_id && filters.department_id !== 'all') {
            const departmentDesignations = designations.filter(desig => desig.department_id.toString() === filters.department_id);
            setFilteredDesignations(departmentDesignations);
        } else {
            setFilteredDesignations(designations || []);
        }
    }, [filters.department_id]);

    useFlashMessages();
    const googleDriveButtons = usePageButtons('googleDriveBtn', { module: 'Employee', settingKey: 'GoogleDrive Employee' });
    const oneDriveButtons = usePageButtons('oneDriveBtn', { module: 'Employee', settingKey: 'OneDrive Employee' });
    const dropboxButtons = usePageButtons('dropboxBtn', { module: 'Employee', settingKey: 'Dropbox Employee' });
    const boxButtons = usePageButtons('boxBtn', { module: 'Employee', settingKey: 'Box Employee' });

    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({
        routeName: 'hrm.employees.destroy',
        defaultMessage: t('Are you sure you want to delete this employee?')
    });

    const handleFilter = () => {
        router.get(route('hrm.employees.index'), { ...filters, per_page: perPage, sort: sortField, direction: sortDirection, view: viewMode }, {
            preserveState: true,
            replace: true
        });
    };

    const handleSort = (field: string) => {
        const direction = sortField === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortField(field);
        setSortDirection(direction);
        router.get(route('hrm.employees.index'), { ...filters, per_page: perPage, sort: field, direction, view: viewMode }, {
            preserveState: true,
            replace: true
        });
    };

    const clearFilters = () => {
        setFilters({
            employee_id: '',
            user_name: '',
            branch_id: 'all',
            department_id: 'all',
            employment_type: '',
            gender: '',
        });
        router.get(route('hrm.employees.index'), { per_page: perPage, view: viewMode });
    };



    const tableColumns = [
        {
            key: 'employee_id',
            header: t('Employee Id'),
            sortable: true,
            render: (value: string, employee: Employee) =>
                auth.user?.permissions?.includes('view-employees') ? (
                    <span className="text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 cursor-pointer" onClick={() => router.get(route('hrm.employees.show', employee.id))}>{value}</span>
                ) : (
                    <span className="dark:text-gray-300">{value}</span>
                )
        },
        {
            key: 'user.name',
            header: t('Avtar'),
            sortable: false,
            render: (value: any, row: any) => (
                <div className="w-10 h-10 rounded-lg overflow-hidden bg-gray-100 dark:bg-slate-700 border dark:border-slate-600 flex items-center justify-center">
                    {row.user.avatar ? (
                        <img
                            src={getImagePath(row.user.avatar)}
                            alt="Avatar"
                            className="w-full h-full object-cover"
                        />
                    ) : (
                        <UserIcon className="w-5 h-5 text-gray-400 dark:text-gray-500" />
                    )}
                </div>
            )
        },
        {
            key: 'user.name',
            header: t('Name'),
            sortable: false,
            render: (value: any, row: any) => (
                row.user?.name || '-'
            )
        },
        {
            key: 'branch.branch_name',
            header: t('Branch'),
            sortable: false,
            render: (value: any, row: any) => row.branch?.branch_name || '-'
        },
        {
            key: 'department.department_name',
            header: t('Department'),
            sortable: false,
            render: (value: any, row: any) => row.department?.department_name || '-'
        },
        {
            key: 'designation.designation_name',
            header: t('Designation'),
            sortable: false,
            render: (value: any, row: any) => row.designation?.designation_name || '-'
        },
        {
            key: 'employment_type',
            header: t('Employment Type'),
            sortable: false,
            render: (value: any) => {
                const options: any = { "0": "Full Time", "1": "Part Time", "2": "Temporary", "3": "Contract" };
                return options[value] || value;
            }
        },
        {
            key: 'date_of_joining',
            header: t('Date Of Joining'),
            sortable: true,
            render: (value: string) => value ? formatDate(value) : '-'
        },
        ...(auth.user?.permissions?.some((p: string) => ['view-employees', 'edit-employees', 'delete-employees'].includes(p)) ? [{
            key: 'actions',
            header: t('Actions'),
            render: (_: any, employee: Employee) => (
                <div className="flex gap-1">
                    {employee.user?.is_disable === 1 ? (
                        <Tooltip delayDuration={0}>
                            <TooltipTrigger asChild>
                                <div className="h-8 w-8 p-0 flex items-center justify-center text-gray-400">
                                    <Lock className="h-4 w-4" />
                                </div>
                            </TooltipTrigger>
                            <TooltipContent><p>{t('User is disabled')}</p></TooltipContent>
                        </Tooltip>
                    ) : (
                        <TooltipProvider>
                            {auth.user?.permissions?.includes('view-employees') && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button variant="ghost" size="sm" onClick={() => router.get(route('hrm.employees.show', employee.id))} className="h-8 w-8 p-0 text-green-600 hover:text-green-700">
                                            <Eye className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        <p>{t('View')}</p>
                                    </TooltipContent>
                                </Tooltip>
                            )}
                            {auth.user?.permissions?.includes('edit-employees') && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button variant="ghost" size="sm" onClick={() => router.visit(route('hrm.employees.edit', employee.id))} className="h-8 w-8 p-0 text-blue-600 hover:text-blue-700">
                                            <EditIcon className="h-4 w-4" />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>
                                        <p>{t('Edit')}</p>
                                    </TooltipContent>
                                </Tooltip>
                            )}
                            {auth.user?.permissions?.includes('delete-employees') && (
                                <Tooltip delayDuration={0}>
                                    <TooltipTrigger asChild>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => openDeleteDialog(employee.id)}
                                            className="h-8 w-8 p-0 text-destructive hover:text-destructive"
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
            breadcrumbs={[
                { label: t('HRM'), url: route('hrm.index') },
                { label: t('Employees') }
            ]}
            pageTitle={t('Manage Employees')}
            pageActions={
                <div className="flex gap-2">
                    <TooltipProvider>
                        {googleDriveButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {oneDriveButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {dropboxButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {boxButtons.map((button) => (
                            <div key={button.id}>{button.component}</div>
                        ))}
                        {auth.user?.permissions?.includes('create-employees') && (
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button size="sm" onClick={() => router.visit(route('hrm.employees.create'))}>
                                        <Plus className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p>{t('Create')}</p>
                                </TooltipContent>
                            </Tooltip>
                        )}
                    </TooltipProvider>
                </div>
            }
        >
            <Head title={t('Employees')} />

            {/* Main Content Card */}
            <Card className="shadow-sm dark:bg-slate-900 dark:border-slate-700">
                {/* Search & Controls Header */}
                <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-gray-50/50 dark:bg-slate-800 dark:border-slate-700">
                    <div className="flex flex-col gap-3 sm:gap-4">
                        <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 sm:gap-3">
                        <div className="flex-1 min-w-0">
                            <SearchInput
                                value={filters.employee_id}
                                onChange={(value) => setFilters({ ...filters, employee_id: value })}
                                onSearch={handleFilter}
                                placeholder={t('Search Employees...')}
                                className="w-full"
                            />
                        </div>
                        <div className="flex items-center gap-2 flex-shrink-0">
                            <ListGridToggle
                                currentView={viewMode}
                                routeName="hrm.employees.index"
                                filters={{ ...filters, per_page: perPage }}
                            />
                            <PerPageSelector
                                routeName="hrm.employees.index"
                                filters={{ ...filters, view: viewMode }}
                            />
                            <div className="relative">
                                <FilterButton
                                    showFilters={showFilters}
                                    onToggle={() => setShowFilters(!showFilters)}
                                />
                                {(() => {
                                    const activeFilters = [filters.branch_id !== 'all' ? filters.branch_id : '', filters.department_id !== 'all' ? filters.department_id : '', filters.employment_type, filters.gender].filter(f => f !== '' && f !== null && f !== undefined).length;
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
                    <CardContent className="p-3 sm:p-4 lg:p-6 bg-blue-50/30 dark:bg-slate-800 border-b dark:border-slate-700">
                        <div className="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-5 gap-4">
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Branch')}</label>
                                <Select value={filters.branch_id} onValueChange={(value) => setFilters({ ...filters, branch_id: value })}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('All Branchs')} />
                                    </SelectTrigger>
                                    <SelectContent searchable={true}>
                                        <SelectItem value="all">{t('All Branchs')}</SelectItem>
                                        {filteredBranches?.map((branch: any) => (
                                            <SelectItem key={branch.id} value={branch.id.toString()}>
                                                {branch.branch_name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Department')}</label>
                                <Select value={filters.department_id} onValueChange={(value) => setFilters({ ...filters, department_id: value })}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('All Departments')} />
                                    </SelectTrigger>
                                    <SelectContent searchable={true}>
                                        <SelectItem value="all">{t('All Departments')}</SelectItem>
                                        {filteredDepartments?.map((department: any) => (
                                            <SelectItem key={department.id} value={department.id.toString()}>
                                                {department.department_name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Employment Type')}</label>
                                <Select value={filters.employment_type} onValueChange={(value) => setFilters({ ...filters, employment_type: value })}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by Employment Type')} />
                                    </SelectTrigger>
                                    <SelectContent searchable={true}>
                                        <SelectItem value="Full Time">{t('Full Time')}</SelectItem>
                                        <SelectItem value="Part Time">{t('Part Time')}</SelectItem>
                                        <SelectItem value="Temporary">{t('Temporary')}</SelectItem>
                                        <SelectItem value="Contract">{t('Contract')}</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div>
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">{t('Gender')}</label>
                                <Select value={filters.gender} onValueChange={(value) => setFilters({ ...filters, gender: value })}>
                                    <SelectTrigger>
                                        <SelectValue placeholder={t('Filter by Gender')} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="Male">{t('Male')}</SelectItem>
                                        <SelectItem value="Female">{t('Female')}</SelectItem>
                                        <SelectItem value="Other">{t('Other')}</SelectItem>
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
                <CardContent className="p-0 dark:bg-slate-900">
                    {viewMode === 'list' ? (
                        <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 dark:scrollbar-thumb-slate-600 dark:scrollbar-track-slate-800 max-h-[70vh] rounded-none w-full">
                            <div className="min-w-[800px]">
                                <DataTable
                                    data={employees?.data || []}
                                    columns={tableColumns}
                                    onSort={handleSort}
                                    sortKey={sortField}
                                    sortDirection={sortDirection as 'asc' | 'desc'}
                                    className="rounded-none"
                                    emptyState={
                                        <NoRecordsFound
                                            icon={UsersIcon}
                                            title={t('No Employees found')}
                                            description={t('Get started by creating your first Employee.')}
                                            hasFilters={!!(filters.employee_id || filters.user_name || (filters.branch_id !== 'all' && filters.branch_id) || (filters.department_id !== 'all' && filters.department_id) || filters.employment_type || filters.gender)}
                                            onClearFilters={clearFilters}
                                            createPermission="create-employees"
                                            onCreateClick={() => router.visit(route('hrm.employees.create'))}
                                            createButtonText={t('Create Employee')}
                                            className="h-auto"
                                        />
                                    }
                                />
                            </div>
                        </div>
                    ) : (
                        <div className="overflow-auto max-h-[70vh] p-4 sm:p-6 dark:bg-slate-900">
                            {employees?.data?.length > 0 ? (
                                <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 2xl:grid-cols-5 gap-4">
                                    {employees?.data?.map((employee) => {
                                        const employmentTypeMap: any = { "0": "Full Time", "1": "Part Time", "2": "Temporary", "3": "Contract" };
                                        const employmentType = employmentTypeMap[employee.employment_type] || employee.employment_type || '-';
                                        const employmentTypeColors: any = {
                                            "Full Time": "bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300",
                                            "Part Time": "bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300",
                                            "Temporary": "bg-orange-100 text-orange-800 dark:bg-orange-900/30 dark:text-orange-300",
                                            "Contract": "bg-purple-100 text-purple-800 dark:bg-purple-900/30 dark:text-purple-300"
                                        };
                                        const badgeColor = employmentTypeColors[employmentType] || "bg-gray-100 text-gray-800 dark:bg-gray-900/30 dark:text-gray-300";
                                        return (
                                            <Card key={employee.id} className="overflow-hidden flex flex-col h-full border border-gray-200 dark:border-slate-700 rounded-lg shadow-sm hover:shadow-md transition-all duration-300 dark:bg-slate-800">
                                                {/* Card Header with Badge and Menu */}
                                                <div className="px-3 pt-3 pb-0 flex items-start justify-end flex-shrink-0">
                                                    <span className={`inline-flex items-center px-2 py-1 rounded text-xs font-semibold ${badgeColor}`}>
                                                        {employmentType}
                                                    </span>
                                                </div>

                                                {/* Avatar Section */}
                                                <div className="px-3 py-3 flex flex-col items-center flex-shrink-0">
                                                    <div className="w-16 h-16 sm:w-20 sm:h-20 rounded-full overflow-hidden bg-gray-100 dark:bg-slate-700 border-2 border-gray-200 dark:border-slate-600 flex items-center justify-center flex-shrink-0">
                                                        {employee.user?.avatar ? (
                                                            <img
                                                                src={getImagePath(employee.user?.avatar)}
                                                                alt={employee.user?.name}
                                                                className="w-full h-full object-cover"
                                                            />
                                                        ) : (
                                                            <div className="w-full h-full flex items-center justify-center bg-gradient-to-br from-gray-200 dark:from-slate-600 to-gray-300 dark:to-slate-700">
                                                                <UserIcon className="w-6 h-6 sm:w-7 sm:h-7 text-gray-500 dark:text-gray-400" />
                                                            </div>
                                                        )}
                                                    </div>
                                                </div>

                                                {/* Name and ID */}
                                                <div className="px-3 pb-2 text-center flex-shrink-0">
                                                    <h3 className="font-bold text-xs sm:text-sm text-gray-900 dark:text-white truncate">{employee.user?.name || employee.employee_id}</h3>
                                                    {auth.user?.permissions?.includes('view-employees') ? (
                                                        <p className="text-xs font-medium text-blue-600 dark:text-blue-400 hover:text-blue-700 dark:hover:text-blue-300 cursor-pointer truncate" onClick={() => router.get(route('hrm.employees.show', employee.id))}>
                                                            {employee.employee_id || '-'}
                                                        </p>
                                                    ) : (
                                                        <p className="text-xs font-medium text-blue-600 dark:text-blue-400 truncate">
                                                            {employee.employee_id || '-'}
                                                        </p>
                                                    )}
                                                </div>

                                                {/* Details Container */}
                                                <div className="px-2 py-2 flex-1 bg-gray-50 dark:bg-slate-700 rounded mx-2 mb-2">
                                                    <div className="space-y-1 text-xs">
                                                        {/* Branch */}
                                                        <div className="flex justify-between items-start gap-1">
                                                            <p className="text-gray-500 dark:text-gray-400 leading-tight flex-shrink-0">{t('Branch')}</p>
                                                            <p className="text-gray-800 dark:text-gray-200 font-medium text-right leading-tight truncate">{employee.branch?.branch_name || '-'}</p>
                                                        </div>

                                                        {/* Department */}
                                                        <div className="flex justify-between items-start gap-1">
                                                            <p className="text-gray-500 dark:text-gray-400 leading-tight flex-shrink-0">{t('Department')}</p>
                                                            <p className="text-gray-800 dark:text-gray-200 font-medium text-right leading-tight truncate">{employee.department?.department_name || '-'}</p>
                                                        </div>

                                                        {/* Designation */}
                                                        <div className="flex justify-between items-start gap-1">
                                                            <p className="text-gray-500 dark:text-gray-400 leading-tight flex-shrink-0">{t('Designation')}</p>
                                                            <p className="text-gray-800 dark:text-gray-200 font-medium text-right leading-tight truncate">{employee.designation?.designation_name || '-'}</p>
                                                        </div>

                                                        {/* DOB */}
                                                        <div className="flex justify-between items-start gap-1">
                                                            <p className="text-gray-500 dark:text-gray-400 leading-tight flex-shrink-0">{t('DOB')}</p>
                                                            <p className="text-gray-800 dark:text-gray-200 font-medium text-right leading-tight truncate">{employee.date_of_birth ? formatDate(employee.date_of_birth) : '-'}</p>
                                                        </div>

                                                        {/* Date of Joining */}
                                                        <div className="flex justify-between items-start gap-1">
                                                            <p className="text-gray-500 dark:text-gray-400 leading-tight flex-shrink-0">{t('Date Of Joining')}</p>
                                                            <p className="text-gray-800 dark:text-gray-200 font-medium text-right leading-tight truncate">{employee.date_of_joining ? formatDate(employee.date_of_joining) : '-'}</p>
                                                        </div>
                                                    </div>
                                                </div>

                                                {/* Card Footer */}
                                                <div className="px-2 py-2 border-t border-gray-100 dark:border-slate-600 bg-white dark:bg-slate-800 flex items-center justify-center gap-1 flex-shrink-0">
                                                    {employee.user?.is_disable === 1 ? (
                                                        <Tooltip delayDuration={0}>
                                                            <TooltipTrigger asChild>
                                                                <div className="h-8 w-8 p-0 text-gray-600 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-300 flex items-center justify-center">
                                                                    <Lock className="h-4 w-4" />
                                                                </div>
                                                            </TooltipTrigger>
                                                            <TooltipContent>
                                                                <p>{t('User is disabled')}</p>
                                                            </TooltipContent>
                                                        </Tooltip>
                                                    ) : (
                                                        <TooltipProvider>
                                                            {auth.user?.permissions?.includes('view-employees') && (
                                                                <Tooltip delayDuration={0}>
                                                                    <TooltipTrigger asChild>
                                                                        <Button
                                                                            variant="ghost"
                                                                            size="sm"
                                                                            onClick={() => router.get(route('hrm.employees.show', employee.id))}
                                                                            className="h-8 w-8 p-0 text-green-600 hover:text-green-700 dark:text-green-400 dark:hover:text-green-300"
                                                                        >
                                                                            <Eye className="h-4 w-4" />
                                                                        </Button>
                                                                    </TooltipTrigger>
                                                                    <TooltipContent>
                                                                        <p>{t('View')}</p>
                                                                    </TooltipContent>
                                                                </Tooltip>
                                                            )}
                                                            {auth.user?.permissions?.includes('edit-employees') && (
                                                                <Tooltip delayDuration={0}>
                                                                    <TooltipTrigger asChild>
                                                                        <Button
                                                                            variant="ghost"
                                                                            size="sm"
                                                                            onClick={() => router.visit(route('hrm.employees.edit', employee.id))}
                                                                            className="h-8 w-8 p-0 text-blue-600 hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300"
                                                                        >
                                                                            <EditIcon className="h-4 w-4" />
                                                                        </Button>
                                                                    </TooltipTrigger>
                                                                    <TooltipContent>
                                                                        <p>{t('Edit')}</p>
                                                                    </TooltipContent>
                                                                </Tooltip>
                                                            )}
                                                            {auth.user?.permissions?.includes('delete-employees') && (
                                                                <Tooltip delayDuration={0}>
                                                                    <TooltipTrigger asChild>
                                                                        <Button
                                                                            variant="ghost"
                                                                            size="sm"
                                                                            onClick={() => openDeleteDialog(employee.id)}
                                                                            className="h-8 w-8 p-0 text-destructive hover:text-destructive dark:text-red-400 dark:hover:text-red-300"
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
                                            </Card>
                                        );
                                    })}
                                </div>
                            ) : (
                                <NoRecordsFound
                                    icon={UsersIcon}
                                    title={t('No Employees found')}
                                    description={t('Get started by creating your first Employee.')}
                                    hasFilters={!!(filters.employee_id || filters.user_name || (filters.branch_id !== 'all' && filters.branch_id) || (filters.department_id !== 'all' && filters.department_id) || filters.employment_type || filters.gender)}
                                    onClearFilters={clearFilters}
                                    createPermission="create-employees"
                                    onCreateClick={() => router.visit(route('hrm.employees.create'))}
                                    createButtonText={t('Create Employee')}
                                />
                            )}
                        </div>
                    )}
                </CardContent>

                {/* Pagination Footer */}
                <CardContent className="px-2 sm:px-4 py-2 border-t bg-gray-50/30 dark:bg-slate-800 dark:border-slate-700 overflow-x-auto">
                    <Pagination
                        data={employees || { data: [], links: [], meta: {} }}
                        routeName="hrm.employees.index"
                        filters={{ ...filters, per_page: perPage, view: viewMode }}
                    />
                </CardContent>
            </Card>





            <ConfirmationDialog
                open={deleteState.isOpen}
                onOpenChange={closeDeleteDialog}
                title={t('Delete Employee')}
                message={deleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
