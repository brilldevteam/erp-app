import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { CalendarDays, Clock, List, PartyPopper } from 'lucide-react';
import CalendarView from '@/components/calendar-view';
import { formatDate, formatTime } from '@/utils/helpers';

interface CalendarEvent {
    id: number;
    title: string;
    startDate: string;
    endDate: string;
    time: string;
    description: string;
    type: string;
    color: string;
}

interface CalendarProps {
    events: CalendarEvent[];
    [key: string]: unknown;
}

const safeColor = (value?: string) => /^#[0-9a-f]{6}$/i.test(String(value || '')) ? String(value) : '#2563eb';

// Calendar dates arrive as a UTC timestamp of local midnight or as plain "YYYY-MM-DD"; read them as a local day.
function day(value?: string | null) {
    const raw = String(value || '');
    const plain = raw.match(/^(\d{4})-(\d{2})-(\d{2})$/);
    const parsed = plain ? new Date(Number(plain[1]), Number(plain[2]) - 1, Number(plain[3])) : new Date(raw);
    return !raw || Number.isNaN(parsed.getTime()) ? null : parsed;
}

export default function EventsCalendar() {
    const { t } = useTranslation();
    const { events = [] } = usePage<CalendarProps>().props;

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Hrm'), url: route('hrm.index') }, { label: t('Events'), url: route('hrm.events.index') }, { label: t('Calendar') }]}
            pageTitle={t('Events Calendar')}
            pageActions={<Button size="sm" variant="outline" onClick={() => router.visit(route('hrm.events.index'))}><List className="mr-2 h-4 w-4" />{t('Event list')}</Button>}
        >
            <Head title={t('Events Calendar')} />
            <div className="mx-auto grid max-w-[1600px] grid-cols-1 gap-5 pb-8 lg:grid-cols-3">
                <div className="min-w-0 lg:col-span-2">
                    <CalendarView events={events} />
                </div>

                <Card className="overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <div className="flex items-center justify-between border-b bg-slate-50/70 dark:bg-white/5 px-5 py-3.5">
                        <p className="text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400">{t('Approved events')}</p>
                        <span className="rounded-full bg-slate-200/70 dark:bg-white/10 px-2 py-0.5 text-xs font-semibold tabular-nums text-slate-600 dark:text-slate-300">{events.length}</span>
                    </div>
                    {events.length === 0 ? (
                        <div className="p-10 text-center"><PartyPopper className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No events yet')}</p><p className="mt-1 text-sm text-muted-foreground">{t('Approved events will show here and on the calendar.')}</p></div>
                    ) : (
                        <div className="max-h-[75vh] divide-y overflow-y-auto">
                            {events.map(event => {
                                const color = safeColor(event.color);
                                const start = day(event.startDate);
                                const sameDay = formatDate(event.startDate) === formatDate(event.endDate);
                                return <div key={event.id} className="flex gap-3.5 px-5 py-4 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40">
                                    <span className="flex h-11 w-11 shrink-0 flex-col items-center justify-center rounded-xl border leading-none" style={{ backgroundColor: `${color}14`, borderColor: `${color}33`, color }}>{start ? <><span className="text-[9px] font-semibold uppercase tracking-wide">{start.toLocaleDateString(undefined, { month: 'short' })}</span><span className="mt-0.5 text-base font-semibold">{start.getDate()}</span></> : <CalendarDays className="h-5 w-5" />}</span>
                                    <div className="min-w-0 flex-1">
                                        <p className="break-words font-semibold text-slate-900 dark:text-slate-100">{event.title}</p>
                                        <p className="mt-0.5 text-xs font-medium" style={{ color }}>{event.type}</p>
                                        <p className="mt-1.5 flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400"><Clock className="h-3 w-3 shrink-0" />{sameDay ? `${formatDate(event.startDate)}${event.time ? ` · ${formatTime(event.time)}` : ''}` : `${formatDate(event.startDate)} – ${formatDate(event.endDate)}`}</p>
                                        {event.description && <p className="mt-1.5 line-clamp-2 text-xs text-slate-600 dark:text-slate-300" title={event.description}>{event.description}</p>}
                                    </div>
                                </div>;
                            })}
                        </div>
                    )}
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
