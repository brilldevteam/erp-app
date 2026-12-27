import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Fragment, useMemo, useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

interface Budget { id: number; name: string; kind: string; status: string; fiscal_year_start: string; source: string | null }
interface Account { id: number; label: string; group: string }
interface Centre { id: number; code: string; name: string; is_active: boolean }

const GROUPS: [string, string][] = [
    ['revenue', 'Revenue'], ['cost_of_sales', 'Cost of Sales'], ['operating_expenses', 'Operating Expenses'],
    ['other_income', 'Other Income'], ['finance_costs', 'Finance Costs'], ['tax', 'Tax'], ['other', 'Other accounts'],
];

/**
 * Finance phase 2, Planning B1a: account x month budget grid for one cost centre (or none).
 * B1b: a forecast's closed months hold the posted actual and are read-only; an approved forecast is never moved back
 * to draft, a new forecast version is made instead.
 */
export default function Edit({ budget, months, accounts, lines, costCentres, costCentre, canApprove, baseCurrency, closedMonths = [], changedActuals = [] }: {
    budget: Budget; months: string[]; accounts: Account[]; lines: Record<string, Record<string, string>>;
    costCentres: Centre[]; costCentre: number | null; canApprove: boolean; baseCurrency: string;
    closedMonths?: string[]; changedActuals?: string[];
}) {
    const { t } = useTranslation();
    useFlashMessages();
    const errors = usePage().props.errors as Record<string, string>;
    const editable = budget.status === 'draft';
    const forecast = budget.kind === 'forecast';
    const closed = (m: string) => forecast && closedMonths.includes(m);
    const openMonths = months.filter(m => !closed(m));
    const changed = new Set(changedActuals);
    const [amounts, setAmounts] = useState<Record<string, Record<string, string>>>(() => JSON.parse(JSON.stringify(lines)));
    const [dirty, setDirty] = useState<Record<string, true>>({});
    const [search, setSearch] = useState('');
    const [onlyUsed, setOnlyUsed] = useState(!editable);
    const [saving, setSaving] = useState(false);

    const total = (id: number) => months.reduce((sum, m) => sum + (parseFloat(amounts[id]?.[m] ?? '') || 0), 0);
    const setCell = (id: number, month: string, value: string) => {
        setAmounts(prev => ({ ...prev, [id]: { ...(prev[id] ?? {}), [month]: value } }));
        setDirty(prev => ({ ...prev, [id]: true }));
    };
    // Spreads a total over the open months only; a forecast's closed months keep their actual.
    const spread = (id: number, value: string) => {
        if (!openMonths.length) return;
        const yearly = Math.round((parseFloat(value) || 0) * 100);
        const each = Math.trunc(yearly / openMonths.length);
        const row: Record<string, string> = { ...(amounts[id] ?? {}) };
        openMonths.forEach((m, i) => { const cents = i === openMonths.length - 1 ? yearly - each * (openMonths.length - 1) : each; row[m] = cents === 0 ? '' : (cents / 100).toFixed(2); });
        setAmounts(prev => ({ ...prev, [id]: row }));
        setDirty(prev => ({ ...prev, [id]: true }));
    };
    const visible = useMemo(() => accounts.filter(a => (!search || a.label.toLowerCase().includes(search.toLowerCase()))
        && (!onlyUsed || months.some(m => (amounts[a.id]?.[m] ?? '') !== ''))), [accounts, search, onlyUsed, amounts, months]);
    const save = () => {
        const rows = Object.keys(dirty).map(id => ({ account_id: Number(id), amounts: Object.fromEntries(openMonths.map(m => [m, amounts[id]?.[m] === '' || amounts[id]?.[m] === undefined ? null : amounts[id][m]])) }));
        setSaving(true);
        router.put(route('double-entry.budgets.lines', budget.id), { cost_centre_id: costCentre, rows }, {
            preserveScroll: true, onSuccess: () => setDirty({}), onFinish: () => setSaving(false),
        });
    };
    const changeCentre = (value: string) => router.get(route('double-entry.budgets.edit', budget.id), value ? { cost_centre: value } : {}, { preserveScroll: true });
    const statusLabel = budget.status === 'approved' ? t('Approved') : budget.status === 'archived' ? t('Archived') : t('Draft');
    const money = (n: number) => n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Accounting') }, { label: t('Budgets'), url: route('double-entry.budgets.index') }, { label: budget.name }]} pageTitle={budget.name}>
        <Head title={budget.name} />
        <div className="space-y-4">
            <div className="flex flex-wrap items-center gap-3 text-sm">
                <span>{forecast ? t('Forecast') : t('Budget')} · {statusLabel} · {months[0]} {t('to')} {months[months.length - 1]} · {baseCurrency}{budget.source ? ` · ${t('From {{name}}', { name: budget.source })}` : ''}</span>
                <span className="flex-1" />
                {editable && canApprove && <Button size="sm" onClick={() => router.post(route('double-entry.budgets.approve', budget.id), {}, { preserveScroll: true })}>{t('Approve')}</Button>}
                {budget.status === 'approved' && <Button size="sm" onClick={() => { const name = window.prompt(t('Name of the new forecast'), `${budget.name} ${t('forecast')}`); if (name) router.post(route('double-entry.budgets.forecast', budget.id), { name }); }}>{forecast ? t('Make new forecast version') : t('Make forecast')}</Button>}
                {budget.status !== 'draft' && !(forecast && budget.status === 'approved') && <Button size="sm" variant="outline" onClick={() => router.put(route('double-entry.budgets.status', budget.id), { status: 'draft' }, { preserveScroll: true })}>{t('Move back to draft')}</Button>}
                {budget.status !== 'archived' && <Button size="sm" variant="outline" onClick={() => router.put(route('double-entry.budgets.status', budget.id), { status: 'archived' }, { preserveScroll: true })}>{t('Archive')}</Button>}
                {editable && <Button size="sm" variant="outline" onClick={() => { if (confirm(t('Delete this draft budget?'))) router.delete(route('double-entry.budgets.destroy', budget.id)); }}>{t('Delete')}</Button>}
            </div>
            {forecast && closedMonths.length > 0 && <p className="rounded-md border bg-muted/40 p-2 text-sm">{t('Closed months ({{from}} to {{to}}) hold the posted actual and cannot be changed.', { from: closedMonths[0], to: closedMonths[closedMonths.length - 1] })}</p>}
            {changed.size > 0 && <p className="rounded-md border border-amber-300 bg-amber-50 p-2 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-200">{t('{{count}} closed-month amount(s) differ from the current posted actual, for example after a month was reopened. They are marked below and were not changed. Make a new forecast version to use the new actuals.', { count: changed.size })}</p>}
            {errors.budget && <p className="rounded-md border border-red-300 bg-red-50 p-2 text-sm text-red-700 dark:bg-red-950 dark:text-red-200">{errors.budget}</p>}
            {Object.entries(errors).filter(([k]) => k !== 'budget').slice(0, 3).map(([k, v]) => <p key={k} className="text-sm text-red-600 dark:text-red-300">{v}</p>)}

            <Card>
                <CardHeader><CardTitle>{t('Budget amounts')}</CardTitle></CardHeader>
                <CardContent className="space-y-3">
                    <div className="flex flex-wrap items-center gap-3">
                        <select className="h-9 w-64 rounded-md border bg-background px-2 text-sm" value={costCentre ?? ''} onChange={e => changeCentre(e.target.value)} aria-label={t('Cost Centre')}>
                            <option value="">{t('No cost centre')}</option>
                            {costCentres.map(c => <option key={c.id} value={c.id}>{c.code} - {c.name}{c.is_active ? '' : ` (${t('Inactive')})`}</option>)}
                        </select>
                        <input className="h-9 w-64 rounded-md border bg-background px-3 text-sm" placeholder={t('Search account')} aria-label={t('Search account')} value={search} onChange={e => setSearch(e.target.value)} />
                        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={onlyUsed} onChange={e => setOnlyUsed(e.target.checked)} />{t('Only accounts with amounts')}</label>
                        <span className="flex-1" />
                        {editable && <Button onClick={save} disabled={saving || Object.keys(dirty).length === 0}>{t('Save')}{Object.keys(dirty).length > 0 ? ` (${Object.keys(dirty).length})` : ''}</Button>}
                    </div>
                    <p className="text-xs text-muted-foreground">{t('Enter income as positive amounts and costs as positive amounts. Type a yearly total in "Spread" to split it evenly over the 12 months. Empty months have no budget. Changes are saved only when you press Save.')}</p>
                    <div className="max-h-[65vh] overflow-auto"><table className="text-sm">
                        <thead className="sticky top-0 bg-background"><tr className="border-b text-muted-foreground">
                            <th className="sticky start-0 bg-background py-2 pe-3 text-start">{t('Account')}</th>
                            {editable && <th className="px-1 py-2 text-end">{t('Spread')}</th>}
                            {months.map(m => <th key={m} className="px-1 py-2 text-end whitespace-nowrap">{m}{closed(m) && <span className="block text-xs font-normal">{t('Actual')}</span>}</th>)}
                            <th className="px-2 py-2 text-end">{t('Total')}</th>
                        </tr></thead>
                        <tbody>{GROUPS.map(([group, label]) => {
                            const rows = visible.filter(a => a.group === group);
                            if (!rows.length) return null;
                            return <Fragment key={group}>
                                <tr><td colSpan={months.length + 3} className="pt-3 pb-1 font-semibold">{t(label)}</td></tr>
                                {rows.map(a => <tr key={a.id} className={`border-b ${dirty[a.id] ? 'bg-amber-50 dark:bg-amber-950/30' : ''}`}>
                                    <td className="sticky start-0 bg-background py-1 pe-3 whitespace-nowrap">{a.label}</td>
                                    {editable && <td className="px-1 py-1"><input className="h-8 w-24 rounded-md border bg-background px-2 text-end" type="number" step="0.01" aria-label={t('Spread') + ' ' + a.label}
                                        onKeyDown={e => { if (e.key === 'Enter') { e.preventDefault(); spread(a.id, (e.target as HTMLInputElement).value); (e.target as HTMLInputElement).value = ''; } }}
                                        onBlur={e => { if (e.target.value !== '') { spread(a.id, e.target.value); e.target.value = ''; } }} /></td>}
                                    {months.map(m => <td key={m} className={`px-1 py-1 ${changed.has(`${a.id}|${m}`) ? 'bg-amber-100 dark:bg-amber-900/40' : ''}`} title={changed.has(`${a.id}|${m}`) ? t('The posted actual has changed since this month was locked.') : undefined}>
                                        {editable && !closed(m) ? <input className="h-8 w-24 rounded-md border bg-background px-2 text-end" type="number" step="0.01" aria-label={a.label + ' ' + m}
                                            value={amounts[a.id]?.[m] ?? ''} onChange={e => setCell(a.id, m, e.target.value)} />
                                            : <span className="block w-24 text-end">{amounts[a.id]?.[m] ? money(parseFloat(amounts[a.id][m])) : ''}</span>}
                                    </td>)}
                                    <td className="px-2 py-1 text-end font-medium whitespace-nowrap">{money(total(a.id))}</td>
                                </tr>)}
                            </Fragment>;
                        })}</tbody>
                    </table></div>
                    {visible.length === 0 && <p className="text-sm text-muted-foreground">{t('No accounts to show.')}</p>}
                </CardContent>
            </Card>
            <Link className="text-sm text-primary hover:underline" href={route('double-entry.budgets.index')}>{t('Back to budgets')}</Link>
        </div>
    </AuthenticatedLayout>;
}
