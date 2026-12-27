import { Head, Link, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import CwipFields, { CwipOptions } from './CwipFields';

interface JournalLine { account_id: number | null; account: string; side: 'debit' | 'credit'; debit: number; credit: number }
interface Cost { id: number; type: string; number: string | null; date: string | null; label: string | null; url: string | null; linked_amount: number; amount: number | null; closed: boolean; flags: string[] }
interface SourceLine { line_id: number; number: string; date: string; status: string; label: string; amount: number; final: boolean; cancelled?: boolean; linked: boolean }
interface Detail { costs: Cost[]; total: number; excluded: number; capitalisation: JournalLine[]; capitalisation_ready: boolean; capitalisation_blockers: string[]; flags: [string, string][] }

const money = (v: number | null, unknown: string) => v === null ? unknown : v.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/** Shakir Step 5 stage S9 (PROVISIONAL): one CWIP project, its cost lines and the capitalisation it would post. Nothing is posted. */
export default function Show({ enabled, project, detail, lookup, options }: {
    enabled: boolean; project: any; detail: Detail; lookup: { type: string; number: string; lines: SourceLine[] } | null; options: CwipOptions;
}) {
    const { t } = useTranslation();
    useFlashMessages();
    const U = t('Not counted');
    const open = project.status !== 'cancelled';
    const [editing, setEditing] = useState(false);
    const [type, setType] = useState(lookup?.type ?? 'purchase_invoice');
    const [number, setNumber] = useState(lookup?.number ?? '');
    const form = useForm<any>({ name: project.name, cwip_account_id: project.cwip_account_id ?? '', asset_account_id: project.asset_account_id ?? '', asset_category_id: project.asset_category_id ?? '',
        expected_completion_date: project.expected_completion_date ?? '', notes: project.notes ?? '', status: project.status });
    const costForm = useForm<any>({ source_type: '', source_line_id: '', notes: '' });
    const cancelForm = useForm<any>({ reason: '' });
    const errors: any = { ...costForm.errors, ...cancelForm.errors, ...form.errors };
    const error = (key: string) => errors[key] && <span className="block text-xs text-red-600 dark:text-red-300">{errors[key]}</span>;
    const input = 'h-9 w-full rounded-md border bg-background px-3 text-sm';
    const find = (e: React.FormEvent) => { e.preventDefault(); router.get(route('double-entry.cwip.show', project.id), { lookup_type: type, lookup_number: number }, { preserveScroll: true, preserveState: true, only: ['lookup'] }); };
    const link = (line: SourceLine) => costForm.transform(() => ({ source_type: lookup!.type, source_line_id: line.line_id, notes: '' }));

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Reports') }, { label: t('Capital Work in Progress'), url: route('double-entry.cwip.index') }, { label: project.number }]} pageTitle={project.number}>
        <Head title={project.number} />
        <div className="space-y-6">
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {t('Preview only: nothing is posted, no asset is created and nothing is depreciated. Capitalisation stays switched off until the accounts team approves the rule.')}
            </p>
            {detail.flags.length > 0 && <div className="rounded-md border border-red-300 bg-red-50 px-3 py-2 text-sm text-red-800 dark:bg-red-950/40 dark:text-red-200">
                <p className="font-medium">{t('Needs a look')}</p>
                <ul className="list-disc ps-5">{detail.flags.map((f, i) => <li key={i}>{f[1]}</li>)}</ul>
            </div>}

            <Card>
                <CardHeader><CardTitle>{project.number} - {project.name}</CardTitle></CardHeader>
                <CardContent className="grid gap-2 text-sm md:grid-cols-3">
                    <p>{t('Status')}: {project.status_label}{project.status === 'cancelled' && ` - ${project.cancel_reason}`}</p>
                    <p>{t('CWIP account')}: {project.cwip_account}</p>
                    <p>{t('Fixed asset account')}: {project.asset_account}</p>
                    <p>{t('Asset category')}: {project.asset_category ?? t('Not set')}</p>
                    <p>{t('Expected completion date')}: {project.expected_completion_date ?? '-'}</p>
                    <p>{t('Cost (counted lines)')}: {money(detail.total, U)}</p>
                    {project.notes && <p className="md:col-span-3">{t('Notes')}: {project.notes}</p>}
                </CardContent>
            </Card>

            <Card>
                <CardHeader><CardTitle>{t('Capitalisation preview')}</CardTitle></CardHeader>
                <CardContent className="space-y-2 text-sm">
                    {detail.capitalisation_ready
                        ? <p className="text-sm text-muted-foreground">{t('Preview complete. It is still not posted: capitalisation is switched off until the accounts team approves the rule.')}</p>
                        : <div className="rounded-md border border-amber-300 bg-amber-50 p-2 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950 dark:text-amber-100">
                            <p className="font-medium">{t('Not ready to post')}</p>
                            <ul className="list-disc ps-5">{detail.capitalisation_blockers.map((b, i) => <li key={i}>{b}</li>)}</ul></div>}
                    {detail.capitalisation.map((l, i) => <div key={i}>{l.side === 'credit' ? `${t('Cr')} ${l.account} ${money(l.credit, U)}` : `${t('Dr')} ${l.account} ${money(l.debit, U)}`}</div>)}
                    <Button disabled variant="outline" title={t('Capitalisation is switched off until the accounts team approves the rule.')}>{t('Capitalise (switched off)')}</Button>
                </CardContent>
            </Card>

            {open && enabled && <Card>
                <CardHeader><CardTitle>{t('Link a cost line')}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    <form onSubmit={find} className="grid gap-3 md:grid-cols-4 md:items-end">
                        <label className="text-sm">{t('Source')}<select className={input} value={type} onChange={e => setType(e.target.value)} aria-label={t('Source')}>
                            {options.sources.map(s => <option key={s.value} value={s.value}>{s.label}</option>)}</select></label>
                        <label className="text-sm md:col-span-2">{type === 'purchase_invoice' ? t('Bill number') : t('Journal number')}
                            <input className={input} value={number} onChange={e => setNumber(e.target.value)} aria-label={t('Source document number')} /></label>
                        <Button type="submit" variant="outline">{t('Find lines')}</Button>
                    </form>
                    {error('source_line_id')}
                    {lookup && (lookup.lines.length === 0
                        ? <p className="text-sm text-red-600 dark:text-red-300">{t('No document {{number}} of this kind was found in this company.', { number: lookup.number })}</p>
                        : <table className="w-full text-sm"><thead><tr className="border-b"><th className="p-2 text-start">{t('Line')}</th><th className="p-2 text-start">{t('Status')}</th><th className="p-2 text-end">{t('Amount')}</th><th className="p-2" /></tr></thead>
                            <tbody>{lookup.lines.map(line => <tr key={line.line_id} className="border-b">
                                <td className="p-2">{line.number} - {line.label}</td>
                                <td className="p-2">{line.status}{line.cancelled && ` (${t('cancelled')})`}</td>
                                <td className="p-2 text-end">{money(line.amount, U)}</td>
                                <td className="p-2 text-end">{line.linked ? <span className="text-xs text-muted-foreground">{t('Already linked')}</span> :
                                    <Button size="sm" variant="outline" type="button" disabled={costForm.processing} onClick={() => { link(line); costForm.post(route('double-entry.cwip.costs.store', project.id), { preserveScroll: true }); }}>{t('Link this line')}</Button>}</td>
                            </tr>)}</tbody></table>)}

                    {!editing ? <Button variant="outline" onClick={() => setEditing(true)}>{t('Edit project')}</Button> :
                        <form className="space-y-3" onSubmit={e => { e.preventDefault(); form.put(route('double-entry.cwip.update', project.id), { preserveScroll: true, onSuccess: () => setEditing(false) }); }}>
                            <CwipFields form={form} options={options} />
                            <label className="text-sm">{t('Status')}<select className={input} value={form.data.status} onChange={e => form.setData('status', e.target.value)} aria-label={t('Status')}>
                                <option value="under_construction">{t('Under construction')}</option><option value="ready">{t('Ready to capitalise')}</option></select></label>
                            <div className="flex gap-2"><Button type="submit" disabled={form.processing}>{t('Save project')}</Button><Button type="button" variant="outline" onClick={() => setEditing(false)}>{t('Close')}</Button></div>
                        </form>}
                    <form className="flex flex-wrap items-end gap-2" onSubmit={e => { e.preventDefault(); cancelForm.post(route('double-entry.cwip.cancel', project.id), { preserveScroll: true }); }}>
                        <label className="text-sm">{t('Reason to cancel')}<input className={input} value={cancelForm.data.reason} onChange={e => cancelForm.setData('reason', e.target.value)} aria-label={t('Reason to cancel')} />{error('reason')}</label>
                        <Button type="submit" variant="outline" disabled={cancelForm.processing}>{t('Cancel project')}</Button>
                    </form>
                    {error('project')}
                </CardContent>
            </Card>}

            <Card>
                <CardHeader><CardTitle>{t('Cost lines')}</CardTitle></CardHeader>
                <CardContent className="overflow-x-auto">
                    {detail.costs.length === 0 ? <p className="text-sm text-muted-foreground">{t('No cost lines are linked yet.')}</p> :
                        <table className="w-full text-sm"><thead><tr className="border-b">{[t('Source'), t('Source document'), t('Date'), t('Line'), t('Amount when linked'), t('Cost'), t('Needs a look'), ''].map((h, i) => <th key={i} className="p-2 text-start">{h}</th>)}</tr></thead>
                            <tbody>{detail.costs.map(c => <tr key={c.id} className={`border-b align-top ${c.flags.length ? 'bg-amber-50 dark:bg-amber-950/30' : ''}`}>
                                <td className="p-2">{c.type}</td>
                                <td className="p-2">{c.url ? <a className="text-primary underline" href={c.url}>{c.number}</a> : (c.number ?? t('Source line no longer exists'))}</td>
                                <td className="p-2">{c.date}{c.closed && <span className="block text-xs text-amber-800 dark:text-amber-200">{t('Closed period')}</span>}</td>
                                <td className="p-2">{c.label}</td>
                                <td className="p-2 text-end">{money(c.linked_amount, U)}</td>
                                <td className="p-2 text-end">{money(c.amount, U)}</td>
                                <td className="p-2 text-xs">{c.flags.join(' ')}</td>
                                <td className="p-2 text-end">{open && enabled && <Button size="sm" variant="ghost" onClick={() => router.delete(route('double-entry.cwip.costs.destroy', c.id), { preserveScroll: true })}>{t('Remove')}</Button>}</td>
                            </tr>)}</tbody></table>}
                </CardContent>
            </Card>
            <Link className="text-sm text-primary underline" href={route('double-entry.cwip.index')}>{t('Back to projects')}</Link>
        </div>
    </AuthenticatedLayout>;
}
