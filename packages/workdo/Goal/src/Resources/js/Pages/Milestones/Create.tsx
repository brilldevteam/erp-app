import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm, usePage, router } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { DatePicker } from '@/components/ui/date-picker';
import { CurrencyInput } from '@/components/ui/currency-input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { CreateMilestoneFormData, CreateMilestoneProps } from './types';
import { useFormFields } from '@/hooks/useFormFields';

export default function Create({ goals, onSuccess }: CreateMilestoneProps) {
    const { auth } = usePage<any>().props;
    const { t } = useTranslation();

    const { data, setData, post, processing, errors } = useForm<CreateMilestoneFormData>({
        goal_id: '',
        milestone_name: '',
        milestone_description: '',
        target_amount: 0,
        current_amount: 0,
        target_date: '',
        status: 'pending',
    });

    // Custom fields hook
    const customFields = useFormFields('getCustomFields', { ...data, module: 'Goal', sub_module: 'Milestones' }, setData, errors, 'create', t);

    // AI field hook for milestone description (ref: CMMS WorkOrders/Create.tsx)
    const milestoneDescAI = useFormFields('aiField', data, setData, errors, 'create', 'milestone_description', 'Milestone Description', 'goal', 'milestone');

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('goal.milestones.store'), {
            onSuccess: () => {
                onSuccess();
            }
        });
    };

    return (
        <DialogContent className="max-w-2xl max-h-[90vh]">
            <DialogHeader>
                <DialogTitle>{t('Create Milestone')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <div>
                    <Label htmlFor="goal_id" required>{t('Goal')}</Label>
                    <Select value={data.goal_id} onValueChange={(value) => setData('goal_id', value)}>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Goal')} />
                        </SelectTrigger>
                        <SelectContent>
                            {goals?.map((goal) => (
                                <SelectItem key={goal.id} value={goal.id.toString()}>
                                    {goal.goal_name}
                                </SelectItem>
                            )) || []}
                        </SelectContent>
                    </Select>
                    {auth.user?.permissions?.includes('create-goals') && (
                        <p className="text-xs text-gray-500 dark:text-gray-400 mb-1">
                            {t('Create goal here.')} <button type="button" onClick={() => router.get(route('goal.goals.index'))} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create goal')}</button>
                        </p>
                    )}
                    <InputError message={errors.goal_id} />
                </div>

                <div>
                    <Label htmlFor="milestone_name">{t('Milestone Name')}</Label>
                    <Input
                        id="milestone_name"
                        type="text"
                        value={data.milestone_name}
                        onChange={(e) => setData('milestone_name', e.target.value)}
                        placeholder={t('Enter Milestone Name')}
                        required
                    />
                    <InputError message={errors.milestone_name} />
                </div>

                <div>
                    <CurrencyInput
                        label={t('Target Amount')}
                        value={data.target_amount.toString()}
                        onChange={(value) => setData('target_amount', parseFloat(value) || 0)}
                        error={errors.target_amount}
                        required
                    />
                </div>

                <div>
                    <Label required>{t('Target Date')}</Label>
                    <DatePicker
                        value={data.target_date}
                        onChange={(value) => setData('target_date', value)}
                        placeholder={t('Select target date')}
                    />
                    <InputError message={errors.target_date} />
                </div>

                <div>
                    <div className="flex items-center justify-between mb-2">
                        <Label htmlFor="milestone_description">{t('Description')}</Label>
                        <div className="flex gap-2">
                            {milestoneDescAI.map(field => <div key={field.id}>{field.component}</div>)}
                        </div>
                    </div>
                    <Textarea
                        id="milestone_description"
                        value={data.milestone_description}
                        onChange={(e) => setData('milestone_description', e.target.value)}
                        placeholder={t('Enter Description')}
                        rows={3}
                    />
                    <InputError message={errors.milestone_description} />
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
