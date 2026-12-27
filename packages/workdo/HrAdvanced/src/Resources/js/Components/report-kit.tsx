import { useId } from 'react';
import { useTranslation } from 'react-i18next';
import { BarChart3 } from 'lucide-react';
import { formatMoney } from '../Pages/Employees/types';
import { DateText } from './DateText';

/* Types and widgets shared by the HR Advanced report pages (Release 4). */

export type ReportFilterKey = 'establishment_id' | 'work_location_id' | 'department_id' | 'nationality_id' | 'grade_id' | 'date_from' | 'date_to' | 'q' | 'employee_id';

export interface ReportMeta {
    key: string;
    title: string;
    title_ar: string | null;
    permission: string;
    filters: string[];
    has_range: boolean;
    default_range: { from: string; to: string } | null;
}

export interface ReportColumn { key: string; label: string; type: 'text' | 'number' | 'money' }
export type Cell = string | number | boolean | null | undefined;

export interface ChartSeries { name: string; points: Array<{ label: string; value: number }> }
export interface ReportChart { type: 'bar' | 'line'; series: ChartSeries[] }

/** Report title in the app language (title_ar when Arabic and present). */
export function useReportTitle() {
    const { i18n } = useTranslation();
    const isAr = (i18n.resolvedLanguage || i18n.language || 'en').toLowerCase().startsWith('ar');
    return (r: Pick<ReportMeta, 'title' | 'title_ar'>) => (isAr && r.title_ar ? r.title_ar : r.title);
}

const DATE_RE = /^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/;

/** One table cell value: money and numbers left-to-right with 2 decimals / grouping, dates left-to-right, masked text as given. */
export function CellValue({ type, value }: { type: ReportColumn['type']; value: Cell }) {
    if (value === null || value === undefined || value === '') return <span className="text-muted-foreground">-</span>;
    if (type === 'money') {
        return <bdi dir="ltr" className="tabular-nums">{typeof value === 'number' ? formatMoney(value) : String(value)}</bdi>;
    }
    if (type === 'number') {
        return <bdi dir="ltr" className="tabular-nums">{typeof value === 'number' ? value.toLocaleString(undefined, { maximumFractionDigits: 2 }) : String(value)}</bdi>;
    }
    const text = String(value);
    return DATE_RE.test(text) ? <DateText value={text} /> : <>{text}</>;
}

/* Colour-blind-safe pair/quad (blue, orange, teal, purple); values are always printed too, so colour is never the only signal. */
const SERIES = [
    { bar: 'bg-blue-600 dark:bg-blue-400', stroke: 'stroke-blue-600 dark:stroke-blue-400', fill: 'fill-blue-600 dark:fill-blue-400' },
    { bar: 'bg-orange-500 dark:bg-orange-400', stroke: 'stroke-orange-500 dark:stroke-orange-400', fill: 'fill-orange-500 dark:fill-orange-400' },
    { bar: 'bg-teal-600 dark:bg-teal-400', stroke: 'stroke-teal-600 dark:stroke-teal-400', fill: 'fill-teal-600 dark:fill-teal-400' },
    { bar: 'bg-purple-600 dark:bg-purple-400', stroke: 'stroke-purple-600 dark:stroke-purple-400', fill: 'fill-purple-600 dark:fill-purple-400' },
];
const seriesStyle = (i: number) => SERIES[i % SERIES.length];

const fmt = (n: number) => n.toLocaleString(undefined, { maximumFractionDigits: 2 });

function Legend({ series }: { series: ChartSeries[] }) {
    if (series.length < 2) return null;
    return (
        <ul className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
            {series.map((s, i) => (
                <li key={s.name} className="flex items-center gap-1.5"><span className={`h-2.5 w-2.5 rounded-sm ${seriesStyle(i).bar}`} aria-hidden="true" />{s.name}</li>
            ))}
        </ul>
    );
}

