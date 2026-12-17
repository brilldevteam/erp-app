import { useEffect, useRef, useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import axios from 'axios';
import { History, Info, Layers, ShieldCheck, X } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { AccountingReportDownloadMenu } from '@/components/accounting-report-download-menu';
import NoRecordsFound from '@/components/no-records-found';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { formatDateTime } from '@/utils/helpers';
import { ActionBadge, AuditRow } from './ActionBadge';
import AuditRecordDialog, { AuditRecord } from './AuditRecordDialog';

interface Option {
    value: string;
    label: string;
}

interface PageProps {
    users: Option[];
    types: Option[];
    actions: Option[];
    sources: Option[];
    seesSalaries: boolean;
    [key: string]: unknown;
}

interface Filters {
    from: string;
    to: string;
    user_id: string;
    type: string;
    action: string;
    number: string;
    source: string;
}

/** The history of one record, or everything of one import or request. It replaces the filters. */
interface Focus {
    title: string;
    params: Record<string, string | number>;
}

interface PageInfo {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number;
    to: number;
}

const ALL = 'all';
const timezone = Intl.DateTimeFormat().resolvedOptions().timeZone;

const day = (offset: number) => {
    const date = new Date();
    date.setDate(date.getDate() + offset);
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
};

const defaults = (): Filters => ({ from: day(-29), to: day(0), user_id: ALL, type: ALL, action: ALL, number: '', source: ALL });

const label = 'block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1 text-left rtl:text-right';
const head = 'px-3 py-2.5 text-xs font-semibold text-left rtl:text-right whitespace-nowrap';
const cell = 'px-3 py-2.5 text-sm text-left rtl:text-right align-top';

export default function Index() {
    const { t } = useTranslation();
    const { props } = usePage<PageProps>();
    const { users, types, actions, sources, seesSalaries } = props;
    const [filters, setFilters] = useState<Filters>(defaults);
    const [applied, setApplied] = useState<Filters>(filters);
    const [focus, setFocus] = useState<Focus | null>(null);
    const [page, setPage] = useState(1);
    const [rows, setRows] = useState<AuditRow[]>([]);
    const [pagination, setPagination] = useState<PageInfo | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [openId, setOpenId] = useState<number | null>(null);
    const lastRequest = useRef(0);

    const params = (): Record<string, string | number> => ({
        timezone,
        ...(focus ? focus.params : Object.fromEntries(Object.entries(applied).filter(([, value]) => value !== '' && value !== ALL))),
    });

    useEffect(() => {
        // A slow answer for earlier filters must not replace a newer one.
        const request = ++lastRequest.current;
        setLoading(true);
        setError('');
        axios.get(route('double-entry.audit-trail.list'), { params: { ...params(), page } })
            .then((response) => {
                if (request !== lastRequest.current) return;
                setRows(response.data.rows);
                setPagination(response.data.pagination);
            })
            .catch((requestError) => {
                if (request !== lastRequest.current) return;
                setRows([]);
                setPagination(null);
                setError(requestError?.response?.data?.message || t('The audit trail could not be loaded.'));
            })
            .finally(() => {
                if (request === lastRequest.current) setLoading(false);
            });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [applied, focus, page]);

    const change = (key: keyof Filters, value: string) => setFilters((current) => ({ ...current, [key]: value }));

    const apply = (next: Filters) => {
        setFilters(next);
        setApplied({ ...next });
        setFocus(null);
        setPage(1);
    };

    const show = (next: Focus | null) => {
        setOpenId(null);
        setFocus(next);
        setPage(1);
    };

    const showHistory = (record: AuditRecord) => show({
        title: `${t('History')}: ${record.type} ${record.number || ''}`.trim(),
        params: { type: record.document_type, document_id: record.document_id },
    });

    const showBatch = (record: AuditRecord) => show({
        title: t('Same import or request'),
        params: { batch_id: record.batch_id },
    });

    const query = () => new URLSearchParams(params() as Record<string, string>).toString();

    const selects: { key: keyof Filters; label: string; options: Option[] }[] = [
        { key: 'user_id', label: t('User'), options: users },
        { key: 'type', label: t('Record Type'), options: types },
        { key: 'action', label: t('Action'), options: actions },
        { key: 'source', label: t('Source'), options: sources },
    ];

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Accounting') }, { label: t('Reports') }, { label: t('Audit Trail') }]}
            pageTitle={t('Audit Trail')}
        >
            <Head title={t('Audit Trail')} />

            <Card className="shadow-sm">
                <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-gray-50/50 dark:bg-gray-800/50">
                    <form
                        className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4 items-end"
                        onSubmit={(event) => {
                            event.preventDefault();
                            apply(filters);
                        }}
                    >
                        <div>
                            <label className={label}>{t('From Date')}</label>
                            <DatePicker value={filters.from} onChange={(value) => change('from', value)} placeholder={t('Select from date')} />
                        </div>
                        <div>
                            <label className={label}>{t('To Date')}</label>
                            <DatePicker value={filters.to} onChange={(value) => change('to', value)} placeholder={t('Select to date')} />
                        </div>
                        {selects.map((select) => (
                            <div key={select.key}>
                                <label className={label} htmlFor={`audit-${select.key}`}>{select.label}</label>
                                <Select value={filters[select.key]} onValueChange={(value) => change(select.key, value)}>
                                    <SelectTrigger id={`audit-${select.key}`}><SelectValue /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value={ALL}>{t('All')}</SelectItem>
                                        {select.options.map((option) => <SelectItem key={option.value} value={option.value}>{option.label}</SelectItem>)}
                                    </SelectContent>
                                </Select>
                            </div>
                        ))}
                        <div>
                            <label className={label} htmlFor="audit-number">{t('Number or Name')}</label>
                            <Input id="audit-number" value={filters.number} maxLength={100} onChange={(event) => change('number', event.target.value)} />
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <Button type="submit" size="sm" disabled={loading}>{loading ? t('Loading...') : t('Generate')}</Button>
                            <Button type="button" size="sm" variant="outline" onClick={() => apply(defaults())}>{t('Clear')}</Button>
                            {rows.length > 0 && (
                                <AccountingReportDownloadMenu
                                    onPdf={() => window.open(`${route('double-entry.audit-trail.print')}?${query()}&download=pdf`, '_blank')}
                                    onExcel={() => { window.location.href = `${route('double-entry.audit-trail.excel')}?${query()}`; }}
                                />
                            )}
                        </div>
                    </form>
                </CardContent>

                <CardContent className="p-0">
                    {!seesSalaries && (
                        <p className="flex items-start gap-2 px-4 py-3 text-sm border-b dark:border-gray-700 text-muted-foreground">
                            <Info className="h-4 w-4 mt-0.5 shrink-0" />
                            {t('Salary and payroll records are not shown, because you do not have the permission for payroll.')}
                        </p>
                    )}
                    {focus && (
                        <div className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b dark:border-gray-700 bg-primary/5">
                            <span className="flex items-center gap-2 text-sm font-medium">
                                {focus.params.batch_id ? <Layers className="h-4 w-4" /> : <History className="h-4 w-4" />}
                                {focus.title}
                            </span>
                            <Button size="sm" variant="outline" onClick={() => show(null)}>
                                <X className="h-4 w-4 me-1" />{t('Back to all records')}
                            </Button>
                        </div>
                    )}
                    {error && <p className="p-4 text-sm text-red-600 dark:text-red-400">{error}</p>}

                    {rows.length > 0 && (
                        <div className={`overflow-auto max-h-[65vh] w-full ${loading ? 'opacity-60' : ''}`}>
                            <table className="w-full min-w-[820px]">
                                <thead className="bg-gray-100 dark:bg-gray-800 sticky top-0 z-10">
                                    <tr>
                                        <th className={head}>{t('Date and Time')}</th>
                                        <th className={head}>{t('User')}</th>
                                        <th className={head}>{t('Record Type')}</th>
                                        <th className={head}>{t('Number or Name')}</th>
                                        <th className={head}>{t('Action')}</th>
                                        <th className={head}>{t('Source')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {rows.map((row) => (
                                        <tr
                                            key={row.id}
                                            className="border-t dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-800/50 cursor-pointer"
                                            onClick={() => setOpenId(row.id)}
                                        >
                                            <td className={`${cell} whitespace-nowrap`}>
                                                <button type="button" className="text-primary hover:underline">
                                                    <bdi>{formatDateTime(row.at, props)}</bdi>
                                                </button>
                                            </td>
                                            <td className={cell}>
                                                <bdi>{row.user}</bdi>
                                                {row.acting && <span className="block text-xs text-muted-foreground">{row.acting}</span>}
                                            </td>
                                            <td className={cell}>{row.type}</td>
                                            <td className={`${cell} break-words max-w-xs`}><bdi>{row.number || '-'}</bdi></td>
                                            <td className={cell}><ActionBadge action={row.action_key} label={row.action} /></td>
                                            <td className={cell}>{row.source}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                    {rows.length === 0 && !error && (
                        <NoRecordsFound
                            icon={ShieldCheck}
                            title={loading ? t('Loading...') : t('No records for the selected filters.')}
                            description={loading ? '' : t('Changes made before the audit trail was switched on are not in it.')}
                            className="h-auto py-12"
                        />
                    )}
                    {pagination && rows.length > 0 && (
                        <div className="px-4 py-3 border-t dark:border-gray-700">
                            <Pagination data={pagination} onPageChange={setPage} />
                        </div>
                    )}
                </CardContent>
            </Card>

            <AuditRecordDialog id={openId} onClose={() => setOpenId(null)} onHistory={showHistory} onBatch={showBatch} />
        </AuthenticatedLayout>
    );
}
