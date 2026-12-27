import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import axios from 'axios';
import { Info, Lock, LockOpen, TriangleAlert } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Pagination } from '@/components/ui/pagination';
import { Textarea } from '@/components/ui/textarea';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { formatDateTime } from '@/utils/helpers';

interface Month {
    month: string;
    label: string;
    closed: boolean;
    over: boolean;
    last_closed: boolean;
    by: string | null;
    at: string | null;
}

interface LogRow {
    id: number;
    at: string;
    user: string;
    month: string;
    action: 'closed' | 'reopened';
    reason: string | null;
    unfinished: string | null;
}

interface Check {
    first_month: string | null;
    count: number;
    unbalanced: string[];
    unfinished: { label: string; count: number }[];
    checklist?: { month: string; task: string; owner: string | null; overdue: boolean }[];
}

/** Months shown before "Show older months" is pressed. */
const SHOWN = 12;

const head = 'px-4 py-3 text-left rtl:text-right font-semibold whitespace-nowrap';
const cell = 'px-4 py-3 text-left rtl:text-right align-top';

function Badge({ closed, label }: { closed: boolean; label: string }) {
    const color = closed
        ? 'bg-slate-200 text-slate-700 dark:bg-white/10 dark:text-slate-300'
        : 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300';
    return <span className={`inline-flex whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-medium ${color}`}>{label}</span>;
}

