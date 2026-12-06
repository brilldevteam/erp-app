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
import { CreateWarningProps, CreateWarningFormData } from './types';
import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';

export default function Create({ onSuccess }: CreateWarningProps) {
    const { users, allUsers, warningtypes, auth } = usePage<any>().props;
    const [previewFile, setPreviewFile] = useState<string | null>(null);
    const { t } = useTranslation();
    const { data, setData, post, processing, errors } = useForm<CreateWarningFormData>({
        subject: '',
        severity: 'Minor',
        warning_date: '',
        description: '',
        document_file: null,
        employee_id: '',
        warning_type_id: '',
    });

    // AI hooks for subject and description fields
    const subjectAI = useFormFields('aiField', data, setData, errors, 'create', 'subject', 'Subject', 'hrm', 'warning');
    const descriptionAI = useFormFields('aiField', data, setData, errors, 'create', 'description', 'Description', 'hrm', 'warning');



    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('hrm.warnings.store'), {
            forceFormData: true,
            onSuccess: () => {
                onSuccess();
            }
        });
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Create Warning')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <div>
                    <Label htmlFor="employee_id" required>{t('Employee')}</Label>
                    <Select value={data.employee_id?.toString() || ''} onValueChange={(value) => setData('employee_id', value)} required>  
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Employee')} />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            {users.map((item: any) => (
                                <SelectItem key={item.id} value={item.id.toString()}>
                                    {item.name}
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
                    <Label htmlFor="warning_type_id" required>{t('Warning Type')}</Label>
                    <Select 
                        value={data.warning_type_id?.toString() || ''} 
                        onValueChange={(value) => setData('warning_type_id', value)}
                    >
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Warning type')} />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            {warningtypes?.map((item: any) => (
                                <SelectItem key={item.id} value={item.id.toString()}>
                                    {item.warning_type_name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.warning_type_id} />
                    {auth?.user?.permissions?.includes('create-warning-types') && (
                        <p className="text-xs text-gray-500 dark:text-slate-400 mt-1">
                            {t('Create warning type here.')} <button type="button" onClick={() => router.get(route('hrm.warning-types.index'))} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create warning type')}</button>
                        </p>
                    )}
                </div>
                
                <div>
                    <div className="flex gap-2 items-end">
                        <div className="flex-1">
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
                        {subjectAI.map(field => <div key={field.id}>{field.component}</div>)}
                    </div>
                </div>
                
                <div className="grid grid-cols-2 gap-4">
                <div>
                    <Label htmlFor="severity" required>{t('Severity')}</Label>
                    <Select value={data.severity || 'Minor'} onValueChange={(value) => setData('severity', value)} required>
                        <SelectTrigger>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            <SelectItem value="Minor">{t('Minor')}</SelectItem>
                            <SelectItem value="Moderate">{t('Moderate')}</SelectItem>
                            <SelectItem value="Major">{t('Major')}</SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError message={errors.severity} />
                </div>
                
                <div>
                    <Label required>{t('Warning Date')}</Label>
                    <DatePicker
                        value={data.warning_date}
                        onChange={(date) => setData('warning_date', date)}
                        placeholder={t('Select Warning Date')}
                        required
                    />
                    <InputError message={errors.warning_date} />
                    </div>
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
                    <Label htmlFor="document_file">{t('Document')}</Label>
                    <Input
                        id="document_file"
                        type="file"
                        onChange={(e) => {
                            const file = e.target.files?.[0] || null;
                            setData('document_file', file);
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
                    {previewFile && data.document_file?.type?.startsWith('image/') && (
                        <div className="mt-2">
                            <img src={previewFile} alt="Preview" className="max-w-xs max-h-20 object-contain border rounded" />
                        </div>
                    )}
                    <InputError message={errors.document_file} />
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
