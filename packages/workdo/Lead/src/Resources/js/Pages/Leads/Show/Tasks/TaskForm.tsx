import { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { InputError } from '@/components/ui/input-error';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DatePicker } from '@/components/ui/date-picker';
import { TimePicker } from '@/components/ui/time-picker';
import { useFormFields } from '@/hooks/useFormFields';
import { LeadTask } from './types';

interface TaskFormProps {
    leadId: number;
    editingTask: LeadTask | null;
    onSuccess: () => void;
    onCancelEdit: () => void;
}

export default function TaskForm({ leadId, editingTask, onSuccess, onCancelEdit }: TaskFormProps) {
    const { t } = useTranslation();
    const isEdit = !!editingTask;

    const { data, setData, post, put, processing, errors, reset } = useForm({
        lead_id: leadId,
        name: '',
        date: '',
        time: '',
        priority: 'Low',
    });

    useEffect(() => {
        if (editingTask) {
            setData({
                lead_id: leadId,
                name: editingTask.name || '',
                date: editingTask.date || '',
                time: editingTask.time || '',
                priority: editingTask.priority || 'Low',
            });
        } else {
            reset();
        }
    }, [editingTask?.id, editingTask?.date, editingTask?.name, editingTask?.time, editingTask?.priority]);
    const calendarFields = useFormFields('getCalendarSyncFields', data, (field: any, value: any) => {
        setData(field, value);
    }, {}, 'create', t, 'Lead');

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (isEdit) {
            put(route('lead.tasks.update', editingTask!.id), {
                onSuccess: () => onSuccess(),
            });
        } else {
            post(route('lead.tasks.store'), {
                onSuccess: () => {
                    reset();
                    onSuccess();
                },
            });
        }
    };

    return (
        <form onSubmit={submit} className="space-y-4 flex flex-col h-full">
            <div className="flex-1 space-y-4">
                <div>
                    <Label htmlFor="name" required>{t('Name')}</Label>
                    <Input
                        id="name"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        placeholder={t('Enter task name')}
                    />
                    <InputError message={errors.name} />
                </div>

                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <Label required>{t('Date')}</Label>
                        <DatePicker
                            value={data.date}
                            onChange={(date) => setData('date', date || '')}
                            placeholder={t('Select Date')}
                        />
                        <InputError message={errors.date} />
                    </div>
                    <div>
                        <Label required>{t('Time')}</Label>
                        <TimePicker
                            value={data.time}
                            onChange={(time) => setData('time', time)}
                            placeholder={t('Select Time')}
                        />
                        <InputError message={errors.time} />
                    </div>
                </div>

                <div>
                    <Label htmlFor="priority">{t('Priority')}</Label>
                    <Select value={data.priority} onValueChange={(value) => setData('priority', value)}>
                        <SelectTrigger>
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="Low">{t('Low')}</SelectItem>
                            <SelectItem value="Medium">{t('Medium')}</SelectItem>
                            <SelectItem value="High">{t('High')}</SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError message={errors.priority} />
                </div>

                {!isEdit && calendarFields.map((field) => (
                    <div key={field.id}>{field.component}</div>
                ))}
            </div>

            <div className="flex flex-col gap-2 pt-4 border-t mt-auto">
                <Button
                    type="submit"
                    disabled={processing}
                    className="w-full h-9 font-medium rounded-lg"
                >
                    {isEdit
                        ? (processing ? t('Updating...') : t('Update'))
                        : (processing ? t('Creating...') : t('Create'))
                    }
                </Button>
                <Button
                        type="button"
                        variant="outline"
                        onClick={() => { reset(); onCancelEdit(); }}
                        disabled={processing}
                        className="w-full h-9 font-medium rounded-lg"
                    >
                        {t('Cancel')}
                </Button>
            </div>
        </form>
    );
}
