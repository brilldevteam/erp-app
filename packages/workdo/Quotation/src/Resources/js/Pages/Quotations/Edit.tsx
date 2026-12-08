import React, { useState, useEffect } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { Quotation, QuotationItem } from './types';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import QuotationItemsTable from './components/QuotationItemsTable';
import ProductPickerDialog, { QuotationProduct } from '@/components/product-picker-dialog';
import { useTaxCalculator, calculateLineItemAmounts } from './components/TaxCalculator';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { InputError } from '@/components/ui/input-error';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DatePicker } from '@/components/ui/date-picker';
import { Separator } from '@/components/ui/separator';
import { CalendarDays, Package } from 'lucide-react';
import TransactionCurrencyFields from '@/components/transaction-currency-fields';
import { baseToTransactionAmount, formatTransactionMoney } from '@/utils/transaction-money';
import SalespersonField, { Salesperson } from './components/SalespersonField';
import { displayEmail } from '@/utils/display-email';
import { useFormFields } from '@/hooks/useFormFields';

interface EditProps {
    quotation: Quotation;
    customers: Array<{id: number; name: string; email?: string | null}>;
    warehouses: Array<{id: number; name: string; address: string}>;
    documentTemplates: Array<{ id: number; name: string; is_default: boolean }>;
    salespersons: Salesperson[];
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
    const { quotation, isCreatingRevision = false, quotationType, customers, warehouses, documentTemplates = [], productCatalog, auth, salespersons = [] } = page;
    const pageTitle = isCreatingRevision ? t('Create New Version') : quotationType === 'service' ? t('Edit Service Quotation') : quotationType === 'product' ? t('Edit Product Quotation') : t('Edit Quotation');
    const companyBaseCurrency = String(page.companyAllSetting?.defaultCurrency || 'USD').toUpperCase();
    const baseCurrency = String(quotation.base_currency_code || companyBaseCurrency).toUpperCase();
    const initialCurrency = quotation.base_currency_code
        ? String(quotation.currency_code || baseCurrency).toUpperCase()
        : baseCurrency;
    const [availableProducts, setAvailableProducts] = useState<QuotationProduct[]>([]);
    const [isProductPickerOpen, setIsProductPickerOpen] = useState(false);
    const [productPickerView, setProductPickerView] = useState<'browse' | 'create'>('browse');
    const [productsLoading, setProductsLoading] = useState(false);
    const noWarehouseValue = 'none';

    useFlashMessages();
    const { data, setData, put, processing, errors, clearErrors } = useForm({
        invoice_date: quotation.quotation_date,
        due_date: quotation.due_date,
        currency_code: initialCurrency,
        exchange_rate: initialCurrency === baseCurrency ? '1.00000000' : String(quotation.exchange_rate),
        customer_id: quotation.customer_id.toString(),
        salesperson_id: quotation.salesperson_id?.toString() || '',
        warehouse_id: quotation.warehouse_id?.toString() || '',
        document_template_id: quotation.document_template_id?.toString() || '',
        payment_terms: quotation.payment_terms || '',
        subject: quotation.subject || '',
        notes: quotation.notes || '',
        terms: quotation.terms || '',
        is_creating_revision: Boolean(isCreatingRevision),
        items: (quotation.items || []).map(item => {
            const calculations = calculateLineItemAmounts(
                item.quantity,
                item.unit_price,
                item.discount_percentage,
                item.tax_percentage,
                item.discount_type,
                item.discount_value
            );
            return {
                ...item,
                taxes: item.taxes || [],
                discount_amount: calculations.discountAmount,
                tax_amount: calculations.taxAmount,
                total_amount: calculations.totalAmount
            };
        }) as QuotationItem[]
    });

    const emptyItem = (): QuotationItem => ({
        product_id: 0,
        quantity: 1,
        unit_price: 0,
        discount_percentage: 0,
        discount_amount: 0,
        tax_percentage: 0,
        tax_amount: 0,
        total_amount: 0,
        taxes: []
    });

    const loadProducts = async (warehouseId: string) => {

        try {
            setProductsLoading(true);
            const response = await fetch(route('quotations.warehouse.products', { warehouse_id: warehouseId || undefined, type: quotationType || undefined }));
            if (!response.ok) {
                throw new Error(`Product request failed with status ${response.status}`);
            }
            setAvailableProducts(await response.json());
        } catch (error) {
            console.error('Failed to fetch quotation products:', error);
            setAvailableProducts([]);
        } finally {
            setProductsLoading(false);
        }
    };

