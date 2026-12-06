import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DatePicker } from '@/components/ui/date-picker';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useFormFields } from '@/hooks/useFormFields';
import { EditPromotionProps, EditPromotionFormData } from './types';
import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import axios from 'axios';

export default function EditPromotion({ promotion, onSuccess }: EditPromotionProps) {
    const { employees, branches, departments, designations } = usePage<any>().props;
    const [filteredDepartments, setFilteredDepartments] = useState([]);
    const [filteredDesignations, setFilteredDesignations] = useState([]);
    const [previewFile, setPreviewFile] = useState<string | null>(null);

    const { t } = useTranslation();
    const [employeeBranch, setEmployeeBranch] = useState('');
    const [employeeDepartment, setEmployeeDepartment] = useState('');
    const [employeeDesignation, setEmployeeDesignation] = useState('');

    const { data, setData, post, processing, errors } = useForm<EditPromotionFormData>({
        employee_id: promotion.employee_id?.toString() ?? '',
        current_branch_id: promotion.current_branch_id?.toString() ?? '',
        current_department_id: promotion.current_department_id?.toString() ?? '',
        current_designation_id: promotion.current_designation_id?.toString() ?? '',
        effective_date: promotion.effective_date ?? '',
        reason: promotion.reason ?? '',
        document_file: null,
    });

    // AI hooks for reason field
    const reasonAI = useFormFields('aiField', data, setData, errors, 'edit', 'reason', 'Reason', 'hrm', 'promotion');

    // Initialize employee current position on component mount
    useEffect(() => {
        if (promotion.employee_id) {
            axios.get(route('hrm.employees.get-employee-details', { id: promotion.employee_id }))
                .then(response => {
                    const employee = response.data;
                    setEmployeeBranch(employee.branch_id?.toString() || '');
                    setEmployeeDepartment(employee.department_id?.toString() || '');
                    setEmployeeDesignation(employee.designation_id?.toString() || '');
                })
                .catch(error => {
                    console.error('Error fetching employee details:', error);
                });
        }
    }, [promotion.employee_id]);

    // Fetch employee details when employee_id changes in the form
    useEffect(() => {
        if (data.employee_id && data.employee_id !== promotion.employee_id?.toString()) {
            axios.get(route('hrm.employees.get-employee-details', { id: data.employee_id }))
                .then(response => {
                    const employee = response.data;
                    setEmployeeBranch(employee.branch_id?.toString() || '');
                    setEmployeeDepartment(employee.department_id?.toString() || '');
                    setEmployeeDesignation(employee.designation_id?.toString() || '');
                })
                .catch(error => {
                    console.error('Error fetching employee details:', error);
                });
        }
    }, [data.employee_id, promotion.employee_id]);

    useEffect(() => {
        if (data.current_branch_id) {
            const branchDepartments = departments.filter(dept => dept.branch_id.toString() === data.current_branch_id);
            setFilteredDepartments(branchDepartments);
            if (data.current_department_id && !branchDepartments.find(dept => dept.id.toString() === data.current_department_id)) {
                setData('current_department_id', '');
                setData('current_designation_id', '');
            }
        } else {
            setFilteredDepartments([]);
        }
    }, [data.current_branch_id, departments]);

    useEffect(() => {
        if (data.current_department_id) {
            const departmentDesignations = designations.filter(desig => desig.department_id.toString() === data.current_department_id);
            setFilteredDesignations(departmentDesignations);
            if (data.current_designation_id && !departmentDesignations.find(desig => desig.id.toString() === data.current_designation_id)) {
                setData('current_designation_id', '');
            }
        } else {
            setFilteredDesignations([]);
        }
    }, [data.current_department_id, designations]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        data._method = 'PUT';
        post(route('hrm.promotions.update', promotion.id), {
            forceFormData: true,
            onSuccess: () => {
                onSuccess();
            }
        });
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Edit Promotion')}</DialogTitle>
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
                </div>
                <div className="space-y-2 p-4 bg-blue-50 dark:bg-blue-900/20 rounded-lg border border-blue-200 dark:border-blue-800">
                    <div className="flex justify-between">
                        <span className="text-sm font-medium text-gray-600 dark:text-gray-400">{t('Current Branch')}</span>
                        <span className="font-semibold text-gray-800 dark:text-gray-100">{branches?.find(b => b.id.toString() === employeeBranch)?.branch_name || '-'}</span>
                    </div>
                    <div className="flex justify-between">
                        <span className="text-sm font-medium text-gray-600 dark:text-gray-400">{t('Current Department')}</span>
                        <span className="font-semibold text-gray-800 dark:text-gray-100">{departments?.find(d => d.id.toString() === employeeDepartment)?.department_name || '-'}</span>
                    </div>
                    <div className="flex justify-between">
                        <span className="text-sm font-medium text-gray-600 dark:text-gray-400">{t('Current Designation')}</span>
                        <span className="font-semibold text-gray-800 dark:text-gray-100">{designations?.find(d => d.id.toString() === employeeDesignation)?.designation_name || '-'}</span>
                    </div>
                </div>
                
                <div>
                    <Label htmlFor="current_branch_id" required>{t('To Branch')}</Label>
                    <Select value={data.current_branch_id} onValueChange={(value) => setData('current_branch_id', value)} required>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Branch')} />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            {branches?.map((branch: any) => (
                                <SelectItem key={branch.id} value={branch.id.toString()}>
                                    {branch.branch_name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.current_branch_id} />
                </div>
                
                <div>
                    <Label htmlFor="current_department_id" required>{t('To Department')}</Label>
                    <Select value={data.current_department_id} onValueChange={(value) => setData('current_department_id', value)} disabled={!data.current_branch_id} required>
                        <SelectTrigger>
                            <SelectValue placeholder={data.current_branch_id ? t('Select Department') : t('Select Branch first')} />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            {filteredDepartments?.map((department: any) => (
                                <SelectItem key={department.id} value={department.id.toString()}>
                                    {department.department_name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.current_department_id} />
                </div>
                
                <div>
                    <Label htmlFor="current_designation_id" required>{t('To Designation')}</Label>
                    <Select value={data.current_designation_id} onValueChange={(value) => setData('current_designation_id', value)} disabled={!data.current_department_id} required>
                        <SelectTrigger>
                            <SelectValue placeholder={data.current_department_id ? t('Select Designation') : t('Select Department first')} />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            {filteredDesignations?.map((designation: any) => (
                                <SelectItem key={designation.id} value={designation.id.toString()}>
                                    {designation.designation_name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.current_designation_id} />
                </div>
                
                <div>
                    <Label htmlFor="effective_date" required>{t('Effective Date')}</Label>
                    <DatePicker
                        value={data.effective_date}
                        onChange={(date) => setData('effective_date', date)}
                        placeholder={t('Select Effective Date')}
                        required
                    />
                    <InputError message={errors.effective_date} />
                </div>
                
                <div>
                    <div className="flex items-center justify-between mb-2">
                        <Label htmlFor="reason">{t('Reason')}</Label>
                        <div className="flex gap-2">
                            {reasonAI.map(field => <div key={field.id}>{field.component}</div>)}
                        </div>
                    </div>
                    <Textarea
                        id="reason"
                        value={data.reason}
                        onChange={(e) => setData('reason', e.target.value)}
                        placeholder={t('Enter Reason')}
                        rows={3}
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
                            <img src={previewFile} alt="Preview" className="max-w-xs max-h-20 object-contain border border-gray-200 dark:border-gray-700 rounded" />
                        </div>
                    )}
                    {promotion.document && !data.document_file && (
                        <div className="mt-2 text-sm text-gray-600 dark:text-gray-400">
                            {t('Current document')}: {promotion.document}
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
