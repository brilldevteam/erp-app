import { useState } from 'react';
import type { FormEvent } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowRight, Download, FileSpreadsheet, FileText, FileType2, Lock, Search, UserSearch } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { EmptyList, FilterSelect, Pill } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Opt, useLocalName } from '../../Components/hra-kit';
import { DocPill } from '../../Components/hra-kit';
import { DateText } from '../../Components/DateText';
import { Notice } from '../../Components/leave-kit';
import { Money } from '../../Components/loan-kit';
import { Cell, CellValue, ReportChart, ReportChartCard, ReportColumn, ReportMeta, useReportTitle } from '../../Components/report-kit';

type Filters = {
    establishment_id: number | string | null; work_location_id: number | string | null; department_id: number | string | null;
    nationality_id: number | string | null; grade_id: number | string | null; date_from: string | null; date_to: string | null;
    q: string | null; employee_id: number | string | null;
};

interface Match { employee_id: number; employee_no: string | null; name: string | null }
interface Profile {
    employee_id: number;
    summary: Record<string, Cell>;
    documents: Array<{ code: string; name_en: string; name_ar: string | null; number: string | null; expiry_date: string | null; status: string }>;
    leave: { annual_balance: number | string | null } | null;
    loan_balance: number | string | null;
    exit_case: { id: number; exit_type: string; status: string; last_working_day: string | null } | null;
    link: { route: string; params: Record<string, number | string> };
}
interface Result {
    columns: ReportColumn[];
    rows: Array<Record<string, Cell>>;
    totals?: Record<string, Cell> | null;
    chart?: ReportChart | null;
    masked?: boolean;
    matches?: Match[];
    profile?: Profile | null;
}

interface Props {
    report: ReportMeta;
    reports: ReportMeta[];
    filters: Filters;
    result: Result;
    masked: boolean;
    options: { establishments: Opt[]; work_locations: Opt[]; nationalities: Opt[]; grades: Opt[]; departments: Array<{ id: number; name: string }> };
    permissions: { export: boolean; sensitive: boolean };
    [key: string]: unknown;
}

const str = (v: unknown) => (v === null || v === undefined ? '' : String(v));

/** Only the filters that are set, ready for a query string. */
function clean(values: Record<string, unknown>): Record<string, string> {
    const out: Record<string, string> = {};
    Object.entries(values).forEach(([k, v]) => { if (v !== null && v !== undefined && String(v).trim() !== '') out[k] = String(v).trim(); });
    return out;
}

function ReportTable({ result }: { result: Result }) {
    const { t } = useTranslation();
    const { columns, rows, totals } = result;
    if (!rows.length) {
        return <EmptyList icon={FileText} title={t('No rows')} description={t('Nothing matches these filters. Adjust the filters and apply again.')} />;
    }
    const align = (c: ReportColumn) => (c.type === 'text' ? 'text-start' : 'text-end');
    return (
        <div className="max-h-[70vh] overflow-auto rounded-2xl border bg-background shadow-sm">
            <table className="w-full min-w-max border-collapse text-sm">
                <thead>
                    <tr>
                        {columns.map(c => (
                            <th key={c.key} scope="col" className={`sticky top-0 z-10 whitespace-nowrap border-b bg-slate-50 px-3 py-2.5 text-xs font-semibold text-slate-600 dark:bg-slate-900 dark:text-slate-300 ${align(c)}`}>{t(c.label)}</th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row, i) => (
                        <tr key={i} className="border-b last:border-b-0 hover:bg-slate-50/70 dark:hover:bg-white/5">
                            {columns.map(c => <td key={c.key} className={`px-3 py-2 ${align(c)} ${c.type === 'text' ? '' : 'whitespace-nowrap'}`}><CellValue type={c.type} value={row[c.key]} /></td>)}
                        </tr>
                    ))}
                </tbody>
                {totals && (
                    <tfoot>
                        <tr>
                            {columns.map((c, i) => (
                                <td key={c.key} className={`sticky bottom-0 border-t bg-slate-50 px-3 py-2.5 font-semibold dark:bg-slate-900 ${align(c)}`}>
                                    {i === 0 && (totals[c.key] === null || totals[c.key] === undefined) ? t('Total') : <CellValue type={c.type} value={totals[c.key]} />}
                                </td>
                            ))}
                        </tr>
                    </tfoot>
                )}
            </table>
        </div>
    );
}

