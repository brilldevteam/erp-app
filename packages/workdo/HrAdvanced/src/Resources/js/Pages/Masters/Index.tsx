import { useEffect, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ListChecks, Pencil, Plus, Trash2 } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { EmptyList, IconTile, ListToolbar, Metric, Pill, RowActions, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Field, Opt, selectClass, useLocalName } from '../../Components/hra-kit';

interface Master {
    id: number;
    type: string;
    name_en: string;
    name_ar: string | null;
    code: string | null;
    establishment_id: number | null;
    establishment_name: string | null;
    is_active: boolean;
    in_use_count: number;
}

interface Props {
    type: string;
    types: string[];
    masters: Master[];
    establishments: Opt[];
    permissions: { create: boolean; edit: boolean; delete: boolean };
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)_minmax(0,1fr)_96px_110px_88px]';

function MasterForm({ item, type, establishments, onDone }: { item: Master | null; type: string; establishments: Opt[]; onDone: () => void }) {
    const { t } = useTranslation();
    const name = useLocalName();
    const { data, setData, post, put, processing, errors } = useForm({
        type,
        name_en: item?.name_en ?? '',
        name_ar: item?.name_ar ?? '',
        code: item?.code ?? '',
        establishment_id: item?.establishment_id ? String(item.establishment_id) : '',
        is_active: item?.is_active ?? true,
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onDone };
        if (item) put(route('hra.masters.update', item.id), options);
        else post(route('hra.masters.store'), options);
    };

    return (
        <DialogContent>
            <DialogHeader><DialogTitle>{item ? t('Edit item') : t('Add item')}</DialogTitle></DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label={t('Name (English)')} required error={errors.name_en}>
                        <Input value={data.name_en} onChange={e => setData('name_en', e.target.value)} required />
                    </Field>
                    <Field label={t('Name (Arabic)')} error={errors.name_ar}>
                        <Input dir="rtl" value={data.name_ar} onChange={e => setData('name_ar', e.target.value)} />
                    </Field>
                    <Field label={t('Code')} error={errors.code}>
                        <Input value={data.code} onChange={e => setData('code', e.target.value)} />
                    </Field>
                    {type === 'work_location' && (
                        <Field label={t('Establishment')} error={errors.establishment_id}>
                            <select className={selectClass} value={data.establishment_id} onChange={e => setData('establishment_id', e.target.value)}>
                                <option value="">{t('No establishment')}</option>
                                {establishments.map(o => <option key={o.id} value={o.id}>{name(o.name_en, o.name_ar)}</option>)}
                            </select>
                        </Field>
                    )}
                </div>
                <div className="flex items-center gap-2">
                    <Switch id="master-active" checked={data.is_active} onCheckedChange={v => setData('is_active', Boolean(v))} />
                    <Label htmlFor="master-active" className="cursor-pointer">{t('Active')}</Label>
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
    const { type, types, masters, establishments, permissions } = usePage<Props>().props;
    const name = useLocalName();
    const [form, setForm] = useState<{ open: boolean; item: Master | null }>({ open: false, item: null });
    const [removing, setRemoving] = useState<Master | null>(null);
    useFlashMessages();

    const typeLabels: Record<string, string> = {
        work_location: t('Work locations'),
        job_title: t('Job titles'),
        id_profession: t('ID professions'),
        grade: t('Grades'),
        nationality: t('Nationalities'),
        airport: t('Airports'),
    };
    const typeHelp: Record<string, string> = {
        work_location: t('Where an employee works, such as a site, shop or office. Each can belong to an establishment.'),
        job_title: t('The real job the employee does.'),
        id_profession: t('The profession printed on the employee ID card, which can differ from the job title.'),
        grade: t('Pay or seniority grades.'),
        nationality: t('Nationalities used on employee profiles.'),
        airport: t('Airports used for air ticket destinations.'),
    };
    const showEstablishment = type === 'work_location';
    const grid = showEstablishment ? GRID : 'xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)_96px_110px_88px]';

    // Without ?type the backend picks a default; make the first tab the one that opens.
    useEffect(() => {
        const first = types[0];
        if (first && type !== first && !new URLSearchParams(window.location.search).has('type')) {
            router.get(route('hra.masters.index'), { type: first }, { preserveState: false, replace: true });
        }
    }, []);

    const goType = (value: string) => router.get(route('hra.masters.index'), { type: value }, { preserveState: false, replace: true });
    const remove = () => {
        if (!removing) return;
        router.delete(route('hra.masters.destroy', removing.id), { preserveScroll: true, onFinish: () => setRemoving(null) });
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('HR Masters') }]}
            pageTitle={t('HR Masters')}
            pageActions={permissions.create ? (
                <Button size="sm" onClick={() => setForm({ open: true, item: null })}><Plus className="me-2 h-4 w-4" />{t('Add item')}</Button>
            ) : undefined}
        >
            <Head title={t('HR Masters')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <ListToolbar
                    hideSearch
                    searchValue="" onSearchChange={() => undefined} searchPlaceholder=""
                    tabs={types.map(value => ({ value, label: typeLabels[value] ?? value }))}
                    activeTab={type}
                    onTab={goType}
                    tabsLabel={t('Master types')}
                    leading={<p className="text-sm text-muted-foreground">{typeHelp[type]}</p>}
                />
                <TableCard
                    gridClass={grid}
                    headers={[
                        { label: t('Name') }, ...(showEstablishment ? [{ label: t('Establishment') }] : []), { label: t('Code') },
                        { label: t('Used by'), right: true }, { label: t('Status') }, { label: '' },
                    ]}
                    isEmpty={!masters.length}
                    empty={<EmptyList icon={ListChecks} title={t('Nothing here yet')} description={t('Add the first item, or import them from your Excel file.')} />}
                >
                    {masters.map(row => (
                        <TableRow key={row.id} gridClass={grid} onClick={permissions.edit ? () => setForm({ open: true, item: row }) : undefined}>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <IconTile icon={ListChecks} tone={row.is_active ? 'blue' : 'slate'} />
                                <RowTitle title={name(row.name_en, row.name_ar)} subtitle={row.name_ar && row.name_en ? (name(row.name_en, row.name_ar) === row.name_en ? row.name_ar : row.name_en) : undefined} />
                            </div>
                            {showEstablishment && <Metric label={t('Establishment')} right={false}>{row.establishment_name || <span className="text-slate-400">-</span>}</Metric>}
                            <Metric label={t('Code')} right={false}>{row.code || <span className="text-slate-400">-</span>}</Metric>
                            <Metric label={t('Used by')}>{row.in_use_count} <span className="text-xs font-normal text-muted-foreground">{t('employees')}</span></Metric>
                            <div><Pill tone={row.is_active ? 'emerald' : 'slate'}>{row.is_active ? t('Active') : t('Inactive')}</Pill></div>
                            <RowActions>
                                {permissions.edit && (
                                    <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit')} onClick={() => setForm({ open: true, item: row })}>
                                        <Pencil className="h-4 w-4" />
                                    </Button>
                                )}
                                {permissions.delete && (
                                    <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg text-destructive hover:text-destructive" title={row.in_use_count ? t('In use, cannot be deleted') : t('Delete')} aria-label={t('Delete')} onClick={() => setRemoving(row)}>
                                        <Trash2 className="h-4 w-4" />
                                    </Button>
                                )}
                            </RowActions>
                        </TableRow>
                    ))}
                </TableCard>
            </div>

            <Dialog open={form.open} onOpenChange={open => !open && setForm({ open: false, item: null })}>
                {form.open && <MasterForm key={form.item?.id ?? 'new'} item={form.item} type={type} establishments={establishments} onDone={() => setForm({ open: false, item: null })} />}
            </Dialog>

            <ConfirmationDialog
                open={Boolean(removing)}
                onOpenChange={open => !open && setRemoving(null)}
                title={t('Delete item')}
                message={removing && removing.in_use_count > 0 ? t('This item is used by employees and will not be deleted.') : t('Are you sure you want to delete this item?')}
                confirmText={t('Delete')}
                onConfirm={remove}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
