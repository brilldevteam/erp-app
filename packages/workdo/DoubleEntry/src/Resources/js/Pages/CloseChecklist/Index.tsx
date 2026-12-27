import { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useFlashMessages } from '@/hooks/useFlashMessages';

interface Row {
    task_id: number; name: string; description: string | null; active: boolean; owner_id: number | null; owner: string | null; due: string | null;
    status: 'done' | 'not_applicable' | 'anomaly' | 'open' | 'overdue'; item_id: number | null; evidence: string | null; evidence_link: string | null;
    completed_by: string | null; completed_at: string | null; flags: string[];
}
interface Task { id: number; name: string; description: string | null; owner_id: number | null; due_days: number | null; sort: number; is_active: boolean }
interface Props {
    enabled: boolean; month: string; state: { month: string; closed: boolean; rows: Row[]; open: number }; tasks: Task[];
    owners: { id: number; name: string }[]; canManage: boolean; canComplete: boolean; userId: number;
    moduleLocks?: { enabled: boolean; modules: ModuleLockRow[] } | null;
}

interface ModuleLockRow { module: string; label: string; locked_through: string | null; reason: string | null; locked_by: string | null; unlock_reason: string | null }

/** Finance phase 2 D4c (PROVISIONAL): module locks with a reason (Zoho). The checklist never blocks closing. */
function ModuleLocksCard({ info }: { info: { enabled: boolean; modules: ModuleLockRow[] } }) {
    const { t } = useTranslation();
    const form = useForm<any>({ module: 'sales', locked_through: '', reason: '' });
    const unlock = useForm<any>({ reason: '' });
    const [unlocking, setUnlocking] = useState<string | null>(null);
    return <Card>
        <CardHeader><CardTitle>{t('Module locks')}</CardTitle></CardHeader>
        <CardContent className="space-y-4 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p>{info.enabled ? t('Module locks are switched on.') : t('Module locks are switched off.')} {t('A locked module refuses its transactions dated on or before the lock date, on top of the closed months.')}</p>
                <Button variant={info.enabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.close-checklist.module-locks.switch'), { enabled: !info.enabled }, { preserveScroll: true })}>{info.enabled ? t('Switch off') : t('Switch on')}</Button>
            </div>
            <table className="w-full"><thead><tr className="text-start text-muted-foreground"><th className="py-1 text-start">{t('Module')}</th><th className="text-start">{t('Locked up to')}</th><th className="text-start">{t('Reason')}</th><th /></tr></thead>
                <tbody>{info.modules.map(m => <tr key={m.module} className="border-t align-top">
                    <td className="py-2">{m.label}</td>
                    <td>{m.locked_through ?? t('Not locked')}</td>
                    <td>{m.locked_through ? `${m.reason ?? ''}${m.locked_by ? ` (${m.locked_by})` : ''}` : (m.unlock_reason ? `${t('Unlocked')}: ${m.unlock_reason}` : '')}</td>
                    <td className="text-end">{info.enabled && m.locked_through && (unlocking === m.module
                        ? <form className="flex gap-2" onSubmit={e => { e.preventDefault(); unlock.post(route('double-entry.close-checklist.module-locks.unlock', m.module), { preserveScroll: true, onSuccess: () => { setUnlocking(null); unlock.reset(); } }); }}>
                            <input className={input} placeholder={t('Reason')} value={unlock.data.reason} onChange={e => unlock.setData('reason', e.target.value)} />
                            <Button size="sm" type="submit" disabled={unlock.processing}>{t('Unlock')}</Button></form>
                        : <Button size="sm" variant="outline" onClick={() => setUnlocking(m.module)}>{t('Unlock')}</Button>)}
                        {unlocking === m.module && unlock.errors.reason && <p className="text-xs text-red-600">{unlock.errors.reason}</p>}</td>
                </tr>)}</tbody></table>
            {info.enabled && <form className="grid gap-2 md:grid-cols-4" onSubmit={e => { e.preventDefault(); form.post(route('double-entry.close-checklist.module-locks.store'), { preserveScroll: true, onSuccess: () => form.reset('reason') }); }}>
                <select className={input} value={form.data.module} onChange={e => form.setData('module', e.target.value)}>{info.modules.map(m => <option key={m.module} value={m.module}>{m.label}</option>)}</select>
                <input type="date" className={input} value={form.data.locked_through} onChange={e => form.setData('locked_through', e.target.value)} />
                <input className={input} placeholder={t('Reason')} value={form.data.reason} onChange={e => form.setData('reason', e.target.value)} />
                <Button type="submit" disabled={form.processing}>{t('Lock module')}</Button>
                {Object.values(form.errors).map((m, i) => <p key={i} className="text-xs text-red-600 md:col-span-4">{m as string}</p>)}
            </form>}
        </CardContent>
    </Card>;
}

const input = 'w-full rounded-md border px-2 py-1 text-sm dark:bg-transparent';

function TaskForm({ task, owners, onDone }: { task?: Task; owners: Props['owners']; onDone?: () => void }) {
    const { t } = useTranslation();
    const form = useForm<any>({ name: task?.name ?? '', description: task?.description ?? '', owner_id: task?.owner_id ?? '', due_days: task?.due_days ?? '', sort: task?.sort ?? 0, is_active: task?.is_active ?? true });
    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => { if (!task) form.reset(); onDone?.(); } };
        task ? form.put(route('double-entry.close-checklist.tasks.update', task.id), opts) : form.post(route('double-entry.close-checklist.tasks.store'), opts);
    };
    return <form onSubmit={submit} className="grid gap-2 md:grid-cols-6">
        <div className="md:col-span-2"><label className="text-xs">{t('Task')}</label><input className={input} value={form.data.name} onChange={e => form.setData('name', e.target.value)} />
            {form.errors.name && <p className="text-xs text-red-600">{form.errors.name}</p>}</div>
        <div><label className="text-xs">{t('Owner')}</label>
            <select className={input} value={form.data.owner_id ?? ''} onChange={e => form.setData('owner_id', e.target.value)}>
                <option value="">{t('Not set')}</option>{owners.map(o => <option key={o.id} value={o.id}>{o.name}</option>)}
            </select>{form.errors.owner_id && <p className="text-xs text-red-600">{form.errors.owner_id}</p>}</div>
        <div><label className="text-xs">{t('Due (days after month end)')}</label><input type="number" min={0} className={input} value={form.data.due_days ?? ''} onChange={e => form.setData('due_days', e.target.value)} />
            {form.errors.due_days && <p className="text-xs text-red-600">{form.errors.due_days}</p>}</div>
        <div><label className="text-xs">{t('Order')}</label><input type="number" min={0} className={input} value={form.data.sort} onChange={e => form.setData('sort', e.target.value)} /></div>
        {task && <label className="flex items-end gap-2 text-sm"><input type="checkbox" checked={!!form.data.is_active} onChange={e => form.setData('is_active', e.target.checked)} />{t('Active')}</label>}
        <div className="md:col-span-5"><label className="text-xs">{t('Description')}</label><input className={input} value={form.data.description ?? ''} onChange={e => form.setData('description', e.target.value)} /></div>
        <div className="flex items-end gap-2"><Button type="submit" size="sm" disabled={form.processing}>{t('Save task')}</Button>
            {onDone && <Button type="button" size="sm" variant="outline" onClick={onDone}>{t('Cancel')}</Button>}</div>
    </form>;
}

