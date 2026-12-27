import { Head, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

/** Finance phase 2 E2b (PROVISIONAL, Shakir #8): translation rates and the opening translation of one group company. Nothing is posted. */
export default function Translation({ member, homeCurrency, canApprove, userId, rates, openings, equity, start, closes, period, preview }: {
    member: { id: number; name: string; currency: string | null }; homeCurrency: string | null; canApprove: boolean; userId: number;
    rates: any[]; openings: any[]; equity: { id: number; code: string; name: string; own: number }[]; start: string | null;
    closes: any[]; period: { from: string | null; to: string | null }; preview: any | null;
}) {
    const { t } = useTranslation();
    useFlashMessages();
    const input = 'h-9 rounded-md border bg-background px-2 text-sm';
    const money = (v: number) => Number(v).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const typeLabel: Record<string, string> = { closing: t('Closing rate'), average: t('Average rate'), spot: t('Spot rate (equity movements)') };
    const statusLabel: Record<string, string> = { draft: t('Draft'), approved: t('Approved'), superseded: t('Superseded'), discarded: t('Discarded') };
    const rate = useForm({ rate_type: 'closing', date_from: '', date_to: '', rate: '', source: '' });
    const [openStart, setOpenStart] = useState(start ?? '');
    const opening = useForm<{ start_date: string; opening_cta: string; source: string; lines: Record<number, string> }>({ start_date: start ?? '', opening_cta: '', source: '', lines: {} });
    const sameCurrency = member.currency !== null && member.currency === homeCurrency;

    const action = (name: string, params: any[]) => router.post(route(name, params), {}, { preserveScroll: true });
    const [from, setFrom] = useState(period.from ?? '');
    const [to, setTo] = useState(period.to ?? '');
    const [closeError, setCloseError] = useState<string | null>(null);
    const rateTypeLabel: Record<string, string> = { closing: t('closing'), average: t('average'), historical: t('historical'), bridge: t('year-end close') };
    const showPreview = () => router.get(route('double-entry.group-reporting.translation.setup', member.id), { from, to, ...(start ? { start } : {}) }, { preserveScroll: true });
    const prepare = () => router.post(route('double-entry.group-reporting.translation.closes.store', member.id), { period_from: from, period_to: to },
        { preserveScroll: true, onError: e => setCloseError(Object.values(e).join(' ')), onSuccess: () => setCloseError(null) });
    const fmt = (v: number | null) => v === null || v === undefined ? t('Not translated') : money(v);

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Group Reporting'), url: route('double-entry.group-reporting.index') }, { label: member.name }, { label: t('Translation rates') }]} pageTitle={t('Translation rates')}>
        <Head title={t('Translation rates')} />
        <div className="space-y-4">
            <Card><CardContent className="space-y-2 pt-6 text-sm text-muted-foreground">
                <p>{t('Provisional. Rates turn :from amounts into :to: amount x rate = group amount. Assets and liabilities use the closing rate, income and expenses the average rate of the period, and each equity movement the spot rate of its date. A rate is used only after a different user approves it, and an approved rate is never changed: a correction is a new version. A missing rate is never assumed to be 1.', { from: member.currency ?? '?', to: homeCurrency ?? '?' })}</p>
                {sameCurrency && <p className="text-amber-700">{t('This company keeps its books in the group currency, so no rates are needed.')}</p>}
            </CardContent></Card>

            {!sameCurrency && <Card><CardHeader><CardTitle>{t('Enter a rate')}</CardTitle></CardHeader><CardContent>
                <form className="flex flex-wrap items-end gap-2 text-sm" onSubmit={e => { e.preventDefault(); rate.post(route('double-entry.group-reporting.translation.rates.store', member.id), { preserveScroll: true, onSuccess: () => rate.reset() }); }}>
                    <select className={input} value={rate.data.rate_type} onChange={e => rate.setData('rate_type', e.target.value)} aria-label={t('Rate type')}>
                        {Object.entries(typeLabel).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select>
                    <label className="flex flex-col">{rate.data.rate_type === 'average' ? t('From') : t('Date')}<input type="date" className={input} value={rate.data.date_from} onChange={e => rate.setData('date_from', e.target.value)} /></label>
                    {rate.data.rate_type === 'average' && <label className="flex flex-col">{t('To')}<input type="date" className={input} value={rate.data.date_to} onChange={e => rate.setData('date_to', e.target.value)} /></label>}
                    <label className="flex flex-col">{t('Rate')}<input type="number" step="0.0000000001" className={input} value={rate.data.rate} onChange={e => rate.setData('rate', e.target.value)} /></label>
                    <label className="flex flex-col">{t('Source')}<input className={input + ' w-64'} placeholder={t('e.g. central bank rate of 31-12-2026')} value={rate.data.source} onChange={e => rate.setData('source', e.target.value)} /></label>
                    <Button size="sm" disabled={rate.processing}>{t('Save as draft')}</Button>
                </form>
                {Object.values(rate.errors).map((m, i) => <p key={i} className="mt-1 text-sm text-red-600">{m}</p>)}
            </CardContent></Card>}

            <Card><CardHeader><CardTitle>{t('Rates')}</CardTitle></CardHeader><CardContent>
                {rates.length === 0 ? <p className="text-sm text-muted-foreground">{t('No rates yet.')}</p>
                    : <table className="w-full text-sm"><thead><tr className="text-muted-foreground"><th className="text-start">{t('Type')}</th><th className="text-start">{t('Period')}</th>
                        <th className="text-end">{t('Rate')}</th><th className="text-start">{t('Source')}</th><th className="text-start">{t('Version')}</th><th className="text-start">{t('Status')}</th><th /></tr></thead>
                        <tbody>{rates.map(r => <tr key={r.id} className="border-t">
                            <td>{typeLabel[r.rate_type]}</td><td>{r.date_from}{r.date_to !== r.date_from ? ' - ' + r.date_to : ''}</td>
                            <td className="text-end">{Number(r.rate).toFixed(6)}</td><td>{r.source}</td><td>{r.version}</td>
                            <td>{statusLabel[r.status] ?? r.status}<div className="text-xs text-muted-foreground">{t('Entered by :name', { name: r.entered_name ?? '?' })}{r.approved_name ? ', ' + t('approved by :name', { name: r.approved_name }) : ''}</div></td>
                            <td className="space-x-1 text-end">{r.status === 'draft' && <>
                                {canApprove && r.entered_by !== userId && <Button size="sm" onClick={() => action('double-entry.group-reporting.translation.rates.approve', [member.id, r.id])}>{t('Approve')}</Button>}
                                <Button size="sm" variant="outline" onClick={() => action('double-entry.group-reporting.translation.rates.discard', [member.id, r.id])}>{t('Discard')}</Button></>}</td>
                        </tr>)}</tbody></table>}
            </CardContent></Card>

            <Card><CardHeader><CardTitle>{t('Opening translation (first period)')}</CardTitle></CardHeader><CardContent className="space-y-3 text-sm">
                <p className="text-muted-foreground">{t('For the first period there is no earlier translated close. Enter the historical group-currency amount of each equity account at the start date, and the opening translation adjustment (enter 0 if there is none). Later periods take their opening from the approved close of the period before.')}</p>
                <div className="flex flex-wrap items-end gap-2">
                    <label className="flex flex-col">{t('Start date')}<input type="date" className={input} value={openStart} onChange={e => setOpenStart(e.target.value)} /></label>
                    <Button size="sm" variant="outline" onClick={() => router.get(route('double-entry.group-reporting.translation.setup', member.id), { start: openStart }, { preserveScroll: true })}>{t('Show equity at this date')}</Button>
                </div>
                {start && <form className="space-y-2" onSubmit={e => { e.preventDefault(); opening.transform(d => ({ ...d, start_date: start })); opening.post(route('double-entry.group-reporting.translation.openings.store', member.id), { preserveScroll: true }); }}>
                    <table className="w-full"><thead><tr className="text-muted-foreground"><th className="text-start">{t('Equity account')}</th><th className="text-end">{t('Own currency (:c)', { c: member.currency ?? '?' })}</th>
                        <th className="text-end">{t('Group currency (:c)', { c: homeCurrency ?? '?' })}</th><th className="text-end">{t('Implied rate')}</th></tr></thead>
                        <tbody>{equity.map(e => { const g = opening.data.lines[e.id]; const implied = g && e.own ? Number(g) / e.own : null; return <tr key={e.id} className="border-t">
                            <td>{e.code} - {e.name}</td><td className="text-end">{money(e.own)}</td>
                            <td className="text-end"><input type="number" step="0.01" className={input + ' w-40 text-end'} value={g ?? ''} onChange={ev => opening.setData('lines', { ...opening.data.lines, [e.id]: ev.target.value })} aria-label={e.code} /></td>
                            <td className="text-end">{implied ? implied.toFixed(6) : ''}</td></tr>; })}</tbody></table>
                    <div className="flex flex-wrap items-end gap-2">
                        <label className="flex flex-col">{t('Opening translation adjustment (CTA)')}<input type="number" step="0.01" className={input} value={opening.data.opening_cta} onChange={e => opening.setData('opening_cta', e.target.value)} /></label>
                        <label className="flex flex-col">{t('Source')}<input className={input + ' w-72'} value={opening.data.source} onChange={e => opening.setData('source', e.target.value)} /></label>
                        <Button size="sm" disabled={opening.processing}>{t('Save as draft')}</Button>
                    </div>
                    {Object.values(opening.errors).map((m, i) => <p key={i} className="text-red-600">{m}</p>)}
                </form>}
                {openings.length > 0 && <table className="w-full"><thead><tr className="text-muted-foreground"><th className="text-start">{t('Start date')}</th><th className="text-end">{t('Opening CTA')}</th>
                    <th className="text-start">{t('Source')}</th><th className="text-start">{t('Status')}</th><th /></tr></thead>
                    <tbody>{openings.map(o => <tr key={o.id} className="border-t"><td>{o.start_date}</td><td className="text-end">{money(o.opening_cta)}</td><td>{o.source}</td>
                        <td>{statusLabel[o.status] ?? o.status}<div className="text-xs text-muted-foreground">{t('Entered by :name', { name: o.entered_name ?? '?' })}{o.approved_name ? ', ' + t('approved by :name', { name: o.approved_name }) : ''}</div></td>
                        <td className="text-end">{o.status === 'draft' && canApprove && o.entered_by !== userId && <Button size="sm" onClick={() => action('double-entry.group-reporting.translation.openings.approve', [member.id, o.id])}>{t('Approve')}</Button>}</td></tr>)}</tbody></table>}
            </CardContent></Card>

            <Card><CardHeader><CardTitle>{t('Translate a period and close it')}</CardTitle></CardHeader><CardContent className="space-y-3 text-sm">
                <p className="text-muted-foreground">{t('Shows this company translated into :to for one period. A complete translation can be closed: one user prepares the close and another approves it. A close is a saved snapshot that the next period starts from. If journals, maps or rates change later, the close is marked stale and the next period cannot be closed until it is restated. Nothing is posted.', { to: homeCurrency ?? '?' })}</p>
                <div className="flex flex-wrap items-end gap-2">
                    <label className="flex flex-col">{t('From')}<input type="date" className={input} value={from} onChange={e => setFrom(e.target.value)} /></label>
                    <label className="flex flex-col">{t('To')}<input type="date" className={input} value={to} onChange={e => setTo(e.target.value)} /></label>
                    <Button size="sm" variant="outline" disabled={!from || !to} onClick={showPreview}>{t('Show translation')}</Button>
                    <Button size="sm" disabled={!preview || !preview.complete || preview.from !== from || preview.to !== to} onClick={prepare}>{t('Prepare close')}</Button>
                </div>
                {closeError && <p className="text-red-600">{closeError}</p>}
                {preview && <div className="space-y-2">
                    <p className={preview.complete ? 'text-green-700' : 'text-amber-700'}>{preview.complete ? t('Complete: every balance is translated.') : t('Partial: this company is not ready for the group statements.')}</p>
                    {preview.reasons.length > 0 && <ul className="list-disc ps-5 text-amber-700">{preview.reasons.map((r: string, i: number) => <li key={i}>{r}</li>)}</ul>}
                    <table className="w-full"><thead><tr className="text-muted-foreground"><th className="text-start">{t('Account')}</th><th className="text-start">{t('Group account')}</th>
                        <th className="text-end">{t('Own currency')}</th><th className="text-start">{t('Rate used')}</th><th className="text-end">{t('Group currency')}</th></tr></thead>
                        <tbody>{preview.rows.map((r: any, i: number) => <tr key={i} className={'border-t' + (r.group === null ? ' text-amber-700' : '')}>
                            <td>{(r.code ? r.code + ' ' : '') + r.name}{r.note && <div className="text-xs">{r.note}</div>}</td><td>{r.group_account ?? t('Not mapped')}</td>
                            <td className="text-end">{money(r.own)}</td><td>{rateTypeLabel[r.rate_type] ?? ''}{r.rate !== null && r.rate !== undefined ? ' ' + Number(r.rate).toFixed(6) : ''}</td><td className="text-end">{fmt(r.group)}</td>
                        </tr>)}
                        <tr className="border-t font-medium"><td colSpan={4}>{t('Translated total before the adjustment')}</td><td className="text-end">{money(preview.translated_total)}</td></tr>
                        {preview.complete && <>
                            <tr><td colSpan={4}>{t('Translation adjustment (CTA) at the start')}</td><td className="text-end">{fmt(preview.opening_cta)}</td></tr>
                            <tr><td colSpan={4}>{t('Translation adjustment (CTA) movement in the period')}</td><td className="text-end">{fmt(preview.cta_movement)}</td></tr>
                            <tr className="font-medium"><td colSpan={4}>{t('Translation adjustment (CTA) at the end')}</td><td className="text-end">{fmt(preview.closing_cta)}</td></tr>
                            <tr><td colSpan={4}>{t('Translation rounding')}</td><td className="text-end">{fmt(preview.rounding)}</td></tr>
                        </>}</tbody></table>
                </div>}
                <h3 className="pt-2 font-medium">{t('Closes')}</h3>
                {closes.length === 0 ? <p className="text-muted-foreground">{t('No closes yet.')}</p>
                    : <table className="w-full"><thead><tr className="text-muted-foreground"><th className="text-start">{t('Period')}</th><th className="text-end">{t('Translation adjustment (CTA) at the end')}</th>
                        <th className="text-end">{t('Movement')}</th><th className="text-start">{t('Status')}</th><th /></tr></thead>
                        <tbody>{closes.map(c => <tr key={c.id} className="border-t">
                            <td>{c.period_from} - {c.period_to}</td><td className="text-end">{money(c.closing_cta)}</td><td className="text-end">{money(c.cta_movement)}</td>
                            <td>{statusLabel[c.status] ?? c.status}{c.stale.length > 0 && <div className="text-xs text-red-600">{t('Stale')}: {c.stale.join(' ')}</div>}</td>
                            <td className="text-end">{c.status === 'draft' && canApprove && c.entered_by !== userId && <Button size="sm" onClick={() => action('double-entry.group-reporting.translation.closes.approve', [member.id, c.id])}>{t('Approve')}</Button>}</td>
                        </tr>)}</tbody></table>}
            </CardContent></Card>
        </div>
    </AuthenticatedLayout>;
}
