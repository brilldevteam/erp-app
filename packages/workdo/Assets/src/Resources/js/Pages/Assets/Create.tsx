import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Input } from '@/components/ui/input';
import { DatePicker } from '@/components/ui/date-picker';
import { CurrencyInput } from '@/components/ui/currency-input';
import { Textarea } from '@/components/ui/textarea';
import MediaPicker from '@/components/MediaPicker';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { CreateAssetProps, CreateAssetFormData } from './types';
import { usePage,router } from '@inertiajs/react';
import { useEffect } from 'react';
import axios from 'axios';
import { useFormFields } from '@/hooks/useFormFields';
import SupplierFields from './SupplierFields';
import CostCentreSelect from '@/components/cost-centre-select';

export default function Create({ onSuccess }: CreateAssetProps) {
    const { categories, locations, vendors, costCentres } = usePage<any>().props;

    const { t } = useTranslation();
    const { data, setData, post, processing, errors } = useForm<CreateAssetFormData>({
        name: '',
        purchase_date: '',
        supported_date: '',
        serial_code: '',
        quantity: '',
        unit_price: '',
        purchase_cost: '',
        warranty_period: '',
        location: '',
        location_id: '',
        description: '',
        image: '',
        category_id: '',
        vendor_id: '',
        cost_centre_id: '',
        purchase_voucher_no: '',
    });

    // Custom fields hook
    const customFields = useFormFields('getCustomFields', { ...data, module: 'Assets', sub_module: 'Assets' }, setData, errors, 'create', t);

    // AI hooks for asset fields
    const assetNameAI = useFormFields('aiField', data, setData, errors, 'create', 'name', 'Asset Name', 'assets', 'asset');
    const descriptionAI = useFormFields('aiField', data, setData, errors, 'create', 'description', 'Description', 'assets', 'asset');
    const serialCodeAI = useFormFields('aiField', data, setData, errors, 'create', 'serial_code', 'Serial Code', 'assets', 'asset');

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('assets.assets.store'), {
            onSuccess: () => {
                onSuccess();
            }
        });
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Create Asset')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <div className="flex gap-2 items-end">
                    <div className="flex-1">
                        <Label htmlFor="name">{t('Name')}</Label>
                        <Input
                            id="name"
                            type="text"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            placeholder={t('Enter Name')}
                            required
                        />
                        <InputError message={errors.name} />
                    </div>
                    {assetNameAI.map(field => <div key={field.id}>{field.component}</div>)}
                </div>

                <div className="grid grid-cols-2 gap-4">
                    <div>
                        <Label required>{t('Purchase Date')}</Label>
                        <DatePicker
                            value={data.purchase_date}
                            onChange={(date) => setData('purchase_date', date)}
                            placeholder={t('Select Purchase Date')}
                        />
                        <InputError message={errors.purchase_date} />
                    </div>
                    <div>
                        <Label>{t('Supported Date')}</Label>
                        <DatePicker
                            value={data.supported_date}
                            onChange={(date) => setData('supported_date', date)}
                            placeholder={t('Select Supported Date')}
                        />
                        <InputError message={errors.supported_date} />
                    </div>
                </div>

                <div>
                    <Label required htmlFor="category_id">{t('Category')}</Label>
                    <Select value={data.category_id?.toString() || ''} onValueChange={(value) => setData('category_id', value)}>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Category')} />
                        </SelectTrigger>
                        <SelectContent>
                            {categories.map((item: any) => (
                                <SelectItem key={item.id} value={item.id.toString()}>
                                    {item.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <p className="text-xs text-gray-500 dark:text-slate-400 mt-1">
                        {t('Create category here.')} <button type="button" onClick={() => router.get(route('assets.categories.index'))} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create category')}</button>
                    </p>
                    <InputError message={errors.category_id} />
                </div>

                <SupplierFields
                    vendors={vendors}
                    vendorId={data.vendor_id}
                    voucherNo={data.purchase_voucher_no}
                    onVendorChange={(value) => setData('vendor_id', value)}
                    onVoucherChange={(value) => setData('purchase_voucher_no', value)}
                    errors={errors}
                />

                {costCentres?.length > 0 && (
                    <CostCentreSelect value={data.cost_centre_id} onChange={(value) => setData('cost_centre_id', value)} options={costCentres} error={errors.cost_centre_id} />
                )}

                <div className="grid grid-cols-2 gap-4">
                    <div className="flex gap-2 items-end">
                        <div className="flex-1">
                            <Label htmlFor="serial_code">{t('Serial Code')}</Label>
                            <Input
                                id="serial_code"
                                type="text"
                                value={data.serial_code}
                                onChange={(e) => setData('serial_code', e.target.value)}
                                placeholder={t('Enter Serial Code')}
                                required
                            />
                            <InputError message={errors.serial_code} />
                        </div>
                        {serialCodeAI.map(field => <div key={field.id}>{field.component}</div>)}
                    </div>
                    <div>
                        <Label htmlFor="quantity">{t('Quantity')}</Label>
                        <Input
                            id="quantity"
                            type="number"
                            step="1"
                            min="0"
                            required
                            value={data.quantity}
                            onChange={(e) => {
                                const quantity = e.target.value;
                                setData('quantity', quantity);
                                // Auto-calculate purchase cost
                                const cost = (parseFloat(quantity) || 0) * (parseFloat(data.unit_price) || 0);
                                setData('purchase_cost', cost.toFixed(2));
                            }}
                            placeholder="0"

                        />
                        <InputError message={errors.quantity} />
                    </div>
                </div>

                <div className="grid grid-cols-2 gap-4">
                    <div>
                        <CurrencyInput
                            label={t('Unit Price')}
                            value={data.unit_price}
                            onChange={(value) => {
                                setData('unit_price', value);
                                // Auto-calculate purchase cost
                                const cost = (parseFloat(data.quantity) || 0) * (parseFloat(value) || 0);
                                setData('purchase_cost', cost.toFixed(2));
                            }}
                            error={errors.unit_price}
                            required
                        />
                    </div>
                    <div>
                        <Label htmlFor="purchase_cost">{t('Purchase Cost')}</Label>
                        <Input
                            id="purchase_cost"
                            type="text"
                            value={data.purchase_cost}
                            readOnly
                            className="bg-gray-50 dark:bg-white/5 cursor-not-allowed"
                            placeholder="0.00"
                        />
                        <InputError message={errors.purchase_cost} />
                    </div>
                </div>

                <div>
                    <Label htmlFor="warranty_period">{t('Warranty Period')}</Label>
                    <Input
                        id="warranty_period"
                        type="text"
                        value={data.warranty_period}
                        onChange={(e) => setData('warranty_period', e.target.value)}
                        placeholder={t('Enter Warranty Period')}

                    />
                    <InputError message={errors.warranty_period} />
                </div>

                <div>
                    <Label htmlFor="location_id">{t('Location')}</Label>
                    <Select value={data.location_id} onValueChange={(value) => setData('location_id', value)}>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Location')} />
                        </SelectTrigger>
                        <SelectContent>
                            {locations?.map((location: any) => (
                                <SelectItem key={location.id} value={location.id.toString()}>
                                    {location.name} ({location.code})
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    
                        <p className="text-xs text-gray-500 dark:text-slate-400 mb-1">
                            {t('Create location here.')} <button type="button" onClick={() => router.get(route('assets.asset-locations.index'), )} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create location')}</button>
                        </p>
                  
                    <InputError message={errors.location_id} />
                </div>

                <div>
                    <div className="flex items-center justify-between mb-2">
                        <Label htmlFor="description">{t('Description')}</Label>
                        <div className="flex gap-2">
                            {descriptionAI.map(field => <div key={field.id}>{field.component}</div>)}
                        </div>
                    </div>
                    <Textarea
                        id="description"
                        value={data.description}
                        onChange={(e) => setData('description', e.target.value)}
                        placeholder={t('Enter Description')}
                        rows={3}
                    />
                    <InputError message={errors.description} />
                </div>

                <div>
                    <MediaPicker
                        label={t('Image')}
                        value={data.image}
                        onChange={(value) => setData('image', Array.isArray(value) ? value[0] || '' : value)}
                        placeholder={t('Select Image...')}
                        showPreview={true}
                        multiple={false}
                    />
                    <InputError message={errors.image} />
                </div>

                {/* Custom Fields */}
                {customFields.length > 0 && (
                    <div className="space-y-4">
                        <div className="grid grid-cols-1 md:grid-cols-1 gap-4">
                            {customFields.map((field) => (
                                <div key={field.id}>
                                    {field.component}
                                </div>
                            ))}
                        </div>
                    </div>
                )}

                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" onClick={onSuccess}>
                        {t('Cancel')}
                    </Button>
                    <Button type="submit" disabled={processing}>
                        {processing ? t('Creating...') : t('Create')}
                    </Button>
                </div>
            </form>
        </DialogContent>
    );
}
