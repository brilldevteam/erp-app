import { Head, useForm, usePage, router, Link } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from "@/layouts/authenticated-layout";
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Input } from '@/components/ui/input';
import { DatePicker } from '@/components/ui/date-picker';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { PhoneInputComponent } from '@/components/ui/phone-input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Card, CardContent } from "@/components/ui/card";
import { Tabs, TabsContent, TabsList, TabsTrigger } from "@/components/ui/tabs";
import { CreateEmployeeFormData } from './types';
import { useEffect, useState } from 'react';
import { useFormFields } from '@/hooks/useFormFields';
import { Repeater } from "@/components/ui/repeater";
import { NewUserFields, RoleField, UserModeRadio, newUserFieldKeys, newUserFormDefaults } from '@/components/new-user-fields';
import { User, Briefcase, MapPin, Heart, Banknote, Clock, FileText, ArrowLeft } from 'lucide-react';

export default function Create() {
    const { users, roles = [], branches, departments, designations, shifts, documentTypes, generatedEmployeeId, auth } = usePage<any>().props;
    const [activeTab, setActiveTab] = useState('basic');
    const [filteredBranches, setFilteredBranches] = useState(branches || []);
    const [filteredDepartments, setFilteredDepartments] = useState(departments || []);
    const [filteredDesignations, setFilteredDesignations] = useState(designations || []);
    const { t } = useTranslation();

    useFlashMessages();

    const canCreateUser = auth?.user?.permissions?.includes('create-users');
    const { data, setData, post, processing, errors } = useForm<CreateEmployeeFormData>({
        employee_id: generatedEmployeeId,
        date_of_birth: '',
        gender: 'Male',
        shift_id: '',
        date_of_joining: '',
        employment_type: 'Full Time',
        address_line_1: '',
        address_line_2: '',
        city: '',
        state: '',
        country: '',
        postal_code: '',
        emergency_contact_name: '',
        emergency_contact_relationship: '',
        emergency_contact_number: '',
        bank_name: '',
        account_holder_name: '',
        account_number: '',
        bank_identifier_code: '',
        bank_branch: '',
        tax_payer_id: '',
        basic_salary: '',
        hours_per_day: '',
        days_per_week: '',
        rate_per_hour: '',
        user_id: '',
        branch_id: '',
        department_id: '',
        designation_id: '',
        documents: [{ document_type_id: '', file: '' }],
        ...newUserFormDefaults,
        role_id: '',
        // "New" is the default, without user create permission only "Existing" is possible
        user_mode: canCreateUser ? 'new' : 'existing',
    });


    // Branch needs a user first: the selected user, or in "New" mode the user being created
    const hasUser = data.user_mode === 'new' || !!data.user_id;

    useEffect(() => {
        setFilteredBranches(branches || []);
        if (!hasUser) {
            setData('branch_id', '');
        }
    }, [hasUser]);

    useEffect(() => {
        if (data.branch_id) {
            const branchDepartments = departments.filter(dept => dept.branch_id.toString() === data.branch_id);
            setFilteredDepartments(branchDepartments);
            if (data.department_id && !branchDepartments.find(dept => dept.id.toString() === data.department_id)) {
                setData('department_id', '');
                setData('designation_id', '');
            }
        } else {
            setFilteredDepartments([]);
            setData('department_id', '');
            setData('designation_id', '');
        }
    }, [data.branch_id]);

    useEffect(() => {
        if (data.department_id) {
            const departmentDesignations = designations.filter(desig => desig.department_id.toString() === data.department_id);
            setFilteredDesignations(departmentDesignations);
            if (data.designation_id && !departmentDesignations.find(desig => desig.id.toString() === data.designation_id)) {
                setData('designation_id', '');
            }
        } else {
            setFilteredDesignations([]);
            setData('designation_id', '');
        }
    }, [data.department_id]);

    const validateBasicTab = () => {
        return data.employee_id.trim() !== '' &&
            data.date_of_birth !== '' &&
            data.gender !== '' &&
            (data.user_mode === 'new'
                ? data.name?.trim() !== '' && data.email?.trim() !== '' && data.password !== '' && data.password_confirmation !== '' && data.role_id !== ''
                : data.user_id !== '') &&
            data.employment_type !== '' &&
            data.shift_id !== '' &&
            data.branch_id !== '' &&
            data.department_id !== '' &&
            data.designation_id !== '';
    };

    const validateContactTab = () => {
        return data.address_line_1.trim() !== '' &&
            data.city.trim() !== '' &&
            data.state.trim() !== '' &&
            data.country.trim() !== '' &&
            data.postal_code.trim() !== '' &&
            data.emergency_contact_name.trim() !== '' &&
            data.emergency_contact_relationship.trim() !== '' &&
            data.emergency_contact_number.trim() !== '' &&
            data.bank_name.trim() !== '' &&
            data.account_holder_name.trim() !== '' &&
            data.account_number.trim() !== '' &&
            data.bank_identifier_code.trim() !== '' &&
            data.bank_branch.trim() !== '';
    };

    const biometricFields = useFormFields('biometricEmployeeIdFields', data, setData, errors, 'create');
    const customFields = useFormFields('getCustomFields', { ...data, module: 'Hrm', sub_module: 'Employee' }, setData, errors, 'create', t);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        const formData = new FormData();

        Object.keys(data).forEach(key => {
            // New user fields are only sent for the "New Employee" option
            if (key !== 'documents' && (data.user_mode === 'new' || !newUserFieldKeys.includes(key))) {
                formData.append(key, data[key]);
            }
        });

        data.documents.forEach((document, index) => {
            if (document.document_type_id) {
                formData.append(`documents[${index}][document_type_id]`, document.document_type_id);
            }
            if (document.file) {
                formData.append(`documents[${index}][file]`, document.file);
            }
        });

        post(route('hrm.employees.store'), {
            data: formData,
            forceFormData: true,
        });
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Hrm'), url: route('hrm.index') },
                { label: t('Employees'), url: route('hrm.employees.index') },
                { label: t('Create') }
            ]}
            pageTitle={t('Create Employee')}
            pageActions={
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => router.visit(route('hrm.employees.index'))}
                >
                    <ArrowLeft className="h-4 w-4" />
                    {t('Back')}
                </Button>
            }
        >
            <Head title={t('Create Employee')} />

            <Card className="shadow-sm">
                <CardContent className="px-3 sm:px-6">
                    <form onSubmit={submit} className="pt-5">
                        <Tabs value={activeTab} onValueChange={setActiveTab} className="w-full">
                            <TabsList className="grid w-full grid-cols-3 h-auto">
                                <TabsTrigger value="basic" className="min-w-0 px-1 sm:px-3 py-1.5 text-xs sm:text-sm whitespace-normal text-center">{t('Basic Info')}</TabsTrigger>
                                <TabsTrigger value="contact" className="min-w-0 px-1 sm:px-3 py-1.5 text-xs sm:text-sm whitespace-normal text-center">{t('Contact & Banking')}</TabsTrigger>
                                <TabsTrigger value="hours" className="min-w-0 px-1 sm:px-3 py-1.5 text-xs sm:text-sm whitespace-normal text-center">{t('Hours & Docs')}</TabsTrigger>
                            </TabsList>

                            {/* ── TAB 1: Basic Info (Personal + Employment) ── */}
                            <TabsContent value="basic" className="space-y-8 mt-6">

                                {/* Personal */}
                                <div>
                                    <h3 className="text-base sm:text-lg font-bold text-gray-800 dark:text-gray-100 mb-4 flex items-center gap-2"><User size={18} className="text-gray-600 dark:text-gray-300" />{t('Personal Information')}</h3>
                                    <div className="grid grid-cols-1 gap-6 md:grid-cols-3">
                                        <div>
                                            <Label htmlFor="employee_id">{t('Employee Id')}</Label>
                                            <Input
                                                id="employee_id"
                                                type="text"
                                                value={data.employee_id}
                                                placeholder={t('Auto Generated')}
                                                readOnly
                                                className="bg-gray-50"
                                            />
                                            <InputError message={errors.employee_id} />
                                        </div>

                                        <div>
                                            <Label required>{t('Date Of Birth')}</Label>
                                            <DatePicker
                                                value={data.date_of_birth}
                                                onChange={(date) => setData('date_of_birth', date)}
                                                placeholder={t('Select Date Of Birth')}
                                                required
                                            />
                                            <InputError message={errors.date_of_birth} />
                                        </div>

                                        <div>
                                            <Label>{t('Gender')}</Label>
                                            <RadioGroup value={data.gender || 'Male'} onValueChange={(value) => setData('gender', value)} className="flex flex-wrap gap-x-4 gap-y-2 mt-2">
                                                <div className="flex items-center gap-1">
                                                    <RadioGroupItem value="Male" id="gender_male" />
                                                    <Label htmlFor="gender_male" className="cursor-pointer text-sm">{t('Male')}</Label>
                                                </div>
                                                <div className="flex items-center gap-1">
                                                    <RadioGroupItem value="Female" id="gender_female" />
                                                    <Label htmlFor="gender_female" className="cursor-pointer text-sm">{t('Female')}</Label>
                                                </div>
                                                <div className="flex items-center gap-1">
                                                    <RadioGroupItem value="Other" id="gender_other" />
                                                    <Label htmlFor="gender_other" className="cursor-pointer text-sm">{t('Other')}</Label>
                                                </div>
                                            </RadioGroup>
                                            <InputError message={errors.gender} />
                                        </div>

                                        {biometricFields.map((field) => (
                                        <div key={field.id}>
                                            {field.component}
                                        </div>
                                    ))}
                                    </div>
                                </div>

                                {/* Employment */}
                                <div>
                                    <h3 className="text-base sm:text-lg font-bold text-gray-800 dark:text-gray-100 mb-4 flex items-center gap-2"><Briefcase size={18} className="text-gray-600 dark:text-gray-300" />{t('Employment Information')}</h3>
                                    {canCreateUser && (
                                        <UserModeRadio
                                            value={data.user_mode}
                                            onChange={(mode) => setData('user_mode', mode)}
                                            className="flex flex-wrap gap-6 mb-4"
                                        />
                                    )}
                                    <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                                        {data.user_mode === 'new' ? (
                                            <>
                                                <NewUserFields data={data} setData={setData} errors={errors} className="md:col-span-2 space-y-4" />
                                                <RoleField roles={roles} value={data.role_id} onChange={(value) => setData('role_id', value)} error={errors.role_id} />
                                            </>
                                        ) : (
                                            <div>
                                                <Label htmlFor="user_id" required>{t('User')}</Label>
                                                <Select value={data.user_id?.toString() || ''} onValueChange={(value) => setData('user_id', value)} required>
                                                    <SelectTrigger>
                                                        <SelectValue placeholder={t('Select User')} />
                                                    </SelectTrigger>
                                                    <SelectContent searchable={true}>
                                                        {users.map((item: any) => (
                                                            <SelectItem key={item.id} value={item.id.toString()}>{item.name}</SelectItem>
                                                        ))}
                                                    </SelectContent>
                                                </Select>
                                                <InputError message={errors.user_id} />
                                                {auth?.user?.permissions?.includes('create-users') && (
                                                    <p className="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                                        {t('Create user here.')} <button type="button" onClick={(e) => { e.preventDefault(); router.get(route('users.index')); }} className="text-blue-600 dark:text-blue-400 hover:underline">{t('Create user')}</button>
                                                    </p>
                                                )}
                                                <p className="text-sm text-gray-500 dark:text-gray-400 mt-1">{t('Note: Company users will be applicable for create employee.')}</p>
                                            </div>
                                        )}

                                        <div>
                                            <Label htmlFor="shift_id" required>{t('Shift')}</Label>
                                            <Select value={data.shift_id?.toString() || ''} onValueChange={(value) => setData('shift_id', value)} required>
                                                <SelectTrigger>
                                                    <SelectValue placeholder={t('Select Shift')} />
                                                </SelectTrigger>
                                                <SelectContent searchable={true}>
                                                    {shifts?.map((item: any) => (
                                                        <SelectItem key={item.id} value={item.id.toString()}>{item.shift_name}</SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                            <InputError message={errors.shift_id} />
                                            {auth?.user?.permissions?.includes('create-shifts') && (
                                                <p className="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                                    {t('Create shift here.')} <button type="button" onClick={(e) => { e.preventDefault(); router.get(route('hrm.shifts.index')); }} className="text-blue-600 dark:text-blue-400 hover:underline">{t('Create shift')}</button>
                                                </p>
                                            )}
                                        </div>

                                        <div>
                                            <Label required>{t('Date Of Joining')}</Label>
                                            <DatePicker
                                                value={data.date_of_joining}
                                                onChange={(date) => setData('date_of_joining', date)}
                                                placeholder={t('Select Date Of Joining')}
                                                required
                                            />
                                            <InputError message={errors.date_of_joining} />
                                        </div>

                                        <div>
                                            <Label htmlFor="employment_type" required>{t('Employment Type')}</Label>
                                            <Select value={data.employment_type || 'Full Time'} onValueChange={(value) => setData('employment_type', value)} required>
                                                <SelectTrigger>
                                                    <SelectValue placeholder={t('Select Employment Type')} />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="Full Time">{t('Full Time')}</SelectItem>
                                                    <SelectItem value="Part Time">{t('Part Time')}</SelectItem>
                                                    <SelectItem value="Temporary">{t('Temporary')}</SelectItem>
                                                    <SelectItem value="Contract">{t('Contract')}</SelectItem>
                                                </SelectContent>
                                            </Select>
                                            <InputError message={errors.employment_type} />
                                        </div>

                                        <div>
                                            <Label htmlFor="branch_id" required>{t('Branch')}</Label>
                                            <Select
                                                value={data.branch_id?.toString() || ''}
                                                onValueChange={(value) => setData('branch_id', value)}
                                                disabled={!hasUser}
                                                required
                                            >
                                                <SelectTrigger>
                                                    <SelectValue placeholder={hasUser ? t('Select Branch') : t('Select User first')} />
                                                </SelectTrigger>
                                                <SelectContent searchable={true}>
                                                    {filteredBranches?.map((item: any) => (
                                                        <SelectItem key={item.id} value={item.id.toString()}>{item.branch_name}</SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                            <InputError message={errors.branch_id} />
                                            {auth?.user?.permissions?.includes('create-branches') && (
                                                <p className="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                                    {t('Create branch here.')} <button type="button" onClick={(e) => { e.preventDefault(); router.get(route('hrm.branches.index')); }} className="text-blue-600 dark:text-blue-400 hover:underline">{t('Create branch')}</button>
                                                </p>
                                            )}
                                        </div>

                                        <div>
                                            <Label htmlFor="department_id" required>{t('Department')}</Label>
                                            <Select
                                                value={data.department_id?.toString() || ''}
                                                onValueChange={(value) => setData('department_id', value)}
                                                disabled={!data.branch_id}
                                                required
                                            >
                                                <SelectTrigger>
                                                    <SelectValue placeholder={data.branch_id ? t('Select Department') : t('Select Branch first')} />
                                                </SelectTrigger>
                                                <SelectContent searchable={true}>
                                                    {filteredDepartments?.map((item: any) => (
                                                        <SelectItem key={item.id} value={item.id.toString()}>{item.department_name}</SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                            <InputError message={errors.department_id} />
                                            {(() => {
                                                const branchDepartments = data.branch_id ? departments.filter(dept => dept.branch_id.toString() === data.branch_id) : [];
                                                return ((data.branch_id && branchDepartments.length === 0) || (!data.branch_id && departments?.length === 0)) && auth?.user?.permissions?.includes('create-departments');
                                            })() && (
                                                <p className="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                                    {t('Create department here.')} <button type="button" onClick={() => router.get(route('hrm.departments.index'))} className="text-gray-600 dark:text-gray-300 hover:underline">{t('Create department')}</button>
                                                </p>
                                            )}
                                        </div>

                                        <div>
                                            <Label htmlFor="designation_id" required>{t('Designation')}</Label>
                                            <Select
                                                value={data.designation_id?.toString() || ''}
                                                onValueChange={(value) => setData('designation_id', value)}
                                                disabled={!data.department_id}
                                                required
                                            >
                                                <SelectTrigger>
                                                    <SelectValue placeholder={data.department_id ? t('Select Designation') : t('Select Department first')} />
                                                </SelectTrigger>
                                                <SelectContent searchable={true}>
                                                    {filteredDesignations?.map((item: any) => (
                                                        <SelectItem key={item.id} value={item.id.toString()}>{item.designation_name}</SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                            <InputError message={errors.designation_id} />
                                            {(() => {
                                                const departmentDesignations = data.department_id ? designations.filter(desig => desig.department_id.toString() === data.department_id) : [];
                                                return ((data.department_id && departmentDesignations.length === 0) || (!data.department_id && designations?.length === 0)) && auth?.user?.permissions?.includes('create-designations');
                                            })() && (
                                                <p className="text-xs text-gray-500 dark:text-gray-400 mt-1">
                                                    {t('Create designation here.')} <button type="button" onClick={(e) => { e.preventDefault(); router.get(route('hrm.designations.index')); }} className="text-gray-600 dark:text-gray-300 hover:underline">{t('Create designation')}</button>
                                                </p>
                                            )}
                                        </div>
                                    </div>
                                </div>

                                <div className="flex justify-end">
                                    <Button type="button" onClick={() => setActiveTab('contact')} disabled={!validateBasicTab()}>
                                        {t('Next')}
                                    </Button>
                                </div>
                            </TabsContent>

                            {/* ── TAB 2: Contact & Banking ── */}
                            <TabsContent value="contact" className="space-y-8 mt-6">

                                {/* Contact */}
                                <div>
                                    <h3 className="text-base sm:text-lg font-bold text-gray-800 dark:text-gray-100 mb-4 flex items-center gap-2"><MapPin size={18} className="text-gray-600 dark:text-gray-300" />{t('Contact Information')}</h3>
                                    <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                                        <div>
                                            <Label htmlFor="address_line_1">{t('Address Line 1')}</Label>
                                            <Input id="address_line_1" type="text" value={data.address_line_1} onChange={(e) => setData('address_line_1', e.target.value)} placeholder={t('Enter Address Line 1')} required />
                                            <InputError message={errors.address_line_1} />
                                        </div>
                                        <div>
                                            <Label htmlFor="address_line_2">{t('Address Line 2')}</Label>
                                            <Input id="address_line_2" type="text" value={data.address_line_2} onChange={(e) => setData('address_line_2', e.target.value)} placeholder={t('Enter Address Line 2')} />
                                            <InputError message={errors.address_line_2} />
                                        </div>
                                        <div>
                                            <Label htmlFor="city">{t('City')}</Label>
                                            <Input id="city" type="text" value={data.city} onChange={(e) => setData('city', e.target.value)} placeholder={t('Enter City')} required />
                                            <InputError message={errors.city} />
                                        </div>
                                        <div>
                                            <Label htmlFor="state">{t('State')}</Label>
                                            <Input id="state" type="text" value={data.state} onChange={(e) => setData('state', e.target.value)} placeholder={t('Enter State')} required />
                                            <InputError message={errors.state} />
                                        </div>
                                        <div>
                                            <Label htmlFor="country">{t('Country')}</Label>
                                            <Input id="country" type="text" value={data.country} onChange={(e) => setData('country', e.target.value)} placeholder={t('Enter Country')} required />
                                            <InputError message={errors.country} />
                                        </div>
                                        <div>
                                            <Label htmlFor="postal_code">{t('Postal Code')}</Label>
                                            <Input id="postal_code" type="text" value={data.postal_code} onChange={(e) => setData('postal_code', e.target.value)} placeholder={t('Enter Postal Code')} required />
                                            <InputError message={errors.postal_code} />
                                        </div>
                                    </div>

                                    {/* Emergency Contact Section */}
                                    <div className="mt-6 pt-6 border-t">
                                        <h4 className="text-base sm:text-lg font-bold text-gray-800 dark:text-gray-100 mb-4 flex items-center gap-2"><Heart size={18} className="text-gray-600 dark:text-gray-300" />{t('Emergency Contact')}</h4>
                                        <div className="grid grid-cols-1 gap-6 md:grid-cols-3">
                                            <div>
                                                <Label htmlFor="emergency_contact_name">{t('Name')}</Label>
                                                <Input id="emergency_contact_name" type="text" value={data.emergency_contact_name} onChange={(e) => setData('emergency_contact_name', e.target.value)} placeholder={t('Enter Name')} required />
                                                <InputError message={errors.emergency_contact_name} />
                                            </div>
                                            <div>
                                                <Label htmlFor="emergency_contact_relationship">{t('Relationship')}</Label>
                                                <Input id="emergency_contact_relationship" type="text" value={data.emergency_contact_relationship} onChange={(e) => setData('emergency_contact_relationship', e.target.value)} placeholder={t('Enter Relationship')} required />
                                                <InputError message={errors.emergency_contact_relationship} />
                                            </div>
                                            <div>
                                                <PhoneInputComponent
                                                    label={t('Phone Number')}
                                                    value={data.emergency_contact_number}
                                                    onChange={(value) => setData('emergency_contact_number', value || '')}
                                                    error={errors.emergency_contact_number}
                                                    required
                                                />
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {/* Banking */}
                                <div>
                                    <h3 className="text-base sm:text-lg font-bold text-gray-800 dark:text-gray-100 mb-4 flex items-center gap-2"><Banknote size={18} className="text-gray-600 dark:text-gray-300" />{t('Banking Information')}</h3>
                                    <div className="grid grid-cols-1 gap-6 md:grid-cols-2">
                                        <div>
                                            <Label htmlFor="bank_name">{t('Bank Name')}</Label>
                                            <Input id="bank_name" type="text" value={data.bank_name} onChange={(e) => setData('bank_name', e.target.value)} placeholder={t('Enter Bank Name')} required />
                                            <InputError message={errors.bank_name} />
                                        </div>
                                        <div>
                                            <Label htmlFor="account_holder_name">{t('Account Holder Name')}</Label>
                                            <Input id="account_holder_name" type="text" value={data.account_holder_name} onChange={(e) => setData('account_holder_name', e.target.value)} placeholder={t('Enter Account Holder Name')} required />
                                            <InputError message={errors.account_holder_name} />
                                        </div>
                                        <div>
                                            <Label htmlFor="account_number">{t('Account Number')}</Label>
                                            <Input id="account_number" type="text" value={data.account_number} onChange={(e) => setData('account_number', e.target.value)} placeholder={t('Enter Account Number')} required />
                                            <InputError message={errors.account_number} />
                                        </div>
                                        <div>
                                            <Label htmlFor="bank_identifier_code">{t('Bank Identifier Code')}</Label>
                                            <Input id="bank_identifier_code" type="text" value={data.bank_identifier_code} onChange={(e) => setData('bank_identifier_code', e.target.value)} placeholder={t('Enter Bank Identifier Code')} required />
                                            <InputError message={errors.bank_identifier_code} />
                                        </div>
                                        <div>
                                            <Label htmlFor="bank_branch">{t('Bank Branch')}</Label>
                                            <Input id="bank_branch" type="text" value={data.bank_branch} onChange={(e) => setData('bank_branch', e.target.value)} placeholder={t('Enter Bank Branch')} required />
                                            <InputError message={errors.bank_branch} />
                                        </div>
                                        <div>
                                            <Label htmlFor="tax_payer_id">{t('Tax Payer Id')}</Label>
                                            <Input id="tax_payer_id" type="text" value={data.tax_payer_id} onChange={(e) => setData('tax_payer_id', e.target.value)} placeholder={t('Enter Tax Payer Id')} />
                                            <InputError message={errors.tax_payer_id} />
                                        </div>
                                    </div>
                                </div>

                                <div className="flex flex-wrap justify-between gap-2">
                                    <Button type="button" variant="outline" onClick={() => setActiveTab('basic')}>
                                        {t('Previous')}
                                    </Button>
                                    <Button type="button" onClick={() => setActiveTab('hours')} disabled={!validateContactTab()}>
                                        {t('Next')}
                                    </Button>
                                </div>
                            </TabsContent>

                            {/* ── TAB 3: Hours & Docs ── */}
                            <TabsContent value="hours" className="space-y-8 mt-6">

                                {/* Hours & Rates */}
                                <div>
                                    <h3 className="text-base sm:text-lg font-bold text-gray-800 dark:text-gray-100 mb-4 flex items-center gap-2"><Clock size={18} className="text-gray-600 dark:text-gray-300" />{t('Hours & Rates')}</h3>
                                    <div className="grid grid-cols-1 gap-6 md:grid-cols-2 xl:grid-cols-4">
                                        <div>
                                            <Label htmlFor="basic_salary" required>{t('Basic Salary')}</Label>
                                            <Input id="basic_salary" type="number" step="0.01" min="0" value={data.basic_salary} onChange={(e) => setData('basic_salary', e.target.value)} placeholder={t('Enter Basic Salary')} required />
                                            <InputError message={errors.basic_salary} />
                                        </div>
                                        <div>
                                            <Label htmlFor="hours_per_day" required>{t('Hours Per Day')}</Label>
                                            <Input id="hours_per_day" type="number" step="0.01" min="0" max="24" value={data.hours_per_day} onChange={(e) => setData('hours_per_day', e.target.value)} placeholder={t('Enter Hours Per Day')} required />
                                            <InputError message={errors.hours_per_day} />
                                        </div>
                                        <div>
                                            <Label htmlFor="days_per_week" required>{t('Days Per Week')}</Label>
                                            <Input id="days_per_week" type="number" step="0.01" min="0" max="7" value={data.days_per_week} onChange={(e) => setData('days_per_week', e.target.value)} placeholder={t('Enter Days Per Week')} required />
                                            <InputError message={errors.days_per_week} />
                                        </div>
                                        <div>
                                            <Label htmlFor="rate_per_hour" required>{t('Rate Per Hour')}</Label>
                                            <Input id="rate_per_hour" type="number" step="0.01" min="0" value={data.rate_per_hour} onChange={(e) => setData('rate_per_hour', e.target.value)} placeholder={t('Enter Rate Per Hour')} required />
                                            <InputError message={errors.rate_per_hour} />
                                        </div>
                                    </div>
                                </div>

                                {/* Documents */}
                                <div>
                                    <h3 className="text-base sm:text-lg font-bold text-gray-800 dark:text-gray-100 mb-4 flex items-center gap-2"><FileText size={18} className="text-gray-600 dark:text-gray-300" />{t('Employee Documents')}</h3>
                                    <Repeater
                                        fields={[
                                            {
                                                name: "document_type_id",
                                                label: t("Document Type"),
                                                type: "select",
                                                placeholder: t("Select Document Type"),
                                                required: true,
                                                layout: { colSpan: 6 },
                                                options: documentTypes?.map((type: any) => ({
                                                    value: type.id.toString(),
                                                    label: type.is_required ? (
                                                        <span>{type.document_name} <span className="text-red-500">*</span></span>
                                                    ) : type.document_name
                                                })) || []
                                            },
                                            {
                                                name: "file",
                                                label: t("Document File"),
                                                type: "file",
                                                required: true,
                                                layout: { colSpan: 6 },
                                                accept: ".pdf,.doc,.docx,.jpg,.jpeg,.png,.gif"
                                            }
                                        ]}
                                        value={data.documents.map((document, index) => ({
                                            id: `document-${index}`,
                                            document_type_id: document.document_type_id || "",
                                            file: document.file || null
                                        }))}
                                        onChange={(items) => {
                                            const documents = items.map(({ id, ...item }) => item);
                                            setData("documents", documents);
                                        }}
                                        layout={{ type: "grid", columns: 12 }}
                                        addButtonText={t("Add Document")}
                                        deleteTooltipText={t("Remove")}
                                        minItems={1}
                                        showDefault={true}
                                    />
                                    {auth?.user?.permissions?.includes('create-employee-document-types') && (
                                        <p className="text-xs text-gray-500 dark:text-gray-400 mt-2">
                                            {t('Create document type here.')} <Link href={route('hrm.employee-document-types.index')} className="text-blue-600 dark:text-blue-400 hover:underline">{t('Create document type')}</Link>
                                        </p>
                                    )}
                                </div>

                                {/* Custom Fields */}
                                {customFields.length > 0 && (
                                    <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                        {customFields.map((field) => (
                                            <div key={field.id}>{field.component}</div>
                                        ))}
                                    </div>
                                )}

                                <div className="flex flex-wrap justify-between gap-2">
                                    <Button type="button" variant="outline" onClick={() => setActiveTab('contact')}>
                                        {t('Previous')}
                                    </Button>
                                    <div className="flex flex-wrap gap-2">
                                        <Button type="button" variant="outline" onClick={() => window.history.back()}>
                                            {t('Cancel')}
                                        </Button>
                                        <Button type="submit" disabled={processing}>
                                            {processing ? t('Creating...') : t('Create')}
                                        </Button>
                                    </div>
                                </div>
                            </TabsContent>
                        </Tabs>
                    </form>
                </CardContent>
            </Card>
        </AuthenticatedLayout>
    );
}