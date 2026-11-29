import { useEffect, useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowDownAZ, ArrowUpAZ, Building2, CalendarDays, ChevronDown, ChevronRight, Edit3, Filter, Layers, LoaderCircle, Lock, Plus, Search, Trash2, UserX, Users, X } from 'lucide-react';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '../../Components/SummaryCards';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { Pagination } from '@/components/ui/pagination';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Employee, EmployeesIndexProps } from './types';
import { formatDate, getImagePath } from '@/utils/helpers';
import { usePageButtons } from '@/hooks/usePageButtons';

const views = [['', 'All employees'], ['Full Time', 'Full time'], ['Part Time', 'Part time'], ['Temporary', 'Temporary'], ['Contract', 'Contract']];
const sorts = [['created_at', 'Date added'], ['employee_id', 'Employee ID'], ['date_of_joining', 'Joining date']];
const typeNames: Record<string, string> = { '0': 'Full Time', '1': 'Part Time', '2': 'Temporary', '3': 'Contract' };

export default function Index() {
    const { t } = useTranslation();
    const { employees, auth, branches = [], departments = [], summary } = usePage<EmployeesIndexProps>().props as any;
    const employeeTotal = Number(summary?.total ?? employees?.total ?? 0);
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.employee_id || '');
    const [searchFocused, setSearchFocused] = useState(false);
    const [isSearching, setIsSearching] = useState(false);
    const [showAdvanced, setShowAdvanced] = useState(Boolean(filters.branch_id && filters.branch_id !== 'all') || Boolean(filters.department_id && filters.department_id !== 'all') || Boolean(filters.gender));

    useFlashMessages();
    const googleDriveButtons = usePageButtons('googleDriveBtn', { module: 'Employee', settingKey: 'GoogleDrive Employee' });
    const oneDriveButtons = usePageButtons('oneDriveBtn', { module: 'Employee', settingKey: 'OneDrive Employee' });
    const dropboxButtons = usePageButtons('dropboxBtn', { module: 'Employee', settingKey: 'Dropbox Employee' });
    const boxButtons = usePageButtons('boxBtn', { module: 'Employee', settingKey: 'Box Employee' });
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'hrm.employees.destroy', defaultMessage: t('Are you sure you want to delete this employee?') });

    const can = (permission: string) => Boolean(auth.user?.permissions?.includes(permission));
    const navigate = (extra: Record<string, string | number>) => router.get(route('hrm.employees.index'), { ...filters, employee_id: search.trim(), ...extra }, { preserveState: true, replace: true });
    const openEmployee = (employee: Employee) => { if (can('view-employees')) router.get(route('hrm.employees.show', employee.id)); };
    const rows = (employees?.data || []) as any[];
    const activeView = filters.employment_type || '';
    const branchId = filters.branch_id && filters.branch_id !== 'all' ? filters.branch_id : '';
    const departmentId = filters.department_id && filters.department_id !== 'all' ? filters.department_id : '';
    const branchDepartments = branchId ? departments.filter((department: any) => String(department.branch_id) === branchId) : departments;
    const activeFilterCount = [branchId, departmentId, filters.gender].filter(Boolean).length;
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || (filters.sort ? 'asc' : 'desc');
    const clearAdvanced = () => navigate({ branch_id: '', department_id: '', gender: '', page: 1 });

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.employee_id || '')) return;

        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('hrm.employees.index'), { ...filters, employee_id: normalizedSearch, page: 1 }, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['employees'],
                onFinish: () => setIsSearching(false),
            });
        }, normalizedSearch ? 300 : 0);

        return () => window.clearTimeout(timeout);
    }, [search]);

    const avatar = (employee: any, size: 'sm' | 'lg') => {
        const box = size === 'lg' ? 'h-11 w-11 rounded-xl text-sm' : 'h-9 w-9 rounded-lg text-xs';
        return employee.user?.avatar && !String(employee.user.avatar).endsWith('avatar.png')
            ? <img src={getImagePath(employee.user.avatar)} alt={employee.user?.name || ''} className={`${box} shrink-0 border border-blue-100 dark:border-blue-800/60 object-cover`} />
            : <span className={`${box} flex shrink-0 items-center justify-center border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 font-semibold text-blue-700 dark:text-blue-300`}>{(employee.user?.name || employee.employee_id || '?').charAt(0).toUpperCase()}</span>;
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Hrm'), url: route('hrm.index') }, { label: t('Employees') }]}
            pageTitle={t('Employees')}
            pageActions={
                <div className="flex gap-2">
                    <TooltipProvider>
                        {[...googleDriveButtons, ...oneDriveButtons, ...dropboxButtons, ...boxButtons].map(button => <div key={button.id}>{button.component}</div>)}
                    </TooltipProvider>
                    {can('create-employees') && <Button size="sm" onClick={() => router.visit(route('hrm.employees.create'))}><Plus className="mr-2 h-4 w-4" />{t('New employee')}</Button>}
                </div>
            }
        >
            <Head title={t('Employees')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <SummaryCards label={t('Employee summary')} cards={[
                    { label: t('Employees'), value: employeeTotal, icon: Users, tone: 'blue', show: employeeTotal > 0 },
                    { label: t('Branches'), value: branches.length, icon: Building2, tone: 'violet', show: employeeTotal > 0 && branches.length > 0 },
                    { label: t('Departments'), value: departments.length, icon: Layers, tone: 'amber', show: employeeTotal > 0 && departments.length > 0 },
                    { label: t('Login disabled'), value: summary?.login_disabled ?? 0, icon: UserX, tone: 'rose', highlight: true, show: (summary?.login_disabled ?? 0) > 0 },
                ]} />

                <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                    <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                        <form onSubmit={e => { e.preventDefault(); navigate({ employee_id: search.trim(), page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                            <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                            <Input value={search} onFocus={() => setSearchFocused(true)} onBlur={() => window.setTimeout(() => setSearchFocused(false), 150)} onChange={e => setSearch(e.target.value)} autoComplete="off" aria-expanded={searchFocused && Boolean(search.trim())} aria-controls="employee-search-results" placeholder={t('Search employees by name or employee ID')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                            {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onMouseDown={e => e.preventDefault()} onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                            {searchFocused && search.trim() && <div id="employee-search-results" role="listbox" className="absolute left-0 right-0 top-12 z-40 overflow-hidden rounded-xl border bg-background shadow-xl shadow-slate-300/30">
                                <div className="flex items-center justify-between border-b bg-slate-50/70 dark:bg-white/5 px-4 py-2 text-xs text-muted-foreground"><span>{isSearching ? t('Searching...') : t('Matching employees')}</span>{!isSearching && <span>{employees?.total ?? rows.length} {t('results')}</span>}</div>
                                {!isSearching && rows.slice(0, 7).map(employee => <button key={employee.id} type="button" role="option" onMouseDown={e => e.preventDefault()} onClick={() => openEmployee(employee)} className="flex w-full items-center gap-3 border-b px-4 py-3 text-left transition-colors last:border-0 hover:bg-blue-50/60 dark:hover:bg-blue-950/40 focus:bg-blue-50/60 dark:hover:bg-blue-950/40 focus:outline-none">{avatar(employee, 'sm')}<span className="min-w-0 flex-1"><span className="block truncate text-sm font-medium text-slate-900 dark:text-slate-100">{employee.user?.name || employee.employee_id}</span><span className="block truncate text-xs text-slate-500 dark:text-slate-400">{employee.employee_id} · {employee.designation?.designation_name || t('No designation')}</span></span><ChevronRight className="h-4 w-4 shrink-0 text-slate-400" /></button>)}
                                {!isSearching && !rows.length && <div className="px-4 py-8 text-center"><p className="text-sm font-medium">{t('No matching employees')}</p><p className="mt-1 text-xs text-muted-foreground">{t('Try a name or employee ID.')}</p></div>}
                            </div>}
                        </form>
                        <div className="flex flex-wrap items-center gap-2">
                            <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort employees')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-48">{sorts.map(([value, label]) => <option key={value} value={value}>{t(`Sort: ${label}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                            <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                            <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                        </div>
                    </div>
                    <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Employee views')}>{views.map(([value, label]) => <button key={label} role="tab" aria-selected={activeView === value} onClick={() => navigate({ employment_type: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(label)}</button>)}</div>
                    {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[1fr_1fr_1fr_auto]">
                        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Branch')}</span><Select value={branchId || 'all'} onValueChange={value => navigate({ branch_id: value === 'all' ? '' : value, department_id: '', page: 1 })}><SelectTrigger aria-label={t('Filter by branch')} className="bg-background"><SelectValue placeholder={t('Any branch')} /></SelectTrigger><SelectContent searchable><SelectItem value="all">{t('Any branch')}</SelectItem>{branches.map((branch: any) => <SelectItem key={branch.id} value={String(branch.id)}>{branch.branch_name}</SelectItem>)}</SelectContent></Select></label>
                        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Department')}</span><Select value={departmentId || 'all'} onValueChange={value => navigate({ department_id: value === 'all' ? '' : value, page: 1 })}><SelectTrigger aria-label={t('Filter by department')} className="bg-background"><SelectValue placeholder={t('Any department')} /></SelectTrigger><SelectContent searchable><SelectItem value="all">{t('Any department')}</SelectItem>{branchDepartments.map((department: any) => <SelectItem key={department.id} value={String(department.id)}>{department.department_name}</SelectItem>)}</SelectContent></Select></label>
                        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Gender')}</span><select value={filters.gender || ''} onChange={e => navigate({ gender: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{t('Any gender')}</option><option value="Male">{t('Male')}</option><option value="Female">{t('Female')}</option><option value="Other">{t('Other')}</option></select></label>
                        <Button variant="ghost" className="self-end text-muted-foreground" onClick={clearAdvanced} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                    </div>}
                </CardContent></Card>

                <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <div className="hidden grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,.8fr)_minmax(0,1fr)_112px_96px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid"><span>{t('Employee')}</span><span>{t('Branch & department')}</span><span>{t('Designation')}</span><span>{t('Employment')}</span><span>{t('Joined')}</span><span /></div>
                    <div className="divide-y">
                        {rows.map(employee => {
                            const disabled = Number(employee.user?.is_disable) === 1;
                            const type = typeNames[employee.employment_type] || employee.employment_type;
                            return <div key={employee.id} role="button" tabIndex={0} onKeyDown={e => { if (e.key === 'Enter' || e.key === ' ') openEmployee(employee); }} onClick={() => openEmployee(employee)} className={`group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,.8fr)_minmax(0,1fr)_112px_96px] xl:items-center xl:px-6 xl:py-4 ${can('view-employees') ? 'cursor-pointer' : ''}`}>
                                <div className="flex min-w-0 items-center gap-3.5">{avatar(employee, 'lg')}<div className="min-w-0"><p className="truncate font-semibold text-slate-900 dark:text-slate-100 group-hover:text-primary">{employee.user?.name || '-'}</p><p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{employee.employee_id}</p></div></div>
                                <div className="min-w-0 text-sm"><p className="truncate font-medium text-slate-700 dark:text-slate-300">{employee.branch?.branch_name || t('No branch')}</p><p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">{employee.department?.department_name || t('No department')}</p></div>
                                <div className="min-w-0 text-sm"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Designation')}: </span><span className="font-medium text-slate-700 dark:text-slate-300">{employee.designation?.designation_name || '-'}</span></div>
                                <div className="flex flex-wrap items-center gap-2">{type && <span className="inline-flex items-center gap-1.5 rounded-full border border-blue-200 dark:border-blue-800/60 bg-blue-50/70 dark:bg-blue-950/40 px-2.5 py-1 text-xs font-medium text-blue-700 dark:text-blue-300"><span className="h-1.5 w-1.5 rounded-full bg-blue-500" />{t(type)}</span>}{disabled && <span className="inline-flex items-center gap-1.5 rounded-full border border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 px-2.5 py-1 text-xs font-medium text-rose-700 dark:text-rose-300"><span className="h-1.5 w-1.5 rounded-full bg-rose-500" />{t('Disabled')}</span>}</div>
                                <div className="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400"><CalendarDays className="h-3.5 w-3.5" />{employee.date_of_joining ? formatDate(employee.date_of_joining) : t('Not set')}</div>
                                <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                                    {disabled ? <TooltipProvider><Tooltip delayDuration={0}><TooltipTrigger asChild><span className="flex h-8 w-8 items-center justify-center text-slate-400"><Lock className="h-4 w-4" /></span></TooltipTrigger><TooltipContent><p>{t('User is disabled')}</p></TooltipContent></Tooltip></TooltipProvider> : <>
                                        {can('edit-employees') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" aria-label={t('Edit employee')} onClick={() => router.visit(route('hrm.employees.edit', employee.id))}><Edit3 className="h-4 w-4" /></Button>}
                                        {can('delete-employees') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" aria-label={t('Delete employee')} onClick={() => openDeleteDialog(employee.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                                        {can('view-employees') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" aria-label={t('Open employee')} onClick={() => openEmployee(employee)}><ChevronRight className="h-4 w-4" /></Button>}
                                    </>}
                                </div>
                            </div>;
                        })}
                        {!rows.length && <div className="p-14 text-center"><Building2 className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No employees found')}</p><p className="mt-1 text-sm text-muted-foreground">{t('Adjust your search or create a new employee.')}</p></div>}
                    </div>
                    {(employees?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={employees} onPageChange={page => navigate({ page })} /></div>}
                </Card>
            </div>

            <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Employee')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
        </AuthenticatedLayout>
    );
}
