import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowDownAZ, ArrowUpAZ, BookOpenCheck, CalendarDays, CheckCircle, ShieldCheck, ChevronDown, Eye, FileText, Filter, LoaderCircle, Plus, RotateCcw, Scale, Search, Trash2, Users, X } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '@/components/summary-cards';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { DatePicker } from '@/components/ui/date-picker';
import { DateRangePicker } from '@/components/ui/date-range-picker';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { formatCurrency, formatDate } from '@/utils/helpers';
import { JournalEntry } from './types';

const statuses = ['draft', 'posted', 'reversed'];
const tones: Record<string, [string, string]> = {
    draft: ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400'],
    posted: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    reversed: ['border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300', 'bg-rose-500'],
};
const sorts = [['created_at', 'Date added'], ['journal_date', 'Journal date'], ['total_debit', 'Amount'], ['journal_number', 'Journal number']];
const filterKeys = ['date_from'];
const label = (value: string) => value.replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase());

function Pill({ value, t }: { value: string; t: (key: string) => string }) {
    const tone = tones[value] || tones.draft;
    return <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{t(label(value))}</span>;
}

export default function Index() {
    const { t } = useTranslation();
    const { journalEntries, summary, auth, closedThrough, approval }: any = usePage().props;
    // Approve and post from this list; one request at a time per row so a double click cannot send twice.
    const [busyId, setBusyId] = useState<number | null>(null);
    const [postEntry, setPostEntry] = useState<JournalEntry | null>(null);
    const act = (id: number, url: string) => { setBusyId(id); router.post(url, {}, { preserveScroll: true, onFinish: () => setBusyId(null) }); };
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.search || '');
    const [isSearching, setIsSearching] = useState(false);
    const activeFilterCount = filterKeys.filter(key => filters[key]).length;
    const [showAdvanced, setShowAdvanced] = useState(activeFilterCount > 0);
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'account.journal-entries.destroy', defaultMessage: t('Delete this journal entry?') });
    useFlashMessages();

    // Posted journals are not deleted: they are reversed with a reason, and both journals stay on record.
    const [reverseEntry, setReverseEntry] = useState<JournalEntry | null>(null);
    const [reverseReason, setReverseReason] = useState('');
    const [reversing, setReversing] = useState(false);
    const [reverseDate, setReverseDate] = useState('');
    const closeReverse = () => { setReverseEntry(null); setReverseReason(''); setReverseDate(''); };
    const confirmReverse = () => {
        if (!reverseEntry || !reverseReason.trim()) return;
        setReversing(true);
        router.post(route('account.journal-entries.reverse', reverseEntry.id), { reason: reverseReason.trim(), date: reverseEntry.month_closed && reverseDate ? reverseDate : undefined }, {
            preserveScroll: true,
            onFinish: () => { setReversing(false); closeReverse(); },
        });
    };

    // The first day after the closed months.
    const openFrom = closedThrough ? new Date(...(closedThrough.split('-').map(Number).map((part: number, i: number) => (i === 1 ? part - 1 : i === 2 ? part + 1 : part)) as [number, number, number])) : undefined;

    const can = (permission: string) => Boolean(auth?.user?.permissions?.includes(permission));
    const rows = (journalEntries?.data || []) as JournalEntry[];
    const total = Number(summary?.total ?? journalEntries?.total ?? 0);
    const activeView = filters.status || '';
    const sortValue = filters.sort || 'created_at';
    const direction = filters.direction || 'desc';
    const navigate = (extra: Record<string, string | number>) => router.get(route('account.journal-entries.index'), { ...filters, search: search.trim(), ...extra }, { preserveState: true, replace: true });
    const clearAdvanced = () => navigate({ date_from: '', date_to: '', page: 1 });
    const views: Array<[string, string]> = [['', 'All journals'], ...statuses.map(value => [value, label(value)] as [string, string])];
    const dateRange = filters.date_from && filters.date_to ? `${filters.date_from} - ${filters.date_to}` : '';
    const openEntry = (entry: JournalEntry) => { if (can('view-journal-entries')) router.visit(route('account.journal-entries.show', entry.id)); };

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.search || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('account.journal-entries.index'), { ...filters, search: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['journalEntries'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    const newButton = can('create-journal-entries') ? <Button size="sm" onClick={() => router.visit(route('account.journal-entries.create'))}><Plus className="mr-2 h-4 w-4" />{t('New journal')}</Button> : undefined;

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Accounting'), url: route('account.index') }, { label: t('Journal Entries') }]} pageTitle={t('Journal Entries')} pageActions={newButton}>
        <Head title={t('Journal Entries')} />
        <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
            <SummaryCards label={t('Journal summary')} cards={[
                { label: t('Journal entries'), value: total, icon: FileText, tone: 'blue', show: total > 0 },
                { label: t('Drafts'), value: summary?.draft ?? 0, icon: BookOpenCheck, tone: 'amber', highlight: true, show: (summary?.draft ?? 0) > 0 },
                { label: t('Posted this month'), value: summary?.this_month ?? 0, icon: CalendarDays, tone: 'violet', show: (summary?.this_month ?? 0) > 0 },
                { label: t('Posted amount this month'), value: formatCurrency(summary?.this_month_amount ?? 0), icon: Scale, tone: 'emerald', show: Number(summary?.this_month_amount ?? 0) > 0 },
            ]} />

            {(approval?.enabled || approval?.canChange) && <Card className="rounded-2xl border shadow-sm"><CardContent className="flex flex-wrap items-center justify-between gap-3 p-4 sm:p-5">
                <div><p className="text-sm font-medium">{approval.enabled ? t('Journal approval is on.') : t('Journal approval is off.')}</p>
                    <p className="text-sm text-muted-foreground">{approval.enabled
                        ? t('New manual journals are saved as drafts. Another user with the approve right must approve each one before it can be posted.')
                        : t('When it is on, new manual journals are saved as drafts and need approval by another user before they are posted.')}</p>
                    {approval.tooFewApprovers && <p className="mt-1 text-sm font-medium text-amber-700 dark:text-amber-300">{t('Fewer than two users can approve journals now, so some drafts cannot be approved. Give a second active user the approve journal entries permission, or switch approval off.')}</p>}</div>
                {approval.canChange && <Button variant={approval.enabled ? 'outline' : 'default'} size="sm"
                    onClick={() => router.put(route('account.journal-entries.approval-setting'), { enabled: !approval.enabled }, { preserveScroll: true })}>
                    {approval.enabled ? t('Switch off') : t('Switch on')}</Button>}
            </CardContent></Card>}

            <Card className="relative z-20 overflow-visible rounded-2xl border shadow-sm shadow-slate-200/40"><CardContent className="p-0">
                <div className="flex flex-col gap-3 p-4 sm:p-5 xl:flex-row xl:items-center">
                    <form onSubmit={e => { e.preventDefault(); navigate({ page: 1 }); }} className="relative min-w-0 flex-1" role="search">
                        <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                        <Input value={search} onChange={e => setSearch(e.target.value)} autoComplete="off" placeholder={t('Search by number, reference, description or contact')} className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" />
                        {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                    </form>
                    <div className="flex flex-wrap items-center gap-2">
                        <label className="relative min-w-[160px] flex-1 sm:flex-none"><span className="sr-only">{t('Sort journals')}</span><select value={sortValue} onChange={e => navigate({ sort: e.target.value, page: 1 })} className="h-10 w-full appearance-none rounded-lg border border-slate-200 dark:border-white/10 bg-background pl-3 pr-9 text-sm sm:w-48">{sorts.map(([value, text]) => <option key={value} value={value}>{t(`Sort: ${text}`)}</option>)}</select><ChevronDown className="pointer-events-none absolute right-3 top-3 h-4 w-4 text-muted-foreground" /></label>
                        <Button variant="outline" size="icon" className="h-10 w-10 rounded-lg" title={direction === 'desc' ? t('Descending') : t('Ascending')} onClick={() => navigate({ sort: sortValue, direction: direction === 'desc' ? 'asc' : 'desc' })}>{direction === 'desc' ? <ArrowDownAZ className="h-4 w-4" /> : <ArrowUpAZ className="h-4 w-4" />}<span className="sr-only">{direction === 'desc' ? t('Descending') : t('Ascending')}</span></Button>
                        <Button variant={showAdvanced || activeFilterCount ? 'secondary' : 'outline'} className="h-10 rounded-lg" onClick={() => setShowAdvanced(value => !value)}><Filter className="mr-2 h-4 w-4" />{t('Filters')}{activeFilterCount > 0 && <span className="ml-2 rounded-full bg-primary px-1.5 py-0.5 text-[10px] font-bold text-primary-foreground">{activeFilterCount}</span>}</Button>
                    </div>
                </div>
                <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Journal views')}>{views.map(([value, text]) => <button key={text} role="tab" aria-selected={activeView === value} onClick={() => navigate({ status: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(text)}</button>)}</div>
                {showAdvanced && <div className="grid gap-3 border-t bg-slate-50/30 dark:bg-white/5 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[minmax(0,320px)_auto]">
                    <label className="space-y-1.5"><span className="text-xs font-medium text-muted-foreground">{t('Journal date')}</span><DateRangePicker value={dateRange} onChange={(value: string) => { const [from = '', to = ''] = (value || '').split(' - '); navigate({ date_from: from, date_to: to, page: 1 }); }} placeholder={t('Select date range')} /></label>
                    <Button variant="ghost" className="self-end justify-self-start text-muted-foreground" onClick={clearAdvanced} disabled={!activeFilterCount}>{t('Clear filters')}</Button>
                </div>}
            </CardContent></Card>

            <Card className="relative z-0 overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                <div className="hidden grid-cols-[minmax(0,1.4fr)_108px_minmax(0,1.3fr)_124px_124px_110px_96px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 xl:grid"><span>{t('Journal')}</span><span>{t('Date')}</span><span>{t('Contact')}</span><span className="text-right">{t('Debit')}</span><span className="text-right">{t('Credit')}</span><span>{t('Status')}</span><span /></div>
                <div className="divide-y">
                    {rows.map(entry => {
                        const contacts = [...new Set((entry.items || []).map(item => item.contact_name).filter(Boolean))].join(', ');
                        return <div key={entry.id} role="button" tabIndex={0} onClick={() => openEntry(entry)} onKeyDown={e => { if (e.key === 'Enter' || e.key === ' ') openEntry(entry); }} className="group grid cursor-pointer gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary xl:grid-cols-[minmax(0,1.4fr)_108px_minmax(0,1.3fr)_124px_124px_110px_96px] xl:items-center xl:px-6 xl:py-4">
                            <div className="flex min-w-0 items-center gap-3.5"><span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300"><FileText className="h-5 w-5" /></span><div className="min-w-0"><p className="break-all font-semibold leading-snug text-slate-900 dark:text-slate-100 group-hover:text-primary">{entry.journal_number}</p>{entry.reference_type && <p className="mt-0.5 truncate text-xs font-medium text-slate-600 dark:text-slate-300" title={entry.reference_type}>{entry.reference_type}</p>}{entry.description && <p className="mt-0.5 line-clamp-1 break-words text-xs text-slate-500 dark:text-slate-400" title={entry.description}>{entry.description}</p>}</div></div>
                            <div className="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300"><CalendarDays className="h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="whitespace-nowrap">{entry.journal_date ? formatDate(entry.journal_date) : '-'}</span></div>
                            <p className="flex min-w-0 items-start gap-2 text-sm text-slate-700 dark:text-slate-300"><Users className="mt-0.5 h-3.5 w-3.5 shrink-0 text-slate-400" /><span className="min-w-0 break-words">{contacts || t('No contact')}</span></p>
                            <div className="flex justify-between text-sm xl:block xl:text-right"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Debit')}</span><strong className="whitespace-nowrap font-semibold tabular-nums text-slate-900 dark:text-slate-100">{formatCurrency(entry.total_debit)}</strong></div>
                            <div className="flex justify-between text-sm xl:block xl:text-right"><span className="text-slate-500 dark:text-slate-400 xl:hidden">{t('Credit')}</span><strong className="whitespace-nowrap font-semibold tabular-nums text-slate-900 dark:text-slate-100">{formatCurrency(entry.total_credit)}</strong></div>
                            <div className="min-w-0"><Pill value={entry.status || 'draft'} t={t} />{entry.status === 'posted' && entry.reversal && <p className="mt-1 text-xs text-muted-foreground">{t('Reversed by {{number}}', { number: entry.reversal.journal_number })}</p>}{entry.status === 'posted' && entry.reversal_of && <p className="mt-1 text-xs text-muted-foreground">{t('Reversal of {{number}}', { number: entry.reversal_of.journal_number })}</p>}{entry.approved_by_name && <p className="mt-1 text-xs text-muted-foreground">{t('Approved by {{name}}', { name: entry.approved_by_name })}</p>}{entry.waiting_approval && <p className="mt-1 text-xs text-amber-700 dark:text-amber-300">{t('Waiting for approval')}</p>}</div>
                            <div className="flex justify-end gap-0.5 opacity-100 transition-opacity xl:opacity-20 xl:group-hover:opacity-100 xl:group-focus-within:opacity-100" onClick={e => e.stopPropagation()}>
                                {can('view-journal-entries') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('View')} aria-label={t('View journal entry')} onClick={() => openEntry(entry)}><Eye className="h-4 w-4" /></Button>}
                                {entry.can_approve && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-emerald-50 dark:hover:bg-emerald-950/40" title={t('Approve')} aria-label={t('Approve journal entry')} disabled={busyId === entry.id} onClick={() => act(entry.id, route('account.journal-entries.approve', entry.id))}><ShieldCheck className="h-4 w-4 text-emerald-600 dark:text-emerald-400" /></Button>}
                                {entry.can_post && approval?.canPostRoute && can('create-journal-entries') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-purple-50 dark:hover:bg-purple-950/40" title={t('Post')} aria-label={t('Post journal entry')} disabled={busyId === entry.id} onClick={() => setPostEntry(entry)}><CheckCircle className="h-4 w-4 text-purple-600 dark:text-purple-400" /></Button>}
                                {entry.can_reverse && can('reverse-journal-entries') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-amber-50 dark:hover:bg-amber-950/40" title={t('Reverse')} aria-label={t('Reverse journal entry')} onClick={() => setReverseEntry(entry)}><RotateCcw className="h-4 w-4 text-amber-600" /></Button>}
                                {entry.status === 'draft' && can('delete-journal-entries') && <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg hover:bg-rose-50 dark:hover:bg-rose-950/40" title={t('Delete')} aria-label={t('Delete journal entry')} onClick={() => openDeleteDialog(entry.id)}><Trash2 className="h-4 w-4 text-rose-500" /></Button>}
                            </div>
                        </div>;
                    })}
                    {!rows.length && <div className="p-14 text-center"><FileText className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No journal entries found')}</p><p className="mt-1 text-sm text-muted-foreground">{search || activeView || activeFilterCount ? t('Adjust your search or filters.') : t('Get started by creating your first journal entry.')}</p>{can('create-journal-entries') && <Button size="sm" className="mt-4" onClick={() => router.visit(route('account.journal-entries.create'))}><Plus className="mr-2 h-4 w-4" />{t('New journal')}</Button>}</div>}
                </div>
                {(journalEntries?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={journalEntries} onPageChange={page => navigate({ page })} /></div>}
            </Card>
        </div>

        <Dialog open={!!reverseEntry} onOpenChange={open => { if (!open) closeReverse(); }}>
            <DialogContent className="max-w-md">
                <DialogHeader><DialogTitle>{t('Reverse Journal Entry')}</DialogTitle></DialogHeader>
                <div className="space-y-3">
                    <p className="text-sm text-muted-foreground">{reverseEntry?.month_closed
                        ? t('The month of this journal is closed, so the journal stays as it is. The opposite journal is posted in an open month.')
                        : t('An opposite journal is recorded and both are marked reversed, so neither counts in the reports. Both stay on record.')}</p>
                    <p className="text-sm font-medium">{reverseEntry?.journal_number}</p>
                    {reverseEntry?.month_closed && <div className="space-y-1.5">
                        <label htmlFor="reverse-date" className="text-sm font-medium">{t('Date of the opposite journal')}</label>
                        <DatePicker id="reverse-date" value={reverseDate} onChange={setReverseDate} placeholder={t('Today')} minDate={openFrom} maxDate={new Date()} />
                    </div>}
                    <label htmlFor="reverse-reason" className="text-sm font-medium">{t('Reason')} <span className="text-rose-500">*</span></label>
                    <Textarea id="reverse-reason" value={reverseReason} onChange={e => setReverseReason(e.target.value)} maxLength={500} placeholder={t('Why is this journal being reversed?')} />
                </div>
                <DialogFooter>
                    <Button variant="outline" onClick={closeReverse}>{t('Cancel')}</Button>
                    <Button onClick={confirmReverse} disabled={reversing || !reverseReason.trim()}>{reversing ? t('Reversing...') : t('Reverse')}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <ConfirmationDialog open={!!postEntry} onOpenChange={open => { if (!open) setPostEntry(null); }} title={t('Post Journal Entry')} message={t('Post {{number}}? Once posted it counts in the books and can only be undone by reversing it.', { number: postEntry?.journal_number ?? '' })} confirmText={t('Post')} onConfirm={() => { if (postEntry) act(postEntry.id, route('double-entry.manual-journal-entries.post', postEntry.id)); setPostEntry(null); }} />
        <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Journal Entry')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
    </AuthenticatedLayout>;
}
