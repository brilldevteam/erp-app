import { PaginatedData, AuthContext } from '@/types/common';

export interface AppointmentCallback {
    id: number;
    unique_code: string;
    reason: string;
    cancel_description?: string | null;
    date: string;
    start_time: string;
    end_time: string;
    status: string;
    schedule: { name: string; email: string; phone: string; user_id?: number | null };
    appointment: { id: number; appointment_name: string; appointment_type: string };
    user?: { id: number; name: string };
}

export interface AppointmentForm {
    id: number;
    appointment_name: string;
}

export interface User {
    id: number;
    name: string;
}

export interface CallbacksIndexProps {
    callbacks: PaginatedData<AppointmentCallback>;
    appointmentForms: AppointmentForm[];
    users: User[];
    auth: AuthContext;
    [key: string]: unknown;
}

export interface ViewProps {
    callback: AppointmentCallback;
    users: User[];
    onClose: () => void;
    auth?: AuthContext;
}