    const addProducts = (products: QuotationProduct[]) => {
        const selectedItems = products.map(product => {
            const taxPercentage = product.taxes?.reduce((sum, tax) => sum + Number(tax.rate), 0) || 0;
            const price = baseToTransactionAmount(Number(product.sale_price) || 0, data.currency_code, baseCurrency, data.exchange_rate);
            return {
                ...emptyItem(), product_id: product.id, item_name: product.name, description: product.description || '', unit_price: price,
                tax_percentage: taxPercentage,
                taxes: product.taxes?.map(tax => ({ tax_name: tax.tax_name, tax_rate: Number(tax.rate) })) || [],
                tax_amount: price * taxPercentage / 100, total_amount: price * (1 + taxPercentage / 100),
            } as QuotationItem;
        });
        setData(current => ({
            ...current,
            items: [...current.items.filter(item => Number(item.product_id) > 0 || Boolean(item.item_name?.trim())), ...selectedItems],
        }));
        const productErrors = Object.keys(errors).filter(key => /^items\.\d+\.product_id$/.test(key));
        if (productErrors.length) clearErrors(...productErrors as any);
    };

    useEffect(() => {
        loadProducts(data.warehouse_id);
    }, []);

    const handleWarehouseChange = (value: string) => {
        const warehouseId = value === noWarehouseValue ? '' : value;
        setData(data => ({
            ...data,
            warehouse_id: warehouseId,
            items: [emptyItem()]
        }));
        loadProducts(warehouseId);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put(route('quotations.update', quotation.id));
    };

