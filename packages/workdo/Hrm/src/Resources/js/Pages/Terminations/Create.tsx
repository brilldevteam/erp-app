import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useFormFields } from '@/hooks/useFormFields';
import { CreateTerminationProps, CreateTerminationFormData } from './types';
import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import axios from 'axios';
import { router } from '@inertiajs/react';

export default function Create({ onSuccess }: CreateTerminationProps) {
    const { users, terminationtypes, auth } = usePage<any>().props;
    const [filteredTerminationTypes, setFilteredTerminationTypes] = useState(terminationtypes || []);
    const [previewFile, setPreviewFile] = useState<string | null>(null);
    const { t } = useTranslation();
    const { data, setData, post, processing, errors } = useForm<CreateTerminationFormData>({
        notice_date: '',
        termination_date: '',
        reason: '',
        description: '',
        document_file: null,
        employee_id: '',
        termination_type_id: '',
    });

    // AI hooks for reason and description fields
    const reasonAI = useFormFields('aiField', data, setData, errors, 'create', 'reason', 'Reason', 'hrm', 'termination');
    const descriptionAI = useFormFields('aiField', data, setData, errors, 'create', 'description', 'Description', 'hrm', 'termination');



    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('hrm.terminations.store'), {
            forceFormData: true,
            onSuccess: () => {
                onSuccess();
            }
        });
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Create Termination')}</DialogTitle>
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
                    <p className="text-xs text-amber-600 mt-1">{t('Employee cannot be changed after approval')}</p>
                </div>
                
                <div>
                    <Label htmlFor="termination_type_id" required>{t('Termination Type')}</Label>
                    <Select value={data.termination_type_id?.toString() || ''} onValueChange={(value) => setData('termination_type_id', value)} required>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Termination Type')} />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            {terminationtypes?.map((item: any) => (
                                <SelectItem key={item.id} value={item.id.toString()}>
                                    {item.termination_type}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.termination_type_id} />
                    {auth?.user?.permissions?.includes('create-termination-types') && (
                        <p className="text-xs text-gray-500 dark:text-slate-400 mt-1">
                            {t('Create termination type here.')} <button type="button" onClick={() => router.get(route('hrm.termination-types.index'))} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create termination type')}</button>
                        </p>
                    )}
                </div>
                
                <div>
                    <Label required>{t('Notice Date')}</Label>
                    <DatePicker
                        value={data.notice_date}
                        onChange={(date) => setData('notice_date', date)}
                        placeholder={t('Select Notice Date')}
                    />
                    <InputError message={errors.notice_date} />
                </div>
                
                <div>
                    <Label required>{t('Termination Date')}</Label>
                    <DatePicker
                        value={data.termination_date}
                        onChange={(date) => setData('termination_date', date)}
                        placeholder={t('Select Termination Date')}
                        minDate={new Date()}
                    />
                    <InputError message={errors.termination_date} />
                </div>
                
                <div>
                    <div className="flex gap-2 items-end">
                        <div className="flex-1">
                            <Label htmlFor="reason">{t('Reason')}</Label>
                            <Input
                                id="reason"
                                type="text"
                                value={data.reason}
                                onChange={(e) => setData('reason', e.target.value)}
                                placeholder={t('Enter Reason')}
                                required
                            />
                            <InputError message={errors.reason} />
                        </div>
                        {reasonAI.map(field => <div key={field.id}>{field.component}</div>)}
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
