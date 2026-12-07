import { DialogContent, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useTranslation } from 'react-i18next';
import { Calendar, Clock, Phone, HelpCircle, ToggleLeft } from "lucide-react";
import { ViewAppointmentProps, DAY_MAP, parseWeekDays, parseQuestionIds } from './types';

export default function ViewAppointment({ appointment, allQuestions }: ViewAppointmentProps) {
    const { t } = useTranslation();
    const weekDays = parseWeekDays(appointment.week_day);
    const questionIds = parseQuestionIds(appointment.question_ids);

    const appointmentQuestions = questionIds
        .map(id => allQuestions.find(q => q.id === id))
        .filter(Boolean) as { id: number; question_name: string }[];

    const Row = ({ icon, label, children }: { icon: React.ReactNode; label: string; children: React.ReactNode }) => (
        <div className="flex items-start gap-3 py-2.5 border-b last:border-0">
            <div className="mt-0.5 text-muted-foreground shrink-0">{icon}</div>
            <span className="text-sm text-muted-foreground w-36 shrink-0">{label}</span>
            <div className="flex-1">{children}</div>
        </div>
    );

    return (
        <DialogContent className="max-w-lg">
            <DialogHeader>
                <DialogTitle>
                    {t('Appointment Details')}
                </DialogTitle>
            </DialogHeader>

            <div className="space-y-4 mt-2">

                {/* Basic Info */}
                <div className="rounded-lg border px-4 py-1">
                    <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wide py-2 border-b">
                        {t('Basic Information')}
                    </p>

                    <Row icon={<Calendar className="h-3.5 w-3.5" />} label={t('Appointment Name')}>
                        <span className="text-sm font-medium">{appointment.appointment_name}</span>
                    </Row>

                    <Row icon={<Calendar className="h-3.5 w-3.5" />} label={t('Type')}>
                        <span className={`px-2 py-0.5 rounded-full text-xs font-medium ${appointment.appointment_type === '0' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300'}`}>
                            {appointment.appointment_type === '0' ? t('Paid') : t('Free')}
                        </span>
                    </Row>

                    <Row icon={<Clock className="h-3.5 w-3.5" />} label={t('Duration')}>
                        <span className="text-sm">{appointment.duration} {t('Minutes')}</span>
                    </Row>

                    <Row icon={<ToggleLeft className="h-3.5 w-3.5" />} label={t('Status')}>
                        <span className={`px-2 py-0.5 rounded-full text-xs font-medium ${appointment.enabled ? 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300' : 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300'}`}>
                            {appointment.enabled ? t('Active') : t('Inactive')}
                        </span>
                    </Row>
                </div>

                {/* Schedule */}
                <div className="rounded-lg border px-4 py-1">
                    <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wide py-2 border-b">
                        {t('Schedule')}
                    </p>

                    <Row icon={<Calendar className="h-3.5 w-3.5" />} label={t('Available Days')}>
                        {weekDays.length > 0 ? (
                            <div className="flex flex-wrap gap-1">
                                {weekDays.map(day => (
                                    <span key={day} className="px-2 py-0.5 rounded-full text-xs font-medium bg-violet-100 text-violet-700 dark:bg-violet-900/40 dark:text-violet-300">
                                        {t(DAY_MAP[day] ?? day)}
                                    </span>
                                ))}
                            </div>
                        ) : (
                            <span className="text-sm text-muted-foreground">-</span>
                        )}
                    </Row>

                    <Row icon={<Phone className="h-3.5 w-3.5" />} label={t('Phone Enabled')}>
                        <span className={`px-2 py-0.5 rounded-full text-xs font-medium ${appointment.phone_enabled ? 'bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300' : 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300'}`}>
                            {appointment.phone_enabled ? t('Yes') : t('No')}
                        </span>
                    </Row>
                </div>

                {/* Questions */}
                <div className="rounded-lg border px-4 py-1">
                    <p className="text-xs font-semibold text-muted-foreground uppercase tracking-wide py-2 border-b">
                        {t('Questions')} {appointmentQuestions.length > 0 && (
                            <span className="ms-1 px-1.5 py-0.5 rounded-full text-xs bg-muted text-muted-foreground font-normal">
                                {appointmentQuestions.length}
                            </span>
                        )}
                    </p>

                    {appointmentQuestions.length > 0 ? (
                        <div className="py-2 space-y-1.5">
                            {appointmentQuestions.map((q, index) => (
                                <div key={q.id} className="flex items-center gap-2">
                                    <span className="text-xs text-muted-foreground w-5 text-right shrink-0">{index + 1}.</span>
                                    <span className="text-sm">{q.question_name}</span>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <div className="flex items-center gap-2 py-2.5">
                            <HelpCircle className="h-3.5 w-3.5 text-muted-foreground" />
                            <span className="text-sm text-muted-foreground">{t('No questions configured')}</span>
                        </div>
                    )}
                </div>

            </div>
        </DialogContent>
    );
}
