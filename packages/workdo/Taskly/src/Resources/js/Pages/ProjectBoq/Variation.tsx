import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Trash2, Plus, CheckCircle2, XCircle, Save } from 'lucide-react';
import { formatCurrency } from '@/utils/helpers';

interface Line { id: number; action: 'add' | 'adjust'; boq_item_id: number | null; code: string | null; description: string; unit: string | null; quantity: number; rate: number; amount: number }
interface Boq { id: number; code: string | null; description: string; unit: string | null; quantity: number; rate: number }
interface Props {
    project: { id: number; name: string };
    variation: { id: number; vo_no: number; title: string; notes: string | null; status: string; total_amount: number; decided_at: string | null };
    lines: Line[]; boq: Boq[]; can: { edit: boolean; approve: boolean };
}

export default function VariationPage() {
    const { t } = useTranslation();
    const { project, variation, lines, boq, can } = usePage<Props>().props;
    const isDraft = variation.status === 'draft';
    const [head, setHead] = useState({ title: variation.title, notes: variation.notes ?? '' });
    const [mode, setMode] = useState<'adjust' | 'add'>('adjust');
    const [f, setF] = useState({ boq_item_id: '', code: '', description: '', unit: '', quantity: '', rate: '' });
    const [error, setError] = useState('');
    useFlashMessages();
    const opts = { preserveScroll: true, onError: (e: any) => setError(String(Object.values(e)[0] ?? '')), onSuccess: () => setError('') };
    const total = lines.reduce((s, l) => s + l.amount, 0);
    const chosen = boq.find(b => String(b.id) === f.boq_item_id);

    const addLine = (e: React.FormEvent) => {
        e.preventDefault();
        const body = mode === 'adjust'
            ? { action: 'adjust', boq_item_id: f.boq_item_id, quantity: f.quantity }
            : { action: 'add', code: f.code, description: f.description, unit: f.unit, quantity: f.quantity, rate: f.rate };
        router.post(route('project.variations.lines.add', [project.id, variation.id]), body, { ...opts, onSuccess: () => { setF({ boq_item_id: '', code: '', description: '', unit: '', quantity: '', rate: '' }); setError(''); } });
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Projects'), url: route('project.index') }, { label: project.name, url: route('project.show', project.id) }, { label: t('BOQ and claims'), url: route('project.boq', project.id) }, { label: `VO ${variation.vo_no}` }]}
            pageTitle={`${t('Variation order')} ${variation.vo_no} · ${project.name}`}
        >
            <Head title={`VO ${variation.vo_no}`} />
            {error && <div className="mb-3 rounded border border-red-300 bg-red-50 p-2 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-200">{error}</div>}
            <div className="mb-3 flex flex-wrap items-center gap-3 text-sm">
                <span className="rounded bg-gray-100 px-2 py-0.5 dark:bg-gray-800">{t(variation.status)}</span>
                {variation.decided_at && <span className="text-gray-500">{variation.decided_at}</span>}
            </div>
            {isDraft && can.edit ? (
                <div className="mb-4 flex flex-wrap gap-2">
                    <Input className="max-w-sm" value={head.title} maxLength={200} onChange={e => setHead({ ...head, title: e.target.value })} />
                    <Input className="min-w-[200px] flex-1" placeholder={t('Notes')} maxLength={1000} value={head.notes} onChange={e => setHead({ ...head, notes: e.target.value })} />
                    <Button variant="outline" onClick={() => router.put(route('project.variations.update', [project.id, variation.id]), head, opts)}><Save className="h-4 w-4 me-1" />{t('Save')}</Button>
                </div>
            ) : <p className="mb-4 text-base font-medium">{variation.title}{variation.notes && <span className="ms-2 text-sm font-normal text-gray-500">{variation.notes}</span>}</p>}

            <Card className="mb-4"><CardContent className="overflow-x-auto p-0">
                <table className="w-full min-w-[640px] text-sm">
                    <thead className="bg-gray-50 text-xs uppercase text-gray-500 dark:bg-gray-900"><tr>
                        <th className="p-2 text-start">{t('Type')}</th><th className="p-2 text-start">{t('Description')}</th><th className="p-2 text-end">{t('Qty change')}</th>
                        <th className="p-2 text-end">{t('Rate')}</th><th className="p-2 text-end">{t('Amount')}</th><th className="w-12" />
                    </tr></thead>
                    <tbody>
                        {lines.length === 0 && <tr><td colSpan={6} className="p-5 text-center text-gray-500">{t('No lines yet.')}</td></tr>}
                        {lines.map(l => (
                            <tr key={l.id} className="border-t dark:border-gray-800">
                                <td className="p-2">{l.action === 'add' ? t('New line') : (l.quantity < 0 ? t('Omission') : t('Addition'))}</td>
                                <td className="p-2">{l.code && `${l.code} · `}{l.description}</td>
                                <td className="p-2 text-end tabular-nums">{l.quantity} {l.unit}</td>
                                <td className="p-2 text-end tabular-nums">{formatCurrency(l.rate)}</td>
                                <td className={`p-2 text-end tabular-nums ${l.amount < 0 ? 'text-red-600' : ''}`}>{l.amount < 0 ? '-' : ''}{formatCurrency(Math.abs(l.amount))}</td>
                                <td className="p-2">{isDraft && can.edit && <Button size="icon" variant="ghost" className="h-7 w-7" aria-label={t('Delete')} onClick={() => router.delete(route('project.variations.lines.remove', [project.id, variation.id, l.id]), opts)}><Trash2 className="h-3 w-3 text-red-600" /></Button>}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </CardContent></Card>
            <div className="mb-4 text-end text-base font-semibold">{t('Total change')}: {total < 0 ? '-' : ''}{formatCurrency(Math.abs(total))}</div>

            {isDraft && can.edit && (
                <form onSubmit={addLine} className="mb-6 flex flex-wrap items-end gap-2">
                    <select className="h-9 rounded-md border bg-white px-2 text-sm dark:bg-gray-900" value={mode} onChange={e => setMode(e.target.value as any)}>
                        <option value="adjust">{t('Change an existing line')}</option><option value="add">{t('Add a new line')}</option>
                    </select>
                    {mode === 'adjust' ? (
                        <select className="h-9 min-w-[220px] rounded-md border bg-white px-2 text-sm dark:bg-gray-900" required value={f.boq_item_id} onChange={e => setF({ ...f, boq_item_id: e.target.value })}>
                            <option value="">{t('Choose a BOQ line')}</option>
                            {boq.map(b => <option key={b.id} value={b.id}>{b.code ? `${b.code} · ` : ''}{b.description} ({b.quantity} {b.unit})</option>)}
                        </select>
                    ) : <>
                        <Input className="w-24" placeholder={t('Code')} maxLength={30} value={f.code} onChange={e => setF({ ...f, code: e.target.value })} />
                        <Input className="min-w-[200px] flex-1" placeholder={t('Description')} maxLength={500} required value={f.description} onChange={e => setF({ ...f, description: e.target.value })} />
                        <Input className="w-20" placeholder={t('Unit')} maxLength={20} value={f.unit} onChange={e => setF({ ...f, unit: e.target.value })} />
                        <Input className="w-32" type="number" step="0.01" min={0} placeholder={t('Rate')} value={f.rate} onChange={e => setF({ ...f, rate: e.target.value })} />
                    </>}
                    <Input className="w-36" type="number" step="0.001" required placeholder={mode === 'adjust' ? t('Qty change (+/-)') : t('Quantity')} value={f.quantity} onChange={e => setF({ ...f, quantity: e.target.value })} />
                    {mode === 'adjust' && chosen && <span className="text-xs text-gray-500">{t('Rate')} {formatCurrency(chosen.rate)}</span>}
                    <Button type="submit"><Plus className="h-4 w-4 me-1" />{t('Add line')}</Button>
                </form>
            )}

            {isDraft && (
                <div className="flex flex-wrap gap-2">
                    {can.approve && <Button onClick={() => confirm(t('Approve this variation? It changes the BOQ and cannot be undone.')) && router.post(route('project.variations.approve', [project.id, variation.id]), {}, opts)}><CheckCircle2 className="h-4 w-4 me-1" />{t('Approve and apply')}</Button>}
                    {can.approve && <Button variant="outline" onClick={() => confirm(t('Reject this variation?')) && router.post(route('project.variations.reject', [project.id, variation.id]), {}, opts)}><XCircle className="h-4 w-4 me-1" />{t('Reject')}</Button>}
                    {can.edit && <Button variant="ghost" className="text-red-600" onClick={() => confirm(t('Delete this variation?')) && router.delete(route('project.variations.destroy', [project.id, variation.id]))}>{t('Delete')}</Button>}
                </div>
            )}
        </AuthenticatedLayout>
    );
}
