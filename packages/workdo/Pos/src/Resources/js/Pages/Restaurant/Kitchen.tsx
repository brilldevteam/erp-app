import { useEffect } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';

interface Item { id: number; name: string; quantity: number; notes: string | null; status: 'sent' | 'preparing' | 'ready' }
interface Ticket { id: number; number: string; table: string | null; since: string | null; items: Item[] }

const NEXT: Record<Item['status'], string> = { sent: 'Start', preparing: 'Ready', ready: 'Served' };

export default function Kitchen() {
    const { t } = useTranslation();
    const { tickets } = usePage<{ tickets: Ticket[] }>().props;
    useFlashMessages();
    // New orders appear without a page refresh.
    useEffect(() => {
        const timer = setInterval(() => router.reload({ only: ['tickets'] }), 10000);
        return () => clearInterval(timer);
    }, []);
    const minutes = (iso: string | null) => (iso ? Math.max(0, Math.round((Date.now() - new Date(iso).getTime()) / 60000)) : 0);

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('POS'), url: route('pos.index') }, { label: t('Kitchen') }]} pageTitle={t('Kitchen')}>
            <Head title={t('Kitchen')} />
            {tickets.length === 0 && <p className="text-sm text-gray-500 dark:text-gray-400">{t('No orders waiting.')}</p>}
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                {tickets.map(tk => (
                    <div key={tk.id} className="rounded-xl border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900">
                        <div className="flex items-center justify-between border-b px-3 py-2 dark:border-gray-700">
                            <span className="font-semibold">{tk.table ?? t('Takeaway')} <span className="text-xs font-normal text-gray-500">{tk.number}</span></span>
                            <span className={`text-xs ${minutes(tk.since) > 15 ? 'font-semibold text-red-600' : 'text-gray-500'}`}>{minutes(tk.since)} {t('min')}</span>
                        </div>
                        <ul className="divide-y divide-gray-100 dark:divide-gray-800">
                            {tk.items.map(i => (
                                <li key={i.id} className="flex items-center gap-2 px-3 py-2 text-sm">
                                    <div className="flex-1">
                                        <div className="font-medium">{i.quantity} × {i.name}</div>
                                        {i.notes && <div className="text-xs text-amber-700 dark:text-amber-400">{i.notes}</div>}
                                        <div className="text-[11px] text-gray-500">{t(i.status)}</div>
                                    </div>
                                    <Button size="sm" variant={i.status === 'preparing' ? 'default' : 'outline'}
                                        onClick={() => router.post(route('pos.kitchen.advance', i.id), {}, { preserveScroll: true, only: ['tickets', 'flash'] })}>{t(NEXT[i.status])}</Button>
                                </li>
                            ))}
                        </ul>
                    </div>
                ))}
            </div>
        </AuthenticatedLayout>
    );
}
