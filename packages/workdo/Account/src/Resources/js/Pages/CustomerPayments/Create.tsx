import { useState, useEffect } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { CurrencyInput } from '@/components/ui/currency-input';
import { DatePicker } from '@/components/ui/date-picker';
import InputError from '@/components/ui/input-error';
import { Info, Plus, Trash2 } from 'lucide-react';
import { CreateCustomerPaymentFormData, CreateCustomerPaymentProps, SalesInvoice, CreditNote } from './types';
import DualCurrencyAmount from '@/components/dual-currency-amount';
import TransactionCurrencyFields from '@/components/transaction-currency-fields';
import CreateCustomer from '../Customers/Create';

export default function Create({ customers, bankAccounts, onSuccess, defaultCustomerId, defaultInvoiceId, defaultInvoiceBalance, returnTo }: CreateCustomerPaymentProps) {
    const { t } = useTranslation();
    const baseCurrency = ((usePage().props as any).companyAllSetting?.defaultCurrency || 'USD').toUpperCase();
    const [outstandingInvoices, setOutstandingInvoices] = useState<SalesInvoice[]>([]);
    const [availableCreditNotes, setAvailableCreditNotes] = useState<CreditNote[]>([]);
    const [selectedAllocations, setSelectedAllocations] = useState<{invoice_id: number; amount: number}[]>([]);
    const [selectedCreditNotes, setSelectedCreditNotes] = useState<{credit_note_id: number; amount: number}[]>([]);
    const [hasAppliedDefaultInvoice, setHasAppliedDefaultInvoice] = useState(false);
    const [isCustomerDialogOpen, setIsCustomerDialogOpen] = useState(false);
    const [customerOptions, setCustomerOptions] = useState(customers || []);

    useEffect(() => setCustomerOptions(customers || []), [customers]);

    const { data, setData, post, processing, errors } = useForm<CreateCustomerPaymentFormData>({
        payment_date: new Date().toISOString().split('T')[0],
        customer_id: defaultCustomerId ? defaultCustomerId.toString() : '',
        bank_account_id: '',
        payment_mode: '',
        reference_number: '',
        payment_amount: defaultInvoiceBalance ? Number(defaultInvoiceBalance).toFixed(2) : '',
        currency_code: baseCurrency,
        exchange_rate: '1.00000000',
        notes: '',
        allocations: [],
        credit_notes: [],
        return_to: returnTo || ''
    });

    const customerCreated = (userId?: number) => {
        setIsCustomerDialogOpen(false);
        router.reload({
            only: ['customers'],
            onSuccess: (page) => {
                const refreshed = ((page.props as any).customers || []) as typeof customerOptions;
                setCustomerOptions(refreshed);
                if (userId) setData('customer_id', String(userId));
            },
        });
    };

    const paymentCurrency = (data.currency_code || baseCurrency).toUpperCase();
    const documentCurrency = (document: { currency_code?: string }) => (document.currency_code || baseCurrency).toUpperCase();
    // Once an invoice is added, the others must share its currency (the payment is made in that currency).
    const otherCurrency = (invoice: SalesInvoice) => selectedAllocations.length > 0 && documentCurrency(invoice) !== paymentCurrency;
    // A credit in the payment currency: as is when it shares that currency, otherwise through its base amount.
    const inPaymentCurrency = (amount: number, note?: { currency_code?: string; exchange_rate?: number | string }) => {
        if (!note || documentCurrency(note) === paymentCurrency) return amount;
        const paymentRate = Number(data.exchange_rate || 0);
        return paymentRate > 0 ? amount * Number(note.exchange_rate || 1) / paymentRate : amount;
    };

    // Update form data when selections change
    useEffect(() => {
        setData('allocations', selectedAllocations);
    }, [selectedAllocations]);

    useEffect(() => {
        setData('credit_notes', selectedCreditNotes);
    }, [selectedCreditNotes]);

    const fetchOutstandingInvoices = async (customerId: string): Promise<SalesInvoice[]> => {
        if (!customerId) {
            setOutstandingInvoices([]);
            setAvailableCreditNotes([]);
            return [];
        }

        try {
            const response = await fetch(route('account.customer-payments.outstanding-invoices', customerId));
            const result = await response.json();
            const invoices = result.invoices || result || [];
            setOutstandingInvoices(invoices);
            setAvailableCreditNotes(result.creditNotes || []);
            return invoices;
        } catch (error) {
            console.error('Failed to fetch outstanding invoices:', error);
            setOutstandingInvoices([]);
            setAvailableCreditNotes([]);
            return [];
        }
    };

    useEffect(() => {
        if (data.customer_id) {
            fetchOutstandingInvoices(data.customer_id);
        } else {
            setOutstandingInvoices([]);
            setAvailableCreditNotes([]);
        }

        if (!defaultCustomerId || data.customer_id !== defaultCustomerId.toString()) {
            setSelectedAllocations([]);
            setSelectedCreditNotes([]);
            setData('payment_amount', '');
            setHasAppliedDefaultInvoice(false);
        }
    }, [data.customer_id]);

    useEffect(() => {
        if (!defaultInvoiceId || hasAppliedDefaultInvoice || !data.customer_id) return;
        if (defaultCustomerId && data.customer_id !== defaultCustomerId.toString()) return;

        const invoice = outstandingInvoices.find((item) => item.id === Number(defaultInvoiceId));
        if (!invoice) return;

        const amount = Number(defaultInvoiceBalance || invoice.balance_amount || 0);
        setSelectedAllocations([{ invoice_id: invoice.id, amount }]);
        setData('payment_amount', amount.toFixed(2));
        setHasAppliedDefaultInvoice(true);
    }, [outstandingInvoices, defaultInvoiceId, defaultInvoiceBalance, defaultCustomerId, data.customer_id, hasAppliedDefaultInvoice]);

    const addAllocation = (invoice: SalesInvoice) => {
        const existing = selectedAllocations.find(a => a.invoice_id === invoice.id);
        if (existing) return;

        if (otherCurrency(invoice)) return;
        // The payment is made in the invoice currency; its rate is entered for the payment day.
        if (documentCurrency(invoice) !== paymentCurrency) {
            const currency = documentCurrency(invoice);
            setData((current) => ({ ...current, currency_code: currency, exchange_rate: currency === baseCurrency ? '1.00000000' : '' }));
        }

        const newAllocation = {
            invoice_id: invoice.id,
            amount: invoice.balance_amount
        };

        const newAllocations = [...selectedAllocations, newAllocation];
        setSelectedAllocations(newAllocations);
        updateTotalAmount(newAllocations, selectedCreditNotes);
    };

    const removeAllocation = (invoiceId: number) => {
        const newAllocations = selectedAllocations.filter(a => a.invoice_id !== invoiceId);
        setSelectedAllocations(newAllocations);
        updateTotalAmount(newAllocations, selectedCreditNotes);
    };

    const updateAllocationAmount = (invoiceId: number, amount: number) => {
        const newAllocations = selectedAllocations.map(a =>
            a.invoice_id === invoiceId ? { ...a, amount: Number(amount || 0) } : a
        );
        setSelectedAllocations(newAllocations);
        updateTotalAmount(newAllocations, selectedCreditNotes);
    };

    // Invoices share the payment currency, so the payment is their total in that currency. The exchange rate changes
    // only the base-currency equivalent (and so the exchange gain or loss), never the amount paid.
    const updateTotalAmount = (allocations: {invoice_id: number; amount: number}[], notes = selectedCreditNotes) => {
        const allocationsTotal = allocations.reduce((sum, allocation) => sum + Number(allocation.amount || 0), 0);
        const notesTotal = notes.reduce((sum, item) => {
            const note = availableCreditNotes.find(candidate => candidate.id === item.credit_note_id);
            return sum + inPaymentCurrency(Number(item.amount || 0), note);
        }, 0);
        setData('payment_amount', Math.max(0, allocationsTotal - notesTotal).toFixed(2));
    };

    useEffect(() => {
        if (selectedAllocations.length > 0) {
            updateTotalAmount(selectedAllocations, selectedCreditNotes);
        }
    }, [data.exchange_rate]);

    // Receiving more base currency than the invoices were booked at is a gain; the server books the same difference per allocation.
    const paymentRate = Number(data.exchange_rate || 0);
    const exchangeDifference = paymentCurrency !== baseCurrency && selectedAllocations.length > 0
        ? selectedAllocations.reduce((sum, allocation) => {
            const invoice = outstandingInvoices.find(item => item.id === allocation.invoice_id);
            return sum + Math.round(Number(allocation.amount || 0) * (paymentRate - Number(invoice?.exchange_rate || 1)) * 100) / 100;
        }, 0)
        : null;

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        post(route('account.customer-payments.store'), {
            onSuccess: () => {
                onSuccess();
            }
        });
    };

    const getInvoiceById = (id: number) => outstandingInvoices.find(inv => inv.id === id);
    const isAdvancePayment = data.customer_id && selectedAllocations.length === 0 && Number(data.payment_amount) > 0;

    return (
        <DialogContent className="max-w-4xl">
            <DialogHeader>
                <DialogTitle>{t('Create Customer Payment')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <Label htmlFor="payment_date" required>{t('Received Date')}</Label>
                        <DatePicker
                            id="payment_date"
                            value={data.payment_date}
                            onChange={(value: string | Date) => {
                                const formattedDate = value instanceof Date ? value.toISOString().split('T')[0] : value;
                                setData('payment_date', formattedDate);
                            }}
                            placeholder={t('Select received date')}
                            required
                        />
                        <InputError message={errors.payment_date} />
                    </div>

                    <div>
                        <Label htmlFor="customer_id" required>{t('Customer')}</Label>
                        <Select value={data.customer_id} onValueChange={(value) => {
                            if (value === 'create-customer') { setIsCustomerDialogOpen(true); return; }
                            const currency = customerOptions.find((customer) => String(customer.id) === value)?.preferred_currency_code;
                            setData((current) => ({ ...current, customer_id: value, ...(currency ? { currency_code: currency, exchange_rate: '' } : {}) }));
                        }}>
                            <SelectTrigger>
                                <SelectValue placeholder={t('Select Customer')} />
                            </SelectTrigger>
                            <SelectContent searchable>
                                <SelectItem value="create-customer" data-search-persistent><span className="flex items-center gap-2 font-medium text-primary"><Plus className="h-4 w-4" />{t('Create Customer')}</span></SelectItem>
                                {customerOptions.map((customer) => (
                                    <SelectItem key={customer.id} value={customer.id.toString()}>
                                        {customer.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={errors.customer_id} />
                    </div>

                    <div>
                        <Label htmlFor="payment_mode" required>{t('Payment Mode')}</Label>
                        <Select value={data.payment_mode} onValueChange={(value) => setData('payment_mode', value)}>
                            <SelectTrigger id="payment_mode">
                                <SelectValue placeholder={t('Select Payment Mode')} />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="cash">{t('Cash')}</SelectItem>
                                <SelectItem value="bank_transfer">{t('Bank Transfer')}</SelectItem>
                                <SelectItem value="cheque">{t('Cheque')}</SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError message={errors.payment_mode} />
                    </div>

                    <div>
                        <Label htmlFor="bank_account_id" required>{t('Receiving Account')}</Label>
                        <Select value={data.bank_account_id} onValueChange={(value) => setData('bank_account_id', value)}>
                            <SelectTrigger>
                                <SelectValue placeholder={t('Select Receiving Account')} />
                            </SelectTrigger>
                            <SelectContent>
                                {bankAccounts?.map((account) => (
                                    <SelectItem key={account.id} value={account.id.toString()}>
                                        {account.account_name}{account.account_number ? ` (${account.account_number})` : ''}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={errors.bank_account_id} />
                    </div>

                    <div>
                        <Label htmlFor="reference_number" required={data.payment_mode === 'cheque'}>{t(data.payment_mode === 'cheque' ? 'Cheque Number' : 'Reference Number')}</Label>
                        <Input
                            id="reference_number"
                            value={data.reference_number}
                            onChange={(e) => setData('reference_number', e.target.value)}
                            placeholder={t(data.payment_mode === 'cheque' ? 'Cheque Number' : 'Transaction reference')}
                        />
                        <InputError message={errors.reference_number} />
                    </div>
                </div>

                {data.customer_id && (
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-sm">{t('Outstanding Invoices')}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                {outstandingInvoices.length > 0 ? (
                                    <div className="space-y-2 max-h-40 overflow-y-auto">
                                        {outstandingInvoices.map((invoice) => (
                                            <div key={invoice.id} className="flex items-center justify-between p-2 border rounded">
                                                <div>
                                                    <span className="font-medium">{invoice.invoice_number}</span>
                                                    <span className="text-sm text-gray-500 dark:text-slate-400 ml-2">
                                                        Balance: <DualCurrencyAmount baseFirst className="inline-flex flex-col align-top" amount={invoice.balance_amount || 0} currencyCode={invoice.currency_code} baseAmount={Number(invoice.balance_amount || 0) * Number(invoice.exchange_rate || 1)} baseCurrencyCode={invoice.base_currency_code} />
                                                    </span>
                                                </div>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    onClick={() => addAllocation(invoice)}
                                                    disabled={selectedAllocations.some(a => a.invoice_id === invoice.id) || otherCurrency(invoice)}
                                                >
                                                    {t('Add')}
                                                </Button>
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <div className="text-center py-4 text-gray-500 dark:text-slate-400">
                                        <p>{t('No outstanding invoices found for this customer')}</p>
                                        <p className="mt-1 text-xs text-gray-400">
                                            {t('You can still enter an amount below to record an advance payment.')}
                                        </p>
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-sm">{t('Available Credit Notes')}</CardTitle>
                            </CardHeader>
                            <CardContent>
                                {availableCreditNotes.length > 0 ? (
                                    <div className="space-y-2 max-h-40 overflow-y-auto">
                                        {availableCreditNotes.map((creditNote) => (
                                            <div key={creditNote.id} className="flex items-center justify-between p-2 border rounded">
                                                <div>
                                                    <span className="font-medium">{creditNote.credit_note_number}</span>
                                                    <span className="text-sm text-gray-500 dark:text-slate-400 ml-2">
                                                        Balance: <DualCurrencyAmount baseFirst className="inline-flex flex-col align-top" amount={creditNote.balance_amount || 0} currencyCode={creditNote.currency_code} baseAmount={Number(creditNote.balance_amount || 0) * Number(creditNote.exchange_rate || 1)} baseCurrencyCode={creditNote.base_currency_code} />
                                                    </span>
                                                </div>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() => {
                                                        const totalInvoiceAmount = selectedAllocations.reduce((sum, a) => sum + a.amount, 0);
                                                        const currentCreditNotesSum = selectedCreditNotes.reduce((sum, c) => sum + c.amount, 0);
                                                        const remainingAmount = totalInvoiceAmount - currentCreditNotesSum;
                                                        const maxAmount = Math.min(creditNote.balance_amount, remainingAmount);
                                                        const newCreditNote = {
                                                            credit_note_id: creditNote.id,
                                                            amount: maxAmount > 0 ? maxAmount : creditNote.balance_amount
                                                        };
                                                        const newCreditNotes = [...selectedCreditNotes, newCreditNote];
                                                        setSelectedCreditNotes(newCreditNotes);
                                                        updateTotalAmount(selectedAllocations, newCreditNotes);
                                                    }}
                                                    disabled={selectedCreditNotes.some(c => c.credit_note_id === creditNote.id)}
                                                >
                                                    {t('Apply')}
                                                </Button>
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <div className="text-center py-4 text-gray-500 dark:text-slate-400">
                                        {t('No credit notes available for this customer')}
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                )}

                {(selectedAllocations.length > 0 || selectedCreditNotes.length > 0) && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm">{t('Payment Summary')}</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="space-y-3">
                                {selectedAllocations.map((allocation) => {
                                    const invoice = getInvoiceById(allocation.invoice_id);
                                    return (
                                        <div key={allocation.invoice_id} className="flex items-center gap-3 p-3 border rounded">
                                            <div className="flex-1">
                                                <div className="font-medium">{invoice?.invoice_number}</div>
                                                <div className="text-sm text-gray-500 dark:text-slate-400">
                                                    {t('Balance')}: <DualCurrencyAmount baseFirst className="inline-flex flex-col align-top" amount={invoice?.balance_amount || 0} currencyCode={invoice?.currency_code} baseAmount={Number(invoice?.balance_amount || 0) * Number(invoice?.exchange_rate || 1)} baseCurrencyCode={invoice?.base_currency_code} />
                                                </div>
                                            </div>
                                            <div className="w-32">
                                                <Input
                                                    type="number"
                                                    step="0.01"
                                                    value={allocation.amount}
                                                    onChange={(e) => updateAllocationAmount(allocation.invoice_id, Number(e.target.value) || 0)}
                                                    max={invoice?.balance_amount}
                                                />
                                            </div>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => removeAllocation(allocation.invoice_id)}
                                            >
                                                <Trash2 className="h-4 w-4 text-red-600 dark:text-red-300" />
                                            </Button>
                                        </div>
                                    );
                                })}
                                {selectedCreditNotes.map((creditNote, index) => {
                                    const note = availableCreditNotes.find(c => c.id === creditNote.credit_note_id);
                                    return (
                                        <div key={`credit-${index}`} className="flex items-center gap-3 p-3 border rounded bg-green-50 dark:bg-green-950/40">
                                            <div className="flex-1">
                                                <div className="font-medium text-green-700 dark:text-green-300">{note?.credit_note_number}</div>
                                                <div className="text-sm text-gray-500 dark:text-slate-400">
                                                    {t('Credit applied to payment')}
                                                </div>
                                            </div>
                                            <div className="w-32">
                                                <Input
                                                    type="number"
                                                    step="0.01"
                                                    value={creditNote.amount}
                                                    onChange={(e) => {
                                                        const newAmount = Number(e.target.value);
                                                        if (isNaN(newAmount)) return;
                                                        const note = availableCreditNotes.find(c => c.id === creditNote.credit_note_id);
                                                        const totalInvoiceAmount = selectedAllocations.reduce((sum, a) => sum + Number(a.amount || 0), 0);
                                                        const otherCreditNotesSum = selectedCreditNotes.reduce((sum, c, i) => 
                                                            i !== index ? sum + Number(c.amount || 0) : sum, 0
                                                        );
                                                        const maxAllowedForThis = totalInvoiceAmount - otherCreditNotesSum;
                                                        const maxAmount = Math.min(note?.balance_amount || 0, maxAllowedForThis);
                                                        const validAmount = Math.max(0, Math.min(newAmount, maxAmount));
                                                        const newCreditNotes = selectedCreditNotes.map((c, i) => 
                                                            i === index ? { ...c, amount: validAmount } : c
                                                        );
                                                        setSelectedCreditNotes(newCreditNotes);
                                                        updateTotalAmount(selectedAllocations, newCreditNotes);
                                                    }}
                                                    max={Math.min(
                                                        availableCreditNotes.find(c => c.id === creditNote.credit_note_id)?.balance_amount || 0,
                                                        selectedAllocations.reduce((sum, a) => sum + a.amount, 0)
                                                    )}
                                                    className="text-right"
                                                />
                                            </div>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => {
                                                    const newCreditNotes = selectedCreditNotes.filter((_, i) => i !== index);
                                                    setSelectedCreditNotes(newCreditNotes);
                                                    updateTotalAmount(selectedAllocations, newCreditNotes);
                                                }}
                                            >
                                                <Trash2 className="h-4 w-4 text-red-600 dark:text-red-300" />
                                            </Button>
                                        </div>
                                    );
                                })}
                            </div>
                        </CardContent>
                    </Card>
                )}
                <InputError message={(errors as Record<string, string>).allocations} />

                <div>
                    <CurrencyInput
                        label={t('Total Payment Amount')}
                        value={data.payment_amount}
                        currency={data.currency_code}
                        onChange={(value) => {
                            setData('payment_amount', value);
                            // Clear allocations if total is changed manually
                            if (parseFloat(value) !== selectedAllocations.reduce((sum, a) => sum + a.amount, 0)) {
                                setSelectedAllocations([]);
                            }
                        }}
                        error={errors.payment_amount}
                        required
                    />
                    {isAdvancePayment && (
                        <div className="mt-2 flex gap-2 rounded-md border border-blue-200 dark:border-blue-800/60 bg-blue-50 dark:bg-blue-950/40 p-3 text-sm text-blue-800 dark:text-blue-300">
                            <Info className="mt-0.5 h-4 w-4 shrink-0" />
                            <span>{t('No invoice is selected. This amount will be saved as an available customer deposit and can be applied to an invoice later.')}</span>
                        </div>
                    )}
                    <InputError message={errors.allocations} />
                </div>

                <TransactionCurrencyFields
                    currencyCode={data.currency_code}
                    exchangeRate={data.exchange_rate}
                    amount={data.payment_amount}
                    transactionDate={data.payment_date}
                    onCurrencyChange={(value) => setData('currency_code', value)}
                    onRateChange={(value) => setData('exchange_rate', value)}
                    errors={errors as Record<string, string>}
                    exchangeDifference={exchangeDifference}
                />

                <div>
                    <Label htmlFor="notes">{t('Notes')}</Label>
                    <Textarea
                        id="notes"
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                        rows={3}
                        placeholder={t('Enter notes')}
                    />
                    <InputError message={errors.notes} />
                </div>

                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" onClick={onSuccess}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        type="submit"
                        disabled={processing || Number(data.payment_amount) <= 0}
                    >
                        {processing ? t('Creating...') : t('Create')}
                    </Button>
                </div>
            </form>
            <Dialog open={isCustomerDialogOpen} onOpenChange={setIsCustomerDialogOpen}>
                {isCustomerDialogOpen && <CreateCustomer returnTo="current" onSuccess={customerCreated} />}
            </Dialog>
        </DialogContent>
    );
}
