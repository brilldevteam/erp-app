import { useEffect, useState } from 'react';
import { Head, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ChevronRight, LoaderCircle, Search, Wallet, X } from 'lucide-react';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { formatCurrency, getImagePath } from '@/utils/helpers';

interface Employee {
    id: number;
    employee_id: string;
    basic_salary?: number;
    user?: { id: number; name: string; avatar?: string };
    branch?: { branch_name: string };
    department?: { department_name: string };
    designation?: { designation_name: string };
}

interface SetSalaryIndexProps {
    employees: any;
    auth: any;
    [key: string]: any;
}

const views = [['', 'All employees'], ['set', 'Salary set'], ['not_set', 'Salary not set']];

export default function Index() {
    const { t } = useTranslation();
    const { employees, auth } = usePage<SetSalaryIndexProps>().props;
    const filters = Object.fromEntries(new URLSearchParams(window.location.search).entries()) as Record<string, string>;
    const [search, setSearch] = useState(filters.search || '');
    const [isSearching, setIsSearching] = useState(false);
    useFlashMessages();

    const canView = Boolean(auth.user?.permissions?.includes('view-set-salary'));
    const rows: Employee[] = employees?.data || [];
    const activeView = filters.salary || '';
    const navigate = (extra: Record<string, string | number>) => router.get(route('hrm.set-salary.index'), { ...filters, search: search.trim(), ...extra }, { preserveState: true, replace: true });
    const open = (employee: Employee) => { if (canView) router.get(route('hrm.set-salary.show', employee.id)); };

    useEffect(() => {
        const normalizedSearch = search.trim();
        if (normalizedSearch === (filters.search || '')) return;
        setIsSearching(true);
        const timeout = window.setTimeout(() => {
            router.get(route('hrm.set-salary.index'), { ...filters, search: normalizedSearch, page: 1 }, { preserveState: true, preserveScroll: true, replace: true, only: ['employees'], onFinish: () => setIsSearching(false) });
        }, normalizedSearch ? 300 : 0);
        return () => window.clearTimeout(timeout);
    }, [search]);

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Hrm'), url: route('hrm.index') }, { label: t('Payslip') }, { label: t('Set Salary') }]}
            pageTitle={t('Set Salary')}
        >
            <Head title={t('Set Salary')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <Card className="overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <CardContent className="p-0">
                        <div className="p-4 sm:p-5">
                            <form className="relative" role="search" onSubmit={event => { event.preventDefault(); navigate({ search: search.trim(), page: 1 }); }}>
                                <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                                <Input className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" value={search} onChange={event => setSearch(event.target.value)} autoComplete="off" placeholder={t('Search employees by name or employee ID')} />
                                {isSearching ? <LoaderCircle className="absolute right-3.5 top-3 h-4 w-4 animate-spin text-primary" /> : search && <button type="button" onClick={() => setSearch('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                            </form>
                        </div>
                        <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Salary views')}>
                            {views.map(([value, label]) => <button key={label} type="button" role="tab" aria-selected={activeView === value} onClick={() => navigate({ salary: value, page: 1 })} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(label)}</button>)}
                        </div>
                    </CardContent>
                </Card>

                <Card className="overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <div className="hidden grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_minmax(0,.8fr)_136px_124px_48px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 md:grid">
                        <span>{t('Employee')}</span><span>{t('Branch & department')}</span><span>{t('Designation')}</span><span className="text-right">{t('Basic salary')}</span><span>{t('Status')}</span><span />
                    </div>
                    <div className="divide-y">
                        {rows.map(employee => {
                            const name = employee.user?.name || employee.employee_id;
                            const hasPhoto = employee.user?.avatar && !String(employee.user.avatar).endsWith('avatar.png');
                            const isSet = Number(employee.basic_salary) > 0;
                            return <div key={employee.id} role="button" tabIndex={0} onClick={() => open(employee)} onKeyDown={event => { if (event.key === 'Enter' || event.key === ' ') open(employee); }} className={`group grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-primary md:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_minmax(0,.8fr)_136px_124px_48px] md:items-center md:px-6 md:py-4 ${canView ? 'cursor-pointer' : ''}`}>
                                <div className="flex min-w-0 items-center gap-3.5">
                                    {hasPhoto
                                        ? <img src={getImagePath(employee.user!.avatar!)} alt={name} className="h-11 w-11 shrink-0 rounded-xl border border-blue-100 dark:border-blue-800/60 object-cover" />
                                        : <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-sm font-semibold text-blue-700 dark:text-blue-300">{String(name).charAt(0).toUpperCase()}</span>}
                                    <div className="min-w-0"><p className="truncate font-semibold text-slate-900 dark:text-slate-100">{name}</p><p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{employee.employee_id}</p></div>
                                </div>
                                <div className="min-w-0 text-sm"><p className="truncate font-medium text-slate-700 dark:text-slate-300">{employee.branch?.branch_name || t('No branch')}</p><p className="mt-0.5 truncate text-xs text-slate-500 dark:text-slate-400">{employee.department?.department_name || t('No department')}</p></div>
                                <div className="min-w-0 text-sm"><span className="mr-2 text-slate-500 dark:text-slate-400 md:hidden">{t('Designation')}:</span><span className="text-slate-700 dark:text-slate-300">{employee.designation?.designation_name || '-'}</span></div>
                                <div className="flex justify-between text-sm md:block md:text-right"><span className="text-slate-500 dark:text-slate-400 md:hidden">{t('Basic salary')}</span><strong className={`font-semibold tabular-nums ${isSet ? 'text-slate-900 dark:text-slate-100' : 'text-slate-400'}`}>{isSet ? formatCurrency(employee.basic_salary!) : t('Not set')}</strong></div>
                                <div><span className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium ${isSet ? 'border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300' : 'border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300'}`}><span className={`h-1.5 w-1.5 rounded-full ${isSet ? 'bg-emerald-500' : 'bg-amber-500'}`} />{isSet ? t('Salary set') : t('Not set')}</span></div>
                                <div className="flex justify-end opacity-100 transition-opacity md:opacity-20 md:group-hover:opacity-100 md:group-focus-within:opacity-100" onClick={event => event.stopPropagation()}>
                                    {canView && <Button type="button" size="icon" variant="ghost" title={t('Open salary')} onClick={() => open(employee)}><ChevronRight className="h-4 w-4" /></Button>}
                                </div>
                            </div>;
                        })}
                        {!rows.length && <div className="p-14 text-center"><Wallet className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No employees found')}</p><p className="mt-1 text-sm text-muted-foreground">{t('Adjust your search or add employees in HRM first.')}</p></div>}
                    </div>
                    {(employees?.total ?? 0) > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-3"><Pagination data={employees} onPageChange={page => navigate({ page })} /></div>}
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
