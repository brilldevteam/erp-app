import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm, router } from "@inertiajs/react";
import React from 'react';
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DatePicker } from '@/components/ui/date-picker';
import { Textarea } from '@/components/ui/textarea';
import { getImagePath } from '@/utils/helpers';
import { useFormFields } from '@/hooks/useFormFields';
import { EditComplaintProps, EditComplaintFormData } from './types';
import { usePage } from '@inertiajs/react';

export default function EditComplaint({ complaint, onSuccess }: EditComplaintProps) {
    const { employees, allEmployees, complaintTypes } = usePage<any>().props;
    const { t } = useTranslation();
    const [previewFile, setPreviewFile] = React.useState<string | null>(null);
    const { data, setData, post, processing, errors } = useForm<EditComplaintFormData>({
        _method: 'PUT',
        employee_id: complaint.employee_id ? complaint.employee_id.toString() : '',
        against_employee_id: complaint.against_employee_id ? complaint.against_employee_id.toString() : '',
        complaint_type_id: complaint.complaint_type_id?.toString() || '',
        subject: complaint.subject || '',
        description: complaint.description || '',
        complaint_date: complaint.complaint_date || '',
        document: null,
    });

    // AI hooks for subject and description fields
    const subjectAI = useFormFields('aiField', data, setData, errors, 'edit', 'subject', 'Subject', 'hrm', 'complaint');
    const descriptionAI = useFormFields('aiField', data, setData, errors, 'edit', 'description', 'Description', 'hrm', 'complaint');

    const filteredAgainstEmployees = allEmployees?.filter((emp: any) => 
        emp.id.toString() !== data.employee_id
    ) || [];

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('hrm.complaints.update', complaint.id), {
            forceFormData: true,
            onSuccess: () => {
                onSuccess();
            }
        });
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Edit Complaint')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <div>
                    <Label htmlFor="employee_id" required>{t('Employee')}</Label>
                    <Select value={data.employee_id} onValueChange={(value) => setData('employee_id', value) } required>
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
                    {complaint.document && !previewFile && (
                        <div className="mt-2">
                            <p className="text-xs text-gray-500 mb-1">{t('Current file')}:</p>
                            {complaint.document.match(/\.(jpg|jpeg|png|gif)$/i) ? (
                                <img src={getImagePath(complaint.document)} alt="Current document" className="max-w-xs max-h-20 object-contain border rounded" />
                            ) : (
                                <a href={getImagePath(complaint.document)} target="_blank" rel="noopener noreferrer" className="text-blue-600 hover:text-blue-800 text-sm">
                                    {t('View Current File')}
                                </a>
                            )}
                        </div>
                    )}
                    {previewFile && (
                        <div className="mt-2">
                            <p className="text-xs text-gray-500 mb-1">{t('New file preview')}:</p>
                            {data.document?.type?.startsWith('image/') ? (
                                <img src={previewFile} alt="Preview" className="max-w-xs max-h-32 object-contain border rounded" />
                            ) : (
                                <a href={previewFile} target="_blank" rel="noopener noreferrer" className="text-blue-600 hover:text-blue-800 text-sm">
                                    {t('Preview File')}: {data.document?.name}
                                </a>
                            )}
                        </div>
                    )}
                    <InputError message={errors.document} />
                </div>
                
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