import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useMemo, useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

interface Line { id: number; statement: 'sfp' | 'pl'; section: string; code: string; name: string; presentation: 'debit' | 'credit'; sort_order: number; mappings_count: number }
interface Account { id: number; code: string; name: string; category: string; statement: 'sfp' | 'pl' | null; line_id: number | null; resolved_line_id: number | null; source: string }
interface MappingRule { id: number; category: string | null; code_prefix: string | null; priority: number; line: string | null; accounts: number }
interface Option { value: string; label: string }

const blank = { statement: 'sfp', section: '', code: '', name: '', presentation: 'debit', sort_order: '' };

/** Shakir Step 5 stage S1 (PROVISIONAL): statement lines and the manual account-to-line mapping. Preview only. */
export default function Index({ enabled, lines, accounts, statements, presentations, rules, categories }: { enabled: boolean; lines: Line[]; accounts: Account[]; statements: Option[]; presentations: Option[]; rules: MappingRule[]; categories: Option[] }) {
    const { t } = useTranslation();
    useFlashMessages();
    const { errors } = usePage().props as any;
    const form = useForm<any>({ ...blank });
    const [editing, setEditing] = useState<Line | null>(null);
    const [onlyUnmapped, setOnlyUnmapped] = useState(false);
    const input = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
    const formErrors: any = form.errors;
    const error = (key: string) => formErrors[key] && <span className="block text-xs text-red-600 dark:text-red-300">{formErrors[key]}</span>;
    const statementLabel = (value: string) => statements.find(s => s.value === value)?.label ?? value;
    const unmapped = accounts.filter(a => a.statement && !a.resolved_line_id).length;
    const shown = useMemo(() => accounts.filter(a => a.statement && (!onlyUnmapped || !a.resolved_line_id)), [accounts, onlyUnmapped]);
    const ruleForm = useForm<any>({ category: '', code_prefix: '', ifrs_line_id: '', priority: 100 });
    const sourceText = (source: string) => ({ manual: t('Manual'), rule: t('Rule'), conflict: t('Rules conflict'), parent: t('Has sub-accounts') } as Record<string, string>)[source] ?? t('Not mapped');
    const lineName = (id: number | null) => { const l = lines.find(x => x.id === id); return l ? `${l.code} - ${l.name}` : ''; };
    const pageErrors = Object.entries(errors || {}).filter(([key]) => ['account_id', 'ifrs_line_id', 'line', 'statement', 'category', 'code_prefix', 'priority'].includes(key)).map(([, m]) => m as string);

    const save = (e: React.FormEvent) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: () => { form.reset(); setEditing(null); } };
        editing ? form.put(route('double-entry.ifrs-mapping.lines.update', editing.id), options) : form.post(route('double-entry.ifrs-mapping.lines.store'), options);
    };
    const edit = (line: Line) => {
        setEditing(line);
        form.setData({ statement: line.statement, section: line.section, code: line.code, name: line.name, presentation: line.presentation, sort_order: String(line.sort_order) });
    };

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Reports') }, { label: t('IFRS Mapping') }]} pageTitle={t('IFRS Mapping')}>
        <Head title={t('IFRS Mapping')} />
        <div className="space-y-6">
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {t('Provisional: the statement lines and the mapping are waiting for approval by the accounts team. They feed only the IFRS Statements Preview report. No journal is posted, nothing is mapped automatically, and the existing Balance Sheet and Profit & Loss do not change.')}
            </p>
            {pageErrors.length > 0 && <div className="rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800 dark:bg-red-950/40 dark:text-red-200">{pageErrors.map((m, i) => <p key={i}>{m}</p>)}</div>}

            <Card><CardContent className="flex flex-wrap items-center justify-between gap-3 p-5">
                <div><p className="font-medium">{enabled ? t('IFRS mapping is switched on.') : t('IFRS mapping is switched off.')}</p>
                    {!enabled && <p className="text-sm text-muted-foreground">{t('While it is off, lines and mappings cannot be changed and the preview report is empty.')}</p>}</div>
                <Button variant={enabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.ifrs-mapping.switch'), { enabled: !enabled }, { preserveScroll: true })}>
                    {enabled ? t('Switch off') : t('Switch on')}
                </Button>
            </CardContent></Card>

            <Card>
                <CardHeader><CardTitle>{t('Statement lines')}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    {enabled && <form onSubmit={save} className="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
                        <label className="space-y-1 text-sm"><span className="font-medium">{t('Statement')}</span>
                            <select className={input} value={form.data.statement} onChange={e => form.setData('statement', e.target.value)}>{statements.map(s => <option key={s.value} value={s.value}>{s.label}</option>)}</select>{error('statement')}</label>
                        <label className="space-y-1 text-sm"><span className="font-medium">{t('Section')}</span>
                            <input className={input} value={form.data.section} onChange={e => form.setData('section', e.target.value)} />{error('section')}</label>
                        <label className="space-y-1 text-sm"><span className="font-medium">{t('Code')}</span>
                            <input className={input} value={form.data.code} onChange={e => form.setData('code', e.target.value)} />{error('code')}</label>
                        <label className="space-y-1 text-sm lg:col-span-2"><span className="font-medium">{t('Line name')}</span>
                            <input className={input} value={form.data.name} onChange={e => form.setData('name', e.target.value)} />{error('name')}</label>
                        <label className="space-y-1 text-sm"><span className="font-medium">{t('Order')}</span>
                            <input type="number" min="0" className={input} value={form.data.sort_order} onChange={e => form.setData('sort_order', e.target.value)} />{error('sort_order')}</label>
                        <label className="space-y-1 text-sm lg:col-span-3"><span className="font-medium">{t('Shown as positive')}</span>
                            <select className={input} value={form.data.presentation} onChange={e => form.setData('presentation', e.target.value)}>{presentations.map(p => <option key={p.value} value={p.value}>{p.label}</option>)}</select>{error('presentation')}</label>
                        <div className="flex items-end gap-2 lg:col-span-3">
                            <Button type="submit" disabled={form.processing}>{editing ? t('Save line') : t('Add line')}</Button>
                            {editing && <Button type="button" variant="outline" onClick={() => { setEditing(null); form.setData({ ...blank }); }}>{t('Cancel')}</Button>}
                            <Button type="button" variant="outline" onClick={() => router.post(route('double-entry.ifrs-mapping.lines.starter'), {}, { preserveScroll: true })}>{t('Add starter lines (draft)')}</Button>
                        </div>
                        <p className="text-xs text-muted-foreground lg:col-span-6">{t('The starter lines are a draft taken from the minimum line items in IAS 1, for the accountants to change. They add line names only; no account is mapped.')}</p>
                    </form>}
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50"><tr>{[t('Statement'), t('Section'), t('Code'), t('Line name'), t('Shown as positive'), t('Accounts'), ''].map((h, i) => <th key={i} className="p-3 text-start font-medium">{h}</th>)}</tr></thead>
                            <tbody>
                                {lines.length === 0 && <tr><td colSpan={7} className="p-4 text-center text-muted-foreground">{t('No statement lines yet.')}</td></tr>}
                                {lines.map(line => <tr key={line.id} className="border-t">
                                    <td className="p-3">{statementLabel(line.statement)}</td><td className="p-3">{line.section}</td><td className="p-3">{line.code}</td><td className="p-3">{line.name}</td>
                                    <td className="p-3">{line.presentation === 'credit' ? t('Credit') : t('Debit')}</td><td className="p-3">{line.mappings_count}</td>
                                    <td className="p-3 text-end">{enabled && <div className="flex justify-end gap-2">
                                        <Button size="sm" variant="outline" onClick={() => edit(line)}>{t('Edit')}</Button>
                                        <Button size="sm" variant="outline" disabled={line.mappings_count > 0} onClick={() => router.delete(route('double-entry.ifrs-mapping.lines.destroy', line.id), { preserveScroll: true })}>{t('Delete')}</Button>
                                    </div>}</td>
                                </tr>)}
                            </tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader><CardTitle>{t('Default mapping rules')}</CardTitle></CardHeader>
                <CardContent className="space-y-3">
                    <p className="text-sm text-muted-foreground">{t('A rule maps every account of a category and/or a code prefix to a line. A manual mapping always wins. The lowest priority number runs first; within one priority the longer prefix wins. Two rules tied on different lines leave the account unmapped.')}</p>
                    <form className="grid gap-2 md:grid-cols-5" onSubmit={e => { e.preventDefault(); ruleForm.post(route('double-entry.ifrs-mapping.rules.store'), { preserveScroll: true, onSuccess: () => ruleForm.reset() }); }}>
                        <select className={input} disabled={!enabled} aria-label={t('Category')} value={ruleForm.data.category} onChange={e => ruleForm.setData('category', e.target.value)}>
                            <option value="">{t('Any category')}</option>
                            {categories.map(c => <option key={c.value} value={c.value}>{c.label}</option>)}
                        </select>
                        <input className={input} disabled={!enabled} placeholder={t('Code prefix, e.g. 12')} aria-label={t('Code prefix')} value={ruleForm.data.code_prefix} onChange={e => ruleForm.setData('code_prefix', e.target.value)} />
                        <select className={input} disabled={!enabled} aria-label={t('Line')} value={ruleForm.data.ifrs_line_id} onChange={e => ruleForm.setData('ifrs_line_id', e.target.value)}>
                            <option value="">{t('Choose a line')}</option>
                            {lines.map(l => <option key={l.id} value={l.id}>{l.code} - {l.name}</option>)}
                        </select>
                        <input type="number" min={1} className={input} disabled={!enabled} aria-label={t('Priority')} value={ruleForm.data.priority} onChange={e => ruleForm.setData('priority', e.target.value)} />
                        <Button type="submit" disabled={!enabled || ruleForm.processing}>{t('Add rule')}</Button>
                    </form>
                    {rules.length > 0 && <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50"><tr>{[t('Priority'), t('Category'), t('Code prefix'), t('Line'), t('Accounts'), ''].map((h, i) => <th key={i} className="p-3 text-start font-medium">{h}</th>)}</tr></thead>
                            <tbody>{rules.map(rule => <tr key={rule.id} className="border-t">
                                <td className="p-3">{rule.priority}</td>
                                <td className="p-3">{categories.find(c => c.value === rule.category)?.label ?? t('Any category')}</td>
                                <td className="p-3">{rule.code_prefix ?? '-'}</td>
                                <td className="p-3">{rule.line}</td>
                                <td className="p-3">{rule.accounts}</td>
                                <td className="p-3 text-end"><Button size="sm" variant="outline" disabled={!enabled} onClick={() => router.delete(route('double-entry.ifrs-mapping.rules.destroy', rule.id), { preserveScroll: true })}>{t('Delete')}</Button></td>
                            </tr>)}</tbody>
                        </table>
                    </div>}
                </CardContent>
            </Card>

            <Card>
                <CardHeader><CardTitle>{t('Accounts')}</CardTitle></CardHeader>
                <CardContent className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                        <span className={unmapped ? 'text-amber-800 dark:text-amber-300' : 'text-muted-foreground'}>{t('{{count}} account(s) not mapped.', { count: unmapped })}</span>
                        <label className="flex items-center gap-2"><input type="checkbox" checked={onlyUnmapped} onChange={e => setOnlyUnmapped(e.target.checked)} />{t('Show only accounts not mapped')}</label>
                    </div>
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50"><tr>{[t('Account'), t('Statement'), t('Line'), t('Mapped by')].map(h => <th key={h} className="p-3 text-start font-medium">{h}</th>)}</tr></thead>
                            <tbody>{shown.map(account => <tr key={account.id} className={`border-t ${account.resolved_line_id ? '' : 'bg-amber-50 dark:bg-amber-950/30'}`}>
                                <td className="p-3">{account.code} - {account.name}</td>
                                <td className="p-3">{statementLabel(account.statement as string)}</td>
                                <td className="p-3">
                                    <select className={input} disabled={!enabled} value={account.line_id ?? ''} aria-label={`${t('Line')} ${account.code}`}
                                        onChange={e => router.put(route('double-entry.ifrs-mapping.accounts.map'), { account_id: account.id, ifrs_line_id: e.target.value || null }, { preserveScroll: true, preserveState: true })}>
                                        <option value="">{t('Not mapped')}</option>
                                        {lines.filter(l => l.statement === account.statement).map(l => <option key={l.id} value={l.id}>{l.code} - {l.name}</option>)}
                                    </select>
                                </td>
                                <td className="p-3">{sourceText(account.source)}{account.source === 'rule' && <span className="block text-xs text-muted-foreground">{lineName(account.resolved_line_id)}</span>}</td>
                            </tr>)}</tbody>
                        </table>
                    </div>
                </CardContent>
            </Card>
        </div>
    </AuthenticatedLayout>;
}
