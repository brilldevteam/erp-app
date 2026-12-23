import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Info, Send } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { Label } from '@/components/ui/label';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Notice, Section } from '../../Components/leave-kit';
import { PushDeviceCard } from '../../Components/push-device-card';

interface Props {
    settings: Record<string, boolean>;
    kinds: string[];
    push_available?: boolean;
    permissions: { manage: boolean };
    [key: string]: unknown;
}

export default function Index() {
    const { t } = useTranslation();
    const { settings, kinds, push_available = true } = usePage<Props>().props;
    useFlashMessages();

    const labels: Record<string, [string, string]> = {
        email_document_expiry: [t('Document expiry'), t('A passport, residence permit or other document is about to expire or has expired.')],
        email_approval_waiting: [t('Approval waiting'), t('A request is waiting for the approver, including reminders.')],
        email_approval_escalated: [t('Approval escalated'), t('A request was not answered in time and has been escalated.')],
        email_leave_due_back: [t('Leave: due back'), t('An employee is due back from leave soon, or a document expires during the leave.')],
        email_leave_overdue: [t('Leave: not returned'), t('An employee has not returned from leave on time.')],
        email_clearance_overdue: [t('Exit clearance overdue'), t('A clearance task of a leaving employee is late.')],
        email_contract_ending: [t('Contract ending'), t('An employment contract ends soon.')],
        email_probation_ending: [t('Probation ending'), t('An employee probation period ends soon.')],
    };

    const form = useForm<Record<string, boolean>>({ ...settings });
    const save = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform(d => Object.fromEntries(Object.entries(d).map(([key, value]) => [key, value ? 1 : 0])));
        form.put(route('hra.notification-settings.update'), { preserveScroll: true });
    };
    const sendTest = () => router.post(route('hra.notification-settings.test'), {}, { preserveScroll: true });
    const master = Boolean(form.data.email_enabled);
    const pushMaster = Boolean(form.data.push_enabled);
    const anyMaster = master || pushMaster;

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Alert settings') }]}
            pageTitle={t('Alert settings')}
        >
            <Head title={t('Alert settings')} />
            <form onSubmit={save} className="mx-auto max-w-[900px] space-y-5 pb-8">
                <Notice tone="amber" icon={Info}>{t('Alerts are always shown inside the system. When e-mail or push is on, the same people also get an e-mail or a notification on their phone or browser. They contain only the employee name and number, the item and a date, never document numbers, salary or loan amounts.')}</Notice>

                <Section title={t('E-mail')}>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="space-y-1">
                            <Label htmlFor="hra-email-enabled">{t('Send alerts by e-mail')}</Label>
                            <p className="text-xs text-muted-foreground">{t('Off until you switch it on.')}</p>
                        </div>
                        <div className="flex items-center gap-3">
                            <Switch id="hra-email-enabled" checked={master} onCheckedChange={v => form.setData('email_enabled', Boolean(v))} aria-label={t('Send alerts by e-mail')} />
                            <span className="text-sm">{master ? t('On') : t('Off')}</span>
                        </div>
                    </div>
                </Section>

                <Section title={t('Push notifications')}>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="space-y-1">
                            <Label htmlFor="hra-push-enabled">{t('Send alerts as push notifications')}</Label>
                            <p className="text-xs text-muted-foreground">{push_available ? t('Off until you switch it on. Each person then turns notifications on for their own phone or browser (HR Alerts page).') : t('Not available: the push component is not installed on this server.')}</p>
                        </div>
                        <div className="flex items-center gap-3">
                            <Switch id="hra-push-enabled" checked={pushMaster} disabled={!push_available} onCheckedChange={v => form.setData('push_enabled', Boolean(v))} aria-label={t('Send alerts as push notifications')} />
                            <span className="text-sm">{pushMaster ? t('On') : t('Off')}</span>
                        </div>
                    </div>
                </Section>

                <PushDeviceCard alwaysShow />

                <Section title={t('Which alerts are sent (e-mail and push)')}>
                    <div className={`space-y-4 ${anyMaster ? '' : 'opacity-60'}`}>
                        {kinds.map(key => {
                            const [label, help] = labels[key] ?? [key, ''];
                            return (
                                <div key={key} className="flex items-center justify-between gap-3">
                                    <div className="space-y-0.5">
                                        <Label htmlFor={`hra-${key}`}>{label}</Label>
                                        <p className="text-xs text-muted-foreground">{help}</p>
                                    </div>
                                    <Switch id={`hra-${key}`} checked={Boolean(form.data[key])} onCheckedChange={v => form.setData(key, Boolean(v))} aria-label={label} />
                                </div>
                            );
                        })}
                    </div>
                </Section>

                <div className="flex flex-wrap justify-between gap-3">
                    <Button type="button" variant="outline" onClick={sendTest}><Send className="me-2 h-4 w-4" />{t('Send me a test email')}</Button>
                    <Button type="submit" disabled={form.processing}>{form.processing ? t('Saving...') : t('Save')}</Button>
                </div>
            </form>
        </AuthenticatedLayout>
    );
}
