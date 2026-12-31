import { useState, useEffect } from 'react';
import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DatePicker } from '@/components/ui/date-picker';
import { FileText, ChevronDown, ChevronRight } from 'lucide-react';
import { AccountingReportDownloadMenu } from '@/components/accounting-report-download-menu';
import { formatDate, formatCurrency } from '@/utils/helpers';

import NoRecordsFound from '@/components/no-records-found';
import axios from 'axios';

interface JournalEntryItem {
    account_code: string;
    account_name: string;
    description: string;
    debit: number;
    credit: number;
}

interface JournalEntryData {
    id: number;
    journal_number: string;
    date: string;
    reference_type: string;
    description: string;
    created_by: string;
    type: string;
    source: string;
    document: { label: string; url: string | null } | null;
    total_debit: number;
    total_credit: number;
    status: string;
    approval_status: string;
    approval_label: string;
    approved_by: string;
    approved_at: string | null;
    is_balanced: boolean;
    items: JournalEntryItem[];
}

const approvalTone: Record<string, string> = {
    approved: 'text-emerald-700 dark:text-emerald-300',
    pending: 'text-amber-700 dark:text-amber-300',
};

interface JournalEntryProps {
    financialYear?: {
        year_start_date: string;
        year_end_date: string;
    }
}

export default function JournalEntry({ financialYear }: JournalEntryProps) {
    const { t } = useTranslation();
    const { auth } = usePage<any>().props;
    const [fromDate, setFromDate] = useState(financialYear?.year_start_date || '');
    const [toDate, setToDate] = useState(financialYear?.year_end_date || '');
    const [status, setStatus] = useState('');
    const [userId, setUserId] = useState('');
    const [type, setType] = useState('');
    const [source, setSource] = useState('');
    const [approval, setApproval] = useState('');
    const [options, setOptions] = useState<{ users: { id: number; name: string }[]; sources: string[] }>({ users: [], sources: [] });
    const [data, setData] = useState<JournalEntryData[]>([]);
    const [expandedRows, setExpandedRows] = useState<Set<number>>(new Set());
    const [loading, setLoading] = useState(false);

    // Only the filters that are set; " " is the "All" choice.
    const params = () => Object.fromEntries(
        Object.entries({ from_date: fromDate, to_date: toDate, status, user_id: userId, type, source, approval }).filter(([, value]) => value.trim() !== '')
    );

    const fetchData = async () => {
        setLoading(true);
        try {
            const response = await axios.get(route('double-entry.reports.journal-entry'), {
                params: params()
            });
            setData(response.data);
        } catch (error) {
            console.error('Error fetching journal entries:', error);
        } finally {
            setLoading(false);
        }
    };

    useEffect(() => {
        fetchData();
        axios.get(route('double-entry.reports.journal-entry.options'))
            .then((response) => setOptions(response.data))
            .catch((error) => console.error('Error fetching journal filters:', error));
    }, []);

    const toggleRow = (id: number) => {
        const newExpanded = new Set(expandedRows);
        if (newExpanded.has(id)) {
            newExpanded.delete(id);
        } else {
            newExpanded.add(id);
        }
        setExpandedRows(newExpanded);
    };

    const handleDownloadPDF = () => {
        const printUrl = route('double-entry.reports.journal-entry.print') +
            `?${new URLSearchParams({ ...params(), download: 'pdf' }).toString()}`;
        window.open(printUrl, '_blank');
    };

    const handleDownloadExcel = () => {
        window.location.href = route('double-entry.reports.journal-entry.excel') +
            `?${new URLSearchParams(params()).toString()}`;
    };

    const clearFilters = () => {
        setFromDate(financialYear?.year_start_date || '');
        setToDate(financialYear?.year_end_date || '');
        setStatus('');
        setUserId('');
        setType('');
        setSource('');
        setApproval('');
    };

    return (
        <Card className="shadow-sm">
            <CardContent className="p-3 sm:p-4 lg:p-6 border-b bg-gray-50/50 dark:bg-gray-800/50">
                <div className="flex flex-col sm:flex-row sm:items-end gap-3 sm:gap-4 flex-wrap">
                    <div className="w-full sm:w-44">
                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1 text-left rtl:text-right">{t('From Date')}</label>
                        <DatePicker
                            value={fromDate}
                            onChange={setFromDate}
                            placeholder={t('Select from date')}
                        />
                    </div>
                    <div className="w-full sm:w-44">
                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1 text-left rtl:text-right">{t('To Date')}</label>
                        <DatePicker
                            value={toDate}
                            onChange={setToDate}
                            placeholder={t('Select to date')}
                        />
                    </div>
                    <div className="w-full sm:w-44">
                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1 text-left rtl:text-right">{t('Status')}</label>
                        <Select value={status} onValueChange={setStatus}>
                            <SelectTrigger>
                                <SelectValue placeholder={t('All Status')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value=" ">{t('All Status')}</SelectItem>
                                <SelectItem value="posted">{t('Posted')}</SelectItem>
                                <SelectItem value="draft">{t('Draft')}</SelectItem>
                                <SelectItem value="reversed">{t('Reversed')}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="w-full sm:w-44">
                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1 text-left rtl:text-right">{t('User')}</label>
                        <Select value={userId} onValueChange={setUserId}>
                            <SelectTrigger>
                                <SelectValue placeholder={t('All Users')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value=" ">{t('All Users')}</SelectItem>
                                {options.users.map((user) => <SelectItem key={user.id} value={String(user.id)}>{user.name}</SelectItem>)}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="w-full sm:w-44">
                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1 text-left rtl:text-right">{t('Type')}</label>
                        <Select value={type} onValueChange={setType}>
                            <SelectTrigger>
                                <SelectValue placeholder={t('All Types')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value=" ">{t('All Types')}</SelectItem>
                                <SelectItem value="manual">{t('Manual')}</SelectItem>
                                <SelectItem value="automatic">{t('Automatic')}</SelectItem>
                                <SelectItem value="imported">{t('Imported')}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="w-full sm:w-44">
                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1 text-left rtl:text-right">{t('Source')}</label>
                        <Select value={source} onValueChange={setSource}>
                            <SelectTrigger>
                                <SelectValue placeholder={t('All Sources')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value=" ">{t('All Sources')}</SelectItem>
                                {options.sources.map((name) => <SelectItem key={name} value={name}>{t(name)}</SelectItem>)}
                            </SelectContent>
                        </Select>
                    </div>
                    <div className="w-full sm:w-44">
                        <label className="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1 text-left rtl:text-right">{t('Approval')}</label>
                        <Select value={approval} onValueChange={setApproval}>
                            <SelectTrigger>
                                <SelectValue placeholder={t('All')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value=" ">{t('All')}</SelectItem>
                                <SelectItem value="pending">{t('Pending approval')}</SelectItem>
                                <SelectItem value="approved">{t('Approved')}</SelectItem>
                                <SelectItem value="not_required">{t('Not required')}</SelectItem>
                                <SelectItem value="not_applicable">{t('Not applicable')}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div className="flex flex-wrap items-center gap-2 w-full sm:w-auto pt-1 sm:pt-0">
                        <Button onClick={fetchData} disabled={loading} size="sm" className="w-full sm:w-auto">
                            {loading ? t('Loading...') : t('Generate')}
                        </Button>
                        <Button variant="outline" onClick={clearFilters} size="sm" className="w-full sm:w-auto">{t('Clear')}</Button>
                        {data.length > 0 && auth.user?.permissions?.includes('print-journal-entry') && (
                            <AccountingReportDownloadMenu onPdf={handleDownloadPDF} onExcel={handleDownloadExcel} />
                        )}
                    </div>
                </div>
                <p className="mt-3 text-xs text-gray-500 dark:text-gray-400 text-left rtl:text-right">{t('Shows who created each journal and, when journal approval is used, who approved it. Automatic journals come from documents with their own approval, so manual approval does not apply to them.')}</p>
            </CardContent>

            <CardContent className="p-0">
                {data.length > 0 ? (
                    <div className="overflow-y-auto scrollbar-thin scrollbar-thumb-gray-400 scrollbar-track-gray-100 dark:scrollbar-thumb-gray-600 dark:scrollbar-track-gray-800 max-h-[60vh] w-full">
                        <div className="min-w-[1100px]">
                            <table className="w-full">
                                <thead className="bg-gray-100 dark:bg-gray-800 sticky top-0">
                                    <tr>
                                        <th className="px-4 py-3 text-left rtl:text-right text-sm font-semibold w-12"></th>
                                        <th className="px-4 py-3 text-left rtl:text-right text-sm font-semibold">{t('Journal #')}</th>
                                        <th className="px-4 py-3 text-left rtl:text-right text-sm font-semibold">{t('Date')}</th>
                                        <th className="px-4 py-3 text-left rtl:text-right text-sm font-semibold">{t('Reference')}</th>
                                        <th className="px-4 py-3 text-left rtl:text-right text-sm font-semibold">{t('Description')}</th>
                                        <th className="px-4 py-3 text-left rtl:text-right text-sm font-semibold">{t('Type')}</th>
                                        <th className="px-4 py-3 text-left rtl:text-right text-sm font-semibold">{t('Created By')}</th>
                                        <th className="px-4 py-3 text-left rtl:text-right text-sm font-semibold">{t('Approval')}</th>
                                        <th className="px-4 py-3 text-right rtl:text-left text-sm font-semibold">{t('Total Debit')}</th>
                                        <th className="px-4 py-3 text-right rtl:text-left text-sm font-semibold">{t('Total Credit')}</th>
                                        <th className="px-4 py-3 text-center text-sm font-semibold">{t('Status')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {data.map((entry) => (
                                        <>
                                            <tr key={entry.id} className="border-t dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-800 cursor-pointer" onClick={() => toggleRow(entry.id)}>
                                                <td className="px-4 py-3 text-sm text-center">
                                                    {expandedRows.has(entry.id) ? <ChevronDown className="h-4 w-4 inline-block" /> : <ChevronRight className="h-4 w-4 inline-block rtl:rotate-180" />}
                                                </td>
                                                <td className="px-4 py-3 text-sm font-medium text-left rtl:text-right">{entry.journal_number}</td>
                                                <td className="px-4 py-3 text-sm text-left rtl:text-right whitespace-nowrap">{formatDate(entry.date)}</td>
                                                <td className="px-4 py-3 text-sm text-left rtl:text-right">
                                                    {entry.document?.url ? (
                                                        <a href={entry.document.url} target="_blank" rel="noopener noreferrer" className="text-primary underline-offset-2 hover:underline" onClick={(e) => e.stopPropagation()}>
                                                            {entry.document.label}
                                                        </a>
                                                    ) : entry.document?.label || entry.reference_type}
                                                </td>
                                                <td className="px-4 py-3 text-sm text-left rtl:text-right">{entry.description}</td>
                                                <td className="px-4 py-3 text-sm text-left rtl:text-right whitespace-nowrap">{entry.type}</td>
                                                <td className="px-4 py-3 text-sm text-left rtl:text-right">{entry.created_by || '-'}</td>
                                                <td className="px-4 py-3 text-sm text-left rtl:text-right">
                                                    <span className={approvalTone[entry.approval_status] || 'text-muted-foreground'}>{entry.approval_label}</span>
                                                    {entry.approved_by && <p className="text-xs text-muted-foreground">{entry.approved_by}{entry.approved_at && `, ${entry.approved_at}`}</p>}
                                                </td>
                                                <td className="px-4 py-3 text-sm text-right rtl:text-left tabular-nums whitespace-nowrap">{formatCurrency(entry.total_debit)}</td>
                                                <td className="px-4 py-3 text-sm text-right rtl:text-left tabular-nums whitespace-nowrap">{formatCurrency(entry.total_credit)}</td>
                                                <td className="px-4 py-3 text-sm text-center">
                                                    <span className={`px-2 py-1 rounded-full text-sm ${
                                                        entry.status === 'posted' ? 'bg-green-100 dark:bg-green-950/40 text-green-800 dark:text-green-300' : entry.status === 'reversed' ? 'bg-slate-200 dark:bg-white/10 text-slate-700 dark:text-slate-300' : 'bg-yellow-100 dark:bg-yellow-950/40 text-yellow-800 dark:text-yellow-300'
                                                    }`}>
                                                        {t(entry.status === 'posted' ? 'Posted' : entry.status === 'reversed' ? 'Reversed' : 'Draft')}
                                                    </span>
                                                    {!entry.is_balanced && (
                                                        <span className="px-2 py-1 rounded-full text-sm bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300 ml-2 rtl:ml-0 rtl:mr-2">{t('Unbalanced')}</span>
                                                    )}
                                                </td>
                                            </tr>
                                            {expandedRows.has(entry.id) && (
                                                <tr>
                                                    <td colSpan={11} className="px-4 py-2 bg-gray-50 dark:bg-gray-800">
                                                        <table className="w-full">
                                                            <thead>
                                                                <tr className="text-xs text-gray-600 dark:text-gray-400">
                                                                    <th className="px-4 py-2 text-left rtl:text-right">{t('Account Code')}</th>
                                                                    <th className="px-4 py-2 text-left rtl:text-right">{t('Account Name')}</th>
                                                                    <th className="px-4 py-2 text-left rtl:text-right">{t('Description')}</th>
                                                                    <th className="px-4 py-2 text-right rtl:text-left">{t('Debit')}</th>
                                                                    <th className="px-4 py-2 text-right rtl:text-left">{t('Credit')}</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                {entry.items.map((item, idx) => (
                                                                    <tr key={idx} className="text-sm">
                                                                        <td className="px-4 py-2 text-left rtl:text-right font-mono whitespace-nowrap">{item.account_code}</td>
                                                                        <td className="px-4 py-2 text-left rtl:text-right">{item.account_name}</td>
                                                                        <td className="px-4 py-2 text-left rtl:text-right">{item.description}</td>
                                                                        <td className="px-4 py-2 text-right rtl:text-left tabular-nums whitespace-nowrap">{item.debit > 0 ? formatCurrency(item.debit) : '-'}</td>
                                                                        <td className="px-4 py-2 text-right rtl:text-left tabular-nums whitespace-nowrap">{item.credit > 0 ? formatCurrency(item.credit) : '-'}</td>
                                                                    </tr>
                                                                ))}
                                                            </tbody>
                                                        </table>
                                                    </td>
                                                </tr>
                                            )}
                                        </>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                ) : (
                    <NoRecordsFound
                        icon={FileText}
                        title={t('Journal Entry Report')}
                        description={t('Select date range to generate the report')}
                        className="h-auto py-12"
                    />
                )}
            </CardContent>
        </Card>
    );
}
