import { DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { CurrencyInput } from '@/components/ui/currency-input';
import { DatePicker } from '@/components/ui/date-picker';
import InputError from '@/components/ui/input-error';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { formatCurrency } from '@/utils/helpers';
import { Asset } from './types';

const today = () => {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
};

/** Record that an asset was sold or scrapped. */
export default function Dispose({ asset, onSuccess }: { asset: Asset; onSuccess: () => void }) {
    const { t } = useTranslation();
    const { data, setData, post, processing, errors } = useForm({
        disposal_date: today(),
        disposal_type: 'sold',
        proceeds: '',
        reason: '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('assets.assets.dispose', asset.id), { preserveScroll: true, onSuccess });
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Dispose Asset')}</DialogTitle>
            </DialogHeader>
            <div className="rounded-lg bg-gray-50 dark:bg-white/5 p-4 text-sm">
                <p className="font-medium">{asset.name}</p>
                <p className="text-muted-foreground">{t('Serial Code')}: {asset.serial_code || '-'} | {t('Purchase Cost')}: {formatCurrency(asset.purchase_cost || 0)}</p>
            </div>
            <form onSubmit={submit} className="space-y-4">
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <Label required>{t('Disposal Date')}</Label>
                        <DatePicker value={data.disposal_date} onChange={(date) => setData('disposal_date', date)} maxDate={new Date()} placeholder={t('Select date')} />
                        <InputError message={errors.disposal_date} />
                    </div>
                    <div>
                        <Label required>{t('What happened?')}</Label>
                        <Select value={data.disposal_type} onValueChange={(value) => setData('disposal_type', value)}>
                            <SelectTrigger><SelectValue /></SelectTrigger>
                            <SelectContent>
                                <SelectItem value="sold">{t('Sold')}</SelectItem>
                                <SelectItem value="scrapped">{t('Scrapped')}</SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError message={errors.disposal_type} />
                    </div>
                </div>
                {data.disposal_type === 'sold' && (
                    <CurrencyInput label={t('Sale Amount')} value={data.proceeds} onChange={(value) => setData('proceeds', value)} error={errors.proceeds} required />
                )}
                <div>
                    <Label htmlFor="disposal_reason" required>{t('Reason')}</Label>
                    <Textarea id="disposal_reason" value={data.reason} onChange={(e) => setData('reason', e.target.value)} maxLength={1000} rows={3} required />
                    <InputError message={errors.reason} />
                </div>
                <p className="text-xs text-muted-foreground">
                    {t('The whole asset leaves the register on this date. No journal is posted: see the gain or loss in the Asset Disposals report and post it.')}
                </p>
                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" onClick={onSuccess}>{t('Cancel')}</Button>
                    <Button type="submit" disabled={processing}>{processing ? t('Saving...') : t('Dispose Asset')}</Button>
                </div>
            </form>
        </DialogContent>
    );
}
