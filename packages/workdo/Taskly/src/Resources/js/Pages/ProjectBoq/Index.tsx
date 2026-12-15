import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import PrintInput from './PrintInput';
import { Trash2, Plus, Save, FileText, Printer, Upload, Download } from 'lucide-react';
import { formatCurrency } from '@/utils/helpers';

interface Line { id: number; vo: number | null; kind: 'section' | 'item'; code: string | null; description: string; unit: string | null; quantity: number; rate: number; amount: number | null }
interface Claim { id: number; claim_no: number; claim_date: string; status: string; gross_this_claim: number; retention_this_claim: number; net_due: number }
interface Props {
    project: { id: number; name: string };
    variations: { id: number; vo_no: number; title: string; status: string; total_amount: number }[];
    items: Line[]; claims: Claim[]; releases: { id: number; release_date: string; amount: number; notes: string | null }[];
    summary: { original_sum: number; variations_total: number; contract_sum: number; certified_gross: number; retention_percent: number; retention_withheld: number; retention_released: number; retention_held: number; net_certified: number };
    locked: boolean; has_draft: boolean; can: { edit: boolean; claim: boolean; release: boolean; variation: boolean };
}

const blank = { kind: 'item' as 'item' | 'section', code: '', description: '', unit: '', quantity: '', rate: '' };

