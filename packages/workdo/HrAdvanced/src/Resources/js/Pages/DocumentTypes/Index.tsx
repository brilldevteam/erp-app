import { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { FileText, Pencil, Plus, Trash2, X } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { EmptyList, IconTile, Metric, Pill, RowActions, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Field, useLocalName } from '../../Components/hra-kit';

interface DocumentType {
    id: number;
    code: string;
    name_en: string;
    name_ar: string | null;
    requires_number: boolean;
    is_core: boolean;
    alert_days: number[];
    is_active: boolean;
    documents_count: number;
}

interface Props {
    documentTypes: DocumentType[];
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1.2fr)_130px_96px_110px_88px]';

function TypeForm({ item, onDone }: { item: DocumentType | null; onDone: () => void }) {
    const { t } = useTranslation();
    const { data, setData, post, put, processing, errors } = useForm({
        code: item?.code ?? '',
        name_en: item?.name_en ?? '',
        name_ar: item?.name_ar ?? '',
        requires_number: item?.requires_number ?? true,
        is_core: item?.is_core ?? false,
        alert_days: item?.alert_days ?? [90, 60, 30],
        is_active: item?.is_active ?? true,
    });
    const [newDay, setNewDay] = useState('');

    const addDay = () => {
        const n = parseInt(newDay, 10);
        if (!Number.isFinite(n) || n < 0 || n > 3650) return;
        if (!data.alert_days.includes(n)) setData('alert_days', [...data.alert_days, n].sort((a, b) => b - a));
        setNewDay('');
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (item) put(route('hra.document-types.update', item.id), options);
        else post(route('hra.document-types.store'), options);
    };
    const alertErrors = Object.entries(errors).filter(([k]) => k.startsWith('alert_days')).map(([, v]) => v)[0];

    return (
        <DialogContent>
            <DialogHeader><DialogTitle>{item ? t('Edit document type') : t('Add document type')}</DialogTitle></DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label={t('Name (English)')} required error={errors.name_en}>
                        <Input value={data.name_en} onChange={e => setData('name_en', e.target.value)} required />
                    </Field>
                    <Field label={t('Name (Arabic)')} error={errors.name_ar}>
                        <Input dir="rtl" value={data.name_ar} onChange={e => setData('name_ar', e.target.value)} />
                    </Field>
                    <Field label={t('Code')} required error={errors.code} hint={item ? t('The code cannot be changed.') : t('Lowercase letters, numbers and underscores only, for example health_card.')}>
                        <Input dir="ltr" value={data.code} disabled={Boolean(item)} pattern="[a-z0-9_]+" onChange={e => setData('code', e.target.value.toLowerCase())} required />
                    </Field>
                </div>

                <Field label={t('Alert days before expiry')} error={alertErrors} hint={t('HR is alerted this many days before a document expires, and on the expiry day.')}>
                    <div className="flex flex-wrap items-center gap-2">
                        {data.alert_days.map(day => (
                            <span key={day} className="inline-flex items-center gap-1 rounded-full border bg-slate-50 dark:bg-white/5 px-2.5 py-1 text-sm tabular-nums">
                                {day} {t('days')}
                                <button type="button" className="rounded-full p-0.5 text-muted-foreground hover:text-foreground" aria-label={`${t('Remove')} ${day}`} onClick={() => setData('alert_days', data.alert_days.filter(d => d !== day))}>
                                    <X className="h-3.5 w-3.5" />
                                </button>
                            </span>
                        ))}
                        <div className="flex items-center gap-1.5">
                            <Input type="number" min={0} max={3650} className="h-9 w-24" dir="ltr" value={newDay} placeholder={t('Days')}
                                onChange={e => setNewDay(e.target.value)} onKeyDown={e => { if (e.key === 'Enter') { e.preventDefault(); addDay(); } }} />
                            <Button type="button" variant="outline" size="sm" onClick={addDay}>{t('Add')}</Button>
                        </div>
                    </div>
                </Field>

                <div className="space-y-3">
                    <div className="flex items-center gap-2">
                        <Switch id="dt-core" checked={data.is_core} onCheckedChange={v => setData('is_core', Boolean(v))} />
                        <Label htmlFor="dt-core" className="cursor-pointer">{t('Core document (every employee must have one)')}</Label>
                    </div>
                    <div className="flex items-center gap-2">
                        <Switch id="dt-number" checked={data.requires_number} onCheckedChange={v => setData('requires_number', Boolean(v))} />
                        <Label htmlFor="dt-number" className="cursor-pointer">{t('Needs a document number')}</Label>
                    </div>
                    <div className="flex items-center gap-2">
                        <Switch id="dt-active" checked={data.is_active} onCheckedChange={v => setData('is_active', Boolean(v))} />
                        <Label htmlFor="dt-active" className="cursor-pointer">{t('Active')}</Label>
                    </div>
                </div>

                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" onClick={onDone}>{t('Cancel')}</Button>
                    <Button type="submit" disabled={processing}>{processing ? t('Saving...') : t('Save')}</Button>
                </div>
            </form>
        </DialogContent>
    );
}

