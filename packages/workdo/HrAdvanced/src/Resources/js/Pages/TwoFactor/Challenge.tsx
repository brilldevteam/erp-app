import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Field } from '../../Components/hra-kit';
import { Section } from '../../Components/leave-kit';

interface Props { already: boolean; continue_url: string; [key: string]: unknown }

export default function Challenge() {
    const { t } = useTranslation();
    const { already, continue_url: next } = usePage<Props>().props;
    const form = useForm({ code: '' });
    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('hra.two-factor.verify'), { preserveScroll: true, onFinish: () => form.reset('code') });
    };

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Two-step verification') }]} pageTitle={t('Two-step verification')}>
            <Head title={t('Two-step verification')} />
            <div className="mx-auto max-w-[480px] pb-8">
                <Section title={t('Enter your verification code')}>
                    {already ? (
                        <div className="space-y-3 text-sm"><p>{t('You are already verified.')}</p><Button asChild><Link href={next}>{t('Continue')}</Link></Button></div>
                    ) : (
                        <form onSubmit={submit} className="space-y-3">
                            <p className="text-sm text-muted-foreground">{t('Open your authenticator app and type the 6-digit code, or use one of your recovery codes.')}</p>
                            <Field label={t('Code')} required error={form.errors.code}>
                                <Input autoFocus autoComplete="one-time-code" dir="ltr" value={form.data.code} onChange={e => form.setData('code', e.target.value)} />
                            </Field>
                            <div className="flex justify-end"><Button type="submit" disabled={form.processing || form.data.code.trim() === ''}>{form.processing ? t('Checking...') : t('Verify')}</Button></div>
                        </form>
                    )}
                </Section>
            </div>
        </AuthenticatedLayout>
    );
}
