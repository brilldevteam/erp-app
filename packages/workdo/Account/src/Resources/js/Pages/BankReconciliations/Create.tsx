import { useMemo, useState } from 'react';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import axios from 'axios';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import InputError from '@/components/ui/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { formatCurrency, formatDate } from '@/utils/helpers';
import type { Reconciliation } from './Index';

interface Line {
    id: number;
    date: string;
    number: string | null;
    description: string | null;
    amount: number;
}

// Money is added up in cents so long lists do not collect rounding errors.
const cents = (value: number) => Math.round(value * 100);

export default function Create() {
    const { t } = useTranslation();
    const { account, last } = usePage<any>().props as { account: { id: number; label: string; banks: string[] }; last: Reconciliation | null };
    const [lines, setLines] = useState<Line[] | null>(null);
    const [bookBalance, setBookBalance] = useState(0);
    const [ticked, setTicked] = useState<Set<number>>(new Set());
    const [search, setSearch] = useState('');
    const [loading, setLoading] = useState(false);
    const [loadErrors, setLoadErrors] = useState<Record<string, string>>({});
    const { data, setData, transform, post, processing, errors } = useForm({
        gl_account_id: account.id,
        start_date: last?.start_date || '',
        statement_date: '',
        statement_balance: '',
        difference_reason: '',
        notes: '',
    });
    const formErrors = { ...loadErrors, ...errors } as Record<string, string>;
    useFlashMessages();

    const load = async () => {
        setLoading(true);
        setLoadErrors({});
        try {
            const response = await axios.get(route('account.bank-reconciliations.items'), {
                params: { gl_account_id: account.id, start_date: last ? undefined : data.start_date || undefined, statement_date: data.statement_date || undefined },
            });
            const loaded: Line[] = response.data.items;
            const available = new Set(loaded.map((line) => line.id));
            setLines(loaded);
            setBookBalance(response.data.book_balance);
            // Loading again keeps the ticks that still apply.
            setTicked((current) => new Set([...current].filter((id) => available.has(id))));
        } catch (requestError: any) {
            const messages = requestError?.response?.data?.errors || {};
            setLoadErrors(Object.keys(messages).length
                ? Object.fromEntries(Object.entries(messages).map(([key, value]) => [key, (value as string[])[0]]))
                : { statement_date: t('The lines could not be loaded.') });
            setLines(null);
        } finally {
            setLoading(false);
        }
    };

    // Other dates mean other lines, so the old list must not be completed by mistake.
    const changeDate = (field: 'start_date' | 'statement_date', value: string) => {
        setData(field, value);
        setLines(null);
    };

    const toggle = (id: number) => setTicked((current) => {
        const next = new Set(current);
        if (!next.delete(id)) next.add(id);
        return next;
    });

    const visible = useMemo(() => {
        const words = search.trim().toLowerCase();
        return (lines || []).filter((line) => !words || `${line.number} ${line.description} ${line.date} ${line.amount.toFixed(2)}`.toLowerCase().includes(words));
    }, [lines, search]);
    const allVisibleTicked = visible.length > 0 && visible.every((line) => ticked.has(line.id));
    const toggleVisible = () => setTicked((current) => {
        const next = new Set(current);
        visible.forEach((line) => (allVisibleTicked ? next.delete(line.id) : next.add(line.id)));
        return next;
    });

    const open = (lines || []).filter((line) => !ticked.has(line.id));
    const deposits = open.filter((line) => line.amount > 0).reduce((sum, line) => sum + cents(line.amount), 0) / 100;
    const withdrawals = open.filter((line) => line.amount < 0).reduce((sum, line) => sum - cents(line.amount), 0) / 100;
    const expected = (cents(bookBalance) - cents(deposits) + cents(withdrawals)) / 100;
    const hasBalance = String(data.statement_balance).trim() !== '' && !Number.isNaN(Number(data.statement_balance));
    const difference = hasBalance ? (cents(Number(data.statement_balance)) - cents(expected)) / 100 : null;

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        transform((form) => ({ ...form, item_ids: [...ticked] }));
        post(route('account.bank-reconciliations.store'), { preserveScroll: true });
    };

    const figure = (label: string, value: string, className = '') => (
        <div className={`flex justify-between gap-4 ${className}`}><dt>{label}</dt><dd className="whitespace-nowrap tabular-nums">{value}</dd></div>
    );

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('Accounting'), url: route('account.index') }, { label: t('Bank Reconciliation'), url: route('account.bank-reconciliations.index') }, { label: t('Reconcile a Statement') }]}
            pageTitle={t('Reconcile a Statement')}
        >
            <Head title={t('Reconcile a Statement')} />
            <form onSubmit={submit} className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <Card className="rounded-2xl border shadow-sm">
                    <CardContent className="space-y-4 p-5">
                        <div>
                            <p className="font-semibold">{account.label}</p>
                            <p className="text-sm text-muted-foreground">{account.banks.join(', ')}</p>
                            {last && <p className="mt-1 text-sm text-muted-foreground">{t('Last reconciled statement')}: {formatDate(last.statement_date)} ({formatCurrency(last.statement_balance)})</p>}
                            <InputError message={formErrors.gl_account_id} />
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            {!last && (
                                <div>
                                    <Label required>{t('Start Date')}</Label>
                                    <DatePicker value={data.start_date} onChange={(value) => changeDate('start_date', value)} maxDate={new Date()} placeholder={t('Select date')} />
                                    <p className="mt-1 text-xs text-muted-foreground">{t('Lines before this date count as already cleared.')}</p>
                                    <InputError message={formErrors.start_date} />
                                </div>
                            )}
                            <div>
                                <Label required>{t('Statement Date')}</Label>
                                <DatePicker value={data.statement_date} onChange={(value) => changeDate('statement_date', value)} maxDate={new Date()} placeholder={t('Select date')} />
                                <InputError message={formErrors.statement_date} />
                            </div>
                            <div>
                                <Label htmlFor="statement_balance" required>{t('Closing Balance on the Statement')}</Label>
                                <Input id="statement_balance" type="number" step="0.01" value={data.statement_balance} onChange={(e) => setData('statement_balance', e.target.value)} placeholder="0.00" required />
                                <InputError message={formErrors.statement_balance} />
                            </div>
                            <div className="flex items-start sm:pt-6">
                                <Button type="button" variant={lines ? 'outline' : 'default'} onClick={load} disabled={loading || !data.statement_date || (!last && !data.start_date)}>{loading ? t('Loading...') : t('Load Lines')}</Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                {lines && (
                    <div className="grid gap-5 xl:grid-cols-[minmax(0,1fr)_360px]">
                        <Card className="min-w-0 overflow-hidden rounded-2xl border shadow-sm">
                            <div className="flex flex-wrap items-center justify-between gap-3 border-b p-4">
                                <div>
                                    <h2 className="font-semibold">{t('Tick the lines that are on the bank statement')}</h2>
                                    <p className="text-sm text-muted-foreground">{ticked.size} / {lines.length} {t('ticked')}</p>
                                </div>
                                <Input value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('Search number, description or amount')} className="w-full sm:w-72" />
                            </div>
                            <div className="max-h-[60vh] overflow-auto">
                                <table className="w-full min-w-[640px] text-sm">
                                    <thead className="sticky top-0 z-10 bg-slate-100 dark:bg-gray-800"><tr>
                                        <th className="w-12 px-4 py-3"><input type="checkbox" className="h-4 w-4" checked={allVisibleTicked} onChange={toggleVisible} aria-label={t('Tick all shown')} title={t('Tick all shown')} /></th>
                                        <th className="px-4 py-3 text-left font-semibold rtl:text-right">{t('Date')}</th>
                                        <th className="px-4 py-3 text-left font-semibold rtl:text-right">{t('Journal #')}</th>
                                        <th className="px-4 py-3 text-left font-semibold rtl:text-right">{t('Description')}</th>
                                        <th className="px-4 py-3 text-right font-semibold rtl:text-left">{t('Money in')}</th>
                                        <th className="px-4 py-3 text-right font-semibold rtl:text-left">{t('Money out')}</th>
                                    </tr></thead>
                                    <tbody>
                                        {visible.length === 0 && <tr><td colSpan={6} className="p-10 text-center text-muted-foreground">{t('No open lines.')}</td></tr>}
                                        {visible.map((line) => (
                                            <tr key={line.id} onClick={() => toggle(line.id)} className={`cursor-pointer border-t dark:border-white/10 ${ticked.has(line.id) ? 'bg-emerald-50/60 dark:bg-emerald-950/30' : 'hover:bg-slate-50 dark:hover:bg-white/5'}`}>
                                                <td className="px-4 py-2.5 text-center"><input type="checkbox" className="h-4 w-4" checked={ticked.has(line.id)} onChange={() => toggle(line.id)} onClick={(e) => e.stopPropagation()} aria-label={`${line.number || line.id}`} /></td>
                                                <td className="whitespace-nowrap px-4 py-2.5">{formatDate(line.date)}</td>
                                                <td className="whitespace-nowrap px-4 py-2.5">{line.number || '-'}</td>
                                                <td className="break-words px-4 py-2.5">{line.description}</td>
                                                <td className="whitespace-nowrap px-4 py-2.5 text-right tabular-nums text-emerald-700 rtl:text-left dark:text-emerald-300">{line.amount > 0 ? formatCurrency(line.amount) : ''}</td>
                                                <td className="whitespace-nowrap px-4 py-2.5 text-right tabular-nums text-rose-700 rtl:text-left dark:text-rose-300">{line.amount < 0 ? formatCurrency(-line.amount) : ''}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </Card>

                        <Card className="self-start rounded-2xl border shadow-sm xl:sticky xl:top-4">
                            <CardContent className="space-y-4 p-5">
                                <dl className="space-y-2 text-sm">
                                    {figure(t('Book balance'), formatCurrency(bookBalance))}
                                    {figure(t('Less deposits not on the statement'), formatCurrency(deposits))}
                                    {figure(t('Add withdrawals not on the statement'), formatCurrency(withdrawals))}
                                    {figure(t('Expected statement balance'), formatCurrency(expected), 'border-t pt-2 font-semibold')}
                                    {figure(t('Statement balance'), hasBalance ? formatCurrency(Number(data.statement_balance)) : '-')}
                                    {figure(t('Difference'), difference === null ? '-' : formatCurrency(difference), `border-t pt-2 text-base font-bold ${difference === null ? '' : difference === 0 ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300'}`)}
                                </dl>
                                {!!difference && (
                                    <div>
                                        <Label htmlFor="difference_reason" required>{t('Reason for the difference')}</Label>
                                        <Textarea id="difference_reason" rows={2} maxLength={1000} value={data.difference_reason} onChange={(e) => setData('difference_reason', e.target.value)} required />
                                        <p className="mt-1 text-xs text-muted-foreground">{t('If the bank took a charge or paid interest, record it in the books first, then load the lines again.')}</p>
                                    </div>
                                )}
                                <InputError message={formErrors.difference_reason} />
                                <div>
                                    <Label htmlFor="notes">{t('Notes')}</Label>
                                    <Textarea id="notes" rows={2} maxLength={1000} value={data.notes} onChange={(e) => setData('notes', e.target.value)} />
                                    <InputError message={formErrors.notes} />
                                </div>
                                <InputError message={formErrors.item_ids} />
                                <div className="flex flex-wrap gap-2">
                                    <Button type="submit" disabled={processing || difference === null}>{processing ? t('Saving...') : t('Complete Reconciliation')}</Button>
                                    <Button asChild type="button" variant="outline"><Link href={route('account.bank-reconciliations.index')}>{t('Cancel')}</Link></Button>
                                </div>
                                <p className="text-xs text-muted-foreground">{t('Nothing is posted to the books.')}</p>
                            </CardContent>
                        </Card>
                    </div>
                )}
            </form>
        </AuthenticatedLayout>
    );
}
