import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import { toast } from 'sonner';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { formatDate, formatTime } from '@/utils/helpers';
import { Calendar, CalendarDays, PhoneCall, Copy, Link, CalendarCheck, HelpCircle, ChevronLeft, ChevronRight, Clock } from 'lucide-react';
import { SCHEDULE_STATUS_HEX, SCHEDULE_STATUS_CONFIG } from '../../components/scheduleStatus';
import { DAY_MAP, parseWeekDays } from '../Appointments/types';
import { BarChart } from '@/components/charts';

interface AuthUser { slug?: string; permissions?: string[]; }

interface Stats {
    total_appointments: number;
    active_appointments: number;

    total_schedules: number;
    today_schedules: number;
    this_week_schedules: number;

    total_callbacks: number;
    today_callbacks: number;
    this_week_callbacks: number;

    total_questions: number;
    active_questions: number;
}

interface ActiveAppointment {
    id: number;
    encrypted_id: string;
    appointment_name: string;
    appointment_type: string;
    schedules_count: number;
    week_day: string[];
    duration: number;
}

interface RecentSchedule {
    id: number;
    unique_id: string;
    name: string;
    email: string;
    date: string;
    start_time: string;
    end_time: string;
    status: string;
    appointment: { appointment_name: string };
}

interface RecentCallback {
    id: number;
    unique_id: string;
    date: string;
    start_time: string;
    end_time: string;
    status: string;
    appointment: { appointment_name: string };
    schedule: { name: string };
}

interface ChartData {
    schedules: { complete: number; approved: number; pending: number; rejected: number; cancel: number };
    callbacks: { complete: number; approved: number; pending: number; rejected: number; cancel: number };
}

interface Props {
    stats: Stats;
    active_appointments: ActiveAppointment[];
    recent_schedules: RecentSchedule[];
    recent_callbacks: RecentCallback[];
    chart_data: ChartData;
}

function StatusPill({ status }: { status: string }) {
    const { t } = useTranslation();
    const cfg = SCHEDULE_STATUS_CONFIG[status] ?? SCHEDULE_STATUS_CONFIG.pending;
    return (
        <span className={`shrink-0 px-2 py-0.5 rounded-full text-[11px] font-medium ${cfg.cls}`}>
            {t(cfg.label)}
        </span>
    );
}

const CARDS_PER_PAGE = 4;

