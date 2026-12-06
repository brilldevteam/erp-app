import { PaginatedData, ModalState, AuthContext } from '@/types/common';
import { NewUserFormData } from '@/components/new-user-fields';

export interface Address {
    name: string;
    address_line_1: string;
    address_line_2?: string;
    city: string;
    state: string;
    country: string;
    zip_code: string;
}

export interface Vendor {
    id: number;
    user_id?: number;
    user?: {
        id: number;
        name: string;
        avatar?: string;
    };
    vendor_code: string;
    company_name: string;
    contact_person_name: string;
    contact_person_email?: string;
    contact_person_mobile?: string;
    tax_number?: string;
    payment_terms?: string;
    currency_code: string;
    credit_limit?: number;
    billing_address: Address;
    shipping_address: Address;
    same_as_billing: boolean;
    notes?: string;
    created_at: string;
}

// Edit form, name / email / mobile_no are the linked user's fields
export interface VendorFormData extends NewUserFormData {
    user_id?: number;
    company_name: string;
    contact_person_name: string;
    contact_person_email: string;
    contact_person_mobile?: string;
    tax_number?: string;
    payment_terms?: string;
    billing_address: Address;
    shipping_address: Address;
    same_as_billing: boolean;
    notes?: string;
}

// Includes the "New User" option fields
export interface CreateVendorFormData extends NewUserFormData {
    user_id?: string;
    company_name: string;
    tax_number: string;
    payment_terms: string;
    billing_address: Address;
    shipping_address: Address;
    same_as_billing: boolean;
    notes: string;
}

export interface User {
    id: number;
    name: string;
    email: string;
    mobile_no?: string;
}

export interface VendorFilters {
    company_name: string;
    vendor_code: string;
    contact_person_name: string;
}

export type PaginatedVendors = PaginatedData<Vendor>;
export type VendorModalState = ModalState<Vendor>;

export interface VendorsIndexProps {
    vendors: PaginatedVendors;
    users: User[];
    auth: AuthContext;
    [key: string]: unknown;
}

export interface CreateVendorProps {
    onSuccess: () => void;
    users?: User[];
    auth?: any;
}

export interface EditVendorProps {
    vendor: Vendor;
    onSuccess: () => void;
}