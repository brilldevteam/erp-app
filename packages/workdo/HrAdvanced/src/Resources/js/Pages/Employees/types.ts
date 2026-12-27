import type { NamedRecord } from '../../Components/LocalizedName';

export interface Opt extends NamedRecord { id: number; establishment_id?: number | null }

export interface DocumentTypeOpt extends NamedRecord {
    id: number;
    code: string;
    requires_number: boolean;
    is_core: boolean;
    alert_days: number[] | null;
    is_active: boolean;
}

export interface FormOptions {
    establishments: Opt[];
    masters: { grade: Opt[]; nationality: Opt[]; job_title: Opt[]; id_profession: Opt[]; work_location: Opt[] };
    branches: Array<{ id: number; branch_name: string }>;
    departments: Array<{ id: number; department_name: string; branch_id: number | null }>;
    designations: Array<{ id: number; designation_name: string; branch_id?: number | null; department_id?: number | null }>;
    employees: Array<{ id: number; employee_no: string; name: string | null }>;
    document_types: DocumentTypeOpt[];
    statuses: string[];
    holders: string[];
}

type Money = number | string | null;

export interface EmployeePayload {
    id: number;
    user_id: number | null;
    login_enabled: boolean;
    has_profile: boolean;
    email_is_placeholder: boolean;
    identity: { employee_no: string; name: string | null; name_ar: string | null; file_no: string | null; salary_no: string | null; gender: string | null; date_of_birth: string | null; age: number | null; qid_number: string | null; nationality_id: number | null };
    placement: {
        establishment_id: number | null; work_location_id: number | null; job_title_id: number | null; id_profession_id: number | null; grade_id: number | null;
        branch_id: number | null; department_id: number | null; designation_id: number | null; superior_employee_id: number | null; superior_name: string | null;
        date_of_joining: string | null; service_years: number | null; status: string; exit_permission: string | null; notes: string | null;
    };
    salary: {
        basic_salary: Money; accommodation_allowance: Money; transport_allowance: Money; other_allowance: Money; mobile_allowance: Money; total_salary: Money;
        contract_salary: Money; salary_as_per_contract: boolean; last_contract_date: string | null; probation_end_date: string | null; old_salary: Money; last_increment_date: string | null;
        increment_amount: Money; increment_percentage: number | null;
    };
    education_nda: { education: string | null; nda_signed: boolean; nda_date: string | null };
    contact: { email: string | null; mobile_no: string | null; emergency_contact_name: string | null; emergency_contact_relationship: string | null; emergency_contact_number: string | null };
    leave: { last_vacation_date: string | null; last_rejoin_date: string | null; annual_leave_days: number | null; air_ticket_destination: string | null; air_ticket_as_per_contract: boolean };
    banking: { iban: string | null; bank_name: string | null; account_holder_name: string | null; account_number: string | null; bank_identifier_code: string | null; bank_branch: string | null };
}

export interface DocumentRow {
    id: number;
    employee_id: number;
    document_type_id: number;
    type_code: string;
    type_name_en: string;
    type_name_ar: string | null;
    number: string | null;
    issue_date: string | null;
    expiry_date: string | null;
    days_to_expiry: number | null;
    status: string;
    version: number;
    is_current: boolean;
    has_file: boolean;
    can_download?: boolean;
    original_name: string | null;
    supersedes_id: number | null;
    meta: Record<string, string> | null;
    notes: string | null;
}

export interface PassportMovementRow {
    id: number;
    employee_id: number;
    document_id: number | null;
    action: 'out' | 'in';
    holder: string;
    moved_at: string;
    handled_by: number | null;
    handled_by_name: string | null;
    reason: string | null;
    notes: string | null;
}

export interface SalaryHistoryRow {
    id: number; effective_date: string; basic_salary: Money; accommodation_allowance: Money; transport_allowance: Money; other_allowance: Money;
    mobile_allowance: Money; previous_total: Money; new_total: Money; increment_amount: Money; reason: string | null; notes: string | null;
}

export interface ReviewRow { id: number; review_date: string; period_label: string | null; score: number | null; rating: string | null; comments: string | null }

export interface Permissions { edit: boolean; sensitive: boolean; manage_documents: boolean; manage_passport: boolean; view_audit: boolean }

export interface ShowProps {
    employee: EmployeePayload;
    documents: DocumentRow[];
    passport: { current: PassportMovementRow | null; movements: PassportMovementRow[] };
    salary_history: SalaryHistoryRow[];
    performance_reviews: ReviewRow[];
    options: FormOptions;
    permissions: Permissions;
    [key: string]: unknown;
}

export function formatMoney(value: unknown): string {
    if (value === null || value === undefined || value === '') return '-';
    if (typeof value === 'number') return value.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return String(value);
}
