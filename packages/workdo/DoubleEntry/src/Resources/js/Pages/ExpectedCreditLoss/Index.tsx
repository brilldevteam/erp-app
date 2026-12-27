import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

/** Shakir Step 5 stage S4 (PROVISIONAL): loss rates for the expected credit loss preview. Nothing is posted. */
export default function Index({ enabled, buckets, rates, writeOff, draft }: {
    enabled: boolean; buckets: { key: string; label: string }[]; rates: Record<string, number | null>;
    writeOff?: { enabled: boolean; account_id: number | null; accounts: { id: number; label: string }[] };
    draft?: { enabled: boolean; can_create: boolean; expense_account_id: number | null; allowance_account_id: number | null;
        expense_accounts: { id: number; label: string }[]; asset_accounts: { id: number; label: string }[]; date: string;
        figures: { target: number; unknown_balance: number; allowance: number; adjustment: number; pending_id: number | null } | null };
}) {
    const { t } = useTranslation();
    useFlashMessages();
    const form = useForm<any>({ rates: Object.fromEntries(buckets.map(b => [b.key, rates[b.key] ?? ''])) });
    const [previewDate, setPreviewDate] = useState('');
    const [eclExpense, setEclExpense] = useState<string>(draft?.expense_account_id ? String(draft.expense_account_id) : '');
    const [eclAllowance, setEclAllowance] = useState<string>(draft?.allowance_account_id ? String(draft.allowance_account_id) : '');
    const [draftDate, setDraftDate] = useState<string>(draft?.date ?? '');
    const pageErrors: any = (usePage().props as any).errors ?? {};
    const money = (v: number) => Number(v).toFixed(2);
    const [badDebtAccount, setBadDebtAccount] = useState<string>(writeOff?.account_id ? String(writeOff.account_id) : '');
    const errors: any = form.errors;
    const input = 'h-9 w-full rounded-md border bg-background px-3 text-sm';

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Reports') }, { label: t('Expected Credit Loss') }]} pageTitle={t('Expected Credit Loss')}>
        <Head title={t('Expected Credit Loss')} />
        <div className="space-y-6">
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {t('Provisional: the loss rates and method are waiting for approval by the accounts team. The rates feed only the Expected Credit Loss Preview report. Nothing is posted, and no balance or journal changes.')}
            </p>

            <Card><CardContent className="flex flex-wrap items-center justify-between gap-3 p-5">
                <div><p className="font-medium">{enabled ? t('The expected credit loss preview is switched on.') : t('The expected credit loss preview is switched off.')}</p>
                    {!enabled && <p className="text-sm text-muted-foreground">{t('While it is off, the rates cannot be changed and the preview report is empty.')}</p>}</div>
                <Button variant={enabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.ecl.switch'), { enabled: !enabled }, { preserveScroll: true })}>
                    {enabled ? t('Switch off') : t('Switch on')}
                </Button>
            </CardContent></Card>

            {draft && <Card><CardContent className="space-y-3 p-5">
                <p className="font-medium">{draft.enabled ? t('Provision drafts are switched on.') : t('Provision drafts are switched off.')}</p>
                <p className="text-sm text-muted-foreground">{t('A provision draft is a manual journal for the difference between the provision and the posted allowance balance. It is posted from Journal Entries, with approval when that is on. Provisional: waiting for approval by the accounts team.')}</p>
                <div className="flex flex-wrap items-end gap-3">
                    <label className="text-sm">{t('Expected credit loss expense account')}
                        <select id="ecl_expense_account" className={input} value={eclExpense} onChange={e => setEclExpense(e.target.value)}>
                            <option value="">{t('Not set')}</option>
                            {draft.expense_accounts.map(a => <option key={a.id} value={a.id}>{a.label}</option>)}
                        </select>
                        {pageErrors.expense_account_id && <span className="block text-xs text-red-600 dark:text-red-300">{pageErrors.expense_account_id}</span>}
                    </label>
                    <label className="text-sm">{t('Allowance account')}
                        <select id="ecl_allowance_account" className={input} value={eclAllowance} onChange={e => setEclAllowance(e.target.value)}>
                            <option value="">{t('Not set')}</option>
                            {draft.asset_accounts.map(a => <option key={a.id} value={a.id}>{a.label}</option>)}
                        </select>
                        {pageErrors.allowance_account_id && <span className="block text-xs text-red-600 dark:text-red-300">{pageErrors.allowance_account_id}</span>}
                    </label>
                    <Button variant="outline" onClick={() => router.put(route('double-entry.ecl.draft-settings'), { enabled: draft.enabled, expense_account_id: eclExpense || null, allowance_account_id: eclAllowance || null }, { preserveScroll: true })}>{t('Save accounts')}</Button>
                    <Button variant={draft.enabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.ecl.draft-settings'), { enabled: !draft.enabled, expense_account_id: eclExpense || null, allowance_account_id: eclAllowance || null }, { preserveScroll: true })}>
                        {draft.enabled ? t('Switch off') : t('Switch on')}
                    </Button>
                </div>
                {draft.enabled && <div className="space-y-2 text-sm">
                    <div className="flex flex-wrap items-end gap-3">
                        <label>{t('Provision date')}
                            <input id="ecl_draft_date" type="date" className={input} value={draftDate} onChange={e => setDraftDate(e.target.value)}
                                onBlur={() => router.get(route('double-entry.ecl.index'), { draft_date: draftDate }, { preserveState: true, preserveScroll: true })} />
                        </label>
                        {draft.can_create && <Button disabled={!draftDate} onClick={() => router.post(route('double-entry.ecl.drafts.store'), { draft_date: draftDate }, { preserveScroll: true })}>{t('Create provision draft')}</Button>}
                    </div>
                    {draft.figures && <p>{t('Provision')}: {draft.figures.unknown_balance !== 0 ? t('Unknown') : money(draft.figures.target)} · {t('Posted allowance')}: {money(draft.figures.allowance)} · {t('Adjustment')}: {draft.figures.unknown_balance !== 0 ? t('Unknown') : money(draft.figures.adjustment)}
                        {draft.figures.pending_id ? ` · ${t('A provision draft is already waiting. Post or delete it first.')}` : ''}</p>}
                    {pageErrors.draft_date && <p className="text-xs text-red-600 dark:text-red-300">{pageErrors.draft_date}</p>}
                </div>}
            </CardContent></Card>}

            {writeOff && <Card><CardContent className="space-y-3 p-5">
                <p className="font-medium">{writeOff.enabled ? t('Bad-debt write-off is switched on.') : t('Bad-debt write-off is switched off.')}</p>
                <p className="text-sm text-muted-foreground">{t('A write-off is posted from the sales invoice page: Dr the bad debt account / Cr Accounts receivable, and the invoice balance goes down. Provisional: the write-off policy is waiting for approval by the accounts team.')}</p>
                <div className="flex flex-wrap items-end gap-3">
                    <label className="text-sm">{t('Bad debt account')}
                        <select id="bad_debt_account" className={input} value={badDebtAccount} onChange={e => setBadDebtAccount(e.target.value)}>
                            <option value="">{t('Not set')}</option>
                            {writeOff.accounts.map(a => <option key={a.id} value={a.id}>{a.label}</option>)}
                        </select>
                        {pageErrors.account_id && <span className="block text-xs text-red-600 dark:text-red-300">{pageErrors.account_id}</span>}
                    </label>
                    <Button variant="outline" onClick={() => router.put(route('double-entry.write-offs.settings'), { enabled: writeOff.enabled, account_id: badDebtAccount || null }, { preserveScroll: true })}>{t('Save account')}</Button>
                    <Button variant={writeOff.enabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.write-offs.settings'), { enabled: !writeOff.enabled, account_id: badDebtAccount || null }, { preserveScroll: true })}>
                        {writeOff.enabled ? t('Switch off') : t('Switch on')}
                    </Button>
                </div>
            </CardContent></Card>}

            <Card>
                <CardHeader><CardTitle>{t('Loss rates by overdue bucket')}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <p className="text-sm text-muted-foreground">{t('Enter the expected loss as a percentage of the open balance, from 0 to 100. Leave a bucket empty if no rate is agreed: the preview then shows its loss as Unknown, not 0.')}</p>
                    <form className="grid gap-3 md:grid-cols-6 md:items-end" onSubmit={e => { e.preventDefault(); form.put(route('double-entry.ecl.rates'), { preserveScroll: true }); }}>
                        {buckets.map(b => <label key={b.key} className="text-sm">{b.label}
                            <input className={input} type="number" step="0.0001" min="0" max="100" disabled={!enabled} aria-label={b.label}
                                value={form.data.rates[b.key]} onChange={e => form.setData('rates', { ...form.data.rates, [b.key]: e.target.value })} />
                            {errors[`rates.${b.key}`] && <span className="block text-xs text-red-600 dark:text-red-300">{errors[`rates.${b.key}`]}</span>}
                        </label>)}
                        <Button type="submit" disabled={!enabled || form.processing}>{t('Save rates')}</Button>
                    </form>
                </CardContent>
            </Card>

            <Card><CardContent className="flex flex-wrap items-end gap-3 p-5">
                <label className="text-sm">{t('As of date')}<input className={input} type="date" value={previewDate} onChange={e => setPreviewDate(e.target.value)} aria-label={t('Preview date')} /></label>
                <Button variant="outline" disabled={!previewDate} onClick={() => window.open(route('double-entry.reports.finance.print', { report: 'ecl-provision-preview', as_of_date: previewDate }), '_blank')}>{t('Open the preview')}</Button>
                <p className="text-sm text-muted-foreground">{t('The preview is also in Reports, Finance Reports, Expected Credit Loss Preview (Provisional).')}</p>
            </CardContent></Card>
        </div>
    </AuthenticatedLayout>;
}
