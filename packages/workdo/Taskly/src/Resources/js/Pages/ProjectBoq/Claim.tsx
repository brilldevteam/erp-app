import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import PrintInput from './PrintInput';
import { Printer, Save, CheckCircle2, Trash2, FileText } from 'lucide-react';
import { formatCurrency } from '@/utils/helpers';

interface Row { id: number; kind: 'section' | 'item'; code: string | null; description: string; unit?: string | null; quantity?: number; rate?: number;
    contract_amount?: number; cumulative_percent?: number; cumulative_amount?: number; previous_amount?: number; this_amount?: number }
interface Props {
    project: { id: number; name: string };
    claim: { id: number; claim_no: number; status: string; claim_date: string; notes: string | null; retention_percent: number; gross_cumulative: number; previous_cumulative: number; gross_this_claim: number; retention_this_claim: number; net_due: number; certified_at: string | null };
    rows: Row[]; can: { claim: boolean; certify: boolean; invoice: boolean };
    invoice: { id: number; invoice_number: string; status: string; total_amount: number; balance_amount: number } | null;
    customers: { id: number; name: string }[]; default_customer_id: number | null;
}

export default function ClaimPage() {
    const { t } = useTranslation();
    const { project, claim, rows, can, invoice, customers, default_customer_id } = usePage<Props>().props;
    const [customer, setCustomer] = useState(String(default_customer_id ?? ''));
    const isDraft = claim.status === 'draft';
    const [percent, setPercent] = useState<Record<number, string>>(Object.fromEntries(rows.filter(r => r.kind === 'item').map(r => [r.id, String(r.cumulative_percent ?? 0)])));
    const [date, setDate] = useState(claim.claim_date);
    const [notes, setNotes] = useState(claim.notes ?? '');
    const [error, setError] = useState('');
    useFlashMessages();
    const opts = { preserveScroll: true, onError: (e: any) => setError(String(Object.values(e)[0] ?? '')), onSuccess: () => setError('') };
    const save = () => router.put(route('project.claims.save', [project.id, claim.id]), {
        claim_date: date, notes, lines: Object.entries(percent).map(([id, p]) => ({ boq_item_id: Number(id), cumulative_percent: Number(p) || 0 })),
    }, opts);

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Projects'), url: route('project.index') }, { label: project.name, url: route('project.show', project.id) }, { label: t('BOQ and claims'), url: route('project.boq', project.id) }, { label: `${t('Claim')} ${claim.claim_no}` }]}
            pageTitle={`${t('Progress claim')} ${claim.claim_no} · ${project.name}`}
            pageActions={<Button size="sm" variant="outline" onClick={() => window.print()}><Printer className="h-4 w-4 me-1" />{t('Print')}</Button>}
        >
            <Head title={`${t('Claim')} ${claim.claim_no}`} />
            <div id="boq-print-area">
            <div className="mb-4 hidden border-b pb-2 print:block">
                <p className="text-sm text-gray-600">{(usePage().props as any).auth?.user?.name}</p>
                <h1 className="text-xl font-semibold">{`${t('Progress claim')} ${claim.claim_no} · ${project.name}`}</h1>
                <p className="text-xs text-gray-500">{new Date().toISOString().slice(0, 10)}</p>
            </div>
            {error && <div className="mb-3 rounded border border-red-300 bg-red-50 p-2 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-200">{error}</div>}
            <div className="mb-3 flex flex-wrap items-center gap-3 text-sm">
                <span className="rounded bg-gray-100 px-2 py-0.5 dark:bg-gray-800">{t(claim.status)}</span>
                {isDraft && can.claim ? <PrintInput type="date" className="w-40" value={date} onChange={e => setDate(e.target.value)} /> : <span>{claim.claim_date}</span>}
                <span>{t('Retention')}: {claim.retention_percent}%</span>
            </div>
            <Card className="mb-4"><CardContent className="overflow-x-auto p-0">
                <table className="w-full min-w-[820px] text-sm">
                    <thead className="bg-gray-50 text-xs uppercase text-gray-500 dark:bg-gray-900"><tr>
                        <th className="p-2 text-start">{t('Code')}</th><th className="p-2 text-start">{t('Description')}</th><th className="p-2 text-end">{t('Contract')}</th>
                        <th className="p-2 text-end">{t('Cumulative %')}</th><th className="p-2 text-end">{t('Cumulative')}</th><th className="p-2 text-end">{t('Previous')}</th><th className="p-2 text-end">{t('This claim')}</th>
                    </tr></thead>
                    <tbody>
                        {rows.map(r => r.kind === 'section' ? (
                            <tr key={r.id} className="bg-gray-100 font-semibold dark:bg-gray-800"><td className="p-2">{r.code}</td><td className="p-2" colSpan={6}>{r.description}</td></tr>
                        ) : (
                            <tr key={r.id} className="border-t dark:border-gray-800">
                                <td className="p-2">{r.code}</td><td className="p-2">{r.description} <span className="text-xs text-gray-500">{r.quantity} {r.unit}</span></td>
                                <td className="p-2 text-end tabular-nums">{formatCurrency(r.contract_amount ?? 0)}</td>
                                <td className="p-2 text-end">{isDraft && can.claim
                                    ? <PrintInput type="number" min={0} max={100} step="0.01" className="ms-auto h-8 w-24 text-end" value={percent[r.id]} onChange={e => setPercent({ ...percent, [r.id]: e.target.value })} />
                                    : `${r.cumulative_percent}%`}</td>
                                <td className="p-2 text-end tabular-nums">{formatCurrency(r.cumulative_amount ?? 0)}</td>
                                <td className="p-2 text-end tabular-nums">{formatCurrency(r.previous_amount ?? 0)}</td>
                                <td className="p-2 text-end font-medium tabular-nums">{formatCurrency(r.this_amount ?? 0)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </CardContent></Card>
            <div className="ms-auto mb-4 max-w-sm space-y-1 text-sm">
                {[[t('Gross this claim'), claim.gross_this_claim], [`${t('Less retention')} (${claim.retention_percent}%)`, claim.retention_this_claim]].map(([l, v]) => (
                    <div key={String(l)} className="flex justify-between"><span>{l}</span><span className="tabular-nums">{l === t('Gross this claim') ? '' : '-'}{formatCurrency(Number(v))}</span></div>
                ))}
                <div className="flex justify-between border-t pt-1 text-base font-semibold dark:border-gray-700"><span>{t('Net due')}</span><span>{formatCurrency(claim.net_due)}</span></div>
                {isDraft && <p className="text-xs text-gray-500">{t('Amounts update when you save.')}</p>}
            </div>
            {isDraft && can.claim && <PrintInput className="mb-3" placeholder={t('Notes')} maxLength={500} value={notes} onChange={e => setNotes(e.target.value)} />}
            {isDraft && (
                <div className="flex flex-wrap gap-2 print:hidden">
                    {can.claim && <Button onClick={save}><Save className="h-4 w-4 me-1" />{t('Save')}</Button>}
                    {can.certify && <Button variant="outline" onClick={() => confirm(t('Certify this claim? It cannot be changed afterwards.')) && router.post(route('project.claims.certify', [project.id, claim.id]), {}, opts)}><CheckCircle2 className="h-4 w-4 me-1" />{t('Certify')}</Button>}
                    {can.claim && <Button variant="ghost" className="text-red-600" onClick={() => confirm(t('Delete this draft claim?')) && router.delete(route('project.claims.destroy', [project.id, claim.id]))}><Trash2 className="h-4 w-4 me-1" />{t('Delete draft')}</Button>}
                </div>
            )}
            {!isDraft && invoice && (
                <p className="mt-3 text-sm print:hidden">{t('Invoice')}: <a className="font-medium text-primary underline" href={route('sales-invoices.show', invoice.id)}>{invoice.invoice_number}</a> · {t(invoice.status)} · {formatCurrency(invoice.total_amount)}</p>
            )}
            {can.invoice && (
                <form className="mt-3 flex flex-wrap items-center gap-2 print:hidden" onSubmit={e => { e.preventDefault(); router.post(route('project.claims.invoice', [project.id, claim.id]), { customer_id: customer }, opts); }}>
                    <select className="h-9 min-w-[200px] rounded-md border bg-white px-2 text-sm dark:bg-gray-900" required value={customer} onChange={e => setCustomer(e.target.value)}>
                        <option value="">{t('Choose a customer')}</option>
                        {customers.map(c => <option key={c.id} value={c.id}>{c.name}</option>)}
                    </select>
                    <Button type="submit" disabled={claim.net_due <= 0}><FileText className="h-4 w-4 me-1" />{t('Create draft invoice')}</Button>
                    <span className="text-xs text-gray-500">{t('Invoices the net due. You review and post it in Sales.')}</span>
                </form>
            )}
            {!isDraft && claim.certified_at && <p className="text-sm text-gray-500">{t('Certified')} {claim.certified_at}</p>}
            </div>
        </AuthenticatedLayout>
    );
}
