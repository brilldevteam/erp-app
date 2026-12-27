import { Head, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

type Line = { group_account_id: string; member_company_id: string; debit: string; credit: string; description: string };

/** Finance phase 2 E2c (PROVISIONAL, Shakir #8 part 2): group adjustments, ownership and the group period lock. Nothing is posted in any company. */
export default function Consolidation({ homeCurrency, members, accounts, lockedThrough, locks, ownership, adjustments, userId, can }: {
    homeCurrency: string | null; members: { id: number; name: string }[]; accounts: { id: number; label: string }[]; lockedThrough: string | null;
    locks: any[]; ownership: any[]; adjustments: any[]; userId: number; can: { adjust: boolean; approve: boolean; ownership: boolean; lock: boolean };
}) {
    const { t } = useTranslation();
    useFlashMessages();
    const input = 'h-9 rounded-md border bg-background px-2 text-sm';
    const money = (v: number) => Number(v).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const statusLabel: Record<string, string> = { draft: t('Draft'), posted: t('Posted'), cancelled: t('Cancelled'), discarded: t('Discarded'), stale: t('Stale') };
    const kindLabel: Record<string, string> = { manual: t('Manual'), elimination_balance: t('Balance elimination'), elimination_trade: t('Trade elimination'), cancellation: t('Cancelling entry') };
    const errorsOf = (e: Record<string, string>) => Object.values(e).map((m, i) => <p key={i} className="mt-1 text-sm text-red-600">{m}</p>);

    const lock = useForm({ closed_through: '', reason: '' });
    const reopen = useForm({ reason: '' });
    const own = useForm({ member_company_id: members[0] ? String(members[0].id) : '', percent: '100', effective_from: '', evidence: '' });
    const blank: Line = { group_account_id: '', member_company_id: '', debit: '', credit: '', description: '' };
    const adj = useForm<{ period_from: string; period_to: string; reference: string; reason: string; carry_forward: boolean; lines: Line[] }>(
        { period_from: '', period_to: '', reference: '', reason: '', carry_forward: false, lines: [{ ...blank }, { ...blank }] });
    const setLine = (i: number, k: keyof Line, v: string) => adj.setData('lines', adj.data.lines.map((l, j) => j === i ? { ...l, [k]: v } : l));
    const totals = adj.data.lines.reduce((s, l) => ({ dr: s.dr + (Number(l.debit) || 0), cr: s.cr + (Number(l.credit) || 0) }), { dr: 0, cr: 0 });
    const prop = useForm({ member_company_id: members[0] ? String(members[0].id) : '', kind: 'elimination_balance', period_from: '', period_to: '' });
    const [cancelFor, setCancelFor] = useState<number | null>(null);
    const cancel = useForm({ period_from: '', period_to: '', reason: '' });
    const action = (name: string, id: number) => router.post(route(name, id), {}, { preserveScroll: true });

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Group Reporting'), url: route('double-entry.group-reporting.index') }, { label: t('Group adjustments') }]} pageTitle={t('Group adjustments')}>
        <Head title={t('Group adjustments')} />
        <div className="space-y-4">
            <Card><CardContent className="space-y-2 pt-6 text-sm text-muted-foreground">
                <p>{t('Provisional. Group adjustments are entries in this company\'s chart, in :c, used only for the group statements. They never appear in any company\'s books, ledgers or reports. One user enters an adjustment and a different user posts it. A posted adjustment is never changed: cancelling it adds a posted entry that reverses it.', { c: homeCurrency ?? '?' })}</p>
                <p>{t('An adjustment counts only in its own period unless it is marked "carry forward". A carried adjustment keeps its balance-sheet lines in later periods, and its income and expense lines move into retained earnings.')}</p>
            </CardContent></Card>

            <Card><CardHeader><CardTitle>{t('Group period lock')}</CardTitle></CardHeader><CardContent className="space-y-3 text-sm">
                <p>{lockedThrough ? t('Group periods are closed up to :date. Adjustments, ownership confirmations and translation closes on or before it are refused.', { date: lockedThrough }) : t('No group period is closed.')}</p>
                {can.lock && <div className="flex flex-wrap items-end gap-2">
                    <label className="flex flex-col">{t('Close up to')}<input type="date" className={input} value={lock.data.closed_through} onChange={e => lock.setData('closed_through', e.target.value)} /></label>
                    <label className="flex flex-col">{t('Reason')}<input className={input + ' w-64'} value={lock.data.reason} onChange={e => lock.setData('reason', e.target.value)} /></label>
                    <Button size="sm" disabled={lock.processing} onClick={() => lock.post(route('double-entry.group-reporting.consolidation.lock'), { preserveScroll: true, onSuccess: () => lock.reset() })}>{t('Close group period')}</Button>
                    {lockedThrough && <><label className="flex flex-col">{t('Reason to reopen')}<input className={input + ' w-64'} value={reopen.data.reason} onChange={e => reopen.setData('reason', e.target.value)} /></label>
                        <Button size="sm" variant="outline" disabled={reopen.processing} onClick={() => reopen.post(route('double-entry.group-reporting.consolidation.lock.reopen'), { preserveScroll: true, onSuccess: () => reopen.reset() })}>{t('Reopen latest close')}</Button></>}
                </div>}
                {errorsOf({ ...lock.errors, ...reopen.errors })}
                {locks.length > 0 && <table className="w-full"><tbody>{locks.map(l => <tr key={l.id} className="border-t">
                    <td>{l.action === 'close' ? t('Closed up to :date', { date: l.closed_through }) : t('Reopened (lock now :date)', { date: l.closed_through ?? t('none') })}</td>
                    <td>{l.reason}</td><td className="text-muted-foreground">{l.by} {l.at}</td></tr>)}</tbody></table>}
            </CardContent></Card>

            <Card><CardHeader><CardTitle>{t('Ownership')}</CardTitle></CardHeader><CardContent className="space-y-3 text-sm">
                <p className="text-muted-foreground">{t('A statement is titled "Consolidated" only when every included company has a confirmed 100% ownership in force at the start of the period. Otherwise it is a "Pro-forma combined statement". Only 100% is supported: there is no non-controlling interest, goodwill or equity method.')}</p>
                {can.ownership && members.length > 0 && <div className="flex flex-wrap items-end gap-2">
                    <select className={input} value={own.data.member_company_id} onChange={e => own.setData('member_company_id', e.target.value)} aria-label={t('Company')}>
                        {members.map(m => <option key={m.id} value={m.id}>{m.name}</option>)}</select>
                    <label className="flex flex-col">{t('Percent')}<input type="number" step="0.0001" className={input + ' w-24'} value={own.data.percent} onChange={e => own.setData('percent', e.target.value)} /></label>
                    <label className="flex flex-col">{t('In force from')}<input type="date" className={input} value={own.data.effective_from} onChange={e => own.setData('effective_from', e.target.value)} /></label>
                    <label className="flex flex-col">{t('Evidence')}<input className={input + ' w-64'} placeholder={t('e.g. share register dated 01-01-2026')} value={own.data.evidence} onChange={e => own.setData('evidence', e.target.value)} /></label>
                    <Button size="sm" disabled={own.processing} onClick={() => own.post(route('double-entry.group-reporting.consolidation.ownership'), { preserveScroll: true, onSuccess: () => own.reset('evidence') })}>{t('Confirm ownership')}</Button>
                </div>}
                {errorsOf(own.errors)}
                {ownership.length === 0 ? <p className="text-muted-foreground">{t('No ownership confirmed yet.')}</p>
                    : <table className="w-full"><thead><tr className="text-muted-foreground"><th className="text-start">{t('Company')}</th><th className="text-end">{t('Percent')}</th>
                        <th className="text-start">{t('In force from')}</th><th className="text-start">{t('Evidence')}</th><th className="text-start">{t('Status')}</th></tr></thead>
                        <tbody>{ownership.map(o => <tr key={o.id} className="border-t"><td>{o.member}</td><td className="text-end">{o.percent}%</td><td>{o.effective_from}</td>
                            <td>{o.evidence}</td><td>{o.status === 'active' ? t('In force') : t('Superseded')}<div className="text-xs text-muted-foreground">{o.by} {o.at}</div></td></tr>)}</tbody></table>}
            </CardContent></Card>

            {can.adjust && <Card><CardHeader><CardTitle>{t('Propose eliminations')}</CardTitle></CardHeader><CardContent className="space-y-3 text-sm">
                <p className="text-muted-foreground">{t('Builds a draft from confirmed intercompany links only. Balance: the open receivable against the open payable at the period end, rebuilt from dated payments and write-offs; the smaller amount is proposed and any difference is shown, not eliminated. Trade: sales against purchases of linked documents dated in the period, before tax. Profit on intercompany stock still held is not eliminated. Only companies in the group currency can be eliminated.')}</p>
                <div className="flex flex-wrap items-end gap-2">
                    <select className={input} value={prop.data.member_company_id} onChange={e => prop.setData('member_company_id', e.target.value)} aria-label={t('Company')}>
                        {members.map(m => <option key={m.id} value={m.id}>{m.name}</option>)}</select>
                    <select className={input} value={prop.data.kind} onChange={e => prop.setData('kind', e.target.value)} aria-label={t('Kind')}>
                        <option value="elimination_balance">{t('Balance elimination')}</option><option value="elimination_trade">{t('Trade elimination')}</option></select>
                    <label className="flex flex-col">{t('From')}<input type="date" className={input} value={prop.data.period_from} onChange={e => prop.setData('period_from', e.target.value)} /></label>
                    <label className="flex flex-col">{t('To (adjustment date)')}<input type="date" className={input} value={prop.data.period_to} onChange={e => prop.setData('period_to', e.target.value)} /></label>
                    <Button size="sm" disabled={prop.processing} onClick={() => prop.post(route('double-entry.group-reporting.consolidation.proposals'), { preserveScroll: true })}>{t('Propose')}</Button>
                </div>
                {errorsOf(prop.errors)}
            </CardContent></Card>}

            {can.adjust && <Card><CardHeader><CardTitle>{t('New group adjustment')}</CardTitle></CardHeader><CardContent className="space-y-3 text-sm">
                <div className="flex flex-wrap items-end gap-2">
                    <label className="flex flex-col">{t('From')}<input type="date" className={input} value={adj.data.period_from} onChange={e => adj.setData('period_from', e.target.value)} /></label>
                    <label className="flex flex-col">{t('To (adjustment date)')}<input type="date" className={input} value={adj.data.period_to} onChange={e => adj.setData('period_to', e.target.value)} /></label>
                    <label className="flex flex-col">{t('Reference')}<input className={input} value={adj.data.reference} onChange={e => adj.setData('reference', e.target.value)} /></label>
                    <label className="flex flex-col">{t('Reason')}<input className={input + ' w-72'} value={adj.data.reason} onChange={e => adj.setData('reason', e.target.value)} /></label>
                    <label className="flex items-center gap-1"><input type="checkbox" checked={adj.data.carry_forward} onChange={e => adj.setData('carry_forward', e.target.checked)} />{t('Carry forward to later periods')}</label>
                </div>
                <table className="w-full"><thead><tr className="text-muted-foreground"><th className="text-start">{t('Group account')}</th><th className="text-start">{t('Company (optional)')}</th>
                    <th className="text-end">{t('Debit')}</th><th className="text-end">{t('Credit')}</th><th className="text-start">{t('Description')}</th><th /></tr></thead>
                    <tbody>{adj.data.lines.map((l, i) => <tr key={i}>
                        <td><select className={input + ' w-72'} value={l.group_account_id} onChange={e => setLine(i, 'group_account_id', e.target.value)} aria-label={t('Group account')}>
                            <option value="">{t('Choose')}</option>{accounts.map(a => <option key={a.id} value={a.id}>{a.label}</option>)}</select></td>
                        <td><select className={input} value={l.member_company_id} onChange={e => setLine(i, 'member_company_id', e.target.value)} aria-label={t('Company')}>
                            <option value="">-</option>{members.map(m => <option key={m.id} value={m.id}>{m.name}</option>)}</select></td>
                        <td><input type="number" step="0.01" min="0" className={input + ' w-28 text-end'} value={l.debit} onChange={e => setLine(i, 'debit', e.target.value)} aria-label={t('Debit')} /></td>
                        <td><input type="number" step="0.01" min="0" className={input + ' w-28 text-end'} value={l.credit} onChange={e => setLine(i, 'credit', e.target.value)} aria-label={t('Credit')} /></td>
                        <td><input className={input + ' w-56'} value={l.description} onChange={e => setLine(i, 'description', e.target.value)} aria-label={t('Description')} /></td>
                        <td>{adj.data.lines.length > 2 && <Button size="sm" variant="outline" onClick={() => adj.setData('lines', adj.data.lines.filter((_, j) => j !== i))}>{t('Remove')}</Button>}</td>
                    </tr>)}
                        <tr className="border-t font-medium"><td colSpan={2}>{t('Total')}</td><td className="text-end">{money(totals.dr)}</td><td className="text-end">{money(totals.cr)}</td>
                            <td className={Math.abs(totals.dr - totals.cr) >= 0.005 ? 'text-red-600' : 'text-green-700'}>{Math.abs(totals.dr - totals.cr) >= 0.005 ? t('Not balanced: :d', { d: money(totals.dr - totals.cr) }) : t('Balanced')}</td><td /></tr>
                    </tbody></table>
                <div className="flex gap-2">
                    <Button size="sm" variant="outline" onClick={() => adj.setData('lines', [...adj.data.lines, { ...blank }])}>{t('Add line')}</Button>
                    <Button size="sm" disabled={adj.processing} onClick={() => adj.post(route('double-entry.group-reporting.consolidation.adjustments.store'), { preserveScroll: true, onSuccess: () => adj.reset() })}>{t('Save as draft')}</Button>
                </div>
                {errorsOf(adj.errors as Record<string, string>)}
            </CardContent></Card>}

            <Card><CardHeader><CardTitle>{t('Group adjustments')}</CardTitle></CardHeader><CardContent className="space-y-2 text-sm">
                {adjustments.length === 0 ? <p className="text-muted-foreground">{t('No group adjustments yet.')}</p> : adjustments.map(a => <div key={a.id} className="rounded-md border p-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div><span className="font-medium">{a.reference || '#' + a.id}</span> · {kindLabel[a.kind] ?? a.kind} · {a.period_from} - {a.period_to} · {statusLabel[a.status] ?? a.status}
                            {a.carry_forward && <> · {t('Carried forward')}</>} · {money(a.total)}
                            <div className="text-xs text-muted-foreground">{a.reason} — {t('Entered by :name', { name: a.entered_name ?? '?' })}{a.approved_name ? ', ' + t('posted by :name', { name: a.approved_name }) : ''}</div></div>
                        <div className="space-x-1">
                            {a.status === 'draft' && can.approve && a.entered_by !== userId && <Button size="sm" onClick={() => action('double-entry.group-reporting.consolidation.adjustments.post', a.id)}>{t('Post')}</Button>}
                            {['draft', 'stale'].includes(a.status) && (can.approve || a.entered_by === userId) && <Button size="sm" variant="outline" onClick={() => action('double-entry.group-reporting.consolidation.adjustments.discard', a.id)}>{t('Discard')}</Button>}
                            {a.status === 'posted' && a.kind !== 'cancellation' && can.approve && <Button size="sm" variant="outline" onClick={() => setCancelFor(cancelFor === a.id ? null : a.id)}>{t('Cancel')}</Button>}
                        </div>
                    </div>
                    {cancelFor === a.id && <div className="mt-2 flex flex-wrap items-end gap-2">
                        <label className="flex flex-col">{t('Cancelling entry from')}<input type="date" className={input} value={cancel.data.period_from} onChange={e => cancel.setData('period_from', e.target.value)} /></label>
                        <label className="flex flex-col">{t('To')}<input type="date" className={input} value={cancel.data.period_to} onChange={e => cancel.setData('period_to', e.target.value)} /></label>
                        <label className="flex flex-col">{t('Reason')}<input className={input + ' w-64'} value={cancel.data.reason} onChange={e => cancel.setData('reason', e.target.value)} /></label>
                        <Button size="sm" disabled={cancel.processing} onClick={() => cancel.post(route('double-entry.group-reporting.consolidation.adjustments.cancel', a.id), { preserveScroll: true, onSuccess: () => { cancel.reset(); setCancelFor(null); } })}>{t('Post cancelling entry')}</Button>
                        {errorsOf(cancel.errors)}
                    </div>}
                    {a.status === 'stale' && <p className="mt-1 text-xs text-red-600">{t('Stale: the documents, links or maps behind it changed. Discard it and propose again.')}</p>}
                    {a.source && <div className="mt-2 space-y-1 text-xs">
                        <p>{t('Proposed :e, differences :d (not eliminated).', { e: money(a.source.eliminated ?? 0), d: money(a.source.difference ?? 0) })}{a.source.flags?.unrealised_stock_profit && <span className="text-amber-700"> {t('Intercompany stock: profit in closing stock is not eliminated.')}</span>}</p>
                        {(a.source.pairs ?? []).map((p: any, i: number) => <p key={'p' + i}>{p.pair}: {t('eliminated :e', { e: money(p.eliminated) })}{Math.abs(p.difference) >= 0.005 && <span className="text-amber-700"> · {t('difference :d', { d: money(p.difference) })}</span>}</p>)}
                        {(a.source.excluded ?? []).map((x: any, i: number) => <p key={'x' + i} className="text-amber-700">{t('Left out')}: {x.pair} — {x.reason}</p>)}
                    </div>}
                    {a.hidden ? <p className="mt-1 text-xs text-amber-700">{t('Lines hidden: this adjustment names a company you can no longer read.')}</p>
                        : <table className="mt-2 w-full"><tbody>{a.lines.map((l: any, i: number) => <tr key={i} className="border-t">
                            <td>{l.account}</td><td>{l.member ?? ''}</td><td className="text-end">{l.debit ? money(l.debit) : ''}</td><td className="text-end">{l.credit ? money(l.credit) : ''}</td><td>{l.description}</td></tr>)}</tbody></table>}
                </div>)}
            </CardContent></Card>
        </div>
    </AuthenticatedLayout>;
}
