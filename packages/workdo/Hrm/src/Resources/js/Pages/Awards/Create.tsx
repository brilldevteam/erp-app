import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DatePicker } from '@/components/ui/date-picker';
import { Textarea } from '@/components/ui/textarea';
import { useFormFields } from '@/hooks/useFormFields';
import { CreateAwardProps, CreateAwardFormData } from './types';
import { usePage } from '@inertiajs/react';
import { router } from '@inertiajs/react';
import { useState } from 'react';

export default function Create({ onSuccess }: CreateAwardProps) {
    const { employees, awardTypes, auth } = usePage<any>().props;

    const { t } = useTranslation();
    const [previewFile, setPreviewFile] = useState<string | null>(null);
    const { data, setData, post, processing, errors } = useForm<CreateAwardFormData>({
        employee_id: '',
        award_type_id: '',
        award_date: '',
        description: '',
        certificate_file: null,
    });

    // AI hooks for description field
    const descriptionAI = useFormFields('aiField', data, setData, errors, 'create', 'description', 'Description', 'hrm', 'award');

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('hrm.awards.store'), {
            forceFormData: true,
            onSuccess: () => {
                onSuccess();
            }
        });
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Create Award')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <div>
                    <Label htmlFor="employee_id" required>{t('Employee')}</Label>
                    <Select value={data.employee_id} onValueChange={(value) => setData('employee_id', value)} required>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Employee')} />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            {employees?.map((employee: any) => (
                                <SelectItem key={employee.id} value={employee.id.toString()}>
                                    {employee.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.employee_id} />
                    {auth?.user?.permissions?.includes('create-employees') && (
                        <p className="text-xs text-gray-500 dark:text-slate-400 mt-1">
                            {t('Create employee here.')} <button type="button" onClick={() => router.get(route('hrm.employees.index'))} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create employee')}</button>
                        </p>
                    )}
                </div>
                
                <div>
                    <Label htmlFor="award_type_id" required>{t('Award Type')}</Label>
                    <Select value={data.award_type_id} onValueChange={(value) => setData('award_type_id', value)} required>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Award Type')} />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            {awardTypes?.map((type: any) => (
                                <SelectItem key={type.id} value={type.id.toString()}>
                                    {type.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.award_type_id} />
                    {auth?.user?.permissions?.includes('create-award-types') && (
                        <p className="text-xs text-gray-500 dark:text-slate-400 mt-1">
                            {t('Create award type here.')} <button type="button" onClick={() => router.get(route('hrm.award-types.index'))} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create award type')}</button>
                        </p>
                    )}
                </div>
                
                <div>
                    <Label htmlFor="award_date" required>{t('Award Date')}</Label>
                    <DatePicker
                        value={data.award_date}
                        onChange={(date) => setData('award_date', date)}
                        placeholder={t('Select Award Date')}
                    />
                    <InputError message={errors.award_date} />
                </div>
                
                <div>
                    <div className="flex items-center justify-between mb-2">
                        <Label htmlFor="description">{t('Description')}</Label>
                        <div className="flex gap-2">
                            {descriptionAI.map(field => <div key={field.id}>{field.component}</div>)}
                        </div>
                    </div>
                    <Textarea
                        id="description"
                        value={data.description}
                        onChange={(e) => setData('description', e.target.value)}
                        placeholder={t('Enter Description')}
                        rows={3}
                    />
                    <InputError message={errors.description} />
                </div>
                
                <div>
                    <Label htmlFor="certificate_file">{t('Certificate')}</Label>
                    <Input
                        id="certificate_file"
                        type="file"
                        onChange={(e) => {
                            const file = e.target.files?.[0] || null;
                            setData('certificate_file', file);
                            if (file) {
                                const reader = new FileReader();
                                reader.onload = (e) => setPreviewFile(e.target?.result as string);
                                reader.readAsDataURL(file);
                            } else {
                                setPreviewFile(null);
                            }
                        }}
                        accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                    />
                    {previewFile && data.certificate_file?.type?.startsWith('image/') && (
                        <div className="mt-2">
                            <img src={previewFile} alt="Preview" className="max-w-xs max-h-20 object-contain border rounded" />
                        </div>
                    )}
                    <InputError message={errors.certificate_file} />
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
