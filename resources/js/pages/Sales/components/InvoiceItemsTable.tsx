import SalesLineDiscount from '@/components/sales-line-discount';
import { Textarea } from '@/components/ui/textarea';
import React from 'react';
import { usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { InvoiceTaxOption, SalesInvoiceItem } from '../types';
import ProductSelector from './ProductSelector';
import { calculateLineItemAmounts } from './TaxCalculator';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { InputError } from '@/components/ui/input-error';
import { ListPlus, Plus, Trash2 } from 'lucide-react';
import { baseToTransactionAmount, formatTransactionMoney } from '@/utils/transaction-money';
import { getCurrencySymbolForCode } from '@/utils/helpers';
import TaxField, { TaxOption } from '@/components/tax-field';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';

interface Props {
    items: SalesInvoiceItem[];
    onChange: (items: SalesInvoiceItem[]) => void;
    errors: any;
    products?: Array<{id: number; name: string; description?: string; sale_price: number; unit?: string; stock_quantity?: number; taxes?: Array<{id: number; tax_name: string; rate: number}>}>;
    taxTypes?: InvoiceTaxOption[];
    showAddButton?: boolean;
    invoiceType?: string;
    onClearError?: (field: string) => void;
    currencyCode?: string;
    baseCurrencyCode?: string;
    exchangeRate?: string | number;
    canCreateItem?: boolean;
    onCreateItem?: () => void;
    onAddMultipleItems?: () => void;
    canManageTaxes?: boolean;
    canCreateTaxes?: boolean;
    canEditTaxes?: boolean;
    canDeleteTaxes?: boolean;
    /** Shakir #51 (C1a): finance projects a line can be tagged with; the picker is hidden when empty. */
    projects?: Array<{ id: number; code: string; name: string; status?: string }>;
}

export default function InvoiceItemsTable({ items, onChange, errors, products = [], taxTypes = [], showAddButton = true, invoiceType = 'product', onClearError, currencyCode = 'USD', baseCurrencyCode = 'USD', exchangeRate = 1, canCreateItem = false, onCreateItem, onAddMultipleItems, canManageTaxes = false, canCreateTaxes = false, canEditTaxes = false, canDeleteTaxes = false, projects = [] }: Props) {
    const { t } = useTranslation();
    const currencySymbol = getCurrencySymbolForCode(currencyCode, usePage().props);
    const [availableTaxes, setAvailableTaxes] = React.useState<TaxOption[]>(taxTypes);

    React.useEffect(() => setAvailableTaxes(taxTypes), [taxTypes]);

    const addItem = () => {
        const newItem: SalesInvoiceItem = {
            product_id: null,
            item_name: '',
            quantity: 1,
            unit_price: 0,
            description: '',
            discount_type: 'percentage',
            discount_value: 0,
            discount_percentage: 0,
            discount_amount: 0,
            tax_percentage: 0,
            tax_amount: 0,
            total_amount: 0,
            taxes: []
        };
        onChange([...items, newItem]);
    };

    const removeItem = (index: number) => {
        const newItems = items.filter((_, i) => i !== index);
        onChange(newItems);
    };

    const updateItem = (index: number, field: keyof SalesInvoiceItem, value: any) => {
        const newItems = [...items];
        newItems[index] = { ...newItems[index], [field]: value };

        const item = newItems[index];
        if (field === 'discount_type') {
            item.discount_percentage = 0;
            item.discount_value = 0;
        }

        const calculations = calculateLineItemAmounts(
            item.quantity,
            item.unit_price,
            item.discount_percentage,
            item.tax_percentage,
            item.discount_type,
            item.discount_value
        );

        item.discount_amount = calculations.discountAmount;
        item.tax_amount = calculations.taxAmount;
        item.total_amount = calculations.totalAmount;

        onChange(newItems);
        const isValid = field === 'description'
            ? String(value).trim().length > 0
            : field === 'quantity'
                ? Number(value) > 0
                : field === 'unit_price'
                    ? Number(value) >= 0
                    : value !== null && value !== undefined && value !== '';
        if (isValid) {
            onClearError?.(`items.${index}.${field}`);
        }
    };

    const getSelectedTaxId = (item: SalesInvoiceItem) => {
        const currentTax = item.taxes?.[0];
        if (!currentTax) return 'none';
        if (currentTax.id) return String(currentTax.id);

        return availableTaxes.find((tax) =>
            tax.tax_name === currentTax.tax_name && Number(tax.rate) === Number(currentTax.tax_rate)
        )?.id.toString() ?? 'none';
    };

    const handleTaxSelect = (index: number, selectedTax: TaxOption | null) => {
        const newItems = [...items];
        const item = { ...newItems[index] };

        item.taxes = selectedTax ? [{
            id: selectedTax.id,
            tax_name: selectedTax.tax_name,
            tax_rate: Number(selectedTax.rate)
        }] : [];
        item.tax_percentage = selectedTax ? Number(selectedTax.rate) : 0;

        const calculations = calculateLineItemAmounts(
            item.quantity,
            item.unit_price,
            item.discount_percentage,
            item.tax_percentage,
            item.discount_type,
            item.discount_value
        );

        item.discount_amount = calculations.discountAmount;
        item.tax_amount = calculations.taxAmount;
        item.total_amount = calculations.totalAmount;
        newItems[index] = item;
        onChange(newItems);
    };

    const handleProductSelect = (index: number, productId: number, product?: any) => {
        const newItems = [...items];
        const totalTaxRate = product?.taxes?.reduce((sum: number, tax: any) => sum + Number(tax.rate), 0) || 0;
        const taxes = product?.taxes?.map((tax: any) => ({
            id: tax.id,
            tax_name: tax.tax_name,
            tax_rate: tax.rate
        })) || [];

        newItems[index] = {
            ...newItems[index],
            product_id: productId,
            item_name: product?.name || newItems[index].item_name || '',
            description: product?.description || '',
            unit_price: baseToTransactionAmount(Number(product?.sale_price) || 0, currencyCode, baseCurrencyCode, exchangeRate),
            tax_percentage: Number(totalTaxRate) || 0,
            taxes: taxes
        };

        const item = newItems[index];
        item.quantity = Number(item.quantity) || 1;
        item.discount_percentage = Number(item.discount_percentage) || 0;

        const calculations = calculateLineItemAmounts(
            item.quantity,
            item.unit_price,
            item.discount_percentage,
            item.tax_percentage,
            item.discount_type,
            item.discount_value
        );

        item.discount_amount = Number(calculations.discountAmount) || 0;
        item.tax_amount = Number(calculations.taxAmount) || 0;
        item.total_amount = Number(calculations.totalAmount) || 0;

        onChange(newItems);
        if (productId > 0) {
            onClearError?.(`items.${index}.product_id`);
        }
    };

    return (
        <div className="space-y-4">
            <div className="overflow-x-auto">
                <table className="min-w-full">
                    <thead>
                        <tr className="border-b border-border">
                            <th className="px-4 py-3 text-left text-sm font-semibold text-foreground">
                                {invoiceType === 'service' ? t('Service') : t('Product')} <span className="text-red-500">*</span>
                            </th>
                            {invoiceType === 'product' && (
                                <th className="px-4 py-3 text-left text-sm font-semibold text-foreground">
                                    {t('Qty')} <span className="text-red-500">*</span>
                                </th>
                            )}
                            <th className="px-4 py-3 text-left text-sm font-semibold text-foreground">
                                {t('Unit Price')} ({currencySymbol}) <span className="text-red-500">*</span>
                            </th>
                            <th className="px-4 py-3 text-left text-sm font-semibold text-foreground">
                                {t('Discount')}
                            </th>
                            <th className="px-4 py-3 text-left text-sm font-semibold text-foreground">
                                {t('Tax')}
                            </th>
                            <th className="px-4 py-3 text-left text-sm font-semibold text-foreground">
                                {t('Total')}
                            </th>
                            <th className="px-4 py-3 text-center text-sm font-semibold text-foreground">
                                {t('Action')}
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-border">
                        {items.map((item, index) => (
                            <tr key={index} className="align-top">
                                <td className="px-4 py-4">
                                    <ProductSelector
                                        products={products}
                                        value={Number(item.product_id) || 0}
                                        manualValue={item.item_name || ''}
                                        itemType={invoiceType}
                                        currencyCode={currencyCode}
                                        baseCurrencyCode={baseCurrencyCode}
                                        exchangeRate={exchangeRate}
                                        canCreateItem={canCreateItem}
                                        onCreateItem={onCreateItem}
                                        onChange={(productId, product) => handleProductSelect(index, productId, product)}
                                        onManualChange={(value) => {
                                            const nextItems = [...items];
                                            nextItems[index] = { ...nextItems[index], product_id: null, item_name: value };
                                            onChange(nextItems);
                                        }}
                                    />
                                    <InputError message={errors[`items.${index}.item_name`] || errors[`items.${index}.product_id`]} />
                                    <Textarea aria-label={t('Item description')} placeholder={t('Description')}
                                        className="mt-2 min-w-[260px] min-h-[100px]" rows={4} maxLength={20000}
                                        value={item.description ?? ''}
                                        onChange={e => updateItem(index, 'description', e.target.value)} />
                                    <InputError message={errors[`items.${index}.description`]} />
                                    {projects.length > 0 && (
                                        <div className="mt-2 min-w-[260px]">
                                            <Select value={item.project_id ? String(item.project_id) : 'none'}
                                                onValueChange={(value) => updateItem(index, 'project_id', value === 'none' ? null : Number(value))}>
                                                <SelectTrigger aria-label={t('Project')}><SelectValue /></SelectTrigger>
                                                <SelectContent searchable>
                                                    <SelectItem value="none">{t('No project')}</SelectItem>
                                                    {projects.map((project) => (
                                                        <SelectItem key={project.id} value={String(project.id)}>
                                                            {project.code} - {project.name}{project.status === 'closed' ? ` (${t('Closed')})` : ''}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                            <InputError message={errors[`items.${index}.project_id`]} />
                                        </div>
                                    )}
                                </td>
                                {invoiceType === 'product' && (
                                    <td className="px-4 py-4">
                                        {(() => {
                                            const product = products.find(p => p.id === item.product_id);
                                            const hasStockLimit = product?.stock_quantity !== undefined;
                                            return (
                                                <div>
                                                    <Input
                                                        type="number"
                                                        value={item.quantity}
                                                        onChange={(e) => updateItem(index, 'quantity', parseInt(e.target.value) || 0)}
                                                        className="w-20 text-sm"
                                                        min="1"
                                                        step="1"
                                                        required
                                                    />
                                                    {product && hasStockLimit && (
                                                        <div className="text-xs text-muted-foreground mt-1">
                                                            {t('Stock')}: {product.stock_quantity}
                                                        </div>
                                                    )}
                                                </div>
                                            );
                                        })()}
                                        <InputError message={errors[`items.${index}.quantity`]} />
                                    </td>
                                )}
                                <td className="px-4 py-4">
                                    <Input
                                        type="number"
                                        value={item.unit_price}
                                        onChange={(e) => updateItem(index, 'unit_price', parseFloat(e.target.value) || 0)}
                                        className="w-24 text-sm"
                                        min="0"
                                        step="0.01"
                                        required
                                    />
                                    <InputError message={errors[`items.${index}.unit_price`]} />
                                </td>
                                <td className="px-4 py-4">
                                    <SalesLineDiscount item={item} onChange={(field, value) => updateItem(index, field, value)} />
                                    <InputError message={errors[`items.${index}.discount_percentage`] || errors[`items.${index}.discount_value`] || errors[`items.${index}.discount_type`]} />
                                </td>
                                <td className="px-4 py-4">
                                    <TaxField
                                        value={getSelectedTaxId(item)}
                                        taxes={availableTaxes}
                                        onChange={(tax) => handleTaxSelect(index, tax)}
                                        onTaxesChange={setAvailableTaxes}
                                        canManage={canManageTaxes}
                                        canCreate={canCreateTaxes}
                                        canEdit={canEditTaxes}
                                        canDelete={canDeleteTaxes}
                                    />
                                </td>
                                <td className="px-4 py-4">
                                    <span className="text-sm font-medium">
                                        {formatTransactionMoney(item.total_amount, currencyCode)}
                                    </span>
                                </td>
                                <td className="px-4 py-4 text-center">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => removeItem(index)}
                                        className="text-red-600 dark:text-red-300 hover:text-red-800 dark:hover:text-red-300 h-8 w-8 p-0"
                                    >
                                        <Trash2 className="h-4 w-4" />
                                    </Button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            {showAddButton && (
                <div className="flex flex-wrap justify-start gap-2 px-4">
                    <Button
                        type="button"
                        onClick={addItem}
                        variant="outline"
                        size="sm"
                    >
                        <Plus className="mr-2 h-4 w-4" />
                        {t('Add New Row')}
                    </Button>
                    {onAddMultipleItems && <Button type="button" onClick={onAddMultipleItems} variant="outline" size="sm">
                        <ListPlus className="mr-2 h-4 w-4" />
                        {t('Add Multiple Items')}
                    </Button>}
                </div>
            )}

            <InputError message={errors.items} />
        </div>
    );
}
