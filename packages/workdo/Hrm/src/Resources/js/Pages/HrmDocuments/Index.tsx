import { useEffect, useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowDownAZ, ArrowUpAZ, Check, CheckCircle2, ChevronDown, Clock3, Download, Edit3, ExternalLink, Eye, FileImage, FileSpreadsheet, FileText, Files, Filter, LoaderCircle, Plus, Search, Trash2, X, XCircle } from 'lucide-react';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '../../Components/SummaryCards';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { TooltipProvider } from '@/components/ui/tooltip';
import { Pagination } from '@/components/ui/pagination';
import Create from './Create';
import EditDocument from './Edit';
import View from './View';
import { Document, DocumentModalState } from './types';
import { formatDate, getImagePath } from '@/utils/helpers';
import { usePageButtons } from '@/hooks/usePageButtons';

const statuses: Array<[string, string, [string, string]]> = [
    ['pending', 'Pending', ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500']],
    ['approve', 'Approved', ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500']],
    ['reject', 'Rejected', ['border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300', 'bg-rose-500']],
];
const statusInfo = (value?: string | null) => statuses.find(([key]) => key === (value || '').toLowerCase()) || statuses[0];
const sorts = [['created_at', 'Date added'], ['title', 'Title'], ['effective_date', 'Effective date']];

// File tile colour and icon from the file extension.
function fileKind(path?: string | null): { icon: any; tone: string; ext: string } {
    const ext = (String(path || '').split('?')[0].split('.').pop() || '').toLowerCase();
    if (['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg'].includes(ext)) return { icon: FileImage, tone: 'border-violet-100 dark:border-violet-800/60 bg-violet-50 dark:bg-violet-950/40 text-violet-600 dark:text-violet-300', ext };
    if (['xls', 'xlsx', 'csv'].includes(ext)) return { icon: FileSpreadsheet, tone: 'border-emerald-100 dark:border-emerald-800/60 bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-300', ext };
    if (ext === 'pdf') return { icon: FileText, tone: 'border-rose-100 dark:border-rose-800/60 bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-300', ext };
    return { icon: FileText, tone: 'border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-blue-600 dark:text-blue-300', ext };
}

export default function Index() {
    const { t } = useTranslation();
    const { documents, auth, documentcategories = [], summary } = usePage<any>().props;
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.title || '');
    const [isSearching, setIsSearching] = useState(false);
    const activeFilterCount = filters.document_category_id ? 1 : 0;
    const [showAdvanced, setShowAdvanced] = useState(activeFilterCount > 0);
    const [modalState, setModalState] = useState<DocumentModalState>({ isOpen: false, mode: '', data: null });
    const [viewingItem, setViewingItem] = useState<Document | null>(null);

    useFlashMessages();
    const googleDriveButtons = usePageButtons('googleDriveBtn', { module: 'Document', settingKey: 'GoogleDrive Document' });
    const oneDriveButtons = usePageButtons('oneDriveBtn', { module: 'Document', settingKey: 'OneDrive Document' });
    const dropboxButtons = usePageButtons('dropboxBtn', { module: 'Document', settingKey: 'Dropbox Document' });
    const boxButtons = usePageButtons('boxBtn', { module: 'Document', settingKey: 'Box Document' });
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'hrm.documents.destroy', defaultMessage: t('Are you sure you want to delete this document?') });

    const can = (permission: string) => Boolean(auth.user?.permissions?.includes(permission));
    const rows = (documents?.data || []) as any[];
    const documentTotal = Number(summary?.total ?? documents?.total ?? 0);
    const activeView = filters.status || '';
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || (filters.sort ? 'asc' : 'desc');
    const navigate = (extra: Record<string, string | number>) => router.get(route('hrm.documents.index'), { ...filters, title: search.trim(), ...extra }, { preserveState: true, replace: true });
    const openModal = (mode: 'add' | 'edit', data: Document | null = null) => setModalState({ isOpen: true, mode, data });
    const closeModal = () => setModalState({ isOpen: false, mode: '', data: null });
    const openView = (doc: Document) => { if (can('view-hrm-documents')) setViewingItem(doc); };
    const updateStatus = (id: number, status: 'approve' | 'reject') => router.put(route('hrm.documents.update-status', id), { status }, { preserveScroll: true });
    const views: Array<[string, string]> = [['', 'All documents'], ...statuses.map(([value, label]) => [value, label] as [string, string])];

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.title || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('hrm.documents.index'), { ...filters, title: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['documents'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Hrm'), url: route('hrm.index') }, { label: t('Documents') }]}
            pageTitle={t('Documents')}
            pageActions={
                <div className="flex gap-2">
                    <TooltipProvider>{[...googleDriveButtons, ...oneDriveButtons, ...dropboxButtons, ...boxButtons].map(button => <div key={button.id}>{button.component}</div>)}</TooltipProvider>
                    {can('create-hrm-documents') && <Button size="sm" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New document')}</Button>}
                </div>
            }
        >
            <Head title={t('Documents')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <SummaryCards label={t('Document summary')} cards={[
                    { label: t('Documents'), value: documentTotal, icon: Files, tone: 'blue', show: documentTotal > 0 },
                    { label: t('Waiting for approval'), value: summary?.pending ?? 0, icon: Clock3, tone: 'amber', highlight: true, show: (summary?.pending ?? 0) > 0 },
                    { label: t('Approved'), value: summary?.approved ?? 0, icon: CheckCircle2, tone: 'emerald', show: (summary?.approved ?? 0) > 0 },
                    { label: t('Rejected'), value: summary?.rejected ?? 0, icon: XCircle, tone: 'rose', show: (summary?.rejected ?? 0) > 0 },
                ]} />

                <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                    <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                        <form onSubmit={e => { e.preventDefault(); navigate({ page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                            <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                            <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={t('Search documents by title')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                            {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                        </form>
                        <div className="flex flex-wrap items-center gap-2">
                            <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort documents')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-48">{sorts.map(([value, label]) => <option key={value} value={value}>{t(`Sort: ${label}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                            <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                            <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                        </div>
                    </div>
                    <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Document views')}>{views.map(([value, label]) => <button key={label} role="tab" aria-selected={activeView === value} onClick={() => navigate({ status: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(label)}</button>)}</div>
                    {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[1fr_1fr_1fr_auto]">
                        <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Category')}</span><select value={filters.document_category_id || ''} onChange={e => navigate({ document_category_id: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-sm"><option value="">{t('Any category')}</option>{documentcategories.map((category: any) => <option key={category.id} value={String(category.id)}>{category.document_type}</option>)}</select></label>
                        <div className="hidden lg:block" /><div className="hidden lg:block" />
                        <Button variant="ghost" className="self-end text-muted-foreground" onClick={() => navigate({ document_category_id: '', page: 1 })} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                    </div>}
                </CardContent></Card>

                <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <div className="hidden grid-cols-[minmax(0,1.6fr)_minmax(0,.8fr)_minmax(0,1fr)_minmax(0,.9fr)_200px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid"><span>{t('Document')}</span><span>{t('Category')}</span><span>{t('Uploaded')}</span><span>{t('Status')}</span><span /></div>
                    <div className="divide-y">
                        {rows.map(row => {
                            const kind = fileKind(row.document);
                            const Icon = kind.icon;
                            const [statusValue, statusLabel, tone] = statusInfo(row.status);
                            const fileUrl = row.document ? getImagePath(row.document) : '';
                            return <div key={row.id} role="button" tabIndex={0} onClick={() => openView(row)} onKeyDown={e => { if (e.key === 'Enter' || e.key === ' ') openView(row); }} className={`group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:grid-cols-[minmax(0,1.6fr)_minmax(0,.8fr)_minmax(0,1fr)_minmax(0,.9fr)_200px] xl:items-center xl:px-6 xl:py-4 ${can('view-hrm-documents') ? 'cursor-pointer' : ''}`}>
                                <div className="flex min-w-0 items-center gap-3.5"><span className={`relative flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border ${kind.tone}`}><Icon className="h-5 w-5" />{kind.ext && <span className="absolute -bottom-1.5 rounded bg-white dark:bg-card px-1 text-[8px] font-bold uppercase leading-3 ring-1 ring-current">{kind.ext.slice(0, 4)}</span>}</span><div className="min-w-0"><p className="line-clamp-2 break-words font-semibold text-slate-900 dark:text-slate-100 group-hover:text-primary" title={row.title}>{row.title}</p><p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400" title={row.description || ''}>{row.description || t('No description')}</p></div></div>
                                <div className="min-w-0 text-sm"><span className="mr-2 text-slate-500 dark:text-slate-400 xl:hidden">{t('Category')}:</span><span className="font-medium text-slate-700 dark:text-slate-300">{row.document_category?.document_type || t('No category')}</span></div>
                                <div className="min-w-0 text-sm"><p className="truncate text-slate-700 dark:text-slate-300" title={row.uploaded_by?.name || ''}>{row.uploaded_by?.name || '-'}</p><p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{row.created_at ? formatDate(row.created_at) : '-'}</p></div>
                                <div className="min-w-0"><span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{t(statusLabel)}</span>{statusValue !== 'pending' && row.effective_date && <p className="mt-1 truncate text-xs text-slate-500 dark:text-slate-400" title={row.approved_by?.name ? `${t('by')} ${row.approved_by.name}` : ''}>{formatDate(row.effective_date)}</p>}</div>
                                <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                                    {can('manage-hrm-documents-status') && statusValue === 'pending' && <>
                                        <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-emerald-50 dark:hover:bg-emerald-950/40" title={t('Approve')} aria-label={t('Approve document')} onClick={() => updateStatus(row.id, 'approve')}><Check className="h-4 w-4 text-emerald-600 dark:text-emerald-300" /></Button>
                                        <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Reject')} aria-label={t('Reject document')} onClick={() => updateStatus(row.id, 'reject')}><X className="h-4 w-4 text-rose-500" /></Button>
                                    </>}
                                    {fileUrl && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Open file')} aria-label={t('Open file')} asChild><a href={fileUrl} target="_blank" rel="noopener noreferrer"><ExternalLink className="h-4 w-4" /></a></Button>}
                                    {fileUrl && can('download-hrm-documents') && statusValue === 'approve' && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Download')} aria-label={t('Download file')} asChild><a href={fileUrl} download><Download className="h-4 w-4" /></a></Button>}
                                    {can('edit-hrm-documents') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit document')} onClick={() => openModal('edit', row)}><Edit3 className="h-4 w-4" /></Button>}
                                    {can('delete-hrm-documents') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete document')} onClick={() => openDeleteDialog(row.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                                    {can('view-hrm-documents') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View document')} onClick={() => openView(row)}><Eye className="h-4 w-4" /></Button>}
                                </div>
                            </div>;
                        })}
                        {!rows.length && <div className="p-14 text-center"><Files className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No documents found')}</p><p className="mt-1 text-sm text-muted-foreground">{t('Adjust your search or add a new document.')}</p>{can('create-hrm-documents') && <Button size="sm" className="mt-4" onClick={() => openModal('add')}><Plus className="mr-2 h-4 w-4" />{t('New document')}</Button>}</div>}
                    </div>
                    {(documents?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={documents} onPageChange={page => navigate({ page })} /></div>}
                </Card>
            </div>

            <Dialog open={modalState.isOpen} onOpenChange={closeModal}>
                {modalState.mode === 'add' && <Create onSuccess={closeModal} />}
                {modalState.mode === 'edit' && modalState.data && <EditDocument document={modalState.data} onSuccess={closeModal} />}
            </Dialog>
            <Dialog open={!!viewingItem} onOpenChange={() => setViewingItem(null)}>
                {viewingItem && <View document={viewingItem} />}
            </Dialog>
            <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Document')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
        </AuthenticatedLayout>
    );
}
