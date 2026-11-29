import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { AlertCircle, Check, CheckCheck, CheckCircle2, FileMinus2, FileText, Mail, MapPin, MoreHorizontal, Package, Phone, ReceiptText, StickyNote, Trash2, Undo2, UserRound, Warehouse } from 'lucide-react';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { ConfirmationDialog } from '@/components/ui/confirmation-dialog';
import { useDeleteHandler } from '@/hooks/useDeleteHandler';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { formatDate, formatDateTime } from '@/utils/helpers';

const tones: Record<string, [string, string]> = {
    draft: ['border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-600 dark:text-slate-300', 'bg-slate-400'],
    approved: ['border-blue-200 dark:border-blue-800/60 bg-blue-50/70 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300', 'bg-blue-500'],
    completed: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    cancelled: ['border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300', 'bg-rose-500'],
    partial: ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
    applied: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    posted: ['border-blue-200 dark:border-blue-800/60 bg-blue-50/70 dark:bg-blue-950/40 text-blue-700 dark:text-blue-300', 'bg-blue-500'],
    paid: ['border-emerald-200 dark:border-emerald-800/60 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    partially_paid: ['border-amber-200 dark:border-amber-800/60 bg-amber-50/70 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300', 'bg-amber-500'],
    overdue: ['border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300', 'bg-rose-500'],
};
const steps: Array<[string, string, string]> = [['draft', 'Draft', 'Waiting for approval'], ['approved', 'Approved', 'Debit note created'], ['completed', 'Completed', 'Goods back with the vendor']];
const reasons: Record<string, string> = { defective: 'Defective', wrong_item: 'Wrong item', damaged: 'Damaged', excess_quantity: 'Excess quantity', other: 'Other' };
const label = (value?: string) => String(value || '').replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase());
const num = (value: any) => Number(value || 0);
const money = (value: any, currency?: string | null) => `${num(value).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}${currency ? ` ${currency}` : ''}`;
const qty = (value: any) => num(value).toLocaleString(undefined, { maximumFractionDigits: 2 });

