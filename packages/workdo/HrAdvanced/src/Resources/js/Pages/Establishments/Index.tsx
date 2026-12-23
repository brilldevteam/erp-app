import { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Building2, Pencil, Plus, Trash2 } from 'lucide-react';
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

interface Establishment {
    id: number;
    name_en: string;
    name_ar: string | null;
    cr_number: string | null;
    computer_card_number: string | null;
    sponsor_name: string | null;
    is_active: boolean;
    employees_count: number;
    work_locations_count: number;
}

interface Props {
    establishments: Establishment[];
    permissions: { create: boolean; edit: boolean; delete: boolean };
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)_minmax(0,1fr)_96px_96px_110px_88px]';

function EstablishmentForm({ item, onDone }: { item: Establishment | null; onDone: () => void }) {
    const { t } = useTranslation();
    const { data, setData, post, put, processing, errors } = useForm({
        name_en: item?.name_en ?? '',
        name_ar: item?.name_ar ?? '',
        cr_number: item?.cr_number ?? '',
        computer_card_number: item?.computer_card_number ?? '',
        sponsor_name: item?.sponsor_name ?? '',
        is_active: item?.is_active ?? true,
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (item) put(route('hra.establishments.update', item.id), options);
        else post(route('hra.establishments.store'), options);
    };

    return (
        <DialogContent>
            <DialogHeader><DialogTitle>{item ? t('Edit establishment') : t('Add establishment')}</DialogTitle></DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label={t('Name (English)')} required error={errors.name_en}>
                        <Input value={data.name_en} onChange={e => setData('name_en', e.target.value)} required />
                    </Field>
                    <Field label={t('Name (Arabic)')} error={errors.name_ar}>
                        <Input dir="rtl" value={data.name_ar} onChange={e => setData('name_ar', e.target.value)} />
                    </Field>
                    <Field label={t('Commercial registration (CR) number')} error={errors.cr_number}>
                        <Input value={data.cr_number} onChange={e => setData('cr_number', e.target.value)} />
                    </Field>
                    <Field label={t('Computer card number')} error={errors.computer_card_number}>
                        <Input value={data.computer_card_number} onChange={e => setData('computer_card_number', e.target.value)} />
                    </Field>
                    <Field label={t('Sponsor name')} error={errors.sponsor_name} className="sm:col-span-2">
                        <Input value={data.sponsor_name} onChange={e => setData('sponsor_name', e.target.value)} />
                    </Field>
                </div>
                <div className="flex items-center gap-2">
                    <Switch id="est-active" checked={data.is_active} onCheckedChange={v => setData('is_active', Boolean(v))} />
                    <Label htmlFor="est-active" className="cursor-pointer">{t('Active')}</Label>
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
    const { establishments, permissions } = usePage<Props>().props;
    const name = useLocalName();
    const [form, setForm] = useState<{ open: boolean; item: Establishment | null }>({ open: false, item: null });
    const [removing, setRemoving] = useState<Establishment | null>(null);
    useFlashMessages();

    const remove = () => {
        if (!removing) return;
        router.delete(route('hra.establishments.destroy', removing.id), { preserveScroll: true, onFinish: () => setRemoving(null) });
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Establishments') }]}
            pageTitle={t('Establishments')}
            pageActions={permissions.create ? (
                <Button size="sm" onClick={() => setForm({ open: true, item: null })}><Plus className="me-2 h-4 w-4" />{t('Add establishment')}</Button>
            ) : undefined}
        >
            <Head title={t('Establishments')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <p className="text-sm text-muted-foreground">{t('An establishment is a legal entity that sponsors employees, with its own CR number and computer card. Employees and work locations belong to one.')}</p>
                <TableCard
                    gridClass={GRID}
                    headers={[
                        { label: t('Establishment') }, { label: t('CR number') }, { label: t('Computer card') }, { label: t('Employees'), right: true },
                        { label: t('Work locations'), right: true }, { label: t('Status') }, { label: '' },
                    ]}
                    isEmpty={!establishments.length}
                    empty={<EmptyList icon={Building2} title={t('No establishments yet')} description={t('Add the companies that sponsor your employees.')} />}
                >
                    {establishments.map(row => {
                        const inUse = row.employees_count + row.work_locations_count > 0;
                        return (
                            <TableRow key={row.id} gridClass={GRID} onClick={permissions.edit ? () => setForm({ open: true, item: row }) : undefined}>
                                <div className="flex min-w-0 items-center gap-3.5">
                                    <IconTile icon={Building2} tone={row.is_active ? 'blue' : 'slate'} />
                                    <RowTitle title={name(row.name_en, row.name_ar)} subtitle={row.sponsor_name ? `${t('Sponsor')}: ${row.sponsor_name}` : undefined} />
                                </div>
                                <Metric label={t('CR number')} right={false}>{row.cr_number || <span className="text-slate-400">-</span>}</Metric>
                                <Metric label={t('Computer card')} right={false}>{row.computer_card_number || <span className="text-slate-400">-</span>}</Metric>
                                <Metric label={t('Employees')}>{row.employees_count}</Metric>
                                <Metric label={t('Work locations')}>{row.work_locations_count}</Metric>
                                <div><Pill tone={row.is_active ? 'emerald' : 'slate'}>{row.is_active ? t('Active') : t('Inactive')}</Pill></div>
                                <RowActions>
                                    {permissions.edit && (
                                        <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit')} onClick={() => setForm({ open: true, item: row })}>
                                            <Pencil className="h-4 w-4" />
                                        </Button>
                                    )}
                                    {permissions.delete && (
                                        <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg text-destructive hover:text-destructive" title={inUse ? t('In use, cannot be deleted') : t('Delete')} aria-label={t('Delete')} onClick={() => setRemoving(row)}>
                                            <Trash2 className="h-4 w-4" />
                                        </Button>
                                    )}
                                </RowActions>
                            </TableRow>
                        );
                    })}
                </TableCard>
            </div>

            <Dialog open={form.open} onOpenChange={open => !open && setForm({ open: false, item: null })}>
                {form.open && <EstablishmentForm key={form.item?.id ?? 'new'} item={form.item} onDone={() => setForm({ open: false, item: null })} />}
            </Dialog>

            <ConfirmationDialog
                open={Boolean(removing)}
                onOpenChange={open => !open && setRemoving(null)}
                title={t('Delete establishment')}
                message={removing && removing.employees_count + removing.work_locations_count > 0
                    ? t('This establishment is used by employees or work locations and will not be deleted.')
                    : t('Are you sure you want to delete this establishment?')}
                confirmText={t('Delete')}
                onConfirm={remove}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
