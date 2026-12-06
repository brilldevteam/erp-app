import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { EditEmployeeTransferProps, EditEmployeeTransferFormData } from './types';
import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import axios from 'axios';

export default function EditEmployeeTransfer({ employeetransfer, onSuccess }: EditEmployeeTransferProps) {
    const { employees, branches, departments, designations } = usePage<any>().props;
    const [filteredToDepartments, setFilteredToDepartments] = useState<any[]>([]);
    const [filteredToDesignations, setFilteredToDesignations] = useState<any[]>([]);
    const [previewFile, setPreviewFile] = useState<string | null>(null);
    const [filteredBranches, setFilteredBranches] = useState<any[]>(branches || []);
    const { t } = useTranslation();
    const { data, setData, put, processing, errors } = useForm<EditEmployeeTransferFormData>({
        employee_id: employeetransfer.employee_id?.toString() || '',
        to_branch_id: employeetransfer.to_branch_id?.toString() || '',
        to_department_id: employeetransfer.to_department_id?.toString() || '',
        to_designation_id: employeetransfer.to_designation_id?.toString() || '',
        effective_date: employeetransfer.effective_date || '',
        reason: employeetransfer.reason ?? '',
        document_file: null,
    });

    // Filter branches to exclude employee's current branch
    useEffect(() => {
        if (employeetransfer.employee_id) {
            const selectedEmployee = employees?.find((emp: any) => emp.id.toString() === employeetransfer.employee_id.toString() || emp.id === employeetransfer.employee_id);
            if (selectedEmployee && selectedEmployee.branch_id) {
                const availableBranches = branches?.filter((branch: any) => branch.id.toString() !== selectedEmployee.branch_id.toString()) || [];
                setFilteredBranches(availableBranches);
            } else {
                setFilteredBranches(branches || []);
            }
        } else {
            setFilteredBranches(branches || []);
        }
    }, [employeetransfer.employee_id, employees, branches]);

    // Handle dependent dropdowns for To Branch
    useEffect(() => {
        if (data.to_branch_id) {
            const branchDepartments = departments?.filter((dept: any) => dept.branch_id.toString() === data.to_branch_id) || [];
            setFilteredToDepartments(branchDepartments);
            if (data.to_department_id) {
                const departmentExists = branchDepartments.find((dept: any) => dept.id.toString() === data.to_department_id);
                if (!departmentExists) {
                    setData('to_department_id', '');
                    setData('to_designation_id', '');
                }
            }
        } else {
            setFilteredToDepartments([]);
            setData('to_department_id', '');
            setData('to_designation_id', '');
        }
    }, [data.to_branch_id]);

    useEffect(() => {
        if (data.to_department_id) {
            const departmentDesignations = designations?.filter((desig: any) => desig.department_id.toString() === data.to_department_id) || [];
            setFilteredToDesignations(departmentDesignations);
            if (data.to_designation_id) {
                const designationExists = departmentDesignations.find((desig: any) => desig.id.toString() === data.to_designation_id);
                if (!designationExists) {
                    setData('to_designation_id', '');
                }
            }
        } else {
            setFilteredToDesignations([]);
            setData('to_designation_id', '');
        }
    }, [data.to_department_id]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        put(route('hrm.employee-transfers.update', employeetransfer.id), {
            onSuccess: () => {
                onSuccess();
            }
        });
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Edit Employee Transfer')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <div>
                    <Label htmlFor="employee_id" required>{t('Employee')}</Label>
                    <Select value={data.employee_id?.toString() || ''} onValueChange={(value) => setData('employee_id', value)} disabled>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Employee')} />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            {employees?.map((item: any) => (
                                <SelectItem key={item.id} value={item.id.toString()}>
                                    {item.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.employee_id} />
                </div>
                
                <div>
                    <Label htmlFor="to_branch_id" required>{t('To Branch')} </Label>
                    <Select value={data.to_branch_id?.toString() || ''} onValueChange={(value) => setData('to_branch_id', value)}>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select To Branch')} />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            {filteredBranches?.map((item: any) => (
                                <SelectItem key={item.id} value={item.id.toString()}>
                                    {item.branch_name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.to_branch_id} />
                </div>
                
                <div>
                    <Label htmlFor="to_department_id" required>{t('To Department')} </Label>
                    <Select 
                        value={data.to_department_id?.toString() || ''} 
                        onValueChange={(value) => setData('to_department_id', value)}
                        disabled={!data.to_branch_id}
                    >
                        <SelectTrigger>
                            <SelectValue placeholder={data.to_branch_id ? t('Select To Department') : t('Select To Branch first')} />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            {filteredToDepartments?.map((item: any) => (
                                <SelectItem key={item.id} value={item.id.toString()}>
                                    {item.department_name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.to_department_id} />
                </div>
                
                <div>
                    <Label htmlFor="to_designation_id" required>{t('To Designation')}</Label>
                    <Select 
                        value={data.to_designation_id?.toString() || ''} 
                        onValueChange={(value) => setData('to_designation_id', value)}
                        disabled={!data.to_department_id}
                    >
                        <SelectTrigger>
                            <SelectValue placeholder={data.to_department_id ? t('Select To Designation') : t('Select To Department first')} />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            {filteredToDesignations?.map((item: any) => (
                                <SelectItem key={item.id} value={item.id.toString()}>
                                    {item.designation_name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.to_designation_id} />
                </div>
                
                <div>
                    <Label required>{t('Effective Date')}</Label>
                    <DatePicker
                        value={data.effective_date}
                        onChange={(date) => setData('effective_date', date)}
                        placeholder={t('Select Effective Date')}
                        minDate={new Date()}
                    />
                    <InputError message={errors.effective_date} />
                </div>
                
                <div>
                    <Label htmlFor="reason">{t('Reason')}</Label>
                    <Textarea
                        id="reason"
                        value={data.reason}
                        onChange={(e) => setData('reason', e.target.value)}
                        placeholder={t('Enter Reason')}
                        rows={3}
                        required
                    />
                    <InputError message={errors.reason} />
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
                    {employeetransfer.document && !data.document_file && (
                        <div className="mt-2 text-sm text-gray-600">
                            {t('Current document')}: {employeetransfer.document}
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