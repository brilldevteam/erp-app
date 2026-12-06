import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import CalendarView from '@/components/calendar-view';
import { formatDate, formatTime } from '@/utils/helpers';
import { AlertCircle, Award, Calendar, CalendarDays, Clock, FileText, MessageSquare, Play, Shield, Square, XCircle } from 'lucide-react';

interface EmployeeDashboardProps {
    message: string;
    stats: {
        my_attendance: number; total_approved_leave_year: number; total_approved_leave_month: number; pending_requests: number; total_absent_days: number; total_awards: number; total_warnings: number; total_complaints: number;
        calendar_events: Array<{ id: number; title: string; startDate: string; endDate: string; time: string; description: string; type: string; color: string }>;
        recent_announcements: Array<{ id: number; title: string; description: string; created_at: string }>;
        recent_leave_applications: Array<{ id: number; leave_type: string; start_date: string; end_date: string; total_days: number; status: string; created_at: string }>;
        recent_awards: Array<{ id: number; award_type: string; award_date: string; created_at: string }>;
        recent_warnings: Array<{ id: number; warning_type: string; warning_date: string; created_at: string }>;
        attendance_data: { is_clocked_in: boolean; clock_in_time?: string | null; clock_out_time?: string | null; total_working_hours?: string | null; can_clock: boolean; shift_start_time?: string | null; shift_end_time?: string | null; is_on_leave: boolean; is_holiday: boolean; is_non_working_day: boolean };
        recent_attendance: Array<{ date: string; clock_in?: string | null; clock_out?: string | null; status: string; total_hour?: string | null }>;
    };
}

const statusBadge: Record<string, string> = {
    approved: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300', present: 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300',
    pending: 'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300', 'half day': 'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300',
    rejected: 'bg-rose-50 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300', absent: 'bg-rose-50 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300',
};

