import { useState, useMemo, useEffect, useCallback } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import axios from 'axios';
import { useTranslation } from 'react-i18next';
import { useFormFields } from '@/hooks/useFormFields';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Checkbox } from '@/components/ui/checkbox';
import { PhoneInputComponent } from '@/components/ui/phone-input';
import { Calendar, Clock, User, FileText, AlertTriangle } from 'lucide-react';
import DatePicker from 'react-datepicker';
import 'react-datepicker/dist/react-datepicker.css';
import PublicLayout from './components/PublicLayout';

// Custom DatePicker styles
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

interface BookProps {
    appointment: {
        id: number;
        appointment_name: string;
        appointment_type: string;
        duration: number;
        week_day: string[] | null;
        phone_enable: boolean;
    };
    questions: Array<{
        id: number;
        question_name: string;
        question_type: string;
        available_answers: string;
        required_answer: boolean;
    }>;
    appointmentHours?: Array<{
        day_name: string;
        start_time: string;
        end_time: string;
        day_off: boolean;
    }>;
    encryptedId: string;
}

interface SharedProps {
    userSlug: string;
    [key: string]: unknown;
}

export default function Book({ appointment, questions, appointmentHours = [], encryptedId }: BookProps) {
    const { t } = useTranslation();
    const { userSlug } = usePage<SharedProps>().props;

    const [bookedSlots, setBookedSlots] = useState<string[]>([]);
    const tawktoFields = useFormFields('getIntegrationFields', {}, () => { }, {}, 'create', t, 'Appointment');
    const [loadingSlots, setLoadingSlots] = useState(false);
    const [questionErrors, setQuestionErrors] = useState<{ [key: number]: string }>({});

    const { data, setData, post, processing, errors } = useForm({
        name: '',
        email: '',
        phone: '',
        date: '',
        start_time: '',
        end_time: '',
        questions: {} as Record<number, string>,
    });

    const setAnswer = (id: number, value: string) => {
        setData('questions', { ...data.questions, [id]: value });
        setQuestionErrors(prev => { const e = { ...prev }; delete e[id]; return e; });
    };

    const toMin = (time: string): number => {
        const [h, m] = time.split(':').map(Number);
        return h * 60 + m;
    };

    const allowedWeekDays = useMemo(() => {
        const dayMap: Record<string, number> = { sunday: 0, monday: 1, tuesday: 2, wednesday: 3, thursday: 4, friday: 5, saturday: 6 };
        return (appointment.week_day ?? [])
            .map((day: string) => dayMap[day.toLowerCase()])
            .filter((d): d is number => d !== undefined);
    }, [appointment.week_day]);

    const isDateAllowed = (date: Date) => {
        if (allowedWeekDays.length === 0) {
            return true;
        }
        const dayOfWeek = date.getDay();
        const allowed = allowedWeekDays.includes(dayOfWeek);
        return allowed;
    };

    const generateTimeSlots = useMemo(() => {
        if (!data.date || !appointmentHours || !Array.isArray(appointmentHours)) {
            return [];
        }

        const selectedDate = new Date(data.date);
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
        const duration = appointment.duration || 60;
        const startMinutes = toMin(dayEntry.start_time);
        const endMinutes = toMin(dayEntry.end_time);

        for (let currentMinutes = startMinutes; currentMinutes < endMinutes; currentMinutes += duration) {
            const slotEndMinutes = currentMinutes + duration;
            if (slotEndMinutes > endMinutes) break;

            const startTime = minutesToTime(currentMinutes);
            const endTime = minutesToTime(slotEndMinutes);
            slots.push(`${startTime}-${endTime}`);
        }

        return slots;
    }, [appointment.duration, data.date, appointmentHours]);

    const fetchBookedSlots = useCallback(async (date: string) => {
        setLoadingSlots(true);
        try {
            const response = await axios.get(route('appointment.public.booked-slots', { userSlug, encryptedId, date }));
            setBookedSlots(response.data.bookedSlots || []);
        } catch (error) {
            setBookedSlots([]);
        } finally {
            setLoadingSlots(false);
        }
    }, [userSlug, encryptedId]);

    const isSelectedDateDayOff = useMemo(() => {
        if (!data.date || !appointmentHours || !Array.isArray(appointmentHours)) {
            return false;
        }

        const selectedDate = new Date(data.date);
        const dayNames = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
        const dayName = dayNames[selectedDate.getDay()];

        const dayOffEntry = appointmentHours.find(hour => hour.day_name === dayName);
        const isDayOff = !!dayOffEntry?.day_off;

        return isDayOff;
    }, [data.date, appointmentHours]);

    useEffect(() => {
        if (data.date && !isSelectedDateDayOff) {
            fetchBookedSlots(data.date);
        } else {
            setBookedSlots([]);
        }
    }, [data.date, isSelectedDateDayOff, fetchBookedSlots]);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        if (isSelectedDateDayOff) {
            alert(t('This day is off. Please select a different date.'));
            return;
        }

        // Validate required questions
        const requiredQuestions = questions.filter(q => q.required_answer);
        const newQuestionErrors: { [key: number]: string } = {};

        for (const question of requiredQuestions) {
            const answer = data.questions[question.id];
            if (!answer || answer.trim() === '') {
                newQuestionErrors[question.id] = `${question.question_name} is required`;
            }
        }

        setQuestionErrors(newQuestionErrors);

        if (Object.keys(newQuestionErrors).length > 0) {
            return;
        }

        post(route('appointment.public.store', { userSlug, encryptedId }));
    };

    return (
        <PublicLayout
            title={`${t('Book')} ${appointment.appointment_name}`}
        >
            <style dangerouslySetInnerHTML={{ __html: datePickerStyles }} />

            {/* Hero Section */}
            <section className="bg-gradient-to-br from-blue-50 dark:from-blue-950/40 to-indigo-100 dark:to-indigo-950/40 py-10 sm:py-16 lg:py-20">
                <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 text-center">
                    <h1 className="text-3xl sm:text-4xl lg:text-5xl font-bold text-gray-900 dark:text-slate-100 mb-4 sm:mb-6">
                        {t('Book Your')} <span className="text-blue-600 dark:text-blue-300">{appointment.appointment_name}</span>
                    </h1>
                    <p className="text-base sm:text-xl text-gray-600 dark:text-slate-300 mb-6 sm:mb-8 max-w-3xl mx-auto">
                        {t('Schedule your consultation with our experts. Professional, reliable, and convenient booking system.')}
                    </p>
                    <div className="flex flex-wrap justify-center items-center gap-4 sm:gap-8 text-sm text-gray-500 dark:text-slate-400">
                        <div className="flex items-center gap-2">
                            <Clock className="h-5 w-5" />
                            {appointment.duration} {t('minutes')}
                        </div>
                        <div className="flex items-center gap-2">
                            <Calendar className="h-5 w-5" />
                            {t('Available weekdays')}
                        </div>
                        <div className="flex items-center gap-2">
                            <User className="h-5 w-5" />
                            {t('Professional consultation')}
                        </div>
                    </div>
                </div>
            </section>

            {/* Booking Form Section */}
            <section className="py-8 sm:py-12 lg:py-16 bg-white dark:bg-card">
                <div className="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
                    <div className="bg-white dark:bg-card rounded-2xl shadow-xl border border-gray-100 dark:border-white/10 overflow-hidden">
                        <div className="bg-gradient-to-r from-gray-900 to-gray-800 px-4 py-6 sm:px-8 sm:py-8 text-center">
                            <h2 className="text-xl sm:text-3xl font-bold text-white mb-2">{t('Book Your Appointment')}</h2>
                            <p className="text-gray-300 text-sm sm:text-base">{t('Fill out the form below to schedule your meeting')}</p>
                        </div>

                        <div className="p-4 sm:p-6 lg:p-8">
                            <form onSubmit={handleSubmit} className="space-y-8">
                                {/* Personal Information */}
                                <div>
                                    <div className="flex items-center mb-4">
                                        <User className="h-5 w-5 text-blue-600 dark:text-blue-300 mr-2" />
                                        <h3 className="text-lg font-semibold text-blue-600 dark:text-blue-300">{t('Personal Information')}</h3>
                                    </div>
                                    <div className="space-y-4">
                                        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                            <div>
                                                <Label htmlFor="name" className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Full Name')}</Label>
                                                <Input
                                                    id="name"
                                                    type="text"
                                                    value={data.name}
                                                    onChange={(e) => setData('name', e.target.value)}
                                                    placeholder={t('Enter your full name')}
                                                    className="mt-1 border-gray-300 dark:border-white/10 focus:border-blue-500 focus:ring-blue-500"
                                                    required
                                                />
                                                {errors.name && <p className="text-red-500 text-sm mt-1">{errors.name}</p>}
                                            </div>

                                            <div>
                                                <Label htmlFor="email" className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Email Address')}</Label>
                                                <Input
                                                    id="email"
                                                    type="email"
                                                    value={data.email}
                                                    onChange={(e) => setData('email', e.target.value)}
                                                    placeholder={t('Enter your email address')}
                                                    className="mt-1 border-gray-300 dark:border-white/10 focus:border-blue-500 focus:ring-blue-500"
                                                    required
                                                />
                                                {errors.email && <p className="text-red-500 text-sm mt-1">{errors.email}</p>}
                                            </div>
                                        </div>

                                        <div className={`grid grid-cols-1 ${appointment.phone_enable ? 'md:grid-cols-2' : 'md:grid-cols-1'} gap-6`}>
                                            {appointment.phone_enable && (
                                                <PhoneInputComponent
                                                    id="phone"
                                                    label={t('Phone Number')}
                                                    value={data.phone}
                                                    onChange={(value) => setData('phone', value)}
                                                    placeholder={t('Enter phone number')}
                                                    className="mt-1 border-gray-300 dark:border-white/10 focus:border-blue-500 focus:ring-blue-500"
                                                    error={errors.phone}
                                                    required
                                                />
                                            )}

                                            <div>
                                                <Label htmlFor="date" className="text-sm font-medium text-gray-700 dark:text-slate-300">{t('Preferred Date')}</Label>
                                                <DatePicker
                                                    id="date"
                                                    selected={data.date ? new Date(data.date) : null}
                                                    onChange={(date: Date | null) => {
                                                        if (date) {
                                                            const year = date.getFullYear();
                                                            const month = String(date.getMonth() + 1).padStart(2, '0');
                                                            const day = String(date.getDate()).padStart(2, '0');
                                                            setData(prev => ({ ...prev, date: `${year}-${month}-${day}`, start_time: '', end_time: '' }));
                                                        } else {
                                                            setData(prev => ({ ...prev, date: '', start_time: '', end_time: '' }));
                                                        }
                                                    }}
                                                    filterDate={isDateAllowed}
                                                    minDate={new Date()}
                                                    placeholderText={t('Select a date')}
                                                    dateFormat="dd/MM/yyyy"
                                                    className="mt-1"
                                                    required
                                                />
                                                {allowedWeekDays.length > 0 && (
                                                    <p className="text-xs text-gray-500 dark:text-slate-400 mt-1">
                                                        {t('Available on')}: {allowedWeekDays.map(day =>
                                                            [t('Sunday'), t('Monday'), t('Tuesday'), t('Wednesday'), t('Thursday'), t('Friday'), t('Saturday')][day]
                                                        ).join(', ')}
                                                    </p>
                                                )}
                                                {errors.date && <p className="text-red-500 text-sm mt-1">{errors.date}</p>}
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                {/* Time Selection */}
                                {!data.date && (
                                    <div className="bg-blue-50 dark:bg-blue-950/40 border border-blue-200 dark:border-blue-800/60 rounded-lg p-4 flex items-center gap-2">
                                        <Calendar className="h-4 w-4 text-blue-600 dark:text-blue-300 shrink-0" />
                                        <p className="text-blue-600 dark:text-blue-300 text-sm">{t('Please select a date first to see available time slots')}</p>
                                    </div>
                                )}

                                {isSelectedDateDayOff && data.date && (
                                    <div className="bg-red-50 dark:bg-red-950/40 border border-red-200 dark:border-red-800/60 rounded-lg p-4 flex items-center gap-2">
                                        <AlertTriangle className="text-red-600 dark:text-red-300 h-4 w-4 shrink-0" />
                                        <p className="text-red-600 dark:text-red-300 text-sm">{t('This day is off. Please select a different date.')}</p>
                                    </div>
                                )}

                                {data.date && !isSelectedDateDayOff && appointmentHours.length === 0 && (
                                    <div className="bg-yellow-50 dark:bg-yellow-950/40 border border-yellow-200 dark:border-yellow-800/60 rounded-lg p-4 flex items-center gap-2">
                                        <AlertTriangle className="h-4 w-4 text-yellow-600 dark:text-yellow-300 shrink-0" />
                                        <p className="text-yellow-700 dark:text-yellow-300 text-sm">{t('Appointment hours are not configured. Please contact the administrator.')}</p>
                                    </div>
                                )}

                                {data.date && !isSelectedDateDayOff && appointmentHours.length > 0 && (
                                    <div>
                                        <div className="flex items-center mb-4">
                                            <Clock className="h-5 w-5 text-blue-600 dark:text-blue-300 mr-2" />
                                            <h3 className="text-lg font-semibold text-blue-600 dark:text-blue-300">{t('Select Time Slot')}</h3>
                                            {loadingSlots && <span className="ml-2 text-sm text-gray-500 dark:text-slate-400">{t('Loading slots...')}</span>}
                                        </div>

                                        <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3">
                                            {generateTimeSlots.map((timeSlot) => {
                                                const [start, end] = timeSlot.split('-');

                                                const isBooked = bookedSlots.some(booked => {
                                                    const [bs, be] = booked.split('-');
                                                    return toMin(start) < toMin(be) && toMin(end) > toMin(bs);
                                                });

                                                const isSelected = data.start_time === start && data.end_time === end;
                                                const isDisabled = isBooked || loadingSlots;

                                                return (
                                                    <button
                                                        key={timeSlot}
                                                        type="button"
                                                        disabled={isDisabled}
                                                        onClick={() => {
                                                            if (!isDisabled) {
                                                                setData('start_time', start);
                                                                setData('end_time', end);
                                                            }
                                                        }}
                                                        className={`p-3 text-sm border rounded-lg transition-colors ${isSelected
                                                            ? 'bg-blue-600 text-white border-blue-600'
                                                            : isBooked
                                                                ? 'bg-red-100 dark:bg-red-950/40 text-red-600 dark:text-red-300 border-red-300 dark:border-red-800/60 cursor-not-allowed'
                                                                : 'bg-white dark:bg-card text-gray-700 dark:text-slate-300 border-gray-300 dark:border-white/10 hover:border-blue-300 dark:hover:border-blue-800/60'
                                                            }`}
                                                    >
                                                        {timeSlot}
                                                    </button>
                                                );
                                            })}
                                        </div>
                                        {(errors.start_time || errors.end_time) && (<p className="text-red-500 text-sm mt-1">{t('Please select a time slot')}</p>)}
                                    </div>
                                )}

                                {/* Additional Information */}
                                {questions.length > 0 && (
                                    <div>
                                        <div className="flex items-center mb-4">
                                            <FileText className="h-5 w-5 text-blue-600 dark:text-blue-300 mr-2" />
                                            <h3 className="text-lg font-semibold text-blue-600 dark:text-blue-300">{t('Additional Information')}</h3>
                                        </div>
                                        <div className="space-y-4">
                                            {questions.map((question) => {
                                                let options: string[] = [];
                                                try {
                                                    options = question.available_answers ? JSON.parse(question.available_answers) : [];
                                                } catch {
                                                    options = question.available_answers ? question.available_answers.split(',').map((opt: string) => opt.trim()) : [];
                                                }
                                                const type = question.question_type;
                                                const answer = data.questions[question.id] || '';

                                                return (
                                                    <div key={question.id}>
                                                        <Label className="text-sm font-medium text-gray-700 dark:text-slate-300" required={question.required_answer}>{question.question_name}</Label>

                                                        {type === '0' && (
                                                            <RadioGroup
                                                                value={answer}
                                                                onValueChange={(value) => setAnswer(question.id, value)}
                                                                direction="vertical"
                                                                className="mt-1"
                                                            >
                                                                {options.map((option, index) => (
                                                                    <div key={index} className="flex items-center space-x-2">
                                                                        <RadioGroupItem value={option} id={`${question.id}_${index}`} className="border-gray-300 dark:border-white/10" />
                                                                        <Label htmlFor={`${question.id}_${index}`} className="text-sm text-gray-700 dark:text-slate-300 cursor-pointer">{option}</Label>
                                                                    </div>
                                                                ))}
                                                            </RadioGroup>
                                                        )}

                                                        {type === '1' && (
                                                            <Select
                                                                value={answer}
                                                                onValueChange={(value) => setAnswer(question.id, value)}>
                                                                <SelectTrigger className="mt-1 border-gray-300 dark:border-white/10 focus:border-blue-500 focus:ring-blue-500">
                                                                    <SelectValue placeholder={t('Select an option')} />
                                                                </SelectTrigger>
                                                                <SelectContent>
                                                                    {options.map((option, index) => (
                                                                        <SelectItem key={index} value={option}>{option}</SelectItem>
                                                                    ))}
                                                                </SelectContent>
                                                            </Select>
                                                        )}

                                                        {type === '2' && (
                                                            <Input
                                                                type="text"
                                                                value={answer}
                                                                onChange={(e) => setAnswer(question.id, e.target.value)}
                                                                placeholder={t('Enter {{name}}', { name: question.question_name.toLowerCase() })}
                                                                className="mt-1 border-gray-300 dark:border-white/10 focus:border-blue-500 focus:ring-blue-500"
                                                                required={question.required_answer}
                                                            />
                                                        )}

                                                        {type === '3' && (
                                                            <div className="mt-1 space-y-2">
                                                                {options.map((option, index) => {
                                                                    const selected = answer ? answer.split(',') : [];
                                                                    return (
                                                                        <div key={index} className="flex items-center gap-2">
                                                                            <Checkbox
                                                                                id={`${question.id}_${index}`}
                                                                                checked={selected.includes(option)}
                                                                                onCheckedChange={(checked) => {
                                                                                    const next = checked ? [...selected, option] : selected.filter(o => o !== option);
                                                                                    setAnswer(question.id, next.join(','));
                                                                                }}
                                                                                className="border-gray-300 dark:border-white/10"
                                                                            />
                                                                            <Label htmlFor={`${question.id}_${index}`} className="text-sm text-gray-700 dark:text-slate-300 cursor-pointer">{option}</Label>
                                                                        </div>
                                                                    );
                                                                })}
                                                            </div>
                                                        )}

                                                        {questionErrors[question.id] && (<p className="text-red-500 text-sm mt-1">{questionErrors[question.id]}</p>)}
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    </div>
                                )}

                                {/* Action Buttons */}
                                <div className="flex flex-col sm:flex-row gap-3 sm:gap-4">
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        className="flex-1 bg-gradient-to-r from-blue-600 to-blue-700 hover:from-blue-700 hover:to-blue-800 text-white py-3 sm:py-4 text-base sm:text-lg font-semibold rounded-xl shadow-lg"
                                    >
                                        {processing ? t('Creating Appointment...') : t('Book Appointment')}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="flex-1 border-2 border-gray-300 dark:border-white/10 text-gray-700 dark:text-slate-300 py-3 sm:py-4 text-base sm:text-lg font-semibold rounded-xl hover:bg-gray-50 dark:hover:bg-white/5"
                                        onClick={() => {
                                            setData({
                                                name: '',
                                                email: '',
                                                phone: '',
                                                date: '',
                                                start_time: '',
                                                end_time: '',
                                                questions: {} as Record<number, string>,
                                            });
                                        }}
                                    >
                                        {t('Clear Form')}
                                    </Button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </section>

            {/* TawktoMessenger Integration */}
            {tawktoFields.map((field) => (
                <div key={field.id}>
                    {field.component}
                </div>
            ))}
        </PublicLayout>
    );
}
