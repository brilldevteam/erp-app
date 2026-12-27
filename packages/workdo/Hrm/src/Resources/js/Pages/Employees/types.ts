import type { EmployeeAddressData } from './EmployeeAddressFields';
import { PaginatedData, ModalState, AuthContext } from '@/types/common';
import { NewUserFormData } from '@/components/new-user-fields';

export interface Branch {
    id: number;
    name: string;
}

export interface Department {
    id: number;
    name: string;
}

export interface User {
    id: number;
    name: string;
}

export interface Designation {
    id: number;
    name: string;
}

export interface Employee extends EmployeeAddressData {
    id: number;
    employee_id: string;
    date_of_birth?: string;
    gender: string;
    shift_id?: number;
    shift_name?: string;
    date_of_joining: string;
    employment_type: string;
    passport_number?: string | null;
    nationality_code?: string | null;
    address_line_1?: string;
    address_line_2?: string;
    city?: string;
    state?: string;
    country?: string;
    postal_code?: string;
    emergency_contact_name?: string;
    emergency_contact_relationship?: string;
    emergency_contact_number?: string;
    bank_name?: string;
    account_holder_name?: string;
    account_number?: string;
    bank_identifier_code?: string;
    bank_branch?: string;
    tax_payer_id?: string;
    basic_salary?: number;
    hours_per_day?: number;
    days_per_week?: number;
    rate_per_hour?: number;
    user_id?: number;
    user?: User;
    branch_id?: number;
    branch?: Branch;
    department_id?: number;
    department?: Department;
    designation_id?: number;
    designation?: Designation;
    created_at: string;
}

// Edit form, name / email / mobile_no are the linked user's fields
export interface EmployeeFormData extends EmployeeAddressData, NewUserFormData {
    employee_id?: string;
    date_of_birth?: string;
    gender?: string;
    shift_id?: string;
    date_of_joining?: string;
    employment_type?: string;
    passport_number?: string;
    nationality_code?: string | null;
    address_line_1?: string;
    address_line_2?: string;
    city?: string;
    state?: string;
    country?: string;
    postal_code?: string;
    emergency_contact_name?: string;
    emergency_contact_relationship?: string;
    emergency_contact_number?: string;
    bank_name?: string;
    account_holder_name?: string;
    account_number?: string;
    bank_identifier_code?: string;
    bank_branch?: string;
    tax_payer_id?: string;
    basic_salary?: string;
    hours_per_day?: string;
    days_per_week?: string;
    rate_per_hour?: string;
    user_id?: string;
    branch_id?: string;
    department_id?: string;
    designation_id?: string;
    documents?: any[];
}

// Includes the "New Employee" option fields
export interface CreateEmployeeFormData extends EmployeeAddressData, NewUserFormData {
    employee_id: string;
    date_of_birth: string;
    gender: string;
    shift_id: string;
    date_of_joining: string;
    employment_type: string;
    passport_number: string;
    nationality_code?: string | null;
    address_line_1: string;
    address_line_2: string;
    city: string;
    state: string;
    country: string;
    postal_code: string;
    emergency_contact_name: string;
    emergency_contact_relationship: string;
    emergency_contact_number: string;
    bank_name: string;
    account_holder_name: string;
    account_number: string;
    bank_identifier_code: string;
    bank_branch: string;
    tax_payer_id: string;
    basic_salary: string;
    hours_per_day: string;
    days_per_week: string;
    rate_per_hour: string;
    user_id: string;
    branch_id: string;
    department_id: string;
    designation_id: string;
}

export interface EditEmployeeFormData extends EmployeeAddressData {
    employee_id: string;
    date_of_birth: string;
    gender: string;
    shift_id: string;
    date_of_joining: string;
    employment_type: string;
    passport_number: string;
    nationality_code?: string | null;
    address_line_1: string;
    address_line_2: string;
    city: string;
    state: string;
    country: string;
    postal_code: string;
    emergency_contact_name: string;
    emergency_contact_relationship: string;
    emergency_contact_number: string;
    bank_name: string;
    account_holder_name: string;
    account_number: string;
    bank_identifier_code: string;
    bank_branch: string;
    tax_payer_id: string;
    basic_salary: string;
    hours_per_day: string;
    days_per_week: string;
    rate_per_hour: string;
    user_id: string;
    branch_id: string;
    department_id: string;
    designation_id: string;
}

export interface EmployeeFilters {
    employee_id: string;
    user.name: string;
    branch_id: string;
    department_id: string;
    employment_type: string;
    gender: string;
}

export type PaginatedEmployees = PaginatedData<Employee>;
export type EmployeeModalState = ModalState<Employee>;

export interface EmployeesIndexProps {
    employees: PaginatedEmployees;
    auth: AuthContext;
    users: any[];
    branches: any[];
    departments: any[];
    designations: any[];
    [key: string]: unknown;
}

export interface CreateEmployeeProps {
    onSuccess: () => void;
}

export interface EditEmployeeProps {
    employee: Employee;
    onSuccess: () => void;
}

export interface EmployeeShowProps {
    employee: Employee;
    [key: string]: unknown;
}