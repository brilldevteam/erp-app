import { useForm ,router } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { MultiSelectEnhanced } from '@/components/ui/multi-select-enhanced';
import { ClientFormProps } from './types';

export default function ClientForm({ dealId, availableClients, onSuccess }: ClientFormProps) {
    const { t } = useTranslation();

    const { data, setData, post, processing, errors } = useForm({
        client_ids: [] as number[],
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        if (data.client_ids.length === 0) return;

        post(route('lead.deals.assign-clients', dealId), {
            onSuccess: () => {
                setData('client_ids', []);
                onSuccess();
            },
            onError: (errors) => {
                console.error('Error assigning clients:', errors);
            },
        });
    };

    const handleCancel = () => {
        setData('client_ids', []);
    };

    return (
        <form onSubmit={submit} className="space-y-4 flex flex-col h-full">
            <div className="flex-1">
                <Label htmlFor="clients" className="text-sm font-medium text-gray-700 dark:text-gray-300">
                    {t('Select Clients')} <span className="text-red-500">*</span>
                </Label>
                <MultiSelectEnhanced
                    options={availableClients}
                    value={data.client_ids.map(id => id.toString())}
                    onValueChange={(values) => setData('client_ids', values.map(v => parseInt(v)))}
                    placeholder={t('Select clients')}
                    searchable={true}
                    className="min-h-[2.5rem] h-auto py-1.5"
                />
                <p className="text-xs text-gray-500 dark:text-gray-400 mb-1">
                    {t('Create clients here.')} <button type="button" onClick={() => router.get(route('users.index'))} className="text-blue-600 dark:text-blue-400 hover:underline">{t('Create Client')}</button>
                </p>
                {errors.client_ids && <p className="text-sm text-red-600 mt-1">{errors.client_ids}</p>}
            </div>

            <div className="flex flex-col gap-2 pt-4 border-t dark:border-gray-800 mt-auto">
                <Button
                    type="submit"
                    disabled={processing || data.client_ids.length === 0}
                    className="w-full text-white h-9 font-medium rounded-lg"
                >
                    {processing ? t('Adding...') : t('Add Clients')}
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