export default function Index() {
    const { t } = useTranslation();
    const { documentTypes } = usePage<Props>().props;
    const name = useLocalName();
    const [form, setForm] = useState<{ open: boolean; item: DocumentType | null }>({ open: false, item: null });
    const [removing, setRemoving] = useState<DocumentType | null>(null);
    useFlashMessages();

    const remove = () => {
        if (!removing) return;
        router.delete(route('hra.document-types.destroy', removing.id), { preserveScroll: true, onFinish: () => setRemoving(null) });
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Document Types') }]}
            pageTitle={t('Document Types')}
            pageActions={<Button size="sm" onClick={() => setForm({ open: true, item: null })}><Plus className="me-2 h-4 w-4" />{t('Add document type')}</Button>}
        >
            <Head title={t('Document Types')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <p className="text-sm text-muted-foreground">{t('Core documents are required for every employee and appear in the missing documents list. Alert days decide when HR is warned about an expiry.')}</p>
                <TableCard
                    gridClass={GRID}
                    headers={[
                        { label: t('Document type') }, { label: t('Alert days') }, { label: t('Flags') }, { label: t('Documents'), right: true },
                        { label: t('Status') }, { label: '' },
                    ]}
                    isEmpty={!documentTypes.length}
                    empty={<EmptyList icon={FileText} title={t('No document types')} description={t('Add the documents you track, such as QID or passport.')} />}
                >
                    {documentTypes.map(row => (
                        <TableRow key={row.id} gridClass={GRID} onClick={() => setForm({ open: true, item: row })}>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <IconTile icon={FileText} tone={row.is_core ? 'amber' : 'blue'} />
                                <RowTitle title={name(row.name_en, row.name_ar)} subtitle={<span dir="ltr">{row.code}</span>} />
                            </div>
                            <div className="flex flex-wrap gap-1.5 text-sm tabular-nums">
                                {row.alert_days.map(d => <span key={d} className="rounded-md bg-slate-100 dark:bg-white/10 px-1.5 py-0.5 text-xs">{d}</span>)}
                            </div>
                            <div className="flex flex-wrap gap-1.5">
                                {row.is_core && <Pill tone="amber">{t('Core')}</Pill>}
                                {row.requires_number && <Pill tone="slate">{t('Number')}</Pill>}
                            </div>
                            <Metric label={t('Documents')}>{row.documents_count}</Metric>
                            <div><Pill tone={row.is_active ? 'emerald' : 'slate'}>{row.is_active ? t('Active') : t('Inactive')}</Pill></div>
                            <RowActions>
                                <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit')} onClick={() => setForm({ open: true, item: row })}>
                                    <Pencil className="h-4 w-4" />
                                </Button>
                                <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg text-destructive hover:text-destructive" title={row.documents_count ? t('In use, cannot be deleted') : t('Delete')} aria-label={t('Delete')} onClick={() => setRemoving(row)}>
                                    <Trash2 className="h-4 w-4" />
                                </Button>
                            </RowActions>
                        </TableRow>
                    ))}
                </TableCard>
            </div>

            <Dialog open={form.open} onOpenChange={open => !open && setForm({ open: false, item: null })}>
                {form.open && <TypeForm key={form.item?.id ?? 'new'} item={form.item} onDone={() => setForm({ open: false, item: null })} />}
            </Dialog>

            <ConfirmationDialog
                open={Boolean(removing)}
                onOpenChange={open => !open && setRemoving(null)}
                title={t('Delete document type')}
                message={removing && removing.documents_count > 0 ? t('This document type has documents and will not be deleted.') : t('Are you sure you want to delete this document type?')}
                confirmText={t('Delete')}
                onConfirm={remove}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
