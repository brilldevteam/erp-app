import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Armchair, ShoppingBag, ChefHat } from 'lucide-react';
import { formatCurrency } from '@/utils/helpers';

interface OrderSummary { id: number; number: string; lines: number; total: number; ready: number }
interface TableRow { id: number; name: string; seats: number; order: OrderSummary | null }

export default function Floor() {
    const { t } = useTranslation();
    const { tables, takeaway, auth } = usePage<{ tables: TableRow[]; takeaway: OrderSummary[]; auth: any }>().props;
    useFlashMessages();
    const open = (tableId: number | null) => router.post(route('pos.kitchen.open'), { pos_table_id: tableId });
    const can = (p: string) => auth?.user?.permissions?.includes(p);

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('POS'), url: route('pos.index') }, { label: t('Floor') }]}
            pageTitle={t('Floor')}
            pageActions={<div className="flex gap-2">
                <Button size="sm" variant="outline" onClick={() => open(null)}><ShoppingBag className="h-4 w-4 me-1" />{t('Takeaway order')}</Button>
                {can('view-pos-kitchen-screen') && <Button size="sm" variant="outline" onClick={() => router.get(route('pos.kitchen'))}><ChefHat className="h-4 w-4 me-1" />{t('Kitchen')}</Button>}
            </div>}
        >
            <Head title={t('Floor')} />
            {tables.length === 0 && takeaway.length === 0 && (
                <p className="text-sm text-gray-500 dark:text-gray-400">{t('No tables yet.')} {can('manage-pos-tables') && <a className="underline" href={route('pos.tables')}>{t('Add tables')}</a>}</p>
            )}
            <div className="grid grid-cols-2 gap-3 md:grid-cols-4 lg:grid-cols-5">
                {tables.map(tb => (
                    <button key={tb.id} onClick={() => open(tb.id)}
                        className={`rounded-xl border p-4 text-start transition hover:shadow ${tb.order ? 'border-amber-400 bg-amber-50 dark:bg-amber-950/30' : 'border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900'}`}>
                        <div className="flex items-center justify-between">
                            <span className="text-lg font-semibold">{tb.name}</span>
                            <Armchair className="h-4 w-4 text-gray-400" />
                        </div>
                        <div className="mt-1 text-xs text-gray-500 dark:text-gray-400">{tb.seats} {t('seats')}</div>
                        {tb.order ? (
                            <div className="mt-2 text-sm">
                                <div>{tb.order.lines} {t('items')} · {formatCurrency(tb.order.total)}</div>
                                {tb.order.ready > 0 && <div className="mt-1 inline-block rounded bg-green-600 px-2 py-0.5 text-xs text-white">{tb.order.ready} {t('ready to serve')}</div>}
                            </div>
                        ) : <div className="mt-2 text-sm text-green-700 dark:text-green-400">{t('Free')}</div>}
                    </button>
                ))}
                {takeaway.map(o => (
                    <button key={o.id} onClick={() => router.get(route('pos.kitchen.order', o.id))}
                        className="rounded-xl border border-blue-400 bg-blue-50 p-4 text-start dark:bg-blue-950/30">
                        <div className="text-lg font-semibold">{o.number}</div>
                        <div className="text-xs text-gray-500">{t('Takeaway')}</div>
                        <div className="mt-2 text-sm">{o.lines} {t('items')} · {formatCurrency(o.total)}</div>
                    </button>
                ))}
            </div>
        </AuthenticatedLayout>
    );
}
