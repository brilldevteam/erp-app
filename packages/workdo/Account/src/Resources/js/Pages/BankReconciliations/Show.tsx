import { useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Undo2 } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { Reconciliation, StatusBadge, UndoDialog } from './Index';

interface Line {
    id: number;
    date: string | null;
    number: string | null;
    description?: string | null;
    amount: number;
}

export default function Show() {
    const { t } = useTranslation();
    const { reconciliation: item, lines, outstanding, book_balance_now: bookNow, auth } = usePage<any>().props as {
        reconciliation: Reconciliation; lines: Line[]; outstanding: Line[]; book_balance_now: number | null; auth: any;
    };
    const [undoItem, setUndoItem] = useState<Reconciliation | null>(null);
    useFlashMessages();
    const changed = bookNow !== null && Math.abs(bookNow - item.book_balance) >= 0.01;

    const table = (title: string, rows: Line[], withDescription: boolean) => (
        <Card className="overflow-hidden rounded-2xl border shadow-sm">
            <div className="border-b px-5 py-4"><h2 className="font-semibold">{title} ({rows.length})</h2></div>
            <div className="max-h-[60vh] overflow-auto">
                <table className="w-full min-w-[420px] text-sm">
                    <thead className="sticky top-0 bg-slate-100 dark:bg-gray-800"><tr>
                        <th className="px-4 py-3 text-left font-semibold rtl:text-right">{t('Date')}</th>
                        <th className="px-4 py-3 text-left font-semibold rtl:text-right">{t('Journal #')}</th>
                        {withDescription && <th className="px-4 py-3 text-left font-semibold rtl:text-right">{t('Description')}</th>}
                        <th className="px-4 py-3 text-right font-semibold rtl:text-left">{t('Amount')}</th>
                    </tr></thead>
                    <tbody>
                        {rows.length === 0 && <tr><td colSpan={4} className="p-8 text-center text-muted-foreground">{t('No lines.')}</td></tr>}
                        {rows.map((line) => (
                            <tr key={line.id} className="border-t dark:border-white/10">
                                <td className="whitespace-nowrap px-4 py-2.5">{line.date ? formatDate(line.date) : '-'}</td>
                                <td className="whitespace-nowrap px-4 py-2.5">{line.number || '-'}</td>
                                {withDescription && <td className="break-words px-4 py-2.5">{line.description}</td>}
                                <td className={`whitespace-nowrap px-4 py-2.5 text-right tabular-nums rtl:text-left ${line.amount < 0 ? 'text-rose-700 dark:text-rose-300' : ''}`}>{formatCurrency(line.amount)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </Card>
    );

    const figure = (label: string, value: React.ReactNode, strong = false) => (
        <div className={`flex justify-between gap-4 ${strong ? 'border-t pt-2 font-semibold' : ''}`}><dt>{label}</dt><dd className="text-right tabular-nums rtl:text-left">{value}</dd></div>
    );

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Accounting'), url: route('account.index') }, { label: t('Bank Reconciliation'), url: route('account.bank-reconciliations.index') }, { label: formatDate(item.statement_date) }]}
            pageTitle={`${t('Bank Reconciliation')} - ${item.account}`}
            pageActions={item.can_undo && auth?.user?.permissions?.includes('undo-bank-reconciliation')
                ? <Button variant="outline" size="sm" onClick={() => setUndoItem(item)}><Undo2 className="h-4 w-4" />{t('Undo')}</Button> : undefined}
        >
            <Head title={t('Bank Reconciliation')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                {changed && (
                    <p className="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-200">
                        {t('The books changed after this reconciliation was completed.')} {t('Book balance now')}: <span className="font-semibold tabular-nums">{formatCurrency(bookNow!)}</span>
                    </p>
                )}
                <div className="grid gap-5 lg:grid-cols-2">
                    <Card className="rounded-2xl border shadow-sm"><CardContent className="p-5">
                        <dl className="space-y-2 text-sm">
                            {figure(t('Book balance'), formatCurrency(item.book_balance))}
                            {figure(t('Less deposits not on the statement'), formatCurrency(item.outstanding_deposits))}
                            {figure(t('Add withdrawals not on the statement'), formatCurrency(item.outstanding_withdrawals))}
                            {figure(t('Expected statement balance'), formatCurrency(item.book_balance - item.outstanding_deposits + item.outstanding_withdrawals), true)}
                            {figure(t('Statement balance'), formatCurrency(item.statement_balance))}
                            {figure(t('Difference'), formatCurrency(item.difference), true)}
                            {item.difference_reason && figure(t('Reason'), item.difference_reason)}
                        </dl>
                    </CardContent></Card>
                    <Card className="rounded-2xl border shadow-sm"><CardContent className="p-5">
                        <dl className="space-y-2 text-sm">
                            {figure(t('Status'), <StatusBadge status={item.status} />)}
                            {figure(t('Statement Date'), formatDate(item.statement_date))}
                            {figure(t('Start Date'), formatDate(item.start_date))}
                            {figure(t('Completed By'), `${item.completed_by || '-'}${item.completed_at ? `, ${formatDate(item.completed_at)}` : ''}`)}
                            {item.status === 'undone' && figure(t('Undone By'), `${item.undone_by || '-'}${item.undone_at ? `, ${formatDate(item.undone_at)}` : ''}`)}
                            {item.notes && figure(t('Notes'), item.notes)}
                        </dl>
                    </CardContent></Card>
                </div>
                {item.status === 'completed' && table(t('Not on the statement yet'), outstanding, true)}
                {table(t('Lines on the statement'), lines, false)}
            </div>
            <UndoDialog item={undoItem} onClose={() => setUndoItem(null)} />
        </AuthenticatedLayout>
    );
}
