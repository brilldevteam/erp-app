import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

interface CustomerRow { id: number; customer_code: string | null; company_name: string | null; responsible_user_id: number | null }
interface Page { data: CustomerRow[]; links: { url: string | null; label: string; active: boolean }[]; total: number }
interface Collector { id: number; name: string }

/** One customer's Responsible user. Saves when the choice changes. */
function ResponsibleCell({ customer, collectors }: { customer: CustomerRow; collectors: Collector[] }) {
    const { t } = useTranslation();
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const save = (value: string) => {
        setBusy(true);
        router.put(route('double-entry.collection-targets.responsible', customer.id), { responsible_user_id: value === '' ? null : Number(value) }, {
            preserveScroll: true,
            onError: (e) => setError(e.responsible_user_id || Object.values(e)[0] || ''),
            onSuccess: () => setError(''),
            onFinish: () => setBusy(false),
        });
    };

    return <div>
        <select className="h-9 w-56 rounded-md border bg-background px-2 text-sm" disabled={busy} aria-label={t('Responsible') + ' ' + (customer.company_name || '')}
            value={customer.responsible_user_id ?? ''} onChange={e => save(e.target.value)}>
            <option value="">{t('No responsible user')}</option>
            {collectors.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
        </select>
        {error && <span className="block text-xs text-red-600 dark:text-red-300">{error}</span>}
    </div>;
}

/** One user's target for one month. Empty clears it. */
function TargetCell({ userId, month, value, currency }: { userId: number; month: string; value: string | undefined; currency: string }) {
    const { t } = useTranslation();
    const [amount, setAmount] = useState(value ?? '');
    const [error, setError] = useState('');
    const save = () => {
        if ((value ?? '') === amount) return;
        router.put(route('double-entry.collection-targets.target'), { user_id: userId, month, amount: amount === '' ? null : amount }, {
            preserveScroll: true,
            onError: (e) => setError(e.amount || Object.values(e)[0] || ''),
            onSuccess: () => setError(''),
        });
    };

    return <div>
        <input className="h-8 w-24 rounded-md border bg-background px-2 text-end text-sm" type="number" step="0.01" min="0" value={amount}
            aria-label={t('Target') + ' ' + month + ' ' + currency} onChange={e => setAmount(e.target.value)} onBlur={save}
            onKeyDown={e => { if (e.key === 'Enter') { e.preventDefault(); save(); } }} />
        {error && <span className="block w-24 text-xs text-red-600 dark:text-red-300">{error}</span>}
    </div>;
}

/** Finance phase 2 stage C4 (Shakir #25): a Responsible user per customer and monthly collection targets per user. */
export default function Index({ customers, collectors, targets, year, search, baseCurrency }: {
    customers: Page; collectors: Collector[]; targets: Record<string, Record<string, string>>; year: number; search: string; baseCurrency: string;
}) {
    const { t } = useTranslation();
    useFlashMessages();
    const [query, setQuery] = useState(search);
    const months = Array.from({ length: 12 }, (_, i) => `${year}-${String(i + 1).padStart(2, '0')}`);
    const goYear = (y: number) => router.get(route('double-entry.collection-targets.index'), { year: y, search }, { preserveState: false, preserveScroll: true });

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Reports') }, { label: t('Collectors and Targets') }]} pageTitle={t('Collectors and Targets')}>
        <Head title={t('Collectors and Targets')} />
        <div className="space-y-6">
            <p className="text-sm text-muted-foreground">
                {t('Set who is responsible for collecting from each customer, and a monthly collection target for each responsible user. The Collections report in Finance Reports compares cash collected with these targets. Nothing is posted.')}
            </p>

            <Card>
                <CardHeader><CardTitle>{t('Monthly collection targets')} ({baseCurrency})</CardTitle></CardHeader>
                <CardContent className="space-y-3">
                    <div className="flex items-center gap-2">
                        <Button size="sm" variant="outline" onClick={() => goYear(year - 1)}>{year - 1}</Button>
                        <span className="font-medium">{year}</span>
                        <Button size="sm" variant="outline" onClick={() => goYear(year + 1)}>{year + 1}</Button>
                    </div>
                    {collectors.length === 0 ? <p className="text-sm text-muted-foreground">{t('No active users in this company.')}</p> :
                        <div className="overflow-x-auto"><table className="text-sm">
                            <thead><tr className="border-b text-muted-foreground"><th className="py-2 pe-3 text-start">{t('User')}</th>
                                {months.map(m => <th key={m} className="px-1 py-2 text-end">{m.slice(5)}</th>)}</tr></thead>
                            <tbody>{collectors.map(c => <tr key={`${c.id}-${year}`} className="border-b">
                                <td className="py-2 pe-3 whitespace-nowrap">{c.name}</td>
                                {months.map(m => <td key={m} className="px-1 py-1"><TargetCell userId={c.id} month={m} value={targets[c.id]?.[m]} currency={baseCurrency} /></td>)}
                            </tr>)}</tbody>
                        </table></div>}
                    <p className="text-xs text-muted-foreground">{t('Leave a month empty when there is no target. Changes save when you leave the box or press Enter.')}</p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader><CardTitle>{t('Responsible user per customer')}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <form className="flex gap-2" onSubmit={e => { e.preventDefault(); router.get(route('double-entry.collection-targets.index'), { search: query, year }, { preserveState: true }); }}>
                        <input className="h-9 w-64 rounded-md border bg-background px-3 text-sm" value={query} onChange={e => setQuery(e.target.value)} placeholder={t('Search customer')} aria-label={t('Search customer')} />
                        <Button type="submit" variant="outline">{t('Search')}</Button>
                    </form>
                    <table className="w-full text-sm">
                        <thead><tr className="border-b text-muted-foreground"><th className="py-2 text-start">{t('Customer')}</th><th className="py-2 text-start">{t('Code')}</th><th className="py-2 text-start">{t('Responsible')}</th></tr></thead>
                        <tbody>{customers.data.map(c => <tr key={c.id} className="border-b">
                            <td className="py-2">{c.company_name}</td><td className="py-2">{c.customer_code}</td>
                            <td className="py-2"><ResponsibleCell customer={c} collectors={collectors} /></td>
                        </tr>)}</tbody>
                    </table>
                    <div className="flex flex-wrap gap-1">{customers.links.map((l, i) => <Button key={i} size="sm" variant={l.active ? 'default' : 'outline'} disabled={!l.url}
                        onClick={() => l.url && router.get(l.url, {}, { preserveState: true })}><span dangerouslySetInnerHTML={{ __html: l.label }} /></Button>)}</div>
                </CardContent>
            </Card>
        </div>
    </AuthenticatedLayout>;
}
