import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import axios from 'axios';
import { ArrowLeft, ExternalLink } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { formatCurrency, formatDate } from '@/utils/helpers';

/** The report's own instruction for a figure; it is sent back as it came. */
export type DrillInstruction = Record<string, string | number | null>;

export interface DrillTarget {
    title: string;
    drill?: DrillInstruction;
    journalId?: number;
}

interface SourceDocument {
    label: string;
    url: string | null;
}

interface DrillList {
    kind: 'ledger' | 'documents';
    total: number;
    opening: number;
    count: number;
    page: number;
    last_page: number;
    rows: any[];
}

interface JournalDetail {
    id: number;
    number: string;
    date: string;
    description: string | null;
    reference: string | null;
    status: string;
    type: string;
    created_by: string;
    source: SourceDocument | null;
    total_debit: number;
    total_credit: number;
    items: { account: string; description: string | null; debit: number; credit: number }[];
}

const linkClass = 'text-primary underline-offset-2 hover:underline focus-visible:underline';
const head = 'px-3 py-2 text-sm font-semibold text-left rtl:text-right whitespace-nowrap';
const headAmount = 'px-3 py-2 text-sm font-semibold text-right rtl:text-left whitespace-nowrap';
const cell = 'px-3 py-2 text-sm text-left rtl:text-right align-top';
const cellAmount = 'px-3 py-2 text-sm text-right rtl:text-left tabular-nums whitespace-nowrap align-top';

const DocumentLink = ({ source }: { source: SourceDocument | null }) => {
    if (!source) return <>-</>;
    if (!source.url) return <>{source.label}</>;
    return (
        <a href={source.url} target="_blank" rel="noopener noreferrer" className={`inline-flex items-center gap-1 ${linkClass}`}>
            {source.label}<ExternalLink className="h-3 w-3 shrink-0" />
        </a>
    );
};

