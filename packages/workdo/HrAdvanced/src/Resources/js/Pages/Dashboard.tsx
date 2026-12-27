import type { ComponentType, ReactNode } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import {
    AlertTriangle, ArrowRight, BarChart3, Bell, BookX, Briefcase, CalendarClock, ClipboardCheck, FileWarning, FolderX, Hourglass, LogOut, PlaneLanding,
    PlaneTakeoff, ShieldAlert, UserCheck, UserMinus, UserX, Users, Wallet,
} from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useLocalName } from '../Components/hra-kit';
import { Money } from '../Components/loan-kit';

type LinkSpec = { route: string; query?: Record<string, string | number | boolean | null> | unknown[] | null };

interface DocumentType {
    code: string; document_type_id: number; name_en: string; name_ar: string | null;
    expired: number; expiring_30: number; expiring_60: number; expiring_90: number;
}

interface DashboardProps {
    employees_total: number;
    by_status: Record<string, number>;
    documents: { expiring_30: number; expiring_60: number; expiring_90: number; expired: number };
    passports: { not_in_safe: number; never_recorded: number };
    missing_core_documents: number;
    headcount?: { total: number; working: number; on_leave: number; under_cancellation: number; absconded: number; cancelled: number; transferred: number; no_profile: number } | null;
    document_types?: DocumentType[] | null;
    leave_monitor?: { away_now: number; due_back_14_days: number; overdue_to_return: number } | null;
    pending_approvals?: {
        total: number; oldest_days: number | null; mine: number;
        by_form: Array<{ template_code: string; name_en: string; name_ar: string | null; count: number }>;
        by_approver: Array<{ user_id: number; user_name: string; count: number }>;
    } | null;
    open_exits?: { open: number; clearance_overdue: number } | null;
    loans?: { open_count: number; balance_outstanding: number | string; instalments_due_this_month: number; masked: boolean } | null;
    passport_custody?: { with_hr: number; with_employee: number; out_of_country: number; with_others: number; never_recorded: number } | null;
    alerts_unread?: number;
    links?: Record<string, LinkSpec> | null;
    report_access?: { view: boolean; export: boolean } | null;
    [key: string]: unknown;
}

type Tone = 'blue' | 'emerald' | 'amber' | 'rose' | 'slate';
type Icon = ComponentType<{ className?: string }>;

const tones: Record<Tone, string> = {
    blue: 'bg-blue-50 dark:bg-blue-950/40 text-blue-600 dark:text-blue-300',
    emerald: 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-300',
    amber: 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300',
    rose: 'bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-300',
    slate: 'bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300',
};

const chipTones: Record<Tone, string> = {
    blue: 'border-blue-200 bg-blue-50 text-blue-800 dark:border-blue-800/60 dark:bg-blue-950/40 dark:text-blue-200',
    emerald: 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800/60 dark:bg-emerald-950/40 dark:text-emerald-200',
    amber: 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-800/60 dark:bg-amber-950/40 dark:text-amber-200',
    rose: 'border-rose-200 bg-rose-50 text-rose-800 dark:border-rose-800/60 dark:bg-rose-950/40 dark:text-rose-200',
    slate: 'border-slate-200 bg-slate-50 text-slate-700 dark:border-white/10 dark:bg-white/5 dark:text-slate-300',
};

const focusRing = 'focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary';
const cardBase = 'rounded-2xl border bg-background p-4 shadow-sm shadow-slate-200/30';
const cardLink = `group transition-colors hover:border-primary/40 hover:bg-blue-50/30 dark:hover:bg-blue-950/40 ${focusRing}`;

/** Value shown in a tile: numbers grouped, masked text ("****") as given. */
function Value({ value }: { value: number | string | null | undefined }) {
    if (value === null || value === undefined) return <>-</>;
    if (typeof value === 'number') return <>{value.toLocaleString()}</>;
    return <bdi dir="ltr">{value}</bdi>;
}