export default function EmployeeDashboard({ stats }: EmployeeDashboardProps) {
    const { t } = useTranslation();
    const { auth } = usePage<any>().props;
    useFlashMessages();
    const [isClockedIn, setIsClockedIn] = useState(stats.attendance_data?.is_clocked_in || false);
    const [clockInTime, setClockInTime] = useState(stats.attendance_data?.clock_in_time || '');
    const [clockOutTime, setClockOutTime] = useState(stats.attendance_data?.clock_out_time || '');
    const [totalWorkingHours, setTotalWorkingHours] = useState(stats.attendance_data?.total_working_hours || '');

    useEffect(() => {
        setIsClockedIn(stats.attendance_data?.is_clocked_in || false);
        setClockInTime(stats.attendance_data?.clock_in_time || '');
        setClockOutTime(stats.attendance_data?.clock_out_time || '');
        setTotalWorkingHours(stats.attendance_data?.total_working_hours || '');
    }, [stats.attendance_data]);

    const handleClockAction = () => {
        router.post(isClockedIn ? route('hrm.attendances.clock-out') : route('hrm.attendances.clock-in'), {}, {
            onSuccess: () => fetch(route('hrm.attendances.clock-status')).then((response) => response.json()).then((data) => {
                setIsClockedIn(data.is_clocked_in); setClockInTime(data.clock_in_time || ''); setClockOutTime(data.clock_out_time || ''); setTotalWorkingHours(data.total_working_hours || '');
            }),
        });
    };

    const cards = [
        { label: t('Attendance'), value: stats.my_attendance, icon: Clock, footLabel: t('This Month'), footValue: t('Days'), route: 'hrm.attendances.index', card: 'border-sky-200 bg-sky-50 hover:border-sky-300 dark:border-sky-900/60 dark:bg-sky-950/30', iconBox: 'bg-sky-500 shadow-sky-500/30', line: 'border-sky-200/80 dark:border-sky-900/60' },
        { label: t('Approved Leave'), value: stats.total_approved_leave_month, icon: Calendar, footLabel: t('Year Total'), footValue: stats.total_approved_leave_year, route: 'hrm.leave-applications.index', card: 'border-emerald-200 bg-emerald-50 hover:border-emerald-300 dark:border-emerald-900/60 dark:bg-emerald-950/30', iconBox: 'bg-emerald-500 shadow-emerald-500/30', line: 'border-emerald-200/80 dark:border-emerald-900/60' },
        { label: t('Pending Requests'), value: stats.pending_requests, icon: AlertCircle, footLabel: t('Absent Days'), footValue: stats.total_absent_days, route: 'hrm.leave-applications.index', card: 'border-amber-200 bg-amber-50 hover:border-amber-300 dark:border-amber-900/60 dark:bg-amber-950/30', iconBox: 'bg-amber-500 shadow-amber-500/30', line: 'border-amber-200/80 dark:border-amber-900/60' },
        { label: t('Awards'), value: stats.total_awards, icon: Award, footLabel: t('This Month'), footValue: stats.total_awards, route: 'hrm.awards.index', card: 'border-violet-200 bg-violet-50 hover:border-violet-300 dark:border-violet-900/60 dark:bg-violet-950/30', iconBox: 'bg-violet-500 shadow-violet-500/30', line: 'border-violet-200/80 dark:border-violet-900/60' },
    ];
    const canUseClock = (isClockedIn && auth.user?.permissions?.includes('clock-out')) || (!isClockedIn && auth.user?.permissions?.includes('clock-in'));
    const clockRestriction = stats.attendance_data?.is_on_leave ? t('You are on approved leave today') : stats.attendance_data?.is_holiday ? t('Today is a holiday') : stats.attendance_data?.is_non_working_day ? t('Today is not a working day') : '';

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('Employee Dashboard') }]} pageTitle={t('Employee Dashboard')}>
            <Head title={t('Employee Dashboard')} />
            <div className="space-y-5 [&_[data-slot=card]]:rounded-2xl [&_[data-slot=card]]:border-border/60 [&_[data-slot=card]]:shadow-[0_6px_24px_rgba(15,23,42,0.05)] dark:[&_[data-slot=card]]:shadow-none">
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {cards.map((card) => { const Icon = card.icon; return <button key={card.label} type="button" onClick={() => router.visit(route(card.route))} className={`animate-fade-up rounded-2xl border p-4 text-start shadow-sm transition-all hover:-translate-y-0.5 hover:shadow-md ${card.card}`}><span className={`flex h-9 w-9 items-center justify-center rounded-xl text-white shadow-md ${card.iconBox}`}><Icon className="h-4 w-4" /></span><p className="mb-3 mt-3 truncate text-base font-bold"><span className="tabular-nums">{card.value}</span> {card.label}</p><div className={`flex items-center justify-between border-t pt-2.5 text-[11px] text-muted-foreground ${card.line}`}><span>{card.footLabel}</span><strong className="text-foreground">{card.footValue}</strong></div></button>; })}
                </div>

                <Card><CardContent className="grid grid-cols-2 p-0 sm:grid-cols-4 [&>:nth-child(even)]:border-s [&>:nth-child(n+3)]:border-t sm:[&>:nth-child(n+3)]:border-t-0 sm:[&>:not(:first-child)]:border-s">
                    {[{ label: t('Warnings This Year'), value: stats.total_warnings, icon: Shield }, { label: t('Complaints This Year'), value: stats.total_complaints, icon: MessageSquare }, { label: t('Absent This Month'), value: stats.total_absent_days, icon: XCircle }, { label: t('Leave This Year'), value: stats.total_approved_leave_year, icon: CalendarDays }].map((item) => { const Icon = item.icon; return <div key={item.label} className="flex items-center gap-3 p-4"><span className="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-muted"><Icon className="h-4 w-4" /></span><span><strong className="block text-xl tabular-nums">{item.value}</strong><small className="block text-xs text-muted-foreground">{item.label}</small></span></div>; })}
                </CardContent></Card>

                <div className="grid grid-cols-1 gap-5 xl:grid-cols-12">
                    <Card className="xl:col-span-5"><CardHeader><CardTitle className="flex items-center gap-2 text-lg"><Clock className="h-5 w-5" />{t("Today's Attendance")}</CardTitle></CardHeader><CardContent>
                        <div className="flex items-start gap-4"><span className={`grid h-14 w-14 shrink-0 place-items-center rounded-2xl ${isClockedIn ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300' : 'bg-muted text-muted-foreground'}`}><Clock className="h-6 w-6" /></span><div className="min-w-0 flex-1"><p className="text-xl font-bold">{clockOutTime ? t('Shift Completed') : isClockedIn ? t('Clocked In') : t('Not Clocked In')}</p><p className="mt-1 text-sm text-muted-foreground">{clockRestriction || (isClockedIn ? `${t('Since')} ${formatTime(clockInTime)}` : t('Ready to start your day?'))}</p></div></div>
                        <div className="mt-5 grid grid-cols-3 gap-2"><TimeBox label={t('Clock In')} value={clockInTime ? formatTime(clockInTime) : '--:--'} /><TimeBox label={t('Clock Out')} value={clockOutTime ? formatTime(clockOutTime) : '--:--'} /><TimeBox label={t('Hours')} value={totalWorkingHours || '-'} /></div>
                        <div className="mt-4 flex items-center justify-between gap-3 border-t pt-4"><p className="text-xs text-muted-foreground">{t('Shift')}: {stats.attendance_data?.shift_start_time ? formatTime(stats.attendance_data.shift_start_time) : '--:--'} – {stats.attendance_data?.shift_end_time ? formatTime(stats.attendance_data.shift_end_time) : '--:--'}</p>{!clockOutTime && stats.attendance_data?.can_clock && canUseClock && <Button onClick={handleClockAction} variant={isClockedIn ? 'destructive' : 'default'}>{isClockedIn ? <Square className="me-2 h-4 w-4" /> : <Play className="me-2 h-4 w-4" />}{isClockedIn ? t('Clock Out') : t('Clock In')}</Button>}</div>
                    </CardContent></Card>

                    <Card className="xl:col-span-7"><CardHeader><CardTitle className="text-lg">{t('Recent Attendance')}</CardTitle></CardHeader><CardContent className="overflow-x-auto p-0"><table className="w-full min-w-[560px] text-left text-sm"><thead className="border-y bg-muted/35 text-xs text-muted-foreground"><tr><th className="px-6 py-3 font-medium">{t('Date')}</th><th className="px-4 py-3 font-medium">{t('Clock In')}</th><th className="px-4 py-3 font-medium">{t('Clock Out')}</th><th className="px-4 py-3 font-medium">{t('Working Hours')}</th><th className="px-4 py-3 font-medium">{t('Status')}</th></tr></thead><tbody className="divide-y">{stats.recent_attendance.length ? stats.recent_attendance.map((attendance, index) => <tr key={`${attendance.date}-${index}`} className="hover:bg-muted/30"><td className="px-6 py-3 font-medium">{formatDate(attendance.date)}</td><td className="px-4 py-3 text-muted-foreground">{attendance.clock_in ? formatTime(attendance.clock_in) : '-'}</td><td className="px-4 py-3 text-muted-foreground">{attendance.clock_out ? formatTime(attendance.clock_out) : '-'}</td><td className="px-4 py-3">{attendance.total_hour || '-'}</td><td className="px-4 py-3"><span className={`rounded-full px-2 py-1 text-[11px] font-semibold ${statusBadge[attendance.status] || 'bg-muted text-muted-foreground'}`}>{t(attendance.status || 'Unknown')}</span></td></tr>) : <tr><td colSpan={5}><Empty icon={Clock} text={t('No attendance records found')} /></td></tr>}</tbody></table></CardContent></Card>
                </div>

                <div className="grid grid-cols-1 gap-5 xl:grid-cols-3">
                    <ActivityCard title={t('My Leave Requests')} icon={Calendar}>{stats.recent_leave_applications.length ? stats.recent_leave_applications.slice(0, 6).map((leave) => <ActivityRow key={leave.id} title={leave.leave_type} detail={`${formatDate(leave.start_date)} – ${formatDate(leave.end_date)} · ${leave.total_days} ${t('days')}`} badgeText={t(leave.status)} badgeClass={statusBadge[leave.status]} />) : <Empty icon={Calendar} text={t('No leave applications found')} />}</ActivityCard>
                    <ActivityCard title={t('My Awards')} icon={Award}>{stats.recent_awards.length ? stats.recent_awards.slice(0, 6).map((award) => <ActivityRow key={award.id} title={award.award_type} detail={formatDate(award.award_date)} badgeText={t('Award')} badgeClass="bg-violet-50 text-violet-700 dark:bg-violet-950/50 dark:text-violet-300" />) : <Empty icon={Award} text={t('No awards found')} />}</ActivityCard>
                    <ActivityCard title={t('My Warnings')} icon={Shield}>{stats.recent_warnings.length ? stats.recent_warnings.slice(0, 6).map((warning) => <ActivityRow key={warning.id} title={warning.warning_type} detail={formatDate(warning.warning_date)} badgeText={t('Warning')} badgeClass="bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300" />) : <Empty icon={Shield} text={t('No warnings found')} />}</ActivityCard>
                </div>

                <div className="grid grid-cols-1 gap-5 xl:grid-cols-12"><Card className="xl:col-span-8"><CardHeader><CardTitle className="flex items-center gap-2 text-lg"><CalendarDays className="h-5 w-5" />{t('Company Calendar')}</CardTitle></CardHeader><CardContent><CalendarView events={stats.calendar_events || []} /></CardContent></Card><Card className="flex min-h-0 flex-col overflow-hidden xl:col-span-4 xl:h-0 xl:min-h-full"><CardHeader className="shrink-0"><CardTitle className="flex items-center gap-2 text-lg"><FileText className="h-5 w-5" />{t('Announcements')}</CardTitle></CardHeader><CardContent className="max-h-80 min-h-0 divide-y overflow-y-auto overscroll-contain p-0 xl:max-h-none xl:flex-1">{stats.recent_announcements.length ? stats.recent_announcements.map((announcement) => <div key={announcement.id} className="flex gap-3 px-6 py-3"><span className="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-primary/10 text-primary"><FileText className="h-4 w-4" /></span><div className="min-w-0"><p className="truncate text-sm font-semibold">{announcement.title}</p><p className="line-clamp-2 text-xs text-muted-foreground">{announcement.description}</p><p className="mt-1 text-[10px] text-muted-foreground">{formatDate(announcement.created_at)}</p></div></div>) : <Empty icon={FileText} text={t('No active announcements')} />}</CardContent></Card></div>
            </div>
        </AuthenticatedLayout>
    );
}

