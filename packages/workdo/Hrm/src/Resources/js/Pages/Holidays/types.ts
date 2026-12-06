import { PaginatedData, ModalState, AuthContext } from '@/types/common';



export interface Holiday {
    id: number;
    name: string;
    start_date: string;
    end_date: string;
    holiday_type_id: number;
    holiday_type?: { holiday_type: string };
    description?: string;
    is_paid: boolean; 
    created_at: string;
}

export interface CreateHolidayFormData {
    name: string;
    start_date: string;
    end_date: string;
    holiday_type_id: string;
    description: string;
    is_paid: boolean; 
}

export interface EditHolidayFormData {
    name: string;
    start_date: string;
    end_date: string;
    holiday_type_id: string;
    description: string;
    is_paid: boolean; 
}

export interface HolidayFilters {
    name: string;
    holiday_type_id: string;
    start_date: string;
    end_date: string;
    is_paid: string;
}

export type PaginatedHolidays = PaginatedData<Holiday>;
export type HolidayModalState = ModalState<Holiday>;

export interface HolidaysIndexProps {
    holidays: PaginatedHolidays;
    auth: AuthContext;
    holidaytypes: any[];
    [key: string]: unknown;
}

export interface CreateHolidayProps {
    onSuccess: () => void;
}

export interface EditHolidayProps {
    holiday: Holiday;
    onSuccess: () => void;
}

export interface HolidayShowProps {
    holiday: Holiday;
    [key: string]: unknown;
}

export interface CalendarHoliday {
    id: number;
    title: string;
    startDate: string;
    endDate: string;
    description: string;
    type: string;
    color: string;
    is_paid: boolean;
    holidayTypeId: number;
}

export interface HolidaysCalendarProps {
    holidays: CalendarHoliday[];
    auth: AuthContext;
    holidayTypes: any[];
    [key: string]: unknown;
}