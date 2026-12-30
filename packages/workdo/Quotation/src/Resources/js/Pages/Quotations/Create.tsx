import React, { useState, useEffect } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { QuotationItem } from './types';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import QuotationItemsTable from './components/QuotationItemsTable';
import ProductPickerDialog, { QuotationProduct } from '@/components/product-picker-dialog';
import { useTaxCalculator } from './components/TaxCalculator';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { InputError } from '@/components/ui/input-error';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Dialog } from '@/components/ui/dialog';
import { DatePicker } from '@/components/ui/date-picker';
import { Separator } from '@/components/ui/separator';
import { CalendarDays, Package } from 'lucide-react';
import CreateCustomer from '../../../../../../Account/src/Resources/js/Pages/Customers/Create';
import CreateWarehouse from '@/pages/warehouses/create';
import TransactionCurrencyFields from '@/components/transaction-currency-fields';
import { baseToTransactionAmount, formatTransactionMoney } from '@/utils/transaction-money';
import SalespersonField, { Salesperson } from './components/SalespersonField';
import { displayEmail } from '@/utils/display-email';
import { useFormFields } from '@/hooks/useFormFields';

interface CreateProps {
    quotationType: 'product' | 'service';
    customers: Array<{id: number; name: string; email?: string | null}>;
    warehouses: Array<{id: number; name: string; address: string}>;
    documentTemplates: Array<{ id: number; name: string; is_default: boolean; terms?: string | null; notes?: string | null }>;
    salespersons: Salesperson[];
    productCatalog: {
        categories: Array<{ id: number; name: string }>;
        units: Array<{ id: number; unit_name: string }>;
        taxes: Array<{ id: number; tax_name: string; rate: number }>;
    };
    auth: {
        user: {
            permissions?: string[];
        };
    };
    [key: string]: any;
}

