import { useMemo, useRef, useEffect, useState, useCallback, memo } from 'react';
import { useTranslation } from 'react-i18next';
import { usePage } from '@inertiajs/react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatTime } from '@/utils/helpers';
import { CalendarOff, Eye, Trash2, Clock, User } from 'lucide-react';
import { GanttItem } from '../Pages/Appointments/types';
import { SCHEDULE_STATUS_HEX, SCHEDULE_STATUS_BG, SCHEDULE_STATUS_BG_DARK } from './scheduleStatus';

// ─── Constants ────────────────────────────────────────────────────────────────

const HOUR_H = 80;
const MIN_H = HOUR_H / 60;
const GRID_PAD = 12;
const GAP_PX = 3;
const DAY_NAMES = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'] as const;

// ─── Helpers ──────────────────────────────────────────────────────────────────

function toMin(t: string): number {
    const [h, m] = t.split(':').map(Number);
    return h * 60 + (m || 0);
}

function isoDate(d: Date): string {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

function hLabel(h: number): string {
    if (h === 0) return '12 AM';
    if (h === 12) return '12 PM';
    return h < 12 ? `${h} AM` : `${h - 12} PM`;
}

// ─── Overlap layout ───────────────────────────────────────────────────────────

interface Positioned { item: GanttItem; col: number; cols: number; }

function layoutEvents(items: GanttItem[]): Positioned[] {
    if (!items.length) return [];
    const sorted = [...items].sort((a, b) => toMin(a.start_time) - toMin(b.start_time));
    const result: Positioned[] = [];
    let i = 0;
    while (i < sorted.length) {
        const cluster: GanttItem[] = [sorted[i]];
        let end = toMin(sorted[i].end_time);
        let j = i + 1;
        while (j < sorted.length && toMin(sorted[j].start_time) < end) {
            end = Math.max(end, toMin(sorted[j].end_time));
            cluster.push(sorted[j]);
            j++;
        }
        const colEnds: number[] = [];
        for (const ev of cluster) {
            const s = toMin(ev.start_time), e = toMin(ev.end_time);
            let col = 0;
            while (colEnds[col] !== undefined && colEnds[col] > s) col++;
            colEnds[col] = e;
            result.push({ item: ev, col, cols: 0 });
        }
        const clusterCols = colEnds.length;
        for (let k = result.length - cluster.length; k < result.length; k++) result[k].cols = clusterCols;
        i = j;
    }
    return result;
}

// ─── Dark mode detection hook ────────────────────────────────────────────────

function useIsDark() {
    const [dark, setDark] = useState(() => document.documentElement.classList.contains('dark'));
    useEffect(() => {
        const obs = new MutationObserver(() => setDark(document.documentElement.classList.contains('dark')));
        obs.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        return () => obs.disconnect();
    }, []);
    return dark;
}

// ─── Event Card ───────────────────────────────────────────────────────────────

interface EventCardProps {
    item: GanttItem;
    col: number;
    cols: number;
    START_MIN: number;
    canView: boolean;
    canDel: boolean;
    pageProps: Record<string, unknown>;
    onView: (item: GanttItem) => void;
    onDelete: (item: GanttItem) => void;
    t: (key: string) => string;
}

const EventCard = memo(function EventCard({ item: s, col, cols, START_MIN, canView, canDel, pageProps, onView, onDelete, t }: EventCardProps) {
    const isCallback = s.type === 'callback';
    const [hovered, setHovered] = useState(false);
    const isDark = useIsDark();

    const sMins = toMin(s.start_time);
    const eMins = toMin(s.end_time);
    const topPx = (sMins - START_MIN) * MIN_H;
    const heightPx = Math.max(20, (eMins - sMins) * MIN_H);

    const hex = SCHEDULE_STATUS_HEX[s.status] ?? '#6b7280';
    const bgClr = isDark
        ? (SCHEDULE_STATUS_BG_DARK[s.status] ?? '#1f2937')
        : (SCHEDULE_STATUS_BG[s.status] ?? '#f3f4f6');

    const pctW = 100 / cols;
    const leftPct = col * pctW;

    // Slot heights: 10min≈13px  15min≈20px  20min≈27px  30min≈40px  45min≈60px  60min=80px
    // compact: < 36px  — single row: time + name (no body)
    // normal:  ≥ 30px  — time row + body with progressive content
    const compact = heightPx < 36;
    const TIME_ROW_H = compact ? heightPx : 18;
    const bodyPx = compact ? 0 : heightPx - TIME_ROW_H;
    const showAppt = bodyPx >= 32;
    const showUser = bodyPx >= 50;

    const cardStyle = useMemo(() => ({
        backgroundColor: bgClr,
        borderInlineStartWidth: 3,
        borderInlineStartStyle: 'solid' as const,
        borderInlineStartColor: hex,
        borderTop: `1px solid ${hex}20`,
        borderInlineEnd: `1px solid ${hex}20`,
        borderBottom: `1px solid ${hex}20`,
        ...(isCallback ? { outline: `1.5px dashed ${hex}`, outlineOffset: '-1px' } : {}),
    }), [bgClr, hex, isCallback]);

    return (
        <div
            className="absolute"
            style={{
                top: topPx,
                height: heightPx,
                left: `calc(${leftPct}% + ${GAP_PX}px)`,
                right: `calc(${100 - leftPct - pctW}% + ${GAP_PX}px)`,
                zIndex: hovered ? 50 : 10 + col,
            }}
            onMouseEnter={() => setHovered(true)}
            onMouseLeave={() => setHovered(false)}
            onTouchStart={() => setHovered(v => !v)}
        >
            <div
                className="h-full w-full rounded-md overflow-hidden flex flex-col shadow-sm hover:shadow-md transition-shadow duration-150 cursor-pointer"
                style={cardStyle}
                onClick={() => canView && onView(s)}
            >
                {/* Time row — fixed 18px, full height only when truly tiny */}
                <div
                    className="flex items-center gap-1 px-1.5 overflow-hidden shrink-0"
                    style={{
                        height: TIME_ROW_H,
                        minHeight: TIME_ROW_H,
                        maxHeight: TIME_ROW_H,
                        backgroundColor: hex + (isDark ? '28' : '15'),
                        borderBottom: !compact ? `1px solid ${hex}20` : 'none',
                    }}
                >
                    <span className="text-[11px] font-bold leading-none whitespace-nowrap shrink-0" style={{ color: hex }}>
                        {formatTime(s.start_time, pageProps)}
                        {!compact && <> - {formatTime(s.end_time, pageProps)}</>}
                    </span>

                    {compact && (
                        <span className="text-xs font-medium leading-none truncate min-w-0 flex-1" style={{ color: hex }}>
                            {s.name}
                        </span>
                    )}

                    {hovered && (canView || canDel) && (
                        <div className="flex items-center gap-0.5 ms-auto shrink-0 ps-0.5" onClick={e => e.stopPropagation()}>
                            {canView && (
                                <button
                                    onClick={() => onView(s)}
                                    className="h-4 w-4 flex items-center justify-center rounded bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-600 text-green-600 dark:text-green-400 hover:bg-zinc-50 dark:hover:bg-zinc-700"
                                >
                                    <Eye className="h-2.5 w-2.5" />
                                </button>
                            )}
                            {canDel && (
                                <button
                                    onClick={() => onDelete(s)}
                                    className="h-4 w-4 flex items-center justify-center rounded bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-600 text-red-500 dark:text-red-400 hover:bg-zinc-50 dark:hover:bg-zinc-700"
                                >
                                    <Trash2 className="h-2.5 w-2.5" />
                                </button>
                            )}
                        </div>
                    )}
                </div>

                {/* Body — only when enough space exists */}
                {!compact && (
                    <div className="flex-1 min-h-0 px-1.5 pt-1 pb-0.5 flex flex-col gap-1" style={{ overflow: 'hidden' }}>
                        <p className="text-xs font-semibold leading-none truncate shrink-0" style={{ color: hex }}>
                            {s.name}
                        </p>
                        {showAppt && (
                            <p className="text-[11px] leading-none truncate text-muted-foreground shrink-0">
                                {s.appointment?.appointment_name}
                            </p>
                        )}
                        {showUser && s.user?.name && (
                            <span className="flex items-center gap-1 text-[10px] text-muted-foreground shrink-0">
                                <User className="h-2.5 w-2.5 shrink-0" />{s.user.name}
                            </span>
                        )}
                    </div>
                )}
            </div>
        </div>
    );
});

// ─── Props ────────────────────────────────────────────────────────────────────

interface ScheduleGanttProps {
    schedules: GanttItem[];
    appointmentForms: { id: number; appointment_name: string }[];
    workingHours: Record<string, { start: number; end: number; day_off: boolean }>;
    selDate: string;
    onDateChange: (date: string) => void;
    canViewSchedule: boolean;
    canViewCallback: boolean;
    canDeleteSchedule: boolean;
    canDeleteCallback: boolean;
    onView: (item: GanttItem) => void;
    onDelete: (item: GanttItem) => void;
}

// ─── Component ────────────────────────────────────────────────────────────────

export default function ScheduleGantt({
    schedules,
    workingHours,
    selDate,
    canViewSchedule,
    canViewCallback,
    canDeleteSchedule,
    canDeleteCallback,
    onView,
    onDelete,
}: ScheduleGanttProps) {
    const { t } = useTranslation();
    const pageProps = usePage().props as Record<string, unknown>;
    const today = useMemo(() => isoDate(new Date()), []);
    const scrollRef = useRef<HTMLDivElement>(null);
    const nowRef = useRef<HTMLDivElement>(null);
    const [activeTab, setActiveTab] = useState<'all' | 'schedule' | 'callback'>('all');

    // ── Day config ────────────────────────────────────────────────────────────
    const { dayName, isDayOff } = useMemo(() => {
        const dn = DAY_NAMES[new Date(selDate + 'T00:00:00').getDay()];
        const wh = workingHours?.[dn] ?? null;
        return { dayName: dn, isDayOff: wh?.day_off ?? false };
    }, [selDate, workingHours]);

    // ── All events for this day ───────────────────────────────────────────────
    const allDayItems = useMemo(
        () => schedules.filter(s => s.date?.split('T')[0] === selDate),
        [schedules, selDate]
    );

    // ── Counts ────────────────────────────────────────────────────────────────
    const { schedCount, callbackCount } = useMemo(() => {
        let sc = 0, cc = 0;
        for (const s of allDayItems) s.type === 'callback' ? cc++ : sc++;
        return { schedCount: sc, callbackCount: cc };
    }, [allDayItems]);

    // ── Tab-filtered events ───────────────────────────────────────────────────
    const dayItems = useMemo(() => {
        if (activeTab === 'all') return allDayItems;
        if (activeTab === 'schedule') return allDayItems.filter(s => s.type !== 'callback');
        return allDayItems.filter(s => s.type === 'callback');
    }, [allDayItems, activeTab]);

    // ── Grid bounds ───────────────────────────────────────────────────────────
    const { START_H, END_H, START_MIN, TOTAL_H, GRID_H, hours } = useMemo(() => {
        const dn = DAY_NAMES[new Date(selDate + 'T00:00:00').getDay()];
        const day = workingHours?.[dn] ?? null;
        const off = day?.day_off ?? false;

        let minH = (day && !off) ? day.start : 8;
        let maxH = (day && !off) ? day.end : 18;

        for (const s of dayItems) {
            minH = Math.min(minH, Math.floor(toMin(s.start_time) / 60));
            maxH = Math.max(maxH, Math.ceil(toMin(s.end_time) / 60));
        }

        const SH = Math.max(0, minH);
        const EH = Math.min(24, maxH);
        const TH = EH - SH;
        return {
            START_H: SH,
            END_H: EH,
            START_MIN: SH * 60,
            TOTAL_H: TH,
            GRID_H: TH * HOUR_H,
            hours: Array.from({ length: TH + 1 }, (_, i) => SH + i),
        };
    }, [selDate, workingHours, dayItems]);

    // ── Now-line ──────────────────────────────────────────────────────────────
    const nowTopPx = useMemo(() => {
        if (selDate !== today) return null;
        const now = new Date();
        const nowMins = now.getHours() * 60 + now.getMinutes();
        if (nowMins < START_MIN || nowMins > END_H * 60) return null;
        return (nowMins - START_MIN) * MIN_H;
    }, [selDate, today, START_MIN, END_H]);

    // ── Scroll to now or top ──────────────────────────────────────────────────
    useEffect(() => {
        const el = scrollRef.current;
        if (!el) return;
        el.scrollTo({
            top: nowRef.current ? Math.max(0, nowRef.current.offsetTop - 80) : 0,
            behavior: 'smooth',
        });
    }, [selDate, activeTab]);

    // ── Layout ────────────────────────────────────────────────────────────────
    const positioned = useMemo(() => layoutEvents(dayItems), [dayItems]);

    // ── Date header label ─────────────────────────────────────────────────────
    const dateLabel = useMemo(() => {
        const d = new Date(selDate + 'T00:00:00');
        const dateStr = d.toLocaleDateString(undefined, { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
        return selDate === today ? `${t('Today')} - ${dateStr}` : dateStr;
    }, [selDate, today, t]);

    // ── Tab config ────────────────────────────────────────────────────────────
    const tabs = useMemo(() => [
        { key: 'all' as const, label: t('All'), count: allDayItems.length },
        { key: 'schedule' as const, label: t('Schedule'), count: schedCount },
        { key: 'callback' as const, label: t('Callback'), count: callbackCount },
    ], [t, allDayItems.length, schedCount, callbackCount]);

    const handleTabChange = useCallback((key: 'all' | 'schedule' | 'callback') => setActiveTab(key), []);

    // ── Time column width — narrower on small screens via CSS var ─────────────
    const TIME_COL_W = 52;

    return (
        <Card className="shadow-sm flex flex-col overflow-hidden h-full" style={{ minHeight: 400 }}>

            {/* Header */}
            <CardHeader className="px-3 sm:px-4 py-3 border-b bg-muted/30 shrink-0">
                <div className="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2">
                    <div className="min-w-0">
                        <CardTitle className="text-xs sm:text-sm font-semibold truncate">{dateLabel}</CardTitle>
                        <p className="text-xs text-muted-foreground mt-0.5">
                            {isDayOff
                                ? t('Day off')
                                : allDayItems.length === 0
                                    ? t('No appointments')
                                    : `${schedCount} ${t('schedules')} · ${callbackCount} ${t('callbacks')}`}
                        </p>
                    </div>

                    {allDayItems.length > 0 && (
                        <div className="flex items-center gap-0.5 bg-muted rounded-lg p-0.5 shrink-0 self-start">
                            {tabs.map(tab => (
                                <button
                                    key={tab.key}
                                    onClick={() => handleTabChange(tab.key)}
                                    className={`flex items-center gap-1 sm:gap-1.5 px-2 sm:px-3 py-1.5 rounded-md text-[11px] sm:text-xs font-medium transition-all ${activeTab === tab.key
                                        ? 'bg-background shadow-sm text-foreground'
                                        : 'text-muted-foreground hover:text-foreground'}`}
                                >
                                    {tab.label}
                                    <span className={`text-[10px] font-bold px-1 rounded-full ${activeTab === tab.key ? 'bg-primary/10 text-primary' : 'bg-muted-foreground/20 text-muted-foreground'}`}>
                                        {tab.count}
                                    </span>
                                </button>
                            ))}
                        </div>
                    )}
                </div>
            </CardHeader>

            {/* Empty states */}
            {(isDayOff || allDayItems.length === 0) ? (
                <CardContent className="flex-1 flex flex-col items-center justify-center gap-3 text-muted-foreground p-6">
                    <div className="h-12 w-12 sm:h-14 sm:w-14 rounded-full bg-muted flex items-center justify-center">
                        <CalendarOff className="h-6 w-6 sm:h-7 sm:w-7 opacity-40" />
                    </div>
                    <div className="text-center">
                        <p className="text-sm font-medium">{isDayOff ? t('Day off') : t('No appointments scheduled for this date')}</p>
                        <p className="text-xs opacity-50 mt-1">{t('Select another date on the calendar')}</p>
                    </div>
                </CardContent>
            ) : dayItems.length === 0 ? (
                <CardContent className="flex-1 flex flex-col items-center justify-center gap-3 text-muted-foreground p-6">
                    <div className="h-12 w-12 sm:h-14 sm:w-14 rounded-full bg-muted flex items-center justify-center">
                        <Clock className="h-6 w-6 sm:h-7 sm:w-7 opacity-40" />
                    </div>
                    <p className="text-sm font-medium">
                        {t('No')} {activeTab === 'schedule' ? t('schedules') : t('callbacks')} {t('for this date')}
                    </p>
                </CardContent>
            ) : (
                <div ref={scrollRef} className="flex-1 min-h-0 overflow-y-auto overflow-x-hidden">
                    <div
                        className="flex"
                        style={{ height: GRID_H + GRID_PAD * 2, paddingTop: GRID_PAD, paddingBottom: GRID_PAD }}
                    >
                        {/* Time column */}
                        <div
                            className="shrink-0 border-e rtl:border-e-0 rtl:border-s bg-muted/40 relative select-none rtl:order-1"
                            style={{ width: TIME_COL_W, height: GRID_H }}
                        >
                            {hours.map(h => (
                                <div
                                    key={h}
                                    className="absolute w-full flex items-center justify-center"
                                    style={{ top: (h - START_H) * HOUR_H - 7 }}
                                >
                                    <span className="text-[9px] sm:text-[10px] font-semibold text-muted-foreground leading-none">
                                        {hLabel(h)}
                                    </span>
                                </div>
                            ))}
                        </div>

                        {/* Events grid */}
                        <div className="relative flex-1 bg-background pe-1 sm:pe-2 rtl:order-2" style={{ height: GRID_H }}>

                            {/* Hour lines */}
                            {hours.map(h => (
                                <div
                                    key={`hl-${h}`}
                                    className="absolute inset-x-0 border-t border-border"
                                    style={{ top: (h - START_H) * HOUR_H }}
                                />
                            ))}

                            {/* Half-hour lines */}
                            {hours.slice(0, -1).map(h => (
                                <div
                                    key={`hhl-${h}`}
                                    className="absolute inset-x-0 border-t border-dashed border-border dark:border-border/70"
                                    style={{ top: (h - START_H) * HOUR_H + HOUR_H / 2 }}
                                />
                            ))}

                            {/* Now-line */}
                            {nowTopPx !== null && (
                                <div
                                    ref={nowRef}
                                    className="absolute inset-x-0 z-40 pointer-events-none flex items-center rtl:flex-row-reverse"
                                    style={{ top: nowTopPx }}
                                >
                                    <span className="w-2.5 h-2.5 rounded-full bg-red-500 shrink-0 -ms-1.5 rtl:-me-1.5 rtl:ms-0 shadow-sm ring-2 ring-white dark:ring-zinc-900" />
                                    <div className="flex-1 h-px bg-red-500 dark:bg-red-400" />
                                </div>
                            )}

                            {/* Event cards */}
                            {positioned.map(({ item, col, cols }) => (
                                <EventCard
                                    key={(item.type === 'callback' ? 'cb-' : 'sc-') + item.id}
                                    item={item}
                                    col={col}
                                    cols={cols}
                                    START_MIN={START_MIN}
                                    canView={item.type === 'callback' ? canViewCallback : canViewSchedule}
                                    canDel={item.type === 'callback' ? canDeleteCallback : canDeleteSchedule}
                                    pageProps={pageProps}
                                    onView={onView}
                                    onDelete={onDelete}
                                    t={t}
                                />
                            ))}
                        </div>

                    </div>
                </div>
            )}

            {/* Footer legend */}
            <div className="px-3 sm:px-4 py-2 border-t bg-muted/20 shrink-0 flex items-center gap-x-3 sm:gap-x-4 gap-y-1 flex-wrap">
                <span className="text-[10px] font-semibold text-muted-foreground uppercase tracking-wide shrink-0">{t('Type')}:</span>
                <span className="flex items-center gap-1.5">
                    <span className="inline-block h-2.5 w-4 rounded-sm border border-border bg-muted dark:bg-muted/60 shrink-0" />
                    <span className="text-[10px] text-foreground/70">{t('Schedule')}</span>
                </span>
                <span className="flex items-center gap-1.5">
                    <span className="inline-block h-2.5 w-4 rounded-sm border-2 border-dashed border-foreground/40 dark:border-foreground/50 bg-muted dark:bg-muted/60 shrink-0" />
                    <span className="text-[10px] text-foreground/70">{t('Callback')}</span>
                </span>
            </div>
        </Card>
    );
}