export default function BoqIndex() {
    const { t } = useTranslation();
    const { project, items, claims, releases, variations, summary, locked, has_draft, can } = usePage<Props>().props;
    const [form, setForm] = useState(blank);
    const [draft, setDraft] = useState<Record<number, any>>({});
    const [retention, setRetention] = useState(String(summary.retention_percent));
    const [rel, setRel] = useState({ release_date: new Date().toISOString().slice(0, 10), amount: '', notes: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [voTitle, setVoTitle] = useState('');
    const [file, setFile] = useState<File | null>(null);
    const [fileKey, setFileKey] = useState(0);
    useFlashMessages();
    const opts = { preserveScroll: true, onError: (e: any) => setErrors(e) };
    // The server refuses BOQ changes while a draft claim is open or after the first certified one.
    const frozen = locked || has_draft;
    const edit = can.edit && !frozen;

    const add = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(route('project.boq.items.store', project.id), form, { ...opts, onSuccess: () => { setForm({ ...blank, kind: form.kind }); setErrors({}); } });
    };
    const saveRow = (l: Line) => {
        const d = draft[l.id];
        if (!d) return;
        router.put(route('project.boq.items.update', [project.id, l.id]), { kind: l.kind, code: l.code, description: l.description, unit: l.unit, quantity: l.quantity, rate: l.rate, ...d }, {
            ...opts, onSuccess: () => setDraft(p => { const n = { ...p }; delete n[l.id]; return n; }),
        });
    };
    const val = (l: Line, k: keyof Line) => (draft[l.id]?.[k] ?? l[k] ?? '') as any;
    const set = (l: Line, k: string, v: string) => setDraft(p => ({ ...p, [l.id]: { ...p[l.id], [k]: v } }));
    const err = Object.values(errors)[0];
    const errText = err ? String(err) : '';

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Projects'), url: route('project.index') }, { label: project.name, url: route('project.show', project.id) }, { label: t('BOQ and claims') }]}
            pageTitle={`${t('BOQ and claims')} · ${project.name}`}
            pageActions={<Button size="sm" variant="outline" onClick={() => window.print()}><Printer className="h-4 w-4 me-1" />{t('Print')}</Button>}
        >
            <Head title={t('BOQ and claims')} />
            <div id="boq-print-area">
            <div className="mb-4 hidden border-b pb-2 print:block">
                <p className="text-sm text-gray-600">{(usePage().props as any).auth?.user?.name}</p>
                <h1 className="text-xl font-semibold">{`${t('BOQ and claims')} · ${project.name}`}</h1>
                <p className="text-xs text-gray-500">{new Date().toISOString().slice(0, 10)}</p>
            </div>
            {err && <div className="mb-3 whitespace-pre-line rounded border border-red-300 bg-red-50 p-2 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-200">{errText}</div>}

            <div className="mb-4 grid grid-cols-2 gap-3 md:grid-cols-4 xl:grid-cols-7">
                {[
                    [t('Original contract'), summary.original_sum],
                    [t('Approved variations'), summary.variations_total],
                    [t('Revised contract sum'), summary.contract_sum],
                    [t('Certified to date'), summary.certified_gross],
                    [t('Retention held'), summary.retention_held],
                    [t('Net certified'), summary.net_certified],
                ].map(([label, v]) => (
                    <Card key={String(label)}><CardContent className="p-3"><div className="text-xs text-gray-500 dark:text-gray-400">{label}</div><div className="text-lg font-semibold">{formatCurrency(Number(v))}</div></CardContent></Card>
                ))}
            </div>

            {can.edit && (
                <div className="mb-3 flex flex-wrap items-center gap-2 text-sm">
                    <span>{t('Retention')}</span>
                    <PrintInput className="w-24" type="number" min={0} max={100} step="0.01" value={retention} disabled={frozen} onChange={e => setRetention(e.target.value)} />%
                    <Button size="sm" variant="outline" className="print:hidden" disabled={frozen} onClick={() => router.post(route('project.boq.terms', project.id), { retention_percent: retention }, opts)}><Save className="h-3 w-3 me-1" />{t('Save')}</Button>
                    {locked && <span className="text-xs text-amber-700 print:hidden dark:text-amber-400">{t('The BOQ is fixed after the first certified claim.')}</span>}
                    {!locked && has_draft && <span className="text-xs text-amber-700 print:hidden dark:text-amber-400">{t('Delete or certify the draft claim first.')}</span>}
                </div>
            )}

            <Card className="mb-4"><CardContent className="overflow-x-auto p-0">
                <table className="w-full min-w-[760px] text-sm">
                    <thead className="bg-gray-50 text-xs uppercase text-gray-500 dark:bg-gray-900"><tr>
                        <th className="p-2 text-start">{t('Code')}</th><th className="p-2 text-start">{t('Description')}</th><th className="p-2 text-start">{t('Unit')}</th>
                        <th className="p-2 text-end">{t('Qty')}</th><th className="p-2 text-end">{t('Rate')}</th><th className="p-2 text-end">{t('Amount')}</th><th className="w-24 print:hidden" />
                    </tr></thead>
                    <tbody>
                        {items.length === 0 && <tr><td colSpan={7} className="p-6 text-center text-gray-500">{t('No BOQ lines yet.')}</td></tr>}
                        {items.map(l => { const rowEdit = edit && !l.vo; return l.kind === 'section' ? (
                            <tr key={l.id} className="bg-gray-100 font-semibold dark:bg-gray-800">
                                <td className="p-2">{rowEdit ? <PrintInput value={val(l, 'code')} onChange={e => set(l, 'code', e.target.value)} className="h-8 w-20" /> : l.code}</td>
                                <td className="p-2" colSpan={4}>{rowEdit ? <PrintInput value={val(l, 'description')} onChange={e => set(l, 'description', e.target.value)} className="h-8" /> : l.description}</td>
                                <td />
                                <td className="p-2 text-end whitespace-nowrap print:hidden">{rowEdit && <>{draft[l.id] && <Button size="icon" variant="ghost" className="h-7 w-7" onClick={() => saveRow(l)}><Save className="h-3 w-3" /></Button>}<Button size="icon" variant="ghost" className="h-7 w-7" onClick={() => confirm(t('Delete this line?')) && router.delete(route('project.boq.items.destroy', [project.id, l.id]), opts)}><Trash2 className="h-3 w-3 text-red-600" /></Button></>}</td>
                            </tr>
                        ) : (
                            <tr key={l.id} className="border-t dark:border-gray-800">
                                <td className="p-2">{rowEdit ? <PrintInput value={val(l, 'code')} onChange={e => set(l, 'code', e.target.value)} className="h-8 w-20" /> : l.code}</td>
                                <td className="p-2">{rowEdit ? <PrintInput value={val(l, 'description')} onChange={e => set(l, 'description', e.target.value)} className="h-8" /> : <>{l.description}{l.vo && <span className="ms-2 rounded bg-amber-100 px-1.5 py-0.5 text-[11px] text-amber-800 dark:bg-amber-900 dark:text-amber-100">VO {l.vo}</span>}</>}</td>
                                <td className="p-2">{rowEdit ? <PrintInput value={val(l, 'unit')} onChange={e => set(l, 'unit', e.target.value)} className="h-8 w-16" /> : l.unit}</td>
                                <td className="p-2 text-end">{rowEdit ? <PrintInput type="number" step="0.001" min={0} value={val(l, 'quantity')} onChange={e => set(l, 'quantity', e.target.value)} className="h-8 w-24 text-end" /> : l.quantity}</td>
                                <td className="p-2 text-end">{rowEdit ? <PrintInput type="number" step="0.01" min={0} value={val(l, 'rate')} onChange={e => set(l, 'rate', e.target.value)} className="h-8 w-28 text-end" /> : formatCurrency(l.rate)}</td>
                                <td className="p-2 text-end tabular-nums">{formatCurrency(l.amount ?? 0)}</td>
                                <td className="p-2 text-end whitespace-nowrap print:hidden">{rowEdit && <>{draft[l.id] && <Button size="icon" variant="ghost" className="h-7 w-7" aria-label={t('Save')} onClick={() => saveRow(l)}><Save className="h-3 w-3" /></Button>}<Button size="icon" variant="ghost" className="h-7 w-7" aria-label={t('Delete')} onClick={() => confirm(t('Delete this line?')) && router.delete(route('project.boq.items.destroy', [project.id, l.id]), opts)}><Trash2 className="h-3 w-3 text-red-600" /></Button></>}</td>
                            </tr>
                        ); })}
                    </tbody>
                </table>
            </CardContent></Card>

            {edit && (
                <div className="mb-4 flex flex-wrap items-center gap-2 rounded-md border border-dashed p-3 text-sm print:hidden">
                    <Upload className="h-4 w-4 text-gray-500" />
                    <span className="font-medium">{t('Import lines from CSV')}</span>
                    <input key={fileKey} type="file" accept=".csv,.txt,text/csv" className="max-w-[260px] text-xs" onChange={e => setFile(e.target.files?.[0] ?? null)} />
                    <Button size="sm" variant="outline" disabled={!file} onClick={() => file && router.post(route('project.boq.import', project.id), { file }, { ...opts, forceFormData: true, onSuccess: () => { setFile(null); setFileKey(k => k + 1); setErrors({}); } })}>{t('Import')}</Button>
                    <a className="inline-flex items-center gap-1 text-xs text-primary underline" href={route('project.boq.template', project.id)}><Download className="h-3 w-3" />{t('Download template')}</a>
                    <span className="w-full text-xs text-gray-500">{t('Columns: type (section or item), code, description, unit, quantity, rate. The whole file is checked first; nothing is imported if a row is wrong.')}</span>
                </div>
            )}
            {edit && (
                <form onSubmit={add} className="mb-6 flex print:hidden flex-wrap items-end gap-2">
                    <select className="h-9 rounded-md border bg-white px-2 text-sm dark:bg-gray-900" value={form.kind} onChange={e => setForm({ ...form, kind: e.target.value as any })}>
                        <option value="item">{t('Item')}</option><option value="section">{t('Section')}</option>
                    </select>
                    <Input className="w-24" placeholder={t('Code')} value={form.code} maxLength={30} onChange={e => setForm({ ...form, code: e.target.value })} />
                    <Input className="min-w-[200px] flex-1" placeholder={t('Description')} value={form.description} maxLength={500} required onChange={e => setForm({ ...form, description: e.target.value })} />
                    {form.kind === 'item' && <>
                        <Input className="w-20" placeholder={t('Unit')} value={form.unit} maxLength={20} onChange={e => setForm({ ...form, unit: e.target.value })} />
                        <Input className="w-28" type="number" step="0.001" min={0} placeholder={t('Qty')} value={form.quantity} onChange={e => setForm({ ...form, quantity: e.target.value })} />
                        <Input className="w-32" type="number" step="0.01" min={0} placeholder={t('Rate')} value={form.rate} onChange={e => setForm({ ...form, rate: e.target.value })} />
                    </>}
                    <Button type="submit"><Plus className="h-4 w-4 me-1" />{t('Add line')}</Button>
                </form>
            )}

            <h3 className="mb-2 text-base font-semibold">{t('Variation orders')}</h3>
            <Card className="mb-3"><CardContent className="overflow-x-auto p-0">
                <table className="w-full text-sm">
                    <tbody>
                        {variations.length === 0 && <tr><td className="p-4 text-center text-gray-500">{t('No variations yet.')}</td></tr>}
                        {variations.map(v => (
                            <tr key={v.id} className="border-t first:border-t-0 dark:border-gray-800">
                                <td className="p-2">VO {v.vo_no}</td><td className="p-2">{v.title}</td><td className="p-2">{t(v.status)}</td>
                                <td className="p-2 text-end tabular-nums">{v.status === 'approved' ? formatCurrency(v.total_amount) : ''}</td>
                                <td className="p-2 text-end"><Button size="sm" variant="outline" className="print:hidden" onClick={() => router.get(route('project.variations.show', [project.id, v.id]))}>{t('Open')}</Button></td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </CardContent></Card>
            {can.variation && (
                <form className="mb-6 flex gap-2 print:hidden" onSubmit={e => { e.preventDefault(); router.post(route('project.variations.store', project.id), { title: voTitle }, opts); }}>
                    <Input className="max-w-sm" placeholder={t('Variation title')} maxLength={200} required value={voTitle} onChange={e => setVoTitle(e.target.value)} />
                    <Button type="submit" variant="outline"><Plus className="h-4 w-4 me-1" />{t('New variation')}</Button>
                </form>
            )}

            <h3 className="mb-2 text-base font-semibold">{t('Progress claims')}</h3>
            <Card className="mb-4"><CardContent className="overflow-x-auto p-0">
                <table className="w-full text-sm">
                    <thead className="bg-gray-50 text-xs uppercase text-gray-500 dark:bg-gray-900"><tr>
                        <th className="p-2 text-start">#</th><th className="p-2 text-start">{t('Date')}</th><th className="p-2 text-start">{t('Status')}</th>
                        <th className="p-2 text-end">{t('This claim')}</th><th className="p-2 text-end">{t('Retention')}</th><th className="p-2 text-end">{t('Net due')}</th><th />
                    </tr></thead>
                    <tbody>
                        {claims.length === 0 && <tr><td colSpan={7} className="p-4 text-center text-gray-500">{t('No claims yet.')}</td></tr>}
                        {claims.map(c => (
                            <tr key={c.id} className="border-t dark:border-gray-800">
                                <td className="p-2">{c.claim_no}</td><td className="p-2">{c.claim_date}</td>
                                <td className="p-2">{t(c.status)}</td>
                                <td className="p-2 text-end">{formatCurrency(c.gross_this_claim)}</td><td className="p-2 text-end">{formatCurrency(c.retention_this_claim)}</td>
                                <td className="p-2 text-end font-medium">{formatCurrency(c.net_due)}</td>
                                <td className="p-2 text-end"><Button size="sm" variant="outline" className="print:hidden" onClick={() => router.get(route('project.claims.show', [project.id, c.id]))}><FileText className="h-3 w-3 me-1" />{t('Open')}</Button></td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </CardContent></Card>
            {can.claim && <Button className="mb-6 print:hidden" disabled={has_draft || items.length === 0} onClick={() => router.post(route('project.claims.store', project.id), {}, opts)}><Plus className="h-4 w-4 me-1" />{t('New claim')}</Button>}

            <h3 className="mb-2 text-base font-semibold">{t('Retention')}</h3>
            <div className="mb-2 grid grid-cols-3 gap-3 text-sm">
                <div>{t('Withheld')}: <b>{formatCurrency(summary.retention_withheld)}</b></div>
                <div>{t('Released')}: <b>{formatCurrency(summary.retention_released)}</b></div>
                <div>{t('Held')}: <b>{formatCurrency(summary.retention_held)}</b></div>
            </div>
            {releases.length > 0 && <ul className="mb-3 text-sm">{releases.map(r => <li key={r.id}>{r.release_date} · {formatCurrency(r.amount)} {r.notes && `· ${r.notes}`}</li>)}</ul>}
            {can.release && summary.retention_held > 0 && (
                <form className="flex flex-wrap items-end gap-2 print:hidden" onSubmit={e => { e.preventDefault(); router.post(route('project.retention.release', project.id), rel, { ...opts, onSuccess: () => { setRel({ ...rel, amount: '', notes: '' }); setErrors({}); } }); }}>
                    <Input className="w-40" type="date" value={rel.release_date} onChange={e => setRel({ ...rel, release_date: e.target.value })} required />
                    <Input className="w-36" type="number" step="0.01" min={0.01} max={summary.retention_held} placeholder={t('Amount')} value={rel.amount} onChange={e => setRel({ ...rel, amount: e.target.value })} required />
                    <Input className="min-w-[160px] flex-1" placeholder={t('Notes')} maxLength={500} value={rel.notes} onChange={e => setRel({ ...rel, notes: e.target.value })} />
                    <Button type="submit" variant="outline">{t('Release retention')}</Button>
                </form>
            )}
            </div>
        </AuthenticatedLayout>
    );
}
