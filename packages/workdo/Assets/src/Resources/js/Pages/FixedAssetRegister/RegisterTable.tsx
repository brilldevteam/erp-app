import { useTranslation } from 'react-i18next';
import { formatCurrency, formatDate } from '@/utils/helpers';

export interface RegisterRow {
    id: number;
    name: string;
    serial_code: string | null;
    category: string | null;
    location: string | null;
    custodian: string | null;
    supplier: string | null;
    purchase_voucher_no: string | null;
    purchase_date: string | null;
    quantity: number;
    cost: number;
    method: string | null;
    useful_life_years: number | null;
    salvage_value: number | null;
    annual_depreciation: number | null;
    accumulated_depreciation: number;
    net_book_value: number;
    has_depreciation: boolean;
}

export interface RegisterReport {
    as_at: string;
    rows: RegisterRow[];
    totals: { count: number; cost: number; accumulated_depreciation: number; net_book_value: number; without_depreciation: number };
    ledger: {
        accounts: { account_code: string; account_name: string; balance: number }[];
        balance: number | null;
        difference: number | null;
    } | null;
}

const methodLabel = (method: string | null, t: (key: string) => string) => {
    if (!method) return t('Not set');
    return t(method.split('_').map(word => word.charAt(0).toUpperCase() + word.slice(1)).join(' '));
};

export function RegisterTable({ report, compact = false }: { report: RegisterReport; compact?: boolean }) {
    const { t } = useTranslation();
    // The PDF picture draws text a little low, so print rows need more space under the text.
    const cell = compact ? 'px-2 pt-1 pb-2.5 text-xs align-top' : 'px-3 py-2 text-sm';

    return (
        <div className={compact ? '' : 'overflow-x-auto max-h-[60vh] overflow-y-auto'}>
            <table className={`w-full border-collapse ${compact ? '' : 'min-w-[1100px]'}`}>
                <thead className={compact ? 'border-b-2 border-black' : 'bg-gray-100 dark:bg-gray-800 sticky top-0'}>
                    <tr>
                        <th className={`${cell} text-left font-semibold`}>{t('Asset')}</th>
                        <th className={`${cell} text-left font-semibold`}>{t('Category')}</th>
                        <th className={`${cell} text-left font-semibold`}>{t('Supplier')}</th>
                        <th className={`${cell} text-left font-semibold`}>{t('Voucher')}</th>
                        <th className={`${cell} text-left font-semibold`}>{t('Purchase Date')}</th>
                        <th className={`${cell} text-right font-semibold`}>{t('Cost')}</th>
                        <th className={`${cell} text-left font-semibold`}>{t('Method')}</th>
                        <th className={`${cell} text-right font-semibold`}>{t('Life (Years)')}</th>
                        <th className={`${cell} text-right font-semibold`}>{t('Accumulated Depreciation')}</th>
                        <th className={`${cell} text-right font-semibold`}>{t('Net Book Value')}</th>
                    </tr>
                </thead>
                <tbody>
                    {report.rows.map(row => (
                        <tr key={row.id} className="border-b border-gray-200 dark:border-gray-700">
                            <td className={cell}>
                                <div className="font-medium">{row.name}</div>
                                {row.serial_code && <div className="text-xs text-gray-500">{row.serial_code}</div>}
                                {row.location && <div className="text-xs text-gray-500">{t('Location')}: {row.location}</div>}
                                {row.custodian && <div className="text-xs text-gray-500">{t('Custodian')}: {row.custodian}</div>}
                            </td>
                            <td className={cell}>{row.category || '-'}</td>
                            <td className={cell}>{row.supplier || '-'}</td>
                            <td className={cell}>{row.purchase_voucher_no || '-'}</td>
                            <td className={`${cell} whitespace-nowrap`}>{row.purchase_date ? formatDate(row.purchase_date) : '-'}</td>
                            <td className={`${cell} text-right tabular-nums`}>{formatCurrency(row.cost)}</td>
                            <td className={cell}>{methodLabel(row.method, t)}</td>
                            <td className={`${cell} text-right`}>{row.useful_life_years ?? '-'}</td>
                            <td className={`${cell} text-right tabular-nums`}>{formatCurrency(row.accumulated_depreciation)}</td>
                            <td className={`${cell} text-right tabular-nums font-medium`}>{formatCurrency(row.net_book_value)}</td>
                        </tr>
                    ))}
                    <tr className="border-t-2 border-black dark:border-gray-400 font-bold">
                        <td className={cell} colSpan={5}>{t('Total')}</td>
                        <td className={`${cell} text-right tabular-nums`}>{formatCurrency(report.totals.cost)}</td>
                        <td className={cell} colSpan={2}></td>
                        <td className={`${cell} text-right tabular-nums`}>{formatCurrency(report.totals.accumulated_depreciation)}</td>
                        <td className={`${cell} text-right tabular-nums`}>{formatCurrency(report.totals.net_book_value)}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    );
}

/** Register total against the ledger's accumulated depreciation accounts; a gap is shown, not hidden. */
export function LedgerCheck({ report }: { report: RegisterReport }) {
    const { t } = useTranslation();
    const ledger = report.ledger;
    if (!ledger) return null;

    if (ledger.balance === null) {
        return <p className="text-sm text-gray-600 dark:text-gray-400">{t('No accumulated depreciation account was found in the chart of accounts, so the register cannot be checked against the ledger.')}</p>;
    }

    const matched = Math.abs(ledger.difference ?? 0) < 0.01;

    return (
        <div className="space-y-2 text-sm">
            <h3 className="font-semibold">{t('Check against the general ledger')}</h3>
            <table className="w-full max-w-xl">
                <tbody>
                    {ledger.accounts.map(account => (
                        <tr key={account.account_code}>
                            <td className="pt-0.5 pb-1.5">{account.account_code} - {account.account_name}</td>
                            <td className="pt-0.5 pb-1.5 text-right tabular-nums">{formatCurrency(account.balance)}</td>
                        </tr>
                    ))}
                    <tr className="border-t">
                        <td className="py-1 font-medium">{t('Ledger accumulated depreciation')}</td>
                        <td className="py-1 text-right tabular-nums font-medium">{formatCurrency(ledger.balance)}</td>
                    </tr>
                    <tr>
                        <td className="py-1 font-medium">{t('Register accumulated depreciation')}</td>
                        <td className="py-1 text-right tabular-nums font-medium">{formatCurrency(report.totals.accumulated_depreciation)}</td>
                    </tr>
                    <tr className={matched ? 'text-green-700 dark:text-green-400' : 'text-amber-700 dark:text-amber-400'}>
                        <td className="py-1 font-semibold">{t('Difference (register minus ledger)')}</td>
                        <td className="py-1 text-right tabular-nums font-semibold">{formatCurrency(ledger.difference ?? 0)}</td>
                    </tr>
                </tbody>
            </table>
            {!matched && (
                <p className="text-xs text-gray-600 dark:text-gray-400">
                    {t('A difference usually means depreciation for some months has not been posted to the ledger yet, or the ledger includes assets that are not in the register.')}
                </p>
            )}
        </div>
    );
}