function CompleteForm({ row, month, onDone }: { row: Row; month: string; onDone: () => void }) {
    const { t } = useTranslation();
    const form = useForm<any>({ month, status: 'done', evidence: '', evidence_link: '' });
    return <form className="mt-2 space-y-2" onSubmit={e => { e.preventDefault(); form.post(route('double-entry.close-checklist.tasks.complete', row.task_id), { preserveScroll: true, onSuccess: onDone }); }}>
        <select className={input} value={form.data.status} onChange={e => form.setData('status', e.target.value)}>
            <option value="done">{t('Done')}</option><option value="not_applicable">{t('Not applicable this month')}</option><option value="anomaly">{t('Anomaly')}</option>
        </select>
        <textarea className={input} rows={2} placeholder={t('Evidence: what was checked, and where it is')} value={form.data.evidence} onChange={e => form.setData('evidence', e.target.value)} />
        {form.errors.evidence && <p className="text-xs text-red-600">{form.errors.evidence}</p>}
        <input className={input} placeholder={t('Link to the evidence (optional)')} value={form.data.evidence_link} onChange={e => form.setData('evidence_link', e.target.value)} />
        {form.errors.evidence_link && <p className="text-xs text-red-600">{form.errors.evidence_link}</p>}
        {(form.errors as any).task && <p className="text-xs text-red-600">{(form.errors as any).task}</p>}
        {form.errors.month && <p className="text-xs text-red-600">{form.errors.month}</p>}
        <div className="flex gap-2"><Button size="sm" type="submit" disabled={form.processing}>{t('Save')}</Button><Button size="sm" type="button" variant="outline" onClick={onDone}>{t('Cancel')}</Button></div>
    </form>;
}

