import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm, router } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { CurrencyInput } from '@/components/ui/currency-input';
import { DatePicker } from '@/components/ui/date-picker';
import { Textarea } from '@/components/ui/textarea';
import { CreatePettyCashRequestProps, CreatePettyCashRequestFormData } from './types';
import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import axios from 'axios';
import PettyCashDocuments from '../Shared/PettyCashDocuments';
import { useFormFields } from '@/hooks/useFormFields';

export default function Create({ onSuccess }: CreatePettyCashRequestProps) {
    const { auth, users, pettycashcategories } = usePage<any>().props;
    const [filteredCategories, setFilteredCategories] = useState(pettycashcategories || []);
    const [filteredApprovedBies, setFilteredApprovedBies] = useState(users || []);
    const [filteredCreatedBies, setFilteredCreatedBies] = useState(users || []);
    const { t } = useTranslation();
    const { data, setData, post, processing, errors } = useForm<CreatePettyCashRequestFormData>({
        request_date: new Date().toLocaleDateString('en-CA'),
        user_id: '',
        categorie_id: '',
        requested_amount: '',
        remarks: '',
        attachments: [] as File[],
    });

    // Custom fields hook
    const customFields = useFormFields('getCustomFields', { ...data, module: 'PettyCashManagement', sub_module: 'Petty Cash Requests' }, setData, errors, 'create', t);

    useEffect(() => {
        if (data.user_id) {
            axios.get(route('pettycashmanagement.users.categories', data.user_id))
                .then(response => {
                    setFilteredCategories(response.data);
                })
                .catch(() => {
                    setFilteredCategories([]);
                });
        } else {
            setFilteredCategories(pettycashcategories || []);
            setData('categorie_id', '');
        }
    }, [data.user_id]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('petty-cash-management.petty-cash-requests.store'), {
            forceFormData: true,
            onSuccess: () => {
                onSuccess();
            }
        });
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Create Petty Cash Request')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4 !pt-5">
                <div>
                    <Label htmlFor="user_id" required>{t('User')}</Label>
                    <Select value={data.user_id?.toString() || ''} onValueChange={(value) => setData('user_id', value)}>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select User')} />
                        </SelectTrigger>
                        <SelectContent>
                            {users?.map((item: any) => (
                                <SelectItem key={item.id} value={item.id.toString()}>
                                    {item.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.user_id} />
                </div>

                <div>
                    <Label required>{t('Request Date')}</Label>
                    <DatePicker
                        value={data.request_date}
                        onChange={(date) => setData('request_date', date)}
                        placeholder={t('Select Date')}
                        required
                    />
                    <InputError message={errors.request_date} />
                </div>

                <div>
                    <Label htmlFor="categorie_id" required>{t('Category')}</Label>
                    <Select value={data.categorie_id?.toString() || ''} onValueChange={(value) => setData('categorie_id', value)}>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Category')} />
                        </SelectTrigger>
                        <SelectContent>
                            {pettycashcategories?.map((item: any) => (
                                <SelectItem key={item.id} value={item.id.toString()}>
                                    {item.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    {auth.user?.permissions?.includes('create-petty-cash-categories') && (
                        <p className="text-xs text-gray-500 dark:text-gray-400 mb-1">
                            {t('Create category here.')} <button type="button" onClick={() => router.get(route('petty-cash-management.petty-cash-categories.index'))} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create category')}</button>
                        </p>
                    )}
                    <InputError message={errors.categorie_id} />
                </div>

                <div>
                    <CurrencyInput
                        label={t('Amount')}
                        value={data.requested_amount}
                        onChange={(value) => setData('requested_amount', value)}
                        error={errors.requested_amount}
                        required
                    />
                </div>

                <div>
                    <Label htmlFor="remarks">{t('Remarks')}</Label>
                    <Textarea
                        id="remarks"
                        value={data.remarks}
                        onChange={(e) => setData('remarks', e.target.value)}
                        placeholder={t('Enter Remarks')}
                        rows={3}
                    />
                    <InputError message={errors.remarks} />
                </div>

                <PettyCashDocuments files={data.attachments} onChange={(files) => setData('attachments', files)} errors={errors as Record<string, string>} disabled={processing} />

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
