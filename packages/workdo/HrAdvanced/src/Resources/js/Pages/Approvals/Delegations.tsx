import { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { ArrowRight, Plus, UserCheck } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { Pagination } from '@/components/ui/pagination';
import { EmptyList, Pill } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Field, Paginator, selectClass, todayIso } from '../../Components/hra-kit';
import DateText from '../../Components/DateText';
import { ApprovalNav, Person, SectionCard } from '../../Components/approval-kit';

interface DelegationRow {
    id: number;
    user: Person;
    delegate: Person;
    starts_on: string;
    ends_on: string;
    reason: string | null;
    is_active: boolean;
    is_current: boolean;
    can_revoke: boolean;
}

interface Props {
    scope: 'mine' | 'all';
    rows: Paginator<DelegationRow>;
    delegated_to_me: DelegationRow[];
    users: Array<{ id: number; name: string }>;
    permissions: { manage_others: boolean };
    [key: string]: unknown;
}

function DelegationForm({ users, manageOthers, onDone }: { users: Props['users']; manageOthers: boolean; onDone: () => void }) {
    const { t } = useTranslation();
    const { data, setData, post, processing, errors } = useForm({ user_id: '', delegate_user_id: '', starts_on: todayIso(), ends_on: todayIso(), reason: '' });
    const err = errors as Record<string, string | undefined>;
    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('hra.approvals.delegations.store'), { preserveScroll: true, onSuccess: onDone });
    };
    return (
        <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
            <DialogHeader><DialogTitle>{t('New delegation')}</DialogTitle></DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <p className="text-sm text-muted-foreground">{t('Your delegate can approve for you between these dates. Delegations are not passed on again.')}</p>
                {manageOthers && (
                    <Field label={t('Delegation from')} error={err.user_id} hint={t('Leave empty to delegate your own approvals.')}>
                        <select className={selectClass} value={data.user_id} onChange={e => setData('user_id', e.target.value)}>
                            <option value="">{t('Me')}</option>
                            {users.map(u => <option key={u.id} value={u.id}>{u.name}</option>)}
                        </select>
                    </Field>
                )}
                <Field label={t('Delegate to')} required error={err.delegate_user_id}>
                    <select className={selectClass} value={data.delegate_user_id} onChange={e => setData('delegate_user_id', e.target.value)} required>
                        <option value="">{t('Select a person')}</option>
                        {users.filter(u => String(u.id) !== data.user_id).map(u => <option key={u.id} value={u.id}>{u.name}</option>)}
                    </select>
                </Field>
                <div className="grid gap-4 sm:grid-cols-[repeat(2,minmax(0,1fr))]">
                    <Field label={t('From date')} required error={err.starts_on}>
                        <Input type="date" value={data.starts_on} min={todayIso()} onChange={e => setData('starts_on', e.target.value)} required />
                    </Field>
                    <Field label={t('To date')} required error={err.ends_on}>
                        <Input type="date" value={data.ends_on} min={data.starts_on || todayIso()} onChange={e => setData('ends_on', e.target.value)} required />
                    </Field>
                </div>
                <Field label={t('Reason')} error={err.reason}><Textarea rows={2} maxLength={500} value={data.reason} onChange={e => setData('reason', e.target.value)} /></Field>
                <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <Button type="button" variant="outline" onClick={onDone}>{t('Cancel')}</Button>
                    <Button type="submit" disabled={processing}>{processing ? t('Saving...') : t('Save')}</Button>
                </div>
            </form>
        </DialogContent>
    );
}

function DelegationCard({ row, showUser, onRevoke }: { row: DelegationRow; showUser: boolean; onRevoke?: (row: DelegationRow) => void }) {
    const { t } = useTranslation();
    return (
        <li className="min-w-0 rounded-2xl border bg-background p-4 shadow-sm shadow-slate-200/30">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <p className="flex min-w-0 flex-wrap items-center gap-1.5 break-words font-medium">
                    {showUser && <><span>{row.user.name ?? '-'}</span><ArrowRight className="h-4 w-4 shrink-0 text-muted-foreground rtl:rotate-180" /></>}
                    <span>{row.delegate.name ?? '-'}</span>
                </p>
                {!row.is_active ? <Pill tone="slate">{t('Switched off')}</Pill> : row.is_current ? <Pill tone="emerald">{t('In effect')}</Pill> : <Pill tone="amber">{t('Not in effect')}</Pill>}
            </div>
            <p className="mt-1 text-sm text-muted-foreground"><DateText value={row.starts_on} /> - <DateText value={row.ends_on} /></p>
            {row.reason && <p className="mt-1 break-words text-sm">{row.reason}</p>}
            {onRevoke && row.can_revoke && (
                <div className="mt-3"><Button variant="outline" size="sm" className="h-10 sm:h-9" onClick={() => onRevoke(row)}>{t('Switch off')}</Button></div>
            )}
        </li>
    );
}

