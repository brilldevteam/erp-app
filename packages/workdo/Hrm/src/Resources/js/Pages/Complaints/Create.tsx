import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm } from "@inertiajs/react";
import React from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DatePicker } from '@/components/ui/date-picker';
import { Textarea } from '@/components/ui/textarea';

import { useFormFields } from '@/hooks/useFormFields';
import { CreateComplaintProps, CreateComplaintFormData } from './types';
import { usePage } from '@inertiajs/react';
import { router } from '@inertiajs/react';

export default function Create({ onSuccess }: CreateComplaintProps) {
    const { employees, allEmployees, complaintTypes, auth } = usePage<any>().props;
    const { t } = useTranslation();
    const [previewFile, setPreviewFile] = React.useState<string | null>(null);
    const { data, setData, post, processing, errors } = useForm<CreateComplaintFormData>({
        employee_id: '',
        against_employee_id: '',
        complaint_type_id: '',
        subject: '',
        description: '',
        complaint_date: '',
        document: null,
    });

    // AI hooks for subject and description fields
    const subjectAI = useFormFields('aiField', data, setData, errors, 'create', 'subject', 'Subject', 'hrm', 'complaint');
    const descriptionAI = useFormFields('aiField', data, setData, errors, 'create', 'description', 'Description', 'hrm', 'complaint');

    const filteredAgainstEmployees = allEmployees?.filter((emp: any) => 
        emp.id.toString() !== data.employee_id
    ) || [];

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('hrm.complaints.store'), {
            forceFormData: true,
            onSuccess: () => {
                onSuccess();
            }
        });
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Create Complaint')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <div>
                    <Label htmlFor="employee_id" required>{t('Employee')}</Label>
                    <Select value={data.employee_id} onValueChange={(value) => setData('employee_id', value)}>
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
                    <Label htmlFor="against_employee_id">{t('Against Employee')}</Label>
                    <Select value={data.against_employee_id} onValueChange={(value) => setData('against_employee_id', value)}>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Against Employee')} />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            {filteredAgainstEmployees.map((employee: any) => (
                                <SelectItem key={employee.id} value={employee.id.toString()}>
                                    {employee.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.against_employee_id} />
                </div>
                
                <div>
                    <Label htmlFor="complaint_type_id" required>{t('Complaint Type')}</Label>
                    <Select value={data.complaint_type_id} onValueChange={(value) => setData('complaint_type_id', value)}> 
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Complaint Type')} />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            {complaintTypes?.map((type: any) => (
                                <SelectItem key={type.id} value={type.id.toString()}>
                                    {type.complaint_type}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.complaint_type_id} />
                    {auth?.user?.permissions?.includes('create-complaint-types') && (
                        <p className="text-xs text-gray-500 dark:text-slate-400 mt-1">
                            {t('Create complaint type here.')} <button type="button" onClick={() => router.get(route('hrm.complaint-types.index'))} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create complaint type')}</button>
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
                        required
                    />
                    <InputError message={errors.description} />
                </div>
                
                <div>
                    <Label required>{t('Complaint Date')}</Label>
                    <DatePicker
                        value={data.complaint_date}
                        onChange={(date) => setData('complaint_date', date)}
                        placeholder={t('Select Complaint Date')}
                        minDate={new Date()}
                    />
                    <InputError message={errors.complaint_date} />
                </div>
                
                <div>
                    <Label htmlFor="document">{t('Document')}</Label>
                    <Input
                        id="document"
                        type="file"
                        onChange={(e) => {
                            const file = e.target.files?.[0] || null;
                            setData('document', file);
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
                    {previewFile && data.document?.type?.startsWith('image/') && (
                        <div className="mt-2">
                            <img src={previewFile} alt="Preview" className="max-w-xs max-h-20 object-contain border rounded" />
                        </div>
                    )}
                    <InputError message={errors.document} />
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