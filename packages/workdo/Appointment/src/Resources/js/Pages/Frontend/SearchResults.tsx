import { useState, useMemo, useEffect, useCallback } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import axios from 'axios';
import { useTranslation } from 'react-i18next';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Calendar, Clock, User, AlertTriangle, CalendarCheck, ChevronUp, ChevronDown } from 'lucide-react';
import PublicLayout from './components/PublicLayout';
import { toast } from 'sonner';
import DatePicker from 'react-datepicker';
import 'react-datepicker/dist/react-datepicker.css';
import { formatDate, formatTime } from '@/utils/helpers';
import { SCHEDULE_STATUS_CONFIG } from '../../components/scheduleStatus';

const datePickerStyles = `
  .react-datepicker-wrapper {
    width: 100%;
  }
  .react-datepicker__input-container input {
    width: 100%;
    padding: 0.5rem 0.75rem;
    border: 1px solid #d1d5db;
    border-radius: 0.375rem;
    font-size: 0.875rem;
    line-height: 1.25rem;
  }
  .react-datepicker__input-container input:focus {
    outline: none;
    border-color: #3b82f6;
    box-shadow: 0 0 0 1px #3b82f6;
  }
  .react-datepicker {
    border: 1px solid #d1d5db;
    border-radius: 0.5rem;
    box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
  }
  .react-datepicker__header {
    background-color: #3b82f6;
    border-bottom: none;
    border-radius: 0.5rem 0.5rem 0 0;
  }
  .react-datepicker__current-month {
    color: white;
    font-weight: 600;
  }
  .react-datepicker__day--selected {
    background-color: #3b82f6;
    color: white;
  }
  .react-datepicker__day:hover {
    background-color: #dbeafe;
  }
`;

interface Schedule {
    id: number;
    unique_id: string;
    name: string;
    email: string;
    phone: string;
    date: string;
    start_time: string;
    end_time: string;
    status: string;
    cancel_description?: string | null;
    questions?: Record<string, string> | null;
    appointment: {
        id: number;
        appointment_name: string;
        appointment_type: string;
        duration: number;
        week_day: string[] | null;
        encrypted_id: string;
        enabled: boolean;
    };
}

interface Callback {
    id: number;
    date: string;
    start_time: string;
    end_time: string;
    reason: string;
    status: string;
    cancel_description?: string | null;
}

interface SearchResultsProps {
    schedule: Schedule;
    callbacks?: Callback[];
    appointmentHours: Array<{
        day_name: string;
        start_time: string;
        end_time: string;
        day_off: boolean;
    }>;
}

interface SharedProps {
    userSlug: string;
    [key: string]: unknown;
}

