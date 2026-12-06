import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';

export default function PlanGetStarted({ planId, priceType, users = 0, storage = 0, modules = [], className, fallbackHref }: {
    planId: number;
    priceType: 'monthly' | 'yearly';
    users?: number;
    storage?: number;
    modules?: string[];
    className?: string;
    fallbackHref: string;
}) {
    const { t } = useTranslation();
    const { auth } = usePage().props as any;
    const [processing, setProcessing] = useState(false);

    if (auth?.user?.id && auth.user.type !== 'company') {
        return <a href={fallbackHref} className={className}>{t('Get Started')}</a>;
    }

    return (
        <button type="button" disabled={processing} aria-busy={processing} className={className} onClick={() => {
            setProcessing(true);
            router.post(route('pricing.select-plan'), { plan_id: planId, price_type: priceType, users, storage, modules }, {
                onError: errors => toast.error(String(Object.values(errors)[0] || t('Unable to select this plan. Please try again.'))),
                onFinish: () => setProcessing(false),
            });
        }}>
            {t('Get Started')}
        </button>
    );
}
