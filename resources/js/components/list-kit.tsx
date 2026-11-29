import type { ComponentType, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { ArrowDownAZ, ArrowUpAZ, ChevronDown, Filter, LoaderCircle, Search, X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';

/*
 * Building blocks for list pages in the same look as the Customers, Expenses and HR lists:
 * a toolbar card (live search, sort, filters, view tabs) and a grid table card with a pagination footer.
 * The grid column template is passed in by each page as a literal `xl:grid-cols-[...]` class so Tailwind keeps it.
 */

export interface ListTab {
    value: string;
    label: string;
}

interface ListToolbarProps {
    searchValue: string;
    onSearchChange: (value: string) => void;
    onSubmit?: () => void;
    searching?: boolean;
    searchPlaceholder: string;
    sorts?: Array<[string, string]>;
    sort?: string;
    direction?: 'asc' | 'desc';
    onSort?: (value: string) => void;
    onDirection?: () => void;
    sortLabel?: string;
    filterCount?: number;
    showFilters?: boolean;
    onToggleFilters?: () => void;
    /** Extra buttons placed after Filters (for example Export). */
    actions?: ReactNode;
    tabs?: ListTab[];
    activeTab?: string;
    onTab?: (value: string) => void;
    tabsLabel?: string;
    /** The advanced filter fields; shown when `showFilters` is on. Pass the layout as `filtersClassName`. */
    filters?: ReactNode;
    filtersClassName?: string;
    /** Replace the search box (for report pages that filter by dates instead of text). */
    hideSearch?: boolean;
    leading?: ReactNode;
}

export function ListToolbar({
    searchValue, onSearchChange, onSubmit, searching, searchPlaceholder, sorts, sort, direction = 'asc', onSort, onDirection, sortLabel,
    filterCount = 0, showFilters, onToggleFilters, actions, tabs, activeTab, onTab, tabsLabel, filters, filtersClassName = 'sm:grid-cols-2 lg:grid-cols-4', hideSearch, leading,
}: ListToolbarProps) {
    const { t } = useTranslation();
    const hasFilters = Boolean(onToggleFilters);

    return (
        <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40">
            <CardContent className="p-0">
                <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                    {leading}
                    {!hideSearch && (
                        <form onSubmit={e => { e.preventDefault(); onSubmit?.(); }} className="relative min-w-0 flex-1" role="search">
                            <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                            <Input
                                value={searchValue}
                                onChange={e => onSearchChange(e.target.value)}
                                autoComplete="off"
                                placeholder={searchPlaceholder}
                                className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background"
                            />
                            {searching
                                ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" />
                                : searchValue && (
                                    <button type="button" onClick={() => onSearchChange('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}>
                                        <X className="h-4 w-4" />
                                    </button>
                                )}
                        </form>
                    )}
                    <div className="flex flex-wrap items-center gap-2">
                        {sorts && onSort && (
                            <label className="relative min-w-[160px] flex-1 sm:flex-none">
                                <span className="sr-only">{sortLabel ?? t('Sort')}</span>
                                <select value={sort} onChange={e => onSort(e.target.value)} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-48">
                                    {sorts.map(([value, text]) => <option key={value} value={value}>{t(`Sort: ${text}`)}</option>)}
                                </select>
                                <ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" />
                            </label>
                        )}
                        {sorts && onDirection && (
                            <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={onDirection}>
                                {direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}
                                <span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span>
                            </Button>
                        )}
                        {hasFilters && (
                            <Button variant={showFilters || filterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={onToggleFilters}>
                                <Filter className="mr-2 h-4 w-4" />{t('Filters')}
                                {filterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{filterCount}</span>}
                            </Button>
                        )}
                        {actions}
                    </div>
                </div>
                {tabs && onTab && (
                    <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={tabsLabel}>
                        {tabs.map(tab => (
                            <button
                                key={tab.value}
                                role="tab"
                                aria-selected={activeTab === tab.value}
                                onClick={() => onTab(tab.value)}
                                className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeTab === tab.value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}
                            >
                                {tab.label}
                            </button>
                        ))}
                    </div>
                )}
                {showFilters && filters && (
                    <div className={`grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:p-5 ${filtersClassName}`}>{filters}</div>
                )}
            </CardContent>
        </Card>
    );
}

/** A labelled native select for the advanced filter panel, styled like the other list pages. */
export function FilterSelect({ label, value, onChange, anyLabel, options }: {
    label: string; value: string; onChange: (value: string) => void; anyLabel: string; options: Array<[string, string]>;
}) {
    return (
        <label className="space-y-1.5">
            <span className="text-xs font-medium text-muted-foreground">{label}</span>
            <select value={value} onChange={e => onChange(e.target.value)} className="h-10 w-full rounded-md border bg-background px-3 text-sm">
                <option value="">{anyLabel}</option>
                {options.map(([v, text]) => <option key={v} value={v}>{text}</option>)}
            </select>
        </label>
    );
}

interface TableCardProps {
    /** Literal Tailwind class with the column template, for example `xl:grid-cols-[minmax(0,1.4fr)_120px_96px]`. */
    gridClass: string;
    headers: Array<{ label: string; right?: boolean }>;
    children?: ReactNode;
    /** Shown instead of the rows when there is nothing to list. */
    empty?: ReactNode;
    isEmpty?: boolean;
    /** Pagination, rendered in the footer strip. */
    footer?: ReactNode;
    /** Optional title row above the column headings (used by report tables). */
    title?: ReactNode;
    className?: string;
}

export function TableCard({ gridClass, headers, children, empty, isEmpty, footer, title, className = '' }: TableCardProps) {
    return (
        <Card className={`relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40 ${className}`}>
            {title && <div className="flex flex-wrap items-center justify-between gap-2 border-b px-5 py-4 sm:px-6">{title}</div>}
            <div className={`hidden gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid ${gridClass}`}>
                {headers.map((header, index) => <span key={index} className={header.right ? 'text-right' : ''}>{header.label}</span>)}
            </div>
            <div className="divide-y">
                {isEmpty ? empty : children}
            </div>
            {footer && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3">{footer}</div>}
        </Card>
    );
}

/** One row of a TableCard. Pass `onClick` to make the whole row clickable. */
export function TableRow({ gridClass, onClick, children }: { gridClass: string; onClick?: () => void; children: ReactNode }) {
    const clickable = Boolean(onClick);
    return (
        <div
            role={clickable ? 'button' : undefined}
            tabIndex={clickable ? 0 : undefined}
            onClick={onClick}
            onKeyDown={clickable ? e => { if (e.key === 'Enter' || e.key === ' ') onClick?.(); } : undefined}
            className={`group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:items-center xl:px-6 xl:py-4 ${clickable ? 'cursor-pointer' : ''} ${gridClass}`}
        >
            {children}
        </div>
    );
}

/** The rounded icon tile at the start of a row. */
export function IconTile({ icon: Icon, tone = 'blue' }: { icon: ComponentType<{ className?: string }>; tone?: 'blue' | 'emerald' | 'amber' | 'rose' | 'slate' }) {
    const tones = {
        blue: 'border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300',
        emerald: 'border-emerald-100 dark:border-emerald-800/60 bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300',
        amber: 'border-amber-100 dark:border-amber-800/60 bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300',
        rose: 'border-rose-100 dark:border-rose-800/60 bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300',
        slate: 'border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300',
    };
    return <span className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border ${tones[tone]}`}><Icon className="h-5 w-5" /></span>;
}

/** The title and sub-line next to an icon tile. */
export function RowTitle({ title, subtitle, note }: { title: ReactNode; subtitle?: ReactNode; note?: ReactNode }) {
    return (
        <div className="min-w-0">
            <p className="truncate font-semibold leading-snug text-slate-900 dark:text-slate-100 group-hover:text-primary">{title}</p>
            {subtitle && <p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">{subtitle}</p>}
            {note && <p className="mt-0.5 truncate text-xs text-slate-400">{note}</p>}
        </div>
    );
}

const pillTones: Record<string, [string, string]> = {
    slate: ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400'],
    blue: ['border-blue-200 dark:border-blue-800/60 bg-blue-50/70 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300', 'bg-blue-500'],
    emerald: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    amber: ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
    rose: ['border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300', 'bg-rose-500'],
};

export function Pill({ tone = 'slate', children }: { tone?: keyof typeof pillTones; children: ReactNode }) {
    const [box, dot] = pillTones[tone];
    return <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${box}`}><span className={`h-1.5 w-1.5 rounded-full ${dot}`} />{children}</span>;
}

/** A number cell: right-aligned on wide screens, label-and-value on phones. */
export function Metric({ label, children, right = true }: { label: string; children: ReactNode; right?: boolean }) {
    return (
        <div className={`flex justify-between text-sm ${right ? 'xl:block xl:text-right' : 'xl:block'}`}>
            <span className="text-slate-500 dark:text-slate-400 xl:hidden">{label}</span>
            <strong className="whitespace-nowrap font-semibold tabular-nums text-slate-900 dark:text-slate-100">{children}</strong>
        </div>
    );
}

/** Row buttons: always visible on phones, revealed on hover or focus on wide screens. */
export function RowActions({ children }: { children: ReactNode }) {
    return (
        <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
            {children}
        </div>
    );
}

export function EmptyList({ icon: Icon, title, description, action }: { icon: ComponentType<{ className?: string }>; title: string; description: string; action?: ReactNode }) {
    return (
        <div className="p-14 text-center">
            <Icon className="mx-auto mb-3 h-10 w-10 text-muted-foreground" />
            <p className="font-medium">{title}</p>
            <p className="mt-1 text-sm text-muted-foreground">{description}</p>
            {action}
        </div>
    );
}