/** A tile. Becomes a link when `href` is given. */
function StatCard({ label, value, icon: IconCmp, tone, href, hint }: { label: string; value: ReactNode; icon: Icon; tone: Tone; href?: string; hint?: string }) {
    const body = (
        <div className="flex items-center gap-3">
            <span className={`shrink-0 rounded-xl p-2.5 ${tones[tone]}`}><IconCmp className="h-5 w-5" /></span>
            <div className="min-w-0 flex-1">
                <p className="text-xs font-medium text-muted-foreground">{label}</p>
                <p className="mt-0.5 truncate text-xl font-semibold tabular-nums">{value}</p>
                {hint && <p className="truncate text-xs text-muted-foreground">{hint}</p>}
            </div>
            {href && <ArrowRight className="h-4 w-4 shrink-0 text-muted-foreground opacity-0 transition-opacity group-hover:opacity-100 group-focus-visible:opacity-100 rtl:rotate-180" />}
        </div>
    );
    return href
        ? <Link href={href} className={`${cardBase} ${cardLink}`}>{body}</Link>
        : <div className={cardBase}>{body}</div>;
}

function Section({ title, children, cols = 'grid-cols-1 min-[480px]:grid-cols-2 sm:grid-cols-3 xl:grid-cols-4' }: { title: string; children: ReactNode; cols?: string }) {
    return (
        <section className="space-y-3" aria-label={title}>
            <h2 className="text-sm font-semibold text-slate-700 dark:text-slate-300">{title}</h2>
            <div className={`grid gap-3 ${cols}`}>{children}</div>
        </section>
    );
}

/** A small count pill that links to a filtered page (used for the document expiry buckets). */
function Chip({ label, value, tone, href }: { label: string; value: number; tone: Tone; href?: string }) {
    const cls = `flex flex-col items-center rounded-xl border px-2 py-1.5 text-center ${chipTones[tone]}`;
    const body = (
        <>
            <span className="text-base font-semibold tabular-nums">{value.toLocaleString()}</span>
            <span className="text-[11px] leading-tight">{label}</span>
        </>
    );
    return href ? <Link href={href} className={`${cls} transition-opacity hover:opacity-80 ${focusRing}`}>{body}</Link> : <div className={cls}>{body}</div>;
}

/** A list row (count + label) that links when `href` is given. */
function CountRow({ label, count, href }: { label: string; count: number; href?: string }) {
    const body = (
        <>
            <span className="min-w-0 flex-1 truncate text-sm">{label}</span>
            <span className="shrink-0 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold tabular-nums dark:bg-white/10">{count.toLocaleString()}</span>
        </>
    );
    const cls = 'flex items-center gap-3 px-3 py-2.5';
    return (
        <li>
            {href ? <Link href={href} className={`${cls} transition-colors hover:bg-slate-50 dark:hover:bg-white/5 ${focusRing}`}>{body}</Link> : <div className={cls}>{body}</div>}
        </li>
    );
}

function ListCard({ title, empty, children }: { title: string; empty: string; children: ReactNode[] }) {
    return (
        <div className={`${cardBase} p-0`}>
            <h3 className="border-b px-3 py-2.5 text-xs font-semibold text-muted-foreground">{title}</h3>
            {children.length ? <ul className="divide-y">{children}</ul> : <p className="px-3 py-4 text-sm text-muted-foreground">{empty}</p>}
        </div>
    );
}

