import { useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AlertTriangle, CheckCircle2, Clock, Download, FileText, History, RefreshCw, Trash2, Upload, UserX } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Switch } from '@/components/ui/switch';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Pagination } from '@/components/ui/pagination';
import { EmptyList, FilterSelect, IconTile, ListToolbar, Metric, Pill, RowActions, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { DocPill, DocStatus, Field, Opt, Paginator, selectClass, useDocStatusLabels, useLiveSearch, useLocalName } from '../../Components/hra-kit';

interface DocumentRow {
    id: number;
    employee_id: number;
    employee_no: string | null;
    employee_name: string | null;
    document_type_id: number;
    type_code: string;
    type_name_en: string;
    type_name_ar: string | null;
    number: string | null;
    issue_date: string | null;
    expiry_date: string | null;
    days_to_expiry: number | null;
    status: string;
    version: number;
    is_current: boolean;
    has_file: boolean;
    can_download?: boolean;
    original_name: string | null;
    notes: string | null;
}

interface DocumentTypeOpt extends Opt { code: string; requires_number: boolean; is_core: boolean; is_active: boolean }

interface Props {
    documents: Paginator<DocumentRow>;
    filters: { status: string | null; document_type_id: string | number | null; establishment_id: string | number | null; q: string | null; include_history: boolean; per_page: number };
    counts: Record<DocStatus, number>;
    missing_count: number;
    options: {
        document_types: DocumentTypeOpt[];
        establishments: Opt[];
        statuses: string[];
        /** Optional: needed to pick the employee in the upload dialog (see report). */
        employees?: Array<{ id: number; employee_no: string | null; name: string }>;
    };
    permissions: { create: boolean; renew: boolean; delete: boolean; sensitive: boolean };
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)_minmax(0,1fr)_110px_150px_132px]';
const MAX_MB = 5;

function UploadForm({ options, onDone }: { options: Props['options']; onDone: () => void }) {
    const { t } = useTranslation();
    const name = useLocalName();
    const { data, setData, post, processing, errors } = useForm<{
        employee_id: string; document_type_id: string; number: string; issue_date: string; expiry_date: string; notes: string; file: File | null;
    }>({ employee_id: '', document_type_id: '', number: '', issue_date: '', expiry_date: '', notes: '', file: null });
    const type = options.document_types.find(d => String(d.id) === data.document_type_id);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('hra.documents.store'), { forceFormData: true, preserveScroll: true, onSuccess: onDone });
    };

    return (
        <DialogContent>
            <DialogHeader><DialogTitle>{t('Upload document')}</DialogTitle></DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label={t('Employee')} required error={errors.employee_id} className="sm:col-span-2">
                        <select className={selectClass} value={data.employee_id} onChange={e => setData('employee_id', e.target.value)} required>
                            <option value="">{t('Select an employee')}</option>
                            {(options.employees ?? []).map(emp => <option key={emp.id} value={emp.id}>{emp.employee_no ? `${emp.employee_no} - ` : ''}{emp.name}</option>)}
                        </select>
                    </Field>
                    <Field label={t('Document type')} required error={errors.document_type_id}>
                        <select className={selectClass} value={data.document_type_id} onChange={e => setData('document_type_id', e.target.value)} required>
                            <option value="">{t('Select a type')}</option>
                            {options.document_types.map(d => <option key={d.id} value={d.id}>{name(d.name_en, d.name_ar)}</option>)}
                        </select>
                    </Field>
                    <Field label={t('Document number')} required={Boolean(type?.requires_number)} error={errors.number}>
                        <Input dir="ltr" value={data.number} onChange={e => setData('number', e.target.value)} required={Boolean(type?.requires_number)} />
                    </Field>
                    <Field label={t('Issue date')} error={errors.issue_date}>
                        <Input type="date" value={data.issue_date} onChange={e => setData('issue_date', e.target.value)} />
                    </Field>
                    <Field label={t('Expiry date')} error={errors.expiry_date}>
                        <Input type="date" value={data.expiry_date} onChange={e => setData('expiry_date', e.target.value)} />
                    </Field>
                    <Field label={t('Scan or photo')} error={errors.file} hint={t('PDF, JPG or PNG, up to :mb MB.').replace(':mb', String(MAX_MB))} className="sm:col-span-2">
                        <Input type="file" accept=".pdf,.jpg,.jpeg,.png" onChange={e => setData('file', e.target.files?.[0] ?? null)} />
                    </Field>
                    <Field label={t('Notes')} error={errors.notes} className="sm:col-span-2">
                        <Textarea rows={2} value={data.notes} onChange={e => setData('notes', e.target.value)} />
                    </Field>
                </div>
                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" onClick={onDone}>{t('Cancel')}</Button>
                    <Button type="submit" disabled={processing}>{processing ? t('Uploading...') : t('Upload')}</Button>
                </div>
            </form>
        </DialogContent>
    );
}

