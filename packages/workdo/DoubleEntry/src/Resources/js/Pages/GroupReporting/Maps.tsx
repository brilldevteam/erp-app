import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

interface Row { id: number; code: string; name: string; category: string | null; active: boolean; balance: number; chart_opening: number; source: string; reason: string | null; group_account_id: number | null; group_account: string | null }
interface GroupAccount { id: number; code: string; name: string; category: string }

/** Finance phase 2 E2b (PROVISIONAL, Shakir #8): map one group company's accounts to this company's chart. Nothing is posted. */
export default function Maps({ member, homeCurrency, asOf, mapping }: {
    member: { id: number; name: string; currency: string | null }; homeCurrency: string | null; asOf: string;
    mapping: { rows: Row[]; outside: number; totals: Record<string, number>; check: { listed_debit: number; full_debit: number; gap: number; net: number };
        chart_opening: number; unmapped_with_balance: number; excluded_with_balance: number; group_accounts: GroupAccount[]; duplicate_codes: string[] };
}) {
    const { t } = useTranslation();
    useFlashMessages();
    const [only, setOnly] = useState(false);
    const [date, setDate] = useState(asOf);
    const money = (v: number) => Number(v).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const sourceLabel: Record<string, string> = { manual: t('Mapped by hand'), auto: t('Same code'), unmapped: t('Not mapped'), excluded: t('Excluded') };
    const save = (row: Row, value: string) => router.put(route('double-entry.group-reporting.translation.maps.save', member.id),
        { member_account_id: row.id, group_account_id: value ? Number(value) : null }, { preserveScroll: true });
    const rows = only ? mapping.rows.filter(r => r.source === 'unmapped' || r.source === 'excluded') : mapping.rows;

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Group Reporting'), url: route('double-entry.group-reporting.index') }, { label: member.name }, { label: t('Account maps') }]} pageTitle={t('Account maps')}>
        <Head title={t('Account maps')} />
        <div className="space-y-4">
            <Card><CardContent className="space-y-2 pt-6 text-sm">
                <p className="text-muted-foreground">{t('Provisional. Each account of :company is matched to an account of this company with the same code and category, unless you map it by hand. Accounts that are not mapped or are excluded are left out of the group figures, and the group total is labelled Partial. Nothing is posted.', { company: member.name })}</p>
                <p className="text-muted-foreground">{t('Balances come from posted journals only, as of the date below, in :currency. Chart of accounts opening balances are not added.', { currency: member.currency ?? '?' })}</p>
                <div className="flex flex-wrap items-end gap-2">
                    <input type="date" className="h-9 rounded-md border bg-background px-2" value={date} onChange={e => setDate(e.target.value)} aria-label={t('As of')} />
                    <Button size="sm" variant="outline" onClick={() => router.get(route('double-entry.group-reporting.translation.maps', member.id), { as_of: date }, { preserveScroll: true })}>{t('Show')}</Button>
                    <label className="ms-4 flex items-center gap-2"><input type="checkbox" checked={only} onChange={e => setOnly(e.target.checked)} />{t('Only accounts that are not mapped or are excluded')}</label>
                </div>
            </CardContent></Card>

            <Card><CardHeader><CardTitle>{t('Check against the full trial balance')}</CardTitle></CardHeader><CardContent className="text-sm">
                <table className="w-full"><tbody>
                    <tr><td>{t('Mapped')}</td><td className="text-end">{money(mapping.totals.mapped)}</td></tr>
                    <tr><td>{t('Not mapped')}</td><td className="text-end">{money(mapping.totals.unmapped)}</td></tr>
                    <tr><td>{t('Excluded')}</td><td className="text-end">{money(mapping.totals.excluded)}</td></tr>
                    {Math.abs(mapping.outside) >= 0.01 && <tr><td className="ps-4 text-muted-foreground">{t('of which: lines on accounts outside this company\'s chart')}</td><td className="text-end">{money(mapping.outside)}</td></tr>}
                    <tr className="border-t font-medium"><td>{t('Debit balances listed less the full trial balance debit total (0 when they agree)')}</td>
                        <td className={'text-end ' + (Math.abs(mapping.check.gap) >= 0.01 ? 'text-red-600' : '')}>{money(mapping.check.gap)}</td></tr>
                    <tr className={Math.abs(mapping.chart_opening) >= 0.01 ? 'text-amber-700' : ''}><td>{t('Chart of accounts opening balances not in journals (not added; the company is Partial when this is not 0)')}</td>
                        <td className="text-end">{money(mapping.chart_opening)}</td></tr>
                </tbody></table>
                {mapping.duplicate_codes.length > 0 && <p className="mt-2 text-amber-700">{t('These codes appear more than once in this company\'s chart, so they are never matched automatically: :codes', { codes: mapping.duplicate_codes.join(', ') })}</p>}
            </CardContent></Card>

            <Card><CardHeader><CardTitle>{t('Accounts of :company', { company: member.name })}</CardTitle></CardHeader><CardContent>
                <table className="w-full text-sm"><thead><tr className="text-muted-foreground">
                    <th className="text-start">{t('Account')}</th><th className="text-start">{t('Category')}</th><th className="text-end">{t('Balance')}</th>
                    <th className="text-start">{t('Status')}</th><th className="text-start">{t('Group account')}</th></tr></thead>
                    <tbody>{rows.map(r => <tr key={r.id} className={'border-t ' + ((r.source === 'unmapped' || r.source === 'excluded') && Math.abs(r.balance) >= 0.01 ? 'bg-amber-50' : '')}>
                        <td>{r.code} - {r.name}{!r.active && <span className="text-muted-foreground"> ({t('inactive')})</span>}</td>
                        <td>{r.category ? t(r.category) : t('none')}</td>
                        <td className="text-end">{money(r.balance)}</td>
                        <td>{sourceLabel[r.source]}{r.reason && <div className="text-xs text-muted-foreground">{r.reason}</div>}</td>
                        <td>{r.source === 'excluded' ? '' : <select className="h-8 w-full rounded-md border bg-background px-2 text-sm" value={r.source === 'manual' ? String(r.group_account_id) : ''}
                            onChange={e => save(r, e.target.value)} aria-label={t('Group account')}>
                            <option value="">{r.source === 'auto' ? t('Same code: :account', { account: r.group_account ?? '' }) : t('Not mapped')}</option>
                            {mapping.group_accounts.filter(g => g.category === r.category).map(g => <option key={g.id} value={g.id}>{g.code} - {g.name}</option>)}
                        </select>}</td>
                    </tr>)}</tbody></table>
            </CardContent></Card>
        </div>
    </AuthenticatedLayout>;
}