export default function Create() {
    const { t } = useTranslation();
    const { quotationType, customers, warehouses, documentTemplates = [], productCatalog, auth, companyAllSetting, salespersons = [] } = usePage<CreateProps>().props;
    const pageTitle = quotationType === 'service' ? t('Create Service Quotation') : t('Create Product Quotation');
    const createItemPermission = quotationType === 'service' ? 'create-services' : 'create-products';
    const baseCurrency = companyAllSetting?.defaultCurrency || 'USD';
    const [availableProducts, setAvailableProducts] = useState<QuotationProduct[]>([]);
    const [isProductPickerOpen, setIsProductPickerOpen] = useState(false);
    const [productPickerView, setProductPickerView] = useState<'browse' | 'create'>('browse');
    const [productsLoading, setProductsLoading] = useState(false);
    const [isCustomerModalOpen, setIsCustomerModalOpen] = useState(false);
    const [isWarehouseModalOpen, setIsWarehouseModalOpen] = useState(false);
    const noWarehouseValue = 'none';
    const addCustomerValue = 'add-new-customer';
    const addWarehouseValue = 'add-new-warehouse';
    const defaultTemplate = documentTemplates.find((template) => template.is_default);

    useFlashMessages();
    const { data, setData, post, processing, errors, clearErrors } = useForm({
        type: quotationType,
        invoice_date: new Date().toISOString().split('T')[0],
        due_date: '',
        currency_code: baseCurrency,
        exchange_rate: '1.00000000',
        customer_id: '',
        salesperson_id: '',
        warehouse_id: '',
        document_template_id: defaultTemplate?.id?.toString() ?? '',
        payment_terms: '',
        subject: '',
        notes: defaultTemplate?.notes ?? '',
        terms: defaultTemplate?.terms ?? '',
        items: [{
            product_id: 0,
            quantity: 1,
            unit_price: 0,
            description: '',
            discount_type: 'percentage' as const,
            discount_value: 0,
            discount_percentage: 0,
            discount_amount: 0,
            tax_percentage: 0,
            tax_amount: 0,
            total_amount: 0
        }] as QuotationItem[]
    });

    const handleTemplateChange = (value: string) => {
        const template = value === 'default'
            ? defaultTemplate
            : documentTemplates.find((candidate) => candidate.id.toString() === value);

        setData((current) => ({
            ...current,
            document_template_id: template?.id?.toString() ?? '',
            notes: template?.notes ?? '',
            terms: template?.terms ?? '',
        }));
    };

    const emptyItem = (): QuotationItem => ({
        product_id: 0,
        quantity: 1,
        unit_price: 0,
        discount_percentage: 0,
        discount_amount: 0,
        tax_percentage: 0,
        tax_amount: 0,
        total_amount: 0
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
                ...emptyItem(),
                product_id: product.id,
                item_name: product.name,
                description: product.description || '',
                unit_price: price,
                tax_percentage: taxPercentage,
                taxes: product.taxes?.map(tax => ({ tax_name: tax.tax_name, tax_rate: Number(tax.rate) })) || [],
                tax_amount: price * taxPercentage / 100,
                total_amount: price * (1 + taxPercentage / 100),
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
        loadProducts('');
    }, []);

    const handleWarehouseChange = (value: string) => {
        if (value === addWarehouseValue) {
            setIsWarehouseModalOpen(true);
            return;
        }

        const warehouseId = value === noWarehouseValue ? '' : value;
        setData(data => ({
            ...data,
            warehouse_id: warehouseId,
            items: [emptyItem()]
        }));
        loadProducts(warehouseId);
    };

    const handleWarehouseCreated = (warehouse?: { id: number; name: string; address: string }) => {
        setIsWarehouseModalOpen(false);
        if (warehouse) {
            handleWarehouseChange(warehouse.id.toString());
        }
    };



    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('quotations.store'));
    };

    const handleCustomerChange = (value: string) => {
        if (value === addCustomerValue) {
            setIsCustomerModalOpen(true);
            return;
        }

        setData('customer_id', value);
    };

    const handleCustomerCreated = (userId?: number) => {
        setIsCustomerModalOpen(false);
        if (userId) {
            setData('customer_id', userId.toString());
        }
    };

    const totals = useTaxCalculator(data.items);
    const customFields = useFormFields('getCustomFields', { ...data, module: 'Quotation', sub_module: 'Quotation' }, setData, errors, 'create', t);
    const calendarFields = useFormFields('getCalendarSyncFields', data, setData, errors, 'create', t, 'Quotation');
    const notesAI = useFormFields('aiField', data, setData, errors, 'create', 'notes', 'Notes', 'quotation', 'quotation');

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
                                    <Select value={data.customer_id} onValueChange={handleCustomerChange}>
                                        <SelectTrigger>
                                            <SelectValue placeholder={t('Select Customer')} />
                                        </SelectTrigger>
                                        <SelectContent searchable>
                                            {customers.map((customer) => (
                                                <SelectItem key={customer.id} value={customer.id.toString()}>
                                                    {customer.name}{displayEmail(customer.email) ? ` - ${displayEmail(customer.email)}` : ''}
                                                </SelectItem>
                                            ))}
                                            {auth.user.permissions?.includes('create-customers') && (
                                                <SelectItem
                                                    value={addCustomerValue}
                                                    className="mt-1 border-t border-border pt-2 font-medium text-primary focus:text-primary"
                                                >
                                                    + {t('Add New Customer')}
                                                </SelectItem>
                                            )}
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
                                            {auth.user.permissions?.includes('create-warehouses') && (
                                                <SelectItem
                                                    value={addWarehouseValue}
                                                    className="mt-1 border-t border-border pt-2 font-medium text-primary focus:text-primary"
                                                >
                                                    + {t('Add New Warehouse')}
                                                </SelectItem>
                                            )}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.warehouse_id} />
                                </div>}

                                <div>
                                    <Label htmlFor="document_template_id">
                                        {t('Template')}
                                    </Label>
                                    <Select value={data.document_template_id || 'default'} onValueChange={handleTemplateChange}>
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
                            </div>
                            {customFields.length > 0 && (
                                <div className="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
                                    {customFields.map(field => <div key={field.id}>{field.component}</div>)}
                                </div>
                            )}
                            {calendarFields.length > 0 && (
                                <div className="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
                                    {calendarFields.map(field => <div key={field.id}>{field.component}</div>)}
                                </div>
                            )}
                            <div className="mt-6 border-t pt-6">
                                <TransactionCurrencyFields currencyCode={data.currency_code} exchangeRate={data.exchange_rate} transactionDate={data.invoice_date} amount={totals.total} errors={errors} onCurrencyChange={value => setData('currency_code', value)} onRateChange={value => setData('exchange_rate', value)} />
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
                                canCreateItem={auth.user.permissions?.includes(createItemPermission) || auth.user.permissions?.includes('create-product-service-item') || false}
                                onCreateItem={() => { setProductPickerView('create'); setIsProductPickerOpen(true); }}
                                onAddMultipleItems={() => { setProductPickerView('browse'); setIsProductPickerOpen(true); }}
                                onClearError={(field) => clearErrors(field as any)}
                                currencyCode={data.currency_code}
                                baseCurrencyCode={baseCurrency}
                                exchangeRate={data.exchange_rate}
                            />

                            <div className="mt-6 flex flex-col gap-6 border-t pt-6 lg:flex-row lg:items-stretch">
                                <div className="flex min-w-0 flex-1 flex-col gap-4 sm:flex-row">
                                <div className="flex w-full flex-col sm:w-[270px]">
                                    <div className="flex items-center justify-between gap-2">
                                        <Label htmlFor="notes">{t('Notes')}</Label>
                                        <div className="flex gap-2">{notesAI.map(field => <div key={field.id}>{field.component}</div>)}</div>
                                    </div>
                                    <Textarea
                                        id="notes"
                                        value={data.notes}
                                        onChange={(event) => setData('notes', event.target.value)}
                                        rows={4}
                                        className="mt-2 min-h-[100px] flex-auto"
                                        placeholder={t('Add quotation notes')}
                                    />
                                    <InputError message={errors.notes} />
                                </div>
                                <div className="flex w-full flex-col sm:w-[270px]">
                                    <Label htmlFor="terms">{t('Terms and Conditions')}</Label>
                                    <Textarea
                                        id="terms"
                                        value={data.terms}
                                        onChange={(event) => setData('terms', event.target.value)}
                                        rows={4}
                                        className="mt-2 min-h-[100px] flex-auto"
                                        placeholder={t('Add terms and conditions')}
                                    />
                                    <InputError message={(errors as Record<string, string>).terms} />
                                </div>
                                </div>

                                <div className="w-full shrink-0 rounded-lg bg-muted/30 p-4 lg:w-80">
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
                        defaultProductType={quotationType}
                        catalogMode={quotationType === 'service' ? 'service' : 'stock'}
                        canCreateProduct={auth.user.permissions?.includes(createItemPermission) || auth.user.permissions?.includes('create-product-service-item') || false}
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
                                {processing ? t('Creating...') : t('Create')}
                            </Button>
                        </div>
                    </div>
                </form>
            </div>

            <Dialog open={isCustomerModalOpen} onOpenChange={setIsCustomerModalOpen}>
                {isCustomerModalOpen && (
                    <CreateCustomer
                        onSuccess={handleCustomerCreated}
                        returnToCurrentPage
                    />
                )}
            </Dialog>

            <Dialog open={isWarehouseModalOpen} onOpenChange={setIsWarehouseModalOpen}>
                {isWarehouseModalOpen && (
                    <CreateWarehouse
                        onSuccess={handleWarehouseCreated}
                        quotationContext
                    />
                )}
            </Dialog>
        </AuthenticatedLayout>
    );
}