    const totals = useTaxCalculator(data.items);
    const customFields = useFormFields('getCustomFields', { ...data, module: 'Quotation', sub_module: 'Quotation', id: quotation.id }, setData, errors, 'edit', t);
    const notesAI = useFormFields('aiField', data, setData, errors, 'edit', 'notes', 'Notes', 'quotation', 'quotation');

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('Quotations'), url: route('quotations.index')},
                {label: pageTitle}
            ]}
            pageTitle={pageTitle}
        >
            <Head title={pageTitle} />

            <div>
                <form onSubmit={handleSubmit} className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <CalendarDays className="h-5 w-5" />
                                {t('Quotation Details')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                <div>
                                    <Label htmlFor="invoice_date" required>
                                        {t('Quotation Date')}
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
                                    <Label htmlFor="customer_id" required>
                                        {t('Customer')}
                                    </Label>
                                    <Select value={data.customer_id} onValueChange={(value) => setData('customer_id', value)}>
                                        <SelectTrigger>
                                            <SelectValue placeholder={t('Select Customer')} />
                                        </SelectTrigger>
                                        <SelectContent searchable>
                                            {customers.map((customer) => (
                                                <SelectItem key={customer.id} value={customer.id.toString()}>
                                                    {customer.name}{displayEmail(customer.email) ? ` - ${displayEmail(customer.email)}` : ''}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.customer_id} />
                                </div>

                                <div>
                                    <SalespersonField value={data.salesperson_id} initialSalespersons={salespersons} onChange={value => setData('salesperson_id', value)} />
                                    <InputError message={errors.salesperson_id} />
                                </div>

                                {quotationType !== 'service' && <div>
                                    <Label htmlFor="warehouse_id">
                                        {t('Warehouse')}
                                    </Label>
                                    <Select value={data.warehouse_id || noWarehouseValue} onValueChange={handleWarehouseChange}>
                                        <SelectTrigger>
                                            <SelectValue placeholder={t('Select Warehouse')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value={noWarehouseValue}>
                                                {t('No Warehouse')}
                                            </SelectItem>
                                            {warehouses.map((warehouse) => (
                                                <SelectItem key={warehouse.id} value={warehouse.id.toString()}>
                                                    {warehouse.name} - {warehouse.address}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.warehouse_id} />
                                </div>}

                                <div>
                                    <Label htmlFor="document_template_id">
                                        {t('Template')}
                                    </Label>
                                    <Select value={data.document_template_id || 'default'} onValueChange={(value) => setData('document_template_id', value === 'default' ? '' : value)}>
                                        <SelectTrigger>
                                            <SelectValue placeholder={t('Default Template')} />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="default">{t('Default Template')}</SelectItem>
                                            {documentTemplates.map((template) => (
                                                <SelectItem key={template.id} value={template.id.toString()}>
                                                    {template.name}{template.is_default ? ` (${t('Default')})` : ''}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.document_template_id} />
                                </div>

                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-3 gap-4 mt-4">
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

                                <div>
                                    <Label htmlFor="subject">{t('Subject')}</Label>
                                    <Input id="subject" value={data.subject} onChange={(e) => setData('subject', e.target.value)} placeholder={t('e.g., Event Coverage')} />
                                    <InputError message={errors.subject} />
                                </div>

                                <div>
                                    <div className="flex items-center justify-between gap-2">
                                        <Label htmlFor="notes">{t('Notes')}</Label>
                                        <div className="flex gap-2">{notesAI.map(field => <div key={field.id}>{field.component}</div>)}</div>
                                    </div>
                                    <Textarea
                                        id="notes"
                                        value={data.notes}
                                        onChange={(e) => setData('notes', e.target.value)}
                                        rows={2}
                                        placeholder={t('Additional notes...')}
                                    />
                                </div>
                            </div>
                            {customFields.length > 0 && (
                                <div className="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
                                    {customFields.map(field => <div key={field.id}>{field.component}</div>)}
                                </div>
                            )}
                            <div className="mt-6 border-t pt-6">
                                <TransactionCurrencyFields defaultEnabled={initialCurrency !== baseCurrency} currencyCode={data.currency_code} exchangeRate={data.exchange_rate} transactionDate={data.invoice_date} amount={totals.total} errors={errors} onCurrencyChange={value => setData('currency_code', value)} onRateChange={value => setData('exchange_rate', value)} />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader><CardTitle className="flex items-center gap-2 text-lg"><Package className="h-5 w-5" />{t('Quotation Items')}</CardTitle></CardHeader>
                        <CardContent>
                            <QuotationItemsTable
                                items={data.items}
                                onChange={(items) => setData('items', items)}
                                errors={errors}
                                products={availableProducts}
                                taxTypes={productCatalog?.taxes || []}
                                canManageTaxes={auth.user.permissions?.includes('manage-product-service-taxes') || false}
                                canCreateTaxes={auth.user.permissions?.includes('create-product-service-taxes') || false}
                                canEditTaxes={auth.user.permissions?.includes('edit-product-service-taxes') || false}
                                canDeleteTaxes={auth.user.permissions?.includes('delete-product-service-taxes') || false}
                                showAddButton
                                canCreateItem={auth.user.permissions?.includes('create-products') || auth.user.permissions?.includes('create-services') || auth.user.permissions?.includes('create-product-service-item') || false}
                                onCreateItem={() => { setProductPickerView('create'); setIsProductPickerOpen(true); }}
                                onAddMultipleItems={() => { setProductPickerView('browse'); setIsProductPickerOpen(true); }}
                                onClearError={(field) => clearErrors(field as any)}
                                currencyCode={data.currency_code}
                                baseCurrencyCode={baseCurrency}
                                exchangeRate={data.exchange_rate}
                            />

                            <div className="mt-6 flex justify-end">
                                <div className="w-80 bg-muted/30 rounded-lg p-4">
                                    <h3 className="font-semibold mb-3">{t('Quotation Summary')}</h3>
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
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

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
                        defaultProductType={quotationType ?? undefined}
                        catalogMode={quotationType === 'service' ? 'service' : quotationType === 'product' ? 'stock' : 'all'}
                        canCreateProduct={auth.user.permissions?.includes('create-products') || auth.user.permissions?.includes('create-services') || auth.user.permissions?.includes('create-product-service-item') || false}
                        loading={productsLoading}
                        onAdd={addProducts}
                        onProductCreated={product => setAvailableProducts(current => [...current, product])}
                    />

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
                                {isCreatingRevision ? (processing ? t('Creating...') : t('Create Version')) : (processing ? t('Updating...') : t('Update'))}
                            </Button>
                        </div>
                    </div>
                </form>
            </div>
        </AuthenticatedLayout>
    );
}