export default function Delegations() {
    const { t } = useTranslation();
    const { scope, rows, delegated_to_me, users, permissions } = usePage<Props>().props;
    const [creating, setCreating] = useState(false);
    const [revoking, setRevoking] = useState<DelegationRow | null>(null);
    useFlashMessages();

    const go = (extra: Record<string, unknown>) => router.get(route('hra.approvals.delegations'), { scope, ...extra }, { preserveState: true, replace: true });
    const revoke = () => {
        if (!revoking) return;
        router.post(route('hra.approvals.delegations.revoke', revoking.id), {}, { preserveScroll: true, onFinish: () => setRevoking(null) });
    };
    const tabs: Array<['mine' | 'all', string]> = [['mine', t('My delegations')], ...(permissions.manage_others ? [['all', t('All delegations')] as ['all', string]] : [])];

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Delegations') }]}
            pageTitle={t('Delegations')}
            pageActions={<Button size="sm" onClick={() => setCreating(true)}><Plus className="me-2 h-4 w-4" />{t('New delegation')}</Button>}
        >
            <Head title={t('Delegations')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <ApprovalNav current="delegations" />

                {delegated_to_me.length > 0 && (
                    <SectionCard>
                        <h2 className="mb-3 text-sm font-semibold">{t('Delegated to me')}</h2>
                        <ul className="grid gap-3 lg:grid-cols-[repeat(2,minmax(0,1fr))]">
                            {delegated_to_me.map(r => <DelegationCard key={r.id} row={r} showUser />)}
                        </ul>
                    </SectionCard>
                )}

                {tabs.length > 1 && (
                    <div className="flex gap-1 rounded-xl border bg-slate-50/50 p-1 dark:bg-white/5" role="tablist" aria-label={t('Delegation list')}>
                        {tabs.map(([value, label]) => (
                            <button
                                key={value}
                                role="tab"
                                aria-selected={scope === value}
                                onClick={() => go({ scope: value, page: 1 })}
                                className={`h-10 flex-1 whitespace-nowrap rounded-lg px-3.5 text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary sm:flex-none ${scope === value ? 'bg-background text-foreground shadow-sm ring-1 ring-slate-200 dark:ring-white/10' : 'text-muted-foreground hover:bg-background/70 hover:text-foreground'}`}
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                )}

                {rows.data.length === 0 ? (
                    <div className="rounded-2xl border bg-background">
                        <EmptyList icon={UserCheck} title={t('No delegations')} description={t('Hand your approvals to a colleague while you are away.')}
                            action={<Button className="mt-4" onClick={() => setCreating(true)}><Plus className="me-2 h-4 w-4" />{t('New delegation')}</Button>} />
                    </div>
                ) : (
                    <ul className="grid gap-3 lg:grid-cols-[repeat(2,minmax(0,1fr))]">
                        {rows.data.map(r => <DelegationCard key={r.id} row={r} showUser={scope === 'all'} onRevoke={setRevoking} />)}
                    </ul>
                )}

                {rows.total > rows.per_page && (
                    <div className="rounded-2xl border bg-background px-3"><Pagination data={rows} onPageChange={page => go({ page })} /></div>
                )}
            </div>

            <Dialog open={creating} onOpenChange={open => !open && setCreating(false)}>
                {creating && <DelegationForm users={users} manageOthers={permissions.manage_others} onDone={() => setCreating(false)} />}
            </Dialog>
            <ConfirmationDialog
                open={Boolean(revoking)}
                onOpenChange={open => !open && setRevoking(null)}
                title={t('Switch off delegation')}
                message={t('The delegate will no longer be able to approve for this person. The history is kept.')}
                confirmText={t('Switch off')}
                onConfirm={revoke}
                variant="destructive"
            />
        </AuthenticatedLayout>
    );
}
