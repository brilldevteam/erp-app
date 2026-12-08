import React, { useState, useEffect } from 'react';
import { Head, useForm, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import { RetainerItem } from './types';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import RetainerItemsTable from './components/RetainerItemsTable';
import { useTaxCalculator } from './components/TaxCalculator';
import { formatCurrency } from '@/utils/helpers';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { InputError } from '@/components/ui/input-error';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DatePicker } from '@/components/ui/date-picker';
import { Separator } from '@/components/ui/separator';
import { ArrowLeft, CalendarDays, Package } from 'lucide-react';
import { useFormFields } from '@/hooks/useFormFields';

interface CreateProps {
    customers: Array<{id: number; name: string; email: string}>;
    warehouses: Array<{id: number; name: string; address: string}>;
    [key: string]: any;
}

export default function Create() {
    const { t } = useTranslation();
    const { customers, warehouses, auth } = usePage<CreateProps>().props;
    const [availableProducts, setAvailableProducts] = useState([]);

    useFlashMessages();
    const { data, setData, post, processing, errors } = useForm({
        retainer_date: new Date().toISOString().split('T')[0],
        due_date: '',
        customer_id: '',
        warehouse_id: '',
        payment_terms: '',
        notes: '',
        items: [{
            product_id: 0,
            quantity: 1,
            unit_price: 0,
            discount_percentage: 0,
            discount_amount: 0,
            tax_percentage: 0,
            tax_amount: 0,
            total_amount: 0
        }] as RetainerItem[]
    });

    // Custom fields hook
    const customFields = useFormFields('getCustomFields', { ...data, module: 'Retainer', sub_module: 'Retainer' }, setData, errors, 'create', t);
    // Calendar sync fields
    const calendarFields = useFormFields('getCalendarSyncFields', data, setData, errors, 'create', t, 'Retainer');

    // AI hooks for retainer fields
    const paymentTermsAI = useFormFields('aiField', data, setData, errors, 'create', 'payment_terms', 'Payment Terms', 'retainer', 'retainer');
    const notesAI = useFormFields('aiField', data, setData, errors, 'create', 'notes', 'Notes', 'retainer', 'retainer');

    useEffect(() => {
        handleWarehouseChange('none', false);
    }, []);

    const handleWarehouseChange = async (value: string, resetItems = true) => {
        const warehouseId = value === 'none' ? '' : value;
        setData('warehouse_id', warehouseId);

        try {
            const query = warehouseId ? `?warehouse_id=${warehouseId}` : '';
            const response = await fetch(route('retainers.warehouse.products') + query);
            setAvailableProducts(await response.json());
        } catch (error) {
            console.error('Failed to fetch retainer products:', error);
            setAvailableProducts([]);
        }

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
        post(route('retainers.store'));
    };

    const totals = useTaxCalculator(data.items);

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                {label: t('Retainer')},
                {label: t('Retainers'), url: route('retainers.index')},
                {label: t('Create Retainer')}
            ]}
            pageTitle={t('Create Retainer')}
            pageActions={
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => router.visit(route('retainers.index'))}
                >
                    <ArrowLeft className="h-4 w-4" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={t('Create Retainer')} />

            <div>
                <form onSubmit={handleSubmit} className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <CalendarDays className="h-5 w-5" />
                                {t('Retainer Details')}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                <div>
                                    <Label htmlFor="retainer_date" required>
                                        {t('Retainer Date')}
                                    </Label>
                                    <DatePicker
                                        id="retainer_date"
                                        value={data.retainer_date}
                                        onChange={(value) => setData('retainer_date', value)}
                                        required
                                    />
                                    <InputError message={errors.retainer_date} />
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
                                                    {customer.name}{customer.email && !customer.email.endsWith('@import.local') ? ` - ${customer.email}` : ''}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.customer_id} />
                                    {auth?.user?.permissions?.includes('manage-customers') && <p className="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                        {t('Create customer here.')} <button type="button" onClick={() => router.get(route('account.customers.index'))} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create customer')}</button>
                                    </p>}
                                </div>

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
                                    {auth?.user?.permissions?.includes('manage-warehouses') && <p className="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                        {t('Create warehouse here.')} <button type="button" onClick={() => router.get(route('warehouses.index'))} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create warehouse')}</button>
                                    </p>}
                                </div>
                            </div>

                            <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mt-4">
                                <div className="flex gap-2 items-end">
                                    <div className="flex-1">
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
                                    {paymentTermsAI.map(field => <div key={field.id}>{field.component}</div>)}
                                </div>

                                <div>
                                    <div className="flex items-center justify-between mb-2">
                                        <Label htmlFor="notes">
                                            {t('Notes')}
                                        </Label>
                                        <div className="flex gap-2">
                                            {notesAI.map(field => <div key={field.id}>{field.component}</div>)}
                                        </div>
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
                            
                            {/* Custom Fields */}
                            {customFields.length > 0 && (
                                <div>
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mt-4">
                                        {customFields.map((field) => (
                                            <div key={field.id}>
                                                {field.component}
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}

                            {/* Calendar Sync Fields */}
                            <div className="mt-6">
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    {calendarFields.map((field) => (
                                        <div key={field.id}>
                                            {field.component}
                                        </div>
                                    ))}
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <div className="flex items-center justify-between">
                                <CardTitle className="flex items-center gap-2 text-lg">
                                    <Package className="h-5 w-5" />
                                    {t('Retainer Items')}
                                </CardTitle>
                                <Button
                                    type="button"
                                    onClick={() => {
                                        const newItem = {
                                            product_id: 0,
                                            quantity: 1,
                                            unit_price: 0,
                                            discount_percentage: 0,
                                            discount_amount: 0,
                                            tax_percentage: 0,
                                            tax_amount: 0,
                                            total_amount: 0
                                        };
                                        setData('items', [...data.items, newItem]);
                                    }}
                                    variant="default"
                                    size="sm"
                                >
                                    + {t('Add Item')}
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent>
                            <RetainerItemsTable
                                items={data.items}
                                onChange={(items) => setData('items', items)}
                                errors={errors}
                                products={availableProducts}
                                showAddButton={false}
                            />

                            <div className="mt-6 flex justify-end">
                                <div className="w-80 bg-muted/30 rounded-lg p-4">
                                    <h3 className="font-semibold mb-3">{t('Retainer Summary')}</h3>
                                    <div>
                                        <div className="flex justify-between text-sm">
                                            <span className="text-muted-foreground">{t('Subtotal')}</span>
                                            <span className="font-medium">{formatCurrency(totals.subtotal)}</span>
                                        </div>
                                        <div className="flex justify-between text-sm">
                                            <span className="text-muted-foreground">{t('Discount')}</span>
                                            <span className="font-medium text-red-600 dark:text-red-300">-{formatCurrency(totals.discountAmount)}</span>
                                        </div>
                                        <div className="flex justify-between text-sm">
                                            <span className="text-muted-foreground">{t('Tax')}</span>
                                            <span className="font-medium">{formatCurrency(totals.taxAmount)}</span>
                                        </div>
                                        <Separator className="my-2" />
                                        <div className="flex justify-between">
                                            <span className="font-semibold">{t('Total')}</span>
                                            <span className="font-bold text-lg">{formatCurrency(totals.total)}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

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
        </AuthenticatedLayout>
    );
}
