import { useMemo, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Minus, Plus, Send, Receipt, X } from 'lucide-react';
import { formatCurrency } from '@/utils/helpers';

interface Line { id: number; name: string; price: number; quantity: number; notes: string | null; status: string }
interface Order { id: number; number: string; status: string; table: string | null; items: Line[] }
interface Dish { id: number; name: string; price: number; category_id: number | null }

const STATUS_STYLE: Record<string, string> = {
    draft: 'bg-gray-200 text-gray-800 dark:bg-gray-700 dark:text-gray-100',
    sent: 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-100',
    preparing: 'bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-100',
    ready: 'bg-green-600 text-white',
    served: 'bg-gray-100 text-gray-500 dark:bg-gray-800',
    cancelled: 'bg-red-100 text-red-700 line-through',
};

export default function OrderPage() {
    const { t } = useTranslation();
    const { order, menu, categories, canCharge } = usePage<{ order: Order; menu: Dish[]; categories: { id: number; name: string }[]; canCharge: boolean }>().props;
    const [cat, setCat] = useState<number | null>(null);
    const [search, setSearch] = useState('');
    useFlashMessages();
    const isOpen = order.status === 'open';
    const live = order.items.filter(i => i.status !== 'cancelled');
    const total = live.reduce((s, i) => s + i.price * i.quantity, 0);
    const drafts = live.filter(i => i.status === 'draft').length;
    const dishes = useMemo(() => menu.filter(d => (cat === null || d.category_id === cat) && d.name.toLowerCase().includes(search.toLowerCase())), [menu, cat, search]);
    const post = (name: string, params: any, data: any = {}) => router.post(route(name, params), data, { preserveScroll: true });

    return (
        <AuthenticatedLayout
            breadcrumbs={[{ label: t('POS'), url: route('pos.index') }, { label: t('Floor'), url: route('pos.floor') }, { label: order.table ?? order.number }]}
            pageTitle={`${order.table ?? t('Takeaway')} · ${order.number}`}
        >
            <Head title={order.number} />
            <div className="grid gap-4 lg:grid-cols-[1fr_380px]">
                <div>
                    <Input placeholder={t('Search menu')} value={search} onChange={e => setSearch(e.target.value)} className="mb-3" />
                    <div className="mb-3 flex flex-wrap gap-2">
                        <Button size="sm" variant={cat === null ? 'default' : 'outline'} onClick={() => setCat(null)}>{t('All')}</Button>
                        {categories.map(c => <Button key={c.id} size="sm" variant={cat === c.id ? 'default' : 'outline'} onClick={() => setCat(c.id)}>{c.name}</Button>)}
                    </div>
                    <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-4">
                        {dishes.map(d => (
                            <button key={d.id} disabled={!isOpen} onClick={() => post('pos.kitchen.items.add', order.id, { product_id: d.id, quantity: 1 })}
                                className="rounded-lg border border-gray-200 bg-white p-3 text-start hover:border-primary hover:shadow disabled:opacity-50 dark:border-gray-700 dark:bg-gray-900">
                                <div className="text-sm font-medium">{d.name}</div>
                                <div className="text-xs text-gray-500 dark:text-gray-400">{formatCurrency(d.price)}</div>
                            </button>
                        ))}
                    </div>
                </div>

                <div className="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
                    {order.items.length === 0 && <p className="py-6 text-center text-sm text-gray-500">{t('Tap a dish to add it.')}</p>}
                    <ul className="divide-y divide-gray-100 dark:divide-gray-800">
                        {order.items.map(i => (
                            <li key={i.id} className="flex items-center gap-2 py-2 text-sm">
                                <div className="flex-1">
                                    <div className={i.status === 'cancelled' ? 'line-through text-gray-400' : ''}>{i.name} × {i.quantity}</div>
                                    <span className={`mt-0.5 inline-block rounded px-1.5 py-0.5 text-[11px] ${STATUS_STYLE[i.status]}`}>{t(i.status)}</span>
                                    {isOpen && i.status === 'draft' ? (
                                        <Input key={`${i.id}-${i.notes ?? ''}`} defaultValue={i.notes ?? ''} maxLength={255} placeholder={t('Kitchen note, e.g. no onions')} aria-label={t('Kitchen note')} className="mt-1 h-8 text-xs"
                                            onKeyDown={e => e.key === 'Enter' && e.currentTarget.blur()}
                                            onBlur={e => e.target.value.trim() !== (i.notes ?? '') && router.put(route('pos.kitchen.items.update', [order.id, i.id]), { quantity: i.quantity, notes: e.target.value.trim() }, { preserveScroll: true })} />
                                    ) : i.notes && <div className="mt-0.5 text-xs text-amber-700 dark:text-amber-400">{i.notes}</div>}
                                </div>
                                <span className="tabular-nums">{formatCurrency(i.price * i.quantity)}</span>
                                {isOpen && i.status === 'draft' && <>
                                    <Button size="icon" variant="outline" className="h-7 w-7" aria-label={t('Less')}
                                        onClick={() => router.put(route('pos.kitchen.items.update', [order.id, i.id]), { quantity: i.quantity - 1 }, { preserveScroll: true })}><Minus className="h-3 w-3" /></Button>
                                    <Button size="icon" variant="outline" className="h-7 w-7" aria-label={t('More')}
                                        onClick={() => router.put(route('pos.kitchen.items.update', [order.id, i.id]), { quantity: Math.min(99, i.quantity + 1) }, { preserveScroll: true })}><Plus className="h-3 w-3" /></Button>
                                </>}
                                {isOpen && !['draft', 'cancelled'].includes(i.status) && (
                                    <Button size="icon" variant="ghost" className="h-7 w-7" aria-label={t('Cancel item')}
                                        onClick={() => confirm(t('Cancel this item?')) && post('pos.kitchen.items.cancel', [order.id, i.id])}><X className="h-3 w-3 text-red-600" /></Button>
                                )}
                                {i.status === 'ready' && isOpen && <Button size="sm" onClick={() => post('pos.kitchen.advance', i.id)}>{t('Served')}</Button>}
                            </li>
                        ))}
                    </ul>
                    <div className="mt-3 flex items-center justify-between border-t pt-3 text-base font-semibold dark:border-gray-700">
                        <span>{t('Total')}</span><span>{formatCurrency(total)}</span>
                    </div>
                    {isOpen ? (
                        <div className="mt-3 grid gap-2">
                            <Button disabled={drafts === 0} onClick={() => post('pos.kitchen.send', order.id)}><Send className="h-4 w-4 me-1" />{t('Send to kitchen')} {drafts > 0 && `(${drafts})`}</Button>
                            {canCharge && <Button variant="outline" disabled={live.length === 0} onClick={() => post('pos.kitchen.charge', order.id)}><Receipt className="h-4 w-4 me-1" />{t('Bill and pay')}</Button>}
                            <Button variant="ghost" className="text-red-600" onClick={() => confirm(t('Cancel the whole order?')) && post('pos.kitchen.cancel', order.id)}>{t('Cancel order')}</Button>
                        </div>
                    ) : <p className="mt-3 text-center text-sm text-gray-500">{t('This order is closed.')}</p>}
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
