export interface PurchaseInvoice {
    currency_code: string;
    exchange_rate: number;
    base_amount?: number;
    id: number;
    invoice_number: string;
    supplier_invoice_number?: string;
    purchase_order_number?: string;
    base_currency_code?: string;
    invoice_date: string;
    due_date: string;
    vendor_id: number;
    project_contract_id?: number;
    cost_centre_id?: number | null;
    cost_centre?: { id: number; code: string; name: string } | null;
    warehouse_id?: number;
    subtotal: number;
    tax_amount: number;
    discount_amount: number;
    total_amount: number;
    paid_amount: number;
    balance_amount: number;
    status: 'draft' | 'posted' | 'partial' | 'paid' | 'overdue';
    display_status: 'draft' | 'posted' | 'partial' | 'paid' | 'overdue';
    payment_terms?: string;
    notes?: string;
    creator_id: number;
    created_by: number;
    created_at: string;
    updated_at: string;
    vendor?: User;
    vendor_details?: VendorDetails;
    warehouse?: Warehouse;
    items?: PurchaseInvoiceItem[];
    attachments?: PurchaseInvoiceAttachment[];
}

export interface PurchaseInvoiceAttachment {
    id: number;
    purchase_invoice_id: number;
    file_name: string;
    file_path: string;
    file_type?: string;
    file_size: number;
    formatted_size?: string;
    download_url: string;
    uploaded_by: number;
    created_by: number;
    created_at: string;
    updated_at: string;
    uploader?: User;
}

export interface PurchaseInvoiceItem {
    id?: number;
    invoice_id?: number;
    product_id: number | null;
    item_name?: string;
    description?: string;
    unit?: string;
    account_id?: number | null;
    cost_centre_id?: number | null;
    cost_centre?: { id: number; code: string; name: string } | null;
    project_id?: number | null;
    project?: { id: number; code: string; name: string } | null;
    quantity: number;
    unit_price: number;
    discount_type?: 'percentage' | 'fixed';
    discount_value?: number;
    discount_percentage: number;
    discount_amount: number;
    tax_percentage: number;
    tax_amount: number;
    total_amount: number;
    taxes?: Array<{id?: number; tax_name: string; tax_rate: number}>;
    product?: ProductServiceItem;
    account?: BillAccountOption;
}

export interface BillAccountOption {
    id: number;
    account_code: string;
    account_name: string;
}

export interface User {
    id: number;
    name: string;
    email: string;
    type?: string;
}

export interface InvoiceVendorOption extends User {
    preferred_currency_code?: string | null;
    company_name?: string;
    contact_person_name?: string;
}

export interface ProjectContractOption {
    id: number;
    vendor_user_id: number;
    type: 'main' | 'subcontractor';
    scope_of_work: string;
    project: { id: number; name: string };
}

export interface VendorDetails {
    id: number;
    user_id: number;
    vendor_code: string;
    company_name: string;
    contact_person_name?: string;
    contact_person_email?: string;
    contact_person_mobile?: string;
    tax_number?: string;
    payment_terms?: string;
    billing_address?: Address;
    shipping_address?: Address;
    same_as_billing: boolean;
    notes?: string;
}

export interface Address {
    name: string;
    address_line_1: string;
    address_line_2?: string;
    city: string;
    state: string;
    zip_code: string;
    country: string;
}

export interface Warehouse {
    id: number;
    name: string;
}

export interface ProductServiceItem {
    id: number;
    name: string;
    sku?: string;
    description?: string;
    price: number;
    tax_rate?: number;
    unit?: string;
}

export interface PurchaseFilters {
    vendor_id?: string;
    warehouse_id?: string;
    status?: string;
    search?: string;
    date_range?: string;
}
