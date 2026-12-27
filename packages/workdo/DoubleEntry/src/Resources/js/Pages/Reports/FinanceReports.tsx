import { useEffect, useMemo, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import axios from 'axios';
import { router } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { DatePicker } from '@/components/ui/date-picker';
import { Select, SelectContent, SelectGroup, SelectItem, SelectLabel, SelectTrigger, SelectValue } from '@/components/ui/select';
import { AccountingReportDownloadMenu } from '@/components/accounting-report-download-menu';
import NoRecordsFound from '@/components/no-records-found';
import { FinanceReportData, FinanceReportTable, FinanceReportSummary } from './FinanceReportTable';
import DrillDownDialog, { DrillTarget } from './DrillDownDialog';

interface CatalogueItem {
    key: string;
    title: string;
    section: string;
    section_label: string;
    filters: 'period' | 'as_of' | 'none';
    cost_centres?: boolean;
}

interface CostCentreOption { id: number; code: string; name: string; is_active: boolean }

/** A report with a page of its own. */
interface ReportPage {
    title: string;
    section_label: string;
    url: string;
}

interface FinanceReportsProps {
    financialYear?: {
        year_start_date: string;
        year_end_date: string;
    };
}

const today = () => new Date().toISOString().slice(0, 10);

export default function FinanceReports({ financialYear }: FinanceReportsProps) {
    const { t } = useTranslation();
    const [catalogue, setCatalogue] = useState<CatalogueItem[]>([]);
    const [costCentres, setCostCentres] = useState<CostCentreOption[]>([]);
    const [costCentre, setCostCentre] = useState('none');
    const [pages, setPages] = useState<ReportPage[]>([]);
    const [reportKey, setReportKey] = useState('');
    const [fromDate, setFromDate] = useState(financialYear?.year_start_date || '');
    const [toDate, setToDate] = useState(financialYear?.year_end_date || '');
    const [asOfDate, setAsOfDate] = useState(today());
    const [data, setData] = useState<FinanceReportData | null>(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [drillTarget, setDrillTarget] = useState<DrillTarget | null>(null);

    useEffect(() => {
        axios.get(route('double-entry.reports.finance.catalogue')).then((response) => {
            const reports: CatalogueItem[] = response.data.reports || [];
            setCatalogue(reports);
            setCostCentres(response.data.cost_centres || []);
            setPages(response.data.pages || []);
            if (reports.length) setReportKey(reports[0].key);
        });
    }, []);

    const selected = catalogue.find((report) => report.key === reportKey);
    const sections = useMemo(() => {
        const grouped: { label: string; reports: CatalogueItem[] }[] = [];
        catalogue.forEach((report) => {
            let group = grouped.find((item) => item.label === report.section_label);
            if (!group) {
                group = { label: report.section_label, reports: [] };
                grouped.push(group);
            }
            group.reports.push(report);
        });
        return grouped;
    }, [catalogue]);

    const params = () => {
        if (selected?.filters === 'period') return { from_date: fromDate, to_date: toDate, ...(selected.cost_centres ? { cost_centre: costCentre } : {}) };
        if (selected?.filters === 'as_of') return { as_of_date: asOfDate };
        return {};
    };

    const query = () => new URLSearchParams(params() as Record<string, string>).toString();

    const lastRequest = useRef(0);

    const fetchData = async (key = reportKey) => {
        if (!key) return;
        // A slow answer for an earlier choice must not replace the report chosen after it.
        const request = ++lastRequest.current;
        setLoading(true);
        setError('');
        try {
            const response = await axios.get(route('double-entry.reports.finance.show', { report: key }), { params: params() });
            if (request === lastRequest.current) setData(response.data);
        } catch (requestError: any) {
            if (request !== lastRequest.current) return;
            setData(null);
            setError(requestError?.response?.data?.message || t('The report could not be generated.'));
        } finally {
            if (request === lastRequest.current) setLoading(false);
        }
    };

    useEffect(() => {
        setData(null);
        if (reportKey) fetchData(reportKey);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [reportKey]);

    const clearFilters = () => {
        setFromDate(financialYear?.year_start_date || '');
        setToDate(financialYear?.year_end_date || '');
        setAsOfDate(today());
        setCostCentre('none');
    };

    const handleDownloadPDF = () => {
        const separator = query() ? '&' : '';
        window.open(route('double-entry.reports.finance.print', { report: reportKey }) + `?${query()}${separator}download=pdf`, '_blank');
    };

    const handleDownloadExcel = () => {
        window.location.href = route('double-entry.reports.finance.excel', { report: reportKey }) + (query() ? `?${query()}` : '');
    };

    return (
        <Card className="shadow-sm">
            <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-gray-50/50 dark:bg-gray-800/50">
                <div className="flex flex-col sm:flex-row sm:items-end gap-3 sm:gap-4 flex-wrap">
                    <div className="w-full sm:w-80">
                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1 text-left rtl:text-right">{t('Report')}</label>
                        <Select value={reportKey} onValueChange={(value) => pages.some((page) => page.url === value) ? router.visit(value) : setReportKey(value)}>
                            <SelectTrigger>
                                <SelectValue placeholder={t('Select report')} />
                            </SelectTrigger>
                            <SelectContent>
                                {sections.map((section) => (
                                    <SelectGroup key={section.label}>
                                        <SelectLabel>{section.label}</SelectLabel>
                                        {section.reports.map((report) => (
                                            <SelectItem key={report.key} value={report.key}>{report.title}</SelectItem>
                                        ))}
                                        {pages.filter((page) => page.section_label === section.label).map((page) => (
                                            <SelectItem key={page.url} value={page.url}>{page.title}</SelectItem>
                                        ))}
                                    </SelectGroup>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                    {selected?.filters === 'period' && (
                        <>
                            <div className="w-full sm:w-44">
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1 text-left rtl:text-right">{t('From Date')}</label>
                                <DatePicker value={fromDate} onChange={setFromDate} placeholder={t('Select from date')} />
                            </div>
                            <div className="w-full sm:w-44">
                                <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1 text-left rtl:text-right">{t('To Date')}</label>
                                <DatePicker value={toDate} onChange={setToDate} placeholder={t('Select to date')} />
                            </div>
                        </>
                    )}
                    {selected?.filters === 'as_of' && (
                        <div className="w-full sm:w-44">
                            <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1 text-left rtl:text-right">{t('As of Date')}</label>
                            <DatePicker value={asOfDate} onChange={setAsOfDate} placeholder={t('Select date')} />
                        </div>
                    )}
                    {selected?.cost_centres && (
                        <div className="w-full sm:w-56">
                            <label className="block text-sm font-medium mb-1">{t('Cost Centre')}</label>
                            <Select value={costCentre} onValueChange={setCostCentre}>
                                <SelectTrigger><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">{t('Not assigned')}</SelectItem>
                                    {costCentres.map((centre) => <SelectItem key={centre.id} value={String(centre.id)}>{centre.code} - {centre.name}{centre.is_active ? '' : ` (${t('Inactive')})`}</SelectItem>)}
                                </SelectContent>
                            </Select>
                        </div>
                    )}
                    <div className="flex flex-wrap items-center gap-2 w-full sm:w-auto pt-1 sm:pt-0">
                        <Button onClick={() => fetchData()} disabled={!reportKey || loading} size="sm" className="w-full sm:w-auto">
                            {loading ? t('Loading...') : t('Generate')}
                        </Button>
                        {selected?.filters !== 'none' && (
                            <Button variant="outline" onClick={clearFilters} size="sm" className="w-full sm:w-auto">{t('Clear')}</Button>
                        )}
                        {data && <AccountingReportDownloadMenu onPdf={handleDownloadPDF} onExcel={handleDownloadExcel} />}
                    </div>
                </div>
            </CardContent>

            <CardContent className="p-0">
                {error && <p className="p-4 text-sm text-red-600 dark:text-red-400">{error}</p>}
                {data ? (
                    <>
                        <div className="p-4 bg-gray-50 dark:bg-gray-800 border-b dark:border-gray-700 text-left rtl:text-right">
                            <h3 className="font-semibold text-lg">{data.title}</h3>
                            <p className="text-sm text-gray-600 dark:text-gray-400 mt-1">{data.period}</p>
                        </div>
                        <FinanceReportSummary data={data} onDrill={setDrillTarget} />
                        <div className="overflow-auto max-h-[65vh] w-full">
                            <FinanceReportTable data={data} onDrill={setDrillTarget} />
                        </div>
                        {data.notes.length > 0 && (
                            <ul className="p-4 border-t dark:border-gray-700 text-xs text-gray-500 dark:text-gray-400 space-y-1 list-disc ps-8">
                                {data.notes.map((note, index) => <li key={index}>{note}</li>)}
                            </ul>
                        )}
                    </>
                ) : (
                    !error && (
                        <NoRecordsFound
                            icon={FileText}
                            title={selected?.title || t('Finance Reports')}
                            description={loading ? t('Loading...') : t('Choose a report and press Generate')}
                            className="h-auto py-12"
                        />
                    )
                )}
            </CardContent>
            <DrillDownDialog target={drillTarget} onClose={() => setDrillTarget(null)} />
        </Card>
    );
}
