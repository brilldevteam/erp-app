import { FormEventHandler, useEffect } from "react";
import AuthLayout from "@/layouts/auth-layout";
import { Head, Link, useForm } from "@inertiajs/react";
import { Label } from "@/components/ui/label";
import { Input } from "@/components/ui/input";
import { Button } from "@/components/ui/button";
import InputError from "@/components/ui/input-error";
import { Checkbox } from "@/components/ui/checkbox";
import { ArrowRight, ShieldCheck } from "lucide-react";

import { useTranslation } from 'react-i18next';
import { useFormFields } from '@/hooks/useFormFields';
import { usePageButtons } from '@/hooks/usePageButtons';

export default function Login({
    status,
    canResetPassword,
    enableRegistration,
}: {
    status?: string;
    canResetPassword: boolean;
    enableRegistration?: boolean;
}) {
    const { t } = useTranslation();
    const { data, setData, post, processing, errors, reset } = useForm({
        email: "",
        password: "",
        remember: false,
        recaptcha_token: null,
    });

    const formFields = useFormFields('getReCaptchFields', data, setData, errors, 'create', t);
    const loginButtons = usePageButtons('getLoginButtons', { t, isLoading: processing });

    useEffect(() => {
        return () => {
            reset("password");
        };
    }, []);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route("login"));
    };

    const inputClass =
        "h-[50px] rounded-xl border-[1.5px] border-[#d3dce8] bg-white px-4 transition focus:border-primary focus-visible:ring-4 focus-visible:ring-primary/15 focus-visible:ring-offset-0 dark:border-slate-600 dark:bg-slate-800";

    return (
        <AuthLayout
            eyebrow={t('Secure sign in')}
            title={t('Welcome back')}
            description={t('Log in with your email and password to continue to your workspace.')}
        >
            <Head title={t('Log in')} />

            {status && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    {status}
                </div>
            )}

            <form onSubmit={submit} className="flex flex-col gap-6">
                <div className="grid gap-[18px]">
                    <div className="grid gap-[7px]">
                        <Label htmlFor="email">{t('Email Address')}</Label>
                        <div className="group relative">
                                                        <Input
                                id="email"
                                type="email"
                                name="email"
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                                required
                                autoFocus
                                tabIndex={1}
                                autoComplete="email"
                                placeholder="email@example.com"
                                aria-invalid={!!errors.email}
                                error={errors.email}
                                className={inputClass}
                            />
                        </div>
                        <InputError message={errors.email} />
                    </div>

                    <div className="grid gap-[7px]">
                        <Label htmlFor="password">{t('Password')}</Label>
                        <div className="group relative">
                                                        <Input
                                id="password"
                                type="password"
                                name="password"
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                                required
                                tabIndex={2}
                                autoComplete="current-password"
                                placeholder={t('Enter your password')}
                                aria-invalid={!!errors.password}
                                error={errors.password}
                                className={inputClass}
                            />
                        </div>
                        <InputError message={errors.password} />
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                        <div className="flex items-center gap-2.5">
                            <Checkbox
                                id="remember"
                                name="remember"
                                checked={data.remember}
                                onCheckedChange={(checked) => setData('remember', !!checked)}
                                tabIndex={3}
                            />
                            <Label htmlFor="remember" className="cursor-pointer text-sm font-medium text-slate-500">{t('Remember me')}</Label>
                        </div>
                        {canResetPassword && (
                            <Link
                                href={route('password.request')}
                                className="text-sm text-primary hover:underline"
                                tabIndex={5}
                            >
                                {t('Forgot password?')}
                            </Link>
                        )}
                    </div>

                    {formFields.map((field) => (
                        <div key={field.id}>
                            {field.component}
                        </div>
                    ))}

                    <Button
                        type="submit"
                        className="auth-shine h-[52px] w-full rounded-xl bg-gradient-to-r from-primary to-primary/75 shadow-lg shadow-primary/30 transition hover:-translate-y-0.5 hover:shadow-xl hover:shadow-primary/40 active:translate-y-0"
                        tabIndex={4}
                        disabled={processing}
                        data-test="login-button"
                    >
                        {processing ? t('Logging in...') : t('Log in')}
                        {!processing && <ArrowRight className="rtl:rotate-180" />}
                    </Button>

                    {loginButtons.length > 0 && (
                        <div className="space-y-2.5">
                            <div className="flex items-center gap-3 text-xs uppercase text-muted-foreground">
                                <span className="h-px flex-1 bg-slate-200 dark:bg-slate-700" />
                                {t('Or continue with')}
                                <span className="h-px flex-1 bg-slate-200 dark:bg-slate-700" />
                            </div>
                            {loginButtons.map((button) => (
                                <div key={button.id}>
                                    {button.component}
                                </div>
                            ))}
                        </div>
                    )}
                </div>

                {enableRegistration && (
                    <div className="text-center text-sm text-muted-foreground">
                        {t("Don't have an account?")}{' '}
                        <Link href={route('register')} tabIndex={6} className="text-primary hover:underline">
                            {t('Sign up')}
                        </Link>
                    </div>
                )}

                <div className="flex items-center justify-center gap-1.5 text-xs text-slate-500">
                    <ShieldCheck className="h-3.5 w-3.5" />
                    {formFields.length > 0
                        ? t('Protected with reCAPTCHA and encrypted login')
                        : t('Your login is encrypted')}
                </div>
            </form>
        </AuthLayout>
    );
}
