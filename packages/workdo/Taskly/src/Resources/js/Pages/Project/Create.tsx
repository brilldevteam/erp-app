import { useForm, usePage, router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { MultiSelectEnhanced } from '@/components/ui/multi-select-enhanced';
import { DatePicker } from '@/components/ui/date-picker';
import { CurrencyInput } from '@/components/ui/currency-input';
import { useFormFields } from '@/hooks/useFormFields';
import { ProjectPropertyFields } from './ProjectPropertyFields';
import { ProjectCategory, emptyProjectPropertyInformation } from './types';
import { ProjectCategoryField } from './ProjectCategoryField';

interface CreateProps {
    onSuccess: () => void;
    users: Array<{
        id: number;
        name: string;
    }>;
}

export default function Create({ onSuccess, users }: CreateProps) {
    const { t } = useTranslation();
    const { auth } = usePage().props as any;

    const { data, setData, post, processing, errors } = useForm({
        name: '',
        category: 'production' as ProjectCategory,
        user_ids: [],
        description: '',
        budget: 0,
        start_date: '',
        end_date: '',
        property_information: emptyProjectPropertyInformation(),
    });

    // AI hooks for name and description fields
    const nameAI = useFormFields('aiField', data, setData, errors, 'create', 'name', 'Name', 'taskly', 'project');
    const descriptionAI = useFormFields('aiField', data, setData, errors, 'create', 'description', 'Description', 'taskly', 'project');
    const customFields = useFormFields('getCustomFields', { ...data, module: 'Taskly', sub_module: 'Projects' }, setData, errors, 'create', t);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('project.store'), {
            onSuccess: () => {
                onSuccess();
            }
        });
    };

    return (
        <DialogContent className="max-h-[90vh] max-w-3xl overflow-y-auto">
            <DialogHeader>
                <DialogTitle>{t('Create Project')}</DialogTitle>
            </DialogHeader>

            <form onSubmit={handleSubmit} className="space-y-4">
                <ProjectCategoryField
                    value={data.category}
                    onChange={(value) => setData('category', value)}
                    error={errors.category}
                />
                <div>
                    <div className="flex gap-2 items-end">
                        <div className="flex-1">
                            <Label htmlFor="name">{t('Name')}</Label>
                            <Input
                                id="name"
                                value={data.name}
                                onChange={(e) => setData('name', e.target.value)}
                                placeholder={t('Enter project name')}
                                className={errors.name ? 'border-red-500' : ''}
                                required
                            />
                            {errors.name && <p className="text-sm text-red-500 mt-1">{errors.name}</p>}
                        </div>
                        {nameAI.map(field => <div key={field.id}>{field.component}</div>)}
                    </div>
                </div>
                {data.category !== 'production' && <div className="grid grid-cols-2 gap-4">
                    <div>
                        <Label required>{t('Start Date')}</Label>
                        <DatePicker
                            value={data.start_date}
                            onChange={(value) => setData('start_date', value)}
                            placeholder={t('Select start date')}
                        />
                        {errors.start_date && <p className="text-sm text-red-500 mt-1">{errors.start_date}</p>}
                    </div>
                    <div>
                        <Label required>{t('End Date')}</Label>
                        <DatePicker
                            value={data.end_date}
                            onChange={(value) => setData('end_date', value)}
                            placeholder={t('Select end date')}
                        />
                        {errors.end_date && <p className="text-sm text-red-500 mt-1">{errors.end_date}</p>}
                    </div>
                </div>}
                {data.category !== 'production' && <div>
                    <Label required>{t('Users')}</Label>
                    <MultiSelectEnhanced
                        options={users.map(user => ({ value: user.id.toString(), label: user.name }))}
                        value={data.user_ids.map(id => id.toString())}
                        onValueChange={(value) => setData('user_ids', value.map(v => parseInt(v)))}
                        placeholder={t('Select users')}
                        searchable={true}
                    />
                    {users.length === 0 && auth.user?.permissions?.includes('create-users') && (
                        <p className="text-xs text-gray-500 dark:text-slate-400 mb-1">
                            {t('Create user here.')} <button type="button" onClick={() => router.get(route('users.index'))} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create user')}</button>
                        </p>
                    )}
                    {errors.user_ids && <p className="text-sm text-red-500 mt-1">{errors.user_ids}</p>}
                </div>}

                {data.category === 'property' && (
                    <ProjectPropertyFields
                        value={data.property_information}
                        onChange={(value) => setData('property_information', value)}
                        errors={errors}
                    />
                )}

                {data.category !== 'production' && <div>
                    <CurrencyInput
                        label={t('Budget')}
                        value={data.budget.toString()}
                        onChange={(value) => setData('budget', parseFloat(value) || 0)}
                        error={errors.budget}
                        required
                    />
                </div>}

                <div>
                    <div className="flex items-center justify-between mb-2">
                        <Label htmlFor="description">{t('Description')}</Label>
                        <div className="flex gap-2">
                            {descriptionAI.map(field => <div key={field.id}>{field.component}</div>)}
                        </div>
                    </div>
                    <Textarea
                        id="description"
                        rows={3}
                        value={data.description}
                        onChange={(e) => setData('description', e.target.value)}
                        placeholder={t('Enter project description')}
                        className={errors.description ? 'border-red-500' : ''}
                    />
                    {errors.description && <p className="text-sm text-red-500 mt-1">{errors.description}</p>}
                </div>

                {customFields.length > 0 && (
                    <div className="space-y-4">
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-1">
                            {customFields.map((field) => (
                                <div key={field.id}>
                                    {field.component}
                                </div>
                            ))}
                        </div>
                    </div>
                )}

                <div className="flex justify-end gap-2 pt-4">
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
