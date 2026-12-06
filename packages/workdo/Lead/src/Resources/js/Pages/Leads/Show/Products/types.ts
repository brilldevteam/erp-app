export interface CreateProductProps {
    leadId: number;
    onSuccess: () => void;
    availableProducts: { value: string; label: string }[];
}

export interface ProductFormProps {
    leadId: number;
    availableProducts: { value: string; label: string }[];
    onSuccess: () => void;
}