export default function Dashboard() {
    const { t } = useTranslation();
    const props = usePage<DashboardProps>().props;
    const { employees_total, by_status, documents, passports, missing_core_documents, headcount, document_types, leave_monitor, pending_approvals, open_exits, loans, passport_custody, alerts_unread, report_access } = props;
    const links = props.links ?? {};
    const name = useLocalName();
    useFlashMessages();

    /** URL for the first tile path that has an entry in the `links` map. Undefined (not clickable) when none does. */
    const to = (...paths: string[]): string | undefined => {
        for (const path of paths) {
            const spec = links[path];
            if (spec?.route) {
                const query = spec.query && !Array.isArray(spec.query) ? spec.query : {};
                return route(spec.route, query);
            }
        }
        return undefined;
    };
    /** Legacy tiles keep their own route as a fallback when the links map has no entry. */
    const orRoute = (url: string | undefined, routeName: string, query: Record<string, string> = {}) => url ?? route(routeName, query);

    const hc = headcount ?? null;
    const statusCount = (key: 'working' | 'on_leave' | 'under_cancellation' | 'absconded' | 'cancelled' | 'transferred'): number => (hc ? hc[key] : by_status?.[key] ?? 0);
    const unread = alerts_unread ?? 0;
    const mine = pending_approvals?.mine ?? 0;
    const approvalsUrl = to('pending_approvals.total', 'pending_approvals');
    const docChipLabels: Array<[keyof Omit<DocumentType, 'code' | 'document_type_id' | 'name_en' | 'name_ar'>, string, Tone]> = [
        ['expired', t('Expired'), 'rose'], ['expiring_30', t('0-30 days'), 'amber'], ['expiring_60', t('31-60 days'), 'amber'], ['expiring_90', t('61-90 days'), 'blue'],
    ];

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('HR Advanced') }, { label: t('HR Dashboard') }]} pageTitle={t('HR Dashboard')}>
            <Head title={t('HR Dashboard')} />
            <div className="mx-auto max-w-[1600px] space-y-6 pb-8">
                <nav aria-label={t('Quick links')} className="flex flex-wrap gap-2">
                    {report_access?.view && (
                        <Button asChild><Link href={route('hra.reports.index')}><BarChart3 className="me-2 h-4 w-4" />{t('Reports')}</Link></Button>
                    )}
                    <Button asChild variant="outline">
                        <Link href={to('alerts_unread') ?? route('hra.alerts.index')}>
                            <Bell className="me-2 h-4 w-4" />{t('HR Alerts')}
                            {unread > 0 && <span className="ms-2 rounded-full bg-rose-600 px-2 py-0.5 text-xs font-semibold tabular-nums text-white dark:bg-rose-500">{unread.toLocaleString()}</span>}
                        </Link>
                    </Button>
                    {to('approvals_mine') && (
                        <Button asChild variant="outline">
                            <Link href={to('approvals_mine') as string}>
                                <ClipboardCheck className="me-2 h-4 w-4" />{t('Waiting for my approval')}
                                {mine > 0 && <span className="ms-2 rounded-full bg-amber-500 px-2 py-0.5 text-xs font-semibold tabular-nums text-white dark:bg-amber-600">{mine.toLocaleString()}</span>}
                            </Link>
                        </Button>
                    )}
                </nav>

                <Section title={t('Employees')}>
                    <StatCard label={t('All employees')} value={<Value value={hc ? hc.total : employees_total ?? 0} />} icon={Users} tone="blue" href={orRoute(to('headcount.total', 'employees_total'), 'hra.employees.index')} />
                    <StatCard label={t('Working')} value={<Value value={statusCount('working')} />} icon={UserCheck} tone="emerald" href={orRoute(to('headcount.working', 'by_status.working'), 'hra.employees.index', { status: 'working' })} />
                    <StatCard label={t('On leave')} value={<Value value={statusCount('on_leave')} />} icon={PlaneTakeoff} tone="blue" href={orRoute(to('headcount.on_leave', 'by_status.on_leave'), 'hra.employees.index', { status: 'on_leave' })} />
                    <StatCard label={t('Under cancellation')} value={<Value value={statusCount('under_cancellation')} />} icon={UserMinus} tone="amber" href={orRoute(to('headcount.under_cancellation', 'by_status.under_cancellation'), 'hra.employees.index', { status: 'under_cancellation' })} />
                    <StatCard label={t('Absconded')} value={<Value value={statusCount('absconded')} />} icon={UserX} tone="rose" href={orRoute(to('headcount.absconded', 'by_status.absconded'), 'hra.employees.index', { status: 'absconded' })} />
                    <StatCard label={t('Cancelled')} value={<Value value={statusCount('cancelled')} />} icon={UserX} tone="slate" href={orRoute(to('headcount.cancelled', 'by_status.cancelled'), 'hra.employees.index', { status: 'cancelled' })} />
                    <StatCard label={t('Transferred')} value={<Value value={statusCount('transferred')} />} icon={Briefcase} tone="slate" href={orRoute(to('headcount.transferred', 'by_status.transferred'), 'hra.employees.index', { status: 'transferred' })} />
                    <StatCard label={t('Without a profile')} value={<Value value={hc ? hc.no_profile : by_status?.none ?? 0} />} icon={FileWarning} tone="amber" href={orRoute(to('headcount.no_profile', 'by_status.none'), 'hra.employees.index')} />
                </Section>

                <Section title={t('Documents')}>
                    <StatCard label={t('Expired')} value={<Value value={documents?.expired ?? 0} />} icon={ShieldAlert} tone="rose" href={orRoute(to('documents.expired'), 'hra.documents.index', { status: 'expired' })} />
                    <StatCard label={t('Expires in 30 days')} value={<Value value={documents?.expiring_30 ?? 0} />} icon={AlertTriangle} tone="amber" href={orRoute(to('documents.expiring_30'), 'hra.documents.index', { status: 'expiring_30' })} />
                    <StatCard label={t('Expires in 60 days')} value={<Value value={documents?.expiring_60 ?? 0} />} icon={CalendarClock} tone="amber" href={orRoute(to('documents.expiring_60'), 'hra.documents.index', { status: 'expiring_60' })} />
                    <StatCard label={t('Expires in 90 days')} value={<Value value={documents?.expiring_90 ?? 0} />} icon={CalendarClock} tone="blue" href={orRoute(to('documents.expiring_90'), 'hra.documents.index', { status: 'expiring_90' })} />
                    <StatCard label={t('Missing core documents')} value={<Value value={missing_core_documents ?? 0} />} icon={FolderX} tone="rose" href={orRoute(to('missing_core_documents'), 'hra.documents.missing')} />
                </Section>

                {document_types && document_types.length > 0 && (
                    <Section title={t('Expiry by document type')} cols="grid-cols-1 md:grid-cols-2 xl:grid-cols-3">
                        {document_types.map(d => (
                            <div key={d.code} className={cardBase}>
                                <p className="mb-2.5 text-sm font-semibold">{name(d.name_en, d.name_ar)}</p>
                                <div className="grid grid-cols-4 gap-2">
                                    {docChipLabels.map(([key, label, tone]) => (
                                        <Chip key={key} label={label} value={d[key]} tone={tone} href={to(`document_types.${d.code}.${key}`)} />
                                    ))}
                                </div>
                            </div>
                        ))}
                    </Section>
                )}

                {leave_monitor && (
                    <Section title={t('Leave monitor')}>
                        <StatCard label={t('Away now')} value={<Value value={leave_monitor.away_now} />} icon={PlaneTakeoff} tone="blue" href={to('leave_monitor.away_now')} />
                        <StatCard label={t('Due back in 14 days')} value={<Value value={leave_monitor.due_back_14_days} />} icon={PlaneLanding} tone="amber" href={to('leave_monitor.due_back_14_days')} />
                        <StatCard label={t('Overdue to return')} value={<Value value={leave_monitor.overdue_to_return} />} icon={AlertTriangle} tone="rose" href={to('leave_monitor.overdue_to_return')} />
                    </Section>
                )}

                {pending_approvals && (
                    <section className="space-y-3" aria-label={t('Pending approvals')}>
                        <h2 className="text-sm font-semibold text-slate-700 dark:text-slate-300">{t('Pending approvals')}</h2>
                        <div className="grid grid-cols-1 gap-3 min-[480px]:grid-cols-2 sm:grid-cols-3 xl:grid-cols-4">
                            <StatCard label={t('Waiting for approval')} value={<Value value={pending_approvals.total} />} icon={ClipboardCheck} tone="amber" href={approvalsUrl} />
                            <StatCard label={t('Waiting for me')} value={<Value value={pending_approvals.mine} />} icon={UserCheck} tone="blue" href={to('approvals_mine')} />
                            <StatCard label={t('Oldest request')} value={pending_approvals.oldest_days === null ? '-' : t(':n days').replace(':n', String(pending_approvals.oldest_days))} icon={Hourglass} tone={(pending_approvals.oldest_days ?? 0) > 7 ? 'rose' : 'slate'} href={approvalsUrl} />
                        </div>
                        <div className="grid gap-3 md:grid-cols-2">
                            <ListCard title={t('By form')} empty={t('Nothing is waiting.')}>
                                {pending_approvals.by_form.map(f => (
                                    <CountRow key={f.template_code} label={name(f.name_en, f.name_ar)} count={f.count} href={to(`pending_approvals.by_form.${f.template_code}`, 'pending_approvals.by_form', 'pending_approvals.total', 'pending_approvals')} />
                                ))}
                            </ListCard>
                            <ListCard title={t('By approver')} empty={t('Nothing is waiting.')}>
                                {pending_approvals.by_approver.map(a => (
                                    <CountRow key={a.user_id} label={a.user_name} count={a.count} href={to(`pending_approvals.by_approver.${a.user_id}`, 'pending_approvals.by_approver', 'pending_approvals.total', 'pending_approvals')} />
                                ))}
                            </ListCard>
                        </div>
                    </section>
                )}

                {open_exits && (
                    <Section title={t('Exits')}>
                        <StatCard label={t('Open exit cases')} value={<Value value={open_exits.open} />} icon={LogOut} tone="blue" href={to('open_exits.open')} />
                        <StatCard label={t('Clearance overdue')} value={<Value value={open_exits.clearance_overdue} />} icon={AlertTriangle} tone="rose" href={to('open_exits.clearance_overdue')} />
                    </Section>
                )}

                {loans && (
                    <Section title={t('Loans')}>
                        <StatCard label={t('Open loans')} value={<Value value={loans.open_count} />} icon={Wallet} tone="blue" href={to('loans.open_count', 'loans')} />
                        <StatCard label={t('Outstanding balance')} value={typeof loans.balance_outstanding === 'number' ? <Money value={loans.balance_outstanding} /> : <Value value={loans.balance_outstanding} />} icon={Wallet} tone="amber" href={to('loans.balance_outstanding', 'loans.open_count', 'loans')} />
                        <StatCard label={t('Instalments due this month')} value={<Value value={loans.instalments_due_this_month} />} icon={CalendarClock} tone="amber" href={to('loans.instalments_due_this_month', 'loans.open_count', 'loans')} />
                    </Section>
                )}

                <Section title={t('Passport custody')}>
                    <StatCard label={t('Passports not in the HR safe')} value={<Value value={passports?.not_in_safe ?? 0} />} icon={BookX} tone="amber" href={orRoute(to('passports.not_in_safe'), 'hra.passport.index', { holder: 'not_in_safe' })} />
                    <StatCard label={t('Passports never recorded')} value={<Value value={passports?.never_recorded ?? 0} />} icon={FileWarning} tone="slate" href={orRoute(to('passports.never_recorded', 'passport_custody.never_recorded'), 'hra.passport.index', { holder: 'unknown' })} />
                    {passport_custody && (
                        <>
                            <StatCard label={t('With HR')} value={<Value value={passport_custody.with_hr} />} icon={BookX} tone="emerald" href={to('passport_custody.with_hr')} />
                            <StatCard label={t('With the employee')} value={<Value value={passport_custody.with_employee} />} icon={UserCheck} tone="amber" href={to('passport_custody.with_employee')} />
                            <StatCard label={t('Out of the country')} value={<Value value={passport_custody.out_of_country} />} icon={PlaneTakeoff} tone="blue" href={to('passport_custody.out_of_country')} />
                            <StatCard label={t('With others')} value={<Value value={passport_custody.with_others} />} icon={Briefcase} tone="slate" href={to('passport_custody.with_others')} />
                        </>
                    )}
                </Section>
            </div>
        </AuthenticatedLayout>
    );
}
