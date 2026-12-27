import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { ArrowLeft } from 'lucide-react';
import { JournalEntry } from './types';
import SavedJournalDocuments from './SavedJournalDocuments';

interface ViewProps {
    journalEntry: JournalEntry;
    canAttach: boolean;
    canRemoveAttachment: boolean;
}

export default function View() {
    const { t } = useTranslation();
    const { journalEntry, canAttach, canRemoveAttachment } = usePage<ViewProps>().props;
    const canCancelReversing = Boolean((usePage().props as any).canCancelReversing);
    const [cancelReason, setCancelReason] = useState('');
    const pageErrors: any = (usePage().props as any).errors ?? {};

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Accounting'), url: route('account.index') },
                { label: t('Journal Entries'), url: route('account.journal-entries.index') },
                { label: journalEntry.journal_number },
            ]}
            pageTitle={`${t('Journal Entry')} #${journalEntry.journal_number}`}
            pageActions={
                <Button variant="outline" asChild>
                    <Link href={route('account.journal-entries.index')}>
                        <ArrowLeft className="mr-2 h-4 w-4" />
                        {t('Back')}
                    </Link>
                </Button>
            }
        >
            <Head title={`${t('Journal Entry')} #${journalEntry.journal_number}`} />

            <div className="space-y-6">
                <Card>
                    <CardHeader>
                        <CardTitle>{t('Journal Information')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-4">
                            <div>
                                <div className="text-sm text-muted-foreground">{t('Journal Number')}</div>
                                <div className="font-medium">{journalEntry.journal_number}</div>
                            </div>
                            <div>
                                <div className="text-sm text-muted-foreground">{t('Journal Date')}</div>
                                <div className="font-medium">{formatDate(journalEntry.journal_date)}</div>
                            </div>
                            <div>
                                <div className="text-sm text-muted-foreground">{t('Reference')}</div>
                                <div className="font-medium">{journalEntry.reference_type || '-'}</div>
                            </div>
                            <div>
                                <div className="text-sm text-muted-foreground">{t('Status')}</div>
                                <span className="inline-flex rounded-full bg-green-100 dark:bg-green-950/40 px-2 py-1 text-xs font-medium text-green-700 dark:text-green-300">
                                    {t(journalEntry.status)}
                                </span>
                            </div>
                        </div>
                        {[['Reversed by', journalEntry.reversal], ['Reversal of', journalEntry.reversal_of]].map(([text, other]: any) => other && (
                            <div key={text} className="mt-4 text-sm">
                                <span className="text-muted-foreground">{t(text)} </span>
                                <Link className="font-medium text-primary hover:underline" href={route('account.journal-entries.show', other.id)}>{other.journal_number}</Link>
                                <span className="text-muted-foreground"> ({formatDate(other.journal_date)})</span>
                            </div>
                        ))}
                        {(journalEntry as any).reverses_on && (
                            <div className="mt-4 space-y-2 text-sm">
                                <div><span className="text-muted-foreground">{t('Reverse on')} </span>{formatDate((journalEntry as any).reverses_on)}{(journalEntry as any).reversing_cancelled_at ? ` (${t('Cancelled')})` : ''}</div>
                                {canCancelReversing && <div className="flex flex-wrap items-center gap-2">
                                    <input className="h-9 min-w-64 rounded-md border bg-background px-3" value={cancelReason} onChange={e => setCancelReason(e.target.value)} placeholder={t('Reason')} />
                                    <Button size="sm" variant="destructive" disabled={!cancelReason.trim()} onClick={() => router.post(route('double-entry.manual-journal-entries.cancel-reversing', journalEntry.id), { reason: cancelReason }, { preserveScroll: true })}>{t('Cancel reversing journal')}</Button>
                                    {pageErrors.reason && <span className="text-xs text-red-600">{pageErrors.reason}</span>}
                                </div>}
                            </div>
                        )}
                        <div className="mt-4 border-t pt-4">
                            <div className="text-sm text-muted-foreground">{t('Description')}</div>
                            <div>{journalEntry.description}</div>
                            <SavedJournalDocuments journalId={journalEntry.id} attachments={journalEntry.attachments || []} canAttach={canAttach} canRemove={canRemoveAttachment} />
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{t('Journal Lines')}</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <div className="overflow-x-auto">
                            <table className="w-full">
                                <thead>
                                    <tr className="border-b bg-muted/40">
                                        <th className="px-4 py-3 text-left">{t('Account')}</th>
                                        <th className="px-4 py-3 text-left">{t('Cost Centre')}</th>
                                        <th className="px-4 py-3 text-left">{t('Contact')}</th>
                                        <th className="px-4 py-3 text-left">{t('Description')}</th>
                                        <th className="px-4 py-3 text-right">{t('Debit')}</th>
                                        <th className="px-4 py-3 text-right">{t('Credit')}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {journalEntry.items.map((item) => (
                                        <tr key={item.id} className="border-b">
                                            <td className="px-4 py-3">
                                                {item.account ? `${item.account.account_code} - ${item.account.account_name}` : '-'}
                                            </td>
                                            <td className="px-4 py-3">{item.cost_centre ? `${item.cost_centre.code} - ${item.cost_centre.name}` : '-'}</td>
                                            <td className="px-4 py-3">
                                                {item.contact_name ? (
                                                    <>
                                                        <div>{item.contact_name}</div>
                                                        <div className="text-xs text-muted-foreground">{item.contact_type === 'vendor' ? t('Vendor') : t('Customer')}</div>
                                                    </>
                                                ) : '-'}
                                            </td>
                                            <td className="px-4 py-3">{item.description || '-'}</td>
                                            <td className="px-4 py-3 text-right">{Number(item.debit_amount) > 0 ? formatCurrency(Number(item.debit_amount)) : '-'}</td>
                                            <td className="px-4 py-3 text-right">{Number(item.credit_amount) > 0 ? formatCurrency(Number(item.credit_amount)) : '-'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                                <tfoot>
                                    <tr className="font-semibold">
                                        <td className="px-4 py-3" colSpan={4}>{t('Totals')}</td>
                                        <td className="px-4 py-3 text-right">{formatCurrency(journalEntry.total_debit)}</td>
                                        <td className="px-4 py-3 text-right">{formatCurrency(journalEntry.total_credit)}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
