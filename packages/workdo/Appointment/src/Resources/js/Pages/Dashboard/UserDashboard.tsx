import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { CalendarDays, CheckCircle, Clock, User, PhoneCall, CalendarCheck } from 'lucide-react';
import { formatDate, formatTime } from '@/utils/helpers';
import { SCHEDULE_STATUS_CONFIG, SCHEDULE_STATUS_HEX } from '../../components/scheduleStatus';
import { BarChart } from '@/components/charts';

interface Stats {
    assigned_schedules: number;
    approved_schedules: number;
    completed_schedules: number;
    today_schedules: number;
    this_week_schedules: number;

    assigned_callbacks: number;
    approved_callbacks: number;
    completed_callbacks: number;
    today_callbacks: number;
    this_week_callbacks: number;
}

interface RecentSchedule {
    id: number;
    unique_id: string;
    name: string;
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

interface Props {
    stats: Stats;
    recent_schedules: RecentSchedule[];
    recent_callbacks: RecentCallback[];
}

function StatusPill({ status }: { status: string }) {
    const { t } = useTranslation();
    const cfg = SCHEDULE_STATUS_CONFIG[status] ?? SCHEDULE_STATUS_CONFIG.approved;
    return (
        <span className={`shrink-0 px-2 py-0.5 rounded-full text-[11px] font-medium ${cfg.cls}`}>
            {t(cfg.label)}
        </span>
    );
}

export default function UserDashboard({ stats, recent_schedules: recentSchedulesRaw, recent_callbacks: recentCallbacksRaw }: Props) {
    const { t } = useTranslation();

    const recent_schedules: RecentSchedule[] = Array.isArray(recentSchedulesRaw) ? recentSchedulesRaw : Object.values(recentSchedulesRaw as Record<string, RecentSchedule>);
    const recent_callbacks: RecentCallback[] = Array.isArray(recentCallbacksRaw) ? recentCallbacksRaw : Object.values(recentCallbacksRaw as Record<string, RecentCallback>);

    const scheduleCards = [
        {
            label: t('Assigned Schedules'), value: stats.assigned_schedules,
            icon: User,
            gradient: 'bg-gradient-to-r from-blue-50 to-blue-100 dark:from-blue-950/40 dark:to-blue-900/40 border-blue-200 dark:border-blue-800',
            iconCls: 'text-blue-600 dark:text-blue-400', textCls: 'text-blue-700 dark:text-blue-300',
            r: 'appointment.schedules.index',
            detail: [{ label: t('Today'), value: stats.today_schedules }, { label: t('This Week'), value: stats.this_week_schedules }],
        },
        {
            label: t('Completed Schedules'), value: stats.completed_schedules,
            icon: CalendarCheck,
            gradient: 'bg-gradient-to-r from-violet-50 to-violet-100 dark:from-violet-950/40 dark:to-violet-900/40 border-violet-200 dark:border-violet-800',
            iconCls: 'text-violet-600 dark:text-violet-400', textCls: 'text-violet-700 dark:text-violet-300',
            r: null,
            detail: [{ label: t('Approved'), value: stats.approved_schedules }],
        },
        {
            label: t('Callbacks'), value: stats.assigned_callbacks,
            icon: PhoneCall,
            gradient: 'bg-gradient-to-r from-teal-50 to-teal-100 dark:from-teal-950/40 dark:to-teal-900/40 border-teal-200 dark:border-teal-800',
            iconCls: 'text-teal-600 dark:text-teal-400', textCls: 'text-teal-700 dark:text-teal-300',
            r: 'appointment.callbacks.index',
            detail: [{ label: t('Today'), value: stats.today_callbacks }, { label: t('This Week'), value: stats.this_week_callbacks }],
        },
        {
            label: t('Completed Callbacks'), value: stats.completed_callbacks,
            icon: CheckCircle,
            gradient: 'bg-gradient-to-r from-green-50 to-green-100 dark:from-green-950/40 dark:to-green-900/40 border-green-200 dark:border-green-800',
            iconCls: 'text-green-600 dark:text-green-400', textCls: 'text-green-700 dark:text-green-300',
            r: null,
            detail: [{ label: t('Approved'), value: stats.approved_callbacks }],
        },
    ];

    const barData = [
        { status: t('Approved'), schedules: stats.approved_schedules, callbacks: stats.approved_callbacks },
        { status: t('Complete'), schedules: stats.completed_schedules, callbacks: stats.completed_callbacks },
    ];

    const hasNoChart = barData.every(d => d.schedules === 0 && d.callbacks === 0);

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Appointment Dashboard') }]}
            pageTitle={t('Appointment Dashboard')}
        >
            <Head title={t('Appointment Dashboard')} />

            {/* Stat cards */}
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
                {scheduleCards.map(({ label, value, icon: Icon, gradient, iconCls, textCls, r, detail }) => (
                    <Card key={label} className={`${gradient} ${r ? 'cursor-pointer hover:shadow-md transition-shadow' : ''}`} onClick={r ? () => router.get(route(r)) : undefined}>
                        <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2 pt-4 px-4">
                            <CardTitle className={`text-xs sm:text-sm font-medium ${textCls}`}>{label}</CardTitle>
                            <Icon className={`h-6 w-6 sm:h-7 sm:w-7 lg:h-8 lg:w-8 shrink-0 ${iconCls}`} />
                        </CardHeader>
                        <CardContent className="px-4 pb-4">
                            <div className={`text-2xl sm:text-3xl font-bold ${textCls}`}>{value}</div>
                            {detail.length > 0 && (
                                <div className="flex flex-wrap items-center gap-x-2 gap-y-1 mt-1.5">
                                    {detail.map((d, i) => (
                                        <span key={d.label} className="flex items-center gap-1 text-xs">
                                            {i > 0 && <span className={`${textCls} opacity-40`}>·</span>}
                                            <span className={`font-semibold ${textCls}`}>{d.value}</span>
                                            <span className={`${textCls} opacity-70 truncate max-w-[60px] sm:max-w-none`}>{d.label}</span>
                                        </span>
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                ))}
            </div>

            {/* Chart + Recent schedules + Recent callbacks */}
            <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
                {/* Recent schedules */}
                <Card className="shadow-sm">
                    <CardHeader className="px-4 py-3 border-b">
                        <CardTitle className="text-sm font-semibold flex items-center justify-between">
                            <span className="flex items-center gap-2">
                                <Clock className="h-4 w-4" />
                                {t('My Recent Schedules')}
                            </span>
                            <span className="text-xs font-normal text-muted-foreground cursor-pointer hover:text-primary transition-colors" onClick={() => router.get(route('appointment.schedules.index'))}>
                                {t('View all')}
                            </span>
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="p-0 overflow-y-auto max-h-72">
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
                                    <Clock className="h-8 w-8 opacity-30" />
                                    <p className="text-xs">{t('No schedules yet')}</p>
                                </div>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Recent callbacks */}
                <Card className="shadow-sm">
                    <CardHeader className="px-4 py-3 border-b">
                        <CardTitle className="text-sm font-semibold flex items-center justify-between">
                            <span className="flex items-center gap-2">
                                <PhoneCall className="h-4 w-4" />
                                {t('My Recent Callbacks')}
                            </span>
                            <span className="text-xs font-normal text-muted-foreground cursor-pointer hover:text-primary transition-colors" onClick={() => router.get(route('appointment.callbacks.index'))}>
                                {t('View all')}
                            </span>
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="p-0 overflow-y-auto max-h-72">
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

                {/* Bar chart */}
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
                        {hasNoChart ? (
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