export default function Index() {
    const { t } = useTranslation();
    const { props } = usePage<any>();
    const { months, log, auth } = props as { months: Month[]; log: any; auth: any };
    const [showAll, setShowAll] = useState(false);
    const [closing, setClosing] = useState<Month | null>(null);
    const [opening, setOpening] = useState<Month | null>(null);
    useFlashMessages();
    const can = (permission: string) => Boolean(auth?.user?.permissions?.includes(permission));
    const rows = showAll ? months : months.slice(0, SHOWN);
    const records = (log?.data || []) as LogRow[];

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('Accounting'), url: route('account.index') }, { label: t('Period Closing') }]} pageTitle={t('Period Closing')}>
            <Head title={t('Period Closing')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <p className="flex items-start gap-2 rounded-2xl border bg-blue-50/60 px-4 py-3 text-sm text-slate-700 dark:bg-blue-950/20 dark:text-slate-300">
                    <Info className="mt-0.5 h-4 w-4 shrink-0" />
                    {t('In a closed month nothing can be posted, changed, reversed or deleted. Months close in order, and only the last closed month can be opened again.')}
                </p>

                <Card className="overflow-hidden rounded-2xl border shadow-sm">
                    <div className="border-b px-5 py-4"><h2 className="font-semibold">{t('Months')}</h2></div>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[640px] text-sm">
                            <thead className="bg-slate-50 dark:bg-white/5"><tr>
                                <th className={head}>{t('Month')}</th><th className={head}>{t('Status')}</th><th className={head}>{t('Closed By')}</th><th className={head}>{t('Actions')}</th>
                            </tr></thead>
                            <tbody>
                                {rows.map((month) => (
                                    <tr key={month.month} className="border-t dark:border-white/10">
                                        <td className={`${cell} whitespace-nowrap font-medium`}>{month.label}</td>
                                        <td className={cell}><Badge closed={month.closed} label={t(month.closed ? 'Closed' : 'Open')} /></td>
                                        <td className={cell}>
                                            {month.by ? <><bdi>{month.by}</bdi><span className="block text-xs text-muted-foreground"><bdi>{month.at && formatDateTime(month.at, props)}</bdi></span></> : '-'}
                                        </td>
                                        <td className={cell}>
                                            {!month.closed && month.over && can('close-accounting-periods') && (
                                                <Button size="sm" variant="outline" onClick={() => setClosing(month)}><Lock className="me-1 h-4 w-4" />{t('Close Month')}</Button>
                                            )}
                                            {month.last_closed && can('reopen-accounting-periods') && (
                                                <Button size="sm" variant="outline" onClick={() => setOpening(month)}><LockOpen className="me-1 h-4 w-4" />{t('Open Again')}</Button>
                                            )}
                                            {!month.over && <span className="text-xs text-muted-foreground">{t('Can be closed when the month is over.')}</span>}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    {!showAll && months.length > SHOWN && (
                        <div className="border-t px-4 py-3"><Button size="sm" variant="ghost" onClick={() => setShowAll(true)}>{t('Show older months')} ({months.length - SHOWN})</Button></div>
                    )}
                </Card>

                <Card className="overflow-hidden rounded-2xl border shadow-sm">
                    <div className="border-b px-5 py-4"><h2 className="font-semibold">{t('Open and Close Log')}</h2></div>
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[720px] text-sm">
                            <thead className="bg-slate-50 dark:bg-white/5"><tr>
                                <th className={head}>{t('Date and Time')}</th><th className={head}>{t('User')}</th><th className={head}>{t('Month')}</th><th className={head}>{t('Action')}</th><th className={head}>{t('Details')}</th>
                            </tr></thead>
                            <tbody>
                                {records.length === 0 && <tr><td colSpan={5} className="p-10 text-center text-muted-foreground">{t('No month has been closed yet.')}</td></tr>}
                                {records.map((row) => (
                                    <tr key={row.id} className="border-t dark:border-white/10">
                                        <td className={`${cell} whitespace-nowrap`}><bdi>{formatDateTime(row.at, props)}</bdi></td>
                                        <td className={cell}><bdi>{row.user}</bdi></td>
                                        <td className={`${cell} whitespace-nowrap`}>{row.month}</td>
                                        <td className={cell}><Badge closed={row.action === 'closed'} label={t(row.action === 'closed' ? 'Closed' : 'Reopened')} /></td>
                                        <td className={`${cell} max-w-md break-words`}>{row.reason || (row.unfinished ? `${t('Unfinished at closing')}: ${row.unfinished}` : '-')}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    {(log?.total ?? 0) > 0 && <div className="border-t px-3"><Pagination data={log} onPageChange={(page) => router.get(route('account.accounting-periods.index'), { page }, { preserveState: true, preserveScroll: true })} /></div>}
                </Card>
            </div>
            <CloseDialog month={closing} onClose={() => setClosing(null)} />
            <ReopenDialog month={opening} onClose={() => setOpening(null)} />
        </AuthenticatedLayout>
    );
}

function CloseDialog({ month, onClose }: { month: Month | null; onClose: () => void }) {
    const { t } = useTranslation();
    const [check, setCheck] = useState<Check | null>(null);
    const [failed, setFailed] = useState(false);
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        if (!month) return;
        let current = true;
        setCheck(null);
        setFailed(false);
        axios.get(route('account.accounting-periods.check', month.month))
            .then((response) => current && setCheck(response.data))
            .catch(() => current && setFailed(true));
        return () => { current = false; };
    }, [month]);

    const submit = () => {
        if (!month) return;
        router.post(route('account.accounting-periods.close'), { month: month.month, confirmed: true }, {
            preserveScroll: true, onStart: () => setSaving(true), onFinish: () => { setSaving(false); onClose(); },
        });
    };
    const blocked = Boolean(check?.unbalanced.length);

    return (
        <Dialog open={!!month} onOpenChange={(open) => !open && !saving && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{t('Close Month')}: {month?.label}</DialogTitle>
                    <DialogDescription>{t('After closing, nothing in this month can be posted, changed, reversed or deleted.')}</DialogDescription>
                </DialogHeader>
                <div className="space-y-3 text-sm">
                    {!check && !failed && <p className="text-muted-foreground">{t('Loading...')}</p>}
                    {failed && <p className="text-red-600 dark:text-red-400">{t('The check could not be loaded. Close this window and try again.')}</p>}
                    {check && check.count > 1 && (
                        <p className="font-medium">{t('{{number}} months will be closed, from {{first}} to {{last}}.', { number: check.count, first: check.first_month, last: month?.label })}</p>
                    )}
                    {check && blocked && (
                        <div className="rounded-lg border border-red-300 bg-red-50 p-3 text-red-800 dark:border-red-900 dark:bg-red-950/30 dark:text-red-300">
                            <p className="font-medium">{t('These journals do not balance. Correct them first:')}</p>
                            <p className="mt-1 break-words">{check.unbalanced.join(', ')}</p>
                        </div>
                    )}
                    {check && !blocked && check.unfinished.length > 0 && (
                        <div className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-amber-900 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200">
                            <p className="flex items-center gap-2 font-medium"><TriangleAlert className="h-4 w-4 shrink-0" />{t('Not finished yet')}</p>
                            <ul className="mt-2 list-disc space-y-1 ps-6">{check.unfinished.map((item) => <li key={item.label}>{item.label}: {item.count}</li>)}</ul>
                            <p className="mt-2">{t('After closing, these can be posted only with a date in an open month.')}</p>
                        </div>
                    )}
                    {check && (check.checklist?.length ?? 0) > 0 && (
                        <div className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-amber-900 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200">
                            <p className="flex items-center gap-2 font-medium"><TriangleAlert className="h-4 w-4 shrink-0" />{t('Close checklist tasks not done')}</p>
                            <ul className="mt-2 list-disc space-y-1 ps-6">{check.checklist!.map((item, i) => <li key={i}>{item.month}: {item.task}{item.owner ? ` (${item.owner})` : ''}{item.overdue ? ` - ${t('Overdue')}` : ''}</li>)}</ul>
                            <p className="mt-2">{t('This is a reminder only. The checklist does not stop the closing.')}</p>
                        </div>
                    )}
                </div>
                <DialogFooter>
                    <Button variant="outline" onClick={onClose} disabled={saving}>{t('Cancel')}</Button>
                    <Button onClick={submit} disabled={!check || blocked || saving}>{check?.unfinished.length ? t('Close Anyway') : t('Close Month')}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function ReopenDialog({ month, onClose }: { month: Month | null; onClose: () => void }) {
    const { t } = useTranslation();
    const [reason, setReason] = useState('');
    const [saving, setSaving] = useState(false);
    useEffect(() => setReason(''), [month]);

    const submit = () => {
        if (!month) return;
        router.post(route('account.accounting-periods.reopen'), { month: month.month, reason: reason.trim() }, {
            preserveScroll: true, onStart: () => setSaving(true), onSuccess: onClose, onFinish: () => setSaving(false),
        });
    };

    return (
        <Dialog open={!!month} onOpenChange={(open) => !open && !saving && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{t('Open Again')}: {month?.label}</DialogTitle>
                    <DialogDescription>{t('The figures of this month can change until you close it again. Your name and the reason are kept in the log.')}</DialogDescription>
                </DialogHeader>
                <div>
                    <Label htmlFor="reopen-reason" required>{t('Reason')}</Label>
                    <Textarea id="reopen-reason" value={reason} maxLength={500} rows={3} onChange={(event) => setReason(event.target.value)} />
                </div>
                <DialogFooter>
                    <Button variant="outline" onClick={onClose} disabled={saving}>{t('Cancel')}</Button>
                    <Button onClick={submit} disabled={reason.trim().length < 5 || saving}>{t('Open Again')}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