export default function AppointmentDashboard({ stats, active_appointments: activeAppointmentsRaw, recent_schedules: recentSchedulesRaw, recent_callbacks: recentCallbacksRaw, chart_data }: Props) {
    const { t } = useTranslation();
    const { auth } = usePage<{ auth: { user: AuthUser } }>().props;
    const [copiedId, setCopiedId] = useState<string | null>(null);
    const [slide, setSlide] = useState(0);

    const active_appointments: ActiveAppointment[] = Array.isArray(activeAppointmentsRaw) ? activeAppointmentsRaw : Object.values(activeAppointmentsRaw as Record<string, ActiveAppointment>);
    const recent_schedules: RecentSchedule[] = Array.isArray(recentSchedulesRaw) ? recentSchedulesRaw : Object.values(recentSchedulesRaw as Record<string, RecentSchedule>);
    const recent_callbacks: RecentCallback[] = Array.isArray(recentCallbacksRaw) ? recentCallbacksRaw : Object.values(recentCallbacksRaw as Record<string, RecentCallback>);

    const totalPages = Math.ceil(active_appointments.length / CARDS_PER_PAGE);
    const currentPage = Math.floor(slide / CARDS_PER_PAGE);
    const nextSlide = () => setSlide(currentPage + 1 >= totalPages ? 0 : (currentPage + 1) * CARDS_PER_PAGE);
    const prevSlide = () => setSlide(currentPage - 1 < 0 ? (totalPages - 1) * CARDS_PER_PAGE : (currentPage - 1) * CARDS_PER_PAGE);

    const copyLink = async (encryptedId: string) => {
        const userSlug = auth?.user?.slug ?? 'default';
        const link = route('appointment.public.book', { userSlug, encryptedId });
        const url = link.startsWith('http') ? link : window.location.origin + link;
        try {
            await navigator.clipboard.writeText(url);
            setCopiedId(encryptedId);
            toast.success(t('Link copied!'));
            setTimeout(() => setCopiedId(null), 2000);
        } catch { /* silent */ }
    };

    const hasNoData = !Object.values(chart_data.schedules).some(v => v > 0) && !Object.values(chart_data.callbacks).some(v => v > 0);

    const barData = [
        { status: t('Pending'), schedules: chart_data.schedules.pending, callbacks: chart_data.callbacks.pending },
        { status: t('Approved'), schedules: chart_data.schedules.approved, callbacks: chart_data.callbacks.approved },
        { status: t('Complete'), schedules: chart_data.schedules.complete, callbacks: chart_data.callbacks.complete },
        { status: t('Rejected'), schedules: chart_data.schedules.rejected, callbacks: chart_data.callbacks.rejected },
        { status: t('Cancel'), schedules: chart_data.schedules.cancel, callbacks: chart_data.callbacks.cancel },
    ];

    const statCards = [
        {
            label: t('Appointments'),
            value: stats.total_appointments,
            icon: Calendar,
            gradient: 'bg-gradient-to-r from-blue-50 to-blue-100 dark:from-blue-950/40 dark:to-blue-900/40 border-blue-200 dark:border-blue-800',
            iconCls: 'text-blue-600 dark:text-blue-400',
            textCls: 'text-blue-700 dark:text-blue-300',
            r: 'appointment.appointments.index',
            detail: [{ label: t('Active'), value: stats.active_appointments }, { label: t('Inactive'), value: stats.total_appointments - stats.active_appointments }],
        },
        {
            label: t('Schedules'),
            value: stats.total_schedules,
            icon: CalendarDays,
            gradient: 'bg-gradient-to-r from-violet-50 to-violet-100 dark:from-violet-950/40 dark:to-violet-900/40 border-violet-200 dark:border-violet-800',
            iconCls: 'text-violet-600 dark:text-violet-400',
            textCls: 'text-violet-700 dark:text-violet-300',
            r: 'appointment.schedules.index',
            detail: [{ label: t('Today'), value: stats.today_schedules }, { label: t('This Week'), value: stats.this_week_schedules }],
        },
        {
            label: t('Callbacks'),
            value: stats.total_callbacks,
            icon: PhoneCall,
            gradient: 'bg-gradient-to-r from-teal-50 to-teal-100 dark:from-teal-950/40 dark:to-teal-900/40 border-teal-200 dark:border-teal-800',
            iconCls: 'text-teal-600 dark:text-teal-400',
            textCls: 'text-teal-700 dark:text-teal-300',
            r: 'appointment.callbacks.index',
            detail: [{ label: t('Today'), value: stats.today_callbacks }, { label: t('This Week'), value: stats.this_week_callbacks }],
        },
        {
            label: t('Questions'),
            value: stats.total_questions,
            icon: HelpCircle,
            gradient: 'bg-gradient-to-r from-amber-50 to-amber-100 dark:from-amber-950/40 dark:to-amber-900/40 border-amber-200 dark:border-amber-800',
            iconCls: 'text-amber-600 dark:text-amber-400',
            textCls: 'text-amber-700 dark:text-amber-300',
            r: 'appointment.questions.index',
            detail: [{ label: t('Active'), value: stats.active_questions }, { label: t('Inactive'), value: stats.total_questions - stats.active_questions }],
        },
    ];

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Appointment Dashboard') }]}
            pageTitle={t('Appointment Dashboard')}
        >
            <Head title={t('Appointment Dashboard')} />

            {/* ── Stat cards ── */}
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
                {statCards.map(({ label, value, icon: Icon, gradient, iconCls, textCls, r, detail }) => (
                    <Card key={label} className={`${gradient} ${r ? 'cursor-pointer hover:shadow-md transition-shadow' : ''}`} onClick={r ? () => router.get(route(r)) : undefined}>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2 pt-4 px-4">
                            <CardTitle className={`text-xs sm:text-sm font-medium ${textCls}`}>{label}</CardTitle>
                            <Icon className={`h-6 w-6 sm:h-7 sm:w-7 lg:h-8 lg:w-8 shrink-0 ${iconCls}`} />
                        </CardHeader>
                        <CardContent className="px-4 pb-4">
                            <div className={`text-2xl sm:text-3xl font-bold ${textCls}`}>{value}</div>
                            <div className="flex flex-wrap items-center gap-x-2 gap-y-1 mt-1.5">
                                {detail.map((d, i) => (
                                    <span key={d.label} className="flex items-center gap-1 text-xs">
                                        {i > 0 && <span className={`${textCls} opacity-40`}>·</span>}
                                        <span className={`font-semibold ${textCls}`}>{d.value}</span>
                                        <span className={`${textCls} opacity-70 truncate max-w-[60px] sm:max-w-none`}>{d.label}</span>
                                    </span>
                                ))}
                            </div>
                        </CardContent>
                    </Card>
                ))}
            </div>

            {/* ── Active appointment forms slider ── */}
            <Card className="shadow-sm mb-4">
                <CardHeader className="px-4 py-3 border-b">
                    <CardTitle className="text-sm font-semibold flex items-center justify-between">
                        <span className="flex items-center gap-2">
                            <Calendar className="h-4 w-4" />
                            {t('Active Appointment Forms')}
                        </span>
                        <TooltipProvider>
                            <Tooltip delayDuration={0}>
                                <TooltipTrigger asChild>
                                    <Button variant="outline" size="sm" className="h-8 w-8 p-0" onClick={() => router.get(route('appointment.appointments.active-forms'))}>
                                        <CalendarCheck className="h-4 w-4" />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent><p>{t('Active Forms')}</p></TooltipContent>
                            </Tooltip>
                        </TooltipProvider>
                    </CardTitle>
                </CardHeader>
                <CardContent className="p-4">
                    {active_appointments.length > 0 ? (
                        <div>
                            <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
                                {active_appointments.slice(slide, slide + CARDS_PER_PAGE).map(appt => {
                                    const isPaid = appt.appointment_type === '0';
                                    const days = parseWeekDays(appt.week_day);
                                    const isCopied = copiedId === appt.encrypted_id;
                                    return (
                                        <Card key={appt.id} className="border-s-4 border-s-primary shadow-sm flex flex-col">
                                            <CardContent className="p-3 flex-1 flex flex-col gap-2">
                                                {/* Name + type */}
                                                <div className="flex items-start justify-between gap-1">
                                                    <div className="flex items-center gap-1.5 min-w-0">
                                                        <p className="text-sm font-semibold truncate leading-tight">{appt.appointment_name}</p>
                                                    </div>
                                                    <span className={`shrink-0 px-2 py-0.5 rounded-full text-[11px] font-medium ${isPaid ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300'}`}>
                                                        {isPaid ? t('Paid') : t('Free')}
                                                    </span>
                                                </div>

                                                {/* Days */}
                                                {days.length > 0 && (
                                                    <div className="flex flex-wrap gap-1">
                                                        {days.map((d: string) => (
                                                            <span key={d} className="px-1.5 py-0.5 rounded-full text-[10px] font-medium bg-violet-100 text-violet-700 dark:bg-violet-900/40 dark:text-violet-300">
                                                                {t(DAY_MAP[d] ?? d).slice(0, 3)}
                                                            </span>
                                                        ))}
                                                    </div>
                                                )}

                                                {/* Duration + Schedules count */}
                                                <div className="flex items-center justify-between mt-auto">
                                                    <span className="text-xs text-muted-foreground flex items-center gap-1">
                                                        <Clock className="h-3 w-3" />
                                                        <span className="font-semibold text-foreground">{appt.duration}</span> {t('min')}
                                                    </span>
                                                    <span className="text-xs text-muted-foreground">
                                                        <span className="font-semibold text-foreground">{appt.schedules_count}</span> {t('schedules')}
                                                    </span>
                                                </div>

                                                {/* Copy link */}
                                                {auth.user?.permissions?.includes('copy-appointment-link') && (
                                                    <Button
                                                        size="sm"
                                                        variant={isCopied ? 'default' : 'outline'}
                                                        className={`w-full h-8 gap-1.5 text-xs font-semibold ${isCopied ? 'bg-green-600 hover:bg-green-600 text-white border-green-600' : ''}`}
                                                        onClick={() => copyLink(appt.encrypted_id)}
                                                    >
                                                        {isCopied ? <Copy className="h-3.5 w-3.5" /> : <Link className="h-3.5 w-3.5" />}
                                                        {isCopied ? t('Copied!') : t('Copy Link')}
                                                    </Button>
                                                )}
                                            </CardContent>
                                        </Card>
                                    );
                                })}
                            </div>

                            {/* Slider nav */}
                            {active_appointments.length > CARDS_PER_PAGE && (
                                <div className="flex items-center justify-center gap-3 mt-4">
                                    <Button variant="outline" size="icon" className="h-8 w-8" onClick={prevSlide}>
                                        <ChevronLeft className="h-4 w-4 rtl:hidden" />
                                        <ChevronRight className="h-4 w-4 ltr:hidden" />
                                    </Button>
                                    <div className="flex gap-1.5">
                                        {Array.from({ length: totalPages }).map((_, i) => (
                                            <button
                                                key={i}
                                                onClick={() => setSlide(i * CARDS_PER_PAGE)}
                                                className={`w-2 h-2 rounded-full transition-all ${currentPage === i ? 'bg-primary scale-125' : 'bg-muted-foreground/30 hover:bg-muted-foreground/50'}`}
                                            />
                                        ))}
                                    </div>
                                    <Button variant="outline" size="icon" className="h-8 w-8" onClick={nextSlide}>
                                        <ChevronRight className="h-4 w-4 rtl:hidden" />
                                        <ChevronLeft className="h-4 w-4 ltr:hidden" />
                                    </Button>
                                </div>
                            )}
                        </div>
                    ) : (
                        <div className="flex flex-col items-center justify-center py-10 text-muted-foreground gap-2">
                            <Calendar className="h-10 w-10 opacity-30" />
                            <p className="text-sm">{t('No active appointment forms')}</p>
                        </div>
                    )}
                </CardContent>
            </Card>

            {/* ── 3-col grid: Recent Schedules | Recent Callbacks | Status Chart ── */}
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-2 xl:grid-cols-3 gap-3 mb-4">

                {/* Recent Schedules */}
                <Card className="shadow-sm">
                    <CardHeader className="px-4 py-3 border-b">
                        <CardTitle className="text-sm font-semibold flex items-center justify-between">
                            <span className="flex items-center gap-2">
                                <CalendarDays className="h-4 w-4" />
                                {t('Recent Schedules')}
                            </span>
                            <span
                                className="text-xs font-normal text-muted-foreground cursor-pointer hover:text-primary transition-colors"
                                onClick={() => router.get(route('appointment.schedules.index'))}
                            >{t('View all')}</span>
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="p-0 overflow-y-auto max-h-80">
                        {recent_schedules.length > 0 ? (
                            <div className="divide-y divide-border">
                                {recent_schedules.map(s => (
                                    <div key={s.id} className="flex items-center gap-3 px-4 py-2.5">
                                        <div className="min-w-0 flex-1">
                                            <p className="text-sm font-medium truncate">{s.name}<span className="text-[11px] text-muted-foreground truncate"> · {s.unique_id}</span></p>
                                            <p className="text-[11px] text-muted-foreground truncate">{s.appointment.appointment_name}</p>
                                            <p className="text-[11px] text-muted-foreground">{formatDate(s.date)} · {formatTime(s.start_time)} - {formatTime(s.end_time)}</p>
                                        </div>
                                        <StatusPill status={s.status} />
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <div className="p-3">
                                <div className="flex flex-col items-center justify-center h-48 text-muted-foreground gap-2">
                                    <CalendarDays className="h-8 w-8 opacity-30" />
                                    <p className="text-xs">{t('No schedules yet')}</p>
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Recent Callbacks */}
                <Card className="shadow-sm">
                    <CardHeader className="px-4 py-3 border-b">
                        <CardTitle className="text-sm font-semibold flex items-center justify-between">
                            <span className="flex items-center gap-2">
                                <PhoneCall className="h-4 w-4" />
                                {t('Recent Callbacks')}
                            </span>
                            <span
                                className="text-xs font-normal text-muted-foreground cursor-pointer hover:text-primary transition-colors"
                                onClick={() => router.get(route('appointment.callbacks.index'))}
                            >{t('View all')}</span>
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="p-0 overflow-y-auto max-h-80">
                        {recent_callbacks.length > 0 ? (
                            <div className="divide-y divide-border">
                                {recent_callbacks.map(cb => (
                                    <div key={cb.id} className="flex items-center gap-3 px-4 py-2.5">
                                        <div className="min-w-0 flex-1">
                                            <p className="text-sm font-medium truncate">{cb.schedule.name}<span className="text-[11px] text-muted-foreground truncate"> · {cb.unique_id}</span></p>
                                            <p className="text-[11px] text-muted-foreground truncate">{cb.appointment.appointment_name}</p>
                                            <p className="text-[11px] text-muted-foreground">{formatDate(cb.date)} · {formatTime(cb.start_time)} - {formatTime(cb.end_time)}</p>
                                        </div>
                                        <StatusPill status={cb.status} />
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <div className="p-3">
                                <div className="flex flex-col items-center justify-center h-48 text-muted-foreground gap-2">
                                    <PhoneCall className="h-8 w-8 opacity-30" />
                                    <p className="text-xs">{t('No callbacks yet')}</p>
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Status Chart — schedules + callbacks combined */}
                <Card className="shadow-sm md:col-span-2 xl:col-span-1">
                    <CardHeader className="px-4 py-3 border-b">
                        <CardTitle className="text-sm font-semibold flex items-center justify-between">
                            <span className="flex items-center gap-2">
                                <CalendarDays className="h-4 w-4" />
                                {t('Schedule & Callback Status')}
                            </span>
                            <span
                                className="text-xs font-normal text-muted-foreground cursor-pointer hover:text-primary transition-colors"
                                onClick={() => router.get(route('appointment.calendar.index'))}
                            >{t('View all')}</span>
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="p-3">
                        {hasNoData ? (
                            <div className="flex flex-col items-center justify-center h-48 text-muted-foreground gap-2">
                                <CalendarCheck className="h-8 w-8 opacity-30" />
                                <p className="text-xs">{t('No data yet')}</p>
                            </div>
                        ) : (
                            <BarChart
                                data={barData}
                                dataKey="schedules"
                                xAxisKey="status"
                                bars={[
                                    { dataKey: 'callbacks', color: SCHEDULE_STATUS_HEX.pending, name: t('Callbacks') },
                                    { dataKey: 'schedules', color: SCHEDULE_STATUS_HEX.approved, name: t('Schedules') },
                                ]}
                                showLegend={true}
                                showGrid={true}
                                showTooltip={true}
                                height={260}
                            />
                        )}
                    </CardContent>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
