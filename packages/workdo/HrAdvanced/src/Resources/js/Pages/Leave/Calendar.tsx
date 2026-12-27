import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { CalendarDays, ChevronLeft, ChevronRight } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Pagination } from '@/components/ui/pagination';
import { Card } from '@/components/ui/card';
import { EmptyList } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Opt, Paginator, useLocalName } from '../../Components/hra-kit';
import DateText from '../../Components/DateText';
import { useKindLabels, useStateLabels } from '../../Components/leave-kit';

interface Leave { leave_id: number; kind: string; state: 'requested' | 'approved' | 'ended'; start_date: string; end_date: string }
interface Row { employee_id: number; employee_no: string | null; name: string | null; department: string | null; establishment: { name_en: string | null; name_ar: string | null } | null; leaves: Leave[] }

interface Props {
    month: string;
    days: Array<{ date: string; weekday: number; is_holiday: boolean }>;
    rows: Paginator<Row>;
    daily_away: Record<string, number>;
    holidays: Array<{ name: string; start_date: string; end_date: string }>;
    filters: { month: string; department_id: string | number | null; establishment_id: string | number | null; per_page: number };
    options: { departments: Array<{ id: number; name: string }>; establishments: Opt[] };
    [key: string]: unknown;
}

const shiftMonth = (month: string, by: number) => {
    const [y, m] = month.split('-').map(Number);
    const d = new Date(Date.UTC(y ?? 1970, (m ?? 1) - 1 + by, 1));
    return `${d.getUTCFullYear()}-${String(d.getUTCMonth() + 1).padStart(2, '0')}`;
};

