import React, { useState, useEffect } from 'react';
import { Head, useForm, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { useFormFields } from '@/hooks/useFormFields';
import { InvoiceCustomerOption, InvoiceTaxOption, RevenueAccountOption, SalesInvoiceItem } from './types';
import RevenueAccountField, { defaultRevenueAccountId } from './components/RevenueAccountField';
import CostCentreSelect, { CostCentreOption } from '@/components/cost-centre-select';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import InvoiceItemsTable from './components/InvoiceItemsTable';
import ProductPickerDialog, { QuotationProduct } from '@/components/product-picker-dialog';
import { calculateLineItemAmounts, useTaxCalculator } from './components/TaxCalculator';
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
import { CalendarDays, Building2, User, FileText, Package } from 'lucide-react';
import TransactionCurrencyFields from '@/components/transaction-currency-fields';
import { Dialog } from '@/components/ui/dialog';
import CreateCustomer from '../../../../packages/workdo/Account/src/Resources/js/Pages/Customers/Create';
import { displayEmail } from '@/utils/display-email';

interface CreateProps {
    customers: InvoiceCustomerOption[];
    taxes: InvoiceTaxOption[];
    warehouses: Array<{ id: number; name: string; address: string }>;
    documentTemplates: Array<{ id: number; name: string; is_default: boolean }>;
    productCatalog: {
        categories: Array<{ id: number; name: string }>;
        units: Array<{ id: number; unit_name: string }>;
        taxes: Array<{ id: number; tax_name: string; rate: number }>;
    };
    revenueAccounts?: RevenueAccountOption[];
    costCentres?: CostCentreOption[];
    projects?: Array<{ id: number; code: string; name: string; status?: string }>;
    auth: { user: { permissions?: string[] } };
    initialProducts?: Array<{
        id: number;
        name: string;
        description?: string;
        sale_price: number;
        unit?: string;
        stock_quantity?: number;
        taxes?: Array<{ id: number; tax_name: string; rate: number }>;
    }>;
    initialInvoice?: {
        invoice_number: string;
        quotation_id: number;
        quotation_number: string;
        quotation_date: string;
        invoice_date: string;
        due_date: string;
        customer_id: string;
        warehouse_id: string;
        document_template_id?: string;
        type: 'product' | 'service';
        payment_terms: string;
        subject: string;
        notes: string;
        items: SalesInvoiceItem[];
    };
    salespersons?: Array<{ id: number; name: string; is_active: boolean }>;
    [key: string]: any;
}

export default function Create() {
    const { t } = useTranslation();
    const { customers, taxes = [], warehouses, documentTemplates = [], productCatalog, revenueAccounts = [], costCentres = [], projects = [], auth, initialInvoice, initialProducts = [], companyAllSetting, salespersons = [] } = usePage<CreateProps>().props;
    const baseCurrency = companyAllSetting?.defaultCurrency || 'USD';
    const [availableProducts, setAvailableProducts] = useState<QuotationProduct[]>(initialProducts);
    const [isProductPickerOpen, setIsProductPickerOpen] = useState(false);
    const [productPickerView, setProductPickerView] = useState<'browse' | 'create'>('browse');
    const [productsLoading, setProductsLoading] = useState(false);
    const [customerOptions, setCustomerOptions] = useState(customers);
    const [isCustomerDialogOpen, setIsCustomerDialogOpen] = useState(false);

    useEffect(() => setCustomerOptions(customers), [customers]);

    useFlashMessages();
    // "New invoice" menu opens the form as a product or service invoice; a converted quotation keeps its own type.
    const requestedType: 'product' | 'service' = new URLSearchParams(window.location.search).get('type') === 'service' ? 'service' : 'product';
    const initialType = initialInvoice?.type ?? requestedType;
    const pageTitle = initialType === 'service' ? t('Create Service Invoice') : t('Create Product Invoice');
    const { data, setData, post, processing, errors, clearErrors } = useForm({
        quotation_id: initialInvoice?.quotation_id ?? null,
        invoice_date: initialInvoice?.invoice_date ?? new Date().toISOString().split('T')[0],
        due_date: initialInvoice?.due_date ?? '',
        customer_id: initialInvoice?.customer_id ?? '',
        salesperson_id: (initialInvoice as any)?.salesperson_id ?? '',
        warehouse_id: initialInvoice?.warehouse_id ?? '',
        document_template_id: initialInvoice?.document_template_id ?? documentTemplates.find((template) => template.is_default)?.id?.toString() ?? '',
        type: initialType,
        revenue_account_id: defaultRevenueAccountId(revenueAccounts, initialType),
        cost_centre_id: '',
        payment_terms: initialInvoice?.payment_terms ?? '',
        sales_order_reference: (initialInvoice as any)?.sales_order_reference ?? '',
        subject: initialInvoice?.subject ?? '',
        notes: initialInvoice?.notes ?? '',
        currency_code: (initialInvoice as any)?.currency_code ?? '',
        exchange_rate: (initialInvoice as any)?.exchange_rate ?? '1.00000000',
        items: initialInvoice?.items ?? [{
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
        }] as SalesInvoiceItem[]
    });

    const customerCreated = (userId?: number) => {
        setIsCustomerDialogOpen(false);
        router.reload({
            only: ['customers'],
            onSuccess: (page) => {
                const refreshed = ((page.props as any).customers || []) as InvoiceCustomerOption[];
                setCustomerOptions(refreshed);
                if (userId) setData('customer_id', String(userId));
            },
        });
    };

    // Calendar sync fields
    const calendarFields = useFormFields('getCalendarSyncFields', data, setData, errors, 'create', t, 'Sales');

    useEffect(() => {
        loadAvailableProducts(data.type, data.warehouse_id);
    }, []);

    const mergeInitialProducts = (products: any[]) => {
        const merged = new Map<number, any>();
        [...initialProducts, ...products].forEach((product) => merged.set(product.id, product));
        return Array.from(merged.values());
    };

    const loadAvailableProducts = async (type: string, warehouseId: string) => {
        try {
            setProductsLoading(true);
            const url = type === 'service'
                ? route('sales-invoices.services')
                : route('sales-invoices.warehouse.products') + (warehouseId ? `?warehouse_id=${warehouseId}` : '');
            const response = await fetch(url);
            if (!response.ok) throw new Error(`Invoice item request failed with status ${response.status}`);
            setAvailableProducts(mergeInitialProducts(await response.json()));
        } catch (error) {
            console.error('Failed to fetch invoice items:', error);
            setAvailableProducts(initialProducts);
        } finally {
            setProductsLoading(false);
        }
    };

    const addProducts = (products: QuotationProduct[]) => {
        const selectedItems = products.map(product => {
            const taxPercentage = product.taxes?.reduce((sum, tax) => sum + Number(tax.rate), 0) || 0;
            const price = baseToTransactionAmount(Number(product.sale_price) || 0, data.currency_code, baseCurrency, data.exchange_rate);
            const amounts = calculateLineItemAmounts(1, price, 0, taxPercentage, 'percentage', 0);
            return {
                product_id: product.id, item_name: product.name, quantity: 1, unit_price: price, description: product.description || '',
                discount_type: 'percentage' as const, discount_value: 0, discount_percentage: 0,
                discount_amount: amounts.discountAmount, tax_percentage: taxPercentage,
                tax_amount: amounts.taxAmount, total_amount: amounts.totalAmount,
                taxes: product.taxes?.map(tax => ({ id: tax.id, tax_name: tax.tax_name, tax_rate: Number(tax.rate) })) || [],
            } as SalesInvoiceItem;
        });
        setData(current => ({
            ...current,
            items: [...current.items.filter(item => Number(item.product_id) > 0 || Boolean(item.item_name?.trim())), ...selectedItems],
        }));
        const productErrors = Object.keys(errors).filter(key => /^items\.\d+\.product_id$/.test(key));
        if (productErrors.length) clearErrors(...productErrors as any);
    };

    const handleWarehouseChange = async (value: string, resetItems = true) => {
        const warehouseId = value === 'none' ? '' : value;
        setData('warehouse_id', warehouseId);
        clearErrors('warehouse_id');
        await loadAvailableProducts('product', warehouseId);

        if (resetItems) {
            setData('items', [{
                product_id: 0,
                quantity: 1,
                unit_price: 0,
                discount_percentage: 0,
                discount_amount: 0,
                tax_percentage: 0,
                tax_amount: 0,
                total_amount: 0
            }]);
        }
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('sales-invoices.store'));
    };

    const totals = useTaxCalculator(data.items);

    // Recurring fields hook
    const recurringFields = useFormFields('salesInvoiceCreateFields', data, setData, errors, 'create');

    // Commission plan fields hook
    const commissionFields = useFormFields('commissionPlanBtn', data, setData, errors, 'create');

    // Sage fields hook
    const sageFields = useFormFields('salesInvoiceFields', data, setData, errors, 'create', t);

    // Custom fields hook
    const customFields = useFormFields('getCustomFields', { ...data, module: 'General', sub_module: 'Sales Invoice' }, setData, errors, 'create', t);

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Sales Invoice'), url: route('sales-invoices.index') },
                { label: t('Create Sales Invoice') }
            ]}
            pageTitle={pageTitle}
        >
            <Head title={pageTitle} />

            <div>
                <form onSubmit={handleSubmit} className="space-y-6">
                    <Card>
                        <CardHeader>
                            <div className="flex items-center justify-between">
                                <CardTitle className="flex items-center gap-2 text-lg">
                                    <CalendarDays className="h-5 w-5" />
                                    {t('Sales Invoice Details')}
                                </CardTitle>
                            </div>
                        </CardHeader>
                        <CardContent>
                            {initialInvoice && (
                                <div className="mb-5 grid gap-3 rounded-lg border border-primary/20 bg-primary/5 p-4 sm:grid-cols-3">
                                    <div>
                                        <p className="text-xs text-muted-foreground">{t('Invoice Number')}</p>
                                        <p className="font-semibold">{initialInvoice.invoice_number}</p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-muted-foreground">{t('Quotation Reference')}</p>
                                        <p className="font-semibold">{initialInvoice.quotation_number}</p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-muted-foreground">{t('Quotation Date')}</p>
                                        <p className="font-semibold">{initialInvoice.quotation_date}</p>
                                    </div>
                                </div>
                            )}
                            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                <div>
                                    <Label htmlFor="invoice_date" required>
                                        {t('Invoice Date')}
                                    </Label>
                                    <DatePicker
                                        id="invoice_date"
                                        value={data.invoice_date}
                                        onChange={(value) => {
                                            setData('invoice_date', value);
                                            if (value) clearErrors('invoice_date');
                                        }}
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
                                        onChange={(value) => {
                                            setData('due_date', value);
                                            if (value) clearErrors('due_date');
                                        }}
                                        required
                                    />
                                    <InputError message={errors.due_date} />
                                </div>

                                <div>
                                    <Label htmlFor="customer_id" required>
                                        {t('Customer')}
                                    </Label>
                                    <Select value={data.customer_id} onValueChange={(value) => {
                                        if (value === 'create-customer') { setIsCustomerDialogOpen(true); return; }
                                        const preferredCurrency = customerOptions.find((customer) => String(customer.id) === value)?.preferred_currency_code;
                                        setData((current) => ({
                                            ...current,
                                            customer_id: value,
                                            ...(preferredCurrency ? { currency_code: preferredCurrency, exchange_rate: '' } : {}),
                                        }));
                                        if (value) clearErrors('customer_id');
                                    }}>
                                        <SelectTrigger>
                                            <SelectValue placeholder={t('Select Customer')} />
                                        </SelectTrigger>
                                        <SelectContent searchable>
                                            <SelectItem value="create-customer" data-search-persistent><span className="font-medium text-primary">{t('Create Customer')}</span></SelectItem>
                                            {customerOptions.map((customer) => (
                                                <SelectItem key={customer.id} value={customer.id.toString()}>
                                                    {customer.company_name || customer.name}
                                                    {customer.contact_person_name && customer.contact_person_name !== customer.company_name ? ` — ${customer.contact_person_name}` : ''}
                                                    {displayEmail(customer.email) ? ` — ${displayEmail(customer.email)}` : ''}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.customer_id} />
                                    <InputError message={(errors as any).quotation_id} />
                                </div>

                                <div>
                                    <Label htmlFor="salesperson_id">{t('Salesperson')}</Label>
                                    <Select value={data.salesperson_id || 'none'} onValueChange={(value) => setData('salesperson_id', value === 'none' ? '' : value)}>
                                        <SelectTrigger id="salesperson_id">
                                            <SelectValue placeholder={t('Select Salesperson')} />
                                        </SelectTrigger>
                                        <SelectContent searchable>
                                            <SelectItem value="none">{t('No salesperson')}</SelectItem>
                                            {salespersons.map((person) => (
                                                <SelectItem key={person.id} value={String(person.id)}>
                                                    {person.name}{person.is_active ? '' : ` (${t('Inactive')})`}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={(errors as any).salesperson_id} />
                                </div>

                                {data.type === 'product' && (
                                    <div>
                                        <Label htmlFor="warehouse_id">
                                            {t('Warehouse')}
                                        </Label>
                                        <Select value={data.warehouse_id || 'none'} onValueChange={handleWarehouseChange}>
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
                                )}

                                <div>
                                    <Label htmlFor="document_template_id">
                                        {t('Template')}
                                    </Label>
                                    <Select value={data.document_template_id || 'default'} onValueChange={(value) => {
                                        setData('document_template_id', value === 'default' ? '' : value);
                                        clearErrors('document_template_id');
                                    }}>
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

                            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mt-4">
                                <RevenueAccountField
                                    accounts={revenueAccounts}
                                    value={data.revenue_account_id}
                                    onChange={(value) => {
                                        setData('revenue_account_id', value);
                                        clearErrors('revenue_account_id');
                                    }}
                                    error={(errors as Record<string, string>).revenue_account_id}
                                />
                                <CostCentreSelect value={data.cost_centre_id} onChange={(value) => setData('cost_centre_id', value)} options={costCentres} error={errors.cost_centre_id} />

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
                                    <Label htmlFor="sales_order_reference">{t('Sales Order Reference')}</Label>
                                    <Input
                                        id="sales_order_reference"
                                        value={data.sales_order_reference}
                                        onChange={(event) => setData('sales_order_reference', event.target.value)}
                                        placeholder={t('Optional sales order reference')}
                                    />
                                    <InputError message={(errors as any).sales_order_reference} />
                                </div>

                                <div>
                                    <Label htmlFor="subject">{t('Subject')}</Label>
                                    <Input id="subject" value={data.subject} onChange={(e) => {
                                        setData('subject', e.target.value);
                                        if (e.target.value.trim()) clearErrors('subject');
                                    }} placeholder={t('e.g., Event Coverage')} />
                                    <InputError message={errors.subject} />
                                </div>

                                <div>
                                    <Label htmlFor="notes">
                                        {t('Notes')}
                                    </Label>
                                    <Textarea
                                        id="notes"
                                        value={data.notes}
                                        onChange={(e) => setData('notes', e.target.value)}
                                        rows={2}
                                        placeholder={t('Additional notes...')}
                                    />
                                </div>
                            </div>

                            {/* Recurring Sales Invoice */}
                                <div className="mt-6">
                                    {recurringFields.map((field) => (
                                        <div key={field.id} className="mb-4">{field.component}</div>
                                    ))}
                                </div>
                            {/* Commission Plan Fields */}
                            <div className="mt-6">
                                {commissionFields.map((field) => (
                                    <div key={field.id}>
                                        {field.component}
                                    </div>
                                ))}
                            </div>

                            {/* Calendar Sync Field */}
                            <div className="mt-6">
                                {/* Calendar Sync Fields */}
                                {calendarFields.map((field) => (
                                    <div className='m-3' key={field.id}>
                                        {field.component}
                                    </div>
                                ))}
                            </div>

                            {/* Sage Fields */}
                            <div className="mt-6">
                                {sageFields.map((field) => (
                                    <div key={field.id}>
                                        {field.component}
                                    </div>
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
                                <TransactionCurrencyFields
                                    currencyCode={data.currency_code}
                                    exchangeRate={data.exchange_rate}
                                    amount={totals.total}
                                    transactionDate={data.invoice_date}
                                    onCurrencyChange={(value) => setData('currency_code', value)}
                                    onRateChange={(value) => setData('exchange_rate', value)}
                                    errors={errors as Record<string, string>}
                                />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader><CardTitle className="flex items-center gap-2 text-lg"><Package className="h-5 w-5" />{t('Sales Invoice Items')}</CardTitle></CardHeader>
                        <CardContent>
                            <InvoiceItemsTable
                                projects={projects}
                                items={data.items}
                                onChange={(items) => setData('items', items)}
                                errors={errors}
                                products={availableProducts}
                                taxTypes={taxes}
                                canManageTaxes={auth.user.permissions?.includes('manage-product-service-taxes') || false}
                                canCreateTaxes={auth.user.permissions?.includes('create-product-service-taxes') || false}
                                canEditTaxes={auth.user.permissions?.includes('edit-product-service-taxes') || false}
                                canDeleteTaxes={auth.user.permissions?.includes('delete-product-service-taxes') || false}
                                showAddButton
                                invoiceType={data.type}
                                canCreateItem={auth.user.permissions?.includes(data.type === 'service' ? 'create-services' : 'create-products') || auth.user.permissions?.includes('create-product-service-item') || false}
                                onCreateItem={() => { setProductPickerView('create'); setIsProductPickerOpen(true); }}
                                onAddMultipleItems={() => { setProductPickerView('browse'); setIsProductPickerOpen(true); }}
                                onClearError={(field) => clearErrors(field as any)}
                                currencyCode={data.currency_code}
                                baseCurrencyCode={baseCurrency}
                                exchangeRate={data.exchange_rate}
                            />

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

                    <ProductPickerDialog
                        open={isProductPickerOpen}
                        onOpenChange={setIsProductPickerOpen}
                        initialView={productPickerView}
                        products={availableProducts}
                        categories={productCatalog?.categories || []}
                        units={productCatalog?.units || []}
                        taxes={productCatalog?.taxes || taxes}
                        warehouses={warehouses}
                        warehouseId={data.warehouse_id}
                        defaultProductType={data.type}
                        catalogMode={data.type === 'service' ? 'service' : 'stock'}
                        canCreateProduct={auth.user.permissions?.includes(data.type === 'service' ? 'create-services' : 'create-products') || auth.user.permissions?.includes('create-product-service-item') || false}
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
            <Dialog open={isCustomerDialogOpen} onOpenChange={setIsCustomerDialogOpen}>
                {isCustomerDialogOpen && <CreateCustomer returnTo="current" onSuccess={customerCreated} />}
            </Dialog>
        </AuthenticatedLayout>
    );
}
