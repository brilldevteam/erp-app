import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm,router } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { DatePicker } from '@/components/ui/date-picker';
import { Textarea } from '@/components/ui/textarea';
import { Input } from '@/components/ui/input';
import { Checkbox } from '@/components/ui/checkbox';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useFormFields } from '@/hooks/useFormFields';
import { CreateLeaveApplicationProps, CreateLeaveApplicationFormData } from './types';
import { usePage } from '@inertiajs/react';
import { useState, useEffect } from 'react';
import axios from 'axios';

const formatTime = (time: any) => {
    if (!time) return '';
    const timeStr = typeof time === 'string' ? time : time?.toString?.() || '';
    if (!timeStr) return '';
    const [hours, minutes] = timeStr.split(':');
    if (!hours || !minutes) return '';
    const hour = parseInt(hours);
    const ampm = hour >= 12 ? 'PM' : 'AM';
    const displayHour = hour % 12 || 12;
    return `${displayHour}:${minutes} ${ampm}`;
};

export default function Create({ onSuccess }: CreateLeaveApplicationProps) {
    const { employees, leavetypes,auth } = usePage<any>().props;
    const { t } = useTranslation();
    const [previewFile, setPreviewFile] = useState<string | null>(null);
    const { data, setData, post, processing, errors } = useForm<CreateLeaveApplicationFormData>({
        employee_id: '',
        leave_type_id: '',
        start_date: '',
        end_date: '',
        reason: '',
        document_file: null,
        is_half_day: false,
        half_day_type: ''
    });

    // Calendar sync fields
    const calendarFields = useFormFields('getCalendarSyncFields', data, setData, errors, 'create', t, 'Hrm');

    const [leaveBalance, setLeaveBalance] = useState<any>(null);
    const [totalDays, setTotalDays] = useState(0);
    const [shiftData, setShiftData] = useState<any>(null);
    const [loadingShift, setLoadingShift] = useState(false);

    // AI hooks for reason field
    const reasonAI = useFormFields('aiField', data, setData, errors, 'create', 'reason', 'Reason', 'hrm', 'leave_application');

    // Calculate total days when dates change
    useEffect(() => {
        if (data.start_date && data.end_date) {
            const startDate = new Date(data.start_date);
            const endDate = new Date(data.end_date);
            const diffTime = Math.abs(endDate.getTime() - startDate.getTime());
            const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24)) + 1;
            const calculatedDays = data.is_half_day ? 0.5 : diffDays;
            setTotalDays(calculatedDays);
        } else {
            setTotalDays(0);
        }
    }, [data.start_date, data.end_date, data.is_half_day]);

    // Get leave balance when employee and leave type are selected
    useEffect(() => {
        if (data.employee_id && data.leave_type_id) {
            axios.get(route('hrm.leave-balance', [data.employee_id, data.leave_type_id]))
                .then(response => {
                    setLeaveBalance(response.data);
                })
                .catch(() => {
                    setLeaveBalance(null);
                });
        } else {
            setLeaveBalance(null);
        }
    }, [data.employee_id, data.leave_type_id]);

    // Get shift data when employee is selected
    useEffect(() => {
        if (data.employee_id) {
            setLoadingShift(true);
            axios.get(route('hrm.employee-shift', data.employee_id))
                .then(response => {
                    setShiftData(response.data);
                })
                .catch(() => {
                    setShiftData(null);
                })
                .finally(() => {
                    setLoadingShift(false);
                });
        } else {
            setShiftData(null);
        }
    }, [data.employee_id]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('hrm.leave-applications.store'), {
            forceFormData: true,
            onSuccess: () => {
                onSuccess();
            }
        });
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Create Leave Application')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <div>
                    <Label htmlFor="employee_id" required>{t('Employee')}</Label>
                    <Select value={data.employee_id?.toString() || ''} onValueChange={(value) => setData('employee_id', value)} required>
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
                    {auth?.user?.permissions?.includes('create-employees') && (
                        <p className="text-xs text-gray-500 mt-1">
                            {t('Create employee here.')} <button type="button" onClick={() => router.get(route('hrm.employees.index'))} className="text-blue-600 hover:underline">{t('Create employee')}</button>
                        </p>
                    )}
                </div>

                <div>
                    <Label htmlFor="leave_type_id" required>{t('Leave Type')}</Label>
                    <Select value={data.leave_type_id?.toString() || ''} onValueChange={(value) => setData('leave_type_id', value)} required>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Leave Type')} />
                        </SelectTrigger>
                        <SelectContent searchable={true} required>
                            {leavetypes?.map((item: any) => (
                                <SelectItem key={item.id} value={item.id.toString()}>
                                    {item.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.leave_type_id} />
                    {auth?.user?.permissions?.includes('create-leave-types') && (
                        <p className="text-xs text-gray-500 dark:text-slate-400 mt-1">
                            {t('Create leave type here.')} <button type="button" onClick={() => router.get(route('hrm.leave-types.index'))} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create leave type')}</button>
                        </p>
                    )}
                </div>            

                {leaveBalance && (
                    <div className="p-3 bg-blue-50 dark:bg-blue-900/20 rounded-lg border border-blue-200 dark:border-blue-800">
                        <div className="text-sm space-y-1.5 text-gray-700 dark:text-gray-300">
                            <p className="font-semibold text-gray-900 dark:text-gray-100">{t('Leave Balance')}:</p>
                            <p>{t('Total')}: <span className="font-medium text-gray-900 dark:text-gray-100">{leaveBalance.total_leaves}</span> {t('days')}</p>
                            <p>{t('Used')}: <span className="font-medium text-gray-900 dark:text-gray-100">{leaveBalance.used_leaves}</span> {t('days')} <span className="text-xs text-gray-500 dark:text-gray-400">( {leaveBalance.approved_leaves} {t('Approved')} + {leaveBalance.pending_leaves} {t('Pending')} )</span></p>
                            <p>{t('Available')}: <span className="font-medium text-gray-900 dark:text-gray-100">{leaveBalance.available_leaves}</span> {t('days')}</p>
                            {totalDays > 0 && (
                                <p className={totalDays > leaveBalance.available_leaves ? 'text-red-600 dark:text-red-400 font-semibold' : 'text-green-600 dark:text-green-400 font-medium'}>
                                    {t('Requesting')}: {totalDays} {t('days')}
                                </p>
                            )}
                        </div>
                    </div>
                )}

                <div className="flex items-center gap-2">
                    <Checkbox
                        id="is_half_day"
                        checked={data.is_half_day}
                        onCheckedChange={(checked) => {
                            setData('is_half_day', checked === true);
                            if (checked && data.start_date) {
                                setData('end_date', data.start_date);
                            }
                            if (!checked) {
                                setData('half_day_type', '');
                            }
                        }}
                    />
                    <Label htmlFor="is_half_day" className="cursor-pointer">
                        {t('Half Day Leave')}
                    </Label>
                </div>

                <div>
                    <Label htmlFor="start_date" required>{t('Start Date')}</Label>
                    <DatePicker
                        id="start_date"
                        value={data.start_date}
                        onChange={(date) => {
                            setData('start_date', date);
                            if (data.is_half_day) {
                                setData('end_date', date);
                            }
                        }}
                        placeholder={t('Select Start Date')}
                        required
                    />
                    <InputError message={errors.start_date} />
                </div>

                {!data.is_half_day && (
                    <div>
                        <Label htmlFor="end_date" required>{t('End Date')}</Label>
                        <DatePicker
                           id="end_date"
                            value={data.end_date}
                            onChange={(date) => setData('end_date', date)}
                            placeholder={t('Select End Date')}
                            required
                        />
                        <InputError message={errors.end_date} />
                    </div>
                )}

                {data.is_half_day && (
                    <div>
                        <Label htmlFor="half_day_type" required>{t('Half Day Type')}</Label>
                        <Select value={data.half_day_type} onValueChange={(value) => setData('half_day_type', value)} required>
                            <SelectTrigger>
                                <SelectValue placeholder={loadingShift ? t('Loading...') : (shiftData ? t('Select Before or After') : t('Select employee first'))} />
                            </SelectTrigger>
                            <SelectContent>
                                {loadingShift ? (
                                    <SelectItem value="loading" disabled>{t('Loading shift...')}</SelectItem>
                                ) : shiftData ? (
                                    <>
                                        <SelectItem value="before">
                                            {`${t('Before')} (${formatTime(shiftData.start_time)} - ${formatTime(shiftData.break_start_time)})`}
                                        </SelectItem>
                                        <SelectItem value="after">
                                            {`${t('After')} (${formatTime(shiftData.break_end_time)} - ${formatTime(shiftData.end_time)})`}
                                        </SelectItem>
                                    </>
                                ) : (
                                    <>
                                        <SelectItem value="before">
                                            {t('Before')}
                                        </SelectItem>
                                        <SelectItem value="after">
                                            {t('After')}
                                        </SelectItem>
                                    </>
                                )}
                            </SelectContent>
                        </Select>
                        <InputError message={errors.half_day_type} />
                    </div>
                )}

                <div>
                    <div className="flex items-center justify-between mb-2">
                        <Label htmlFor="reason" required>{t('Reason')}</Label>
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
                        required
                    />
                    <InputError message={errors.reason} />
                </div>

                <div>
                    <Label htmlFor="document_file">{t('Attachment')}</Label>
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

                {/* Calendar Sync Fields */}
                {calendarFields.map((field) => (
                    <div key={field.id}>
                        {field.component}
                    </div>
                ))}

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
