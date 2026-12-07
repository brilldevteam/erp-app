import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm, usePage, router } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { CurrencyInput } from '@/components/ui/currency-input';
import { useFormFields } from '@/hooks/useFormFields';

interface CreateProps {
    onSuccess: () => void;
}

export default function Create({ onSuccess }: CreateProps) {
    const { budgetPeriods, auth } = usePage<any>().props;
    const { t } = useTranslation();
    const { data, setData, post, processing, errors } = useForm({
        budget_name: '',
        period_id: '',
        budget_type: '',
    });

    // Custom fields hook
    const customFields = useFormFields('getCustomFields', { ...data, module: 'BudgetPlanner', sub_module: 'Budget' }, setData, errors, 'create', t);

    // AI field hook for budget name (ref: CMMS WorkOrders/Create.tsx)
    const budgetNameAI = useFormFields('aiField', data, setData, errors, 'create', 'budget_name', 'Budget Name', 'budgetplanner', 'budget');

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('budget-planner.budgets.store'), {
            onSuccess: () => {
                onSuccess();
            }
        });
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Create Budget')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <div className="flex gap-2 items-end">
                    <div className="flex-1">
                        <Label htmlFor="budget_name">{t('Budget Name')}</Label>
                        <Input
                            id="budget_name"
                            type="text"
                            value={data.budget_name}
                            onChange={(e) => setData('budget_name', e.target.value)}
                            placeholder={t('Enter Budget Name')}
                            required
                        />
                        <InputError message={errors.budget_name} />
                    </div>
                    {budgetNameAI.map(field => <div key={field.id}>{field.component}</div>)}
                </div>

                <div>
                    <Label required>{t('Budget Period')}</Label>
                    <Select value={data.period_id} onValueChange={(value) => setData('period_id', value)}>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Budget Period')} />
                        </SelectTrigger>
                        <SelectContent>
                            {budgetPeriods?.map((period: any) => (
                                <SelectItem key={period.id} value={period.id.toString()}>
                                    {period.period_name} ({period.financial_year})
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {auth.user?.permissions?.includes('manage-budget-periods') && (
                        <p className="text-xs text-gray-500 dark:text-slate-400 mb-1">
                            {t('Create budget period here.')} <button type="button" onClick={() => router.get(route('budget-planner.budget-periods.index'))} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create budget period')}</button>
                        </p>
                    )}
                    <InputError message={errors.period_id} />
                </div>

                <div>
                    <Label required>{t('Budget Type')}</Label>
                    <Select value={data.budget_type} onValueChange={(value) => setData('budget_type', value)}>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Budget Type')} />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="operational">{t('Operational')}</SelectItem>
                            <SelectItem value="capital">{t('Capital')}</SelectItem>
                            <SelectItem value="cash_flow">{t('Cash Flow')}</SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError message={errors.budget_type} />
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