function Pill({ value, t }: { value: string; t: (key: string) => string }) {
    const tone = tones[value] || tones.draft;
    return <span className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-1 text-xs font-medium ${tone[0]}`}><span className={`h-1.5 w-1.5 rounded-full ${tone[1]}`} />{t(label(value))}</span>;
}

// Document numbers wrap at the dashes instead of being cut off.
function Metric({ label: text, value, icon: Icon, tone = 'text-foreground', note, wrap = false }: { label: string; value: string; icon: any; tone?: string; note?: string; wrap?: boolean }) {
    return <Card><CardContent className="flex items-start justify-between gap-3 p-5"><div className="min-w-0"><p className="text-xs font-medium uppercase tracking-wider text-muted-foreground">{text}</p><p className={`mt-2 font-semibold ${wrap ? 'break-words text-xl leading-snug' : 'truncate text-2xl'} ${tone}`} title={value}>{value}</p>{note && <p className="mt-1 truncate text-xs text-muted-foreground" title={note}>{note}</p>}</div><span className="shrink-0 rounded-xl bg-primary/10 p-2.5 text-primary"><Icon className="h-5 w-5" /></span></CardContent></Card>;
}

function Row({ label: text, value }: { label: string; value?: any }) {
    return <div className="flex justify-between gap-4 text-sm"><span className="shrink-0 text-muted-foreground">{text}</span><span className="min-w-0 break-words text-right font-medium">{value}</span></div>;
}

export default function View() {
    const { t } = useTranslation();
    const { return: item, debitNotes = [], creatorName, auth }: any = usePage().props;
    useFlashMessages();
    const can = (permission: string) => Boolean(auth?.user?.permissions?.includes(permission));
    const { deleteState, openDeleteDialog, closeDeleteDialog, confirmDelete } = useDeleteHandler({ routeName: 'purchase-returns.destroy', defaultMessage: t('Delete purchase return :number? This cannot be undone.').replace(':number', item.return_number) });

    const status: string = item.status || 'draft';
    const lines: any[] = item.items || [];
    const notes: any[] = debitNotes;
    const bill = item.original_invoice;
    const vendor = item.vendor_details;
    const vendorName = vendor?.company_name || item.vendor?.name || t('Unknown vendor');
    const currency = item.currency_code;
    const units = lines.reduce((sum, line) => sum + num(line.return_quantity), 0);
    const reason = reasons[item.reason] || label(item.reason);
    const debitNote = notes[0];
    const currentIndex = Math.max(0, steps.findIndex(([value]) => value === status));

    const canApprove = status === 'draft' && can('approve-purchase-returns-invoices');
    const canComplete = status === 'approved' && can('complete-purchase-returns-invoices');
    const canDelete = status === 'draft' && can('delete-purchase-return-invoices');
    const canOpenBill = bill && can('view-purchase-invoices');
    const canOpenNote = can('view-debit-notes');
    const post = (name: string) => router.post(route(name, item.id), {}, { preserveScroll: true });

    const attention = [
        status === 'draft' && t('Approve this return to create the debit note for the vendor'),
        status === 'approved' && t('Mark it completed when the vendor has taken the goods back'),
        status !== 'draft' && !debitNote && t('No debit note found for this return'),
        ...notes.filter(note => note.status === 'draft').map(note => t('Debit note :number is still a draft – approve it to reduce what you owe').replace(':number', note.debit_note_number)),
    ].filter(Boolean) as string[];

    const address = (value: any) => {
        const text = value && typeof value === 'object' ? [value.name, value.address_line_1, value.address_line_2, [value.city, value.state, value.zip_code].filter(Boolean).join(', '), value.country].filter(Boolean).join('\n') : String(value || '');
        return text.trim() ? <p className="whitespace-pre-line break-words text-sm">{text}</p> : <p className="text-sm text-muted-foreground">{t('Not provided')}</p>;
    };

    return (
        <AuthenticatedLayout breadcrumbs={[{ label: t('Purchase Returns'), url: route('purchase-returns.index') }, { label: item.return_number }]} pageTitle="">
            <Head title={item.return_number} />
            <div className="mx-auto max-w-[1500px] space-y-5 pb-8">
                <section className="rounded-2xl border bg-background p-5 shadow-sm sm:p-6">
                    <div className="flex flex-col gap-5 xl:flex-row xl:items-start xl:justify-between">
                        <div className="flex min-w-0 flex-1 items-start gap-3">
                            <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary"><Undo2 className="h-6 w-6" /></span>
                            <div className="min-w-0 flex-1">
                                <div className="flex min-w-0 flex-wrap items-center gap-2"><h1 className="min-w-0 truncate text-xl font-semibold sm:text-2xl" title={item.return_number}>{item.return_number}</h1><Pill value={status} t={t} />{reason && <span className="whitespace-nowrap rounded-full border border-slate-200 dark:border-white/10 px-2.5 py-1 text-xs font-medium text-slate-600 dark:text-slate-300">{t(reason)}</span>}</div>
                                <p className="mt-1 min-w-0 break-words text-sm text-muted-foreground">{vendorName} · {t('Returned')} {item.return_date ? formatDate(item.return_date) : '—'} · <span className="font-medium text-foreground">{money(item.total_amount, currency)}</span></p>
                            </div>
                        </div>
                        <div className="flex shrink-0 flex-wrap gap-2 xl:flex-nowrap">
                            {canApprove && <Button onClick={() => post('purchase-returns.approve')}><CheckCircle2 className="mr-2 h-4 w-4" />{t('Approve')}</Button>}
                            {canComplete && <Button onClick={() => post('purchase-returns.complete')}><CheckCheck className="mr-2 h-4 w-4" />{t('Mark completed')}</Button>}
                            {debitNote && canOpenNote && <Button variant="outline" onClick={() => router.visit(route('account.debit-notes.show', debitNote.id))}><FileMinus2 className="mr-2 h-4 w-4" />{t('Debit note')}</Button>}
                            {canOpenBill && <Button variant="outline" onClick={() => router.visit(route('purchase-invoices.show', bill.id))}><FileText className="mr-2 h-4 w-4" />{t('Original bill')}</Button>}
                            <DropdownMenu><DropdownMenuTrigger asChild><Button variant="outline" size="icon"><MoreHorizontal className="h-4 w-4" /><span className="sr-only">{t('More actions')}</span></Button></DropdownMenuTrigger><DropdownMenuContent align="end">
                                <DropdownMenuItem onClick={() => router.visit(route('purchase-returns.index'))}><Undo2 className="mr-2 h-4 w-4" />{t('All purchase returns')}</DropdownMenuItem>
                                {vendor && can('view-vendor-detail-report') && <DropdownMenuItem onClick={() => router.visit(route('account.reports.vendor-detail', vendor.user_id))}><FileText className="mr-2 h-4 w-4" />{t('Vendor report')}</DropdownMenuItem>}
                                {canDelete && <><DropdownMenuSeparator /><DropdownMenuItem className="text-rose-600 dark:text-rose-300 focus:text-rose-700 dark:hover:text-rose-300" onClick={() => openDeleteDialog(item.id)}><Trash2 className="mr-2 h-4 w-4" />{t('Delete')}</DropdownMenuItem></>}
                            </DropdownMenuContent></DropdownMenu>
                        </div>
                    </div>

                    <ol className="mt-6 grid gap-3 border-t pt-5 sm:grid-cols-3" aria-label={t('Return progress')}>
                        {steps.map(([value, text, hint], index) => {
                            const done = index < currentIndex || (index === currentIndex && status === 'completed');
                            const current = index === currentIndex && !done;
                            return <li key={value} className="flex min-w-0 items-center gap-2.5">
                                <span className={`flex h-7 w-7 shrink-0 items-center justify-center rounded-full border text-xs font-semibold ${done ? 'border-primary bg-primary text-primary-foreground' : current ? 'border-primary bg-primary/10 text-primary' : 'border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-400'}`}>{done ? <Check className="h-3.5 w-3.5" /> : index + 1}</span>
                                <span className="min-w-0"><span className={`block text-sm leading-tight ${current ? 'font-semibold text-foreground' : done ? 'text-foreground' : 'text-muted-foreground'}`}>{t(text)}</span><span className="block text-xs text-muted-foreground">{t(hint)}</span></span>
                            </li>;
                        })}
                    </ol>
                </section>

                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <Metric label={t('Return total')} value={money(item.total_amount)} icon={ReceiptText} note={`${currency || ''}${currency ? ' · ' : ''}${num(item.tax_amount) > 0 ? `${t('Includes tax')} ${money(item.tax_amount)}` : t('No tax')}`} />
                    <Metric label={t('Items returned')} value={`${lines.length}`} icon={Package} note={`${qty(units)} ${units === 1 ? t('unit') : t('units')}`} />
                    <Metric label={t('Debit note')} value={debitNote ? debitNote.debit_note_number : '—'} icon={FileMinus2} wrap tone={debitNote?.status === 'draft' ? 'text-amber-700 dark:text-amber-300' : ''} note={debitNote ? `${t(label(debitNote.status))} · ${t('Balance')} ${money(debitNote.balance_amount)}` : status === 'draft' ? t('Created when the return is approved') : t('No debit note found')} />
                    <Metric label={t('Original bill')} value={bill?.invoice_number || '—'} icon={FileText} wrap note={bill ? `${t('Bill total')} ${money(bill.total_amount, bill.currency_code)}` : t('No bill linked')} />
                </section>

                <section className="grid gap-5 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
                    <div className="min-w-0 space-y-5">
                        <Card className="overflow-hidden">
                            <CardHeader><CardTitle>{t('Items returned')}</CardTitle><p className="text-sm text-muted-foreground">{t('What is going back to the vendor, out of what was billed')}</p></CardHeader>
                            <CardContent className="p-0">
                                <div className="hidden grid-cols-[minmax(0,1fr)_130px_100px_110px] gap-4 border-y bg-slate-50/70 dark:bg-white/5 px-6 py-2.5 text-[11px] font-semibold uppercase tracking-[0.08em] text-slate-500 dark:text-slate-400 lg:grid">
                                    <span>{t('Item')}</span><span>{t('Returned · billed')}</span><span className="text-right">{t('Rate')}</span><span className="text-right">{t('Total')}</span>
                                </div>
                                <div className="divide-y">
                                    {lines.map(line => {
                                        const returned = num(line.return_quantity);
                                        const billed = num(line.original_quantity);
                                        const percent = billed > 0 ? Math.min(100, returned / billed * 100) : 0;
                                        return <div key={line.id} className="grid gap-3 px-6 py-4 lg:grid-cols-[minmax(0,1fr)_130px_100px_110px] lg:items-start lg:gap-4">
                                            <div className="min-w-0">
                                                <p className="break-words font-medium text-slate-900 dark:text-slate-100">{line.product?.name || t('Item')}</p>
                                                {line.product?.sku && <p className="mt-0.5 text-xs text-muted-foreground">{t('SKU')} {line.product.sku}</p>}
                                                {line.reason && <p className="mt-1 break-words text-xs text-slate-600 dark:text-slate-300">{t('Reason')}: {line.reason}</p>}
                                                {(line.taxes || []).length > 0 && <div className="mt-1.5 flex flex-wrap gap-1">{line.taxes.map((tax: any) => <span key={tax.id} className="rounded-md bg-slate-100 dark:bg-white/5 px-1.5 py-0.5 text-[11px] text-slate-600 dark:text-slate-300">{tax.tax_name}{tax.tax_rate !== undefined && tax.tax_rate !== null ? ` ${num(tax.tax_rate)}%` : ''}</span>)}</div>}
                                            </div>
                                            <div className="text-sm"><div className="flex items-baseline justify-between gap-2"><span className="whitespace-nowrap font-medium">{qty(returned)}{line.product?.unit ? ` ${line.product.unit}` : ''}</span>{billed > 0 && <span className="text-xs text-muted-foreground">{t('of')} {qty(billed)}</span>}</div>{billed > 0 && <div className="mt-1.5 h-1.5 rounded-full bg-slate-100 dark:bg-white/5"><div className="h-1.5 rounded-full bg-amber-500" style={{ width: `${percent}%` }} /></div>}</div>
                                            <div className="flex justify-between text-sm lg:block lg:text-right"><span className="text-muted-foreground lg:hidden">{t('Rate')}</span><span className="whitespace-nowrap">{money(line.unit_price)}</span>{num(line.discount_amount) > 0 && <span className="block whitespace-nowrap text-xs text-muted-foreground">−{money(line.discount_amount)}</span>}{num(line.tax_amount) > 0 && <span className="block whitespace-nowrap text-xs text-muted-foreground">{t('Tax')} {money(line.tax_amount)}</span>}</div>
                                            <div className="flex justify-between text-sm lg:block lg:text-right"><span className="text-muted-foreground lg:hidden">{t('Total')}</span><span className="whitespace-nowrap font-semibold">{money(line.total_amount)}</span></div>
                                        </div>;
                                    })}
                                    {lines.length === 0 && <p className="p-8 text-center text-sm text-muted-foreground">{t('No items on this return.')}</p>}
                                </div>
                                <div className="border-t bg-slate-50/50 dark:bg-white/5 px-6 py-5">
                                    <div className="ml-auto max-w-sm space-y-2">
                                        <Row label={t('Subtotal')} value={money(item.subtotal)} />
                                        {num(item.discount_amount) > 0 && <Row label={t('Discount')} value={`−${money(item.discount_amount)}`} />}
                                        <Row label={t('Tax')} value={money(item.tax_amount)} />
                                        <div className="flex justify-between gap-4 border-t pt-3 text-base font-semibold"><span>{t('Return total')}</span><span className="whitespace-nowrap">{money(item.total_amount, currency)}</span></div>
                                        {num(item.exchange_rate) > 0 && num(item.exchange_rate) !== 1 && <p className="text-right text-xs text-muted-foreground">{t('Exchange rate')} {num(item.exchange_rate)} · {t('Base')} {money(item.base_amount ?? num(item.total_amount) * num(item.exchange_rate))}</p>}
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        <Card><CardHeader><CardTitle>{t('Notes')}</CardTitle></CardHeader><CardContent>
                            {item.notes ? <div className="flex gap-3"><StickyNote className="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground" /><p className="min-w-0 whitespace-pre-line break-words text-sm">{item.notes}</p></div> : <p className="text-sm text-muted-foreground">{t('No notes.')}</p>}
                        </CardContent></Card>
                    </div>

                    <div className="min-w-0 space-y-5">
                        {attention.length > 0 && <Card><CardHeader><CardTitle>{t('Attention')}</CardTitle></CardHeader><CardContent className="space-y-3">{attention.map(text => <div key={text} className="flex gap-3 rounded-xl border p-3"><AlertCircle className="mt-0.5 h-4 w-4 shrink-0 text-amber-600 dark:text-amber-300" /><p className="text-sm font-medium">{text}</p></div>)}</CardContent></Card>}

                        <Card><CardHeader><CardTitle>{t('Return details')}</CardTitle></CardHeader><CardContent className="space-y-3">
                            <Row label={t('Return date')} value={item.return_date ? formatDate(item.return_date) : '—'} />
                            <Row label={t('Reason')} value={reason ? t(reason) : '—'} />
                            <Row label={t('Warehouse')} value={<span className="inline-flex items-center gap-1.5"><Warehouse className="h-3.5 w-3.5 text-muted-foreground" />{item.warehouse?.name || t('No warehouse')}</span>} />
                            <Row label={t('Currency')} value={currency || '—'} />
                            <Row label={t('Original bill')} value={bill ? (canOpenBill ? <button type="button" className="text-primary hover:underline" onClick={() => router.visit(route('purchase-invoices.show', bill.id))}>{bill.invoice_number}</button> : bill.invoice_number) : '—'} />
                            {bill?.invoice_date && <Row label={t('Bill date')} value={formatDate(bill.invoice_date)} />}
                            <div className="space-y-3 border-t pt-3">
                                <Row label={t('Created by')} value={creatorName || '—'} />
                                <Row label={t('Created on')} value={item.created_at ? formatDateTime(item.created_at) : '—'} />
                                {item.updated_at && item.updated_at !== item.created_at && <Row label={t('Last updated')} value={formatDateTime(item.updated_at)} />}
                            </div>
                        </CardContent></Card>

                        <Card><CardHeader><CardTitle>{t('Debit note')}</CardTitle></CardHeader><CardContent>
                            {notes.length ? <div className="divide-y rounded-xl border">{notes.map(note => {
                                const body = <><span className="min-w-0"><span className={`block truncate text-sm font-medium ${canOpenNote ? 'text-primary' : ''}`}>{note.debit_note_number}</span><span className="block text-xs text-muted-foreground">{note.debit_note_date ? formatDate(note.debit_note_date) : ''}{num(note.applied_amount) > 0 ? ` · ${t('Used')} ${money(note.applied_amount)}` : ''}</span></span><span className="flex shrink-0 items-center gap-2"><span className="text-sm font-medium">{money(note.total_amount)}</span><Pill value={note.status} t={t} /></span></>;
                                return canOpenNote
                                    ? <button key={note.id} type="button" className="flex w-full items-center justify-between gap-3 px-4 py-3 text-left hover:bg-blue-50/40 dark:hover:bg-blue-950/40" onClick={() => router.visit(route('account.debit-notes.show', note.id))}>{body}</button>
                                    : <div key={note.id} className="flex items-center justify-between gap-3 px-4 py-3">{body}</div>;
                            })}</div> : <p className="text-sm text-muted-foreground">{status === 'draft' ? t('A debit note is created automatically when this return is approved.') : t('No debit note found.')}</p>}
                        </CardContent></Card>

                        <Card><CardHeader><CardTitle>{t('Vendor')}</CardTitle></CardHeader><CardContent className="space-y-3 text-sm">
                            <div className="flex items-center gap-3"><span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary/10 font-semibold text-primary">{String(vendorName).charAt(0).toUpperCase()}</span><div className="min-w-0"><p className="truncate font-semibold" title={vendorName}>{vendorName}</p>{vendor?.vendor_code && <p className="text-xs text-muted-foreground">{vendor.vendor_code}</p>}</div></div>
                            {vendor?.contact_person_name && <div className="flex gap-3"><UserRound className="h-4 w-4 shrink-0 text-muted-foreground" /><span className="break-words">{vendor.contact_person_name}</span></div>}
                            <div className="flex gap-3"><Mail className="h-4 w-4 shrink-0 text-muted-foreground" /><span className="break-all">{vendor?.contact_person_email || item.vendor?.email || t('No email')}</span></div>
                            {vendor?.contact_person_mobile && <div className="flex gap-3"><Phone className="h-4 w-4 shrink-0 text-muted-foreground" /><span>{vendor.contact_person_mobile}</span></div>}
                            {vendor && <div className="flex gap-3 border-t pt-3"><MapPin className="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground" /><div className="min-w-0"><p className="text-xs font-medium uppercase tracking-wider text-muted-foreground">{t('Address')}</p>{address(vendor.billing_address || vendor.shipping_address)}</div></div>}
                        </CardContent></Card>
                    </div>
                </section>
            </div>
            <ConfirmationDialog open={deleteState.isOpen} onOpenChange={closeDeleteDialog} title={t('Delete Purchase Return')} message={deleteState.message} confirmText={t('Delete')} onConfirm={confirmDelete} variant="destructive" />
        </AuthenticatedLayout>
    );
}
