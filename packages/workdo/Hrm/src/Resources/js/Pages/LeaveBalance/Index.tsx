import { useMemo, useState } from 'react';
import { Head, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { CalendarCheck, CalendarDays, CalendarMinus, Search, Users, X } from 'lucide-react';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import SummaryCards from '../../Components/SummaryCards';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { getImagePath } from '@/utils/helpers';

interface LeaveBalanceData {
    employee_id: number;
    employee_name: string;
    user?: { name: string; avatar?: string };
    leave_types: { leave_type_name: string; leave_type_color: string; total_days: number; used_days: number; available_days: number }[];
}

interface LeaveBalanceIndexProps {
    leaveBalances: LeaveBalanceData[];
    [key: string]: unknown;
}

type View = 'all' | 'taken' | 'none';
const views: Array<[View, string]> = [['all', 'All employees'], ['taken', 'Leave taken'], ['none', 'No leave taken']];
const safeColor = (value?: string) => /^#[0-9a-f]{6}$/i.test(String(value || '')) ? String(value) : '#64748b';
const totals = (employee: LeaveBalanceData) => employee.leave_types.reduce((sum, type) => ({
    total: sum.total + Number(type.total_days || 0),
    used: sum.used + Number(type.used_days || 0),
    available: sum.available + Number(type.available_days || 0),
}), { total: 0, used: 0, available: 0 });

export default function Index() {
    const { t } = useTranslation();
    const { leaveBalances = [] } = usePage<LeaveBalanceIndexProps>().props;
    const [query, setQuery] = useState('');
    const [activeView, setActiveView] = useState<View>('all');
    useFlashMessages();

    const filtered = useMemo(() => {
        const needle = query.trim().toLowerCase();
        return leaveBalances.filter(employee => {
            const used = totals(employee).used;
            const matchesView = activeView === 'all' || (activeView === 'taken' ? used > 0 : used === 0);
            return matchesView && (!needle || (employee.employee_name || '').toLowerCase().includes(needle));
        });
    }, [leaveBalances, query, activeView]);

    const leaveTypeCount = leaveBalances[0]?.leave_types.length || 0;
    const usedThisYear = leaveBalances.reduce((sum, employee) => sum + totals(employee).used, 0);
    const daysLeft = leaveBalances.reduce((sum, employee) => sum + totals(employee).available, 0);

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Hrm'), url: route('hrm.index') }, { label: t('Leave Management') }, { label: t('Leave Balance') }]}
            pageTitle={t('Leave Balance')}
        >
            <Head title={t('Leave Balance')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <SummaryCards label={t('Leave balance summary')} cards={[
                    { label: t('Employees'), value: leaveBalances.length, icon: Users, tone: 'blue', show: leaveBalances.length > 0 },
                    { label: t('Leave types'), value: leaveTypeCount, icon: CalendarDays, tone: 'violet', show: leaveBalances.length > 0 && leaveTypeCount > 0 },
                    { label: t('Days used this year'), value: usedThisYear, icon: CalendarMinus, tone: 'amber', show: usedThisYear > 0 },
                    { label: t('Days left'), value: daysLeft, icon: CalendarCheck, tone: 'emerald', show: leaveTypeCount > 0 && leaveBalances.length > 0 },
                ]} />

                <Card className="overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <CardContent className="p-0">
                        <div className="p-4 sm:p-5">
                            <div className="relative" role="search">
                                <Search className="absolute left-3.5 top-3 h-4 w-4 text-muted-foreground" />
                                <Input className="h-10 border-slate-200 dark:border-white/10 bg-slate-50/70 dark:bg-white/5 pl-10 pr-10 focus-visible:bg-background" value={query} onChange={event => setQuery(event.target.value)} autoComplete="off" placeholder={t('Search employees by name')} />
                                {query && <button type="button" onClick={() => setQuery('')} className="absolute right-3 top-2.5 rounded-md p-1 text-muted-foreground hover:bg-slate-200 dark:hover:bg-white/10 hover:text-foreground" aria-label={t('Clear search')}><X className="h-4 w-4" /></button>}
                            </div>
                        </div>
                        <div className="flex gap-1 overflow-x-auto border-t bg-slate-50/50 dark:bg-white/5 px-4 py-2 sm:px-5" role="tablist" aria-label={t('Leave balance views')}>
                            {views.map(([value, label]) => <button key={value} type="button" role="tab" aria-selected={activeView === value} onClick={() => setActiveView(value)} className={`whitespace-nowrap rounded-lg px-3.5 py-2 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary ${activeView === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}>{t(label)}</button>)}
                        </div>
                    </CardContent>
                </Card>

                <Card className="overflow-hidden rounded-2xl border shadow-sm shadow-slate-200/40">
                    <div className="hidden grid-cols-[minmax(240px,.8fr)_minmax(0,2.4fr)_120px] gap-4 border-b bg-slate-50/70 dark:bg-white/5 px-6 py-3.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 lg:grid">
                        <span>{t('Employee')}</span><span>{t('Leave this year (used of allowed)')}</span><span className="text-right">{t('Days left')}</span>
                    </div>
                    <div className="divide-y">
                        {filtered.map(employee => {
                            const sum = totals(employee);
                            const avatar = employee.user?.avatar;
                            const hasPhoto = avatar && !String(avatar).endsWith('avatar.png');
                            return <div key={employee.employee_id} className="grid gap-4 bg-background p-5 transition-colors hover:bg-blue-50/30 dark:hover:bg-blue-950/40 lg:grid-cols-[minmax(240px,.8fr)_minmax(0,2.4fr)_120px] lg:items-center lg:px-6 lg:py-4">
                                <div className="flex min-w-0 items-center gap-3.5">
                                    {hasPhoto
                                        ? <img src={getImagePath(avatar!)} alt={employee.employee_name} className="h-11 w-11 shrink-0 rounded-xl border border-blue-100 dark:border-blue-800/60 object-cover" />
                                        : <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-blue-100 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 text-sm font-semibold text-blue-700 dark:text-blue-300">{(employee.employee_name || '?').charAt(0).toUpperCase()}</span>}
                                    <div className="min-w-0"><p className="truncate font-semibold text-slate-900 dark:text-slate-100">{employee.employee_name}</p><p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{sum.used} {t('of')} {sum.total} {t('days used')}</p></div>
                                </div>
                                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                    {employee.leave_types.map((type, index) => {
                                        const total = Number(type.total_days || 0);
                                        const used = Number(type.used_days || 0);
                                        const over = used > total;
                                        const color = safeColor(type.leave_type_color);
                                        return <div key={index} className="min-w-0 rounded-xl border border-slate-200/80 dark:border-white/10 bg-slate-50/50 dark:bg-white/5 px-3 py-2.5">
                                            <div className="flex items-center justify-between gap-2 text-xs"><span className="flex min-w-0 items-center gap-1.5 font-medium text-slate-700 dark:text-slate-300"><span className="h-2 w-2 shrink-0 rounded-full" style={{ backgroundColor: color }} /><span className="truncate">{type.leave_type_name}</span></span><span className={`shrink-0 tabular-nums ${over ? 'font-semibold text-rose-600 dark:text-rose-300' : 'text-slate-500 dark:text-slate-400'}`}>{used} / {total}</span></div>
                                            <div className="mt-2 h-1.5 rounded-full bg-slate-200/70 dark:bg-white/10"><div className="h-1.5 rounded-full" style={{ width: `${total ? Math.min(100, used / total * 100) : 0}%`, backgroundColor: over ? '#e11d48' : color }} /></div>
                                        </div>;
                                    })}
                                    {!employee.leave_types.length && <p className="text-sm text-muted-foreground">{t('No leave types set up')}</p>}
                                </div>
                                <div className="flex justify-between text-sm lg:block lg:text-right"><span className="text-slate-500 dark:text-slate-400 lg:hidden">{t('Days left')}</span><strong className={`text-lg font-semibold tabular-nums ${sum.available < 0 ? 'text-rose-600 dark:text-rose-300' : 'text-emerald-700 dark:text-emerald-300'}`}>{sum.available}</strong></div>
                            </div>;
                        })}
                        {!filtered.length && <div className="p-14 text-center"><Users className="mx-auto mb-3 h-10 w-10 text-muted-foreground" /><p className="font-medium">{t('No employees found')}</p><p className="mt-1 text-sm text-muted-foreground">{leaveBalances.length ? t('Adjust your search or choose another tab.') : t('Add employees in HRM to see their leave balance.')}</p></div>}
                    </div>
                    {filtered.length > 0 && <div className="border-t bg-slate-50/30 dark:bg-white/5 px-6 py-3 text-sm text-muted-foreground">{t('Showing')} {filtered.length} {t('of')} {leaveBalances.length} {t('employees')} · {t('Balances count approved leave starting this year')}</div>}
                </Card>
            </div>
        </AuthenticatedLayout>
    );
}
