import { useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Info, RotateCcw } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Label } from '@/components/ui/label';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Field } from '../../Components/hra-kit';
import { Notice, Section } from '../../Components/leave-kit';
import { Pill } from '@/components/list-kit';

interface UserRow { id: number; name: string; email: string; roles: string[]; status: 'on' | 'pending' | 'off'; last_verified_at: string | null }
interface Props {
    settings: { required: boolean; roles: string; hours: number };
    users: UserRow[];
    role_names: string[];
    [key: string]: unknown;
}

export default function Admin() {
    const { t } = useTranslation();
    const { settings, users, role_names: roleNames } = usePage<Props>().props;
    useFlashMessages();
    const [busy, setBusy] = useState<number | null>(null);
    const form = useForm({ required: settings.required, roles: settings.roles, hours: String(settings.hours) });
    const save = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform(d => ({ ...d, required: d.required ? 1 : 0 }));
        form.put(route('hra.two-factor.settings'), { preserveScroll: true });
    };
    const reset = (u: UserRow) => {
        if (!window.confirm(t('Reset two-step verification for :name?').replace(':name', u.name))) return;
        setBusy(u.id);
        router.post(route('hra.two-factor.reset'), { user_id: u.id }, { preserveScroll: true, onFinish: () => setBusy(null) });
    };
    const label = (s: UserRow['status']) => (s === 'on' ? t('On') : s === 'pending' ? t('Not confirmed') : t('Not set up'));

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Two-step sign-in') }]} pageTitle={t('Two-step sign-in')}>
            <Head title={t('Two-step sign-in')} />
            <div className="mx-auto max-w-[900px] space-y-5 pb-8">
                <Notice tone="amber" icon={Info}>{t('People with these roles must enter an authenticator code before they can open any HR Advanced page. The role names below are placeholders until you confirm them. The ERP sign-in itself does not change.')}</Notice>

                <form onSubmit={save}>
                    <Section title={t('Who must use it')}>
                        <div className="space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-3">
                                <div className="space-y-1">
                                    <Label htmlFor="hra-2fa-required">{t('Require two-step verification')}</Label>
                                    <p className="text-xs text-muted-foreground">{t('When off, nobody is asked for a code.')}</p>
                                </div>
                                <Switch id="hra-2fa-required" checked={form.data.required} onCheckedChange={v => form.setData('required', Boolean(v))} aria-label={t('Require two-step verification')} />
                            </div>
                            <Field label={t('Role names')} error={form.errors.roles} hint={t('Separate role names with commas, for example: hr, payroll, general_manager.')}>
                                <Input dir="ltr" value={form.data.roles} onChange={e => form.setData('roles', e.target.value)} />
                            </Field>
                            {roleNames.length > 0 && <p className="text-xs text-muted-foreground">{t('Roles in this system')}: <bdi dir="ltr">{roleNames.join(', ')}</bdi></p>}
                            <Field label={t('Ask again after (hours)')} error={form.errors.hours} hint={t('How long a verified session stays valid.')} className="max-w-[200px]">
                                <Input type="number" min={1} max={72} dir="ltr" value={form.data.hours} onChange={e => form.setData('hours', e.target.value)} />
                            </Field>
                        </div>
                        <div className="mt-4 flex justify-end"><Button type="submit" disabled={form.processing}>{form.processing ? t('Saving...') : t('Save')}</Button></div>
                    </Section>
                </form>

                <Section title={t('People this applies to')}>
                    {users.length === 0 ? <p className="text-sm text-muted-foreground">{t('Nobody has these roles yet, or the rule is switched off.')}</p> : (
                        <ul className="divide-y rounded-xl border">
                            {users.map(u => (
                                <li key={u.id} className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm">
                                    <div className="min-w-0">
                                        <p className="break-words font-medium">{u.name}</p>
                                        <p className="break-all text-xs text-muted-foreground" dir="ltr">{u.email} - {u.roles.join(', ')}</p>
                                        {u.last_verified_at && <p className="text-xs text-muted-foreground">{t('Last verified')}: <bdi dir="ltr">{u.last_verified_at}</bdi></p>}
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <Pill tone={u.status === 'on' ? 'emerald' : 'amber'}>{label(u.status)}</Pill>
                                        {u.status !== 'off' && <Button type="button" variant="outline" size="sm" disabled={busy === u.id} onClick={() => reset(u)}><RotateCcw className="me-1.5 h-4 w-4" />{t('Reset')}</Button>}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Section>
            </div>
        </AuthenticatedLayout>
    );
}
