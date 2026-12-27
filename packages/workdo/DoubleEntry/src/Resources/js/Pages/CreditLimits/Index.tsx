import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

interface CustomerRow { id: number; customer_code: string | null; company_name: string | null; credit_limit: string | null }
interface Page { data: CustomerRow[]; links: { url: string | null; label: string; active: boolean }[]; total: number }

/** One customer's limit. Empty = not set; 0 = a limit of zero. */
function LimitCell({ customer, editable, currency }: { customer: CustomerRow; editable: boolean; currency: string }) {
    const { t } = useTranslation();
    const [value, setValue] = useState(customer.credit_limit ?? '');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    if (!editable) {
        return <span>{customer.credit_limit === null ? <span className="text-muted-foreground">{t('Not set')}</span> : `${customer.credit_limit} ${currency}`}</span>;
    }
    const save = (limit: string) => {
        setBusy(true);
        router.put(route('double-entry.credit-limits.update', customer.id), { credit_limit: limit === '' ? null : limit }, {
            preserveScroll: true,
            onError: (e) => setError(e.credit_limit || Object.values(e)[0] || ''),
            onSuccess: () => setError(''),
            onFinish: () => setBusy(false),
        });
    };

    return <div className="flex flex-wrap items-center gap-2">
        <input className="h-9 w-40 rounded-md border bg-background px-3 text-sm" type="number" step="0.01" min="0" aria-label={t('Credit Limit') + ' ' + (customer.company_name || '')}
            value={value} placeholder={t('Not set')} onChange={e => setValue(e.target.value)} />
        <span className="text-xs text-muted-foreground">{currency}</span>
        <Button size="sm" disabled={busy} onClick={() => save(String(value))}>{t('Save')}</Button>
        {customer.credit_limit !== null && <Button size="sm" variant="ghost" disabled={busy} onClick={() => { setValue(''); save(''); }}>{t('Clear value')}</Button>}
        {error && <span className="block w-full text-xs text-red-600 dark:text-red-300">{error}</span>}
    </div>;
}

/** Shakir Step 5 stage S8 (PROVISIONAL): customer credit limits and the read-only over-limit preview. Nothing warns, blocks or posts. */
export default function Index({ enabled, canEdit, customers, search, baseCurrency, checkEnabled, restrict }: { enabled: boolean; canEdit: boolean; customers: Page | null; search: string; baseCurrency: string; checkEnabled?: boolean; restrict?: boolean }) {
    const { t } = useTranslation();
    useFlashMessages();
    const [query, setQuery] = useState(search);

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Reports') }, { label: t('Credit Limits') }]} pageTitle={t('Credit Limits')}>
        <Head title={t('Credit Limits')} />
        <div className="space-y-6">
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {t('Provisional: credit limits feed only the read-only Customers over Credit Limit report. Nothing warns, blocks a sale, changes an invoice or posts a journal. What a limit of 0 means and how exposure is counted are waiting for validation.')}
            </p>

            <Card><CardContent className="flex flex-wrap items-center justify-between gap-3 p-5">
                <div><p className="font-medium">{enabled ? t('The credit limit preview is switched on.') : t('The credit limit preview is switched off.')}</p>
                    {!enabled && <p className="text-sm text-muted-foreground">{t('While it is off, limits cannot be changed and the preview report is empty.')}</p>}</div>
                <Button variant={enabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.credit-limits.switch'), { enabled: !enabled }, { preserveScroll: true })}>
                    {enabled ? t('Switch off') : t('Switch on')}
                </Button>
            </CardContent></Card>

            <Card><CardContent className="space-y-3 p-5">
                <p className="font-medium">{t('Credit limit check on invoices')}</p>
                <p className="text-sm text-muted-foreground">{t('When a sales invoice is posted, exposure plus the invoice is compared with the limit. A blank limit means no limit; 0 means no credit.')}</p>
                <div className="flex flex-wrap items-center gap-2">
                    <Button size="sm" variant={checkEnabled && !restrict ? 'default' : 'outline'} onClick={() => router.put(route('double-entry.credit-limits.control'), { check: true, restrict: false }, { preserveScroll: true })}>{t('Warn only')}</Button>
                    <Button size="sm" variant={checkEnabled && restrict ? 'default' : 'outline'} onClick={() => router.put(route('double-entry.credit-limits.control'), { check: true, restrict: true }, { preserveScroll: true })}>{t('Restrict posting')}</Button>
                    <Button size="sm" variant={!checkEnabled ? 'default' : 'outline'} onClick={() => router.put(route('double-entry.credit-limits.control'), { check: false, restrict: false }, { preserveScroll: true })}>{t('Off')}</Button>
                </div>
            </CardContent></Card>

            <Card>
                <CardHeader><CardTitle>{t('Customer credit limits')}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <p className="text-sm text-muted-foreground">{t('Limits are in :currency, the company currency. Leave a limit empty if none is agreed: it then shows as "No limit set", not as 0.', { currency: baseCurrency })}
                        {!canEdit && ' ' + t('You can see limits but not change them.')}</p>
                    {customers === null ? <p className="text-sm text-muted-foreground">{t('Customers are not shown: you do not have permission to see customers.')}</p> : <>
                        <form className="flex gap-2" onSubmit={e => { e.preventDefault(); router.get(route('double-entry.credit-limits.index'), { search: query }, { preserveState: true }); }}>
                            <input className="h-9 w-64 rounded-md border bg-background px-3 text-sm" value={query} onChange={e => setQuery(e.target.value)} placeholder={t('Search customer')} aria-label={t('Search customer')} />
                            <Button type="submit" variant="outline">{t('Search')}</Button>
                        </form>
                        <table className="w-full text-sm">
                            <thead><tr className="border-b text-start text-muted-foreground"><th className="py-2 text-start">{t('Customer')}</th><th className="py-2 text-start">{t('Code')}</th><th className="py-2 text-start">{t('Credit Limit')}</th></tr></thead>
                            <tbody>{customers.data.map(c => <tr key={c.id} className="border-b">
                                <td className="py-2">{c.company_name}</td><td className="py-2">{c.customer_code}</td>
                                <td className="py-2"><LimitCell customer={c} editable={canEdit && enabled} currency={baseCurrency} /></td>
                            </tr>)}</tbody>
                        </table>
                        <div className="flex flex-wrap gap-1">{customers.links.map((l, i) => <Button key={i} size="sm" variant={l.active ? 'default' : 'outline'} disabled={!l.url}
                            onClick={() => l.url && router.get(l.url, {}, { preserveState: true })}><span dangerouslySetInnerHTML={{ __html: l.label }} /></Button>)}</div>
                    </>}
                </CardContent>
            </Card>

            <Card><CardContent className="flex flex-wrap items-center gap-3 p-5">
                <Button variant="outline" onClick={() => window.open(route('double-entry.reports.finance.print', { report: 'credit-limit-preview' }), '_blank')}>{t('Open the preview')}</Button>
                <p className="text-sm text-muted-foreground">{t('The preview is also in Reports, Finance Reports, Customers over Credit Limit (Provisional).')}</p>
            </CardContent></Card>
        </div>
    </AuthenticatedLayout>;
}
