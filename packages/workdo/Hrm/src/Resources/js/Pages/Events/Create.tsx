import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useForm } from "@inertiajs/react";
import { useTranslation } from 'react-i18next';
import { Button } from "@/components/ui/button";
import { Label } from '@/components/ui/label';
import InputError from '@/components/ui/input-error';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { DatePicker } from '@/components/ui/date-picker';
import { TimePicker } from '@/components/ui/time-picker';
import { MultiSelectEnhanced } from '@/components/ui/multi-select-enhanced';
import { useFormFields } from '@/hooks/useFormFields';
import { CreateEventProps, CreateEventFormData } from './types';
import { usePage, router } from '@inertiajs/react';
import { useEffect } from 'react';

export default function Create({ onSuccess }: CreateEventProps) {
    const { eventtypes, users, departments, auth } = usePage<any>().props;
    const { t } = useTranslation();
    
    // Convert date to YYYY-MM-DD format for input field
    const convertToInputFormat = (dateStr: string) => {
        if (!dateStr) return '';
        if (/^\d{4}-\d{2}-\d{2}$/.test(dateStr)) return dateStr;
        const date = new Date(dateStr);
        if (isNaN(date.getTime())) return '';
        const year = date.getFullYear();
        const month = String(date.getMonth() + 1).padStart(2, '0');
        const day = String(date.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    };
    
    const initialData: CreateEventFormData = {
        title: '',
        event_type_id: '',
        start_date: convertToInputFormat(new Date().toISOString()),
        end_date: convertToInputFormat(new Date().toISOString()),
        start_time: '',
        end_time: '',
        location: '',
        description: '',
        departments: [],
        color: '#3b82f6'
    };

    const { data, setData, post, processing, errors, reset: formReset } = useForm<CreateEventFormData>(initialData);

    // AI hooks for title and description fields
    const titleAI = useFormFields('aiField', data, setData, errors, 'create', 'title', 'Title', 'hrm', 'event');
    const descriptionAI = useFormFields('aiField', data, setData, errors, 'create', 'description', 'Description', 'hrm', 'event');

    // Calendar sync fields
    const calendarFields = useFormFields('getCalendarSyncFields', data, setData, errors, 'create', t, 'Hrm');

    // Reset form when component mounts
    useEffect(() => {
        formReset();
    }, []);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('hrm.events.store'), {
            onSuccess: () => {
                formReset();
                onSuccess();
            }
        });
    };

    return (
        <DialogContent>
            <DialogHeader>
                <DialogTitle>{t('Create Event')}</DialogTitle>
            </DialogHeader>
            <form onSubmit={submit} className="space-y-4">
                <div>
                    <div className="flex gap-2 items-end">
                        <div className="flex-1">
                            <Label htmlFor="title">{t('Title')}</Label>
                            <Input
                                id="title"
                                type="text"
                                value={data.title}
                                onChange={(e) => setData('title', e.target.value)}
                                placeholder={t('Enter Title')}
                                required
                            />
                            <InputError message={errors.title} />
                        </div>
                        {titleAI.map(field => <div key={field.id}>{field.component}</div>)}
                    </div>
                </div>

                <div>
                    <Label htmlFor="event_type_id" required>{t('Event Type')}</Label>
                    <Select value={data.event_type_id?.toString() || ''} onValueChange={(value) => setData('event_type_id', value)} required>
                        <SelectTrigger>
                            <SelectValue placeholder={t('Select Event Type')} />
                        </SelectTrigger>
                        <SelectContent searchable={true}>
                            {eventtypes?.map((item: any) => (
                                <SelectItem key={item.id} value={item.id.toString()}>
                                    {item.event_type}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.event_type_id} />
                    {auth?.user?.permissions?.includes('create-event-types') && (
                        <p className="text-xs text-gray-500 dark:text-slate-400 mt-1">
                            {t('Create event type here.')} <button type="button" onClick={() => router.get(route('hrm.event-types.index'))} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create event type')}</button>
                        </p>
                    )}
                </div>

                <div>
                    <Label required>{t('Departments')}</Label>
                    <MultiSelectEnhanced
                        options={departments?.map((dept: any) => ({
                            value: dept.id.toString(),
                            label: `${dept.department_name} (${dept.branch?.branch_name || 'No Branch'})`
                        })) || []}
                        value={data.departments}
                        onValueChange={(value) => setData('departments', value)}
                        placeholder={t('Select Departments')}
                        searchable={true}
                    />
                    <InputError message={errors.departments} />
                    {auth?.user?.permissions?.includes('create-departments') && (
                        <p className="text-xs text-gray-500 dark:text-slate-400 mt-1">
                            {t('Create department here.')} <button type="button" onClick={() => router.get(route('hrm.departments.index'))} className="text-blue-600 dark:text-blue-300 hover:underline">{t('Create department')}</button>
                        </p>
                    )}
                </div>

                <div className="grid grid-cols-2 gap-4">
                    <div>
                        <Label required>{t('Start Date')}</Label>
                        <DatePicker
                            value={data.start_date}
                            onChange={(date) => setData('start_date', convertToInputFormat(date))}
                            placeholder={t('Select Start Date')}
                        />
                        <InputError message={errors.start_date} />
                    </div>

                    <div>
                        <Label required>{t('End Date')}</Label>
                        <DatePicker
                            value={data.end_date}
                            onChange={(date) => setData('end_date', convertToInputFormat(date))}
                            placeholder={t('Select End Date')}
                        />
                        <InputError message={errors.end_date} />
                    </div>
                </div>

                <div className="grid grid-cols-2 gap-4">
                    <div>
                        <Label htmlFor="start_time" required>{t('Start Time')}</Label>
                        <TimePicker
                            value={data.start_time}
                            onChange={(time) => setData('start_time', time)}
                            placeholder={t('Select Start Time')}
                        />
                        <InputError message={errors.start_time} />
                    </div>

                    <div>
                        <Label htmlFor="end_time" required>{t('End Time')}</Label>
                        <TimePicker
                            value={data.end_time}
                            onChange={(time) => setData('end_time', time)}
                            placeholder={t('Select End Time')}
                        />
                        <InputError message={errors.end_time} />
                    </div>
                </div>

                <div>
                    <Label htmlFor="location">{t('Location')}</Label>
                    <Input
                        id="location"
                        type="text"
                        value={data.location}
                        onChange={(e) => setData('location', e.target.value)}
                        placeholder={t('Enter Location')}
                        required
                    />
                    <InputError message={errors.location} />
                </div>

                <div>
                    <Label htmlFor="color" required>{t('Color')}</Label>
                    <div className="flex gap-2 mt-1">
                        <Input
                            id="color"
                            type="color"
                            value={data.color}
                            onChange={(e) => setData('color', e.target.value)}
                            className="w-16 h-10 p-1 border rounded"
                        />
                    </div>
                    <InputError message={errors.color} />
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

                {/* Calendar Sync Fields */}
                {calendarFields.map((field) => (
                    <div key={field.id}>
                        {field.component}
                    </div>
                ))}

                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" onClick={() => onSuccess()}>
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
