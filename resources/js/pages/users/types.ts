import { PaginatedData, ModalState, AuthContext, CreateProps, EditProps } from '@/types/common';

export interface Plan {
    id: number;
    name: string;
    description: string;
    number_of_users: number;
    custom_plan: boolean;
    status: boolean;
    free_plan: boolean;
    modules: string[];
    package_price_yearly: number;
    package_price_monthly: number;
    price_per_user_monthly: number;
    price_per_user_yearly: number;
    storage_limit: number;
    price_per_storage_monthly: number;
    price_per_storage_yearly: number;
    trial: boolean;
    trial_days: number;
}

export interface User {
    id: number;
    name: string;
    email?: string | null;
    mobile_no: string;
    role: string;
    type: string;
    display_role: string;
    is_enable_login: boolean;
    is_disable?: number;
    is_online?: number;
    avatar?: string;
    lang?: string;
    active_plan?: number | null;
    plan_expire_date?: string;
    is_trial_done?: number;
    total_user?: number;
    storage_limit?: number;
    created_at: string;
    linked_party?: { type: 'customer' | 'vendor'; id: number };
    email_verified_at?: string | null;
    plan_name?: string | null;
    subscription_status?: 'No Plan' | 'Expired' | 'Trial' | 'Free' | 'Active';
    company_users_count?: number;
    active_users_count?: number;
    active_addons_count?: number;
    last_login_at?: string | null;
    storage_used_bytes?: number;
    plan_days_remaining?: number | null;
    last_payment?: { amount: string | number; currency: string; date: string } | null;
}

export interface UserPlan {
    id: number;
    name: string;
    description?: string | null;
    number_of_users: number;
    storage_limit: number;
    modules?: string[] | null;
    free_plan: boolean;
    trial: boolean;
    trial_days: number;
    package_price_monthly: number;
    package_price_yearly: number;
}

export interface CreateUserFormData {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
    mobile_no: string;
    type: string;
    is_enable_login: boolean;
}

export interface EditUserFormData {
    name: string;
    email: string;
    mobile_no: string;
    is_enable_login: boolean;
    plan_id: string;
    plan_duration: 'Month' | 'Year';
    plan_changed: boolean;
}

export interface ChangePasswordFormData {
    password: string;
    password_confirmation: string;
}

export interface CreateUserProps extends CreateProps {
    roles?: Record<string, string>;
}

export interface EditUserProps {
    user: User;
    onSuccess: () => void;
    roles?: Record<string, string>;
    plans?: UserPlan[];
}

export interface ChangePasswordProps {
    user: User;
    onSuccess: () => void;
}

export interface ChangePlanProps {
    user: User;
    plans: UserPlan[];
    onSuccess: () => void;
}

export interface UserFilters {
    name: string;
    email: string;
    role: string;
    is_enable_login: string;
}

export type PaginatedUsers = PaginatedData<User>;
export interface UserModalState {
    isOpen: boolean;
    mode: '' | 'add' | 'edit' | 'change-password' | 'change-plan' | 'upgrade-plan';
    data: User | null;
}

export interface ActiveModule {
    module: string;
    name: string;
    image: string;
}

export interface CompanyUsersIndexProps {
    users: PaginatedUsers;
    roles: Record<string, string>;
    createRoles: Record<string, string>;
    plans: UserPlan[];
    auth: AuthContext;
    [key: string]: unknown;
}

export interface UsersIndexProps extends CompanyUsersIndexProps {
    plans: Plan[];
    activeModules: ActiveModule[];
    companySummary: {
        total_companies: number;
        active_subscriptions: number;
        expiring_soon: number;
        expired_plans: number;
    };
}

export interface AdminHubProps {
    company: User;
    companyUsers: User[];
    totalActiveUsers: number;
    totalInactiveUsers: number;
    roles: Record<string, string>;
    activePlanName: string;
    auth: AuthContext;
    [key: string]: unknown;
}

export interface UserFormErrors {
    name?: string;
    email?: string;
    password?: string;
    password_confirmation?: string;
    mobile_no?: string;
    type?: string;
    is_enable_login?: string;
}
