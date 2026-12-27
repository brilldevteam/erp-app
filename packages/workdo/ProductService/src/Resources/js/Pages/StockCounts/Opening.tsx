import { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';

const money = (v: any) => (v === null || v === undefined || v === '' ? '' : Number(v).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }));

/** Opening valuation of stock outside the cost history (finance phase 2 E1c, provisional). */
export default function Opening({ enabled, current, lines, totals, tieOut, readiness, accounts, openingAccount, snapshots }: any) {
    const { t } = useTranslation();
    const draft = current?.status === 'draft';
    const [edits, setEdits] = useState<Record<number, { cost: string; basis: string; unknown: boolean }>>({});
    const [reason, setReason] = useState('');
    const [cancelReason, setCancelReason] = useState('');
    const edit = (id: number, line: any) => edits[id] ?? { cost: line.cost ?? '', basis: line.basis ?? '', unknown: !!line.confirmed && line.cost === null };
    const change = (id: number, line: any, patch: any) => setEdits({ ...edits, [id]: { ...edit(id, line), ...patch } });
    const opts = { preserveScroll: true };

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Stock Counts'), url: route('product-service.stock-counts.index') }, { label: t('Opening valuation') }]} pageTitle={t('Opening valuation')}>
        <Head title={t('Opening valuation')} />
        <Card>
            <CardContent className="space-y-4 p-5 text-sm">
                <p className="text-muted-foreground">{t('Provisional (Shakir #42): values the stock that is not yet in the cost history. The snapshot is taken today; every line needs a confirmed cost and its basis, or Unknown. Unknown units never take a later cost.')}</p>
                {!enabled && <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2">{t('Inventory costing is switched off. Nothing is recorded.')}</p>}

                {enabled && !current && <Button size="sm" onClick={() => router.post(route('product-service.stock-counts.opening.store'), {}, opts)}>{t('Take snapshot')}</Button>}

                {current && <div className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <span>{t('Snapshot :id, :date, :status', { id: current.id, date: current.snapshot_date, status: t(current.status === 'draft' ? 'Draft' : 'Approved') })}
                            {totals && <> · {t('Lines')}: {totals.lines} · {t('Known value')}: {money(totals.known_value)} · {t('Units with unknown cost')}: {totals.unknown_units} · {t('Not confirmed')}: {totals.unconfirmed}</>}</span>
                        {draft && <div className="flex flex-wrap gap-2">
                            <Button variant="outline" size="sm" onClick={() => router.post(route('product-service.stock-counts.opening.suggestions', current.id), {}, opts)}>{t('Use suggested costs')}</Button>
                            <Button variant="outline" size="sm" onClick={() => router.post(route('product-service.stock-counts.opening.unknown', current.id), {}, opts)}>{t('Mark the rest Unknown')}</Button>
                            <Button variant="outline" size="sm" disabled={!Object.keys(edits).length} onClick={() => router.put(route('product-service.stock-counts.opening.confirm', current.id), { lines: edits }, { ...opts, onSuccess: () => setEdits({}) })}>{t('Save costs')}</Button>
                            <Button size="sm" onClick={() => router.post(route('product-service.stock-counts.opening.approve', current.id), {}, opts)}>{t('Approve')}</Button>
                        </div>}
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead><tr className="border-b text-left text-muted-foreground">
                                <th className="py-2 pe-3">{t('Product')}</th><th className="pe-3">{t('Warehouse')}</th><th className="pe-3 text-end">{t('Quantity')}</th>
                                <th className="pe-3">{t('Suggested cost')}</th><th className="pe-3">{t('Cost')}</th><th className="pe-3">{t('Basis')}</th><th className="pe-3">{t('Unknown')}</th>
                            </tr></thead>
                            <tbody>{lines.map((line: any) => {
                                const e = edit(line.id, line);
                                return <tr key={line.id} className={`border-b ${Number(line.quantity) < 0 ? 'bg-red-50' : ''}`}>
                                    <td className="py-1 pe-3">{line.product}{line.sku ? ` (${line.sku})` : ''}</td>
                                    <td className="pe-3">{line.warehouse}</td>
                                    <td className="pe-3 text-end">{Number(line.quantity)}</td>
                                    <td className="pe-3 text-muted-foreground">{line.suggested_cost !== null ? `${money(line.suggested_cost)} (${line.suggested_basis})` : t('No suggestion')}{line.purchase_price ? ` · ${t('Purchase price')}: ${money(line.purchase_price)}` : ''}</td>
                                    <td className="pe-3">{draft ? <input type="number" min="0" step="0.0001" className="h-8 w-28 rounded-md border bg-background px-2" disabled={e.unknown} value={e.cost} onChange={(ev) => change(line.id, line, { cost: ev.target.value })} /> : (line.cost === null ? t('Unknown') : money(line.cost))}</td>
                                    <td className="pe-3">{draft ? <input className="h-8 w-48 rounded-md border bg-background px-2" disabled={e.unknown} value={e.basis} onChange={(ev) => change(line.id, line, { basis: ev.target.value })} /> : line.basis}</td>
                                    <td className="pe-3">{draft ? <input type="checkbox" checked={e.unknown} onChange={(ev) => change(line.id, line, { unknown: ev.target.checked })} /> : (line.cost === null ? '✓' : '')}</td>
                                </tr>;
                            })}</tbody>
                        </table>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <input className="h-8 w-72 rounded-md border bg-background px-2" placeholder={t('Reason for cancelling')} value={cancelReason} onChange={(e) => setCancelReason(e.target.value)} />
                        <Button variant="outline" size="sm" disabled={!cancelReason.trim()} onClick={() => router.post(route('product-service.stock-counts.opening.cancel', current.id), { cancel_reason: cancelReason }, opts)}>{t('Cancel snapshot')}</Button>
                    </div>
                </div>}

                {tieOut && <div className="space-y-2 rounded-md border p-3">
                    <div className="font-medium">{t('Tie-out with GL 1200 (trial balance basis)')}</div>
                    <div>{t('Known value')}: {money(tieOut.known_value)} · {t('GL 1200 Inventory balance today')}: {money(tieOut.gl_1200)} · {t('Difference')}: {money(tieOut.difference)} · {t('Units with unknown cost')}: {tieOut.unknown_units}</div>
                    <div className="flex flex-wrap items-center gap-2">
                        <label className="flex items-center gap-1">{t('Opening difference account')}
                            <select className="h-8 rounded-md border bg-background px-2" value={openingAccount ?? ''} onChange={(e) => router.put(route('product-service.stock-counts.opening.account'), { account_id: e.target.value ? Number(e.target.value) : null }, opts)}>
                                <option value="">{t('Not set')}</option>
                                {accounts.map((a: any) => <option key={a.id} value={a.id}>{a.account_code} {a.account_name}</option>)}
                            </select>
                        </label>
                        {current?.status === 'approved' && !current.journal_id && <>
                            <input className="h-8 w-72 rounded-md border bg-background px-2" placeholder={t('Explain the difference')} value={reason} onChange={(e) => setReason(e.target.value)} />
                            <Button size="sm" disabled={!reason.trim()} onClick={() => router.post(route('product-service.stock-counts.opening.difference', current.id), { journal_reason: reason }, opts)}>{t('Post the difference')}</Button>
                        </>}
                        {current?.journal_id && <span className="text-muted-foreground">{t('Opening difference posted.')}</span>}
                    </div>
                </div>}

                {readiness && <div className="space-y-1 rounded-md border p-3">
                    <div className="font-medium">{readiness.ready ? t('Ready for authoritative costing') : t('Not ready for authoritative costing')}</div>
                    {readiness.checks.map((c: any) => <div key={c.key} className={c.ok ? 'text-green-700' : (c.warning ? 'text-amber-700' : 'text-red-700')}>
                        {c.ok ? '✓' : (c.warning ? '!' : '✗')} {c.label}{c.detail ? ` (${c.detail})` : ''}
                    </div>)}
                </div>}

                {snapshots.length > 0 && <div className="text-muted-foreground">{t('Earlier snapshots')}: {snapshots.map((s: any) => `${s.id} ${s.snapshot_date} ${s.status}`).join(' · ')}</div>}
            </CardContent>
        </Card>
    </AuthenticatedLayout>;
}
