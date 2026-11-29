import { useEffect, useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AlertTriangle, CalendarDays, CheckCircle2, ChevronRight, Clock, Download, Edit3, Eye, Filter, LoaderCircle, Plus, Search, Trash2, UserX, Users, X } from 'lucide-react';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '../../Components/SummaryCards';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Pagination } from '@/components/ui/pagination';
import { DatePicker } from '@/components/ui/date-picker';
import Create from './Create';
import Edit from './Edit';
import View from './Show';
import { Attendance, AttendancesIndexProps, AttendanceModalState, EmployeeAttendanceSummary } from './types';
import { formatDate, formatTime } from '@/utils/helpers';
import TimeClockCard from '../../Components/TimeClockCard';

const filterKeys = ['status', 'employee_id', 'work_status', 'branch_id', 'department_id', 'abnormal', 'date_from', 'date_to'];
const statusTone: Record<string, [string, string]> = {
    present: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    'half day': ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
    half_day: ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
    absent: ['border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300', 'bg-rose-500'],
    working: ['border-blue-200 dark:border-blue-800/60 bg-blue-50/70 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300', 'bg-blue-500'],
    paused: ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
};
const neutral: [string, string] = ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400'];

function Pill({ label, tone = neutral }: { label: string; tone?: [string, string] }) {
    return <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{label}</span>;
}


const titleCase = (value?: string | null) => (value || '').replaceAll('_', ' ').split(' ').map(word => word.charAt(0).toUpperCase() + word.slice(1)).join(' ');
const clockTime = (value?: string | null) => {
    if (!value) return '';
    const raw = String(value);
    const local = /^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/.test(raw) && !raw.endsWith('Z') ? raw.slice(11, 16) : new Date(raw).toTimeString().slice(0, 5);
    return formatTime(local);
};
const hours = (value?: number | string | null) => Number(value) ? `${Number(value)}h` : '—';

