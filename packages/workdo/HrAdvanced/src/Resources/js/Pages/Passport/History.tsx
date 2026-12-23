import { useState } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowLeft, ArrowRight, BookUser, ClipboardPlus, History as HistoryIcon } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Dialog } from '@/components/ui/dialog';
import { EmptyList, IconTile, Pill, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useHolderLabels } from '../../Components/hra-kit';
import DateText from '../../Components/DateText';
import PassportMovementForm, { PassportDocOpt } from '../../Components/PassportMovementForm';

interface Movement {
    id: number;
    employee_id: number;
    document_id: number | null;
    action: 'out' | 'in';
    holder: string;
    moved_at: string;
    handled_by: number | null;
    handled_by_name: string | null;
    reason: string | null;
    notes: string | null;
}

interface Props {
    employee: { id: number; employee_no: string | null; name: string | null };
    current: Movement | null;
    movements: Movement[];
    passport_documents: PassportDocOpt[];
    options: { holders: string[] };
    permissions: { record: boolean };
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[150px_150px_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1.4fr)]';

export default function History() {
    const { t, i18n } = useTranslation();
    const { employee, current, movements, passport_documents, options, permissions } = usePage<Props>().props;
    const labels = useHolderLabels();
    const [recording, setRecording] = useState(false);
    const rtl = Boolean(i18n.language && i18n.language.startsWith('ar'));
    const Back = rtl ? ArrowRight : ArrowLeft;
    useFlashMessages();

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Passport Custody'), url: route('hra.passport.index') }, { label: employee.name ?? '' }]}
            pageTitle={t('Passport history')}
            pageActions={
                <div className="flex flex-wrap gap-2">
                    <Button size="sm" variant="outline" asChild><Link href={route('hra.passport.index')}><Back className="me-2 h-4 w-4" />{t('Back to passport custody')}</Link></Button>
                    {permissions.record && <Button size="sm" onClick={() => setRecording(true)}><ClipboardPlus className="me-2 h-4 w-4" />{t('Record movement')}</Button>}
                </div>
            }
        >
            <Head title={t('Passport history')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <div className="flex flex-wrap items-center gap-4 rounded-2xl border bg-background p-5 shadow-sm shadow-slate-200/30">
                    <IconTile icon={BookUser} tone={current?.holder === 'hr_safe' ? 'emerald' : current ? 'amber' : 'slate'} />
                    <RowTitle title={employee.name || '-'} subtitle={employee.employee_no ?? undefined} />
                    <div className="ms-auto flex flex-wrap items-center gap-3 text-sm">
                        <span className="text-muted-foreground">{t('Held by')}</span>
                        <Pill tone={current?.holder === 'hr_safe' ? 'emerald' : current ? 'amber' : 'slate'}>{current ? (labels[current.holder] ?? current.holder) : labels.unknown}</Pill>
                        {current && <span className="tabular-nums text-muted-foreground"><DateText value={current.moved_at} /></span>}
                    </div>
                </div>

                {passport_documents.length > 0 && (
                    <div className="rounded-2xl border bg-background p-5 shadow-sm shadow-slate-200/30">
                        <p className="mb-2 text-sm font-semibold">{t('Passports on file')}</p>
                        <ul className="space-y-1 text-sm">
                            {passport_documents.map(d => (
                                <li key={d.id} className="flex flex-wrap items-center gap-2">
                                    <bdi className="tabular-nums">{d.number ?? '-'}</bdi>
                                    <span className="text-muted-foreground">{t('Expiry date')}: <DateText value={d.expiry_date} /></span>
                                    {!d.is_current && <Pill tone="slate">{t('Old version')}</Pill>}
                                </li>
                            ))}
                        </ul>
                    </div>
                )}

                <TableCard
                    gridClass={GRID}
                    title={<p className="font-semibold">{t('Movements')}</p>}
                    headers={[{ label: t('Date and time') }, { label: t('Movement') }, { label: t('Held by') }, { label: t('Handled by') }, { label: t('Reason') }]}
                    isEmpty={!movements.length}
                    empty={<EmptyList icon={HistoryIcon} title={t('No movements recorded')} description={t('Record the first time this passport leaves or enters the HR safe.')} />}
                >
                    {movements.map(m => (
                        <TableRow key={m.id} gridClass={GRID}>
                            <p className="text-sm tabular-nums" dir="ltr">{m.moved_at}</p>
                            <div><Pill tone={m.action === 'in' ? 'emerald' : 'amber'}>{m.action === 'in' ? t('Returned') : t('Taken out')}</Pill></div>
                            <p className="text-sm">{labels[m.holder] ?? m.holder}</p>
                            <p className="text-sm">{m.handled_by_name || <span className="text-slate-400">-</span>}</p>
                            <div className="min-w-0 text-sm">
                                <p className="truncate">{m.reason || <span className="text-slate-400">-</span>}</p>
                                {m.notes && <p className="truncate text-xs text-muted-foreground">{m.notes}</p>}
                            </div>
                        </TableRow>
                    ))}
                </TableCard>
            </div>

            <Dialog open={recording} onOpenChange={setRecording}>
                {recording && (
                    <PassportMovementForm
                        employee={employee}
                        holders={options.holders}
                        currentHolder={current?.holder ?? null}
                        documents={passport_documents}
                        onDone={() => setRecording(false)}
                    />
                )}
            </Dialog>
        </AuthenticatedLayout>
    );
}
