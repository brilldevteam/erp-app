import type { ComponentType } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowRight, Banknote, CalendarDays, FileClock, FileText, LogOut, Search, UserPlus, Users, Wallet } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { EmptyList, IconTile } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { ReportMeta, useReportTitle } from '../../Components/report-kit';

interface Props {
    reports: ReportMeta[];
    permissions: { export: boolean };
    [key: string]: unknown;
}

type Tone = 'blue' | 'emerald' | 'amber' | 'rose' | 'slate';
const ICONS: Record<string, [ComponentType<{ className?: string }>, Tone]> = {
    headcount: [Users, 'blue'],
    joiners_leavers: [UserPlus, 'emerald'],
    leave_taken: [CalendarDays, 'blue'],
    loans: [Wallet, 'amber'],
    salary_cost: [Banknote, 'emerald'],
    document_renewals: [FileClock, 'amber'],
    exits: [LogOut, 'rose'],
    employee_lookup: [Search, 'slate'],
};

export default function Index() {
    const { t } = useTranslation();
    const { reports } = usePage<Props>().props;
    const title = useReportTitle();
    useFlashMessages();

    const descriptions: Record<string, string> = {
        headcount: t('Employees by status, establishment, department, nationality and grade.'),
        joiners_leavers: t('Who joined and who left in a period.'),
        leave_taken: t('Leave taken per employee and leave type in a period.'),
        loans: t('Loans, balances and instalments.'),
        salary_cost: t('Salary cost per establishment and department.'),
        document_renewals: t('Documents that expired or will expire, ready for renewal.'),
        exits: t('Exit cases and their status in a period.'),
        employee_lookup: t('Find one employee by number, name, QID or passport and see the full picture.'),
    };

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Reports') }]} pageTitle={t('Reports')}>
            <Head title={t('Reports')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <p className="text-sm text-muted-foreground">{t('Standard HR reports. Every report shows only the establishments you can access.')}</p>
                {reports.length === 0 ? (
                    <EmptyList icon={FileText} title={t('No reports available')} description={t('You do not have access to any report yet.')} />
                ) : (
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {reports.map(r => {
                            const [Icon, tone] = ICONS[r.key] ?? [FileText, 'slate' as Tone];
                            return (
                                <Link key={r.key} href={route('hra.reports.show', { report: r.key })}
                                    className="group flex items-start gap-3.5 rounded-2xl border bg-background p-4 shadow-sm transition-colors hover:border-primary/40 hover:bg-blue-50/30 dark:hover:bg-blue-950/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                                    <IconTile icon={Icon} tone={tone} />
                                    <div className="min-w-0 flex-1">
                                        <p className="font-semibold">{title(r)}</p>
                                        <p className="mt-1 text-sm text-muted-foreground">{descriptions[r.key] ?? ''}</p>
                                    </div>
                                    <ArrowRight className="mt-1 h-4 w-4 shrink-0 text-muted-foreground opacity-0 transition-opacity group-hover:opacity-100 rtl:rotate-180" />
                                </Link>
                            );
                        })}
                    </div>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