export default function Index() {
    const { t } = useTranslation();
    const { attendances, attendanceView = 'records', employeeAttendanceSummaries, auth, employees, clockStatus, timeClockDeviceAccess, branches = [], departments = [], summary } = usePage<AttendancesIndexProps>().props as any;
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.search || '');
    const [isSearching, setIsSearching] = useState(false);
    const activeFilterCount = filterKeys.filter(key => filters[key] && !(attendanceView === 'employees' && ['status', 'employee_id', 'work_status', 'abnormal'].includes(key))).length;
    const [showAdvanced, setShowAdvanced] = useState(activeFilterCount > 0);
    const [modalState, setModalState] = useState<AttendanceModalState>({ isOpen: false, mode: '', data: null });

    useFlashMessages();
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'hrm.attendances.destroy', defaultMessage: t('Are you sure you want to delete this attendance?') });

    const can = (permission: string) => Boolean(auth.user?.permissions?.includes(permission));
    const isEmployees = attendanceView === 'employees';
    const navigate = (extra: Record<string, string | number>) => router.get(route('hrm.attendances.index'), { ...filters, search: search.trim(), attendance_view: attendanceView, ...extra }, { preserveState: true, replace: true });
    const switchView = (next: 'employees' | 'records') => router.get(route('hrm.attendances.index'), { ...filters, attendance_view: next, page: 1 }, { preserveState: false, replace: true });
    const clearAdvanced = () => navigate(Object.fromEntries(filterKeys.map(key => [key, ''])) as Record<string, string>);
    const openModal = (mode: 'add' | 'edit' | 'view', data: Attendance | null = null) => setModalState({ isOpen: true, mode, data });
    const closeModal = () => setModalState({ isOpen: false, mode: '', data: null });
    const exportUrl = () => `${route('hrm.attendances.export')}?${new URLSearchParams(Object.entries(filters).filter(([key, value]) => value && key !== 'page')).toString()}`;
    const openEmployeeAttendance = (employee: EmployeeAttendanceSummary) => {
        const params: Record<string, string> = { tab: 'attendance', attendance_filter: 'month' };
        if (filters.date_from && filters.date_to) Object.assign(params, { attendance_filter: 'range', attendance_from: filters.date_from, attendance_to: filters.date_to });
        router.get(route('hrm.employees.show', employee.id), params);
    };

    const summaries = (employeeAttendanceSummaries?.data || []) as EmployeeAttendanceSummary[];
    const records = (attendances?.data || []) as Attendance[];

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.search || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('hrm.attendances.index'), { ...filters, attendance_view: attendanceView, search: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['attendances', 'employeeAttendanceSummaries'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    const select = (key: string, label: string, options: Array<[string, string]>, anyLabel: string, extra: Record<string, string> = {}) => (
        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{label}</span><select value={filters[key] || ''} onChange={e => navigate({ [key]: e.target.value, ...extra, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{anyLabel}</option>{options.map(([value, text]) => <option key={value} value={value}>{text}</option>)}</select></label>
    );

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Hrm'), url: route('hrm.index') }, { label: t('Attendance') }, { label: t('Attendances') }]}
            pageTitle={t('Attendances')}
            pageActions={<div className="flex gap-2">
                {can('export-attendances') && <Button size="sm" variant="outline" onClick={() => { window.location.href = exportUrl(); }}><Download className="mr-2 h-4 w-4" />{t('Export')}</Button>}
                {can('create-attendances') && <Button size="sm" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New attendance')}</Button>}
            </div>}
        >
            <Head title={t('Attendances')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                {can('use-staff-time-clock') && <TimeClockCard initialStatus={clockStatus} permissions={auth.user?.permissions || []} deviceAccess={timeClockDeviceAccess} />}

                <SummaryCards label={t('Attendance summary')} cards={[
                    { label: t('Employees'), value: summary?.employees ?? 0, icon: Users, tone: 'blue', show: (summary?.employees ?? 0) > 0 },
                    { label: t('Present today'), value: summary?.present_today ?? 0, icon: CheckCircle2, tone: 'emerald', show: (summary?.present_today ?? 0) > 0 },
                    { label: t('Clocked in now'), value: summary?.clocked_in ?? 0, icon: Clock, tone: 'violet', show: (summary?.clocked_in ?? 0) > 0 },
                    { label: t('Needs review'), value: summary?.needs_review ?? 0, icon: AlertTriangle, tone: 'amber', highlight: true, show: (summary?.needs_review ?? 0) > 0 },
                ]} />

                <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                    <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                        {can('manage-any-attendances') ? <form onSubmit={e => { e.preventDefault(); navigate({ search: search.trim(), page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                            <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                            <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={isEmployees ? t('Search employees by name or employee ID') : t('Search by employee name or date')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                            {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                        </form> : <p className="flex-1 text-sm text-muted-foreground">{t('Your attendance records')}</p>}
                        <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                    </div>
                    {can('manage-any-attendances') && <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Attendance views')}>
                        {([['employees', 'By employee'], ['records', 'Daily records']] as const).map(([value, label]) => <button key={value} role="tab" aria-selected={attendanceView === value} onClick={() => switchView(value)} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${attendanceView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(label)}</button>)}
                    </div>}
                    {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-4">
                        {!isEmployees && select('employee_id', t('Employee'), (employees || []).map((employee: any) => [String(employee.id), employee.user?.name || employee.name]), t('Any employee'))}
                        {!isEmployees && select('status', t('Status'), [['present', t('Present')], ['half day', t('Half Day')], ['absent', t('Absent')]], t('Any status'))}
                        {!isEmployees && select('work_status', t('Clock status'), [['working', t('Working')], ['paused', t('Paused')], ['completed', t('Completed')]], t('Any clock status'))}
                        {!isEmployees && select('abnormal', t('Review flag'), [['1', t('Abnormally long only')]], t('All records'))}
                        {select('branch_id', t('Branch'), branches.map((branch: any) => [String(branch.id), branch.branch_name]), t('Any branch'), { department_id: '' })}
                        {select('department_id', t('Department'), departments.filter((department: any) => !filters.branch_id || String(department.branch_id) === filters.branch_id).map((department: any) => [String(department.id), department.department_name]), t('Any department'))}
                        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Date from')}</span><DatePicker value={filters.date_from || ''} onChange={value => navigate({ date_from: value, page: 1 })} placeholder={t('Start date')} ariaLabel={t('Date from')} /></label>
                        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Date to')}</span><DatePicker value={filters.date_to || ''} onChange={value => navigate({ date_to: value, page: 1 })} placeholder={t('End date')} ariaLabel={t('Date to')} /></label>
                        <div className="flex items-end sm:col-span-2 lg:col-span-4 lg:justify-end"><Button variant="ghost" className="text-muted-foreground" onClick={clearAdvanced} disabled={!activeFilterCount}>{t('Clear filters')}</Button></div>
                    </div>}
                </CardContent></Card>

                {isEmployees ? <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <div className="hidden grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_minmax(0,.7fr)_130px_112px_minmax(0,.9fr)_40px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid"><span>{t('Employee')}</span><span>{t('Branch & department')}</span><span>{t('Shift')}</span><span>{t('Present · Half day · Absent')}</span><span>{t('Last record')}</span><span>{t('Clock status')}</span><span /></div>
                    <div className="divide-y">
                        {summaries.map(employee => <div key={employee.id} role="button" tabIndex={0} onClick={() => openEmployeeAttendance(employee)} onKeyDown={e => { if (e.key === 'Enter' || e.key === ' ') openEmployeeAttendance(employee); }} className="group grid cursor-pointer gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_minmax(0,.7fr)_130px_112px_minmax(0,.9fr)_40px] xl:items-center xl:px-6 xl:py-4">
                            <div className="flex min-w-0 items-center gap-3.5"><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-sm font-semibold text-blue-700 dark:text-blue-300">{(employee.name || '?').charAt(0).toUpperCase()}</span><div className="min-w-0"><p className="truncate font-semibold text-slate-900 dark:text-slate-100 group-hover:text-primary">{employee.name || '-'}</p><p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{employee.employee_id || '-'} · {employee.record_count} {t('records')}</p></div></div>
                            <div className="min-w-0 text-sm"><p className="truncate font-medium text-slate-700 dark:text-slate-300">{employee.branch || t('No branch')}</p><p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">{employee.department || t('No department')}</p></div>
                            <div className="text-sm text-slate-700 dark:text-slate-300"><span className="mr-2 text-slate-500 dark:text-slate-400 xl:hidden">{t('Shift')}:</span>{employee.shift || '-'}</div>
                            <div className="flex items-center gap-4 text-sm tabular-nums"><span className="flex items-center gap-1.5"><span className="h-2 w-2 rounded-full bg-emerald-500" /><strong className="font-semibold text-slate-900 dark:text-slate-100">{employee.present_count}</strong></span><span className="flex items-center gap-1.5"><span className="h-2 w-2 rounded-full bg-amber-500" /><strong className="font-semibold text-slate-900 dark:text-slate-100">{employee.half_day_count}</strong></span><span className="flex items-center gap-1.5"><span className="h-2 w-2 rounded-full bg-rose-500" /><strong className={`font-semibold ${employee.absent_count ? 'text-rose-600 dark:text-rose-300' : 'text-slate-900 dark:text-slate-100'}`}>{employee.absent_count}</strong></span></div>
                            <div className="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400"><CalendarDays className="h-3.5 w-3.5" />{employee.latest_attendance_date ? formatDate(employee.latest_attendance_date) : t('No records')}</div>
                            <div><Pill label={t(titleCase(employee.current_clock_state) || 'Not Started')} tone={statusTone[employee.current_clock_state || ''] || neutral} /></div>
                            <div className="flex justify-end opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100"><ChevronRight className="h-4 w-4 text-slate-500 dark:text-slate-400" /></div>
                        </div>)}
                        {!summaries.length && <div className="p-14 text-center"><Users className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No employees found')}</p><p className="mt-1 text-sm text-muted-foreground">{t('No employees match the selected filters.')}</p></div>}
                    </div>
                    {(employeeAttendanceSummaries?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={employeeAttendanceSummaries} onPageChange={page => navigate({ page })} /></div>}
                </Card> : <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <div className="hidden grid-cols-[minmax(0,1.3fr)_minmax(0,.6fr)_minmax(0,.9fr)_minmax(0,.9fr)_minmax(0,1fr)_104px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid"><span>{t('Employee & date')}</span><span>{t('Shift')}</span><span>{t('Clock in → out')}</span><span>{t('Worked · Break · Overtime')}</span><span>{t('Status')}</span><span /></div>
                    <div className="divide-y">
                        {records.map(attendance => {
                            const name = attendance.user?.name || '-';
                            return <div key={attendance.id} role="button" tabIndex={0} onClick={() => can('view-attendances') && openModal('view', attendance)} onKeyDown={e => { if ((e.key === 'Enter' || e.key === ' ') && can('view-attendances')) openModal('view', attendance); }} className={`group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:grid-cols-[minmax(0,1.3fr)_minmax(0,.6fr)_minmax(0,.9fr)_minmax(0,.9fr)_minmax(0,1fr)_104px] xl:items-center xl:px-6 xl:py-4 ${can('view-attendances') ? 'cursor-pointer' : ''}`}>
                                <div className="flex min-w-0 items-center gap-3.5"><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-sm font-semibold text-blue-700 dark:text-blue-300">{name.charAt(0).toUpperCase()}</span><div className="min-w-0"><p className="truncate font-semibold text-slate-900 dark:text-slate-100 group-hover:text-primary">{name}</p><p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400" title={attendance.work_update || ''}>{attendance.date ? formatDate(attendance.date) : '-'}{attendance.work_update ? ` · ${attendance.work_update}` : ''}</p></div></div>
                                <div className="text-sm text-slate-700 dark:text-slate-300"><span className="mr-2 text-slate-500 dark:text-slate-400 xl:hidden">{t('Shift')}:</span>{attendance.shift?.shift_name || '-'}</div>
                                <div className="flex items-center gap-2 text-sm tabular-nums text-slate-700 dark:text-slate-300"><Clock className="h-3.5 w-3.5 shrink-0 text-slate-400" />{clockTime(attendance.clock_in) || '—'} → {clockTime(attendance.clock_out) || '—'}</div>
                                <div className="text-sm tabular-nums"><strong className="font-semibold text-slate-900 dark:text-slate-100">{hours(attendance.total_hour)}</strong><span className="text-slate-500 dark:text-slate-400"> · {hours(attendance.break_hour)} · </span><span className={Number(attendance.overtime_hours) ? 'font-medium text-blue-700 dark:text-blue-300' : 'text-slate-500 dark:text-slate-400'}>{hours(attendance.overtime_hours)}</span></div>
                                <div className="flex flex-wrap items-center gap-2"><Pill label={t(titleCase(attendance.status) || 'Unknown')} tone={statusTone[attendance.status || ''] || neutral} />{attendance.work_status && attendance.work_status !== 'completed' && <Pill label={t(titleCase(attendance.work_status))} tone={statusTone[attendance.work_status] || neutral} />}{attendance.is_abnormally_long && <Pill label={t('Review')} tone={statusTone['half day']} />}{attendance.is_manual && <Pill label={t('Manual')} tone={['border-violet-200 dark:border-violet-800/60 bg-violet-50/70 dark:bg-violet-950/40 text-violet-700 dark:text-violet-300', 'bg-violet-500']} />}</div>
                                <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                                    {can('edit-attendances') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit attendance')} onClick={() => openModal('edit', attendance)}><Edit3 className="h-4 w-4" /></Button>}
                                    {can('delete-attendances') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete attendance')} onClick={() => openDeleteDialog(attendance.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                                    {can('view-attendances') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View attendance')} onClick={() => openModal('view', attendance)}><Eye className="h-4 w-4" /></Button>}
                                </div>
                            </div>;
                        })}
                        {!records.length && <div className="p-14 text-center"><Clock className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No attendance records found')}</p><p className="mt-1 text-sm text-muted-foreground">{t('Adjust your filters or add a new attendance.')}</p></div>}
                    </div>
                    {(attendances?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={attendances} onPageChange={page => navigate({ page })} /></div>}
                </Card>}
            </div>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && <Create onSuccess={closeModal} />}
                {modalState.mode === 'edit' && modalState.data && <Edit attendance={modalState.data} onSuccess={closeModal} />}
                {modalState.mode === 'view' && modalState.data && <View attendance={modalState.data} onSuccess={closeModal} />}
            </Dialog>
            <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Attendance')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
        </AuthenticatedLayout>
    );
}
