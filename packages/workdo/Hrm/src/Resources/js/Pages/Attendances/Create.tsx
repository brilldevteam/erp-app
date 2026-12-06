import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm, usePage, router } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { DatePicker } from '@/components/ui/date-picker';
import { TimePicker } from '@/components/ui/time-picker';
import { Textarea } from '@/components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { CreateAttendanceFormData, CreateAttendanceProps } from './types';

export default function Create({ onSuccess }: CreateAttendanceProps) {
    const { employees, auth } = usePage<any>().props;
    const { t } = useTranslation();

    const { data, setData, post, processing, errors } = useForm<CreateAttendanceFormData>({
        employee_id: '',
        date: '',
        clock_in: '',
        clock_out: '',
        break_hour: '',
        notes: '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('hrm.attendances.store'), {
            forceFormData: true,
            onSuccess: () => {
                onSuccess();
            },
            onError: (errors) => {
                console.error('Form submission errors:', errors);
            }
        });
    };

    return (
        <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
            <DialogHeader>
                <DialogTitle>{t('Create Attendance')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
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
                            <p className="text-xs text-gray-500 dark:text-slate-400 mt-1">
                                {t('Create employee here.')} <button type="button" onClick={() => router.get(route('hrm.employees.index'))} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create employee')}</button>
                            </p>
                        )}
                    </div>

                    <div>
                        <Label required>{t('Date')}</Label>
                        <DatePicker
                            value={data.date}
                            onChange={(date) => setData('date', date)}
                            placeholder={t('Select Date')}
                            maxDate={new Date().toISOString().split('T')[0]}
                        />
                        <InputError message={errors.date} />
                    </div>

                    <div>
                        <Label htmlFor="clock_in" required>{t('Clock In Time')}</Label>
                        <TimePicker
                            value={data.clock_in}
                            onChange={(value) => setData('clock_in', value)}
                            placeholder={t('HH:mm')}
                        />
                        <InputError message={errors.clock_in} />
                    </div>

                    <div>
                        <Label htmlFor="clock_out" required>{t('Clock Out Time')}</Label>
                        <TimePicker
                            value={data.clock_out}
                            onChange={(value) => setData('clock_out', value)}
                            placeholder={t('HH:mm')}
                        />
                        <InputError message={errors.clock_out} />
                    </div>
                </div>

                <div>
                    <Label htmlFor="notes">{t('Notes')}</Label>
                    <Textarea
                        id="notes"
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                        placeholder={t('Enter Notes')}
                        rows={3}
                    />
                    <InputError message={errors.notes} />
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