/** From a figure to its ledger lines or documents, then to the journal, then to the source document. */
export default function DrillDownDialog({ target, onClose }: { target: DrillTarget | null; onClose: () => void }) {
    const { t } = useTranslation();
    const [page, setPage] = useState(1);
    const [list, setList] = useState<DrillList | null>(null);
    const [journalId, setJournalId] = useState<number | null>(null);
    const [journal, setJournal] = useState<JournalDetail | null>(null);
    const [error, setError] = useState('');

    useEffect(() => {
        setPage(1);
        setList(null);
        setJournal(null);
        setJournalId(target?.journalId ?? null);
        setError('');
    }, [target]);

    useEffect(() => {
        if (!target?.drill) return;
        let current = true;
        setError('');
        const params = Object.fromEntries(Object.entries({ ...target.drill, page }).filter(([, value]) => value !== null));
        axios.get(route('double-entry.reports.drill'), { params })
            .then((response) => current && setList(response.data))
            .catch((requestError) => current && setError(requestError?.response?.data?.message || t('The detail could not be loaded.')));
        return () => { current = false; };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [target, page]);

    useEffect(() => {
        setJournal(null);
        if (!journalId) return;
        let current = true;
        setError('');
        axios.get(route('double-entry.reports.drill.journal', journalId))
            .then((response) => current && setJournal(response.data))
            .catch((requestError) => current && setError(requestError?.response?.data?.message || t('The detail could not be loaded.')));
        return () => { current = false; };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [journalId]);

    const loading = !error && (journalId ? !journal : !list);

    return (
        <Dialog open={!!target} onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-w-5xl w-[95vw]">
                <DialogHeader className="px-4 sm:px-6 py-4 border-b dark:border-gray-700 text-left rtl:text-right">
                    <DialogTitle className="pe-8">{journalId && journal ? `${t('Journal')} ${journal.number}` : target?.title}</DialogTitle>
                    <DialogDescription>
                        {journalId ? t('All lines of this journal and the document it came from.') : t('These records add up to the figure you clicked.')}
                    </DialogDescription>
                </DialogHeader>

                <div className="overflow-auto max-h-[58vh] !p-0">
                    {error && <p className="p-4 text-sm text-red-600 dark:text-red-400">{error}</p>}
                    {loading && <p className="p-8 text-center text-sm text-muted-foreground">{t('Loading...')}</p>}

                    {journalId && journal && (
                        <div className="p-4 sm:p-6 space-y-4">
                            <dl className="grid grid-cols-2 md:grid-cols-3 gap-3 text-sm text-left rtl:text-right">
                                <div><dt className="text-muted-foreground">{t('Date')}</dt><dd>{formatDate(journal.date)}</dd></div>
                                <div><dt className="text-muted-foreground">{t('Type')}</dt><dd>{journal.type}</dd></div>
                                <div><dt className="text-muted-foreground">{t('Status')}</dt><dd>{t(journal.status.charAt(0).toUpperCase() + journal.status.slice(1))}</dd></div>
                                <div><dt className="text-muted-foreground">{t('Created By')}</dt><dd>{journal.created_by || '-'}</dd></div>
                                <div>
                                    <dt className="text-muted-foreground">{t('Source Document')}</dt>
                                    <dd><DocumentLink source={journal.source} />{!journal.source?.url && <span className="block text-xs text-muted-foreground">{t('No page to open for this source.')}</span>}</dd>
                                </div>
                                <div className="col-span-2 md:col-span-1"><dt className="text-muted-foreground">{t('Description')}</dt><dd className="break-words">{journal.description || '-'}</dd></div>
                            </dl>
                            <div className="overflow-x-auto border rounded-lg dark:border-gray-700">
                                <table className="w-full min-w-[560px]">
                                    <thead className="bg-gray-100 dark:bg-gray-800">
                                        <tr><th className={head}>{t('Account')}</th><th className={head}>{t('Description')}</th><th className={headAmount}>{t('Debit')}</th><th className={headAmount}>{t('Credit')}</th></tr>
                                    </thead>
                                    <tbody>
                                        {journal.items.map((item, index) => (
                                            <tr key={index} className="border-t dark:border-gray-700">
                                                <td className={cell}>{item.account}</td>
                                                <td className={cell}>{item.description}</td>
                                                <td className={cellAmount}>{item.debit ? formatCurrency(item.debit) : '-'}</td>
                                                <td className={cellAmount}>{item.credit ? formatCurrency(item.credit) : '-'}</td>
                                            </tr>
                                        ))}
                                        <tr className="border-t-2 border-gray-800 dark:border-gray-400 font-semibold">
                                            <td className={cell} colSpan={2}>{t('Total')}</td>
                                            <td className={cellAmount}>{formatCurrency(journal.total_debit)}</td>
                                            <td className={cellAmount}>{formatCurrency(journal.total_credit)}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    )}

                    {!journalId && list && (
                        <table className="w-full min-w-[760px]">
                            <thead className="bg-gray-100 dark:bg-gray-800 sticky top-0">
                                {list.kind === 'ledger' ? (
                                    <tr>
                                        <th className={head}>{t('Date')}</th><th className={head}>{t('Journal #')}</th><th className={head}>{t('Account')}</th>
                                        <th className={head}>{t('Description')}</th><th className={head}>{t('Source Document')}</th><th className={headAmount}>{t('Amount')}</th>
                                    </tr>
                                ) : (
                                    <tr>
                                        <th className={head}>{t('Date')}</th><th className={head}>{t('Number')}</th><th className={head}>{t('Name')}</th>
                                        <th className={head}>{t('Status')}</th><th className={headAmount}>{t('Amount')}</th>
                                    </tr>
                                )}
                            </thead>
                            <tbody>
                                {list.rows.length === 0 && (
                                    <tr><td colSpan={6} className="p-8 text-center text-sm text-muted-foreground">{t('No records for the selected filters.')}</td></tr>
                                )}
                                {list.rows.map((row, index) => (
                                    <tr key={index} className="border-t dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                        <td className={`${cell} whitespace-nowrap`}>{row.date ? formatDate(row.date) : '-'}</td>
                                        {list.kind === 'ledger' ? (
                                            <>
                                                <td className={`${cell} whitespace-nowrap`}>
                                                    <button type="button" className={linkClass} onClick={() => setJournalId(row.journal_id)}>{row.number || `JE-${row.journal_id}`}</button>
                                                </td>
                                                <td className={cell}>{row.account}</td>
                                                <td className={cell}>{row.description}</td>
                                                <td className={cell}><DocumentLink source={row.source} /></td>
                                            </>
                                        ) : (
                                            <>
                                                <td className={`${cell} whitespace-nowrap`}><DocumentLink source={{ label: row.number || '-', url: row.url }} /></td>
                                                <td className={cell}>{row.party || '-'}</td>
                                                <td className={cell}>{t(row.status)}</td>
                                            </>
                                        )}
                                        <td className={`${cellAmount} ${row.amount < 0 ? 'text-red-600 dark:text-red-400' : ''}`}>{formatCurrency(row.amount)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </div>

                <div className="!py-3 border-t dark:border-gray-700 flex flex-wrap items-center justify-between gap-3 text-sm">
                    {journalId ? (
                        target?.drill
                            ? <Button variant="outline" size="sm" onClick={() => setJournalId(null)}><ArrowLeft className="h-4 w-4 rtl:rotate-180" />{t('Back to the list')}</Button>
                            : <span />
                    ) : list && (
                        <>
                            <div className="space-y-0.5">
                                {list.opening !== 0 && <p className="text-muted-foreground">{t('Opening Balance')}: <span className="tabular-nums">{formatCurrency(list.opening)}</span></p>}
                                <p className="font-semibold">{t('Total')}: <span className="tabular-nums">{formatCurrency(list.total)}</span> <span className="font-normal text-muted-foreground">({list.count} {t('records')})</span></p>
                            </div>
                            {list.last_page > 1 && (
                                <div className="flex items-center gap-2">
                                    <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage(page - 1)}>{t('Previous')}</Button>
                                    <span className="tabular-nums" dir="ltr">{list.page} / {list.last_page}</span>
                                    <Button variant="outline" size="sm" disabled={page >= list.last_page} onClick={() => setPage(page + 1)}>{t('Next')}</Button>
                                </div>
                            )}
                        </>
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}
