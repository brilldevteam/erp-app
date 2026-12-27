import React, { useState } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useFormFields } from '@/hooks/useFormFields';
import { InvoiceVendorOption, ProjectContractOption, PurchaseInvoice, BillAccountOption, PurchaseInvoiceItem } from './types';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import InvoiceItemsTable from './components/InvoiceItemsTable';
import CostCentreSelect, { CostCentreOption } from '@/components/cost-centre-select';
import ProductPickerDialog, { QuotationProduct } from '@/components/product-picker-dialog';
import { useTaxCalculator, calculateLineItemAmounts } from './components/TaxCalculator';
import { formatCurrency } from '@/utils/helpers';
import { baseToTransactionAmount, formatTransactionMoney } from '@/utils/transaction-money';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { InputError } from '@/components/ui/input-error';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DatePicker } from '@/components/ui/date-picker';
import { Separator } from '@/components/ui/separator';
import { CalendarDays, Building2, User, Package, FileText } from 'lucide-react';
import TransactionCurrencyFields from '@/components/transaction-currency-fields';
import { displayEmail } from '@/utils/display-email';

interface EditProps {
    invoice: PurchaseInvoice;
    vendors: InvoiceVendorOption[];
    products: QuotationProduct[];
    warehouses: Array<{id: number; name: string; address: string}>;
    projectContracts: ProjectContractOption[];
    billAccounts: BillAccountOption[];
    costCentres?: CostCentreOption[];
    projects?: Array<{ id: number; code: string; name: string; status?: string }>;
    productCatalog: {
        categories: Array<{ id: number; name: string }>;
        units: Array<{ id: number; unit_name: string }>;
        taxes: Array<{ id: number; tax_name: string; rate: number }>;
    };
    auth: { user: { permissions?: string[] } };
    [key: string]: any;
}

