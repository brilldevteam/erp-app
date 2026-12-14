import { PaginatedData, ModalState, AuthContext } from '@/types/common';
import type { PettyCashAttachment } from '../Shared/SavedPettyCashDocuments';

export interface User {
    id: number;
    name: string;
}

export interface PettyCashCategory {
    id: number;
    name: string;
}

export interface PettyCashRequest {
    id: number;
    is_bulk?: boolean;
    return_reason?: string | null;
    user_id: number;
    categorie_id: number;
    requested_amount: number;
    status: string;
    remarks?: string;
    approved_at?: any;
    approved_by?: number;
    user?: User;
    category?: PettyCashCategory;
    approver?: User;
    created_by?: number;
    creator?: User;
    request_date?: string;
    created_at: string;
    approved_amount?: number;
    rejection_reason?: string;
    request_number?: string;
    attachments?: PettyCashAttachment[];
}

export interface CreatePettyCashRequestFormData {
    user_id: string;
    categorie_id: string;
    request_date: string;
    requested_amount: string;
    remarks: string;
    attachments: File[];
}

export interface EditPettyCashRequestFormData {
    user_id: string;
    categorie_id: string;
    request_date: string;
    requested_amount: string;
    status: string;
    remarks: string;
    approved_at: any;
    approved_by: string;
    created_by: string;
}

export interface PettyCashRequestFilters {
    remarks: string;
    user_id: string;
    categorie_id: string;
    status: string;
    approved_by: string;
}

export type PaginatedPettyCashRequests = PaginatedData<PettyCashRequest>;
export type PettyCashRequestModalState = ModalState<PettyCashRequest>;

export interface PettyCashRequestsIndexProps {
    pettycashrequests: PaginatedPettyCashRequests;
    auth: AuthContext;
    users: any[];
    pettycashcategories: any[];
    [key: string]: unknown;
}

export interface CreatePettyCashRequestProps {
    onSuccess: () => void;
}

export interface EditPettyCashRequestProps {
    pettycashrequest: PettyCashRequest;
    onSuccess: () => void;
}

export interface PettyCashRequestShowProps {
    pettycashrequest: PettyCashRequest;
    [key: string]: unknown;
}