export default function SearchResults({ schedule, callbacks = [], appointmentHours = [] }: SearchResultsProps) {
    const { t } = useTranslation();
    const { userSlug, ...pageProps } = usePage<SharedProps>().props;
    const [showCallback, setShowCallback] = useState(false);
    const [showQuestions, setShowQuestions] = useState(false);
    const [expandedCallbacks, setExpandedCallbacks] = useState<Record<number, boolean>>({});
    const toggleCallback = (id: number) => setExpandedCallbacks(prev => ({ ...prev, [id]: !prev[id] }));
    const [bookedSlots, setBookedSlots] = useState<string[]>([]);
    const [loadingSlots, setLoadingSlots] = useState(false);

    const { data: callbackData, setData: setCallbackData, post: postCallback, processing: callbackProcessing, errors: callbackErrors } = useForm({
        date: '',
        start_time: '',
        end_time: '',
        reason: ''
    });

    const { data: cancelData, setData: setCancelData, post: postCancel, processing: cancelProcessing, errors: cancelErrors } = useForm({
        reason: ''
    });
    const [showCancelForm, setShowCancelForm] = useState(false);

    const { data: cancelCallbackData, setData: setCancelCallbackData, post: postCancelCallback, processing: cancelCallbackProcessing, errors: cancelCallbackErrors } = useForm({ reason: '' });
    const [showCancelCallbackForm, setShowCancelCallbackForm] = useState<number | null>(null);

    const activeCallback = callbacks.find(c => c.status === 'pending' || c.status === 'approved') ?? null;
    const canRequestCallback = schedule.status === 'complete' && !activeCallback && schedule.appointment.enabled;

    const toMin = (time: string) => {
        const [h, m] = time.split(':').map(Number);
        return h * 60 + m;
    };

    const allowedWeekDays = useMemo(() => {
        const dayMap: Record<string, number> = { sunday: 0, monday: 1, tuesday: 2, wednesday: 3, thursday: 4, friday: 5, saturday: 6 };
        return (schedule.appointment.week_day ?? [])
            .map((day: string) => dayMap[day.toLowerCase()])
            .filter((d): d is number => d !== undefined);
    }, [schedule.appointment.week_day]);

    const isDateAllowed = (date: Date) => {
        if (allowedWeekDays.length === 0) {
            return true;
        }
        const dayOfWeek = date.getDay();
        const allowed = allowedWeekDays.includes(dayOfWeek);
        return allowed;
    };

    const generateTimeSlots = useMemo(() => {
        if (!callbackData.date || !appointmentHours || !Array.isArray(appointmentHours)) {
            return [];
        }

        const selectedDate = new Date(callbackData.date);
        const dayNames = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
        const dayName = dayNames[selectedDate.getDay()];

        const dayEntry = appointmentHours.find(hour => hour.day_name === dayName);
        if (!dayEntry || !!dayEntry.day_off || !dayEntry.start_time || !dayEntry.end_time) {
            return [];
        }

        const minutesToTime = (minutes: number): string => {
            const hours = Math.floor(minutes / 60);
            const mins = minutes % 60;
            return `${hours.toString().padStart(2, '0')}:${mins.toString().padStart(2, '0')}`;
        };

        const slots: string[] = [];
        const duration = schedule.appointment.duration || 60;
        const startMin = toMin(dayEntry.start_time);
        const endMin = toMin(dayEntry.end_time);

        for (let cur = startMin; cur < endMin; cur += duration) {
            const slotEndMin = cur + duration;
            if (slotEndMin > endMin) break;

            const startTime = minutesToTime(cur);
            const endTime = minutesToTime(slotEndMin);
            slots.push(`${startTime}-${endTime}`);
        }

        return slots;
    }, [callbackData.date, appointmentHours, schedule.appointment.duration]);

    const fetchBookedSlots = useCallback(async (date: string) => {
        setLoadingSlots(true);
        try {
            const response = await axios.get(route('appointment.public.booked-slots', {
                userSlug,
                encryptedId: schedule.appointment.encrypted_id,
                date,
            }));
            setBookedSlots(response.data.bookedSlots || []);
        } catch {
            setBookedSlots([]);
        } finally {
            setLoadingSlots(false);
        }
    }, [userSlug, schedule.appointment.encrypted_id]);

    const isCallbackDateDayOff = useMemo(() => {
        if (!callbackData.date || !appointmentHours || !Array.isArray(appointmentHours)) {
            return false;
        }

        const selectedDate = new Date(callbackData.date);
        const dayNames = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
        const dayName = dayNames[selectedDate.getDay()];

        const entry = appointmentHours.find(h => h.day_name === dayName);
        const isDayOff = !!entry?.day_off;

        return isDayOff;
    }, [callbackData.date, appointmentHours]);


    useEffect(() => {
        if (callbackData.date && !isCallbackDateDayOff) {
            setCallbackData('start_time', '');
            setCallbackData('end_time', '');
            fetchBookedSlots(callbackData.date);
        } else {
            setBookedSlots([]);
        }
    }, [callbackData.date, isCallbackDateDayOff, fetchBookedSlots]);

    const handleCallback = (e: React.FormEvent) => {
        e.preventDefault();

        postCallback(route('appointment.public.callback', { userSlug, uniqueId: schedule.unique_id }), {
            onSuccess: () => {
                setCallbackData({ date: '', start_time: '', end_time: '', reason: '' });
                setShowCallback(false);
                toast.success(t('Callback appointment requested successfully!'));
            }
        });
    };

    const handleCancel = (e: React.FormEvent) => {
        e.preventDefault();
        postCancel(route('appointment.public.cancel', { userSlug, uniqueId: schedule.unique_id }), {
            onSuccess: () => {
                setCancelData({ reason: '' });
                toast.success(t('Appointment cancelled successfully!'));
            }
        });
    };

    const handleCancelCallback = (callbackId: number) => {
        postCancelCallback(route('appointment.public.cancel-callback', { userSlug, uniqueId: schedule.unique_id, callbackId }), {
            onSuccess: () => {
                setCancelCallbackData({ reason: '' });
                setShowCancelCallbackForm(null);
                toast.success(t('Callback appointment cancelled successfully!'));
            }
        });
    };

    return (
        <PublicLayout title={t('Search Results')}>
            <style dangerouslySetInnerHTML={{ __html: datePickerStyles }} />
            {/* Hero Section */}
            <section className="bg-gradient-to-br from-blue-50 dark:from-blue-950/40 to-indigo-100 dark:to-indigo-950/40 py-20">
                <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
                    <div className="w-20 h-20 bg-blue-600 rounded-full flex items-center justify-center mx-auto mb-6 shadow-lg">
                        <Calendar className="w-10 h-10 text-white" />
                    </div>
                    <h1 className="text-5xl font-bold text-gray-900 dark:text-slate-100 mb-6">
                        {t('Your')} <span className="text-blue-600 dark:text-blue-300">{t('Appointment')}</span>
                    </h1>
                    <p className="text-xl text-gray-600 dark:text-slate-300 mb-8">
                        {t('Here are the details of your scheduled appointment. You can manage your booking below.')}
                    </p>
                    <div className="inline-flex items-center bg-white dark:bg-card rounded-full px-6 py-3 shadow-md">
                        <span className="text-lg font-bold text-blue-600 dark:text-blue-300">{schedule.unique_id}</span>
                    </div>
                </div>
            </section>

            {/* Appointment Details Section */}
            <section className="py-16 bg-white dark:bg-card">
                <div className="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div className="bg-white dark:bg-card rounded-2xl shadow-xl border border-gray-100 dark:border-white/10 overflow-hidden">
                        <div className="bg-gradient-to-r from-gray-900 to-gray-800 px-8 py-6 text-center">
                            <h2 className="text-2xl font-bold text-white">{t('Appointment Details')}</h2>
                        </div>

                        <div className="p-6 space-y-3">
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div className="bg-blue-50 dark:bg-blue-950/40 rounded-xl p-4 space-y-2">
                                    <div className="flex items-center gap-2 mb-3">
                                        <Calendar className="h-5 w-5 text-blue-600 dark:text-blue-300" />
                                        <h3 className="text-sm font-semibold text-blue-700 dark:text-blue-300 uppercase tracking-wide">{t('Date & Time')}</h3>
                                    </div>
                                    <div className="flex justify-between text-sm">
                                        <span className="text-gray-500 dark:text-slate-400">{t('Date')}</span>
                                        <span className="font-medium text-gray-900 dark:text-slate-100">{formatDate(schedule.date, pageProps)}</span>
                                    </div>
                                    <div className="flex justify-between text-sm">
                                        <span className="text-gray-500 dark:text-slate-400">{t('Time')}</span>
                                        <span className="font-medium text-gray-900 dark:text-slate-100">{formatTime(schedule.start_time, pageProps)} - {formatTime(schedule.end_time, pageProps)}</span>
                                    </div>
                                </div>

                                <div className="bg-green-50 dark:bg-green-950/40 rounded-xl p-4 space-y-2">
                                    <div className="flex items-center gap-2 mb-3">
                                        <User className="h-5 w-5 text-green-600 dark:text-green-300" />
                                        <h3 className="text-sm font-semibold text-green-700 dark:text-green-300 uppercase tracking-wide">{t('Contact Information')}</h3>
                                    </div>
                                    <div className="flex justify-between text-sm">
                                        <span className="text-gray-500 dark:text-slate-400">{t('Name')}</span>
                                        <span className="font-medium text-gray-900 dark:text-slate-100">{schedule.name}</span>
                                    </div>
                                    <div className="flex justify-between text-sm">
                                        <span className="text-gray-500 dark:text-slate-400">{t('Email')}</span>
                                        <span className="font-medium text-gray-900 dark:text-slate-100">{schedule.email}</span>
                                    </div>
                                    {schedule.phone && (
                                        <div className="flex justify-between text-sm">
                                            <span className="text-gray-500 dark:text-slate-400">{t('Phone')}</span>
                                            <span className="font-medium text-gray-900 dark:text-slate-100">{schedule.phone}</span>
                                        </div>
                                    )}
                                </div>
                            </div>

                            <div className="bg-gray-50 dark:bg-white/5 rounded-xl p-4 flex items-center justify-between">
                                <div className="flex items-center gap-2">
                                    <CalendarCheck className="h-5 w-5 text-gray-500 dark:text-slate-400" />
                                    <span className="text-sm text-gray-500 dark:text-slate-400">{t('Appointment Type')}</span>
                                </div>
                                <span className="text-sm font-semibold text-blue-600 dark:text-blue-300">{schedule.appointment.appointment_name || '-'}</span>
                            </div>

                            <div className="bg-gray-50 dark:bg-white/5 rounded-xl p-4 flex items-center justify-between">
                                <div className="flex items-center gap-2">
                                    <Clock className="h-5 w-5 text-gray-500 dark:text-slate-400" />
                                    <span className="text-sm text-gray-500 dark:text-slate-400">{t('Status')}</span>
                                </div>
                                <span className={`px-3 py-1 text-xs font-semibold rounded-full ${SCHEDULE_STATUS_CONFIG[schedule.status]?.cls ?? SCHEDULE_STATUS_CONFIG.pending.cls}`}>
                                    {t(SCHEDULE_STATUS_CONFIG[schedule.status]?.label ?? 'Pending')}
                                </span>
                            </div>

                            {/* Questions & Answers */}
                            {schedule.questions && Object.keys(schedule.questions).length > 0 && (
                                <div className="bg-gray-50 dark:bg-white/5 rounded-xl overflow-hidden">
                                    <button
                                        type="button"
                                        onClick={() => setShowQuestions(!showQuestions)}
                                        className="w-full flex items-center justify-between px-4 py-3 text-sm font-semibold text-gray-600 dark:text-slate-300 hover:bg-gray-100 dark:hover:bg-white/5 transition-colors"
                                    >
                                        <div className="flex items-center gap-2">
                                            <CalendarCheck className="h-4 w-4 text-gray-500 dark:text-slate-400" />
                                            <span className="uppercase tracking-wide">{t('Additional Information')}</span>
                                        </div>
                                        {showQuestions ? <ChevronUp className="h-4 w-4" /> : <ChevronDown className="h-4 w-4" />}
                                    </button>
                                    {showQuestions && (
                                        <div className="px-4 pb-3 space-y-2 border-t border-gray-200 dark:border-white/10">
                                            {Object.entries(schedule.questions).map(([question, answer]) => (
                                                <div key={question} className="flex justify-between text-sm pt-2">
                                                    <span className="text-gray-500 dark:text-slate-400">{question}</span>
                                                    <span className="font-medium text-gray-900 dark:text-slate-100 text-right max-w-[60%]">{answer}</span>
                                                </div>
                                            ))}
                                        </div>
                                    )}
                                </div>
                            )}

                            {/* Callback Appointment - Show only if status is complete */}
                            {canRequestCallback && (
                                <div className="space-y-3">
                                    <button
                                        type="button"
                                        onClick={() => setShowCallback(!showCallback)}
                                        className="w-full flex items-center justify-between px-4 py-3 bg-blue-50 dark:bg-blue-950/40 border border-blue-200 dark:border-blue-800/60 rounded-xl text-sm font-semibold text-blue-700 dark:text-blue-300 hover:bg-blue-100 dark:hover:bg-blue-950/40 transition-colors"
                                    >
                                        <div className="flex items-center gap-2">
                                            <Clock className="h-4 w-4" />
                                            {t('Request Callback Appointment')}
                                        </div>
                                        <span className="text-blue-700 dark:text-blue-300">{showCallback ? <ChevronUp className="h-4 w-4" /> : <ChevronDown className="h-4 w-4" />}</span>
                                    </button>

                                    {showCallback && (
                                        <div className="border border-blue-200 dark:border-blue-800/60 rounded-xl p-4 space-y-4">
                                            <form onSubmit={handleCallback} className="space-y-4">
                                                <div>
                                                    <Label htmlFor="callback_date" className="text-sm font-medium text-gray-700 dark:text-slate-300 mb-1 block">{t('Preferred Date')}</Label>
                                                    <DatePicker
                                                        id="callback_date"
                                                        selected={callbackData.date ? new Date(callbackData.date) : null}
                                                        onChange={(date: Date | null) => {
                                                            if (date) {
                                                                const y = date.getFullYear();
                                                                const m = String(date.getMonth() + 1).padStart(2, '0');
                                                                const d = String(date.getDate()).padStart(2, '0');
                                                                setCallbackData('date', `${y}-${m}-${d}`);
                                                            }
                                                        }}
                                                        filterDate={isDateAllowed}
                                                        minDate={new Date()}
                                                        placeholderText={t('Select a date')}
                                                        dateFormat="dd/MM/yyyy"
                                                        wrapperClassName="w-full"
                                                        className="w-full mt-1 px-3 py-2 border border-gray-300 dark:border-white/10 rounded-md text-sm focus:outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500"
                                                        required
                                                    />
                                                    {allowedWeekDays.length > 0 && (
                                                        <p className="text-xs text-gray-500 dark:text-slate-400 mt-1">
                                                            {t('Available on')}: {allowedWeekDays.map(day =>
                                                                [t('Sunday'), t('Monday'), t('Tuesday'), t('Wednesday'), t('Thursday'), t('Friday'), t('Saturday')][day]
                                                            ).join(', ')}
                                                        </p>
                                                    )}
                                                    {callbackErrors.date && <p className="text-red-500 text-sm mt-1">{callbackErrors.date}</p>}
                                                </div>

                                                {!callbackData.date && (
                                                    <div className="bg-blue-50 dark:bg-blue-950/40 border border-blue-200 dark:border-blue-800/60 rounded-lg p-3 flex items-center gap-2">
                                                        <Calendar className="h-4 w-4 text-blue-600 dark:text-blue-300 shrink-0" />
                                                        <p className="text-blue-600 dark:text-blue-300 text-sm">{t('Please select a date first to see available time slots')}</p>
                                                    </div>
                                                )}

                                                {isCallbackDateDayOff && callbackData.date && (
                                                    <div className="bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800/60 rounded-lg p-3 flex items-center gap-2">
                                                        <AlertTriangle className="h-4 w-4 text-red-600 dark:text-red-300 shrink-0" />
                                                        <p className="text-red-600 dark:text-red-300 text-sm">{t('This day is off. Please select a different date.')}</p>
                                                    </div>
                                                )}

                                                {callbackData.date && !isCallbackDateDayOff && appointmentHours.length === 0 && (
                                                    <div className="bg-yellow-50 dark:bg-yellow-950/40 border border-yellow-200 dark:border-yellow-800/60 rounded-lg p-3 flex items-center gap-2">
                                                        <AlertTriangle className="h-4 w-4 text-yellow-600 dark:text-yellow-300 shrink-0" />
                                                        <p className="text-yellow-700 dark:text-yellow-300 text-sm">{t('Appointment hours are not configured. Please contact the administrator.')}</p>
                                                    </div>
                                                )}

                                                {callbackData.date && !isCallbackDateDayOff && appointmentHours.length > 0 && (
                                                    <div>
                                                        <div className="flex items-center gap-2 mb-3">
                                                            <Clock className="h-4 w-4 text-blue-600 dark:text-blue-300" />
                                                            <span className="text-sm font-semibold text-blue-600 dark:text-blue-300">{t('Select Time Slot')}</span>
                                                            {loadingSlots && <span className="text-xs text-gray-500 dark:text-slate-400">{t('Loading slots...')}</span>}
                                                        </div>

                                                        <div className="grid grid-cols-2 md:grid-cols-4 gap-2">
                                                            {generateTimeSlots.map((slot) => {
                                                                const [start, end] = slot.split('-');

                                                                const isBooked = bookedSlots.some(booked => {
                                                                    const [bs, be] = booked.split('-');
                                                                    return toMin(start) < toMin(be) && toMin(end) > toMin(bs);
                                                                });

                                                                const isSelected = callbackData.start_time === start && callbackData.end_time === end;
                                                                const isDisabled = isBooked || loadingSlots;

                                                                return (
                                                                    <button
                                                                        key={slot}
                                                                        type="button"
                                                                        disabled={isDisabled}
                                                                        onClick={() => !isDisabled && (setCallbackData('start_time', start), setCallbackData('end_time', end))}
                                                                        className={`p-2 text-sm border rounded-lg transition-colors ${isSelected ? 'bg-blue-600 text-white border-blue-600' : isBooked ? 'bg-red-100 dark:bg-red-950/40 text-red-600 dark:text-red-300 border-red-300 dark:border-red-800/60 cursor-not-allowed' : 'bg-white dark:bg-card text-gray-700 dark:text-slate-300 border-gray-300 dark:border-white/10 hover:border-blue-300 dark:hover:border-blue-800/60'}`}
                                                                    >
                                                                        {slot}
                                                                    </button>
                                                                );
                                                            })}
                                                        </div>
                                                        {callbackErrors.start_time && <p className="text-red-500 text-sm mt-1">{callbackErrors.start_time}</p>}
                                                        {callbackErrors.end_time && <p className="text-red-500 text-sm mt-1">{callbackErrors.end_time}</p>}
                                                    </div>
                                                )}

                                                <div>
                                                    <Label htmlFor="callback_reason" className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Reason for Callback')}</Label>
                                                    <Textarea
                                                        id="callback_reason"
                                                        value={callbackData.reason}
                                                        onChange={(e) => setCallbackData('reason', e.target.value)}
                                                        placeholder={t('Enter reason for callback...')}
                                                        className="mt-1 border-gray-300 dark:border-white/10 focus:border-blue-500 focus:ring-blue-500"
                                                        rows={3}
                                                        required
                                                    />
                                                    {callbackErrors.reason && <p className="text-red-500 text-sm mt-1">{callbackErrors.reason}</p>}
                                                </div>

                                                <div className="flex justify-end">
                                                    <Button
                                                        type="submit"
                                                        disabled={callbackProcessing || !callbackData.start_time}
                                                        className="bg-gradient-to-r from-blue-600 to-blue-700 hover:from-blue-700 hover:to-blue-800 text-white px-6 py-2 rounded-xl font-semibold"
                                                    >
                                                        {callbackProcessing ? t('Submitting...') : t('Request Callback')}
                                                    </Button>
                                                </div>
                                            </form>
                                        </div>
                                    )}
                                </div>
                            )}

                            {/* Callback Details - show all */}
                            {callbacks.length > 0 && (
                                <div className="space-y-2">
                                    {callbacks.map((cb, index) => (
                                        <div key={cb.id} className="border border-blue-200 dark:border-blue-800/60 rounded-xl overflow-hidden">
                                            <button
                                                type="button"
                                                onClick={() => toggleCallback(cb.id)}
                                                className="w-full flex items-center justify-between px-4 py-3 text-sm hover:bg-blue-50 dark:hover:bg-blue-950/40 transition-colors"
                                            >
                                                <div className="flex items-center gap-2">
                                                    <Clock className="h-4 w-4 text-blue-600 dark:text-blue-300" />
                                                    <span className="font-semibold text-blue-700 dark:text-blue-300">
                                                        {t('Callback')} {callbacks.length > 1 ? `(${formatDate(cb.date)})` : t('Callback Appointment')}
                                                    </span>
                                                </div>
                                                <div className="flex items-center gap-2">
                                                    <span className={`px-3 py-1 text-xs font-semibold rounded-full ${SCHEDULE_STATUS_CONFIG[cb.status]?.cls ?? SCHEDULE_STATUS_CONFIG.pending.cls}`}>
                                                        {t(SCHEDULE_STATUS_CONFIG[cb.status]?.label ?? 'Pending')}
                                                    </span>
                                                    {expandedCallbacks[cb.id] ? <ChevronUp className="h-4 w-4 text-blue-600 dark:text-blue-300" /> : <ChevronDown className="h-4 w-4 text-blue-600 dark:text-blue-300" />}
                                                </div>
                                            </button>
                                            {expandedCallbacks[cb.id] && (
                                                <div className="px-4 pb-3 space-y-2 border-t border-blue-100 dark:border-blue-800/60">
                                                    <div className="flex justify-between text-sm pt-2">
                                                        <span className="text-gray-500 dark:text-slate-400">{t('Date')}</span>
                                                        <span className="font-medium text-gray-900 dark:text-slate-100">{formatDate(cb.date, pageProps)}</span>
                                                    </div>
                                                    <div className="flex justify-between text-sm">
                                                        <span className="text-gray-500 dark:text-slate-400">{t('Time')}</span>
                                                        <span className="font-medium text-gray-900 dark:text-slate-100">{formatTime(cb.start_time, pageProps)} - {formatTime(cb.end_time, pageProps)}</span>
                                                    </div>
                                                    {cb.reason && (
                                                        <div className="flex justify-between text-sm">
                                                            <span className="text-gray-500 dark:text-slate-400">{t('Reason')}</span>
                                                            <span className="font-medium text-gray-900 dark:text-slate-100 text-right max-w-[60%]">{cb.reason}</span>
                                                        </div>
                                                    )}
                                                    {cb.cancel_description && (
                                                        <div className="flex justify-between text-sm">
                                                            <span className="text-gray-500 dark:text-slate-400">{t('Cancel Reason')}</span>
                                                            <span className="font-medium text-gray-900 dark:text-slate-100 text-right max-w-[60%]">{cb.cancel_description}</span>
                                                        </div>
                                                    )}
                                                    {(cb.status === 'pending' || cb.status === 'approved') && (
                                                        <div className="pt-2 space-y-2">
                                                            {showCancelCallbackForm !== cb.id ? (
                                                                <div className="flex justify-end">
                                                                    <Button
                                                                        type="button"
                                                                        onClick={() => setShowCancelCallbackForm(cb.id)}
                                                                        className="bg-gradient-to-r from-red-600 to-red-700 hover:from-red-700 hover:to-red-800 text-white px-4 py-2 text-sm rounded-xl font-semibold"
                                                                    >
                                                                        {t('Cancel Callback')}
                                                                    </Button>
                                                                </div>
                                                            ) : (
                                                                <div className="border border-red-200 dark:border-red-800/60 rounded-xl p-3 space-y-2">
                                                                    <div className="flex items-center gap-2">
                                                                        <AlertTriangle className="h-4 w-4 text-red-600 dark:text-red-300" />
                                                                        <span className="text-sm font-semibold text-red-600 dark:text-red-300">{t('Cancel Callback')}</span>
                                                                    </div>
                                                                    <div>
                                                                        <Label htmlFor={`cancel_callback_reason_${cb.id}`} className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Reason for Cancellation')}</Label>
                                                                        <Textarea
                                                                            id={`cancel_callback_reason_${cb.id}`}
                                                                            value={cancelCallbackData.reason}
                                                                            onChange={(e) => setCancelCallbackData('reason', e.target.value)}
                                                                            placeholder={t('Enter reason for cancellation...')}
                                                                            className="mt-1 border-gray-300 dark:border-white/10 focus:border-blue-500 focus:ring-blue-500"
                                                                            rows={3}
                                                                            required
                                                                        />
                                                                        {cancelCallbackErrors.reason && <p className="text-red-500 text-sm mt-1">{cancelCallbackErrors.reason}</p>}
                                                                    </div>
                                                                    <div className="flex justify-end gap-2">
                                                                        <Button
                                                                            type="button"
                                                                            onClick={() => setShowCancelCallbackForm(null)}
                                                                            className="bg-gray-100 dark:bg-white/5 hover:bg-gray-200 dark:hover:bg-white/10 text-gray-700 dark:text-slate-300 px-4 py-2 text-sm rounded-xl font-semibold"
                                                                        >
                                                                            {t('Back')}
                                                                        </Button>
                                                                        <Button
                                                                            type="button"
                                                                            disabled={cancelCallbackProcessing}
                                                                            onClick={() => handleCancelCallback(cb.id)}
                                                                            className="bg-gradient-to-r from-red-600 to-red-700 hover:from-red-700 hover:to-red-800 text-white px-4 py-2 text-sm rounded-xl font-semibold"
                                                                        >
                                                                            {cancelCallbackProcessing ? t('Cancelling...') : t('Confirm Cancel')}
                                                                        </Button>
                                                                    </div>
                                                                </div>
                                                            )}
                                                        </div>
                                                    )}
                                                </div>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            )}

                            {/* Cancel Reason - show when cancelled */}
                            {schedule.status === 'cancel' && schedule.cancel_description && (
                                <div className="bg-gray-50 dark:bg-white/5 rounded-xl p-4 space-y-1">
                                    <div className="flex items-center gap-2 mb-2">
                                        <AlertTriangle className="h-4 w-4 text-gray-500 dark:text-slate-400" />
                                        <span className="text-sm font-semibold text-gray-600 dark:text-slate-300">{t('Cancellation Reason')}</span>
                                    </div>
                                    <p className="text-sm text-gray-700 dark:text-slate-300">{schedule.cancel_description}</p>
                                </div>
                            )}

                            {/* Cancel Form - Show only if status is pending or approved */}
                            {(schedule.status === 'pending' || schedule.status === 'approved') && (
                                <div className="space-y-2">
                                    {!showCancelForm ? (
                                        <div className="flex justify-end">
                                            <Button
                                                type="button"
                                                onClick={() => setShowCancelForm(true)}
                                                className="bg-gradient-to-r from-red-600 to-red-700 hover:from-red-700 hover:to-red-800 text-white px-4 py-2 text-sm rounded-xl font-semibold"
                                            >
                                                {t('Cancel Appointment')}
                                            </Button>
                                        </div>
                                    ) : (
                                        <div className="border border-red-200 dark:border-red-800/60 rounded-xl p-4 space-y-3">
                                            <div className="flex items-center gap-2">
                                                <AlertTriangle className="h-4 w-4 text-red-600 dark:text-red-300" />
                                                <h3 className="text-sm font-semibold text-red-600 dark:text-red-300">{t('Cancel Appointment')}</h3>
                                            </div>
                                            <form onSubmit={handleCancel} className="space-y-3">
                                                <div>
                                                    <Label htmlFor="cancel_reason" className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Reason for Cancellation')}</Label>
                                                    <Textarea
                                                        id="cancel_reason"
                                                        value={cancelData.reason}
                                                        onChange={(e) => setCancelData('reason', e.target.value)}
                                                        placeholder={t('Enter reason for cancellation...')}
                                                        className="mt-1 border-gray-300 dark:border-white/10 focus:border-blue-500 focus:ring-blue-500"
                                                        rows={3}
                                                        required
                                                    />
                                                    {cancelErrors.reason && <p className="text-red-500 text-sm mt-1">{cancelErrors.reason}</p>}
                                                </div>
                                                <div className="flex justify-end gap-2">
                                                    <Button
                                                        type="button"
                                                        onClick={() => setShowCancelForm(false)}
                                                        className="bg-gray-100 dark:bg-white/5 hover:bg-gray-200 dark:hover:bg-white/10 text-gray-700 dark:text-slate-300 px-4 py-2 text-sm rounded-xl font-semibold"
                                                    >
                                                        {t('Back')}
                                                    </Button>
                                                    <Button type="submit" disabled={cancelProcessing} className="bg-gradient-to-r from-red-600 to-red-700 hover:from-red-700 hover:to-red-800 text-white px-6 py-2 rounded-xl font-semibold">
                                                        {cancelProcessing ? t('Submitting...') : t('Confirm Cancel')}
                                                    </Button>
                                                </div>
                                            </form>
                                        </div>
                                    )}
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
