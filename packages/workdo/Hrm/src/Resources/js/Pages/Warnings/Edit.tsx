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
import { getImagePath } from '@/utils/helpers';
import { useFormFields } from '@/hooks/useFormFields';
import { EditWarningProps, EditWarningFormData } from './types';
import { usePage } from '@inertiajs/react';
import { useState } from 'react';

export default function EditWarning({ warning, onSuccess }: EditWarningProps) {
    const { users, allUsers, warningtypes } = usePage<any>().props;
    const [previewFile, setPreviewFile] = useState<string | null>(null);
    const { t } = useTranslation();
    const { data, setData, post, processing, errors } = useForm<EditWarningFormData>({
        _method: 'PUT',
        subject: warning.subject ?? '',
        severity: warning.severity ?? 'Minor',
        warning_date: warning.warning_date || '',
        description: warning.description ?? '',
        document_file: null,
        employee_id: warning.employee_id?.toString() || '',
        warning_type_id: warning.warning_type_id?.toString() || '',
    });

    // AI hooks for subject and description fields
    const subjectAI = useFormFields('aiField', data, setData, errors, 'edit', 'subject', 'Subject', 'hrm', 'warning');
    const descriptionAI = useFormFields('aiField', data, setData, errors, 'edit', 'description', 'Description', 'hrm', 'warning');



    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('hrm.warnings.update', warning.id), {
            forceFormData: true,
            onSuccess: () => {
                onSuccess();
            }
        });
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Edit Warning')}</DialogTitle>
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
                    {warning.document && !previewFile && (
                        <div className="mt-2">
                            <p className="text-xs text-gray-500 mb-1">{t('Current file')}:</p>
                            {warning.document.match(/\.(jpg|jpeg|png|gif)$/i) ? (
                                <img src={getImagePath(warning.document)} alt="Current document" className="max-w-xs max-h-20 object-contain border rounded" />
                            ) : (
                                <a href={getImagePath(warning.document)} target="_blank" rel="noopener noreferrer" className="text-blue-600 hover:text-blue-800 text-sm">
                                    {t('View Current File')}
                                </a>
                            )}
                        </div>
                    )}
                    {previewFile && (
                        <div className="mt-2">
                            <p className="text-xs text-gray-500 mb-1">{t('New file preview')}:</p>
                            {data.document_file?.type?.startsWith('image/') ? (
                                <img src={previewFile} alt="Preview" className="max-w-xs max-h-32 object-contain border rounded" />
                            ) : (
                                <a href={previewFile} target="_blank" rel="noopener noreferrer" className="text-blue-600 hover:text-blue-800 text-sm">
                                    {t('Preview File')}: {data.document_file?.name}
                                </a>
                            )}
                        </div>
                    )}
                    <InputError message={errors.document_file} />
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
