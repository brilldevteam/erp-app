import { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Download, Eye, FileText, FilePlus2, Plus, Printer } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Pagination } from '@/components/ui/pagination';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { EmptyList, FilterSelect, IconTile, ListToolbar, RowActions, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Paginator, selectClass, useLiveSearch, useLocalName } from '../../Components/hra-kit';
import DateText from '../../Components/DateText';
import { SummaryCard } from '../../Components/leave-kit';
import { EmployeeOpt, FormStatusPill, csrfToken, formStatusTone, useFormStatusLabels } from '../../Components/form-kit';

interface FormRow {
    id: number;
    number: string;
    template_code: string;
    template_name_en: string;
    template_name_ar: string | null;
    employee_id: number;
    employee_no: string | null;
    employee_name: string | null;
    status: string;
    submitted_at: string | null;
    final_at: string | null;
    has_final_pdf: boolean;
    created_at: string;
}

interface Props {
    rows: Paginator<FormRow>;
    filters: { status: string; template: string; employee_id: number | null; q: string | null; date_from: string | null; date_to: string | null; mine: boolean; per_page: number };
    counts: { draft: number; open: number; returned: number; approved: number; rejected: number; cancelled: number };
    options: { templates: Array<{ code: string; name_en: string; name_ar: string | null }>; statuses: string[]; employees: EmployeeOpt[] };
    permissions: { create: boolean; create_own: boolean; download: boolean; manage: boolean; manage_templates: boolean; view_all: boolean };
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.2fr)_minmax(0,1.2fr)_130px_minmax(0,1fr)_90px]';
const personLabel = (e: EmployeeOpt) => `${e.employee_no ? `${e.employee_no} - ` : ''}${e.name ?? ''}`;

