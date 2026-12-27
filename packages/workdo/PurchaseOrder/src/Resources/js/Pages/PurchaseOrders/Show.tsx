import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useState } from 'react';
import { AlertCircle, Ban, Check, ChevronDown, Download, Edit, Eye, FilePlus2, FileText, History, Lock, Mail, MapPin, MoreHorizontal, Package, Paperclip, Phone, ReceiptText, Send, ShoppingCart, Trash2, Truck, UserRound, Warehouse, X } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { formatDate, formatDateTime } from '@/utils/helpers';
import { displayEmail } from '@/utils/display-email';

const tones: Record<string, [string, string]> = {
    draft: ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400'],
    pending_approval: ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
    approved: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    issued: ['border-blue-200 dark:border-blue-800/60 bg-blue-50/70 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300', 'bg-blue-500'],
    closed: ['border-slate-200 dark:border-white/10 bg-slate-100 dark:bg-white/5 text-slate-700 dark:text-slate-300', 'bg-slate-500'],
    rejected: ['border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300', 'bg-rose-500'],
    cancelled: ['border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300', 'bg-rose-500'],
    unbilled: ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400'],
    partially_billed: ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
    billed: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    paid: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    received: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    posted: ['border-blue-200 dark:border-blue-800/60 bg-blue-50/70 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300', 'bg-blue-500'],
};
const steps: Array<[string, string]> = [['draft', 'Draft'], ['pending_approval', 'Waiting for approval'], ['approved', 'Approved'], ['issued', 'Issued'], ['closed', 'Closed']];
const label = (value?: string) => String(value || '').replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase());
const num = (value: any) => Number(value || 0);
const money = (value: any, currency?: string) => `${num(value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}${currency ? ` ${currency}` : ''}`;
const actionNames: Record<string, string> = { submit: 'Submitted for approval', approve: 'Approved', reject: 'Rejected', issue: 'Issued to vendor', cancel: 'Cancelled', close: 'Closed', bill_cancelled: 'Bill cancelled' };
const qty = (value: any) => num(value).toLocaleString(undefined, { maximumFractionDigits: 2 });

// Dates come as plain "YYYY-MM-DD" or a UTC timestamp of local midnight; read them as a local calendar day.
function day(value?: string | null) {
    const raw = String(value || '');
    const plain = raw.match(/^(\d{4})-(\d{2})-(\d{2})$/);
    const parsed = plain ? new Date(Number(plain[1]), Number(plain[2]) - 1, Number(plain[3])) : new Date(raw);
    if (!raw || Number.isNaN(parsed.getTime())) return null;
    return new Date(parsed.getFullYear(), parsed.getMonth(), parsed.getDate());
}

function Pill({ value, t }: { value: string; t: (key: string) => string }) {
    const tone = tones[value] || tones.draft;
    return <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{t(label(value))}</span>;
}

function Metric({ label: text, value, icon: Icon, tone = 'text-foreground', note }: { label: string; value: string; icon: any; tone?: string; note?: string }) {
    return <Card><CardContent className="flex items-start justify-between gap-3 p-5"><div className="min-w-0"><p className="text-xs font-medium uppercase tracking-wider text-muted-foreground">{text}</p><p className={`mt-2 truncate text-2xl font-semibold ${tone}`}>{value}</p>{note && <p className="mt-1 truncate text-xs text-muted-foreground" title={note}>{note}</p>}</div><span className="shrink-0 rounded-xl bg-primary/10 p-2.5 text-primary"><Icon className="h-5 w-5" /></span></CardContent></Card>;
}

function Row({ label: text, value }: { label: string; value?: any }) {
    return <div className="flex justify-between gap-4 text-sm"><span className="shrink-0 text-muted-foreground">{text}</span><span className="min-w-0 break-words text-right font-medium">{value}</span></div>;
}