function BarsChart({ series }: { series: ChartSeries[] }) {
    const labels = Array.from(new Set(series.flatMap(s => s.points.map(p => p.label))));
    const max = Math.max(1, ...series.flatMap(s => s.points.map(p => p.value)));
    const lookup = series.map(s => new Map(s.points.map(p => [p.label, p.value])));
    return (
        <div className="max-h-80 space-y-2 overflow-y-auto pe-1">
            {labels.map(label => (
                <div key={label} className="grid grid-cols-[minmax(0,7rem)_minmax(0,1fr)] items-start gap-3 text-sm sm:grid-cols-[minmax(0,10rem)_minmax(0,1fr)]">
                    <span className="truncate pt-0.5 text-xs text-muted-foreground" title={label}>{label}</span>
                    <div className="space-y-1">
                        {series.map((s, i) => {
                            const value = lookup[i].get(label) ?? 0;
                            return (
                                <div key={s.name} className="flex items-center gap-2">
                                    <div className="h-3 min-w-0 flex-1 rounded-sm bg-slate-100 dark:bg-white/10">
                                        <div className={`h-3 rounded-sm ${seriesStyle(i).bar}`} style={{ width: `${Math.max(0, (value / max) * 100)}%` }} />
                                    </div>
                                    <span className="w-16 shrink-0 text-end text-xs font-medium tabular-nums" dir="ltr">{fmt(value)}</span>
                                </div>
                            );
                        })}
                    </div>
                </div>
            ))}
        </div>
    );
}

function LinesChart({ series, label }: { series: ChartSeries[]; label: string }) {
    const labels = Array.from(new Set(series.flatMap(s => s.points.map(p => p.label))));
    const W = 600; const H = 180; const padX = 8; const padY = 12;
    const max = Math.max(1, ...series.flatMap(s => s.points.map(p => p.value)));
    const x = (i: number) => (labels.length <= 1 ? W / 2 : padX + (i * (W - padX * 2)) / (labels.length - 1));
    const y = (v: number) => H - padY - (v / max) * (H - padY * 2);
    return (
        <div dir="ltr">
            <svg viewBox={`0 0 ${W} ${H}`} className="h-44 w-full" role="img" aria-label={label} preserveAspectRatio="none">
                {[0, 0.5, 1].map(f => (
                    <line key={f} x1={padX} x2={W - padX} y1={y(max * f)} y2={y(max * f)} className="stroke-slate-200 dark:stroke-white/10" strokeWidth={1} vectorEffect="non-scaling-stroke" />
                ))}
                {series.map((s, si) => {
                    const pts = s.points.map(p => [x(labels.indexOf(p.label)), y(p.value)] as const);
                    return (
                        <g key={s.name}>
                            <polyline points={pts.map(p => p.join(',')).join(' ')} fill="none" className={seriesStyle(si).stroke} strokeWidth={2} vectorEffect="non-scaling-stroke" />
                            {pts.length <= 24 && pts.map((p, i) => <circle key={i} cx={p[0]} cy={p[1]} r={3} className={seriesStyle(si).fill} />)}
                        </g>
                    );
                })}
            </svg>
            <div className="mt-1 flex justify-between text-xs text-muted-foreground tabular-nums">
                <span>{labels[0]}</span>
                <span>{fmt(max)}</span>
                <span>{labels[labels.length - 1]}</span>
            </div>
        </div>
    );
}

/** Accessible bar or line chart with theme-safe colours. The same figures are always in the table below it. */
export function ReportChartCard({ chart, title }: { chart: ReportChart; title: string }) {
    const { t } = useTranslation();
    const id = useId();
    const series = chart.series.filter(s => s.points.length > 0);
    if (!series.length) return null;
    return (
        <section aria-labelledby={id} className="space-y-3 rounded-2xl border bg-background p-4 shadow-sm">
            <h2 id={id} className="flex items-center gap-2 text-sm font-semibold text-slate-700 dark:text-slate-300"><BarChart3 className="h-4 w-4" />{title}</h2>
            <Legend series={series} />
            {chart.type === 'line' ? <LinesChart series={series} label={`${title} - ${t('Chart')}`} /> : <BarsChart series={series} />}
        </section>
    );
}
