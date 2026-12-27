import { Head, Link, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import LoanFields, { LoanOptions } from './LoanFields';

interface Row { id: number; number: string; lender: string; reference: string | null; principal: number; annual_rate: number | null; start_date: string; instalments: number; status: string; balance: number | null; paid: number; flags: string[] }

const money = (v: number) => v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/** Shakir Step 5 stage S9 (PROVISIONAL): loan register. Preview only: nothing is posted. */
export default function Index({ enabled, loans, options }: { enabled: boolean; loans: Row[]; options: LoanOptions }) {
    const { t } = useTranslation();
    useFlashMessages();
    const form = useForm<any>({ lender: '', reference: '', principal: '', annual_rate: '', start_date: '', first_payment_date: '', instalments: '12', frequency: 'monthly', method: 'annuity',
        liability_account_id: '', interest_account_id: '', bank_account_id: '', short_term_account_id: '', drawdown_journal_number: '', notes: '' });

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Reports') }, { label: t('Loans') }]} pageTitle={t('Loans')}>
        <Head title={t('Loans')} />
        <div className="space-y-6">
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {t('Provisional: the loan schedule method and journal shapes are waiting for approval by the accounts team. This is a preview: nothing is posted, and no balance changes.')}
            </p>

            <Card><CardContent className="flex flex-wrap items-center justify-between gap-3 p-5">
                <div><p className="font-medium">{enabled ? t('The loan register is switched on.') : t('The loan register is switched off.')}</p>
                    {!enabled && <p className="text-sm text-muted-foreground">{t('While it is off, loans and repayments cannot be added or changed and the report is empty.')}</p>}</div>
                <Button variant={enabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.loans.switch'), { enabled: !enabled }, { preserveScroll: true })}>
                    {enabled ? t('Switch off') : t('Switch on')}
                </Button>
            </CardContent></Card>

            {enabled && <Card>
                <CardHeader><CardTitle>{t('New loan')}</CardTitle></CardHeader>
                <CardContent>
                    <form className="space-y-3" onSubmit={e => { e.preventDefault(); form.post(route('double-entry.loans.store')); }}>
                        <LoanFields form={form} options={options} />
                        <Button type="submit" disabled={form.processing}>{t('Save loan')}</Button>
                    </form>
                </CardContent>
            </Card>}

            <Card>
                <CardHeader><CardTitle>{t('Loans')}</CardTitle></CardHeader>
                <CardContent className="overflow-x-auto">
                    {loans.length === 0 ? <p className="text-sm text-muted-foreground">{t('No loans yet.')}</p> :
                        <table className="w-full text-sm"><thead><tr className="border-b">
                            {[t('Loan'), t('Lender'), t('Drawdown date'), t('Loan amount'), t('Interest rate'), t('Instalments'), t('Scheduled balance today'), t('Paid (recorded)'), t('Status'), t('Needs a look')].map(h => <th key={h} className="p-2 text-start">{h}</th>)}
                        </tr></thead>
                            <tbody>{loans.map(l => <tr key={l.id} className={`border-b ${l.flags.length ? 'bg-amber-50 dark:bg-amber-950/30' : ''}`}>
                                <td className="p-2"><Link className="text-primary underline" href={route('double-entry.loans.show', l.id)}>{l.number}</Link></td>
                                <td className="p-2">{l.lender}{l.reference && ` (${l.reference})`}</td>
                                <td className="p-2">{l.start_date}</td>
                                <td className="p-2 text-end">{money(l.principal)}</td>
                                <td className="p-2">{l.annual_rate === null ? t('Unknown') : `${l.annual_rate}%`}</td>
                                <td className="p-2">{l.instalments}</td>
                                <td className="p-2 text-end">{l.balance === null ? t('Unknown') : money(l.balance)}</td>
                                <td className="p-2 text-end">{money(l.paid)}</td>
                                <td className="p-2">{l.status === 'cancelled' ? t('Cancelled') : t('Active')}</td>
                                <td className="p-2 text-xs">{l.flags.join(' ')}</td>
                            </tr>)}</tbody></table>}
                </CardContent>
            </Card>
        </div>
    </AuthenticatedLayout>;
}
