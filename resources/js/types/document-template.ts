export type DocumentTemplateType = 'quotation' | 'invoice' | 'payment' | 'statement';
export type DocumentTemplateStatus = 'active' | 'inactive';

export interface DocumentTemplateConfig {
    header: {
        showLogo: boolean;
        showCompanyName: boolean;
        showCompanyAddress: boolean;
        showContactDetails: boolean;
        alignment: 'left' | 'center' | 'right';
    };
    customerBlock: {
        showBillingAddress: boolean;
        showShippingAddress: boolean;
        showContactPerson: boolean;
    };
    documentDetails: {
        showDocumentNumber: boolean;
        showDocumentDate: boolean;
        showDueDate: boolean;
    };
    itemsTable: {
        columns: string[];
    };
    totals: {
        showSubtotal: boolean;
        showDiscount: boolean;
        showTax: boolean;
        showGrandTotal: boolean;
    };
    footer: {
        showTerms: boolean;
        showNotes: boolean;
        showBankDetails: boolean;
        showSignature: boolean;
        contactPhone?: string;
        contactAddress?: string;
        contactEmail?: string;
        contactWebsite?: string;
        footerText: string;
    };
}

export interface DocumentTemplate {
    id: number;
    company_id: number;
    name: string;
    type: DocumentTemplateType;
    status: DocumentTemplateStatus;
    is_default: boolean;
    primary_color: string;
    logo_url?: string | null;
    watermark_url?: string | null;
    config_json: DocumentTemplateConfig;
    terms?: string | null;
    notes?: string | null;
    bank_details?: string | null;
    signature_url?: string | null;
    signature_text?: string | null;
    created_at?: string;
    updated_at?: string;
}

export interface TemplateSampleDocument {
    type: DocumentTemplateType;
    template: Partial<DocumentTemplate>;
    company: {
        name: string;
        address?: string;
        city?: string;
        state?: string;
        postal_code?: string;
        country?: string;
        phone?: string;
        email?: string;
        registration_number?: string;
        logo?: string | null;
    };
    customer: {
        name: string;
        contact_person?: string;
        email?: string;
        billing_address?: string[];
        shipping_address?: string[];
    };
    number: string;
    title?: string;
    date: string;
    due_date: string;
    payment_terms?: string;
    reference_number?: string;
    payment_mode?: string;
    bank_account?: string;
    subject?: string;
    notes?: string;
    terms?: string;
    balance_due?: number;
    currency_code?: string | null;
    items: Array<Record<string, any>>;
    totals: {
        subtotal: number;
        discount: number;
        tax: number;
        grand_total: number;
    };
    statement?: {
        period_start?: string | null;
        period_end?: string | null;
        opening_balance: number;
        closing_balance: number;
        rows: Array<{
            date?: string | null;
            type: string;
            number: string;
            debit: number;
            credit: number;
            running_balance: number;
        }>;
    };
}
