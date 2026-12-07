import { useState, useMemo, useCallback } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Dialog } from '@/components/ui/dialog';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import ScheduleTimeline from '../../components/ScheduleGantt';
import View from '../Schedules/View';
import CallbackView from '../AppointmentCallbacks/View';
import { CalendarDays, Clock, PhoneCall, ChevronLeft, ChevronRight, CheckCircle } from 'lucide-react';
import { CalendarEvent, CalendarPageProps } from './types';
import { SCHEDULE_STATUS_HEX } from '../../components/scheduleStatus';

function isoDate(d: Date): string {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

// ─── Month Calendar ────────────────────────────────────────────────────────────

interface MonthCalendarProps {
    selDate: string;
    dotMap: Record<string, { count: number; status: string }>;
    onSelect: (date: string) => void;
}

function MonthCalendar({ selDate, dotMap, onSelect }: MonthCalendarProps) {
    const { t } = useTranslation();
    const today = useMemo(() => isoDate(new Date()), []);

    const [viewYear, setViewYear] = useState(() => Number(selDate.split('-')[0]));
    const [viewMonth, setViewMonth] = useState(() => Number(selDate.split('-')[1]) - 1);

    const shiftMonth = useCallback((dir: number) => {
        setViewMonth(m => {
            const nm = m + dir;
            if (nm < 0) { setViewYear(y => y - 1); return 11; }
            if (nm > 11) { setViewYear(y => y + 1); return 0; }
            return nm;
        });
    }, []);

    const goToday = useCallback(() => {
        const n = new Date();
        setViewYear(n.getFullYear());
        setViewMonth(n.getMonth());
        onSelect(today);
    }, [today, onSelect]);

    const { cells } = useMemo(() => {
        const fd = new Date(viewYear, viewMonth, 1).getDay();
        const dim = new Date(viewYear, viewMonth + 1, 0).getDate();
        const c: (number | null)[] = [
            ...Array(fd).fill(null),
            ...Array.from({ length: dim }, (_, i) => i + 1),
        ];
        while (c.length % 7 !== 0) c.push(null);
        return { cells: c };
    }, [viewYear, viewMonth]);

    const DAY_LABELS = useMemo(() => [t('Sun'), t('Mon'), t('Tue'), t('Wed'), t('Thu'), t('Fri'), t('Sat')], [t]);
    const MONTH_NAMES = useMemo(() => [t('January'), t('February'), t('March'), t('April'), t('May'), t('June'), t('July'), t('August'), t('September'), t('October'), t('November'), t('December')], [t]);

    return (
        <div className="select-none">
            <div className="flex items-center justify-between px-1 mb-3">
                <Button variant="ghost" size="sm" className="h-7 w-7 p-0" onClick={() => shiftMonth(-1)}>
                    <ChevronLeft className="h-4 w-4 rtl:hidden" />
                    <ChevronRight className="h-4 w-4 ltr:hidden" />
                </Button>
                <div className="flex items-center gap-2">
                    <span className="text-sm font-semibold">{MONTH_NAMES[viewMonth]} {viewYear}</span>
                    <Button variant="ghost" size="sm" className="h-6 px-2 text-xs" onClick={goToday}>
                        {t('Today')}
                    </Button>
                </div>
                <Button variant="ghost" size="sm" className="h-7 w-7 p-0" onClick={() => shiftMonth(1)}>
                    <ChevronRight className="h-4 w-4 rtl:hidden" />
                    <ChevronLeft className="h-4 w-4 ltr:hidden" />
                </Button>
            </div>

            <div className="grid grid-cols-7 mb-1">
                {DAY_LABELS.map(d => (
                    <div key={d} className="text-center text-[10px] font-semibold text-muted-foreground uppercase tracking-wide py-1">
                        {d}
                    </div>
                ))}
            </div>

            <div className="grid grid-cols-7 gap-y-0.5">
                {cells.map((day, idx) => {
                    if (!day) return <div key={`e-${idx}`} />;
                    const dateStr = `${viewYear}-${String(viewMonth + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
                    const dot = dotMap[dateStr];
                    const isToday = dateStr === today;
                    const isSel = dateStr === selDate;

                    return (
                        <button
                            key={dateStr}
                            onClick={() => onSelect(dateStr)}
                            className={`relative flex flex-col items-center justify-start pt-1 pb-1.5 rounded-lg transition-colors min-h-[44px] ${isSel ? 'bg-primary text-primary-foreground' : isToday ? 'bg-primary/10 text-primary' : 'hover:bg-muted text-foreground'}`}
                        >
                            <span className={`text-xs font-semibold leading-none ${isSel ? 'text-primary-foreground' : isToday ? 'text-primary' : ''}`}>
                                {day}
                            </span>
                            {dot ? (
                                <span
                                    className="mt-1 inline-flex items-center justify-center h-4 min-w-[16px] px-1 rounded-full text-[9px] font-bold text-white"
                                    style={{ backgroundColor: isSel ? 'rgba(255,255,255,0.35)' : SCHEDULE_STATUS_HEX[dot.status] ?? '#6b7280' }}
                                >
                                    {dot.count}
                                </span>
                            ) : (
                                <span className="mt-1 h-4" />
                            )}
                        </button>
                    );
                })}
            </div>
        </div>
    );
}

// ─── Legend ────────────────────────────────────────────────────────────────────

function StatusLegend({ isCompany }: { isCompany: boolean }) {
    const { t } = useTranslation();
    const items = useMemo(() => [
        ...(!isCompany ? [] : [{ key: 'pending', label: t('Pending') }]),
        { key: 'approved', label: t('Approved') },
        { key: 'complete', label: t('Complete') },
        ...(!isCompany ? [] : [{ key: 'reject', label: t('Rejected') }]),
        { key: 'cancel', label: t('Cancel') },
    ], [t, isCompany]);

    return (
        <div className="mt-3 pt-3 border-t">
            <p className="text-[10px] font-semibold text-muted-foreground uppercase tracking-wide mb-2">{t('Badge Color')}</p>
            <div className="grid grid-cols-2 gap-x-2 gap-y-1.5">
                {items.map(({ key, label }) => (
                    <span key={key} className="flex items-center gap-1.5">
                        <span className="inline-block h-2 w-2 rounded-full shrink-0" style={{ backgroundColor: SCHEDULE_STATUS_HEX[key] }} />
                        <span className="text-[10px] text-muted-foreground">{label}</span>
                    </span>
                ))}
            </div>
        </div>
    );
}

// ─── Page ──────────────────────────────────────────────────────────────────────

export default function AppointmentCalendar() {
    const { t } = useTranslation();
    const { events, appointmentForms, users, workingHours, auth } = usePage<CalendarPageProps>().props;

    useFlashMessages();

    const { deleteState: scheduleDeleteState, openDeleteDialog: openScheduleDelete, closeDeleteDialog: closeScheduleDelete, confirmDelete: confirmScheduleDelete } = useDeleteHandler({
        routeName: 'appointment.schedules.destroy',
        defaultMessage: t('Are you sure you want to delete this schedule?'),
    });

    const { deleteState: callbackDeleteState, openDeleteDialog: openCallbackDelete, closeDeleteDialog: closeCallbackDelete, confirmDelete: confirmCallbackDelete } = useDeleteHandler({
        routeName: 'appointment.callbacks.destroy',
        defaultMessage: t('Are you sure you want to delete this callback?'),
    });

    const [selDate, setSelDate] = useState<string>(isoDate(new Date()));
    const [selSchedule, setSelSchedule] = useState<CalendarEvent | null>(null);
    const [selCallback, setSelCallback] = useState<CalendarEvent | null>(null);
    const [scheduleViewOpen, setScheduleViewOpen] = useState(false);
    const [callbackViewOpen, setCallbackViewOpen] = useState(false);
    const [showCalendar, setShowCalendar] = useState(false);

    const initAppointmentId = useMemo(() => new URLSearchParams(window.location.search).get('appointment_id') || 'all', []);
    const [filterAppointment, setFilterAppointment] = useState(initAppointmentId);
    const [filterType, setFilterType] = useState<'all' | 'schedule' | 'callback'>('all');

    const canViewSchedule = !!auth.user?.permissions?.includes('view-schedules');
    const canViewCallback = !!auth.user?.permissions?.includes('view-appointment-callbacks');
    const canDeleteSchedule = !!auth.user?.permissions?.includes('delete-schedules');
    const canDeleteCallback = !!auth.user?.permissions?.includes('delete-appointment-callbacks');

    const filteredEvents = useMemo(() => events.filter(e => {
        if (filterAppointment !== 'all' && e.appointment_id !== Number(filterAppointment)) return false;
        if (filterType !== 'all' && (e.type ?? 'schedule') !== filterType) return false;
        return true;
    }), [events, filterAppointment, filterType]);

    const { scheduleStats, callbackStats } = useMemo(() => {
        let sTot = 0, sPend = 0, sApproved = 0, sComplete = 0, cTot = 0, cPend = 0, cApproved = 0, cComplete = 0;
        for (const e of filteredEvents) {
            if (e.type === 'callback') {
                cTot++;
                if (e.status === 'pending') cPend++;
                if (e.status === 'approved') cApproved++;
                if (e.status === 'complete') cComplete++;
            } else {
                sTot++;
                if (e.status === 'pending') sPend++;
                if (e.status === 'approved') sApproved++;
                if (e.status === 'complete') sComplete++;
            }
        }
        return {
            scheduleStats: { total: sTot, pending: sPend, approved: sApproved, complete: sComplete },
            callbackStats: { total: cTot, pending: cPend, approved: cApproved, complete: cComplete },
        };
    }, [filteredEvents]);

    const dotMap = useMemo(() => {
        const priority: Record<string, number> = { pending: 5, reject: 4, approved: 3, complete: 2, cancel: 1 };
        const map: Record<string, { count: number; status: string }> = {};
        for (const e of filteredEvents) {
            const d = e.date.split('T')[0];
            if (!map[d]) map[d] = { count: 0, status: e.status };
            map[d].count++;
            if ((priority[e.status] ?? 0) > (priority[map[d].status] ?? 0)) map[d].status = e.status;
        }
        return map;
    }, [filteredEvents]);

    const openView = useCallback((s: CalendarEvent) => {
        if (s.type === 'callback') { setSelCallback(s); setCallbackViewOpen(true); }
        else { setSelSchedule(s); setScheduleViewOpen(true); }
    }, []);

    const handleAppointmentFilter = useCallback((v: string) => {
        setFilterAppointment(v);
        router.get(route('appointment.calendar.index'), v !== 'all' ? { appointment_id: v } : {}, { preserveState: true, replace: true });
    }, []);

    const clearFilters = useCallback(() => {
        setFilterAppointment('all');
        setFilterType('all');
        router.get(route('appointment.calendar.index'), {}, { preserveState: true, replace: true });
    }, []);

    const isCompany = auth.user?.type === 'company';

    const stats = useMemo(() => isCompany ? [
        { label: t('Schedules'), value: scheduleStats.total, icon: CalendarDays, color: 'text-blue-600 dark:text-blue-400', bg: 'bg-blue-50 dark:bg-blue-950/40' },
        { label: t('Schedule Pending'), value: scheduleStats.pending, icon: Clock, color: 'text-yellow-600 dark:text-yellow-400', bg: 'bg-yellow-50 dark:bg-yellow-950/40' },
        { label: t('Callbacks'), value: callbackStats.total, icon: PhoneCall, color: 'text-purple-600 dark:text-purple-400', bg: 'bg-purple-50 dark:bg-purple-950/40' },
        { label: t('Callback Pending'), value: callbackStats.pending, icon: Clock, color: 'text-orange-600 dark:text-orange-400', bg: 'bg-orange-50 dark:bg-orange-950/40' },
    ] : [
        { label: t('Schedule Approved'), value: scheduleStats.approved, icon: CheckCircle, color: 'text-green-600 dark:text-green-400', bg: 'bg-green-50 dark:bg-green-950/40' },
        { label: t('Schedule Complete'), value: scheduleStats.complete, icon: CheckCircle, color: 'text-blue-600 dark:text-blue-400', bg: 'bg-blue-50 dark:bg-blue-950/40' },
        { label: t('Callback Approved'), value: callbackStats.approved, icon: CheckCircle, color: 'text-green-600 dark:text-green-400', bg: 'bg-green-50 dark:bg-green-950/40' },
        { label: t('Callback Complete'), value: callbackStats.complete, icon: CheckCircle, color: 'text-blue-600 dark:text-blue-400', bg: 'bg-blue-50 dark:bg-blue-950/40' },
    ], [t, scheduleStats, callbackStats, isCompany]);

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Appointment'), url: route('appointment.index') },
                { label: t('Calendar') },
            ]}
            pageTitle={t('Appointment Calendar')}
        >
            <Head title={t('Calendar')} />

            {/* Filters */}
            <Card className="shadow-sm mb-3">
                <CardContent className="p-3 sm:p-4">
                    <div className="flex flex-wrap items-center gap-2 sm:gap-3">
                        <div className="flex items-center gap-2 min-w-0">
                            <label className="text-sm font-medium text-muted-foreground shrink-0">{t('Appointment')}:</label>
                            <Select
                                value={filterAppointment}
                                onValueChange={handleAppointmentFilter}
                            >
                                <SelectTrigger className="h-9 text-sm w-[150px] sm:w-[180px]">
                                    <SelectValue placeholder={t('All Appointments')} />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('All Appointments')}</SelectItem>
                                    {appointmentForms.map(a => (
                                        <SelectItem key={a.id} value={String(a.id)}>{a.appointment_name}</SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="flex items-center gap-2">
                            <label className="text-sm font-medium text-muted-foreground shrink-0">{t('Type')}:</label>
                            <Select value={filterType} onValueChange={(v) => setFilterType(v as 'all' | 'schedule' | 'callback')}>
                                <SelectTrigger className="h-9 text-sm w-[130px] sm:w-[150px]">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">{t('All')}</SelectItem>
                                    <SelectItem value="schedule">{t('Schedules')}</SelectItem>
                                    <SelectItem value="callback">{t('Callbacks')}</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        {(filterAppointment !== 'all' || filterType !== 'all') && (
                            <Button
                                variant="outline"
                                size="sm"
                                className="h-9 text-sm"
                                onClick={clearFilters}
                            >
                                {t('Clear')}
                            </Button>
                        )}
                    </div>
                </CardContent>
            </Card>

            {/* Stats */}
            <div className={'grid gap-2 sm:gap-3 mb-3 grid-cols-2 md:grid-cols-4'}>
                {stats.map(({ label, value, icon: Icon, color, bg }) => (
                    <Card key={label} className="shadow-sm">
                        <CardContent className="p-3 sm:p-4 flex items-center gap-2 sm:gap-3">
                            <div className={`h-9 w-9 sm:h-10 sm:w-10 shrink-0 flex items-center justify-center rounded-lg ${bg}`}>
                                <Icon className={`h-4 w-4 sm:h-5 sm:w-5 ${color}`} />
                            </div>
                            <div className="min-w-0">
                                <p className="text-xl sm:text-2xl font-bold leading-none">{value}</p>
                                <p className="text-[11px] sm:text-xs text-muted-foreground mt-0.5 truncate">{label}</p>
                            </div>
                        </CardContent>
                    </Card>
                ))}
            </div>

            <div className="lg:hidden mb-2">
                <Button variant="outline" size="sm" className="w-full" onClick={() => setShowCalendar(v => !v)}>
                    <CalendarDays className="h-4 w-4 me-2" />
                    {showCalendar ? t('Hide Calendar') : t('Show Calendar')}
                </Button>
            </div>

            {/* Main layout */}
            <div className="flex flex-col lg:flex-row gap-3 items-start">

                {/* Calendar sidebar — hidden on mobile unless toggled */}
                <div className={`w-full lg:w-64 lg:shrink-0 ${showCalendar ? 'block' : 'hidden lg:block'}`}>
                    <Card className="shadow-sm">
                        <CardHeader className="px-4 py-3 border-b">
                            <CardTitle className="text-sm font-semibold">{t('Calendar')}</CardTitle>
                        </CardHeader>
                        <CardContent className="p-3">
                            <MonthCalendar
                                selDate={selDate}
                                dotMap={dotMap}
                                onSelect={setSelDate}
                            />

                            <StatusLegend isCompany={isCompany} />
                        </CardContent>
                    </Card>
                </div>

                {/* Timeline */}
                <div className="flex-1 min-w-0 w-full" style={{ height: 560 }}>
                    <ScheduleTimeline
                        schedules={filteredEvents}
                        appointmentForms={appointmentForms}
                        workingHours={workingHours}
                        selDate={selDate}
                        onDateChange={setSelDate}
                        canViewSchedule={canViewSchedule}
                        canViewCallback={canViewCallback}
                        canDeleteSchedule={canDeleteSchedule}
                        canDeleteCallback={canDeleteCallback}
                        onView={openView}
                        onDelete={(item) => {
                            item.type === 'callback' ? openCallbackDelete(item.id) : openScheduleDelete(item.id);
                        }}
                    />
                </div>
            </div>

            <Dialog open={scheduleViewOpen} onOpenChange={setScheduleViewOpen}>
                {selSchedule && (
                    <View
                        schedule={selSchedule}
                        users={users}
                        auth={auth}
                        onClose={() => setScheduleViewOpen(false)}
                    />
                )}
            </Dialog>

            <Dialog open={callbackViewOpen} onOpenChange={setCallbackViewOpen}>
                {selCallback && (
                    <CallbackView
                        callback={{
                            id: selCallback.id,
                            unique_code: selCallback.unique_id,
                            reason: selCallback.reason ?? '',
                            cancel_description: selCallback.cancel_description,
                            date: selCallback.date,
                            start_time: selCallback.start_time,
                            end_time: selCallback.end_time,
                            status: selCallback.status,
                            schedule: { name: selCallback.name, email: selCallback.email, phone: selCallback.phone, user_id: selCallback.schedule_user_id },
                            appointment: selCallback.appointment,
                            user: selCallback.user,
                        }}
                        users={users}
                        auth={auth}
                        onClose={() => setCallbackViewOpen(false)}
                    />
                )}
            </Dialog>

            <ConfirmationDialog
                open={scheduleDeleteState.isOpen}
                onOpenChange={closeScheduleDelete}
                title={t('Delete Schedule')}
                message={scheduleDeleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmScheduleDelete}
                variant="destructive"
            />

            <ConfirmationDialog
                open={callbackDeleteState.isOpen}
                onOpenChange={closeCallbackDelete}
                title={t('Delete Callback')}
                message={callbackDeleteState.message}
                confirmText={t('Delete')}
                onConfirm={confirmCallbackDelete}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
