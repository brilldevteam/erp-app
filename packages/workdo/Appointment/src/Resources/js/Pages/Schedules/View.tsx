import { DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { useTranslation } from 'react-i18next';
import { Label } from '@/components/ui/label';
import { Button } from '@/components/ui/button';
import { Check, X } from 'lucide-react';
import { formatDate, formatTime } from '@/utils/helpers';
import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useFormFields } from '@/hooks/useFormFields';
import { ViewProps } from './types';
import { SCHEDULE_STATUS_CONFIG } from '../../components/scheduleStatus';

export default function View({ schedule, users, onClose, auth }: ViewProps) {
    const { t } = useTranslation();
    const [selectedUserId, setSelectedUserId] = useState<string>('');
    const [isProcessing, setIsProcessing] = useState(false);
    const [userSelectionError, setUserSelectionError] = useState<string>('');

    const { data, setData, errors } = useForm({
        sync_to_google_calendar: false,
        sync_to_outlook_calendar: false,
    });

    const calendarFields = useFormFields('getCalendarSyncFields', data, setData, errors, 'create', t, 'Appointment');

    const cfg = SCHEDULE_STATUS_CONFIG[schedule.status] ?? { label: schedule.status, cls: 'bg-muted text-muted-foreground' };


    const parseQuestions = (questionsStr: string): Record<string, string> => {
        try {
            return JSON.parse(questionsStr || '{}');
        } catch {
            return {};
        }
    };

    const questions = parseQuestions(schedule.questions);
    const hasQuestions = Object.keys(questions).length > 0;

    return (
        <DialogContent className="w-full max-w-lg sm:max-w-xl">
            <DialogHeader>
                <DialogTitle>{t('Schedule Details')}</DialogTitle>
            </DialogHeader>

            {/* Info grid */}
            <div className="px-4 sm:px-5 py-4 grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-3 sm:gap-y-4 border-b">
                {[
                    { label: t('Unique Code'), value: schedule.unique_id || '-' },
                    { label: t('Name'), value: schedule.name },
                    { label: t('Email'), value: schedule.email },
                    { label: t('Phone'), value: schedule.phone || '-' },
                    { label: t('Date'), value: formatDate(schedule.date) },
                    { label: t('Time'), value: `${formatTime(schedule.start_time)} - ${formatTime(schedule.end_time)}` },
                    { label: t('Appointment'), value: schedule.appointment?.appointment_name || '-' },
                    { label: t('Assigned User'), value: schedule.user?.name || '-' },
                ].map(({ label, value }) => (
                    <div key={label}>
                        <p className="text-[10px] text-muted-foreground uppercase tracking-wide">{label}</p>
                        <p className="text-sm font-medium mt-0.5">{value}</p>
                    </div>
                ))}

                <div>
                    <p className="text-[10px] text-muted-foreground uppercase tracking-wide">{t('Status')}</p>
                    <span className={`px-2 py-0.5 rounded-full text-xs font-medium ${cfg.cls}`}>
                        {t(cfg.label)}
                    </span>
                </div>
                <div>
                    <p className="text-[10px] text-muted-foreground uppercase tracking-wide">{t('Type')}</p>
                    <span className={`px-2 py-0.5 rounded-full text-xs font-medium ${schedule.appointment?.appointment_type === '0' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300'}`}>
                        {schedule.appointment?.appointment_type === '0' ? t('Paid') : t('Free')}
                    </span>
                </div>
            </div>

            {/* Questions & Answers */}
            {hasQuestions && (
                <div className="px-4 sm:px-5 py-4 border-b space-y-2">
                    <p className="text-xs font-medium text-muted-foreground uppercase tracking-wide mb-3">
                        {t('Questions & Answers')}
                    </p>
                    <div className="overflow-y-auto space-y-2" style={{ maxHeight: '180px' }}>
                        {Object.entries(questions).map(([q, a], i) => (
                            <div key={i} className="rounded-md border px-3 py-2.5">
                                <p className="text-xs font-medium text-foreground">{q}</p>
                                <p className="text-xs text-muted-foreground mt-1">
                                    {String(a) || t('No answer')}
                                </p>
                            </div>
                        ))}
                    </div>
                </div>
            )}

            {/* Cancel reason */}
            {schedule.status === 'cancel' && schedule.cancel_description && (
                <div className="px-4 sm:px-5 py-4 border-b">
                    <div className="px-3 py-2.5 rounded-md bg-red-50 dark:bg-red-900/20 border border-red-100 dark:border-red-900/40">
                        <p className="text-xs font-medium text-red-700 dark:text-red-400 mb-0.5">{t('Cancel Reason')}</p>
                        <p className="text-xs text-red-600 dark:text-red-300">{schedule.cancel_description}</p>
                    </div>
                </div>
            )}

            {/* Footer - Pending actions */}
            {schedule.status === 'pending' && auth?.user?.permissions?.includes('schedule-actions') && (
                <>
                    <div className="px-4 sm:px-5 py-4 space-y-3">
                        <div>
                            <Label htmlFor="assign-user-select" className="text-xs font-medium text-muted-foreground mb-1">{t('Assign User')}</Label>
                            <Select
                                value={selectedUserId}
                                onValueChange={(value) => {
                                    setSelectedUserId(value);
                                    setUserSelectionError('');
                                }}
                            >
                                <SelectTrigger id="assign-user-select" required>
                                    <SelectValue placeholder={t('Select User')} />
                                </SelectTrigger>
                                <SelectContent>
                                    {users?.map((user) => (
                                        <SelectItem key={user.id} value={user.id.toString()}>
                                            {user.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {userSelectionError && (
                                <p className="text-red-500 text-sm mt-1">{userSelectionError}</p>
                            )}
                        </div>

                        {/* Calendar Sync Fields */}
                        {calendarFields.map((field) => (
                            <div key={field.id}>
                                {field.component}
                            </div>
                        ))}
                    </div>

                    <DialogFooter className="flex flex-col-reverse sm:flex-row sm:justify-end gap-2 pt-4">
                        <Button
                            onClick={() => {
                                if (!selectedUserId) {
                                    setUserSelectionError(t('Please select a user before approving'));
                                    return;
                                }
                                setIsProcessing(true);
                                router.post(route('appointment.schedules.approve', schedule.id), {
                                    user_id: selectedUserId,
                                    sync_to_google_calendar: data.sync_to_google_calendar,
                                    sync_to_outlook_calendar: data.sync_to_outlook_calendar
                                }, {
                                    onFinish: () => {
                                        setIsProcessing(false);
                                        onClose();
                                    }
                                });
                            }}
                            disabled={isProcessing}
                            className="bg-green-600 hover:bg-green-700"
                        >
                            <Check className="w-4 h-4" />
                            {t('Approve')}
                        </Button>
                        <Button
                            variant="destructive"
                            onClick={() => {
                                setIsProcessing(true);
                                router.post(route('appointment.schedules.reject', schedule.id), {
                                    sync_to_google_calendar: data.sync_to_google_calendar,
                                    sync_to_outlook_calendar: data.sync_to_outlook_calendar
                                }, {
                                    onFinish: () => {
                                        setIsProcessing(false);
                                        onClose();
                                    }
                                });
                            }}
                            disabled={isProcessing}
                        >
                            <X className="w-4 h-4" />
                            {t('Reject')}
                        </Button>
                    </DialogFooter>
                </>
            )}

            {/* Footer - Approved action */}
            {schedule.status === 'approved' && auth?.user?.permissions?.includes('schedule-actions') && (
                <DialogFooter className="flex justify-end gap-2 pt-4">
                    <Button
                        onClick={() => {
                            setIsProcessing(true);
                            router.post(route('appointment.schedules.complete', schedule.id), {
                                sync_to_google_calendar: data.sync_to_google_calendar,
                                sync_to_outlook_calendar: data.sync_to_outlook_calendar
                            }, {
                                onFinish: () => {
                                    setIsProcessing(false);
                                    onClose();
                                }
                            });
                        }}
                        disabled={isProcessing}
                        className="bg-blue-600 hover:bg-blue-700"
                    >
                        <Check className="w-4 h-4" />
                        {t('Complete')}
                    </Button>
                </DialogFooter>
            )}
        </DialogContent>
    );
}
