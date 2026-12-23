import { Head, Link, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AlertTriangle, GitBranch, Pencil } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { EmptyList, IconTile, Metric, Pill, RowActions, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useLocalName } from '../../../Components/hra-kit';
import { Notice } from '../../../Components/leave-kit';
import { ApprovalNav } from '../../../Components/approval-kit';

export interface ChainRow {
    id: number;
    code: string;
    name_en: string;
    name_ar: string | null;
    description: string | null;
    is_active: boolean;
    is_placeholder: boolean;
    steps_count: number;
    placeholder_steps_count: number;
    open_requests: number;
}

interface Props {
    rows: ChainRow[];
    permissions: { manage: boolean };
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.6fr)_90px_minmax(0,1.2fr)_110px_100px_60px]';

export default function Index() {
    const { t } = useTranslation();
    const { rows } = usePage<Props>().props;
    const name = useLocalName();
    useFlashMessages();

    const unconfirmed = rows.filter(r => r.is_placeholder).length;
    const toggle = (row: ChainRow) => router.post(route('hra.approvals.chains.toggle', row.id), {}, { preserveScroll: true });

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Approval chains') }]}
            pageTitle={t('Approval chains')}
        >
            <Head title={t('Approval chains')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <ApprovalNav current="chains" manage />

                {unconfirmed > 0 && (
                    <Notice>
                        <p className="font-medium">{t('Approvers not confirmed')}</p>
                        <p>{t('These chains use placeholder approvers until HR confirms who approves each step. A step without an approver is sent to the company account.')}</p>
                    </Notice>
                )}

                <TableCard
                    gridClass={GRID}
                    headers={[{ label: t('Chain') }, { label: t('Steps'), right: true }, { label: t('Approvers') }, { label: t('Open requests'), right: true }, { label: t('Active') }, { label: '' }]}
                    isEmpty={!rows.length}
                    empty={<EmptyList icon={GitBranch} title={t('No approval chains found')} description={t('Chains are created when HR Advanced is set up for the company.')} />}
                >
                    {rows.map(row => (
                        <TableRow key={row.id} gridClass={GRID} onClick={() => router.visit(route('hra.approvals.chains.edit', row.id))}>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <IconTile icon={GitBranch} tone={row.is_placeholder ? 'amber' : 'blue'} />
                                <RowTitle title={name(row.name_en, row.name_ar)} subtitle={row.description ?? undefined} note={<bdi dir="ltr">{row.code}</bdi>} />
                            </div>
                            <Metric label={t('Steps')}><bdi>{row.steps_count}</bdi></Metric>
                            <div className="flex flex-wrap gap-1">
                                {row.is_placeholder
                                    ? <Pill tone="amber"><AlertTriangle className="h-3 w-3" />{t('Approvers not confirmed')}{row.placeholder_steps_count > 0 ? <> (<bdi>{row.placeholder_steps_count}</bdi>)</> : null}</Pill>
                                    : <Pill tone="emerald">{t('Approvers set')}</Pill>}
                            </div>
                            <Metric label={t('Open requests')}><bdi>{row.open_requests}</bdi></Metric>
                            <div className="flex items-center justify-between gap-2 xl:justify-start" onClick={e => e.stopPropagation()}>
                                <span className="text-sm text-slate-500 dark:text-slate-400 xl:hidden">{t('Active')}</span>
                                <Switch checked={row.is_active} onCheckedChange={() => toggle(row)} aria-label={`${t('Active')}: ${name(row.name_en, row.name_ar)}`} />
                            </div>
                            <RowActions>
                                <Button variant="ghost" size="icon" className="h-10 w-10 rounded-lg xl:h-8 xl:w-8" title={t('Edit')} aria-label={t('Edit')} asChild>
                                    <Link href={route('hra.approvals.chains.edit', row.id)}><Pencil className="h-4 w-4" /></Link>
                                </Button>
                            </RowActions>
                        </TableRow>
                    ))}
                </TableCard>
            </div>
        </AuthenticatedLayout>
    );
}
