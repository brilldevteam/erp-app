import { PaginatedData, ModalState, AuthContext } from '@/types/common';

export interface User {
    id: number;
    name: string;
}

export interface ContractType {
    id: number;
    name: string;
}

export interface ContractSignature {
    id: number;
    user: User;
    signature_type: string;
    signature_data: string;
    signed_at: string;
    is_finalized: boolean;
}

export interface Contract {
    id: number;
    subject: string;
    scope_of_work?: string;
    user_id: number;
    value?: number;
    amount_paid?: number;
    remaining_balance?: number;
    type_id: number;
    date_range: string;
    description?: string;
    status: boolean | string;
    user?: User;
    contractType?: ContractType;
    contract_type?: ContractType;
    contract_number?: string;
    start_date?: string;
    end_date?: string;
    created_at: string;
    signatures?: ContractSignature[];
    attachments?: any[];
    comments?: any[];
    notes?: any[];
    renewals?: any[];
}

export interface CreateContractFormData {
    subject: string;
    scopeOfWork: string;
    user_id: string;
    value: string;
    amount_paid: string;
    type_id: string;
    start_date: string;
    end_date: string;
    description: string;
    status: boolean;
    sync_to_google_calendar: boolean;
    sync_to_outlook_calendar: boolean;
}

export interface EditContractFormData {
    subject: string;
    scopeOfWork: string;
    user_id: string;
    value: string;
    amount_paid: string;
    type_id: string;
    start_date: string;
    end_date: string;
    description: string;
    status: boolean;
}

export interface ContractFilters {
    subject: string;
    description: string;
    type_id: string;
    status: string;
    user_id: string;
    date_range: string;
}

export type PaginatedContracts = PaginatedData<Contract>;
export type ContractModalState = ModalState<Contract>;

export interface ContractStats {
    total: number;
    pending: number;
    accepted: number;
    closed: number;
    declined: number;
    expiring_soon: number;
}

export interface ContractsIndexProps {
    contracts: PaginatedContracts;
    auth: AuthContext;
    users: any[];
    contracttypes: any[];
    stats?: ContractStats;
    [key: string]: unknown;
}

export interface CreateContractProps {
    onSuccess: () => void;
}

export interface EditContractProps {
    contract: Contract;
    onSuccess: () => void;
}

export interface ContractShowProps {
    contract: Contract;
    [key: string]: unknown;
}