export default function Show({ order, goodsReceiptsEnabled }: any) {
    const { t } = useTranslation();
    const { auth }: any = usePage().props;
    const can = (permission: string) => Boolean(auth?.user?.permissions?.includes(permission));
    const act = (action: string) => router.post(route('purchase-orders.workflow', [order.id, action]));
    const status: string = order.order_status;
    const deletable = status === 'draft' || (status === 'cancelled' && order.billing_status === 'unbilled');
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'purchase-orders.destroy', defaultMessage: t('Delete purchase order :number? This cannot be undone.').replace(':number', order.purchase_order_number) });

    const items: any[] = order.items || [];
    const histories: any[] = order.histories || [];
    const links: any[] = order.invoice_links || [];
    const receipts: any[] = order.goods_receipts || [];
    const attachments: any[] = order.attachments || [];
    const vendor = order.vendor_details;
    const vendorName = vendor?.company_name || order.vendor?.name || t('No vendor');
    const currency = order.currency_code;
    const orderedQty = items.reduce((sum, item) => sum + num(item.quantity), 0);
    const billedQty = items.reduce((sum, item) => sum + Math.min(num(item.billed_quantity), num(item.quantity)), 0);
    const billedPercent = orderedQty > 0 ? Math.round(billedQty / orderedQty * 100) : 0;
    const discount = num(order.line_discount_amount) + num(order.document_discount_amount);

    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const delivery = day(order.expected_delivery_date);
    const open = !['closed', 'cancelled', 'rejected'].includes(status);
    const daysToDelivery = delivery ? Math.round((delivery.getTime() - today.getTime()) / 86400000) : null;
    const deliveryNote = !delivery ? t('No delivery date') : !open ? t('Order is :status').replace(':status', t(label(status)).toLowerCase())
        : daysToDelivery === 0 ? t('Due today') : daysToDelivery! > 0 ? t(':days days to go').replace(':days', String(daysToDelivery)) : t(':days days late').replace(':days', String(-daysToDelivery!));
    const late = open && daysToDelivery !== null && daysToDelivery < 0;

    // Rejected or cancelled orders stop on the step they were at; read it from the history.
    const stopped = status === 'rejected' || status === 'cancelled';
    const stoppedFrom = stopped ? histories.find(h => h.to_status === status)?.from_status || 'draft' : null;
    const currentIndex = steps.findIndex(([value]) => value === (stopped ? stoppedFrom : status));

    const primary: Array<{ key: string; text: string; icon: any; run: () => void }> = [];
    if (status === 'draft' && can('submit-purchase-orders')) primary.push({ key: 'submit', text: t('Submit for approval'), icon: Send, run: () => act('submit') });
    if (status === 'pending_approval' && can('approve-purchase-orders')) primary.push({ key: 'approve', text: t('Approve'), icon: Check, run: () => act('approve') });
    if (status === 'approved' && can('issue-purchase-orders')) primary.push({ key: 'issue', text: t('Issue to vendor'), icon: Send, run: () => act('issue') });
    if (status === 'issued' && order.receipt_status !== 'received' && goodsReceiptsEnabled && can('create-goods-receipts')) primary.push({ key: 'receive', text: t('Receive goods'), icon: Truck, run: () => router.visit(route('goods-receipts.create', order.id)) });
    if (status === 'issued' && can('convert-purchase-orders')) primary.push({ key: 'convert', text: t('Convert to bill'), icon: FilePlus2, run: () => router.visit(route('purchase-orders.conversion', order.id)) });
    if (status === 'issued' && order.billing_status === 'billed' && can('close-purchase-orders')) primary.push({ key: 'close', text: t('Close order'), icon: Lock, run: () => act('close') });
    const canReject = status === 'pending_approval' && can('reject-purchase-orders');
    const canEdit = status === 'draft' && can('edit-purchase-orders');
    const canCancel = ['draft', 'pending_approval', 'approved'].includes(status) && can('cancel-purchase-orders');
    const canCloseEarly = status === 'issued' && order.billing_status !== 'billed' && can('close-purchase-orders') && can('close-early-purchase-orders');
    const [closingEarly, setClosingEarly] = useState(false);
    const closeEarly = () => router.post(route('purchase-orders.workflow', [order.id, 'close']), { early_close: true }, { onFinish: () => setClosingEarly(false) });
    const canDelete = deletable && can('delete-purchase-orders');

    const attention = [
        late && t('Delivery is :days days late').replace(':days', String(-daysToDelivery!)),
        status === 'pending_approval' && t('Waiting for approval before it can be issued'),
        status === 'approved' && t('Approved – issue it to the vendor'),
        status === 'issued' && order.billing_status !== 'billed' && t('Not fully billed yet'),
        status === 'issued' && order.billing_status === 'billed' && t('Fully billed – ready to close'),
    ].filter(Boolean) as string[];

    const address = (text?: string) => text ? <p className="whitespace-pre-line break-words text-sm">{text}</p> : <p className="text-sm text-muted-foreground">{t('Not provided')}</p>;

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('Purchase Orders'), url: route('purchase-orders.index') }, { label: order.purchase_order_number }]} pageTitle="">
            <Head title={order.purchase_order_number} />
            <div className="mx-auto max-w-[1500px] space-y-5 pb-8">
                <section className="rounded-2xl border bg-background p-5 shadow-sm sm:p-6">
                    <div className="flex flex-col gap-5 xl:flex-row xl:items-start xl:justify-between">
                        <div className="flex min-w-0 flex-1 items-start gap-3">
                            <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"><ShoppingCart className="h-6 w-6" /></span>
                            <div className="min-w-0 flex-1">
                                <div className="flex min-w-0 flex-wrap items-center gap-2"><h1 className="min-w-0 truncate text-xl font-semibold sm:text-2xl" title={order.purchase_order_number}>{order.purchase_order_number}</h1><Pill value={status} t={t} /><Pill value={order.billing_status} t={t} /></div>
                                <p className="mt-1 min-w-0 truncate text-sm text-muted-foreground" title={vendorName}>{vendorName} · {t('Ordered')} {order.order_date ? formatDate(order.order_date) : '—'} · <span className="font-medium text-foreground">{money(order.total_amount, currency)}</span></p>
                            </div>
                        </div>
                        <div className="flex shrink-0 flex-wrap gap-2 xl:flex-nowrap">
                            {primary.map(action => <Button key={action.key} onClick={action.run}><action.icon className="mr-2 h-4 w-4" />{action.text}</Button>)}
                            {canReject && <Button variant="outline" className="border-rose-200 dark:border-rose-800/60 text-rose-600 dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-950/40 hover:text-rose-700 dark:hover:text-rose-300" onClick={() => act('reject')}><X className="mr-2 h-4 w-4" />{t('Reject')}</Button>}
                            {canEdit && <Button variant="outline" onClick={() => router.visit(route('purchase-orders.edit', order.id))}><Edit className="mr-2 h-4 w-4" />{t('Edit')}</Button>}
                            <DropdownMenu><DropdownMenuTrigger asChild><Button variant="outline"><FileText className="mr-2 h-4 w-4" />{t('LPO')}<ChevronDown className="ml-2 h-4 w-4" /></Button></DropdownMenuTrigger><DropdownMenuContent align="end">
                                <DropdownMenuItem onClick={() => window.open(route('purchase-orders.print', order.id), '_blank')}><Eye className="mr-2 h-4 w-4" />{t('Preview')}</DropdownMenuItem>
                                <DropdownMenuItem onClick={() => window.open(route('purchase-orders.print', order.id) + '?download=pdf', '_blank')}><Download className="mr-2 h-4 w-4" />{t('Download LPO')}</DropdownMenuItem>
                            </DropdownMenuContent></DropdownMenu>
                            <DropdownMenu><DropdownMenuTrigger asChild><Button variant="outline" size="icon"><MoreHorizontal className="h-4 w-4" /><span className="sr-only">{t('More actions')}</span></Button></DropdownMenuTrigger><DropdownMenuContent align="end">
                                <DropdownMenuItem onClick={() => router.visit(route('purchase-orders.index'))}><ShoppingCart className="mr-2 h-4 w-4" />{t('All purchase orders')}</DropdownMenuItem>
                                {vendor && can('view-vendor-detail-report') && <DropdownMenuItem onClick={() => router.visit(route('account.reports.vendor-detail', vendor.user_id))}><FileText className="mr-2 h-4 w-4" />{t('Vendor report')}</DropdownMenuItem>}
                                {(canCancel || canCloseEarly || canDelete) && <DropdownMenuSeparator />}
                                {canCloseEarly && <DropdownMenuItem onClick={() => setClosingEarly(true)}><Lock className="mr-2 h-4 w-4" />{t('Close early')}</DropdownMenuItem>}
                                {canCancel && <DropdownMenuItem className="text-rose-600 dark:text-rose-300 focus:text-rose-700 dark:hover:text-rose-300" onClick={() => act('cancel')}><Ban className="mr-2 h-4 w-4" />{t('Cancel order')}</DropdownMenuItem>}
                                {canDelete && <DropdownMenuItem className="text-rose-600 dark:text-rose-300 focus:text-rose-700 dark:hover:text-rose-300" onClick={() => openDeleteDialog(order.id)}><Trash2 className="mr-2 h-4 w-4" />{t('Delete')}</DropdownMenuItem>}
                            </DropdownMenuContent></DropdownMenu>
                        </div>
                    </div>

                    <ol className="mt-6 grid grid-cols-2 gap-3 border-t pt-5 sm:grid-cols-3 lg:grid-cols-5" aria-label={t('Order progress')}>
                        {steps.map(([value, text], index) => {
                            const done = index < currentIndex || (!stopped && index === currentIndex && status === 'closed');
                            const current = index === currentIndex && !done;
                            const stopHere = stopped && index === currentIndex;
                            return <li key={value} className="flex min-w-0 items-center gap-2.5">
                                <span className={`flex h-7 w-7 shrink-0 items-center justify-center rounded-full border text-xs font-semibold ${stopHere ? 'border-rose-200 dark:border-rose-800/60 bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-300' : done ? 'border-primary bg-primary text-primary-foreground' : current ? 'border-primary bg-primary/10 text-primary' : 'border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-400'}`}>{stopHere ? <X className="h-3.5 w-3.5" /> : done ? <Check className="h-3.5 w-3.5" /> : index + 1}</span>
                                <span className="min-w-0"><span className={`block text-sm leading-tight ${current || stopHere ? 'font-semibold text-foreground' : done ? 'text-foreground' : 'text-muted-foreground'}`}>{t(text)}</span>{stopHere && <span className="block text-xs font-medium text-rose-600 dark:text-rose-300">{t(label(status))}</span>}</span>
                            </li>;
                        })}
                    </ol>
                </section>

                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <Metric label={t('Order total')} value={money(order.total_amount)} icon={ReceiptText} note={`${currency || ''}${currency ? ' · ' : ''}${num(order.tax_amount) > 0 ? `${t('Includes tax')} ${money(order.tax_amount)}` : t('No tax')}`} />
                    <Metric label={t('Billed')} value={`${billedPercent}%`} icon={FilePlus2} tone={billedPercent >= 100 ? 'text-emerald-700 dark:text-emerald-300' : billedPercent > 0 ? 'text-amber-700 dark:text-amber-300' : ''} note={`${links.length} ${links.length === 1 ? t('bill linked') : t('bills linked')}`} />
                    <Metric label={t('Expected delivery')} value={order.expected_delivery_date ? formatDate(order.expected_delivery_date) : '—'} icon={Truck} tone={late ? 'text-rose-600 dark:text-rose-300' : ''} note={deliveryNote} />
                    <Metric label={t('Items')} value={`${items.length}`} icon={Package} note={`${qty(orderedQty)} ${t('units ordered')}`} />
                </section>

                <section className="grid gap-5 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
                    <div className="min-w-0 space-y-5">
                        <Card className="overflow-hidden">
                            <CardHeader><CardTitle>{t('Items')}</CardTitle><p className="text-sm text-muted-foreground">{t('What was ordered and how much has been billed')}</p></CardHeader>
                            <CardContent className="p-0">
                                <div className="hidden grid-cols-[minmax(0,1fr)_130px_100px_110px] gap-4 border-y bg-slate-50/70 dark:bg-white/5 px-6 py-2.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 lg:grid">
                                    <span>{t('Item')}</span><span>{t('Ordered · billed')}</span><span className="text-right">{t('Rate')}</span><span className="text-right">{t('Total')}</span>
                                </div>
                                <div className="divide-y">
                                    {items.map(item => {
                                        const ordered = num(item.quantity);
                                        const billed = num(item.billed_quantity);
                                        const percent = ordered > 0 ? Math.min(100, billed / ordered * 100) : 0;
                                        return <div key={item.id} className="grid gap-3 px-6 py-4 lg:grid-cols-[minmax(0,1fr)_130px_100px_110px] lg:items-start lg:gap-4">
                                            <div className="min-w-0">
                                                <p className="break-words font-medium text-slate-900 dark:text-slate-100">{item.item_name || item.product?.name}</p>
                                                {item.description && <p className="mt-0.5 whitespace-pre-line break-words text-xs text-muted-foreground">{item.description}</p>}
                                                {(item.taxes || []).length > 0 && <div className="mt-1.5 flex flex-wrap gap-1">{item.taxes.map((tax: any) => <span key={tax.id} className="rounded-md bg-slate-100 dark:bg-white/5 px-1.5 py-0.5 text-[11px] text-slate-600 dark:text-slate-300">{tax.tax_name}{tax.tax_rate !== undefined && tax.tax_rate !== null ? ` ${num(tax.tax_rate)}%` : ''}</span>)}</div>}
                                            </div>
                                            <div className="text-sm"><div className="flex items-baseline justify-between gap-2"><span className="whitespace-nowrap font-medium">{qty(ordered)} {item.unit}</span><span className={`text-xs ${percent >= 100 ? 'font-medium text-emerald-700 dark:text-emerald-300' : 'text-muted-foreground'}`}>{Math.round(percent)}%</span></div><div className="mt-1.5 h-1.5 rounded-full bg-slate-100 dark:bg-white/5"><div className={`h-1.5 rounded-full ${percent >= 100 ? 'bg-emerald-500' : 'bg-amber-500'}`} style={{ width: `${percent}%` }} /></div>{num(item.remaining_quantity) > 0 && billed > 0 && <p className="mt-1 text-xs text-muted-foreground">{qty(item.remaining_quantity)} {t('left to bill')}</p>}{billed <= 0 && <p className="mt-1 text-xs text-muted-foreground">{t('Not billed yet')}</p>}{percent >= 100 && <p className="mt-1 text-xs text-emerald-700 dark:text-emerald-300">{t('Fully billed')}</p>}</div>
                                            <div className="flex justify-between text-sm lg:block lg:text-right"><span className="text-muted-foreground lg:hidden">{t('Rate')}</span><span className="whitespace-nowrap">{money(item.unit_price)}</span>{num(item.discount_amount) > 0 && <span className="block whitespace-nowrap text-xs text-muted-foreground">−{money(item.discount_amount)}</span>}</div>
                                            <div className="flex justify-between text-sm lg:block lg:text-right"><span className="text-muted-foreground lg:hidden">{t('Total')}</span><span className="whitespace-nowrap font-semibold">{money(item.total_amount)}</span></div>
                                        </div>;
                                    })}
                                    {items.length === 0 && <p className="p-8 text-center text-sm text-muted-foreground">{t('No items on this order.')}</p>}
                                </div>
                                <div className="border-t bg-slate-50/50 dark:bg-white/5 px-6 py-5">
                                    <div className="ml-auto max-w-sm space-y-2">
                                        <Row label={t('Subtotal')} value={money(order.subtotal)} />
                                        {discount > 0 && <Row label={t('Discount')} value={`−${money(discount)}`} />}
                                        <Row label={t('Tax')} value={money(order.tax_amount)} />
                                        {num(order.shipping_amount) !== 0 && <Row label={t('Shipping')} value={money(order.shipping_amount)} />}
                                        {num(order.adjustment_amount) !== 0 && <Row label={t('Adjustment')} value={money(order.adjustment_amount)} />}
                                        <div className="flex justify-between gap-4 border-t pt-3 text-base font-semibold"><span>{t('Total')}</span><span className="whitespace-nowrap">{money(order.total_amount, currency)}</span></div>
                                        {num(order.exchange_rate) > 0 && num(order.exchange_rate) !== 1 && <p className="text-right text-xs text-muted-foreground">{t('Exchange rate')} {num(order.exchange_rate)} · {t('Base')} {money(order.base_amount ?? num(order.total_amount) * num(order.exchange_rate))}</p>}
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        <section className="grid gap-5 md:grid-cols-2">
                            <Card><CardHeader><CardTitle>{t('Addresses')}</CardTitle></CardHeader><CardContent className="space-y-4">
                                <div className="flex gap-3"><MapPin className="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground" /><div className="min-w-0"><p className="text-xs font-medium uppercase tracking-wider text-muted-foreground">{t('Billing address')}</p>{address(order.billing_address)}</div></div>
                                <div className="flex gap-3"><Truck className="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground" /><div className="min-w-0"><p className="text-xs font-medium uppercase tracking-wider text-muted-foreground">{t('Delivery address')}</p>{address(order.delivery_address || order.warehouse?.address)}</div></div>
                            </CardContent></Card>
                            <Card><CardHeader><CardTitle>{t('Notes & terms')}</CardTitle></CardHeader><CardContent className="space-y-4">
                                <div><p className="text-xs font-medium uppercase tracking-wider text-muted-foreground">{t('Notes')}</p>{address(order.notes)}</div>
                                <div><p className="text-xs font-medium uppercase tracking-wider text-muted-foreground">{t('Terms')}</p>{address(order.terms)}</div>
                            </CardContent></Card>
                        </section>
                    </div>

                    <div className="min-w-0 space-y-5">
                        {attention.length > 0 && <Card><CardHeader><CardTitle>{t('Attention')}</CardTitle></CardHeader><CardContent className="space-y-3">{attention.map(text => <div key={text} className="flex gap-3 rounded-xl border p-3"><AlertCircle className={`mt-0.5 h-4 w-4 shrink-0 ${late && text.includes(String(-daysToDelivery!)) ? 'text-rose-600 dark:text-rose-300' : 'text-amber-600 dark:text-amber-300'}`} /><p className="text-sm font-medium">{text}</p></div>)}</CardContent></Card>}

                        <Card><CardHeader><CardTitle>{t('Order details')}</CardTitle></CardHeader><CardContent className="space-y-3">
                            <Row label={t('Order date')} value={order.order_date ? formatDate(order.order_date) : '—'} />
                            <Row label={t('Expected delivery')} value={order.expected_delivery_date ? <span className={late ? 'text-rose-600 dark:text-rose-300' : ''}>{formatDate(order.expected_delivery_date)}</span> : '—'} />
                            <Row label={t('Warehouse')} value={<span className="inline-flex items-center gap-1.5"><Warehouse className="h-3.5 w-3.5 text-muted-foreground" />{order.warehouse?.name || t('No warehouse')}</span>} />
                            <Row label={t('Currency')} value={currency || '—'} />
                            {order.vendor_reference && <Row label={t('Vendor reference')} value={order.vendor_reference} />}
                            {order.vendor_quotation_number && <Row label={t('Quotation number')} value={order.vendor_quotation_number} />}
                            <div className="space-y-3 border-t pt-3">
                                <Row label={t('Created by')} value={order.creator?.name || '—'} />
                                <Row label={t('Created on')} value={order.created_at ? formatDateTime(order.created_at) : '—'} />
                                {order.approved_at && <Row label={t('Approved on')} value={formatDateTime(order.approved_at)} />}
                                {order.issued_at && <Row label={t('Issued on')} value={formatDateTime(order.issued_at)} />}
                                {order.closed_at && <Row label={t('Closed on')} value={formatDateTime(order.closed_at)} />}
                            </div>
                        </CardContent></Card>

                        <Card><CardHeader><CardTitle>{t('Vendor')}</CardTitle></CardHeader><CardContent className="space-y-3 text-sm">
                            <div className="flex items-center gap-3"><span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 font-semibold text-primary">{String(vendorName).charAt(0).toUpperCase()}</span><div className="min-w-0"><p className="truncate font-semibold" title={vendorName}>{vendorName}</p>{vendor?.vendor_code && <p className="text-xs text-muted-foreground">{vendor.vendor_code}</p>}</div></div>
                            {vendor?.contact_person_name && <div className="flex gap-3"><UserRound className="h-4 w-4 shrink-0 text-muted-foreground" /><span className="break-words">{vendor.contact_person_name}</span></div>}
                            <div className="flex gap-3"><Mail className="h-4 w-4 shrink-0 text-muted-foreground" /><span className="break-all">{displayEmail(vendor?.contact_person_email, order.vendor?.email) || t('No email')}</span></div>
                            {vendor?.contact_person_mobile && <div className="flex gap-3"><Phone className="h-4 w-4 shrink-0 text-muted-foreground" /><span>{vendor.contact_person_mobile}</span></div>}
                            {vendor?.payment_terms && <div className="border-t pt-3"><Row label={t('Payment terms')} value={vendor.payment_terms} /></div>}
                        </CardContent></Card>

                        <Card><CardHeader><CardTitle>{t('Linked bills')}</CardTitle></CardHeader><CardContent>
                            {links.length ? <div className="divide-y rounded-xl border">{links.map(link => <button key={link.id} type="button" className="flex w-full items-center justify-between gap-3 px-4 py-3 text-left hover:bg-blue-50/40 dark:hover:bg-blue-950/40" onClick={() => router.visit(route('purchase-invoices.show', link.purchase_invoice_id))}>
                                <span className="min-w-0"><span className="block truncate text-sm font-medium text-primary">{link.invoice?.invoice_number || `#${link.purchase_invoice_id}`}</span>{link.invoice?.invoice_date && <span className="block text-xs text-muted-foreground">{formatDate(link.invoice.invoice_date)}</span>}</span>
                                <span className="flex shrink-0 items-center gap-2">{link.invoice?.total_amount !== undefined && <span className="text-sm font-medium">{money(link.invoice.total_amount)}</span>}{link.invoice?.status && <Pill value={link.invoice.status} t={t} />}</span>
                            </button>)}</div> : <p className="text-sm text-muted-foreground">{status === 'issued' ? t('No bills yet. Use “Convert to bill” when the vendor bills you.') : t('No bills yet.')}</p>}
                        </CardContent></Card>

                        {(receipts.length > 0 || (goodsReceiptsEnabled && can('create-goods-receipts'))) && <Card><CardHeader><CardTitle>{t('Goods receipts')}</CardTitle>{order.receipt_status && <p className="text-sm text-muted-foreground">{t(label(order.receipt_status))}</p>}</CardHeader><CardContent>
                            {receipts.length ? <div className="divide-y rounded-xl border">{receipts.map(receipt => <button key={receipt.id} type="button" className="flex w-full items-center justify-between gap-3 px-4 py-3 text-left hover:bg-blue-50/40 dark:hover:bg-blue-950/40" onClick={() => router.visit(route('goods-receipts.show', receipt.id))}>
                                <span className="min-w-0"><span className="block truncate text-sm font-medium text-primary">{receipt.receipt_number}</span><span className="block text-xs text-muted-foreground">{receipt.type === 'return' ? t('Return') : t('Receipt')} · {formatDate(receipt.receipt_date)}</span></span>
                                <Pill value={receipt.status} t={t} />
                            </button>)}</div> : <p className="text-sm text-muted-foreground">{t('Nothing received yet.')}</p>}
                        </CardContent></Card>}

                        {attachments.length > 0 && <Card><CardHeader><CardTitle>{t('Attachments')}</CardTitle></CardHeader><CardContent className="space-y-2">
                            {attachments.map(file => <a key={file.id} href={route('purchase-orders.attachments.download', [order.id, file.id])} className="flex items-center gap-3 rounded-xl border p-3 hover:bg-slate-50 dark:hover:bg-white/5"><Paperclip className="h-4 w-4 shrink-0 text-muted-foreground" /><span className="min-w-0 flex-1"><span className="block truncate text-sm font-medium">{file.name}</span><span className="block text-xs text-muted-foreground">{file.size ? `${Math.max(1, Math.round(num(file.size) / 1024))} KB` : ''}{file.uploader?.name ? ` · ${file.uploader.name}` : ''}</span></span><Download className="h-4 w-4 shrink-0 text-muted-foreground" /></a>)}
                        </CardContent></Card>}

                        <Card><CardHeader><CardTitle>{t('Activity')}</CardTitle></CardHeader><CardContent>
                            {histories.length ? <ol className="relative space-y-4 border-l border-slate-200 dark:border-white/10 pl-5">{histories.map(h => <li key={h.id} className="relative">
                                <span className={`absolute -left-[25px] top-1 h-2.5 w-2.5 rounded-full ring-4 ring-background ${(tones[h.to_status] || tones.draft)[1]}`} />
                                <p className="text-sm font-medium">{t(actionNames[h.action] || label(h.action || h.to_status))}</p>
                                <p className="text-xs text-muted-foreground">{h.user?.name || t('System')} · {formatDateTime(h.created_at)}</p>
                                {h.comment && <p className="mt-1 break-words rounded-lg bg-slate-50 dark:bg-white/5 px-2.5 py-1.5 text-xs text-slate-600 dark:text-slate-300">{h.comment}</p>}
                            </li>)}</ol> : <div className="flex items-center gap-3 text-sm text-muted-foreground"><History className="h-4 w-4" />{t('No activity yet. Changes of status will show here.')}</div>}
                        </CardContent></Card>
                    </div>
                </section>
            </div>
            <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Purchase Order')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
            <ConfirmationDialog open={closingEarly} onOpenChange={setClosingEarly} title={t('Close order early')} message={t('This order is not fully billed. After closing, no more bills can be made from it. This cannot be undone.')} confirmText={t('Close early')} onConfirm={closeEarly} />
        </AuthenticatedLayout>
    );
}
