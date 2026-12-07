import { useState, useEffect } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { useTranslation } from 'react-i18next';
import { useFlashMessages } from '@/hooks/useFlashMessages';
import AuthenticatedLayout from '@/layouts/authenticated-layout';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { TimePicker } from '@/components/ui/time-picker';
import { Switch } from '@/components/ui/switch';
import { Save } from 'lucide-react';
import SystemSetupSidebar from '../SystemSetupSidebar';

interface AppointmentHoursProps {
    hours: Record<string, any>;
}

interface DayHours {
    start_time: string;
    end_time: string;
    add_day_off: boolean;
}

const weekDaysList = [
    { key: 'monday', label: 'Monday' },
    { key: 'tuesday', label: 'Tuesday' },
    { key: 'wednesday', label: 'Wednesday' },
    { key: 'thursday', label: 'Thursday' },
    { key: 'friday', label: 'Friday' },
    { key: 'saturday', label: 'Saturday' },
    { key: 'sunday', label: 'Sunday' },
];

export default function AppointmentHours({ hours }: AppointmentHoursProps) {
    const { t } = useTranslation();
    const { auth } = usePage().props as any;
    const canEdit = auth?.user?.permissions?.includes('edit-appointment-hours-settings');

    useFlashMessages();

    const [dayHours, setDayHours] = useState<Record<string, DayHours>>({});
    const [processing, setProcessing] = useState(false);

    useEffect(() => {
        const init: Record<string, DayHours> = {};
        weekDaysList.forEach(({ key }) => {
            const s = hours?.[key]?.start_time || '';
            const e = hours?.[key]?.end_time || '';
            init[key] = {
                start_time: s ? s.substring(0, 5) : '',
                end_time: e ? e.substring(0, 5) : '',
                add_day_off: Boolean(hours?.[key]?.day_off),
            };
        });
        setDayHours(init);
    }, [hours]);

    const update = (day: string, field: keyof DayHours, value: string | boolean) => {
        setDayHours(prev => ({ ...prev, [day]: { ...prev[day], [field]: value } }));
    };

    const handleSubmit = () => {
        setProcessing(true);
        router.post(route('appointment.settings.hours.store'), { data: dayHours as any }, {
            onFinish: () => setProcessing(false),
        });
    };

    return (
        <AuthenticatedLayout
            breadcrumbs={[
                { label: t('Appointment'), url: route('appointment.index') },
                { label: t('System Setup') },
                { label: t('Appointment Hours') },
            ]}
            pageTitle={t('System Setup')}
        >
            <Head title={t('Appointment Hours')} />

            <div className="flex flex-col md:flex-row gap-4 lg:gap-6">
                <div className="md:w-44 lg:w-56 flex-shrink-0">
                    <SystemSetupSidebar activeItem="appointment-hours" />
                </div>

                <div className="flex-1">
                    <Card className="shadow-sm">
                        <CardContent className="space-y-6 p-6">
                            <div className="flex items-center justify-between gap-2">
                                <h3 className="text-base font-semibold">{t('Appointment Hours')}</h3>
                                <Button size="sm" onClick={handleSubmit} disabled={processing || !canEdit}>
                                    <Save className="h-4 w-4" />
                                    {processing ? t('Saving...') : t('Save Changes')}
                                </Button>
                            </div>

                            {/* Day rows */}
                            <div className="divide-y border rounded-lg overflow-hidden">
                                {weekDaysList.map(({ key, label }) => {
                                    const day = dayHours[key];
                                    const isDayOff = day?.add_day_off;

                                    return (
                                        <div
                                            key={key}
                                            className={`flex flex-col xl:flex-row xl:items-center gap-2 xl:gap-4 px-4 py-3 transition-opacity ${isDayOff ? 'opacity-40 bg-muted/30' : 'bg-background'}`}
                                        >
                                            <div className="flex items-center justify-between xl:justify-start xl:w-28 shrink-0">
                                                <span className="text-sm font-medium">{t(label)}</span>
                                                <div className="flex items-center gap-2 xl:hidden">
                                                    <span className="text-xs text-muted-foreground">{t('Day off')}</span>
                                                    <Switch
                                                        id={`dayoff_mobile_${key}`}
                                                        checked={day?.add_day_off || false}
                                                        onCheckedChange={(checked) => update(key, 'add_day_off', checked)}
                                                        disabled={!canEdit}
                                                    />
                                                </div>
                                            </div>

                                            <div className="flex-1 grid grid-cols-2 gap-3">
                                                <TimePicker
                                                    id={`start_${key}`}
                                                    value={day?.start_time || ''}
                                                    onChange={(v) => update(key, 'start_time', v)}
                                                    disabled={isDayOff || !canEdit}
                                                    placeholder={t('Start time')}
                                                />
                                                <TimePicker
                                                    id={`end_${key}`}
                                                    value={day?.end_time || ''}
                                                    onChange={(v) => update(key, 'end_time', v)}
                                                    disabled={isDayOff || !canEdit}
                                                    placeholder={t('End time')}
                                                />
                                            </div>

                                            <div className="hidden xl:flex items-center gap-2 shrink-0">
                                                <span className="text-xs text-muted-foreground">{t('Day off')}</span>
                                                <Switch
                                                    id={`dayoff_${key}`}
                                                    checked={day?.add_day_off || false}
                                                    onCheckedChange={(checked) => update(key, 'add_day_off', checked)}
                                                    disabled={!canEdit}
                                                />
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
