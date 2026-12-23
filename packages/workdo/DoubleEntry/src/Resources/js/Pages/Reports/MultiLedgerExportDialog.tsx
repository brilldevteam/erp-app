import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle, DialogDescription } from '@/components/ui/dialog';
import { DatePicker } from '@/components/ui/date-picker';
import { FileSpreadsheet } from 'lucide-react';

interface Account {
    id: number;
    account_code: string;
    account_name: string;
}

interface Props {
    accounts: Account[];
    fromDate: string;
    toDate: string;
    costCentre?: string;
}

// Same cap as the server (ReportController::MULTI_LEDGER_MAX_ACCOUNTS).
const MAX_ACCOUNTS = 50;

/** Several ledgers in one Excel file: a summary sheet plus one sheet per account (Sithari's review). */
export default function MultiLedgerExportDialog({ accounts, fromDate, toDate, costCentre }: Props) {
    const { t } = useTranslation();
    const [open, setOpen] = useState(false);
    const [search, setSearch] = useState('');
    const [selected, setSelected] = useState<number[]>([]);
    const [from, setFrom] = useState(fromDate);
    const [to, setTo] = useState(toDate);

    const visible = useMemo(() => {
        const term = search.trim().toLowerCase();
        return term
            ? accounts.filter(a => `${a.account_code} ${a.account_name}`.toLowerCase().includes(term))
            : accounts;
    }, [accounts, search]);

    const toggle = (id: number, checked: boolean) => {
        setSelected(current => checked
            ? (current.includes(id) || current.length >= MAX_ACCOUNTS ? current : [...current, id])
            : current.filter(value => value !== id));
    };

    const selectVisible = () => {
        setSelected(current => {
            const next = [...current];
            for (const account of visible) {
                if (next.length >= MAX_ACCOUNTS) break;
                if (!next.includes(account.id)) next.push(account.id);
            }
            return next;
        });
    };

    const download = () => {
        const params = new URLSearchParams();
        selected.forEach(id => params.append('account_ids[]', String(id)));
        params.append('from_date', from);
        params.append('to_date', to);
        if (costCentre && costCentre !== 'all') params.append('cost_centre', costCentre);
        window.location.href = `${route('double-entry.reports.general-ledger.excel-multi')}?${params.toString()}`;
    };

    const openDialog = () => {
        setFrom(fromDate);
        setTo(toDate);
        setOpen(true);
    };

    return (
        <>
            <Button variant="outline" size="sm" onClick={openDialog} className="w-full sm:w-auto">
                <FileSpreadsheet className="h-4 w-4 mr-1 rtl:mr-0 rtl:ml-1" />
                {t('Several Ledgers to Excel')}
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{t('Several Ledgers to Excel')}</DialogTitle>
                        <DialogDescription>
                            {t('One Excel file with a summary sheet and one sheet per ledger. Up to :max ledgers.').replace(':max', String(MAX_ACCOUNTS))}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3">
                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label className="block text-sm font-medium mb-1">{t('From Date')}</label>
                                <DatePicker value={from} onChange={setFrom} placeholder={t('Select from date')} />
                            </div>
                            <div>
                                <label className="block text-sm font-medium mb-1">{t('To Date')}</label>
                                <DatePicker value={to} onChange={setTo} placeholder={t('Select to date')} />
                            </div>
                        </div>
                        <Input value={search} onChange={e => setSearch(e.target.value)} placeholder={t('Search accounts')} />
                        <div className="flex items-center justify-between text-sm">
                            <span>{t('Selected')}: {selected.length} / {MAX_ACCOUNTS}</span>
                            <div className="flex gap-2">
                                <Button type="button" variant="ghost" size="sm" onClick={selectVisible}>{t('Select shown')}</Button>
                                <Button type="button" variant="ghost" size="sm" onClick={() => setSelected([])}>{t('Clear')}</Button>
                            </div>
                        </div>
                        <div className="max-h-72 overflow-y-auto border rounded-md divide-y dark:divide-gray-700">
                            {visible.map(account => (
                                <label key={account.id} className="flex items-center gap-2 px-3 py-2 text-sm cursor-pointer hover:bg-gray-50 dark:hover:bg-gray-800">
                                    <Checkbox
                                        checked={selected.includes(account.id)}
                                        onCheckedChange={checked => toggle(account.id, checked === true)}
                                    />
                                    <span className="font-mono">{account.account_code}</span>
                                    <span>- {account.account_name}</span>
                                </label>
                            ))}
                        </div>
                    </div>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setOpen(false)}>{t('Cancel')}</Button>
                        <Button onClick={download} disabled={selected.length === 0 || !from || !to}>
                            {t('Download Excel')}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
