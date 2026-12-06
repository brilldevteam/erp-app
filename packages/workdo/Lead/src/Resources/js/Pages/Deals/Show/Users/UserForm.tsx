import { useForm , router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useEffect } from 'react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { MultiSelectEnhanced } from '@/components/ui/multi-select-enhanced';
import { UserFormProps } from './types';

export default function UserForm({ dealId, availableUsers, onSuccess }: UserFormProps) {
    const { t } = useTranslation();

    const { data, setData, post, processing, errors, reset } = useForm({
        user_ids: [] as number[],
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        if (data.user_ids.length === 0) return;

        post(route('lead.deals.assign-users', dealId), {
            onSuccess: () => {
                setData('user_ids', []);
                onSuccess();
            },
            onError: (errors) => {
                console.error('Error assigning users:', errors);
            },
        });
    };

    const handleCancel = () => {
        setData('user_ids', []);
        reset();
    };

    return (
        <form onSubmit={submit} className="space-y-4 flex flex-col h-full">
            <div className="flex-1">
                <Label htmlFor="users" className="text-sm font-medium text-gray-700 dark:text-gray-300">
                    {t('Select Users')} <span className="text-red-500">*</span>
                </Label>
                <MultiSelectEnhanced
                    options={availableUsers}
                    value={data.user_ids.map(id => id.toString())}
                    onValueChange={(values) => setData('user_ids', values.map(v => parseInt(v)))}
                    placeholder={t('Select users')}
                    searchable={true}
                    className="min-h-[2.5rem] h-auto py-1.5"
                />
                <p className="text-xs text-gray-500 dark:text-gray-400 mb-1">
                    {t('Create user here.')} <button type="button" onClick={() => router.get(route('users.index'))} className="text-blue-600 dark:text-blue-400 hover:underline">{t('Create User')}</button>
                </p>
                {errors.user_ids && <p className="text-sm text-red-600 mt-1">{errors.user_ids}</p>}
            </div>

            <div className="flex flex-col gap-2 pt-4 border-t dark:border-gray-800 mt-auto">
                <Button
                    type="submit"
                    disabled={processing || data.user_ids.length === 0}
                    className="w-full text-white h-9 font-medium rounded-lg"
                >
                    {processing ? t('Adding...') : t('Add Users')}
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    onClick={handleCancel}
                    disabled={processing}
                    className="w-full h-9 font-medium rounded-lg"
                >
                    {t('Cancel')}
                </Button>
            </div>
        </form>
    );
}
