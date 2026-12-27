import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Eye, Landmark, Scale, Undo2 } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Pagination } from '@/components/ui/pagination';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { formatCurrency, formatDate } from '@/utils/helpers';

export interface Reconciliation {
    id: number;
    account: string;
    start_date: string;
    statement_date: string;
    statement_balance: number;
    book_balance: number;
    outstanding_deposits: number;
    outstanding_withdrawals: number;
    difference: number;
    difference_reason: string | null;
    notes: string | null;
    status: 'completed' | 'undone';
    completed_by: string | null;
    completed_at: string | null;
    undone_by: string | null;
    undone_at: string | null;
    can_undo?: boolean;
}

interface BankAccount {
    id: number;
    label: string;
    banks: string[];
    book_balance: number;
    last_statement_date: string | null;
    last_difference: number | null;
}

const head = 'px-4 py-3 text-left rtl:text-right font-semibold whitespace-nowrap';
const headAmount = 'px-4 py-3 text-right rtl:text-left font-semibold whitespace-nowrap';
const amount = 'px-4 py-3 text-right rtl:text-left tabular-nums whitespace-nowrap';

export default function Index() {
    const { t } = useTranslation();
    const { accounts, history, auth } = usePage<any>().props as { accounts: BankAccount[]; history: any; auth: any };
    const [undoItem, setUndoItem] = useState<Reconciliation | null>(null);
    useFlashMessages();
    const can = (permission: string) => Boolean(auth?.user?.permissions?.includes(permission));
    const rows = (history?.data || []) as Reconciliation[];

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Accounting'), url: route('account.index') }, { label: t('Bank Transactions'), url: route('account.bank-transactions.index') }, { label: t('Bank Reconciliation') }]}
            pageTitle={t('Bank Reconciliation')}
        >
            <Head title={t('Bank Reconciliation')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                {accounts.length === 0 ? (
                    <Card><CardContent className="p-10 text-center text-sm text-muted-foreground">{t('No bank account is linked to a cash account in the books. Open Bank Accounts and choose the GL account first.')}</CardContent></Card>
                ) : (
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {accounts.map((account) => (
                            <Card key={account.id} className="rounded-2xl border shadow-sm">
                                <CardContent className="flex h-full flex-col gap-4 p-5">
                                    <div className="flex items-start gap-3">
                                        <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600 dark:bg-blue-950/40 dark:text-blue-300"><Landmark className="h-5 w-5" /></span>
                                        <div className="min-w-0">
                                            <p className="break-words font-semibold">{account.label}</p>
                                            <p className="break-words text-xs text-muted-foreground">{account.banks.join(', ')}</p>
                                        </div>
                                    </div>
                                    <dl className="space-y-1.5 text-sm">
                                        <div className="flex justify-between gap-3"><dt className="text-muted-foreground">{t('Book balance today')}</dt><dd className="font-semibold tabular-nums">{formatCurrency(account.book_balance)}</dd></div>
                                        <div className="flex justify-between gap-3"><dt className="text-muted-foreground">{t('Last reconciled statement')}</dt><dd>{account.last_statement_date ? formatDate(account.last_statement_date) : t('Never')}</dd></div>
                                        {!!account.last_difference && <div className="flex justify-between gap-3 text-amber-700 dark:text-amber-300"><dt>{t('Difference')}</dt><dd className="tabular-nums">{formatCurrency(account.last_difference)}</dd></div>}
                                    </dl>
                                    {can('reconcile-bank-transactions') && (
                                        <Button asChild size="sm" className="mt-auto self-start"><Link href={route('account.bank-reconciliations.create', { account: account.id })}><Scale className="h-4 w-4" />{t('Reconcile a Statement')}</Link></Button>
                                    )}
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}

                <Card className="overflow-hidden rounded-2xl border shadow-sm">
                    <div className="border-b px-5 py-4"><h2 className="font-semibold">{t('Completed Reconciliations')}</h2></div>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[820px] text-sm">
                            <thead className="bg-slate-50 dark:bg-white/5"><tr>
                                <th className={head}>{t('Statement Date')}</th><th className={head}>{t('Account')}</th>
                                <th className={headAmount}>{t('Statement Balance')}</th><th className={headAmount}>{t('Book Balance')}</th><th className={headAmount}>{t('Difference')}</th>
                                <th className={head}>{t('Status')}</th><th className={head}>{t('Completed By')}</th><th className={head}>{t('Actions')}</th>
                            </tr></thead>
                            <tbody>
                                {rows.length === 0 && <tr><td colSpan={8} className="p-10 text-center text-muted-foreground">{t('No statement has been reconciled yet.')}</td></tr>}
                                {rows.map((item) => (
                                    <tr key={item.id} className="border-t dark:border-white/10">
                                        <td className="whitespace-nowrap px-4 py-3">{formatDate(item.statement_date)}</td>
                                        <td className="px-4 py-3">{item.account}</td>
                                        <td className={amount}>{formatCurrency(item.statement_balance)}</td>
                                        <td className={amount}>{formatCurrency(item.book_balance)}</td>
                                        <td className={`${amount} ${item.difference ? 'font-semibold text-amber-700 dark:text-amber-300' : ''}`}>{formatCurrency(item.difference)}</td>
                                        <td className="px-4 py-3"><StatusBadge status={item.status} /></td>
                                        <td className="px-4 py-3">{item.completed_by || '-'}</td>
                                        <td className="px-4 py-3"><div className="flex gap-1">
                                            <Button asChild variant="ghost" size="icon" className="h-8 w-8" title={t('View')}><Link href={route('account.bank-reconciliations.show', item.id)} aria-label={t('View')}><Eye className="h-4 w-4" /></Link></Button>
                                            {item.can_undo && can('undo-bank-reconciliation') && <Button variant="ghost" size="icon" className="h-8 w-8 text-amber-600 dark:text-amber-300" title={t('Undo')} aria-label={t('Undo')} onClick={() => setUndoItem(item)}><Undo2 className="h-4 w-4" /></Button>}
                                        </div></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    {(history?.total ?? 0) > 0 && <div className="border-t px-3"><Pagination data={history} onPageChange={(page) => router.get(route('account.bank-reconciliations.index'), { page }, { preserveState: true })} /></div>}
                </Card>
            </div>
            <UndoDialog item={undoItem} onClose={() => setUndoItem(null)} />
        </AuthenticatedLayout>
    );
}

export function StatusBadge({ status }: { status: Reconciliation['status'] }) {
    const { t } = useTranslation();
    return (
        <span className={`inline-flex whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-medium ${status === 'completed' ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300' : 'bg-slate-200 text-slate-700 dark:bg-white/10 dark:text-slate-300'}`}>
            {t(status === 'completed' ? 'Completed' : 'Undone')}
        </span>
    );
}

export function UndoDialog({ item, onClose }: { item: Reconciliation | null; onClose: () => void }) {
    const { t } = useTranslation();
    return (
        <ConfirmationDialog
            open={!!item}
            onOpenChange={onClose}
            title={t('Undo Bank Reconciliation')}
            message={t('The ticked lines become open again, so the statement can be reconciled again. The record stays in the history as undone.')}
            confirmText={t('Undo')}
            onConfirm={() => {
                if (item) router.post(route('account.bank-reconciliations.undo', item.id), {}, { preserveScroll: true });
                onClose();
            }}
        />
    );
}
