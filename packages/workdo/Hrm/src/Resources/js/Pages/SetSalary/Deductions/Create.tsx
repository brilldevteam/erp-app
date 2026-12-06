import { useForm, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import InputError from '@/components/ui/input-error';
import { CurrencyInput } from '@/components/ui/currency-input';

interface CreateDeductionProps {
    employeeId: number;
    deductionTypes: Array<{ id: number; name: string }>;
    onSuccess: () => void;
}

export default function Create({ employeeId, deductionTypes, onSuccess }: CreateDeductionProps) {
    const { t } = useTranslation();
    const { auth } = usePage().props as any; 
    const { data, setData, post, processing, errors } = useForm({
        employee_id: employeeId,
        deduction_type_id: '',
        type: '',
        amount: '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('hrm.deductions.store'), {
            only: ['errors', 'flash', 'deductions'],
            onSuccess: () => {
                onSuccess();
            },
            onError: () => {
                // Keep modal open on validation errors
            }
        });
    };

    return (
        <DialogContent className="max-w-md">
            <DialogHeader>
                <DialogTitle>{t('Add Deduction')}</DialogTitle>
            </DialogHeader>
            
            <form onSubmit={handleSubmit} className="space-y-4">
                <div>
                    <Label htmlFor="deduction_type_id" required>{t('Deduction Type')}</Label>
                    <Select value={data.deduction_type_id} onValueChange={(value) => setData('deduction_type_id', value)} required>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select deduction type')} />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            {deductionTypes.map((type) => (
                                <SelectItem key={type.id} value={type.id.toString()}>
                                    {type.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {auth.user?.permissions?.includes('create-deduction-types') && (
                        <p className="text-xs text-gray-500 mb-1">
                            {t('Create deduction type here.')} <button onClick={() => router.get(route('hrm.deduction-types.index'))} className="text-blue-600 hover:underline">{t('Create Deduction Type')}</button>
                        </p>
                    )}
                    <InputError message={errors.deduction_type_id} />
                </div>

                <div>
                    <Label htmlFor="type" required>{t('Type')}</Label>
                    <Select value={data.type} onValueChange={(value) => setData('type', value)} required>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select type')} />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="fixed">{t('Fixed')}</SelectItem>
                            <SelectItem value="percentage">{t('Percentage')}</SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError message={errors.type} />
                </div>

                <div>
                    {data.type === 'percentage' ? (
                        <>
                            <Label htmlFor="amount" required>{t('Percentage')}</Label>
                            <Input
                                id="amount"
                                type="number"
                                step="0.01"
                                min="0"
                                max="100"
                                value={data.amount}
                                onChange={(e) => setData('amount', e.target.value)}
                                placeholder={t('Enter percentage')}
                                required
                            />
                            <InputError message={errors.amount} />
                        </>
                    ) : (
                        <CurrencyInput
                            label={t('Amount')}
                            value={data.amount}
                            onChange={(value) => setData('amount', value)}
                            error={errors.amount}
                            placeholder={t('Enter amount')}
                            required
                        />
                    )}
                </div>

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