function ProfileCard({ profile }: { profile: Profile }) {
    const { t } = useTranslation();
    const name = useLocalName();
    const exit = profile.exit_case;
    const balance = profile.loan_balance;
    return (
        <section className="space-y-4 rounded-2xl border bg-background p-4 shadow-sm" aria-label={t('Employee profile')}>
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h2 className="text-sm font-semibold text-slate-700 dark:text-slate-300">{t('Employee profile')}</h2>
                <Button size="sm" variant="outline" asChild>
                    <Link href={route(profile.link.route, profile.link.params)}>{t('Open profile')}<ArrowRight className="ms-2 h-4 w-4 rtl:rotate-180" /></Link>
                </Button>
            </div>
            <dl className="grid gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-3">
                {Object.entries(profile.summary).map(([label, value]) => (
                    <div key={label} className="min-w-0">
                        <dt className="text-xs text-muted-foreground">{t(label)}</dt>
                        <dd className="mt-0.5 break-words text-sm font-medium"><CellValue type="text" value={value} /></dd>
                    </div>
                ))}
                <div>
                    <dt className="text-xs text-muted-foreground">{t('Annual leave balance')}</dt>
                    <dd className="mt-0.5 text-sm font-medium"><CellValue type="number" value={profile.leave?.annual_balance} /></dd>
                </div>
                <div>
                    <dt className="text-xs text-muted-foreground">{t('Loan balance')}</dt>
                    <dd className="mt-0.5 text-sm font-medium">{typeof balance === 'number' ? <Money value={balance} /> : <CellValue type="text" value={balance} />}</dd>
                </div>
                <div>
                    <dt className="text-xs text-muted-foreground">{t('Exit case')}</dt>
                    <dd className="mt-0.5 text-sm font-medium">
                        {exit ? (
                            <Link href={route('hra.exits.show', { case: exit.id })} className="underline-offset-2 hover:underline">
                                {exit.exit_type.replace(/_/g, ' ')} · {exit.status.replace(/_/g, ' ')}{exit.last_working_day ? <> · <DateText value={exit.last_working_day} /></> : null}
                            </Link>
                        ) : <span className="text-muted-foreground">{t('No exit case')}</span>}
                    </dd>
                </div>
            </dl>
            <div>
                <h3 className="mb-2 text-xs font-semibold text-muted-foreground">{t('Documents')}</h3>
                {profile.documents.length === 0 ? (
                    <p className="text-sm text-muted-foreground">{t('No documents')}</p>
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {profile.documents.map((d, i) => (
                            <li key={`${d.code}-${i}`} className="grid gap-1 px-3 py-2 text-sm sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_120px_auto] sm:items-center sm:gap-3">
                                <span className="font-medium">{name(d.name_en, d.name_ar)}</span>
                                <span className="tabular-nums text-muted-foreground" dir="ltr">{d.number || '-'}</span>
                                <DateText value={d.expiry_date} className="tabular-nums" />
                                <span><DocPill status={d.status} /></span>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </section>
    );
}

export default function Show() {
    const { t } = useTranslation();
    const { report, reports, filters, result, masked, options, permissions } = usePage<Props>().props;
    const name = useLocalName();
    const title = useReportTitle();
    useFlashMessages();

    const lookup = report.key === 'employee_lookup';
    const uses = (key: string) => report.filters.includes(key);
    const [draft, setDraft] = useState<Record<string, string>>({
        establishment_id: str(filters.establishment_id), work_location_id: str(filters.work_location_id), department_id: str(filters.department_id),
        nationality_id: str(filters.nationality_id), grade_id: str(filters.grade_id), date_from: str(filters.date_from), date_to: str(filters.date_to), q: str(filters.q),
    });
    const set = (key: string, value: string) => setDraft(d => ({ ...d, [key]: value }));

    const visit = (values: Record<string, unknown>) =>
        router.get(route('hra.reports.show', { report: report.key }), clean(values), { preserveState: true, preserveScroll: true });
    const apply = (e?: FormEvent) => { e?.preventDefault(); visit(draft); };
    const reset = () => {
        setDraft({ establishment_id: '', work_location_id: '', department_id: '', nationality_id: '', grade_id: '', date_from: '', date_to: '', q: '' });
        visit({});
    };

    const opt = (list: Opt[]) => list.map(o => [String(o.id), name(o.name_en, o.name_ar)] as [string, string]);
    const any = (label: string) => t('Any :name').replace(':name', label.toLowerCase());
    const exportHref = (format: string) => route('hra.reports.export', { report: report.key, format, ...clean(filters) });

    const rangeFilters = report.has_range && (uses('date_from') || uses('date_to'));
    const hasFilters = report.filters.length > 0;
    const hasAnyApplied = Object.keys(clean(filters)).length > 0;

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Reports'), url: route('hra.reports.index') }, { label: title(report) }]}
            pageTitle={title(report)}
            pageActions={permissions.export && !lookup ? (
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button size="sm" variant="outline"><Download className="me-2 h-4 w-4" />{t('Export')}</Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuItem asChild><a href={exportHref('xlsx')}><FileSpreadsheet className="me-2 h-4 w-4" />{t('Excel (.xlsx)')}</a></DropdownMenuItem>
                        <DropdownMenuItem asChild><a href={exportHref('csv')}><FileText className="me-2 h-4 w-4" />{t('CSV')}</a></DropdownMenuItem>
                        <DropdownMenuItem asChild><a href={exportHref('pdf')}><FileType2 className="me-2 h-4 w-4" />{t('PDF')}</a></DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            ) : undefined}
        >
            <Head title={title(report)} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <nav aria-label={t('Reports')} className="-mx-1 flex gap-2 overflow-x-auto px-1 pb-1">
                    {reports.map(r => (
                        <Link key={r.key} href={route('hra.reports.show', { report: r.key })} aria-current={r.key === report.key ? 'page' : undefined}
                            className={`whitespace-nowrap rounded-full border px-3 py-1.5 text-sm transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${r.key === report.key ? 'border-primary bg-primary text-primary-foreground' : 'bg-background text-muted-foreground hover:border-primary/40 hover:text-foreground'}`}>
                            {title(r)}
                        </Link>
                    ))}
                </nav>

                {(masked || result.masked) && (
                    <Notice tone="blue" icon={Lock}>{t('Money and identity numbers are hidden for your role. Figures that need them show ****.')}</Notice>
                )}

                {lookup ? (
                    <form onSubmit={apply} className="flex flex-col gap-2 sm:flex-row" role="search">
                        <div className="relative flex-1">
                            <Search className="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
                            <Input value={draft.q} onChange={e => set('q', e.target.value)} className="ps-9" aria-label={t('Search by employee number, name, QID or passport')}
                                placeholder={t('Search by employee number, name, QID or passport')} />
                        </div>
                        <Button type="submit">{t('Search')}</Button>
                    </form>
                ) : hasFilters && (
                    <form onSubmit={apply} className="space-y-3 rounded-2xl border bg-background p-4 shadow-sm" aria-label={t('Filters')}>
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            {uses('establishment_id') && <FilterSelect label={t('Establishment')} value={draft.establishment_id} anyLabel={any(t('Establishment'))} options={opt(options.establishments)} onChange={v => set('establishment_id', v)} />}
                            {uses('work_location_id') && <FilterSelect label={t('Work location')} value={draft.work_location_id} anyLabel={any(t('Work location'))} options={opt(options.work_locations)} onChange={v => set('work_location_id', v)} />}
                            {uses('department_id') && <FilterSelect label={t('Department')} value={draft.department_id} anyLabel={any(t('Department'))} options={options.departments.map(d => [String(d.id), d.name] as [string, string])} onChange={v => set('department_id', v)} />}
                            {uses('nationality_id') && <FilterSelect label={t('Nationality')} value={draft.nationality_id} anyLabel={any(t('Nationality'))} options={opt(options.nationalities)} onChange={v => set('nationality_id', v)} />}
                            {uses('grade_id') && <FilterSelect label={t('Grade')} value={draft.grade_id} anyLabel={any(t('Grade'))} options={opt(options.grades)} onChange={v => set('grade_id', v)} />}
                            {rangeFilters && (
                                <>
                                    <label className="space-y-1.5">
                                        <span className="text-xs font-medium text-muted-foreground">{t('From date')}</span>
                                        <Input type="date" value={draft.date_from} max={draft.date_to || undefined} onChange={e => set('date_from', e.target.value)} />
                                    </label>
                                    <label className="space-y-1.5">
                                        <span className="text-xs font-medium text-muted-foreground">{t('To date')}</span>
                                        <Input type="date" value={draft.date_to} min={draft.date_from || undefined} onChange={e => set('date_to', e.target.value)} />
                                    </label>
                                </>
                            )}
                            {uses('q') && (
                                <label className="space-y-1.5">
                                    <span className="text-xs font-medium text-muted-foreground">{t('Search')}</span>
                                    <Input value={draft.q} onChange={e => set('q', e.target.value)} placeholder={t('Name or number')} />
                                </label>
                            )}
                        </div>
                        <div className="flex flex-wrap justify-end gap-2">
                            <Button type="button" variant="ghost" className="text-muted-foreground" onClick={reset} disabled={!hasAnyApplied && Object.values(draft).every(v => !v)}>{t('Reset')}</Button>
                            <Button type="submit">{t('Apply')}</Button>
                        </div>
                    </form>
                )}

                {lookup ? (
                    <>
                        {(result.matches ?? []).length > 0 && (
                            <section className="space-y-2" aria-label={t('Matches')}>
                                <h2 className="text-sm font-semibold text-slate-700 dark:text-slate-300">{t('Matches')}</h2>
                                <ul className="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                                    {(result.matches ?? []).map(m => {
                                        const active = String(filters.employee_id ?? '') === String(m.employee_id);
                                        return (
                                            <li key={m.employee_id}>
                                                <Link href={route('hra.reports.show', { report: 'employee_lookup', ...clean({ q: filters.q, employee_id: m.employee_id }) })} preserveScroll
                                                    className={`flex items-center gap-3 rounded-xl border bg-background px-3 py-2.5 text-sm transition-colors hover:border-primary/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${active ? 'border-primary' : ''}`}>
                                                    <UserSearch className="h-4 w-4 shrink-0 text-muted-foreground" aria-hidden="true" />
                                                    <span className="min-w-0 flex-1 truncate font-medium">{m.name || '-'}</span>
                                                    <span className="tabular-nums text-xs text-muted-foreground" dir="ltr">{m.employee_no}</span>
                                                </Link>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </section>
                        )}
                        {result.profile ? <ProfileCard profile={result.profile} /> : (
                            (result.matches ?? []).length === 0 && (
                                <EmptyList icon={UserSearch} title={filters.q ? t('No employee found') : t('Find an employee')}
                                    description={filters.q ? t('Check the number, name, QID or passport and try again.') : t('Type an employee number, name, QID or passport above.')} />
                            )
                        )}
                    </>
                ) : (
                    <>
                        {result.chart && !masked && !result.masked && <ReportChartCard chart={result.chart} title={title(report)} />}
                        <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                            <Pill tone="slate">{t(':n rows').replace(':n', String(result.rows.length))}</Pill>
                            {filters.date_from && filters.date_to && <span><DateText value={filters.date_from} /> - <DateText value={filters.date_to} /></span>}
                        </div>
                        <ReportTable result={result} />
                    </>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
