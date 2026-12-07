import { PaginatedData, ModalState, AuthContext } from '@/types/common';

export const WEEK_DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as const;
export type WeekDay = typeof WEEK_DAYS[number];

export const DAY_MAP: Record<string, string> = {
    monday: 'Monday', tuesday: 'Tuesday', wednesday: 'Wednesday',
    thursday: 'Thursday', friday: 'Friday', saturday: 'Saturday', sunday: 'Sunday',
};

export const parseWeekDays = (value: unknown): string[] => {
    if (Array.isArray(value)) return value;
    try {
        let parsed = JSON.parse(value as string);
        if (typeof parsed === 'string') parsed = JSON.parse(parsed);
        return Array.isArray(parsed) ? parsed : [];
    } catch { return []; }
};

export const parseQuestionIds = (value: unknown): number[] => {
    if (Array.isArray(value)) return (value as unknown[]).map(Number);
    try { return (JSON.parse(value as string) ?? []).map(Number); } catch { return []; }
};

export interface Appointment {
    id: number;
    encrypted_id: string;
    appointment_name: string;
    appointment_type: string;
    week_day: string[];
    duration: number;
    phone_enabled: boolean;
    question_ids: number[];
    enabled: boolean;
    schedules_count: number;
    created_at: string;
}

export interface CreateAppointmentFormData {
    appointment_name: string;
    appointment_type: string;
    week_day: string[];
    duration: string;
    phone_enabled: boolean;
    question_ids: number[];
    enabled: boolean;
    redirect_to: string;
}

export interface EditAppointmentFormData {
    appointment_name: string;
    appointment_type: string;
    week_day: string[];
    duration: string;
    phone_enabled: boolean;
    question_ids: number[];
    enabled: boolean;
    redirect_to: string;
}

export interface AppointmentFilters {
    appointment_name: string;
    appointment_type: string;
    enabled: string;
}

export type PaginatedAppointments = PaginatedData<Appointment>;
export type AppointmentModalState = ModalState<Appointment>;

export interface AppointmentsIndexProps {
    appointments: PaginatedAppointments;
    allQuestions: { id: number; question_name: string }[];
    auth: AuthContext;
    [key: string]: unknown;
}

export interface ActiveFormsProps {
    appointments: Appointment[];
    allQuestions: { id: number; question_name: string }[];
    auth: AuthContext;
    [key: string]: unknown;
}

export interface CreatePageProps {
    questions: { id: number; question_name: string; required_answer: boolean }[];
    auth: AuthContext;
    [key: string]: unknown;
}

export interface EditPageProps {
    appointment: Appointment;
    questions: { id: number; question_name: string; required_answer: boolean }[];
    auth: AuthContext;
    [key: string]: unknown;
}

export interface ViewAppointmentProps {
    appointment: Appointment;
    allQuestions: { id: number; question_name: string }[];
    onClose: () => void;
}

export interface GanttItem {
    id: number;
    type?: 'schedule' | 'callback';
    unique_id: string;
    name: string;
    email: string;
    phone: string;
    date: string;
    start_time: string;
    end_time: string;
    status: string;
    questions: string;
    cancel_description: string;
    reason?: string;
    schedule_user_id?: number | null;
    appointment_id: number;
    appointment: { id: number; appointment_name: string; appointment_type: string };
    user?: { id: number; name: string };
}

export type CalendarEvent = GanttItem;

export interface CalendarPageProps {
    events: CalendarEvent[];
    appointmentForms: { id: number; appointment_name: string }[];
    users: { id: number; name: string }[];
    workingHours: Record<string, { start: number; end: number; day_off: boolean }>;
    auth: AuthContext;
    [key: string]: unknown;
}