export default function Index() {
    const { t } = useTranslation();
    const { rows, filters, counts, options, permissions } = usePage<Props>().props;
    const name = useLocalName();
    const statusLabels = useFormStatusLabels();
    const [showFilters, setShowFilters] = useState(Boolean(filters.template || filters.employee_id || filters.date_from || filters.date_to || filters.mine));
    const [bulkOpen, setBulkOpen] = useState(false);
    useFlashMessages();

    const params = new URLSearchParams(typeof window !== 'undefined' ? window.location.search : '');
    const sort = params.get('sort') ?? 'created_at';
    const direction = (params.get('direction') === 'asc' ? 'asc' : 'desc') as 'asc' | 'desc';
    const current = {
        status: filters.status ?? '', template: filters.template ?? '', employee_id: filters.employee_id ?? '', date_from: filters.date_from ?? '', date_to: filters.date_to ?? '',
        mine: filters.mine ? 1 : '', q: filters.q ?? '', per_page: filters.per_page, sort, direction,
    };
    const { q, setQ, searching } = useLiveSearch('hra.forms.index', current, ['rows', 'filters', 'counts']);
    const navigate = (extra: Record<string, unknown>) => router.get(route('hra.forms.index'), { ...current, q: q.trim(), ...extra }, { preserveState: true, replace: true });
    const filterCount = [filters.template, filters.employee_id, filters.date_from, filters.date_to, filters.mine].filter(Boolean).length;
    const canCreate = permissions.create || permissions.create_own;
    const canBlank = canCreate || permissions.view_all;
    const tabs = [{ value: '', label: t('All') }, ...options.statuses.map(s => ({ value: s, label: statusLabels[s] ?? s }))];

    const blankMenu = canBlank && options.templates.length > 0 ? (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline" className="h-10 rounded-lg"><Printer className="me-2 h-4 w-4" />{t('Blank forms')}</Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="max-h-80 w-72 overflow-y-auto">
                <DropdownMenuLabel>{t('Print a blank form')}</DropdownMenuLabel>
                <DropdownMenuSeparator />
                {options.templates.map(tpl => (
                    <DropdownMenuItem key={tpl.code} className="min-h-10 cursor-pointer" onSelect={() => window.open(route('hra.forms.blank.print', tpl.code), '_blank', 'noopener')}>
                        {name(tpl.name_en, tpl.name_ar)}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    ) : null;

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Forms') }]}
            pageTitle={t('Forms')}
            pageActions={canCreate ? (
                <Button size="sm" asChild><Link href={route('hra.forms.create')}><Plus className="me-2 h-4 w-4" />{t('New form')}</Link></Button>
            ) : undefined}
        >
            <Head title={t('Forms')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-6">
                    <SummaryCard label={t('Draft')} value={counts.draft} active={filters.status === 'draft'} onClick={() => navigate({ status: 'draft', page: 1 })} />
                    <SummaryCard label={t('In approval')} value={counts.open} tone="amber" />
                    <SummaryCard label={t('Returned')} value={counts.returned} tone="blue" active={filters.status === 'returned'} onClick={() => navigate({ status: 'returned', page: 1 })} />
                    <SummaryCard label={t('Approved')} value={counts.approved} tone="emerald" active={filters.status === 'approved'} onClick={() => navigate({ status: 'approved', page: 1 })} />
                    <SummaryCard label={t('Rejected')} value={counts.rejected} tone="rose" active={filters.status === 'rejected'} onClick={() => navigate({ status: 'rejected', page: 1 })} />
                    <SummaryCard label={t('Cancelled')} value={counts.cancelled} active={filters.status === 'cancelled'} onClick={() => navigate({ status: 'cancelled', page: 1 })} />
                </div>

                <ListToolbar
                    searchValue={q}
                    onSearchChange={setQ}
                    onSubmit={() => navigate({ page: 1 })}
                    searching={searching}
                    searchPlaceholder={t('Search by form number or employee')}
                    sorts={[['created_at', 'Created on'], ['number', 'Number'], ['status', 'Status'], ['submitted_at', 'Submitted on']]}
                    sort={sort}
                    direction={direction}
                    onSort={value => navigate({ sort: value, page: 1 })}
                    onDirection={() => navigate({ direction: direction === 'desc' ? 'asc' : 'desc', page: 1 })}
                    tabs={tabs}
                    activeTab={filters.status ?? ''}
                    onTab={value => navigate({ status: value, page: 1 })}
                    tabsLabel={t('Form status')}
                    filterCount={filterCount}
                    showFilters={showFilters}
                    onToggleFilters={() => setShowFilters(v => !v)}
                    filtersClassName="sm:grid-cols-2 lg:grid-cols-3"
                    actions={<>
                        {blankMenu}
                        {permissions.download && (
                            <Button variant="outline" className="h-10 rounded-lg" onClick={() => setBulkOpen(true)}><Download className="me-2 h-4 w-4" />{t('Download forms')}</Button>
                        )}
                    </>}
                    filters={<>
                        <FilterSelect label={t('Form')} value={filters.template ?? ''} anyLabel={t('Any form')}
                            options={options.templates.map(tpl => [tpl.code, name(tpl.name_en, tpl.name_ar)] as [string, string])} onChange={v => navigate({ template: v, page: 1 })} />
                        {options.employees.length > 0 && (
                            <FilterSelect label={t('Employee')} value={String(filters.employee_id ?? '')} anyLabel={t('Any employee')}
                                options={options.employees.map(e => [String(e.id), personLabel(e)] as [string, string])} onChange={v => navigate({ employee_id: v, page: 1 })} />
                        )}
                        <label className="space-y-1.5">
                            <span className="text-xs font-medium text-muted-foreground">{t('From date')}</span>
                            <input type="date" dir="ltr" value={filters.date_from ?? ''} onChange={e => navigate({ date_from: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-start text-sm" />
                        </label>
                        <label className="space-y-1.5">
                            <span className="text-xs font-medium text-muted-foreground">{t('To date')}</span>
                            <input type="date" dir="ltr" value={filters.date_to ?? ''} onChange={e => navigate({ date_to: e.target.value, page: 1 })} className="h-10 w-full rounded-md border bg-background px-3 text-start text-sm" />
                        </label>
                        <label className="flex min-h-10 items-center gap-2 self-end text-sm">
                            <input type="checkbox" className="h-5 w-5 rounded border" checked={filters.mine} onChange={e => navigate({ mine: e.target.checked ? 1 : '', page: 1 })} />
                            {t('Only my forms')}
                        </label>
                        <Button variant="ghost" className="self-end text-muted-foreground" disabled={!filterCount}
                            onClick={() => navigate({ template: '', employee_id: '', date_from: '', date_to: '', mine: '', page: 1 })}>{t('Clear filters')}</Button>
                    </>}
                />

                <TableCard
                    gridClass={GRID}
                    headers={[{ label: t('Form') }, { label: t('Employee') }, { label: t('Status') }, { label: t('Dates') }, { label: '' }]}
                    isEmpty={!rows.data.length}
                    empty={<EmptyList icon={FileText} title={t('No forms found')} description={q || filters.status || filterCount ? t('Adjust your search or filters.') : t('Forms will appear here once they are created.')}
                        action={canCreate ? <Button className="mt-4" asChild><Link href={route('hra.forms.create')}><FilePlus2 className="me-2 h-4 w-4" />{t('New form')}</Link></Button> : undefined} />}
                    footer={rows.total > 0 ? <Pagination data={rows} onPageChange={page => navigate({ page })} /> : undefined}
                >
                    {rows.data.map(row => (
                        <TableRow key={row.id} gridClass={GRID} onClick={() => router.visit(route('hra.forms.show', row.id))}>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <IconTile icon={FileText} tone={formStatusTone(row.status) === 'slate' ? 'slate' : formStatusTone(row.status)} />
                                <RowTitle title={<bdi dir="ltr">{row.number}</bdi>} subtitle={name(row.template_name_en, row.template_name_ar)} />
                            </div>
                            <RowTitle title={row.employee_name || '-'} subtitle={row.employee_no ?? undefined} />
                            <div><FormStatusPill status={row.status} /></div>
                            <div className="space-y-0.5 text-xs text-muted-foreground">
                                <p>{t('Created')}: <DateText value={row.created_at.slice(0, 10)} /></p>
                                {row.submitted_at && <p>{t('Submitted')}: <DateText value={row.submitted_at} /></p>}
                                {row.final_at && <p>{t('Finished')}: <DateText value={row.final_at} /></p>}
                            </div>
                            <RowActions>
                                <Button variant="ghost" size="icon" className="h-10 w-10 rounded-lg" title={t('View')} aria-label={t('View')} asChild>
                                    <Link href={route('hra.forms.show', row.id)}><Eye className="h-4 w-4" /></Link>
                                </Button>
                                {row.has_final_pdf && (
                                    <Button variant="ghost" size="icon" className="h-10 w-10 rounded-lg" title={t('Download PDF')} aria-label={t('Download PDF')} asChild>
                                        <a href={route('hra.forms.pdf', row.id)}><Download className="h-4 w-4" /></a>
                                    </Button>
                                )}
                            </RowActions>
                        </TableRow>
                    ))}
                </TableCard>
            </div>

            {permissions.download && <BulkDialog open={bulkOpen} onClose={() => setBulkOpen(false)} employees={options.employees} templates={options.templates} defaultEmployee={filters.employee_id} />}
        </AuthenticatedLayout>
    );
}

function BulkDialog({ open, onClose, employees, templates, defaultEmployee }: {
    open: boolean; onClose: () => void; employees: EmployeeOpt[]; templates: Props['options']['templates']; defaultEmployee: number | null;
}) {
    const { t } = useTranslation();
    const name = useLocalName();
    const [scope, setScope] = useState<'employee' | 'dates'>(employees.length ? 'employee' : 'dates');
    const [employeeId, setEmployeeId] = useState(defaultEmployee ? String(defaultEmployee) : '');
    const [dateFrom, setDateFrom] = useState('');
    const [dateTo, setDateTo] = useState('');
    const [template, setTemplate] = useState('');
    const [format, setFormat] = useState<'pdf' | 'zip'>('pdf');
    const [problem, setProblem] = useState<string | null>(null);

    const [busy, setBusy] = useState(false);
    const submit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (scope === 'employee' && !employeeId) { setProblem(t('Choose an employee.')); return; }
        if (scope === 'dates' && !dateFrom && !dateTo) { setProblem(t('Choose a date range.')); return; }
        setProblem(null);
        const body = new URLSearchParams({ format, _token: csrfToken() });
        if (template) body.set('template', template);
        if (scope === 'employee') body.set('employee_id', employeeId);
        if (scope === 'dates') { if (dateFrom) body.set('date_from', dateFrom); if (dateTo) body.set('date_to', dateTo); }
        setBusy(true);
        try {
            const res = await fetch(route('hra.forms.bulk'), { method: 'POST', body, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            if (!res.ok) {
                let message = t('The download failed. Please try again.');
                try { const json = await res.json(); message = json?.errors?.forms?.[0] ?? json?.message ?? message; } catch { /* keep the default */ }
                setProblem(message);
                return;
            }
            const blob = await res.blob();
            const disposition = res.headers.get('Content-Disposition') ?? '';
            const fileName = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(disposition)?.[1] ?? `forms.${format}`;
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url; a.download = decodeURIComponent(fileName);
            document.body.appendChild(a); a.click(); a.remove();
            window.setTimeout(() => URL.revokeObjectURL(url), 5000);
            onClose();
        } catch {
            setProblem(t('The download failed. Please try again.'));
        } finally {
            setBusy(false);
        }
    };

    return (
        <Dialog open={open} onOpenChange={o => !o && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>{t('Download forms')}</DialogTitle>
                        <DialogDescription>{t('Get several forms at once as one PDF or a ZIP of PDFs. Drafts are not included. At most 50 forms at a time.')}</DialogDescription>
                    </DialogHeader>

                    {employees.length > 0 && (
                        <div className="flex gap-1 rounded-xl border bg-slate-50/50 p-1 dark:bg-white/5" role="tablist" aria-label={t('Choose forms by')}>
                            {([['employee', t('By employee')], ['dates', t('By dates')]] as Array<['employee' | 'dates', string]>).map(([value, label]) => (
                                <button key={value} type="button" role="tab" aria-selected={scope === value} onClick={() => setScope(value)}
                                    className={`min-h-10 flex-1 rounded-lg px-3 text-sm font-medium ${scope === value ? 'bg-background shadow-sm ring-1 ring-slate-200 dark:ring-white/10' : 'text-muted-foreground'}`}>{label}</button>
                            ))}
                        </div>
                    )}

                    {scope === 'employee' ? (
                        <div className="space-y-1.5">
                            <Label required>{t('Employee')}</Label>
                            <select className={`${selectClass} h-11`} value={employeeId} onChange={e => setEmployeeId(e.target.value)}>
                                <option value="">{t('Select an employee')}</option>
                                {employees.map(e => <option key={e.id} value={e.id}>{personLabel(e)}</option>)}
                            </select>
                        </div>
                    ) : (
                        <div className="grid gap-3 sm:grid-cols-[repeat(2,minmax(0,1fr))]">
                            <div className="space-y-1.5"><Label>{t('From date')}</Label><Input type="date" dir="ltr" className="h-11 text-start" value={dateFrom} onChange={e => setDateFrom(e.target.value)} /></div>
                            <div className="space-y-1.5"><Label>{t('To date')}</Label><Input type="date" dir="ltr" className="h-11 text-start" value={dateTo} onChange={e => setDateTo(e.target.value)} /></div>
                        </div>
                    )}

                    <div className="space-y-1.5">
                        <Label>{t('Form')}</Label>
                        <select className={`${selectClass} h-11`} value={template} onChange={e => setTemplate(e.target.value)}>
                            <option value="">{t('Any form')}</option>
                            {templates.map(tpl => <option key={tpl.code} value={tpl.code}>{name(tpl.name_en, tpl.name_ar)}</option>)}
                        </select>
                    </div>

                    <div className="space-y-1.5">
                        <Label>{t('File type')}</Label>
                        <div role="radiogroup" aria-label={t('File type')} className="flex gap-2">
                            {([['pdf', t('One PDF')], ['zip', t('ZIP of PDFs')]] as Array<['pdf' | 'zip', string]>).map(([value, label]) => (
                                <button key={value} type="button" role="radio" aria-checked={format === value} onClick={() => setFormat(value)}
                                    className={`min-h-11 flex-1 rounded-lg border px-3 text-sm font-medium ${format === value ? 'border-primary bg-primary text-primary-foreground' : 'bg-background hover:bg-slate-50 dark:hover:bg-white/5'}`}>{label}</button>
                            ))}
                        </div>
                    </div>

                    {problem && <p role="alert" className="text-sm font-medium text-destructive">{problem}</p>}
                    <DialogFooter className="gap-2 sm:gap-2">
                        <Button type="button" variant="outline" onClick={onClose}>{t('Cancel')}</Button>
                        <Button type="submit" disabled={busy}><Download className="me-2 h-4 w-4" />{t('Download')}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
