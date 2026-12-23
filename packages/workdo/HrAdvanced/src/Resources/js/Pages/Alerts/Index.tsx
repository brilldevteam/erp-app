import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Bell, BellRing, CheckCheck, ClipboardList, ExternalLink, FileClock, Wallet } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { EmptyList, IconTile, Pill, RowActions, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { DocPill, useLocalName } from '../../Components/hra-kit';
import { DateText } from '../../Components/DateText';
import { PushDeviceCard } from '../../Components/push-device-card';

interface AlertRow {
    id: number;
    document_id: number;
    employee_id: number;
    employee_no: string | null;
    employee_name: string | null;
    type_name_en: string;
    type_name_ar: string | null;
    expiry_date: string | null;
    days_to_expiry: number | null;
    status: string;
    threshold_days: number;
    recipient_type: 'hr' | 'employee' | 'superior';
    sent_at: string;
    read_at: string | null;
}

interface WorkAlert {
    id: number;
    kind: 'clearance_overdue' | 'contract_end' | 'probation_end' | 'loan_arrears' | 'exit_clearance_due' | string;
    employee_id: number;
    employee_no: string | null;
    employee_name: string | null;
    recipient_type: 'hr' | 'employee' | 'superior' | 'department_head' | string;
    threshold_key: string;
    payload: Record<string, string | number | null | undefined>;
    route: string;
    route_params: Record<string, number | string | null>;
    sent_at: string;
    read_at: string | null;
}

interface Props {
    alerts: AlertRow[];
    unread: number;
    work_alerts?: WorkAlert[];
    work_unread?: number;
    unread_total?: number;
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_140px_150px_150px_64px]';
const WORK_GRID = 'xl:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)_minmax(0,1.5fr)_150px_96px]';

export default function Index() {
    const { t } = useTranslation();
    const { alerts, unread, work_alerts = [], work_unread = 0, unread_total } = usePage<Props>().props;
    const totalUnread = unread_total ?? unread + work_unread;
    const name = useLocalName();
    useFlashMessages();

    const read = (id?: number, type: 'document' | 'work' = 'document') => router.post(route('hra.alerts.read'), id ? { id, type } : {}, { preserveScroll: true });
    const recipient: Record<string, string> = { hr: t('HR'), employee: t('Employee'), superior: t('Direct superior'), department_head: t('Department head') };
    const kindLabel: Record<string, string> = {
        clearance_overdue: t('Clearance overdue'),
        exit_clearance_due: t('Clearance due'),
        contract_end: t('Contract ending'),
        probation_end: t('Probation ending'),
        loan_arrears: t('Loan arrears'),
    };
    const kindIcon: Record<string, typeof Bell> = { clearance_overdue: ClipboardList, exit_clearance_due: ClipboardList, contract_end: FileClock, probation_end: FileClock, loan_arrears: Wallet };
    const details = (a: WorkAlert) => {
        const p = a.payload ?? {};
        switch (a.kind) {
            case 'clearance_overdue':
            case 'exit_clearance_due':
                return (
                    <>
                        <p className={`text-sm ${!a.read_at ? 'font-semibold' : ''}`}>{[p.task_title, p.section].filter(Boolean).join(' · ') || '-'}</p>
                        {p.due_date && <p className="text-xs text-muted-foreground">{t('Due')} <DateText value={String(p.due_date)} /></p>}
                    </>
                );
            case 'contract_end':
                return <p className={`text-sm ${!a.read_at ? 'font-semibold' : ''}`}>{t('Contract ends on')} <DateText value={p.expiry_date ? String(p.expiry_date) : null} /></p>;
            case 'probation_end':
                return <p className={`text-sm ${!a.read_at ? 'font-semibold' : ''}`}>{t('Probation ends on')} <DateText value={p.probation_end_date ? String(p.probation_end_date) : null} /></p>;
            case 'loan_arrears':
                return (
                    <>
                        <p className={`text-sm ${!a.read_at ? 'font-semibold' : ''}`}>{t('Instalment :n unpaid').replace(':n', String(p.sequence ?? '-'))}</p>
                        <p className="text-xs text-muted-foreground">
                            <DateText value={p.due_month ? String(p.due_month) : null} />
                            {p.amount !== undefined && p.amount !== null && <> · <bdi dir="ltr" className="tabular-nums">{String(p.amount)}</bdi></>}
                        </p>
                    </>
                );
            default:
                return <p className="text-sm">-</p>;
        }
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('HR Alerts') }]}
            pageTitle={t('HR Alerts')}
            pageActions={totalUnread > 0 ? <Button size="sm" variant="outline" onClick={() => read()}><CheckCheck className="me-2 h-4 w-4" />{t('Mark all as read')}</Button> : undefined}
        >
            <Head title={t('HR Alerts')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <div className="flex flex-wrap items-center gap-3">
                    <p className="text-sm text-muted-foreground">{t('Warnings about documents that are about to expire or have expired. The latest 100 are shown.')}</p>
                    {totalUnread > 0 && <Pill tone="rose">{t(':n unread').replace(':n', String(totalUnread))}</Pill>}
                </div>
                <PushDeviceCard />
                <h2 className="text-sm font-semibold text-slate-700 dark:text-slate-300">{t('Document alerts')}</h2>
                <TableCard
                    gridClass={GRID}
                    headers={[{ label: t('Employee') }, { label: t('Document') }, { label: t('Expiry date') }, { label: t('Status') }, { label: t('Sent') }, { label: '' }]}
                    isEmpty={!alerts.length}
                    empty={<EmptyList icon={Bell} title={t('No alerts')} description={t('You will see a warning here when a document is close to expiry.')} />}
                >
                    {alerts.map(a => {
                        const isNew = !a.read_at;
                        return (
                            <TableRow key={a.id} gridClass={GRID}>
                                <div className="flex min-w-0 items-center gap-3.5">
                                    <IconTile icon={isNew ? BellRing : Bell} tone={isNew ? 'amber' : 'slate'} />
                                    <RowTitle title={a.employee_name || '-'} subtitle={[a.employee_no, recipient[a.recipient_type]].filter(Boolean).join(' · ')} />
                                    {isNew && <span className="h-2 w-2 shrink-0 rounded-full bg-rose-500" aria-label={t('Unread')} />}
                                </div>
                                <p className={`text-sm ${isNew ? 'font-semibold' : ''}`}>{name(a.type_name_en, a.type_name_ar)}</p>
                                <div className="text-sm">
                                    <p className="tabular-nums" dir="ltr">{a.expiry_date || '-'}</p>
                                    {a.days_to_expiry !== null && (
                                        <p className="text-xs text-muted-foreground">
                                            {a.days_to_expiry < 0 ? t(':n days ago').replace(':n', String(-a.days_to_expiry)) : t(':n days left').replace(':n', String(a.days_to_expiry))}
                                        </p>
                                    )}
                                </div>
                                <div><DocPill status={a.status} /></div>
                                <p className="text-sm tabular-nums text-muted-foreground" dir="ltr">{a.sent_at}</p>
                                <RowActions>
                                    {isNew && (
                                        <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Mark as read')} aria-label={t('Mark as read')} onClick={() => read(a.id)}>
                                            <CheckCheck className="h-4 w-4" />
                                        </Button>
                                    )}
                                </RowActions>
                            </TableRow>
                        );
                    })}
                </TableCard>

                <h2 className="pt-2 text-sm font-semibold text-slate-700 dark:text-slate-300">{t('Work alerts')}</h2>
                <p className="-mt-3 text-sm text-muted-foreground">{t('Overdue exit clearance, contracts about to end and loan instalments in arrears. The latest 100 are shown.')}</p>
                <TableCard
                    gridClass={WORK_GRID}
                    headers={[{ label: t('Employee') }, { label: t('Alert') }, { label: t('Details') }, { label: t('Sent') }, { label: '' }]}
                    isEmpty={!work_alerts.length}
                    empty={<EmptyList icon={Bell} title={t('No work alerts')} description={t('You will see a warning here when something needs your attention.')} />}
                >
                    {work_alerts.map(a => {
                        const isNew = !a.read_at;
                        const Icon = kindIcon[a.kind] ?? Bell;
                        return (
                            <TableRow key={`w${a.id}`} gridClass={WORK_GRID}>
                                <div className="flex min-w-0 items-center gap-3.5">
                                    <IconTile icon={Icon} tone={isNew ? 'amber' : 'slate'} />
                                    <RowTitle title={a.employee_name || '-'} subtitle={[a.employee_no, recipient[a.recipient_type]].filter(Boolean).join(' · ')} />
                                    {isNew && <span className="h-2 w-2 shrink-0 rounded-full bg-rose-500" aria-label={t('Unread')} />}
                                </div>
                                <p className={`text-sm ${isNew ? 'font-semibold' : ''}`}>{kindLabel[a.kind] ?? a.kind}</p>
                                <div className="min-w-0">{details(a)}</div>
                                <p className="text-sm tabular-nums text-muted-foreground" dir="ltr">{a.sent_at}</p>
                                <RowActions>
                                    <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Open')} aria-label={t('Open')} asChild>
                                        <Link href={route(a.route, a.route_params)}><ExternalLink className="h-4 w-4 rtl:-scale-x-100" /></Link>
                                    </Button>
                                    {isNew && (
                                        <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Mark as read')} aria-label={t('Mark as read')} onClick={() => read(a.id, 'work')}>
                                            <CheckCheck className="h-4 w-4" />
                                        </Button>
                                    )}
                                </RowActions>
                            </TableRow>
                        );
                    })}
                </TableCard>
            </div>
        </AuthenticatedLayout>
    );
}
