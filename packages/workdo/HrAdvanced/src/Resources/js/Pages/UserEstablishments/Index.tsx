import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Info, Pencil, ShieldCheck } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { EmptyList, IconTile, Pill, RowActions, RowTitle, TableCard, TableRow } from '@/components/list-kit';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Opt, useLocalName } from '../../Components/hra-kit';

interface UserRow { id: number; name: string; email: string | null; type: string; establishment_ids: number[] }

interface Props {
    users: UserRow[];
    establishments: Opt[];
    [key: string]: unknown;
}

const GRID = 'xl:grid-cols-[minmax(0,1.4fr)_minmax(0,2fr)_88px]';

function AssignForm({ user, establishments, onDone }: { user: UserRow; establishments: Opt[]; onDone: () => void }) {
    const { t } = useTranslation();
    const name = useLocalName();
    const [ids, setIds] = useState<number[]>(user.establishment_ids);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');

    const toggle = (id: number, on: boolean) => setIds(prev => on ? [...prev, id] : prev.filter(x => x !== id));
    const save = () => {
        setSaving(true);
        router.put(route('hra.user-establishments.update', user.id), { establishment_ids: ids }, {
            preserveScroll: true,
            onSuccess: onDone,
            onError: errors => setError(Object.values(errors)[0] ?? ''),
            onFinish: () => setSaving(false),
        });
    };

    return (
        <DialogContent>
            <DialogHeader><DialogTitle>{t('Establishment access')}</DialogTitle></DialogHeader>
            <div className="space-y-4">
                <p className="text-sm font-medium">{user.name}</p>
                <div className="flex items-start gap-2 rounded-lg border bg-slate-50 dark:bg-white/5 p-3 text-sm text-muted-foreground">
                    <Info className="mt-0.5 h-4 w-4 shrink-0" />
                    <p>{t('Tick the establishments this person may see. If none are ticked, they can see all establishments.')}</p>
                </div>
                <div className="max-h-64 space-y-2 overflow-y-auto">
                    {establishments.map(e => (
                        <label key={e.id} className="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-sm">
                            <Checkbox checked={ids.includes(e.id)} onCheckedChange={v => toggle(e.id, Boolean(v))} />
                            <span>{name(e.name_en, e.name_ar)}</span>
                        </label>
                    ))}
                </div>
                {error && <p className="text-sm font-medium text-destructive">{error}</p>}
                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" onClick={onDone}>{t('Cancel')}</Button>
                    <Button type="button" disabled={saving} onClick={save}>{saving ? t('Saving...') : t('Save')}</Button>
                </div>
            </div>
        </DialogContent>
    );
}

export default function Index() {
    const { t } = useTranslation();
    const { users, establishments } = usePage<Props>().props;
    const name = useLocalName();
    const [editing, setEditing] = useState<UserRow | null>(null);
    useFlashMessages();

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Establishment Access') }]} pageTitle={t('Establishment Access')}>
            <Head title={t('Establishment Access')} />
            <div className="mx-auto max-w-[1600px] space-y-5 pb-8">
                <div className="flex items-start gap-2 rounded-2xl border bg-background p-4 text-sm text-muted-foreground shadow-sm shadow-slate-200/30">
                    <Info className="mt-0.5 h-4 w-4 shrink-0" />
                    <p>{t('Limit a user to some establishments. A limited user only sees employees, documents and records of those establishments. A user with no establishments selected can see all of them.')}</p>
                </div>
                <TableCard
                    gridClass={GRID}
                    headers={[{ label: t('User') }, { label: t('Can see') }, { label: '' }]}
                    isEmpty={!users.length}
                    empty={<EmptyList icon={ShieldCheck} title={t('No users found')} description={t('Users of your company will be listed here.')} />}
                >
                    {users.map(user => (
                        <TableRow key={user.id} gridClass={GRID} onClick={() => setEditing(user)}>
                            <div className="flex min-w-0 items-center gap-3.5">
                                <IconTile icon={ShieldCheck} tone={user.establishment_ids.length ? 'amber' : 'emerald'} />
                                <RowTitle title={user.name} subtitle={user.email ?? undefined} />
                            </div>
                            <div className="flex flex-wrap gap-1.5">
                                {user.establishment_ids.length === 0
                                    ? <Pill tone="emerald">{t('All establishments')}</Pill>
                                    : user.establishment_ids.map(id => {
                                        const e = establishments.find(x => x.id === id);
                                        return <Pill key={id} tone="amber">{e ? name(e.name_en, e.name_ar) : `#${id}`}</Pill>;
                                    })}
                            </div>
                            <RowActions>
                                <Button variant="ghost" size="icon" className="h-8 w-8 rounded-lg" title={t('Edit')} aria-label={t('Edit')} onClick={() => setEditing(user)}>
                                    <Pencil className="h-4 w-4" />
                                </Button>
                            </RowActions>
                        </TableRow>
                    ))}
                </TableCard>
            </div>
            <Dialog open={Boolean(editing)} onOpenChange={open => !open && setEditing(null)}>
                {editing && <AssignForm key={editing.id} user={editing} establishments={establishments} onDone={() => setEditing(null)} />}
            </Dialog>
        </AuthenticatedLayout>
    );
}
