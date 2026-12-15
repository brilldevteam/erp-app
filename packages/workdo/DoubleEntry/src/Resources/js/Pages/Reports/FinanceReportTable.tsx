import { useTranslation } from 'react-i18next';
import { formatCurrency } from '@/utils/helpers';

export interface FinanceReportColumn {
    key: string;
    label: string;
    type: 'text' | 'money' | 'number' | 'percent' | 'date';
    hint?: string;
}

export type FinanceReportRow = Record<string, any> & {
    _style?: 'section' | 'subtotal' | 'total' | 'warning' | 'label' | null;
    level?: number;
};

export interface FinanceReportData {
    key: string;
    title: string;
    period: string;
    columns: FinanceReportColumn[];
    rows: FinanceReportRow[];
    summary: { label: string; value: any; type: string; warning?: boolean }[];
    notes: string[];
}

export const formatReportValue = (value: any, type: string) => {
    if (value === null || value === undefined || value === '') return '';
    if (type === 'money') return formatCurrency(Number(value));
    if (type === 'percent') return `${Number(value).toFixed(1)}%`;
    if (type === 'number' && typeof value === 'number') return value.toLocaleString(undefined, { maximumFractionDigits: 4 });
    return String(value);
};

const rowClass = (style?: string | null) => {
    switch (style) {
        case 'section':
            return 'bg-gray-100 dark:bg-gray-800 font-semibold';
        case 'subtotal':
            return 'border-t border-gray-300 dark:border-gray-600 font-semibold';
        case 'total':
            return 'border-t-2 border-gray-800 dark:border-gray-400 font-bold bg-gray-50 dark:bg-gray-800/60';
        case 'warning':
            return 'bg-amber-50 dark:bg-amber-900/30 text-amber-900 dark:text-amber-200';
        case 'label':
            return 'italic text-gray-600 dark:text-gray-400';
        default:
            return 'border-t border-gray-100 dark:border-gray-800 hover:bg-gray-50 dark:hover:bg-gray-800/50';
    }
};

const isNumeric = (type: string) => ['money', 'number', 'percent'].includes(type);

export function FinanceReportSummary({ data }: { data: FinanceReportData }) {
    if (!data.summary.length) return null;

    return (
        <div className="p-3 sm:p-4 border-b dark:border-gray-700 grid grid-cols-2 lg:grid-cols-4 gap-3">
            {data.summary.map((item, index) => (
                <div
                    key={index}
                    className={`p-3 rounded-lg border text-center ${item.warning ? 'border-amber-300 bg-amber-50 dark:bg-amber-900/30 dark:border-amber-700' : 'bg-white dark:bg-gray-900 dark:border-gray-700'}`}
                >
                    <p className="text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">{item.label}</p>
                    <p className="text-lg font-bold tabular-nums break-words">{formatReportValue(item.value, item.type) || '-'}</p>
                </div>
            ))}
        </div>
    );
}

export function FinanceReportTable({ data, printMode = false }: { data: FinanceReportData; printMode?: boolean }) {
    const { t } = useTranslation();
    const cell = printMode ? 'px-2 pt-1 pb-2.5 text-xs' : 'px-4 py-2.5 text-sm';

    return (
        <table className="w-full border-collapse">
            <thead className={printMode ? 'border-b-2 border-black' : 'bg-gray-100 dark:bg-gray-800 sticky top-0 z-10'}>
                <tr>
                    {data.columns.map((column) => (
                        <th
                            key={column.key}
                            className={`${cell} font-semibold align-bottom ${isNumeric(column.type) ? 'text-right rtl:text-left' : 'text-left rtl:text-right'}`}
                        >
                            {column.label}
                            {column.hint && <span className="block text-[10px] font-normal text-gray-500 dark:text-gray-400 whitespace-nowrap">{column.hint}</span>}
                        </th>
                    ))}
                </tr>
            </thead>
            <tbody>
                {data.rows.length === 0 && (
                    <tr>
                        <td colSpan={data.columns.length} className={`${cell} text-center text-gray-500 py-8`}>{t('No records for the selected filters.')}</td>
                    </tr>
                )}
                {data.rows.map((row, rowIndex) => (
                    <tr key={rowIndex} className={`${rowClass(row._style)} page-break-inside-avoid`}>
                        {data.columns.map((column, columnIndex) => {
                            const value = row[column.key];
                            const numeric = isNumeric(column.type);
                            const negative = column.type === 'money' && typeof value === 'number' && value < 0;
                            return (
                                <td
                                    key={column.key}
                                    className={`${cell} ${numeric ? 'text-right rtl:text-left tabular-nums whitespace-nowrap' : 'text-left rtl:text-right'} ${negative ? 'text-red-600 dark:text-red-400' : ''}`}
                                    style={columnIndex === 0 && row.level ? { paddingInlineStart: `${row.level * 1.25 + (printMode ? 0.5 : 1)}rem` } : undefined}
                                >
                                    {formatReportValue(value, column.type)}
                                </td>
                            );
                        })}
                    </tr>
                ))}
            </tbody>
        </table>
    );
}
