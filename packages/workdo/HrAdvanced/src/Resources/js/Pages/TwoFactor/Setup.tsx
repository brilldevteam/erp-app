import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Info, ShieldCheck } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Field } from '../../Components/hra-kit';
import { Notice, Section } from '../../Components/leave-kit';

interface Props {
    qr_svg: string | null;
    secret: string | null;
    enabled: boolean;
    recovery_left: number;
    required: boolean;
    verified: boolean;
    continue_url: string;
    recovery_codes: string[] | null;
    [key: string]: unknown;
}

export default function Setup() {
    const { t } = useTranslation();
    const { qr_svg: qr, secret, enabled, recovery_left: left, required, continue_url: next, recovery_codes: codes } = usePage<Props>().props;
    useFlashMessages();
    const form = useForm({ code: '' });
    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('hra.two-factor.confirm'), { preserveScroll: true });
    };

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('HR Advanced') }, { label: t('Two-step verification') }]} pageTitle={t('Two-step verification')}>
            <Head title={t('Two-step verification')} />
            <div className="mx-auto max-w-[640px] space-y-5 pb-8">
                {required && !enabled && <Notice tone="amber" icon={Info}>{t('Your role must use two-step verification before it can open HR Advanced. Set it up now with an authenticator app.')}</Notice>}

                {codes && codes.length > 0 && (
                    <Section title={t('Recovery codes')}>
                        <p className="mb-3 text-sm text-muted-foreground">{t('Keep these codes somewhere safe. Each one works once if you lose your phone. They are not shown again.')}</p>
                        <ul className="grid grid-cols-2 gap-2 font-mono text-sm" dir="ltr">
                            {codes.map(code => <li key={code} className="rounded-lg border bg-muted/40 px-3 py-2 text-center tracking-wider">{code}</li>)}
                        </ul>
                        <div className="mt-4 flex justify-end"><Button asChild><Link href={next}>{t('Continue')}</Link></Button></div>
                    </Section>
                )}

                {enabled && !(codes && codes.length > 0) && (
                    <Section title={t('Two-step verification is on')}>
                        <p className="flex items-center gap-2 text-sm"><ShieldCheck className="h-4 w-4 text-emerald-600" />{t('Your authenticator app protects HR Advanced for your account.')}</p>
                        <p className="mt-2 text-sm text-muted-foreground">{t('Recovery codes left')}: <bdi dir="ltr">{left}</bdi></p>
                        <p className="mt-2 text-xs text-muted-foreground">{t('Lost your phone? Ask the company owner to reset it, or use a recovery code.')}</p>
                    </Section>
                )}

                {!enabled && qr && (
                    <Section title={t('Set up an authenticator app')}>
                        <ol className="mb-4 list-decimal space-y-1 ps-5 text-sm text-muted-foreground">
                            <li>{t('Open an authenticator app (Microsoft Authenticator, Google Authenticator or similar).')}</li>
                            <li>{t('Scan this code, or type the key by hand.')}</li>
                            <li>{t('Type the 6-digit code the app shows, then confirm.')}</li>
                        </ol>
                        <div className="flex flex-col items-center gap-3">
                            <div className="rounded-xl border bg-white p-3" dir="ltr" dangerouslySetInnerHTML={{ __html: qr }} />
                            {secret && <code className="break-all rounded bg-muted px-2 py-1 text-xs" dir="ltr">{secret}</code>}
                        </div>
                        <form onSubmit={submit} className="mt-5 space-y-3">
                            <Field label={t('6-digit code')} required error={form.errors.code}>
                                <Input inputMode="numeric" autoComplete="one-time-code" maxLength={8} dir="ltr" value={form.data.code} onChange={e => form.setData('code', e.target.value)} />
                            </Field>
                            <div className="flex justify-end"><Button type="submit" disabled={form.processing || form.data.code.trim() === ''}>{form.processing ? t('Saving...') : t('Confirm')}</Button></div>
                        </form>
                    </Section>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
