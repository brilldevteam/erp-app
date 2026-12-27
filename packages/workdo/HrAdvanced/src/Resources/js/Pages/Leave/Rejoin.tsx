import { useEffect, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Field, selectClass } from '../../Components/hra-kit';
import DateText from '../../Components/DateText';
import { Info, Notice, Section, num, useKindLabels } from '../../Components/leave-kit';

interface Props {
    leave: { id: number; kind: string; state: string; employee: { id: number; employee_no: string | null; name: string | null }; start_date: string | null; end_date: string | null; days: number; approved_end_date: string | null };
    checklist: Array<{ item: string; status: string; confirmed_at: string | null; notes: string | null }>;
    policy: { counts_holidays_in_delay: boolean } | null;
    suggested_return_date: string;
    today: string;
    options: { delay_treatments: string[]; checklist_items: string[]; checklist_statuses: string[] };
    permissions: { record: boolean; confirm_outstanding: boolean };
    [key: string]: unknown;
}

export default function Rejoin() {
    const { t } = useTranslation();
    const { leave, checklist, policy, suggested_return_date, today, options, permissions } = usePage<Props>().props;
    const kinds = useKindLabels();
    useFlashMessages();

    const { data, setData, post, processing, errors } = useForm({
        actual_return_date: suggested_return_date, delay_treatment: '', notes: '', confirm_outstanding: false, override_reason: '',
    });
    const [delay, setDelay] = useState<{ delay_days: number; needs_treatment: boolean } | null>(null);

    useEffect(() => {
        if (!data.actual_return_date) { setDelay(null); return; }
        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            try {
                const res = await fetch(`${route('hra.leave.rejoin.preview', leave.id)}?actual_return_date=${encodeURIComponent(data.actual_return_date)}`, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: controller.signal,
                });
                if (res.ok) setDelay(await res.json());
            } catch { /* keep the last answer */ }
        }, 300);
        return () => { controller.abort(); window.clearTimeout(timer); };
    }, [data.actual_return_date]);

    const statusLabel: Record<string, string> = { returned: t('Returned'), not_applicable: t('Not applicable'), outstanding: t('Outstanding') };
    const itemLabel: Record<string, string> = {
        equipment: t('Equipment'), keys: t('Keys'), laptop: t('Laptop'), sim: t('SIM card'), passport: t('Passport'), vehicle: t('Vehicle'),
        accommodation_keys: t('Accommodation keys'), other: t('Other'),
    };
    const treatmentLabel: Record<string, string> = { unpaid: t('Unpaid'), annual_balance: t('From annual balance'), none: t('No deduction') };
    const outstanding = checklist.filter(c => c.status === 'outstanding');
    const setStatus = (item: string, status: string) =>
        router.put(route('hra.leave.rejoin.item', { leave: leave.id, item }), { status }, { preserveScroll: true });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('hra.leave.rejoin.store', leave.id), { preserveScroll: true });
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Leave requests'), url: route('hra.leave.index') }, { label: `${t('Leave')} #${leave.id}`, url: route('hra.leave.show', leave.id) }, { label: t('Re-joining') }]}
            pageTitle={t('Record re-joining')}
        >
            <Head title={t('Record re-joining')} />
            <div className="mx-auto grid max-w-[1200px] gap-5 pb-8 lg:grid-cols-2">
                <div className="space-y-5">
                    <Section title={t('Leave')}>
                        <dl className="grid gap-4 sm:grid-cols-2">
                            <Info label={t('Employee')}>{leave.employee.employee_no ? `${leave.employee.employee_no} - ` : ''}{leave.employee.name}</Info>
                            <Info label={t('Leave type')}>{kinds[leave.kind] ?? leave.kind}</Info>
                            <Info label={t('Start date')}><DateText value={leave.start_date} /></Info>
                            <Info label={t('Approved end date')}><DateText value={leave.approved_end_date ?? leave.end_date} /></Info>
                            <Info label={t('Days')}>{num(leave.days)}</Info>
                        </dl>
                    </Section>

                    {checklist.length > 0 && (
                        <Section title={t('Return checklist')}>
                            <ul className="divide-y rounded-xl border">
                                {checklist.map(row => (
                                    <li key={row.item} className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm">
                                        <span className="font-medium">{itemLabel[row.item] ?? row.item}</span>
                                        <select className="h-9 rounded-md border bg-background px-2 text-sm" value={row.status} aria-label={itemLabel[row.item] ?? row.item}
                                            onChange={e => setStatus(row.item, e.target.value)}>
                                            {options.checklist_statuses.map(s => <option key={s} value={s}>{statusLabel[s] ?? s}</option>)}
                                        </select>
                                    </li>
                                ))}
                            </ul>
                        </Section>
                    )}
                </div>

                <form onSubmit={submit} className="space-y-5">
                    <Section title={t('Return')}>
                        <div className="space-y-4">
                            <Field label={t('Actual return date')} required error={errors.actual_return_date}>
                                <Input type="date" max={today} value={data.actual_return_date} onChange={e => setData('actual_return_date', e.target.value)} required />
                            </Field>
                            {delay && (
                                <div className="rounded-xl border bg-slate-50/60 dark:bg-white/5 p-3 text-sm">
                                    {t('Delay days')}: <strong className="tabular-nums">{num(delay.delay_days)}</strong>
                                    {policy && !policy.counts_holidays_in_delay && <p className="mt-1 text-xs text-muted-foreground">{t('Holidays are not counted as delay days.')}</p>}
                                </div>
                            )}
                            {delay?.needs_treatment && (
                                <Field label={t('How to treat the delay')} required error={errors.delay_treatment}>
                                    <select className={selectClass} value={data.delay_treatment} onChange={e => setData('delay_treatment', e.target.value)} required>
                                        <option value="">{t('Select')}</option>
                                        {options.delay_treatments.map(d => <option key={d} value={d}>{treatmentLabel[d] ?? d}</option>)}
                                    </select>
                                </Field>
                            )}
                            <Field label={t('Notes')} error={errors.notes}><Textarea rows={2} value={data.notes} onChange={e => setData('notes', e.target.value)} /></Field>

                            {outstanding.length > 0 && (
                                <Notice>
                                    <p>{t('Some checklist items are still outstanding.')}</p>
                                    {permissions.confirm_outstanding ? (
                                        <div className="mt-2 space-y-2">
                                            <div className="flex items-start gap-2">
                                                <Checkbox id="confirm-outstanding" className="mt-0.5" checked={data.confirm_outstanding} onCheckedChange={v => setData('confirm_outstanding', Boolean(v))} />
                                                <Label htmlFor="confirm-outstanding" className="cursor-pointer leading-snug">{t('Close the leave anyway')}</Label>
                                            </div>
                                            {data.confirm_outstanding && (
                                                <Field label={t('Reason')} required error={errors.override_reason}>
                                                    <Textarea rows={2} value={data.override_reason} onChange={e => setData('override_reason', e.target.value)} />
                                                </Field>
                                            )}
                                        </div>
                                    ) : <p className="mt-1">{t('Mark them returned or not applicable first.')}</p>}
                                </Notice>
                            )}
                            {(errors as Record<string, string | undefined>).checklist && <p className="text-xs text-destructive">{(errors as Record<string, string | undefined>).checklist}</p>}
                        </div>
                    </Section>
                    <div className="flex justify-end gap-2">
                        <Button type="button" variant="outline" asChild><Link href={route('hra.leave.show', leave.id)}>{t('Cancel')}</Link></Button>
                        <Button type="submit" disabled={processing || !permissions.record}>{processing ? t('Saving...') : t('Record return')}</Button>
                    </div>
                </form>
            </div>
        </AuthenticatedLayout>
    );
}