export default function Edit() {
    const { t } = useTranslation();
    const page = usePage<EditProps>().props;
    const { invoice, vendors, products, warehouses, projectContracts, billAccounts, costCentres = [], projects = [], productCatalog, auth } = page;
    const [availableProducts, setAvailableProducts] = useState<QuotationProduct[]>(products);
    const [isProductPickerOpen, setIsProductPickerOpen] = useState(false);
    const [productPickerView, setProductPickerView] = useState<'browse' | 'create'>('browse');

    useFlashMessages();
    const companyBaseCurrency = String(page.companyAllSetting?.defaultCurrency || 'USD').toUpperCase();
    const baseCurrency = String(invoice.base_currency_code || companyBaseCurrency).toUpperCase();
    const initialCurrency = invoice.base_currency_code
        ? String(invoice.currency_code || baseCurrency).toUpperCase()
        : baseCurrency;
    const { data, setData, post, processing, errors } = useForm({
        _method: 'put',
        invoice_date: invoice.invoice_date,
        due_date: invoice.due_date,
        currency_code: initialCurrency,
        exchange_rate: initialCurrency === baseCurrency ? '1.00000000' : String(invoice.exchange_rate),
        supplier_invoice_number: invoice.supplier_invoice_number || '',
        purchase_order_number: invoice.purchase_order_number || '',
        vendor_id: invoice.vendor_id.toString(),
        project_contract_id: invoice.project_contract_id?.toString() || '',
        cost_centre_id: invoice.cost_centre_id?.toString() || '',
        warehouse_id: invoice.warehouse_id?.toString() || '',
        payment_terms: invoice.payment_terms || '',
        notes: invoice.notes || '',
        attachments: [] as File[],
        items: (invoice.items || []).map(item => {
            const unitPrice = Number(item.unit_price);
            const discountValue = Number(item.discount_value || 0);
            const calculations = calculateLineItemAmounts(
                item.quantity,
                unitPrice,
                item.discount_percentage,
                item.tax_percentage,
                item.discount_type,
                discountValue
            );
            return {
                ...item,
                quantity: Number(item.quantity),
                unit_price: unitPrice,
                discount_type: item.discount_type || 'percentage',
                discount_value: discountValue,
                taxes: item.taxes || [],
                discount_amount: calculations.discountAmount,
                tax_amount: calculations.taxAmount,
                total_amount: calculations.totalAmount
            };
        }) as PurchaseInvoiceItem[]
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('purchase-invoices.update', invoice.id), { forceFormData: true });
    };

    const totals = useTaxCalculator(data.items);

    const addProducts = (selectedProducts: QuotationProduct[]) => {
        const selectedItems = selectedProducts.map(product => {
            const taxPercentage = product.taxes?.reduce((sum, tax) => sum + Number(tax.rate), 0) || 0;
            const price = baseToTransactionAmount(Number(product.purchase_price) || 0, data.currency_code, baseCurrency, data.exchange_rate);
            const amounts = calculateLineItemAmounts(1, price, 0, taxPercentage, 'percentage', 0);
            return {
                product_id: product.id,
                item_name: product.name,
                description: product.description || '',
                account_id: null,
                quantity: 1,
                unit_price: price,
                discount_type: 'percentage' as const,
                discount_value: 0,
                discount_percentage: 0,
                discount_amount: amounts.discountAmount,
                tax_percentage: taxPercentage,
                tax_amount: amounts.taxAmount,
                total_amount: amounts.totalAmount,
                taxes: product.taxes?.map(tax => ({ id: tax.id, tax_name: tax.tax_name, tax_rate: Number(tax.rate) })) || [],
            } as PurchaseInvoiceItem;
        });
        setData('items', [...data.items.filter(item => Number(item.product_id) > 0 || Boolean(item.item_name?.trim())), ...selectedItems]);
    };

    // Recurring fields hook
    const recurringFields = useFormFields('purchaseInvoiceEditFields', data, setData, errors, 'edit', invoice);

    // Custom fields hook
    const customFields = useFormFields('getCustomFields', { ...data, module: 'General', sub_module: 'Purchase Invoice', id: invoice.id }, setData, errors, 'edit', t);
    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('Purchase'), url: route('purchase-invoices.index')},
                {label: t('Edit Purchase Invoice')}
            ]}
            pageTitle={t('Edit Purchase Invoice')}
        >
            <Head title={t('Edit Purchase Invoice')} />

            <div>
                <form onSubmit={handleSubmit} className="space-y-6">
                    {/* Invoice Details */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <CalendarDays className="h-5 w-5" />
                                {t('Purchase Invoice Details')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                <div>
                                    <Label htmlFor="invoice_date" required>
                                        {t('Invoice Date')}
                                    </Label>
                                    <DatePicker
                                        id="invoice_date"
                                        value={data.invoice_date}
                                        onChange={(value) => setData('invoice_date', value)}
                                        required
                                    />
                                    <InputError message={errors.invoice_date} />
                                </div>

                                <div>
                                    <Label htmlFor="due_date" required>
                                        {t('Due Date')}
                                    </Label>
                                    <DatePicker
                                        id="due_date"
                                        value={data.due_date}
                                        onChange={(value) => setData('due_date', value)}
                                        required
                                    />
                                    <InputError message={errors.due_date} />
                                </div>

                                <div>
                                    <Label htmlFor="vendor_id" required>
                                        {t('Vendor')}
                                    </Label>
                                    <Select value={data.vendor_id} onValueChange={(value) => {
                                        setData((current) => ({
                                            ...current,
                                            vendor_id: value,
                                            project_contract_id: '',
                                        }));
                                    }}>
                                        <SelectTrigger>
                                            <SelectValue placeholder={t('Select Vendor')} />
                                        </SelectTrigger>
                                        <SelectContent searchable>
                                            {vendors.map((vendor) => (
                                                <SelectItem key={vendor.id} value={vendor.id.toString()}>
                                                    {vendor.company_name
                                                        ? `${vendor.company_name} — ${vendor.contact_person_name || vendor.name}`
                                                        : `${vendor.name}${displayEmail(vendor.email) ? ` — ${displayEmail(vendor.email)}` : ''}`}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.vendor_id} />
                                </div>

                                <div>
                                    <Label htmlFor="project_contract_id">{t('Project Contract')}</Label>
                                    <Select value={data.project_contract_id || 'none'} onValueChange={(value) => setData('project_contract_id', value === 'none' ? '' : value)}>
                                        <SelectTrigger><SelectValue placeholder={t('Select Project Contract')} /></SelectTrigger>
                                        <SelectContent searchable>
                                            <SelectItem value="none">{t('No Project Contract')}</SelectItem>
                                            {projectContracts.filter((contract) => contract.vendor_user_id.toString() === data.vendor_id).map((contract) => (
                                                <SelectItem key={contract.id} value={contract.id.toString()}>
                                                    {contract.project.name} — {contract.scope_of_work} ({contract.type === 'main' ? t('Main Contractor') : t('Subcontractor')})
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={(errors as any).project_contract_id} />
                                    {data.vendor_id && projectContracts.filter((contract) => contract.vendor_user_id.toString() === data.vendor_id).length === 0 && (
                                        <p className="mt-1 text-xs text-muted-foreground">{t('No project contracts are available for this vendor.')}</p>
                                    )}
                                </div>
                                <CostCentreSelect value={data.cost_centre_id} onChange={(value) => setData('cost_centre_id', value)} options={costCentres} error={(errors as any).cost_centre_id} />

                                <div>
                                    <Label htmlFor="warehouse_id">
                                        {t('Warehouse')}
                                    </Label>
                                    <Select
                                        value={data.warehouse_id || 'none'}
                                        onValueChange={(value) => setData('warehouse_id', value === 'none' ? '' : value)}
                                    >
                                        <SelectTrigger>
                                            <SelectValue placeholder={t('Select Warehouse')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="none">{t('No Warehouse')}</SelectItem>
                                            {warehouses.map((warehouse) => (
                                                <SelectItem key={warehouse.id} value={warehouse.id.toString()}>
                                                    {warehouse.name} - {warehouse.address}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.warehouse_id} />
                                </div>

                                <div>
                                    <Label htmlFor="supplier_invoice_number">{t('Supplier Invoice Number')}</Label>
                                    <Input id="supplier_invoice_number" value={data.supplier_invoice_number} onChange={(event) => setData('supplier_invoice_number', event.target.value)} />
                                    <InputError message={(errors as any).supplier_invoice_number} />
                                </div>
                                <div>
                                    <Label htmlFor="purchase_order_number">{t('Purchase Order Number')}</Label>
                                    <Input id="purchase_order_number" value={data.purchase_order_number} onChange={(event) => setData('purchase_order_number', event.target.value)} />
                                    <InputError message={(errors as any).purchase_order_number} />
                                </div>
                                <div>
                                    <Label htmlFor="payment_terms">
                                        {t('Payment Terms')}
                                    </Label>
                                    <Input
                                        id="payment_terms"
                                        value={data.payment_terms}
                                        onChange={(e) => setData('payment_terms', e.target.value)}
                                        placeholder={t('e.g., Net 30')}
                                    />
                                </div>

                                <div className="md:col-span-2 lg:col-span-4">
                                    <Label htmlFor="notes">
                                        {t('Notes')}
                                    </Label>
                                    <Textarea
                                        id="notes"
                                        value={data.notes}
                                        onChange={(e) => setData('notes', e.target.value)}
                                        rows={2}
                                        className="min-h-[64px]"
                                        placeholder={t('Additional notes...')}
                                    />
                                </div>
                            </div>

                            {/* Recurring Purchase Invoice */}
                                <div className="mt-6">
                                    {recurringFields.map((field) => (
                                        <div key={field.id} className="mb-4">{field.component}</div>
                                    ))}
                                </div>

                            {/* Custom Fields */}
                            {customFields.length > 0 && (
                                <div className="mt-6">
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                        {customFields.map((field) => (
                                            <div key={field.id}>
                                                {field.component}
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}
                            <div className="mt-6 border-t pt-6">
                                <TransactionCurrencyFields defaultEnabled={initialCurrency !== baseCurrency} currencyCode={data.currency_code} exchangeRate={data.exchange_rate} transactionDate={data.invoice_date} amount={totals.total} errors={errors} onCurrencyChange={value => setData('currency_code', value)} onRateChange={value => setData('exchange_rate', value)} />
                            </div>
                        </CardContent>
                    </Card>

                    {/* Supporting Documents */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <FileText className="h-5 w-5" />
                                {t('Supporting Documents')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="space-y-4">
                                {invoice.attachments && invoice.attachments.length > 0 && (
                                    <div className="rounded-md border p-3 text-sm">
                                        <div className="mb-2 font-medium">{t('Existing documents')}</div>
                                        <ul className="space-y-2">
                                            {invoice.attachments.map((attachment) => (
                                                <li key={attachment.id} className="flex items-center justify-between gap-3">
                                                    <span className="truncate text-muted-foreground">{attachment.file_name}</span>
                                                    <a
                                                        href={attachment.download_url}
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="text-primary hover:underline"
                                                    >
                                                        {t('Download')}
                                                    </a>
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                )}
                                <div>
                                    <Label htmlFor="attachments">
                                        {t('Add supplier invoices, receipts, or other supporting documents')}
                                    </Label>
                                    <Input
                                        id="attachments"
                                        type="file"
                                        multiple
                                        accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx,.csv,.txt"
                                        onChange={(e) => setData('attachments', Array.from(e.target.files || []))}
                                    />
                                    <InputError message={(errors as any).attachments} />
                                    <InputError message={(errors as any)['attachments.0']} />
                                </div>
                                {data.attachments.length > 0 && (
                                    <div className="rounded-md border p-3 text-sm">
                                        <div className="mb-2 font-medium">{t('New selected files')}</div>
                                        <ul className="list-inside list-disc space-y-1 text-muted-foreground">
                                            {data.attachments.map((file, index) => (
                                                <li key={`${file.name}-${index}`}>{file.name}</li>
                                            ))}
                                        </ul>
                                    </div>
                                )}
                            </div>
                        </CardContent>
                    </Card>

                    {/* Invoice Items */}
                    <Card>
                        <CardHeader><CardTitle className="flex items-center gap-2 text-lg"><Package className="h-5 w-5" />{t('Purchase Invoice Items')}</CardTitle></CardHeader>
                        <CardContent>
                            <InvoiceItemsTable
                                items={data.items}
                                onChange={(items) => setData('items', items)}
                                errors={errors}
                                products={availableProducts}
                                accounts={billAccounts || []}
                                costCentres={costCentres}
                                projects={projects}
                                defaultCostCentreId={data.cost_centre_id}
                                taxTypes={productCatalog?.taxes || []}
                                showAddButton
                                canCreateItem={auth.user.permissions?.includes('create-products') || auth.user.permissions?.includes('create-services') || auth.user.permissions?.includes('create-product-service-item') || false}
                                onCreateItem={() => { setProductPickerView('create'); setIsProductPickerOpen(true); }}
                                onAddMultipleItems={() => { setProductPickerView('browse'); setIsProductPickerOpen(true); }}
                                currencyCode={data.currency_code}
                                baseCurrencyCode={baseCurrency}
                                exchangeRate={data.exchange_rate}
                                canManageTaxes={auth.user.permissions?.includes('manage-product-service-taxes') || false}
                                canCreateTaxes={auth.user.permissions?.includes('create-product-service-taxes') || false}
                                canEditTaxes={auth.user.permissions?.includes('edit-product-service-taxes') || false}
                                canDeleteTaxes={auth.user.permissions?.includes('delete-product-service-taxes') || false}
                            />

                            <ProductPickerDialog
                                open={isProductPickerOpen}
                                onOpenChange={setIsProductPickerOpen}
                                initialView={productPickerView}
                                products={availableProducts}
                                categories={productCatalog?.categories || []}
                                units={productCatalog?.units || []}
                                taxes={productCatalog?.taxes || []}
                                warehouses={warehouses}
                                warehouseId={data.warehouse_id}
                                catalogMode="all"
                                priceMode="purchase"
                                requireAvailableStock={false}
                                canCreateProduct={auth.user.permissions?.includes('create-products') || auth.user.permissions?.includes('create-services') || auth.user.permissions?.includes('create-product-service-item') || false}
                                onAdd={addProducts}
                                onProductCreated={product => setAvailableProducts(current => [...current, product])}
                            />

                            {/* Invoice Summary */}
                            <div className="mt-6 flex justify-end">
                                <div className="w-80 bg-muted/30 rounded-lg p-4">
                                    <h3 className="font-semibold mb-3">{t('Invoice Summary')}</h3>
                                    <div>
                                        <div className="flex justify-between text-sm">
                                            <span className="text-muted-foreground">{t('Subtotal')}</span>
                                            <span className="font-medium">{formatTransactionMoney(totals.subtotal, data.currency_code)}</span>
                                        </div>
                                        <div className="flex justify-between text-sm">
                                            <span className="text-muted-foreground">{t('Discount')}</span>
                                            <span className="font-medium text-red-600 dark:text-red-300">-{formatTransactionMoney(totals.discountAmount, data.currency_code)}</span>
                                        </div>
                                        <div className="flex justify-between text-sm">
                                            <span className="text-muted-foreground">{t('Tax')}</span>
                                            <span className="font-medium">{formatTransactionMoney(totals.taxAmount, data.currency_code)}</span>
                                        </div>
                                        <Separator className="my-2" />
                                        <div className="flex justify-between">
                                            <span className="font-semibold">{t('Total')}</span>
                                            <span className="font-bold text-lg">{formatTransactionMoney(totals.total, data.currency_code)}</span>
                                        </div>
                                        {data.currency_code !== baseCurrency && <div className="mt-1 text-right text-xs text-muted-foreground">
                                            {t('Base-currency equivalent')}: {formatCurrency(totals.total * (Number(data.exchange_rate) || 0))}
                                        </div>}
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Actions */}
                    <div className="flex justify-between items-center">
                        <div className="text-sm text-muted-foreground">
                            {data.items.length} {t('items added')}
                        </div>
                        <div className="flex gap-3">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => window.history.back()}
                            >
                                {t('Cancel')}
                            </Button>
                            <Button
                                type="submit"
                                disabled={processing || data.items.length === 0}
                            >
                                {processing ? t('Updating...') : t('Update')}
                            </Button>
                        </div>
                    </div>
                </form>
            </div>
        </AuthenticatedLayout>
    );
}