export default function Calendar() {
    const { t, i18n } = useTranslation();
    const { month, days, rows, daily_away, holidays, filters, options } = usePage<Props>().props;
    const name = useLocalName();
    const kinds = useKindLabels();
    const states = useStateLabels();
    useFlashMessages();

    const current = { month, department_id: filters.department_id ?? '', establishment_id: filters.establishment_id ?? '', per_page: filters.per_page };
    const navigate = (extra: Record<string, unknown>) => router.get(route('hra.leave.calendar'), { ...current, ...extra }, { preserveState: true, replace: true });
    const [y, m] = month.split('-').map(Number);
    const monthTitle = new Date(Date.UTC(y ?? 1970, (m ?? 1) - 1, 1)).toLocaleDateString(i18n.language || 'en', { month: 'long', year: 'numeric', timeZone: 'UTC' });
    const weekdayShort = (n: number) => new Date(Date.UTC(2023, 0, 1 + n)).toLocaleDateString(i18n.language || 'en', { weekday: 'narrow', timeZone: 'UTC' });
    const maxAway = Math.max(1, ...Object.values(daily_away));

    const cellTone = (leave: Leave | undefined) => {
        if (!leave) return '';
        return leave.state === 'requested'
            ? 'bg-amber-200 dark:bg-amber-500/40'
            : leave.state === 'ended' ? 'bg-slate-300 dark:bg-slate-500/50' : 'bg-blue-500 dark:bg-blue-500/70';
    };
    const find = (row: Row, date: string) => row.leaves.find(l => l.start_date <= date && l.end_date >= date);

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Leave calendar') }]} pageTitle={t('Leave calendar')}>
            <Head title={t('Leave calendar')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <Card className="rounded-2xl border p-4 shadow-sm shadow-slate-200/40 sm:p-5">
                    <div className="flex flex-wrap items-end gap-3">
                        <div className="flex items-center gap-1">
                            <Button variant="outline" size="icon" className="h-10 w-10" aria-label={t('Previous month')} title={t('Previous month')} onClick={() => navigate({ month: shiftMonth(month, -1), page: 1 })}><ChevronLeft className="h-4 w-4 rtl:rotate-180" /></Button>
                            <span className="min-w-[9rem] text-center text-sm font-semibold">{monthTitle}</span>
                            <Button variant="outline" size="icon" className="h-10 w-10" aria-label={t('Next month')} title={t('Next month')} onClick={() => navigate({ month: shiftMonth(month, 1), page: 1 })}><ChevronRight className="h-4 w-4 rtl:rotate-180" /></Button>
                        </div>
                        <label className="space-y-1.5">
                            <span className="text-xs font-medium text-muted-foreground">{t('Department')}</span>
                            <select className="h-10 w-full min-w-[160px] rounded-md border bg-background px-3 text-sm" value={String(filters.department_id ?? '')} onChange={e => navigate({ department_id: e.target.value, page: 1 })}>
                                <option value="">{t('Any department')}</option>
                                {options.departments.map(d => <option key={d.id} value={d.id}>{d.name}</option>)}
                            </select>
                        </label>
                        <label className="space-y-1.5">
                            <span className="text-xs font-medium text-muted-foreground">{t('Establishment')}</span>
                            <select className="h-10 w-full min-w-[160px] rounded-md border bg-background px-3 text-sm" value={String(filters.establishment_id ?? '')} onChange={e => navigate({ establishment_id: e.target.value, page: 1 })}>
                                <option value="">{t('Any establishment')}</option>
                                {options.establishments.map(e => <option key={e.id} value={e.id}>{name(e.name_en, e.name_ar)}</option>)}
                            </select>
                        </label>
                        <Button variant="ghost" className="text-muted-foreground" disabled={!filters.department_id && !filters.establishment_id} onClick={() => navigate({ department_id: '', establishment_id: '', page: 1 })}>{t('Clear filters')}</Button>
                    </div>
                    <div className="mt-4 flex flex-wrap gap-4 text-xs text-muted-foreground">
                        <span className="flex items-center gap-1.5"><span className="h-3 w-3 rounded-sm bg-blue-500" />{states.approved}</span>
                        <span className="flex items-center gap-1.5"><span className="h-3 w-3 rounded-sm bg-amber-200 dark:bg-amber-500/40" />{states.requested}</span>
                        <span className="flex items-center gap-1.5"><span className="h-3 w-3 rounded-sm bg-slate-300 dark:bg-slate-500/50" />{states.ended}</span>
                        <span className="flex items-center gap-1.5"><span className="h-3 w-3 rounded-sm border bg-rose-50 dark:bg-rose-950/40" />{t('Holiday')}</span>
                    </div>
                </Card>

                {holidays.length > 0 && (
                    <p className="text-sm text-muted-foreground">{t('Holidays')}: {holidays.map((h, i) => (
                        <span key={`${h.name}-${h.start_date}`}>{i > 0 ? ', ' : ''}{h.name} (<DateText value={h.start_date} />{h.end_date !== h.start_date ? <> - <DateText value={h.end_date} /></> : null})</span>
                    ))}</p>
                )}

                <Card className="overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    {rows.data.length === 0 ? (
                        <EmptyList icon={CalendarDays} title={t('Nobody is away this month')} description={t('Pending and approved leave for the selected month will appear here.')} />
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="border-collapse text-xs" style={{ minWidth: `${200 + days.length * 28}px` }}>
                                <thead>
                                    <tr className="bg-slate-50/70 dark:bg-white/5">
                                        <th className="sticky start-0 z-10 w-[200px] min-w-[200px] bg-slate-50 dark:bg-slate-900 p-2 text-start text-[11px] font-semibold uppercase tracking-wide text-slate-500">{t('Employee')}</th>
                                        {days.map(d => (
                                            <th key={d.date} className={`w-7 min-w-7 border-s p-1 text-center font-medium ${d.is_holiday ? 'bg-rose-50/70 dark:bg-rose-950/30' : ''}`} title={d.date}>
                                                <div className="tabular-nums">{Number(d.date.slice(8, 10))}</div>
                                                <div className="text-[10px] text-muted-foreground">{weekdayShort(d.weekday)}</div>
                                            </th>
                                        ))}
                                    </tr>
                                    <tr className="border-y">
                                        <th className="sticky start-0 z-10 bg-background p-2 text-start text-[11px] font-medium text-muted-foreground">{t('People away')}</th>
                                        {days.map(d => {
                                            const n = daily_away[d.date] ?? 0;
                                            return (
                                                <th key={d.date} className="border-s p-0 text-center font-semibold tabular-nums" title={`${d.date}: ${n}`}>
                                                    <div className="py-1" style={n ? { backgroundColor: `rgba(59,130,246,${0.12 + 0.5 * (n / maxAway)})` } : undefined}>{n || ''}</div>
                                                </th>
                                            );
                                        })}
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {rows.data.map(row => (
                                        <tr key={row.employee_id}>
                                            <td className="sticky start-0 z-10 bg-background p-2 align-middle">
                                                <p className="truncate font-medium">{row.name || '-'}</p>
                                                <p className="truncate text-[11px] text-muted-foreground">{[row.employee_no, row.department].filter(Boolean).join(' - ')}</p>
                                            </td>
                                            {days.map(d => {
                                                const leave = find(row, d.date);
                                                const off = d.is_holiday;
                                                return (
                                                    <td key={d.date} className={`h-9 border-s p-0 ${!leave && off ? 'bg-rose-50/50 dark:bg-rose-950/20' : ''}`}>
                                                        {leave && (
                                                            <Link href={route('hra.leave.show', leave.leave_id)} className={`block h-9 w-full ${cellTone(leave)}`} title={`${kinds[leave.kind] ?? leave.kind} - ${states[leave.state] ?? leave.state} (${leave.start_date} - ${leave.end_date})`}>
                                                                <span className="sr-only">{kinds[leave.kind] ?? leave.kind}</span>
                                                            </Link>
                                                        )}
                                                    </td>
                                                );
                                            })}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                    {rows.total > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={rows} onPageChange={page => navigate({ page })} /></div>}
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
