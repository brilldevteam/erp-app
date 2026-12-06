import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { getImagePath } from '@/utils/helpers';
import { EditCompanyPolicyProps, EditCompanyPolicyFormData } from './types';
import { usePage } from '@inertiajs/react';
import { useState } from 'react';

export default function EditCompanyPolicy({ companyPolicy, onSuccess }: EditCompanyPolicyProps) {
    const { branches } = usePage<any>().props;
    const { t } = useTranslation();
    const [previewFile, setPreviewFile] = useState<string | null>(null);
    const { data, setData, post, processing, errors } = useForm<EditCompanyPolicyFormData>({
        _method: 'PUT',
        branch_id: companyPolicy.branch_id?.toString() || '',
        title: companyPolicy.title || '',
        description: companyPolicy.description ?? '',
        attachment_file: null
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('hrm.company-policies.update', companyPolicy.id), {
            forceFormData: true,
            onSuccess: () => {
                onSuccess();
            }
        });
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Edit Company Policy')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <div>
                    <Label htmlFor="branch_id">{t('Branch')}</Label>
                    <Select value={data.branch_id?.toString() || ''} onValueChange={(value) => setData('branch_id', value)}>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Branch')} />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            {branches?.map((item: any) => (
                                <SelectItem key={item.id} value={item.id.toString()}>
                                    {item.branch_name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.branch_id} />
                </div>

                <div>
                    <Label htmlFor="title">{t('Title')}</Label>
                    <Input
                        id="title"
                        value={data.title}
                        onChange={(e) => setData('title', e.target.value)}
                        placeholder={t('Enter Title')}
                        required
                    />
                    <InputError message={errors.title} />
                </div>

                <div>
                    <Label htmlFor="description">{t('Description')}</Label>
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
                    <Label htmlFor="attachment_file">{t('Attachment')}</Label>
                    <Input
                        id="attachment_file"
                        type="file"
                        onChange={(e) => {
                            const file = e.target.files?.[0] || null;
                            setData('attachment_file', file);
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
                    {companyPolicy.attachment && !previewFile && (
                        <div className="mt-2">
                            <p className="text-xs text-gray-500 mb-1">{t('Current file')}:</p>
                            {companyPolicy.attachment.match(/\.(jpg|jpeg|png|gif)$/i) ? (
                                <img src={getImagePath(companyPolicy.attachment)} alt="Current attachment" className="max-w-xs max-h-20 object-contain border rounded" />
                            ) : (
                                <a href={getImagePath(companyPolicy.attachment)} target="_blank" rel="noopener noreferrer" className="text-blue-600 hover:text-blue-800 text-sm">
                                    {t('View Current File')}
                                </a>
                            )}
                        </div>
                    )}
                    {previewFile && (
                        <div className="mt-2">
                            <p className="text-xs text-gray-500 mb-1">{t('New file preview')}:</p>
                            {data.attachment_file?.type?.startsWith('image/') ? (
                                <img src={previewFile} alt="Preview" className="max-w-xs max-h-32 object-contain border rounded" />
                            ) : (
                                <a href={previewFile} target="_blank" rel="noopener noreferrer" className="text-blue-600 hover:text-blue-800 text-sm">
                                    {t('Preview File')}: {data.attachment_file?.name}
                                </a>
                            )}
                        </div>
                    )}
                    <InputError message={errors.attachment_file} />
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
