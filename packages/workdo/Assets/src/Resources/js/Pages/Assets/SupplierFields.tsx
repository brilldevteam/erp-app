import { useTranslation } from 'react-i18next';
import { router } from '@inertiajs/react';
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';

interface Vendor {
    id: number;
    vendor_code?: string;
    company_name: string;
}

interface Props {
    vendors: Vendor[];
    vendorId: string;
    voucherNo: string;
    onVendorChange: (value: string) => void;
    onVoucherChange: (value: string) => void;
    errors: Record<string, string | undefined>;
}

const NONE = 'none';

/** Supplier (a company vendor) and purchase voucher number for a fixed asset (Sithari's review #6). */
export default function SupplierFields({ vendors, vendorId, voucherNo, onVendorChange, onVoucherChange, errors }: Props) {
    const { t } = useTranslation();

    return (
        <div className="grid grid-cols-2 gap-4">
            <div>
                <Label htmlFor="vendor_id">{t('Supplier')}</Label>
                <Select value={vendorId || NONE} onValueChange={(value) => onVendorChange(value === NONE ? '' : value)}>
                    <SelectTrigger id="vendor_id">
                        <SelectValue placeholder={t('Select Supplier')} />
                    </SelectTrigger>
                    <SelectContent searchable>
                        <SelectItem value={NONE}>{t('No supplier')}</SelectItem>
                        {(vendors || []).map((vendor) => (
                            <SelectItem key={vendor.id} value={vendor.id.toString()}>
                                {vendor.company_name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                <p className="text-xs text-gray-500 dark:text-slate-400 mt-1">
                    {t('Supplier not listed?')} <button type="button" onClick={() => router.get(route('account.vendors.index'))} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Add vendor')}</button>
                </p>
                <InputError message={errors.vendor_id} />
            </div>
            <div>
                <Label htmlFor="purchase_voucher_no">{t('Purchase Voucher Number')}</Label>
                <Input
                    id="purchase_voucher_no"
                    type="text"
                    maxLength={100}
                    value={voucherNo}
                    onChange={(e) => onVoucherChange(e.target.value)}
                    placeholder={t('Enter Purchase Voucher Number')}
                />
                <InputError message={errors.purchase_voucher_no} />
            </div>
        </div>
    );
}
