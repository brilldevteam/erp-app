export interface CreateProductProps {
    dealId: number;
    onSuccess: () => void;
    availableProducts: { value: string; label: string }[];
}

export interface ProductFormProps {
    dealId: number;
    availableProducts: { value: string; label: string }[];
    onSuccess: () => void;
}