function RenewForm({ doc, onDone }: { doc: DocumentRow; onDone: () => void }) {
    const { t } = useTranslation();
    const name = useLocalName();
    const { data, setData, post, processing, errors } = useForm<{
        number: string; issue_date: string; expiry_date: string; notes: string; file: File | null;
    }>({ number: '', issue_date: '', expiry_date: '', notes: '', file: null });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('hra.documents.renew', doc.id), { forceFormData: true, preserveScroll: true, onSuccess: onDone });
    };

    return (
        <DialogContent>
            <DialogHeader><DialogTitle>{t('Renew document')}</DialogTitle></DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <p className="text-sm text-muted-foreground">
                    {name(doc.type_name_en, doc.type_name_ar)} - {doc.employee_name}. {t('The old version is kept in the history.')}
                </p>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label={t('New expiry date')} required error={errors.expiry_date}>
                        <Input type="date" value={data.expiry_date} onChange={e => setData('expiry_date', e.target.value)} required />
                    </Field>
                    <Field label={t('Issue date')} error={errors.issue_date}>
                        <Input type="date" value={data.issue_date} onChange={e => setData('issue_date', e.target.value)} />
                    </Field>
                    <Field label={t('Document number')} error={errors.number} hint={t('Leave blank to keep the current number.')}>
                        <Input dir="ltr" value={data.number} onChange={e => setData('number', e.target.value)} />
                    </Field>
                    <Field label={t('Scan or photo')} error={errors.file} hint={t('PDF, JPG or PNG, up to :mb MB.').replace(':mb', String(MAX_MB))}>
                        <Input type="file" accept=".pdf,.jpg,.jpeg,.png" onChange={e => setData('file', e.target.files?.[0] ?? null)} />
                    </Field>
                    <Field label={t('Notes')} error={errors.notes} className="sm:col-span-2">
                        <Textarea rows={2} value={data.notes} onChange={e => setData('notes', e.target.value)} />
                    </Field>
                </div>
                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" onClick={onDone}>{t('Cancel')}</Button>
                    <Button type="submit" disabled={processing}>{processing ? t('Saving...') : t('Renew')}</Button>
                </div>
            </form>
        </DialogContent>
    );
}

