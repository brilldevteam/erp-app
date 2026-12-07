import { PaginatedData, AuthContext } from '@/types/common';

export interface Schedule {
    id: number;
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
    appointment_id: number;
    appointment: { id: number; appointment_name: string; appointment_type: string };
    user?: { id: number; name: string };
}

export interface User {
    id: number;
    name: string;
}

export interface AppointmentForm {
    id: number;
    appointment_name: string;
}

export interface SchedulesIndexProps {
    schedules: PaginatedData<Schedule>;
    users: User[];
    appointmentForms: AppointmentForm[];
    auth: AuthContext;
    [key: string]: unknown;
}

export interface ViewProps {
    schedule: Schedule;
    users: User[];
    onClose: () => void;
    auth?: AuthContext;
}
