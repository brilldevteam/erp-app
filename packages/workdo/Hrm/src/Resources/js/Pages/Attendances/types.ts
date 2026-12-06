import { PaginatedData, ModalState, AuthContext } from '@/types/common';

export interface Employee {
    id: number;
    employee_id: string;
    user?: {
        id: number;
        name: string;
    };
    rate_per_hour?: number;
}

export interface Shift {
    id: number;
    shift_name: string;
}

export interface User {
    id: number;
    name: string;
    email: string;
}

export interface Attendance {
    id: number | null;
    employee_id: number;
    shift_id: number;
    date: string;
    clock_in: string | null;
    clock_out: string | null;
    break_hour: number;
    total_hour: number;
    overtime_hours: number;
    overtime_amount: number;
    status: 'present' | 'half_day' | 'absent';
    notes: string | null;
    is_late: boolean;
    is_early: boolean;
    is_pending: boolean;
    user?: User;
    employee?: Employee;
    shift?: Shift;
    created_at?: string;
}

export interface LeaveApplication {
    id: number;
    employee_id: number;
    start_date: string;
    end_date: string;
    status: string;
    is_half_day: boolean;
    half_day_type?: string;
    leave_type?: {
        id: number;
        name: string;
    };
    reason?: string;
    total_days?: number;
}

export interface Holiday {
    id: number;
    name: string;
    start_date: string;
    end_date: string;
    description?: string;
    is_paid?: boolean;
}

export interface CreateAttendanceFormData {
    employee_id: string;
    date: string;
    clock_in: string;
    clock_out: string;
    break_hour: string;
    notes: string;
}

export interface EditAttendanceFormData {
    employee_id: string;
    date: string;
    clock_in: string;
    clock_out: string;
    break_hour: string;
    notes: string;
}

export interface AttendanceFilters {
    search: string;
    status: string;
    employee_id: string;
    date_from: string;
    date_to: string;
}

export type PaginatedAttendances = PaginatedData<Attendance>;
export type AttendanceModalState = ModalState<Attendance>;

export interface AttendancesIndexProps {
    attendances: PaginatedAttendances;
    auth: AuthContext;
    employees: any[];
    shifts: any[];
    leaves: LeaveApplication[];
    holidays: Holiday[];
    workingDays: number[];
    [key: string]: unknown;
}

export interface CreateAttendanceProps {
    onSuccess: () => void;
}

export interface EditAttendanceProps {
    attendance: Attendance;
    onSuccess: () => void;
}

export interface AttendanceShowProps {
    attendance: Attendance;
    [key: string]: unknown;
}