export default function Index() {
    const { t } = useTranslation();
    const { documents, filters, counts, missing_count, options, permissions } = usePage<Props>().props;
    const name = useLocalName();
    const statusLabels = useDocStatusLabels();
    const [showFilters, setShowFilters] = useState(Boolean(filters.document_type_id || filters.establishment_id));
    const [upload, setUpload] = useState(false);
    const [renewing, setRenewing] = useState<DocumentRow | null>(null);
    const [removing, setRemoving] = useState<DocumentRow | null>(null);
    useFlashMessages();

    const current = {
        status: filters.status ?? '', document_type_id: filters.document_type_id ?? '', establishment_id: filters.establishment_id ?? '',
        q: filters.q ?? '', include_history: filters.include_history ? 1 : 0, per_page: filters.per_page,
    };
    const { q, setQ, searching } = useLiveSearch('hra.documents.index', current, ['documents', 'filters']);
    const navigate = (extra: Record<string, unknown>) =>
        router.get(route('hra.documents.index'), { ...current, q: q.trim(), ...extra }, { preserveState: true, replace: true });
    const filterCount = [filters.document_type_id, filters.establishment_id].filter(Boolean).length;

    const cards: Array<{ key: DocStatus; icon: typeof Clock; tone: string }> = [
        { key: 'expired', icon: AlertTriangle, tone: 'text-rose-600 dark:text-rose-300 bg-rose-50 dark:bg-rose-950/40' },
        { key: 'expiring_30', icon: Clock, tone: 'text-amber-700 dark:text-amber-300 bg-amber-50 dark:bg-amber-950/40' },
        { key: 'expiring_60', icon: Clock, tone: 'text-amber-700 dark:text-amber-300 bg-amber-50 dark:bg-amber-950/40' },
        { key: 'expiring_90', icon: Clock, tone: 'text-blue-600 dark:text-blue-300 bg-blue-50 dark:bg-blue-950/40' },
        { key: 'valid', icon: CheckCircle2, tone: 'text-emerald-600 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/40' },
    ];

    const remove = () => {
        if (!removing) return;
        router.delete(route('hra.documents.destroy', removing.id), { preserveScroll: true, onFinish: () => setRemoving(null) });
    };

    const canUpload = permissions.create && Boolean(options.employees);

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Employee Documents') }]}
            pageTitle={t('Employee Documents')}
            pageActions={
                <div className="flex flex-wrap gap-2">
                    <Button size="sm" variant="outline" asChild>
                        <Link href={route('hra.documents.missing')}><UserX className="me-2 h-4 w-4" />{t('Missing documents')}{missing_count > 0 ? ` (${missing_count})` : ''}</Link>
                    </Button>
                    {canUpload && <Button size="sm" onClick={() => setUpload(true)}><Upload className="me-2 h-4 w-4" />{t('Upload document')}</Button>}
                </div>
            }
        >
            <Head title={t('Employee Documents')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <section className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-5" aria-label={t('Documents by status')}>
                    {cards.map(({ key, icon: Icon, tone }) => {
                        const active = filters.status === key;
                        return (
                            <button
                                key={key}
                                type="button"
                                aria-pressed={active}
                                onClick={() => navigate({ status: active ? '' : key, page: 1 })}
                                className={`rounded-2xl border bg-background p-4 text-start shadow-sm shadow-slate-200/30 transition-colors hover:bg-slate-50 dark:hover:bg-white/5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${active ? 'ring-2 ring-primary' : ''}`}
                            >
                                <div className="flex items-center gap-3">
                                    <span className={`shrink-0 rounded-xl p-2.5 ${tone}`}><Icon className="h-5 w-5" /></span>
                                    <div className="min-w-0">
                                        <p className="truncate text-xs font-medium text-muted-foreground">{statusLabels[key]}</p>
                                        <p className="mt-0.5 text-xl font-semibold tabular-nums">{counts[key] ?? 0}</p>
                                    </div>
                                </div>
                            </button>
                        );
                    })}
                </section>

                <ListToolbar
                    searchValue={q}
                    onSearchChange={setQ}
                    onSubmit={() => navigate({ page: 1 })}
                    searching={searching}
                    searchPlaceholder={t('Search by employee name or number')}
                    filterCount={filterCount}
                    showFilters={showFilters}
                    onToggleFilters={() => setShowFilters(v => !v)}
                    actions={
                        <label className="flex h-10 items-center gap-2 rounded-lg border px-3 text-sm">
                            <Switch checked={filters.include_history} onCheckedChange={v => navigate({ include_history: v ? 1 : 0, page: 1 })} aria-label={t('Show old versions')} />
                            <Label className="cursor-pointer whitespace-nowrap"><History className="me-1.5 inline h-4 w-4" />{t('Show old versions')}</Label>
                        </label>
                    }
                    filtersClassName="sm:grid-cols-2 lg:grid-cols-4"
                    filters={<>
                        <FilterSelect label={t('Document type')} value={String(filters.document_type_id ?? '')} anyLabel={t('Any type')}
                            options={options.document_types.map(d => [String(d.id), name(d.name_en, d.name_ar)] as [string, string])} onChange={v => navigate({ document_type_id: v, page: 1 })} />
                        <FilterSelect label={t('Establishment')} value={String(filters.establishment_id ?? '')} anyLabel={t('Any establishment')}
                            options={options.establishments.map(e => [String(e.id), name(e.name_en, e.name_ar)] as [string, string])} onChange={v => navigate({ establishment_id: v, page: 1 })} />
                        <Button variant="ghost" className="self-end text-muted-foreground" disabled={!filterCount && !filters.status}
                            onClick={() => navigate({ document_type_id: '', establishment_id: '', status: '', page: 1 })}>{t('Clear filters')}</Button>
                    </>}
                />

                <TableCard
                    gridClass={GRID}
                    headers={[
                        { label: t('Employee') }, { label: t('Document') }, { label: t('Number') }, { label: t('Expiry date') }, { label: t('Status') }, { label: '' },
                    ]}
                    isEmpty={!documents.data.length}
                    empty={<EmptyList icon={FileText} title={t('No documents found')} description={q || filters.status || filterCount ? t('Adjust your search or filters.') : t('Upload the first employee document, or import them from Excel.')} />}
                    footer={documents.total > 0 ? <Pagination data={documents} onPageChange={page => navigate({ page })} /> : undefined}
                >
                    {documents.data.map(row => (
                        <TableRow key={row.id} gridClass={GRID}>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <IconTile icon={FileText} tone={row.status === 'expired' ? 'rose' : row.status === 'valid' ? 'emerald' : 'amber'} />
                                <RowTitle title={row.employee_name || '-'} subtitle={row.employee_no ?? undefined} />
                            </div>
                            <RowTitle title={name(row.type_name_en, row.type_name_ar)} subtitle={`${t('Version')} ${row.version}`} />
                            <Metric label={t('Number')} right={false}><bdi>{row.number || <span className="text-slate-400">-</span>}</bdi></Metric>
                            <div className="flex justify-between text-sm xl:block">
                                <span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Expiry date')}</span>
                                <div>
                                    <p className="tabular-nums" dir="ltr">{row.expiry_date || '-'}</p>
                                    {row.days_to_expiry !== null && (
                                        <p className="text-xs text-muted-foreground">
                                            {row.days_to_expiry < 0 ? t(':n days ago').replace(':n', String(-row.days_to_expiry)) : t(':n days left').replace(':n', String(row.days_to_expiry))}
                                        </p>
                                    )}
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center gap-1.5">
                                <DocPill status={row.status} />
                                {!row.is_current && <Pill tone="slate">{t('Old version')}</Pill>}
                            </div>
                            <RowActions>
                                {row.has_file && (row.can_download ?? permissions.sensitive) && (
                                    <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Download')} aria-label={t('Download')} asChild>
                                        <a href={route('hra.documents.download', row.id)}><Download className="h-4 w-4" /></a>
                                    </Button>
                                )}
                                {permissions.renew && row.is_current && (
                                    <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Renew')} aria-label={t('Renew')} onClick={() => setRenewing(row)}>
                                        <RefreshCw className="h-4 w-4" />
                                    </Button>
                                )}
                                {permissions.delete && (
                                    <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg text-destructive hover:text-destructive" title={t('Delete')} aria-label={t('Delete')} onClick={() => setRemoving(row)}>
                                        <Trash2 className="h-4 w-4" />
                                    </Button>
                                )}
                            </RowActions>
                        </TableRow>
                    ))}
                </TableCard>
            </div>

            <Dialog open={upload} onOpenChange={setUpload}>
                {upload && <UploadForm options={options} onDone={() => setUpload(false)} />}
            </Dialog>
            <Dialog open={Boolean(renewing)} onOpenChange={open => !open && setRenewing(null)}>
                {renewing && <RenewForm key={renewing.id} doc={renewing} onDone={() => setRenewing(null)} />}
            </Dialog>
            <ConfirmationDialog
                open={Boolean(removing)}
                onOpenChange={open => !open && setRemoving(null)}
                title={t('Delete document')}
                message={t('Are you sure you want to delete this document? A document that has other versions cannot be deleted.')}
                confirmText={t('Delete')}
                onConfirm={remove}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
