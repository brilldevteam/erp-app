import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm, router } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { CurrencyInput } from '@/components/ui/currency-input';
import { DatePicker } from '@/components/ui/date-picker';
import { usePage } from '@inertiajs/react';
import { useFormFields } from '@/hooks/useFormFields';

interface EditContractTemplateProps {
    template: any;
    onSuccess: () => void;
}

interface EditContractTemplateFormData {
    subject: string;
    value: string;
    type_id: string;
    start_date: string;
    end_date: string;
    description: string;
    status: string;
}

export default function Edit({ template, onSuccess }: EditContractTemplateProps) {
    const { users, contractTypes, auth } = usePage<any>().props;
    const { t } = useTranslation();
    const { data, setData, put, processing, errors } = useForm<EditContractTemplateFormData>({
        subject: template.subject || '',
        value: template.value?.toString() || '',
        type_id: template.type_id?.toString() || '',
        start_date: template.start_date || '',
        end_date: template.end_date || '',
        description: template.description || '',
        status: template.status || 'draft',
    });

    // Custom fields hook
    const customFields = useFormFields('getCustomFields', { ...data, module: 'ContractTemplate', sub_module: 'Contract Template', id: template.id }, setData, errors, 'edit', t);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        put(route('contract-templates.update', template.id), {
            onSuccess: () => {
                onSuccess();
            }
        });
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Edit Contract Template')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4 mt-3">
                <div>
                    <Label htmlFor="type_id" required>{t('Contract Type')}</Label>
                    <Select value={data.type_id?.toString() || ''} onValueChange={(value) => setData('type_id', value)}>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Contract Type')} />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            {contractTypes && typeof contractTypes === 'object' && Object.entries(contractTypes).map(([id, name]) => (
                                <SelectItem key={id} value={id.toString()}>
                                    {String(name)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.type_id} />
                    {auth?.user?.permissions?.includes('create-contract-types') && (
                        <p className="text-xs text-gray-500 dark:text-slate-400 mt-1">
                            {t('Create contract type here.')} <button type="button" onClick={(e) => { e.preventDefault(); router.get(route('contract-types.index')); }} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create contract type')}</button>
                        </p>
                    )}
                </div>
                <div>
                    <Label htmlFor="subject">{t('Subject')}</Label>
                    <Input
                        id="subject"
                        type="text"
                        value={data.subject}
                        onChange={(e) => setData('subject', e.target.value)}
                        placeholder={t('Enter Subject')}
                        required
                    />
                    <InputError message={errors.subject} />
                </div>

                <div className="grid grid-cols-2 gap-4">
                    <div>
                        <CurrencyInput
                            label={t('Value')}
                            value={data.value}
                            onChange={(value) => setData('value', value)}
                            error={errors.value}
                        />
                    </div>
                    <div>
                        <Label htmlFor="status" required>{t('Status')}</Label>
                        <Select value={data.status} onValueChange={(value) => setData('status', value)}>
                            <SelectTrigger>
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="draft">{t('Draft')}</SelectItem>
                                <SelectItem value="active">{t('Active')}</SelectItem>
                                <SelectItem value="archived">{t('Archived')}</SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError message={errors.status} />
                    </div>
                </div>

                <div className="grid grid-cols-2 gap-4">
                    <div>
                        <Label >{t('Start Date')}</Label>
                        <DatePicker
                            value={data.start_date}
                            onChange={(date) => setData('start_date', date)}
                            placeholder={t('Select Start Date')}
                        />
                        <InputError message={errors.start_date} />
                    </div>

                    <div>
                        <Label >{t('End Date')}</Label>
                        <DatePicker
                            value={data.end_date}
                            onChange={(date) => setData('end_date', date)}
                            placeholder={t('Select End Date')}
                            minDate={data.start_date ? new Date(data.start_date) : undefined}

                        />
                        <InputError message={errors.end_date} />
                    </div>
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
                        {processing ? t('Updating...') : t('Update')}
                    </Button>
                </div>
            </form>
        </DialogContent>
    );
}