function TimeBox({ label, value }: { label: string; value: string }) { return <div className="rounded-xl border bg-muted/20 p-3 text-center"><p className="text-[11px] text-muted-foreground">{label}</p><p className="mt-1 truncate text-sm font-bold">{value}</p></div>; }
function ActivityCard({ title, icon: Icon, children }: { title: string; icon: typeof Calendar; children: React.ReactNode }) { return <Card><CardHeader><CardTitle className="flex items-center gap-2 text-lg"><Icon className="h-5 w-5" />{title}</CardTitle></CardHeader><CardContent className="max-h-80 divide-y overflow-y-auto p-0">{children}</CardContent></Card>; }
function ActivityRow({ title, detail, badgeText, badgeClass }: { title: string; detail: string; badgeText: string; badgeClass?: string }) { return <div className="flex items-center gap-3 px-6 py-3"><div className="min-w-0 flex-1"><p className="truncate text-sm font-semibold">{title}</p><p className="truncate text-xs text-muted-foreground">{detail}</p></div><span className={`rounded-full px-2 py-1 text-[10px] font-semibold ${badgeClass || 'bg-muted text-muted-foreground'}`}>{badgeText}</span></div>; }
function Empty({ icon: Icon, text }: { icon: typeof Clock; text: string }) { return <div className="grid min-h-32 place-items-center p-6 text-center text-muted-foreground"><div><Icon className="mx-auto mb-2 h-8 w-8 opacity-40" /><p className="text-sm">{text}</p></div></div>; }