function UndoForm({ row, onDone }: { row: Row; onDone: () => void }) {
    const { t } = useTranslation();
    const form = useForm<any>({ reason: '' });
    return <form className="mt-2 space-y-2" onSubmit={e => { e.preventDefault(); form.post(route('double-entry.close-checklist.items.undo', row.item_id!), { preserveScroll: true, onSuccess: onDone }); }}>
        <input className={input} placeholder={t('Reason')} value={form.data.reason} onChange={e => form.setData('reason', e.target.value)} />
        {form.errors.reason && <p className="text-xs text-red-600">{form.errors.reason}</p>}
        <div className="flex gap-2"><Button size="sm" type="submit" variant="destructive" disabled={form.processing}>{t('Mark as not done')}</Button><Button size="sm" type="button" variant="outline" onClick={onDone}>{t('Cancel')}</Button></div>
    </form>;
}

/** Shakir Step 5 stage S11 (PROVISIONAL): month-end close checklist. It never closes or reopens a month. */
export default function Index({ enabled, month, state, tasks, owners, canManage, canComplete, userId, moduleLocks }: Props) {
    const { t } = useTranslation();
    useFlashMessages();
    const [editing, setEditing] = useState<number | null>(null);
    const [open, setOpen] = useState<{ id: number; kind: 'complete' | 'undo' } | null>(null);
    const statusText = (s: Row['status']) => ({ done: t('Done'), not_applicable: t('Not applicable this month'), anomaly: t('Anomaly'), overdue: t('Overdue'), open: t('Not done') }[s]);
    const canAct = (r: Row) => enabled && (canManage || (canComplete && r.owner_id === userId));

    return <AuthenticatedLayout breadcrumbs={[{ label: t('Reports') }, { label: t('Close Checklist') }]} pageTitle={t('Close Checklist')}>
        <Head title={t('Close Checklist')} />
        <div className="space-y-6">
            <p className="rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-900">
                {t('Provisional: the month-end close tasks, owners and due dates are waiting for approval by the accounts team. The checklist records tasks only: it never closes or reopens a month and does not stop a closing.')}
            </p>

            <Card><CardContent className="flex flex-wrap items-center justify-between gap-3 p-5">
                <div><p className="font-medium">{enabled ? t('The close checklist is switched on.') : t('The close checklist is switched off.')}</p>
                    {!enabled && <p className="text-sm text-muted-foreground">{t('While it is off, tasks cannot be added or finished, the Accounting Periods page shows no checklist, and the report is empty.')}</p>}</div>
                {canManage && <Button variant={enabled ? 'outline' : 'default'} onClick={() => router.put(route('double-entry.close-checklist.switch'), { enabled: !enabled }, { preserveScroll: true })}>
                    {enabled ? t('Switch off') : t('Switch on')}
                </Button>}
            </CardContent></Card>

            <Card>
                <CardHeader className="flex flex-row flex-wrap items-center justify-between gap-3">
                    <CardTitle>{t('Checklist for the month')}</CardTitle>
                    <div className="flex items-center gap-2 text-sm">
                        <input type="month" className="rounded-md border px-2 py-1 dark:bg-transparent" value={month} onChange={e => e.target.value && router.get(route('double-entry.close-checklist.index'), { month: e.target.value }, { preserveScroll: true })} />
                        <span className={`rounded-full px-2.5 py-1 text-xs font-medium ${state.closed ? 'bg-slate-200 text-slate-700' : 'bg-emerald-50 text-emerald-700'}`}>{state.closed ? t('Closed') : t('Open')}</span>
                    </div>
                </CardHeader>
                <CardContent className="overflow-x-auto">
                    {state.rows.length === 0 ? <p className="text-sm text-muted-foreground">{t('No tasks yet.')}</p> :
                        <table className="w-full text-sm"><thead><tr className="border-b">
                            {[t('Task'), t('Owner'), t('Due date'), t('Status'), t('Finished by'), t('Evidence'), t('Needs a look'), ''].map((h, i) => <th key={i} className="p-2 text-start">{h}</th>)}
                        </tr></thead>
                            <tbody>{state.rows.map(r => <tr key={r.task_id} className={`border-b align-top ${r.flags.length || r.status === 'overdue' ? 'bg-amber-50 dark:bg-amber-950/30' : ''}`}>
                                <td className="p-2"><p className="font-medium">{r.name}{!r.active && ` (${t('switched off')})`}</p>{r.description && <p className="text-xs text-muted-foreground">{r.description}</p>}</td>
                                <td className="p-2">{r.owner ?? t('Not set')}</td>
                                <td className="p-2">{r.due ?? '-'}</td>
                                <td className="p-2">{statusText(r.status)}</td>
                                <td className="p-2">{r.completed_by ? <>{r.completed_by}<br /><span className="text-xs text-muted-foreground">{r.completed_at?.slice(0, 16).replace('T', ' ')}</span></> : '-'}</td>
                                <td className="p-2 max-w-xs break-words">{r.evidence ?? '-'}{r.evidence_link && <><br /><a className="text-primary underline" href={r.evidence_link} target="_blank" rel="noopener noreferrer">{t('Open link')}</a></>}</td>
                                <td className="p-2 text-xs">{r.flags.join(' ')}</td>
                                <td className="p-2 min-w-48">{canAct(r) && (open?.id === r.task_id
                                    ? (open.kind === 'complete' ? <CompleteForm row={r} month={month} onDone={() => setOpen(null)} /> : <UndoForm row={r} onDone={() => setOpen(null)} />)
                                    : (r.item_id ? <Button size="sm" variant="outline" onClick={() => setOpen({ id: r.task_id, kind: 'undo' })}>{t('Mark as not done')}</Button>
                                        : r.active && <Button size="sm" onClick={() => setOpen({ id: r.task_id, kind: 'complete' })}>{t('Mark as done')}</Button>))}</td>
                            </tr>)}</tbody></table>}
                </CardContent>
            </Card>

            {canManage && <Card>
                <CardHeader><CardTitle>{t('Tasks')}</CardTitle></CardHeader>
                <CardContent className="space-y-4">
                    {enabled ? <TaskForm owners={owners} /> : <p className="text-sm text-muted-foreground">{t('Switch the checklist on to add or change tasks.')}</p>}
                    {tasks.map(task => <div key={task.id} className="rounded-md border p-3">
                        {editing === task.id ? <TaskForm task={task} owners={owners} onDone={() => setEditing(null)} /> :
                            <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                                <span><span className="font-medium">{task.name}</span>{!task.is_active && ` (${t('switched off')})`} · {owners.find(o => o.id === task.owner_id)?.name ?? t('Not set')} · {task.due_days === null ? t('No due date') : t('{{days}} days after month end', { days: task.due_days })}</span>
                                {enabled && <Button size="sm" variant="outline" onClick={() => setEditing(task.id)}>{t('Edit')}</Button>}
                            </div>}
                    </div>)}
                </CardContent>
            </Card>}

            {moduleLocks && <ModuleLocksCard info={moduleLocks} />}
        </div>
    </AuthenticatedLayout>;
}
