import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import CalendarView from '@/components/calendar-view';
import { getImagePath, formatCurrency, formatDate } from '@/utils/helpers';
import { Award as AwardIcon, Banknote, Briefcase, Building, Cake, Calendar, CalendarDays, Clock, CreditCard, FileText, HandCoins, MessageSquareWarning, TrendingDown, TrendingUp, UserCheck, UserMinus, UserPlus, Users, UserX } from 'lucide-react';

interface HrmProps {
    message: string;
    stats: {
        total_employees: number; present_today: number; absent_today: number; absent_yesterday: number; on_leave: number; pending_leaves: number;
        total_branches: number; total_departments: number; total_promotions: number; terminations: number;
        department_distribution: Array<{ name: string; value: number }>;
        calendar_events: Array<{ id: number; title: string; startDate: string; endDate: string; time: string; description: string; type: string; color: string }>;
        recent_leave_applications: Array<{ id: number; employee_name: string; leave_type: string; start_date: string; end_date: string; total_days: number; status: string; created_at: string }>;
        recent_announcements: Array<{ id: number; title: string; description: string; created_at: string }>;
        employees_on_leave_today: Array<{ name: string; leave_type: string; days: number; profile?: string }>;
        employees_without_attendance: Array<{ employee_id?: string; name: string; department: string; profile?: string }>;
        workforce_insights: { awards_this_month: number; warnings_this_month: number; open_complaints: number; pending_resignations: number; active_loans: number; active_loan_amount: number; total_shifts: number };
        latest_payroll: null | { title: string; pay_date?: string; gross_pay: number; deductions: number; net_pay: number; employee_count: number; status: string; payment_status: string };
        recent_employees: Array<{ name: string; avatar?: string; employee_id: string; department: string; designation: string; joining_date: string }>;
        upcoming_birthdays: Array<{ name: string; avatar?: string; date: string }>;
    };
}

const badge: Record<string, string> = {
    pending: 'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300',
    approved: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300',
    rejected: 'bg-rose-50 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300',
};

