import { useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import axios from 'axios';
import { History, Layers } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { formatDateTime } from '@/utils/helpers';
import { ActionBadge, AuditRow } from './ActionBadge';

interface ValueChange {
    field: string;
    label: string;
    kind: 'value';
    old: string | null;
    new: string | null;
}

interface SetChange {
    field: string;
    label: string;
    kind: 'set';
    removed: string[];
    added: string[];
}

interface LinesChange {
    field: string;
    label: string;
    kind: 'lines';
    columns: string[];
    rows: { state: 'same' | 'removed' | 'added'; cells: (string | null)[] }[];
}

export interface AuditRecord extends AuditRow {
    document_type: string;
    document_id: number;
    batch_id: string;
    batch_count: number;
    has_old: boolean;
    has_new: boolean;
    changes: (ValueChange | SetChange | LinesChange)[];
}

interface Props {
    id: number | null;
    onClose: () => void;
    onHistory: (record: AuditRecord) => void;
    onBatch: (record: AuditRecord) => void;
}

const head = 'px-3 py-2 text-xs font-semibold text-left rtl:text-right';
const cell = 'px-3 py-2 text-sm text-left rtl:text-right align-top break-words whitespace-pre-line';
const oldColor = 'bg-red-50 dark:bg-red-900/20';
const newColor = 'bg-green-50 dark:bg-green-900/20';

export default function AuditRecordDialog({ id, onClose, onHistory, onBatch }: Props) {
    const { t } = useTranslation();
    const { props } = usePage();
    const [record, setRecord] = useState<AuditRecord | null>(null);
    const [error, setError] = useState('');

    useEffect(() => {
        setRecord(null);
        setError('');
        if (!id) return;
        let current = true;
        axios.get(route('double-entry.audit-trail.show', { id }))
            .then((response) => { if (current) setRecord(response.data); })
            .catch(() => { if (current) setError(t('This record could not be opened.')); });
        return () => { current = false; };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [id]);

    // A new or a deleted record has only one side.
    const both = record ? record.has_old && record.has_new : true;
    const single = record?.has_new ? 'new' : 'old';
    const fields = (record?.changes ?? []).filter((change) => change.kind !== 'lines') as (ValueChange | SetChange)[];
    const lines = (record?.changes ?? []).filter((change) => change.kind === 'lines') as LinesChange[];

    const side = (change: ValueChange | SetChange, which: 'old' | 'new') => {
        if (change.kind === 'value') return change[which] || '-';
        return (which === 'old' ? change.removed : change.added).join(', ') || '-';
    };

    const stateLabel = { same: t('Not changed'), removed: t('Before'), added: t('After') };
    const stateColor = { same: '', removed: oldColor, added: newColor };

    return (
        <Dialog open={id !== null} onOpenChange={(open) => { if (!open) onClose(); }}>
            <DialogContent className="max-w-5xl max-h-[90vh] flex flex-col">
                <DialogHeader>
                    <DialogTitle className="text-left rtl:text-right">
                        {record ? <>{record.type} <bdi>{record.number}</bdi></> : t('Audit Trail')}
                    </DialogTitle>
                    <DialogDescription asChild>
                        <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-left rtl:text-right">
                            {record && (
                                <>
                                    <ActionBadge action={record.action_key} label={record.action} />
                                    <bdi>{formatDateTime(record.at, props)}</bdi>
                                    <span><bdi>{record.user}</bdi>{record.acting && ` (${record.acting})`}</span>
                                    <span>{t('Source')}: {record.source}</span>
                                </>
                            )}
                        </div>
                    </DialogDescription>
                </DialogHeader>

                <div className="overflow-auto flex-1 space-y-4">
                    {error && <p className="text-sm text-red-600 dark:text-red-400">{error}</p>}
                    {!record && !error && <p className="py-8 text-center text-sm text-muted-foreground">{t('Loading...')}</p>}
                    {record && record.changes.length === 0 && (
                        <p className="py-8 text-center text-sm text-muted-foreground">{t('No values were stored for this action.')}</p>
                    )}

                    {record && fields.length > 0 && (
                        <div className="overflow-x-auto border rounded-lg dark:border-gray-700">
                            <table className="w-full table-fixed min-w-[480px]">
                                <thead className="bg-gray-100 dark:bg-gray-800">
                                    <tr>
                                        <th className={`${head} w-1/4`}>{t('Field')}</th>
                                        {both && <th className={head}>{t('Old Value')}</th>}
                                        <th className={head}>{both ? t('New Value') : t('Value')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {fields.map((change) => (
                                        <tr key={change.field} className="border-t dark:border-gray-700">
                                            <td className={`${cell} font-medium`}>{change.label}</td>
                                            {both && <td className={`${cell} ${oldColor}`}><bdi>{side(change, 'old')}</bdi></td>}
                                            <td className={`${cell} ${both ? newColor : ''}`}><bdi>{side(change, single)}</bdi></td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}

                    {lines.map((change) => (
                        <div key={change.field}>
                            <h4 className="mb-2 text-sm font-semibold text-left rtl:text-right">{change.label}</h4>
                            <div className="overflow-x-auto border rounded-lg dark:border-gray-700">
                                <table className="w-full">
                                    <thead className="bg-gray-100 dark:bg-gray-800">
                                        <tr>
                                            {both && <th className={head}>{t('Change')}</th>}
                                            {change.columns.map((column, index) => <th key={index} className={head}>{column}</th>)}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {change.rows.map((row, index) => (
                                            <tr key={index} className={`border-t dark:border-gray-700 ${both ? stateColor[row.state] : ''}`}>
                                                {both && <td className={`${cell} whitespace-nowrap font-medium`}>{stateLabel[row.state]}</td>}
                                                {row.cells.map((value, column) => <td key={column} className={cell}><bdi>{value ?? '-'}</bdi></td>)}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    ))}
                </div>

                {record && (record.document_id > 0 || record.batch_count > 1) && (
                    <div className="flex flex-wrap gap-2 pt-3 border-t dark:border-gray-700">
                        {record.document_id > 0 && (
                            <Button size="sm" variant="outline" onClick={() => onHistory(record)}>
                                <History className="h-4 w-4 me-1" />{t('History')}
                            </Button>
                        )}
                        {record.batch_count > 1 && (
                            <Button size="sm" variant="outline" onClick={() => onBatch(record)}>
                                <Layers className="h-4 w-4 me-1" />{t('Same import or request')} ({record.batch_count})
                            </Button>
                        )}
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}