export default function HrmIndex({ stats }: HrmProps) {
    const { t } = useTranslation();
    const attendanceRate = stats.total_employees ? (stats.present_today / stats.total_employees) * 100 : 0;
    const absentChange = stats.absent_today - stats.absent_yesterday;
    const maxDepartment = Math.max(1, ...stats.department_distribution.map((item) => item.value));
    const go = (name: string) => router.visit(route(name));

    const cards = [
        { label: t('Employees'), value: stats.total_employees, icon: Users, footLabel: t('Departments'), footValue: stats.total_departments, route: 'hrm.employees.index', card: 'border-sky-200 bg-sky-50 hover:border-sky-300 dark:border-sky-900/60 dark:bg-sky-950/30', iconBox: 'bg-sky-500 shadow-sky-500/30', line: 'border-sky-200/80 dark:border-sky-900/60' },
        { label: t('Present Today'), value: stats.present_today, icon: UserCheck, footLabel: t('Attendance Rate'), footValue: `${attendanceRate.toFixed(1)}%`, route: 'hrm.attendances.index', card: 'border-emerald-200 bg-emerald-50 hover:border-emerald-300 dark:border-emerald-900/60 dark:bg-emerald-950/30', iconBox: 'bg-emerald-500 shadow-emerald-500/30', line: 'border-emerald-200/80 dark:border-emerald-900/60' },
        { label: t('Absent Today'), value: stats.absent_today, icon: UserX, footLabel: t('From Yesterday'), footValue: `${absentChange > 0 ? '+' : ''}${absentChange}`, route: 'hrm.attendances.index', card: 'border-rose-200 bg-rose-50 hover:border-rose-300 dark:border-rose-900/60 dark:bg-rose-950/30', iconBox: 'bg-rose-500 shadow-rose-500/30', line: 'border-rose-200/80 dark:border-rose-900/60' },
        { label: t('On Leave'), value: stats.on_leave, icon: Calendar, footLabel: t('Pending Requests'), footValue: stats.pending_leaves, route: 'hrm.leave-applications.index', card: 'border-violet-200 bg-violet-50 hover:border-violet-300 dark:border-violet-900/60 dark:bg-violet-950/30', iconBox: 'bg-violet-500 shadow-violet-500/30', line: 'border-violet-200/80 dark:border-violet-900/60' },
    ];
    const quickActions = [
        { label: t('Add Employee'), icon: UserPlus, route: 'hrm.employees.create' }, { label: t('Attendance'), icon: Clock, route: 'hrm.attendances.index' },
        { label: t('Leave Requests'), icon: Calendar, route: 'hrm.leave-applications.index' }, { label: t('Payroll'), icon: CreditCard, route: 'hrm.payrolls.index' },
        { label: t('Promotions'), icon: TrendingUp, route: 'hrm.promotions.index' }, { label: t('Holidays'), icon: CalendarDays, route: 'hrm.holidays.index' },
    ];

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('HRM Dashboard') }]} pageTitle={t('HRM Dashboard')}>
            <Head title={t('HRM Dashboard')} />
            <div className="space-y-5 [&_[data-slot=card]]:rounded-2xl [&_[data-slot=card]]:border-border/60 [&_[data-slot=card]]:shadow-[0_6px_24px_rgba(15,23,42,0.05)] dark:[&_[data-slot=card]]:shadow-none">
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {cards.map((card) => { const Icon = card.icon; return <button key={card.label} type="button" onClick={() => go(card.route)} className={`animate-fade-up rounded-2xl border p-4 text-start shadow-sm transition-all hover:-translate-y-0.5 hover:shadow-md ${card.card}`}><span className={`flex h-9 w-9 items-center justify-center rounded-xl text-white shadow-md ${card.iconBox}`}><Icon className="h-4 w-4" /></span><p className="mb-3 mt-3 truncate text-base font-bold"><span className="tabular-nums">{card.value}</span> {card.label}</p><div className={`flex items-center justify-between gap-2 border-t pt-2.5 text-[11px] text-muted-foreground ${card.line}`}><span>{card.footLabel}</span><strong className="text-foreground">{card.footValue}</strong></div></button>; })}
                </div>

                <Card><CardContent className="grid grid-cols-2 p-0 sm:grid-cols-4 [&>:nth-child(even)]:border-s [&>:nth-child(n+3)]:border-t sm:[&>:nth-child(n+3)]:border-t-0 sm:[&>:not(:first-child)]:border-s">
                    {[{ label: t('Branches'), value: stats.total_branches, icon: Building, route: 'hrm.branches.index' }, { label: t('Departments'), value: stats.total_departments, icon: Briefcase, route: 'hrm.departments.index' }, { label: t('Promotions This Month'), value: stats.total_promotions, icon: TrendingUp, route: 'hrm.promotions.index' }, { label: t('Terminations This Month'), value: stats.terminations, icon: TrendingDown, route: 'hrm.terminations.index' }].map((item) => { const Icon = item.icon; return <button key={item.label} type="button" onClick={() => go(item.route)} className="flex items-center gap-3 p-4 text-start transition hover:bg-muted/40"><span className="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-muted"><Icon className="h-4 w-4" /></span><span className="min-w-0"><strong className="block text-xl tabular-nums">{item.value}</strong><small className="block truncate text-xs text-muted-foreground">{item.label}</small></span></button>; })}
                </CardContent></Card>

                <div className="grid grid-cols-1 gap-5 xl:grid-cols-12">
                    <Card className="xl:col-span-5"><CardHeader><CardTitle className="flex items-center gap-2 text-lg"><Building className="h-5 w-5" />{t('Department Distribution')}</CardTitle></CardHeader><CardContent className="max-h-[330px] space-y-4 overflow-y-auto">
                        {stats.department_distribution.length ? stats.department_distribution.map((dept, index) => <div key={`${dept.name}-${index}`}><div className="mb-1.5 flex justify-between gap-3 text-sm"><span className="truncate font-medium">{dept.name}</span><strong>{dept.value}</strong></div><div className="h-2 overflow-hidden rounded-full bg-muted"><div className="h-full rounded-full bg-primary transition-all duration-700" style={{ width: `${dept.value / maxDepartment * 100}%`, opacity: Math.max(.45, 1 - index * .08) }} /></div></div>) : <Empty icon={Briefcase} text={t('No departments found')} />}
                    </CardContent></Card>
                    <Card className="xl:col-span-3"><CardHeader><CardTitle className="text-lg">{t('Quick Actions')}</CardTitle></CardHeader><CardContent className="grid grid-cols-2 gap-2">
                        {quickActions.map((action) => { const Icon = action.icon; return <button key={action.label} type="button" onClick={() => go(action.route)} className="group flex min-h-24 flex-col items-center justify-center gap-2 rounded-xl border p-3 text-center transition hover:-translate-y-0.5 hover:border-primary/40 hover:bg-muted/40"><span className="grid h-9 w-9 place-items-center rounded-xl bg-primary/10 text-primary"><Icon className="h-4 w-4" /></span><span className="text-xs font-semibold leading-tight">{action.label}</span></button>; })}
                    </CardContent></Card>
                    <Card className="xl:col-span-4"><CardHeader><CardTitle className="flex items-center justify-between text-lg"><span>{t('Attendance Overview')}</span><UserCheck className="h-5 w-5 text-emerald-500" /></CardTitle></CardHeader><CardContent className="space-y-4">
                        <AttendanceBar label={t('Present')} value={stats.present_today} total={stats.total_employees} color="bg-emerald-500" />
                        <AttendanceBar label={t('Absent')} value={stats.absent_today} total={stats.total_employees} color="bg-rose-500" />
                        <AttendanceBar label={t('On Leave')} value={stats.on_leave} total={stats.total_employees} color="bg-violet-500" />
                        <div className="grid grid-cols-2 gap-3 pt-2"><div className="rounded-xl border bg-muted/20 p-3"><p className="text-xs text-muted-foreground">{t('Missing Attendance')}</p><strong className="mt-1 block text-xl">{stats.employees_without_attendance.length}</strong></div><div className="rounded-xl border bg-muted/20 p-3"><p className="text-xs text-muted-foreground">{t('Pending Leaves')}</p><strong className="mt-1 block text-xl">{stats.pending_leaves}</strong></div></div>
                    </CardContent></Card>
                </div>

                <Card><CardHeader><CardTitle className="text-lg">{t('Workforce Insights')}</CardTitle></CardHeader><CardContent className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-7">
                    {[
                        { label: t('Awards This Month'), value: stats.workforce_insights.awards_this_month, icon: AwardIcon },
                        { label: t('Warnings This Month'), value: stats.workforce_insights.warnings_this_month, icon: MessageSquareWarning },
                        { label: t('Open Complaints'), value: stats.workforce_insights.open_complaints, icon: FileText },
                        { label: t('Pending Resignations'), value: stats.workforce_insights.pending_resignations, icon: UserMinus },
                        { label: t('Active Loans'), value: stats.workforce_insights.active_loans, icon: HandCoins },
                        { label: t('Loan Amount'), value: formatCurrency(stats.workforce_insights.active_loan_amount), icon: Banknote },
                        { label: t('Work Shifts'), value: stats.workforce_insights.total_shifts, icon: Clock },
                    ].map((item) => { const Icon = item.icon; return <div key={item.label} className="rounded-xl border bg-muted/15 p-3 transition hover:bg-muted/35"><span className="grid h-8 w-8 place-items-center rounded-lg bg-primary/10 text-primary"><Icon className="h-4 w-4" /></span><strong className="mt-3 block truncate text-lg tabular-nums">{item.value}</strong><p className="mt-0.5 text-xs text-muted-foreground">{item.label}</p></div>; })}
                </CardContent></Card>

                <div className="grid grid-cols-1 gap-5 xl:grid-cols-3">
                    <Card><CardHeader><CardTitle className="flex items-center gap-2 text-lg"><Banknote className="h-5 w-5" />{t('Latest Payroll')}</CardTitle></CardHeader><CardContent>{stats.latest_payroll ? <div className="space-y-3"><div className="rounded-xl bg-primary/5 p-4"><div className="flex items-center justify-between gap-3"><div><p className="font-semibold">{stats.latest_payroll.title}</p><p className="text-xs text-muted-foreground">{stats.latest_payroll.pay_date ? formatDate(stats.latest_payroll.pay_date) : '-'}</p></div><span className={`rounded-full px-2 py-1 text-[10px] font-semibold ${stats.latest_payroll.payment_status === 'paid' ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300' : 'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300'}`}>{t(stats.latest_payroll.payment_status)}</span></div></div><Summary label={t('Gross Pay')} value={formatCurrency(stats.latest_payroll.gross_pay || 0)} /><Summary label={t('Deductions')} value={formatCurrency(stats.latest_payroll.deductions || 0)} /><Summary label={t('Net Pay')} value={formatCurrency(stats.latest_payroll.net_pay || 0)} strong /><Summary label={t('Employees')} value={stats.latest_payroll.employee_count || 0} /></div> : <Empty icon={Banknote} text={t('No payroll processed yet')} />}</CardContent></Card>
                    <Card><CardHeader><CardTitle className="flex items-center gap-2 text-lg"><UserPlus className="h-5 w-5" />{t('Recent Employees')}</CardTitle></CardHeader><CardContent className="divide-y p-0">{stats.recent_employees.length ? stats.recent_employees.map((employee) => <PersonRow key={employee.employee_id} name={employee.name} avatar={employee.avatar} detail={`${employee.designation} · ${employee.department}`} value={formatDate(employee.joining_date)} />) : <Empty icon={Users} text={t('No employees found')} />}</CardContent></Card>
                    <Card><CardHeader><CardTitle className="flex items-center gap-2 text-lg"><Cake className="h-5 w-5" />{t('Birthdays This Month')}</CardTitle></CardHeader><CardContent className="divide-y p-0">{stats.upcoming_birthdays.length ? stats.upcoming_birthdays.map((employee, index) => <PersonRow key={`${employee.name}-${index}`} name={employee.name} avatar={employee.avatar} detail={t('Upcoming birthday')} value={formatDate(employee.date)} />) : <Empty icon={Cake} text={t('No birthdays this month')} />}</CardContent></Card>
                </div>

                <div className="grid grid-cols-1 gap-5 xl:grid-cols-2">
                    <EmployeeList title={t('Employees on Leave Today')} icon={Calendar} rows={stats.employees_on_leave_today.map((employee) => ({ name: employee.name, avatar: employee.profile, detail: employee.leave_type, value: `${employee.days} ${t('days')}` }))} empty={t('No employees on leave today')} />
                    <EmployeeList title={t('Missing Attendance Today')} icon={UserX} rows={stats.employees_without_attendance.map((employee) => ({ name: employee.name, avatar: employee.profile, detail: employee.department, value: employee.employee_id || '' }))} empty={t('All employees marked attendance')} />
                </div>

                <div className="grid grid-cols-1 gap-5 xl:grid-cols-12">
                    <Card className="xl:col-span-8"><CardHeader><CardTitle className="flex items-center gap-2 text-lg"><CalendarDays className="h-5 w-5" />{t('Events & Holidays Calendar')}</CardTitle></CardHeader><CardContent><CalendarView events={stats.calendar_events} /></CardContent></Card>
                    <div className="flex min-h-0 flex-col gap-5 xl:col-span-4 xl:h-0 xl:min-h-full">
                        <Card className="flex min-h-0 flex-col overflow-hidden xl:flex-1"><CardHeader className="shrink-0"><CardTitle className="text-lg">{t('Recent Leave Applications')}</CardTitle></CardHeader><CardContent className="max-h-80 min-h-0 divide-y overflow-y-auto overscroll-contain p-0 xl:max-h-none xl:flex-1">{stats.recent_leave_applications.length ? stats.recent_leave_applications.map((leave) => <div key={leave.id} className="px-6 py-3"><div className="flex items-center justify-between gap-2"><p className="truncate text-sm font-semibold">{leave.employee_name}</p><span className={`rounded-full px-2 py-1 text-[10px] font-semibold ${badge[leave.status] || 'bg-muted text-muted-foreground'}`}>{t(leave.status)}</span></div><p className="mt-1 text-xs text-muted-foreground">{leave.leave_type} · {formatDate(leave.start_date)} · {leave.total_days} {t('days')}</p></div>) : <Empty icon={Calendar} text={t('No recent leave applications')} />}</CardContent></Card>
                        <Card className="flex min-h-0 flex-col overflow-hidden xl:flex-1"><CardHeader className="shrink-0"><CardTitle className="text-lg">{t('Announcements')}</CardTitle></CardHeader><CardContent className="max-h-80 min-h-0 divide-y overflow-y-auto overscroll-contain p-0 xl:max-h-none xl:flex-1">{stats.recent_announcements.length ? stats.recent_announcements.slice(0, 5).map((announcement) => <div key={announcement.id} className="flex gap-3 px-6 py-3"><span className="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><FileText className="h-4 w-4" /></span><div className="min-w-0"><p className="truncate text-sm font-semibold">{announcement.title}</p><p className="line-clamp-2 text-xs text-muted-foreground">{announcement.description}</p><p className="mt-1 text-[10px] text-muted-foreground">{formatDate(announcement.created_at)}</p></div></div>) : <Empty icon={FileText} text={t('No active announcements')} />}</CardContent></Card>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}

function AttendanceBar({ label, value, total, color }: { label: string; value: number; total: number; color: string }) {
    const percentage = total ? Math.min(100, value / total * 100) : 0;
    return <div><div className="mb-1.5 flex justify-between text-sm"><span className="text-muted-foreground">{label}</span><strong>{value} <small className="font-normal text-muted-foreground">({percentage.toFixed(1)}%)</small></strong></div><div className="h-2 overflow-hidden rounded-full bg-muted"><div className={`h-full rounded-full ${color}`} style={{ width: `${percentage}%` }} /></div></div>;
}

function EmployeeList({ title, icon: Icon, rows, empty }: { title: string; icon: typeof Calendar; rows: Array<{ name: string; avatar?: string; detail: string; value: string }>; empty: string }) {
    return <Card><CardHeader><CardTitle className="flex items-center gap-2 text-lg"><Icon className="h-5 w-5" />{title}<span className="ms-auto rounded-full bg-muted px-2 py-0.5 text-xs">{rows.length}</span></CardTitle></CardHeader><CardContent className="max-h-80 divide-y overflow-y-auto p-0">{rows.length ? rows.map((row, index) => <div key={`${row.name}-${index}`} className="flex items-center gap-3 px-6 py-3"><Avatar className="h-9 w-9 border"><AvatarImage src={getImagePath(row.avatar || 'avatar.png')} alt={row.name} /><AvatarFallback className="bg-primary/10 text-xs font-semibold text-primary">{row.name.charAt(0).toUpperCase()}</AvatarFallback></Avatar><div className="min-w-0 flex-1"><p className="truncate text-sm font-semibold">{row.name}</p><p className="truncate text-xs text-muted-foreground">{row.detail}</p></div><span className="text-xs font-medium text-muted-foreground">{row.value}</span></div>) : <Empty icon={Icon} text={empty} />}</CardContent></Card>;
}

function Empty({ icon: Icon, text }: { icon: typeof Calendar; text: string }) {
    return <div className="grid min-h-32 place-items-center p-6 text-center text-muted-foreground"><div><Icon className="mx-auto mb-2 h-8 w-8 opacity-40" /><p className="text-sm">{text}</p></div></div>;
}

function Summary({ label, value, strong = false }: { label: string; value: React.ReactNode; strong?: boolean }) {
    return <div className="flex items-center justify-between border-b pb-2 text-sm last:border-0 last:pb-0"><span className="text-muted-foreground">{label}</span><span className={strong ? 'font-bold text-emerald-600' : 'font-semibold'}>{value}</span></div>;
}

function PersonRow({ name, avatar, detail, value }: { name: string; avatar?: string; detail: string; value: string }) {
    return <div className="flex items-center gap-3 px-6 py-3"><Avatar className="h-9 w-9 border"><AvatarImage src={getImagePath(avatar || 'avatar.png')} alt={name} /><AvatarFallback className="bg-primary/10 text-xs font-semibold text-primary">{name.charAt(0).toUpperCase()}</AvatarFallback></Avatar><div className="min-w-0 flex-1"><p className="truncate text-sm font-semibold">{name}</p><p className="truncate text-xs text-muted-foreground">{detail}</p></div><span className="shrink-0 text-xs text-muted-foreground">{value}</span></div>;
}
